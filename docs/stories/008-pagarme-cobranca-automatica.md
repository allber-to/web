# 008 — Cobrança automática e botão "Cobrar"

**Estado:** pronta (GO do Fable em 28/11/2026). **Épico:** [001 — Pagar.me](../epics/001-pagarme.md). **Complexidade:** G. **Depende de:** 006 (pedido e trava). Pré-requisito: resposta da Pagar.me sobre a marcação de recorrência (D6).

**Valor:** É a regra pedida: a recorrência cobra sozinha e a equipe cobra uma fatura aberta com um clique.

## Contexto

O cron diário, a emissão da recorrente e o botão "Cobrar" passam por `AutoBillInvoice`, que gasta a tentativa antes de cobrar, escolhe o token padrão, cria o `PaymentHash` e chama `tokenBilling()` (`AutoBillInvoice.php:114-186`). Com dois workers de fila, dois jobs da mesma fatura podem rodar juntos; a trava da ação em lote dura 1 s e não cobre o job. Decisão do proprietário: no admin não há CVV.

**Pré-condição de configuração:** `use_credits_payment` e `use_unapplied_payment` desligados, que é o padrão (`CompanySettings.php:434,510`). Créditos são aplicados antes do driver (`AutoBillInvoice.php:80-87`), fora da trava por fatura; ligá-los exige trava por cliente, fora desta story.

## Escopo

**Dentro:**

- `tokenBilling()`: cobra o `card_id` do token escolhido pelo Ninja, sem CVV, com o pedido e a trava da 006.
- Antes de chamar a Pagar.me:
  - obtém a trava da fatura e reconfere o saldo;
  - busca tentativa incerta da mesma fatura (marcada no `PaymentHash`, ligado por `fee_invoice_id`) e, se houver, resolve consultando a Pagar.me antes de qualquer nova cobrança;
  - grava a tentativa como "em andamento".
- Perdedor da trava, ou tentativa bloqueada por outra incerta: lança exceção "cobrança da fatura já em andamento", sem chamar a Pagar.me. A tentativa já foi gasta pelo Ninja (`AutoBillInvoice.php:114`); isso fica registrado no log e entra no alerta de esgotamento da 009.
- Timeout ou erro de rede: repete uma vez com a mesma chave. Se continuar incerto, marca a tentativa como incerta e lança exceção, sem criar pagamento; a conciliação da 009 resolve.
- Resposta paga: pagamento concluído com o valor devolvido pela Pagar.me. Em análise: pendente. Recusa: exceção com motivo, aviso por `sendFailureMail` e log próprio; o Ninja desliga o auto-bill após 3 tentativas e o alerta fica na 009.
- Marcação de recorrência (`recurrence_cycle`, `payment_origin`) só se a Pagar.me confirmar a exigência, usando a charge de origem gravada pela 007.

**Fora:** alterar `AutoBillCron` ou `AutoBillInvoice`; levar a trava para o job `AutoBill` é melhoria opcional. Estorno e alertas ficam na 009.

## Critérios de aceite

1. **Dado** recorrente com auto-bill, fatura emitida como Enviada (`auto_email_invoice` ligado) e cliente com cartão, **quando** o cron do vencimento roda, **então** a fatura é cobrada uma vez no cartão padrão, sem CVV, e fica paga.
2. **Dado** fatura Enviada com saldo e cartão salvo, **quando** o admin clica "Cobrar", **então** a cobrança acontece sem CVV e o resultado aparece no status da fatura e no log.
3. **Dado** dois jobs da mesma fatura ao mesmo tempo, **então** só um chama a Pagar.me; o outro lança "cobrança já em andamento" e o log registra a tentativa gasta.
4. **Dado** uma tentativa incerta, **quando** o cron seguinte roda, **então** a tentativa anterior é resolvida na Pagar.me antes de qualquer nova cobrança; enquanto não for, nada é cobrado e a exceção explica o bloqueio.
5. **Dado** uma recusa, **então** a fatura segue aberta, o motivo fica registrado e o aviso de falha é disparado.
6. **Dado** resposta em análise, **então** o pagamento fica pendente e o cron não cobra de novo.

## Testes

Driver com HTTP simulado: pago, recusa, análise, timeout repetido, dois jobs concorrentes, tentativa incerta pendente.

## Riscos

- O pagamento pendente zera o contador de tentativas (`AutoBillInvoice.php:188-194`); a reversão por antifraude é tratada na 009.
- O perdedor da corrida gasta tentativa; três corridas seguidas desligariam o auto-bill. Improvável com a trava, mas coberto pelo alerta da 009.

## Pronto quando

Critérios de aceite atendidos com evidência; testes da story passando; revisão do Fable aceita; nenhuma credencial ou dado de cartão em código, log ou evidência; levantamento e docs atualizados se o comportamento mudar.

## Arquivos

Backend em `/Users/luizgustavoavila/orca/projects/allberto-backend`, branch `luizstay/feat-pagarme`:

- `app/PaymentDrivers/PagarmePaymentDriver.php`: entrada de `tokenBilling()`.
- `app/PaymentDrivers/Pagarme/TokenPayment.php`: cobrança automática, trava, registro/consulta de tentativa, retentativa, recorrência opcional, aviso e log.
- `app/PaymentDrivers/Pagarme/InvoiceLock.php`: mesma trava Redis; aquisição sem espera para cobrança automática, espera anterior preservada no portal.
- `app/PaymentDrivers/Pagarme/OrderPayment.php`: validação da charge e gravação transacional do Payment compartilhadas com o portal.
- `app/PaymentDrivers/Pagarme/PortalPayment.php`: reutilização da gravação e bloqueio de tentativa `in_progress`.
- `app/PaymentDrivers/Pagarme/Payload.php`: cartão salvo sem CVV e endereço opcional exclusivamente no fluxo automático.
- `app/PaymentDrivers/Pagarme/ApiClient.php` e `ApiException.php`: consulta pontual, identificação segura de falha de transporte e mensagem genérica para 401/403.
- `config/pagarme.php`: `recurrence_enabled`, desligada por padrão.
- `tests/Pagarme/automatic.php`, `automatic.mjs`, `browser.mjs`, `pure.php` e `stub.mjs`: critérios da 008 e regressão 006/007 no stack local.
- `tests/Pagarme/README.md`, `README-008.md` e `evidence-008.txt`: relatório por critério, comparação WHMCS, limites e saída da suíte.

Nenhum arquivo do core foi alterado nesta story.

## Registro de mudanças

- 28/11/2026: criada como rascunho a partir do [levantamento](../pagarme-mapeamento.md).
- 28/11/2026: NO-GO do Fable (nota 6). Pedido e trava movidos para a 006; pré-condição de créditos; "Dado" com fatura Enviada; retorno do perdedor da trava e da tentativa bloqueada definido.
- 28/11/2026: GO do Fable na revalidação (nota 8). Estado: pronta.

- 28/11/2026: implementação no backend, commit local `51d01007acd4e008040f62b1b3c2d28ac2cf0ed3`. `tokenBilling()` cobra o cartão padrão sem CVV; usa trava sem espera, reconfere saldo, persiste tentativa e repete uma vez com a mesma chave em falha de transporte. Pago, análise e recusa compartilham a gravação aprovada da 007; recusa dispara `sendFailureMail` e log 9001. Nenhuma alteração no core.
- 28/11/2026: decisões do coordenador aplicadas: endereço ausente/inválido omitido com aviso; `pagarme.recurrence_enabled` / `PAGARME_RECURRENCE_ENABLED` desligada por padrão, usando `meta.origin_charge_id` quando ligada; 401/403 com texto genérico. Créditos e pagamentos não aplicados permanecem obrigatoriamente desligados. O critério 4 foi interpretado como bloqueio de novo POST, permitindo GET de consulta do pedido anterior; consulta vazia/ambígua mantém bloqueio, captura confirmada ou análise é registrada sem nova cobrança.
- 28/11/2026: comando completo solicitado executado com **exit 0 e 70 PASS** (22 grupos da 008), incluindo emissão recorrente Enviada e cron real, botão por API, dois processos concorrentes com aprovação e recusa, desconexões/timeouts reais, tentativa incerta e sua consulta, aviso de falha no transporte local, PENDING sem nova cobrança, endereço omitido, recorrência ligada/desligada e cobrança na emissão. Regressão 006/007 e auditorias sem PAN/CVV/chave em texto claro aprovadas; recursos Docker removidos. Evidência e comparação WHMCS em `tests/Pagarme/README-008.md` e `evidence-008.txt` no backend. Revisão da 008 ainda pendente; 009/010/011 não implementadas. Sem push, PR, release, deploy ou API real.
