# 009 — Webhook, estorno, conciliação e alertas

**Estado:** aprovada pelos CTOs (Opus high e Astra), 29/11/2026. Fase A: `bd6065a`, `13f0fa8` (rodada 2). Fase B: `5a14399`, `e510bb2`, `5ece0cb`, `083bcde` (rodada 4). Commits locais do backend, sem push. **Épico:** [001 — Pagar.me](../epics/001-pagarme.md). **Complexidade:** G. **Depende de:** 007 e 008.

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

## Herdado da 008

**Ressalvas dos pareceres de aprovação** (`docs/reviews/opus-cto-008-r5.md`, `astra-cto-008-r6.md`):

- Opus: a trava depende do Redis em todos os gateways, não só na Pagar.me (registrar no runbook da 010); a mensagem do portal deve pedir para aguardar alguns minutos; o perdedor da trava sai em silêncio no botão, em `TriggeredActions` e em `PaymentSchedule` (documentar: parcela com auto-bill desligado pode ficar sem cobrança; parcial maior que o saldo bloqueia sempre, rodada 3); a exclusão de pagamento pela rota HTTP retorna 500 na imagem (`PaymentApplicationDateResolver.php:37`, core); pendências da 009 e da 011.
- Astra: risco aceito no portal: a guarda de 120 s não cobre pausas arbitrariamente longas; depois disso o cliente pode confirmar, com CVV, outra parcial e antecipar saldo que ainda deve, nunca acima do saldo.

**Decisões do coordenador** (a partir dessas ressalvas e das rodadas anteriores da 008; sujeitas à aprovação dos CTOs nesta story):

- A conciliação resolve as tentativas `uncertain` e os Payments PENDING que hoje bloqueiam a fatura sem prazo, inclusive a consulta vazia ou ambígua da listagem de pedidos (critério 8).
- Alertas novos no mesmo canal: 7. captura acima do valor pedido (a tentativa fica incerta sem Payment, `OrderPayment.php`); 8. resposta 401/403 da Pagar.me (credencial inválida ou revogada), uma vez por empresa e hora.
- Pagamento local excluído não cancela a charge remota: antes de liberar nova cobrança, a conciliação confirma o estado da charge na Pagar.me.
- Procedimento manual por CLI documentado para destravar uma fatura enquanto a rota HTTP de exclusão retornar 500.

10. **Dado** captura acima do valor pedido ou resposta 401/403, **então** os alertas 7 e 8 aparecem no log do sistema e no e-mail aos administradores, sem duplicar na mesma hora.
11. **Dado** tentativa incerta cuja consulta pela listagem veio vazia ou ambígua, **quando** a conciliação roda, **então** consulta pela referência da tentativa e resolve conforme o critério 8, sem nova cobrança enquanto houver charge remota possivelmente paga.

## Fases de entrega

Para reduzir a superfície de cada revisão, a implementação sai em duas fases, cada uma com aprovação dos CTOs:

- **Fase A:** webhook, pendentes, charge paga sem pagamento local, estorno pelo painel e estorno ou chargeback na Pagar.me (critérios 1 a 7), com os registros de log dos alertas 3 a 5.
- **Fase B:** conciliação agendada em `Kernel.php`, e-mail de todos os alertas, alertas 1, 2 e 6 a 8 e procedimento por CLI (critérios 8 a 11).
  Itens acrescentados pelas revisões da fase A (`opus-cto-009a-r2.md`, `astra-cto-009a-r2.md`, `README-009.md` do backend):
  - e-mail também para `webhook_unmatched_order`, `webhook_ambiguous_order` e `webhook_incompatible_*` (charge nova por reprocessamento da Pagar.me é dinheiro recebido e não registrado);
  - intenção de estorno confirmada com alvo maior que o estornado localmente (contabilização parcial do core) e intenção de estorno parada sem confirmação: alertar e, nesta última, liberar só depois de GET que confirme nada estornado;
  - reversão de PENDING que falhar de novo (rollback + 503): reprocessar via CLI na conciliação e alertar se repetir;
  - registrar: estorno só local antes do estorno pelo gateway bloqueia o estorno daquele pagamento; a rota aceita 1000 req/min por IP e webhook forjado com ID válido gera GET à Pagar.me.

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

Critérios de aceite atendidos com evidência; testes da story passando; aprovação dos CTOs (Opus high e Astra) em cada fase; nenhuma credencial ou dado de cartão em código, log ou evidência; levantamento e docs atualizados se o comportamento mudar.

## Arquivos

Fase A, no backend `allberto-backend`:

- `app/PaymentDrivers/PagarmePaymentDriver.php`: entrada do webhook, estorno e ponto único de log/alerta 9001.
- `app/PaymentDrivers/Pagarme/Webhook.php` e `Refund.php`: processamento confirmado por GET e estorno com intenção persistida.
- `app/PaymentDrivers/Pagarme/ApiClient.php`, `InvoiceLock.php` e `OrderPayment.php`: consultas/DELETE, travas de todas as faturas e deduplicação antes da taxa.
- `app/PaymentDrivers/Pagarme/ApplicationDateResolver.php`: contorno da fábrica de timestamp do Carbon, reutilizando a resolução nativa sobre a data original do banco e restaurando a instância anterior.
- `app/Models/Gateway.php`: lista compartilhada dos eventos; único arquivo do core alterado na entrega inicial. Nenhum arquivo do core alterado na correção R1.
- `tests/Pagarme/webhook.php`, `webhook.mjs`, `stub.mjs`, `pure.php`, `browser.mjs` e `integration.php`: cenários da Fase A, datas contábeis, concorrência entre Payments distintos, rollback/reentrega e auditoria de dados sensíveis.
- `tests/Pagarme/refund-browser.mjs`, `http.php` e `run.py`: tela React real via Playwright, sessão preservada após 422 e hooks exclusivos do harness para pausa após o driver, falha transacional e observação dos webhooks de saída.
- `tests/Pagarme/README-009.md` e `evidence-009a.txt`: decisões, limites, documentação v5 e evidência da suíte completa.

Fase B, no backend `allberto-backend`:

- `app/Console/Commands/PagarmeReconcile.php` e `app/PaymentDrivers/Pagarme/Reconcile.php`: comando horário/manual, trava global e por fatura, recuperação de tentativas e PENDING, referências próprias e resolução manual validada por charge, proteção de exclusão local e intenções de estorno.
- `app/Console/Kernel.php`: uma linha de agendamento horário com `withoutOverlapping(50)` e `onOneServer`; terceiro arquivo do core previsto na ADR-007. `Gateway.php` e `InvoiceService.php` preservados nesta fase.
- `app/PaymentDrivers/Pagarme/Alerts.php` e `PagarmePaymentDriver.php`: ponto único de alerta 9001, `NinjaMailer`, administradores ativos, deduplicação persistente por evento/situação em `system_logs`, envio após liberar as travas e retomada de e-mail; nenhuma tabela/migration nova.
- `app/PaymentDrivers/Pagarme/ApiClient.php`, `Payload.php`, `OrderPayment.php`, `Webhook.php`, `Refund.php`, `TokenPayment.php` e `PortalPayment.php`: referência única em toda tentativa e `started_at` no POST, aplicação contábil compartilhada, alerta de credencial/captura excedente, marcador de reversão falhada e bloqueio até confirmação remota após exclusão.
- `tests/Pagarme/reconcile.php`, `reconcile.mjs`, `stub.mjs`, `run.py`, `browser.mjs`, `pure.php`, `integration.php`, `automatic.php` e `automatic.mjs`: critérios 8–11, alertas positivos/negativos, deduplicação/e-mail, concorrência, agendamento, SIGKILL real com TTL órfão verificado, relógio do POST, reativação/esgotamento e regressões da 008 atualizadas para exigir GET após exclusão local.
- `tests/Pagarme/README-009.md` e `evidence-009b.txt`: procedimento CLI (inclusive o 500 da exclusão HTTP), diff exato do core, limites e evidência integral da Fase B.

Correção R2 da Fase B:

- `app/PaymentDrivers/Pagarme/Refund.php`, `Webhook.php` e `Reconcile.php`: encerramento da intenção após confirmação remota e contabilização integral, inclusive quando ainda marcada como não confirmada; evita falsa pendência e GETs posteriores.
- `app/PaymentDrivers/Pagarme/Alerts.php` e `Reconcile.php`: deduplicação dos cinco alertas episódicos pela chave da intenção ou motivo; alerta 2 renovado pela última tentativa automática, como o alerta 1.
- `tests/Pagarme/webhook.mjs`, `reconcile.mjs` e `reconcile.php`: confirmação tardia de R$ 10 com duas conciliações, preservação contábil e ausência de GET/alerta; dois episódios e replay de cada alerta; reativação e novo esgotamento do alerta 2. `README-009.md` e `evidence-009b.txt` atualizados; nenhum arquivo do core alterado na R2.

Correção R3 da Fase B:

- `app/PaymentDrivers/Pagarme/Refund.php` e `Reconcile.php`: intenção preservada até contabilizar todo o total remoto, inclusive excedente ao alvo; conciliação reaproveita a transação de `Webhook::apply`. Retentativa da mesma intenção conserva `created_at` e a chave do DELETE.
- `app/PaymentDrivers/Pagarme/Alerts.php`: identidade dos alertas inclui `created_at` da intenção; `reconcile_inconclusive` considera também o motivo com intenção aberta.
- `tests/Pagarme/reconcile.php`, `reconcile.mjs`, `webhook.mjs` e `http.php`: falha injetada no excedente R$ 10 → R$ 15, rollback, retomada e replay; intenção travada com remoto igual ao alvo; webhook com intenção aberta e alerta 5; nova intenção idêntica e mudança de motivo. `README-009.md` e `evidence-009b.txt`: limites operacionais e evidência da rodada; core inalterado.

## Registro de mudanças

- 28/11/2026: criada como rascunho a partir do [levantamento](../pagarme-mapeamento.md).
- 28/11/2026: NO-GO do Fable (nota 6). Canal dos alertas definido e um critério por alerta; critérios de chargeback, valor divergente, timeout no estorno e tentativa órfã; idade mínima para liberar tentativa; trava no estorno; alerta de saldo de centavos; agendamento em `Kernel.php` assumido.
- 28/11/2026: GO do Fable na revalidação (nota 7,5). Estado: pronta.
- 28/11/2026: acrescentadas as ressalvas dos CTOs na aprovação da 008 (alertas 7 e 8, critérios 10 e 11, procedimento por CLI) e a divisão em fases A e B. Revisão de CTO passa a ser Opus high + Astra, por decisão do proprietário.
- 28/11/2026: implementação local da Fase A (critérios 1–7), commit `bd6065aa6` no backend: webhook por GET, deduplicação compartilhada com `OrderPayment`, conclusão/reversão nativa de PENDING, recuperação por metadata, estorno parcial/total e reflexo de estorno/chargeback por delta. Suíte completa: **122 PASS, saída 0**; evidência e documentação v5 em `tests/Pagarme/evidence-009a.txt` e `README-009.md`. Intenção persistida impede dupla aplicação durante a gravação nativa; interrupção nessa janela exige conferência manual. Execuções intermediárias tiveram falha intermitente de reversão (`ArgumentCountError`), cuja origem não foi determinada; a execução final passou sem alteração extra de core/vendor/imagem. `Gateway.php` foi o único arquivo do core tocado; `InvoiceService.php` preservado. Sem Fase B, e-mail, `Kernel.php`, 010/011, push, PR ou deploy. Aprovação dos CTOs ainda pendente; detalhes e limites no README da 009.
- 28/11/2026: atribuição corrigida após o parecer `astra-cto-009a-r1`: ressalvas dos CTOs separadas das decisões do coordenador; acrescentados Redis em todos os gateways, parcela sem cobrança, mensagem do portal e risco aceito de pausas acima de 120 s.
- 28/11/2026: fase A reprovada na rodada 1 (`docs/reviews/opus-cto-009a-r1.md`, `astra-cto-009a-r1.md`): erro de estorno com HTTP 401 desloga o admin; contabilização do estorno fora da trava permite sobrescrever o saldo em estornos concorrentes; reversão de PENDING com falha intermitente sem solução.
- 28/11/2026: correção R1 da Fase A, commit local `13f0fa8b4` no backend. Erros de estorno retornam 422 com mensagem segura no campo `invoices`; React/Playwright confirma erro visível e sessão preservada. A trava permanece até o término do kernel, abrangendo toda a contabilização: Payments de R$ 50 + R$ 50, estornos concorrentes de R$ 10 + R$ 20 por painel × painel e painel × webhook terminam com saldo R$ 30, pago R$ 70 e totais consistentes. O `ArgumentCountError` foi reproduzido no PHP-FPM original: o cast `timestamp` alcança a fábrica numérica do Carbon e acusa falta de argumentos apesar da aridade correta; o driver reutiliza o resolver nativo com a data original do banco. Reentrega concluiu a reversão no mesmo runtime ainda afetado; 100 reversões HTTP adicionais passaram. O contorno também cobre o estorno nativo; nenhum arquivo de core/vendor/frontend foi alterado nesta correção. Confirmação tardia do alvo do painel não gera falso alerta 5. Rollback com e sem evento contábil preserva os dados e não entrega webhooks de saída; no commit válido os jobs executam fora da transação. Suíte integral: **130 PASS, saída 0, 9min39s**; auditoria de PAN/CVV/segredo/corpo bruto zerada. Evidência, diagnóstico e pendências operacionais da Fase B em `tests/Pagarme/evidence-009a.txt` e `README-009.md`. Sem Fase B, 010/011, push, PR ou deploy. Aguardando reavaliação dos CTOs.
- 28/11/2026: **fase A aprovada pelos CTOs com ressalvas** na rodada 2 (`docs/reviews/opus-cto-009a-r2.md`, `astra-cto-009a-r2.md`), sem correção obrigatória. Ressalvas: contorno do `ArgumentCountError` (defeito do runtime PHP 8.5.12 aarch64 com JIT no FPM) só nas rotas da Pagar.me, verificação obrigatória na 010; trava liberada no fim da requisição só vale em PHP-FPM (worker de fila ou Octane: runbook); estorno do painel sem transação no core; lease de 120 s sem limite global demonstrado. Itens da fase B copiados acima.
- 28/11/2026: reexecução do coordenador sobre `13f0fa8`: saída 0, 130 PASS, containers e volumes removidos.
- 28/11/2026: implementação local da **Fase B**, commit `5a143991d` no backend. `pagarme:reconcile` horário/manual, sem sobreposição e sob as travas existentes, recupera tentativas incertas/órfãs e PENDING; ausência conclusiva só libera após 30 minutos. Novos pedidos usam referência única no `code`; legado é correlacionado pela metadata em listagem completa limitada a duas páginas, sem liberação se incompleta. Exclusão local exige confirmação remota antes de outra cobrança. Reversão HTTP 503 é reprocessada no CLI, com alerta em nova falha; intenção de estorno parcial/parada é sinalizada e só se libera com acumulado remoto zero. Alertas 1–8 e incompatibilidades do webhook usam log 9001 e `NinjaMailer` aos administradores ativos, com deduplicação persistente em `system_logs`, sem migration; 401/403 uma vez por empresa/hora. Suíte integral: **154 PASS, saída 0, aproximadamente 11min12s**; inclui concorrência conciliação × job AutoBill do cron × webhook × portal, agendamento em `schedule:list`, e-mail no log, negativos/deduplicação e auditoria sensível zerada. Containers e volumes removidos. Único diff de core: **uma linha em `Kernel.php`**; `Gateway.php` e `InvoiceService.php` preservados. Procedimento CLI para o 500 da exclusão HTTP, limites e evidência em `tests/Pagarme/README-009.md` e `evidence-009b.txt`. Uma execução intermediária de subprocesso CLI terminou sem diagnóstico; causa não determinada, sem alteração do runtime, registrada no README. Sem 010/011, API real, push, PR ou deploy. Aguardando revisão dos CTOs da Fase B; docs não commitados nesta entrega.
- 28/11/2026: **correção R1 da Fase B**, commit local `e510bb202` no backend, após os pareceres Opus/Astra R1 reprovados. `started_at` nasce no POST do portal/automático e rege órfãs/ausência (>30 min); hash antigo não antecipa liberação e falta de timestamp não autoriza liberação por ausência. Agendamento com `withoutOverlapping(50)` e trava global de 3000 s; SIGKILL real no scheduler/worker deixou TTLs de 2998/2998/118 s e a retomada após expiração acelerada no teste gerou um único Payment, sem POST adicional. Charge `failed` sem `paid_amount` ou com zero resolve para `declined`/`remote_released`; dados inconclusivos alertam e bloqueiam. Removida a busca legada: referência própria e CLI `--company/--invoice/--hash/--charge` com GET e validação de valor, moeda, cliente, metadata e vínculo. Alertas por evento preservam parcial seguido de chargeback (dois logs/dois e-mails; replay único); e-mail após liberar travas, erro de alerta não substitui 401/403, intenção integralmente contabilizada sai da seleção e novo esgotamento após reativação gera novo alerta 1. A guarda filtra hashes liberados, mas conserva a associação no JSON porque o core remove fisicamente os vínculos. Suíte integral: **162 PASS, saída 0, aproximadamente 745,65 s (12min26s)**, incluindo 006/007/008/009A e auditoria sensível zerada; containers/volumes removidos. A auditoria distingue SHA-256 que coincide com o marcador numérico de CVV e mantém testes positivos de vazamento; a sonda numérica Carbon continua registrando o defeito conhecido do runtime como diagnóstico, sem dispensar assertivas contábeis/rollback/resolver. Core alterado apenas na linha de `Kernel.php`; `Gateway.php`/`InvoiceService.php` preservados. Diff exato, procedimento manual, mailer padrão (revisar na 010) e possível reenvio após morte entre envio/gravação em `README-009.md`; saída completa em `evidence-009b.txt`. Sem API real, 010/011, push, PR, deploy ou commit no repositório de docs. Aguardando reavaliação dos CTOs.
- 29/11/2026: **correção R2 da Fase B**, commit local `5ece0cb6b` no backend, após os pareceres `astra-cto-009b-r2.md` (reprovado, uma correção) e `opus-cto-009b-r2.md` (aprovado com ressalvas). Alterações da execução interrompida revisadas e reaproveitadas. Intenção encerrada após confirmação remota e contabilização integral pelo webhook ou pela conciliação, independentemente do antigo `confirmed=false`; `confirmedLater` confirma R$ 10 e duas conciliações aos 31/91 minutos não geram pendência, alerta/e-mail, GET ou reaplicação financeira. Os cinco alertas episódicos usam a chave da intenção ou o motivo: dois episódios no mesmo Payment geram dois logs/e-mails, com replay silencioso. Alerta 2 renovado após reativação e nova tentativa automática, como o alerta 1; o harness fixa a condição de três tentativas com auto-bill ligado, pois o esgotamento nativo desliga auto-bill. Suíte integral: **171 PASS, saída 0, 758,63 s (12min39s)**, nove grupos novos R2 e regressões 006/007/008/009A preservadas. Auditoria sensível zerada, nenhuma chamada à API externa, containers/volumes removidos; diagnóstico Carbon herdado registrado sem falha das assertivas contábeis. Core totalmente inalterado nesta rodada; automático/admin sem CVV e portal com CVV preservados. Evidência e detalhes em `tests/Pagarme/evidence-009b.txt` e `README-009.md`. Coautoria solicitada no commit. Sem 010/011, infraestrutura, push, PR, deploy ou commit no repositório de docs. Aguardando reavaliação dos CTOs.
- 29/11/2026: **correção R3 da Fase B**, commit local `083bcde68` no backend, após os pareceres `astra-cto-009b-r3.md` (reprovado, uma correção) e `opus-cto-009b-r3.md` (aprovado com ressalvas). A intenção só é encerrada quando todo o total remoto está contabilizado; alvo/local R$ 10 e remoto R$ 15 com falha injetada preservam intenção e contabilidade no webhook e na conciliação. Retomada aplica somente R$ 5, encerra na transação existente e replay não duplica dinheiro nem alerta. Cobertos intenção travada com remoto igual ao alvo e local menor, excedente no webhook com intenção aberta e alerta 5 uma vez por destinatário, nova intenção idêntica diferenciada por `created_at` e novo motivo inconclusivo na mesma intenção. Retentativa conserva timestamp e Idempotency-Key do DELETE. README registra GET horário sem contabilizar intenção travada abaixo do alvo até webhook ou repetição administrativa com o mesmo valor, além da dependência de nova tentativa automática para renovar o alerta 2. Suíte integral: **177 PASS, saída 0, 795,28 s (13min15s)**, seis grupos novos R3 e regressões 006/007/008/009A preservadas. A primeira execução parou por expectativa de um e-mail total no teste novo, embora a fixture tenha dois destinatários ativos; corrigida para uma entrega por destinatário e reexecutada a suíte inteira. Auditoria sensível zerada, zero chamadas à API real e containers/volumes removidos; diagnóstico Carbon herdado registrado. Core inalterado e regra automático/admin sem CVV, portal com CVV preservada. Evidência integral em `tests/Pagarme/evidence-009b.txt` e detalhes em `README-009.md`; coautoria solicitada no rodapé do commit. Sem 010/011, infraestrutura, push, PR, deploy ou commit no repositório de docs. Aguardando reavaliação dos CTOs.
- 29/11/2026: fase B revisada em quatro rodadas (`docs/reviews/{opus,astra}-cto-009b-r1..r4.md`): relógio da tentativa (`started_at`), travas do agendamento abaixo de 1 h, charge `failed` sem `paid_amount`, deduplicação por evento, remoção do caminho legado, CLI manual, e-mail fora da trava, encerramento da intenção de estorno só após contabilizar todo o total remoto.
- 29/11/2026: **story aprovada pelos CTOs.** Rodada 4 da fase B: Opus APROVADO, Astra APROVADO COM RESSALVAS. Reexecução do coordenador sobre `083bcde`: saída 0, 177 PASS, containers removidos. Core do overlay: `Gateway.php`, `InvoiceService.php` e uma linha em `Kernel.php` (`pagarme:reconcile` de hora em hora, `withoutOverlapping(50)`, `onOneServer`). Ressalvas que seguem: Idempotency-Key determinística reutilizada por intenção idêntica após outra encerrada com remoto zero (acompanhar na 011); intenção de estorno travada abaixo do alvo sem webhook exige o admin refazer o estorno; e-mail pelo mailer padrão, não o da empresa (010); possível e-mail repetido após morte entre envio e gravação; lease de 120 s; alerta 2 só renova com nova tentativa automática.
