# 009 — Webhook, estorno, conciliação e alertas

**Estado:** pronta (GO do Fable em 28/11/2026). **Épico:** [001 — Pagar.me](../epics/001-pagarme.md). **Complexidade:** G. **Depende de:** 007 e 008.

**Valor:** Garante que o dinheiro registrado no Allberto é o que de fato entrou ou saiu na Pagar.me, e que ninguém descobre por acaso uma cobrança parada.

## Contexto

A rota `payment_webhook/{company_key}/{company_gateway_id}` é pública e só repassa ao driver (`routes/api.php:525`); a documentação da Pagar.me não descreve assinatura. No estorno nativo, se o driver devolver `success=false`, o Ninja já somou o estorno e ajusta faturas antes do erro (`RefundPayment.php:92-93,140-145`). A fila não reexecuta job interrompido (`config/queue.php:41`). Não há ponto de agendamento fora de `app/Console/Kernel.php` (`routes/console.php` vazio; providers fixos em `config/app.php`).

## Escopo

**Dentro:**

- `processWebhookRequest()`: o corpo só indica o que consultar; o estado vem sempre da API da Pagar.me com a chave secreta. Eventos de pagamento, falha, estorno e chargeback, com nomes conferidos na documentação v5. Idempotente: deduplica pela charge antes de `createPayment` e usa a trava por fatura da 006.
- Pendente: conclui (`completePendingPayment`) ou reverte (`deletePayment` + falha). Reversão por antifraude desliga o auto-bill da fatura e gera alerta (D2).
- Charge paga sem pagamento local (caso de timeout): cria o pagamento pelo `PaymentHash` da metadata só se valor e moeda baterem; senão, alerta sem aplicar.
- Estorno pelo painel: `refund()` parcial ou total, sob a trava por fatura. Falha lança exceção em vez de devolver `success=false`. Timeout consulta a charge antes de decidir.
- Estorno ou chargeback feito na Pagar.me: reflete no pagamento via `refundPayment` com `via_webhook` e gera alerta.
- Conciliação de hora em hora, agendada por uma linha em `app/Console/Kernel.php` (segundo arquivo do core no overlay, coberto pelo teste de upgrade da 010):
  - tentativas incertas e pendentes sem webhook são consultadas na Pagar.me e resolvidas;
  - tentativa "em andamento" com mais de 30 minutos é tratada como órfã (worker morto) e consultada;
  - tentativa não encontrada na Pagar.me só é liberada para nova cobrança após 30 minutos da criação.
- **Canal dos alertas:** registro no log do sistema com o tipo do driver (visível em Configurações → Log do sistema) e e-mail aos administradores da empresa. Enquanto o deploy usar `MAIL_MAILER=log`, o e-mail é conferido no log. Alertas:
  1. fatura aberta de recorrente com auto-bill desligado (o esgotamento grava o mesmo estado de um desligamento manual, `AutoBillInvoice.php:220-223`);
  2. fatura presa (auto-bill ligado com 3 tentativas);
  3. reversão por antifraude;
  4. charge paga com valor ou moeda divergente;
  5. estorno ou chargeback feito na Pagar.me;
  6. fatura com auto-bill ligado e saldo entre R$ 0,01 e R$ 0,99, que o Ninja nunca cobra (`AutoBillInvoice.php:90`).

**Fora:** disputa de chargeback (só reflete e alerta); comunicação automática ao cliente quando a fatura é reaberta após reversão (o recibo do `PENDING` já saiu; o admin avisa a partir do alerta 3).

## Critérios de aceite

1. **Dado** webhook com valor ou status forjados, **então** nada muda se a consulta à Pagar.me não confirmar.
2. **Dado** o mesmo webhook entregue duas vezes, **então** existe um único pagamento.
3. **Dado** pendente aprovado, **então** vira concluído; **dado** pendente reprovado, **então** é revertido, a fatura volta a aberta, o auto-bill desliga e o alerta 3 é registrado.
4. **Dado** estorno parcial pelo painel em pagamento sem créditos, **então** a Pagar.me estorna o valor e o pagamento fica parcialmente estornado; **dado** erro da Pagar.me, **então** o painel mostra o erro e nada é marcado como estornado.
5. **Dado** timeout no estorno, **então** o driver consulta a charge e só marca estornado se a Pagar.me confirmar.
6. **Dado** estorno ou chargeback feito na Pagar.me, **então** o pagamento no Allberto reflete o estorno e o alerta 5 é registrado.
7. **Dado** charge paga sem pagamento local e com valor divergente, **então** nenhum pagamento é aplicado e o alerta 4 é registrado.
8. **Dado** tentativa incerta ou órfã, **então** a conciliação a resolve em até 1 hora: paga vira pagamento; não encontrada há mais de 30 minutos libera nova tentativa; mais nova que isso continua bloqueada.
9. **Dado** cada situação dos alertas 1, 2 e 6, **quando** a conciliação roda, **então** o alerta correspondente aparece no log do sistema e no e-mail aos administradores, uma vez por fatura e situação.

## Testes

Webhooks simulados (forjado, duplicado, cada evento, chargeback), estorno com sucesso, erro e timeout, conciliação com tentativas incertas, órfãs e recentes, cada alerta.

## Riscos

- `completePendingPayment` não repete os eventos internos, mas o observer avisa assinantes de webhook de saída (`PaymentObserver.php:67-89`).
- Estorno de pagamento com créditos: `updateCreditables()` grava antes da chamada ao gateway, sem transação (`RefundPayment.php:53-55`). Fora da pré-condição de créditos desligados da 008.
- Story grande; se a implementação passar de um ciclo, dividir em webhook e pendentes de um lado, estorno, conciliação e alertas do outro.

## Pronto quando

Critérios de aceite atendidos com evidência; testes da story passando; revisão do Fable aceita; nenhuma credencial ou dado de cartão em código, log ou evidência; levantamento e docs atualizados se o comportamento mudar.

## Arquivos

Preencher durante a implementação.

## Registro de mudanças

- 28/11/2026: criada como rascunho a partir do [levantamento](../pagarme-mapeamento.md).
- 28/11/2026: NO-GO do Fable (nota 6). Canal dos alertas definido e um critério por alerta; critérios de chargeback, valor divergente, timeout no estorno e tentativa órfã; idade mínima para liberar tentativa; trava no estorno; alerta de saldo de centavos; agendamento em `Kernel.php` assumido.
- 28/11/2026: GO do Fable na revalidação (nota 7,5). Estado: pronta.
