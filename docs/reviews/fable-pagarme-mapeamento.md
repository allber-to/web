# Revisão Fable 5.2 — mapeamento Pagar.me

**Data:** 28/11/2026. **Modelo:** Claude Fable 5.2, esforço medium, instância nova (não a que propôs D1–D6). **Escopo:** `docs/pagarme-mapeamento.md`, somente leitura, conferindo o backend 5.13.49 (commit `15ea35e`), o módulo WHMCS de produção e o deploy.

Houve antes uma consulta separada ao Fable sobre as decisões D1–D6. Nela, ele apontou como bloqueador a rede `backend` sem saída; isso estava errado, porque o adendo §16 de `architecture-easypanel.md` deu saída ao `app` (`deploy/easypanel/compose.yml:36`).

## Parecer (resumo fiel)

**Veredito geral:** acerta a arquitetura (motor nativo + driver no backend), mas subestimava três pontos que mexem com dinheiro: a cobrança no vencimento depende do envio automático, as falhas do cron não avisam ninguém, e a chave de idempotência da D3 podia se repetir em menos de 24 h.

**Conclusões corretas:** fluxo da seção 1; herança de optin/optout, `MAX_TRIES`, tentativa manual e contador zerado após captura; cartão padrão, `detach()` só no portal; deduplicação depois da taxa, hash aleatório e trava de 1 s que não cobre o job; `getMethods()` vazio por padrão, driver por nome, upstream no id 69, saída de rede do `app`; lacunas do WHMCS (webhook sem autenticação, sem idempotência, PAN/CVV no servidor, cron e admin sem CVV).

**Erradas ou imprecisas:**

1. A cobrança no vencimento também depende de `auto_email_invoice`: sem ele a recorrente nasce rascunho e o cron só pega Enviada/Parcial.
2. "Aviso de falha: Nativo" estava errado: só o `SendRecurring` passa `send_email_on_failure`; cron e botão não avisam, a exceção é engolida, e o deploy usa `MAIL_MAILER: log`.
3. "Valor zero: Nativo" era impreciso: saldo entre R$ 0,01 e R$ 0,99 nunca é cobrado (`(int)` em `AutoBillInvoice.php:90`) e volta à fila todo dia.
4. Retentativa: a tentativa é gasta antes de achar o token; emissão e cron podem tentar no mesmo dia; o filtro de parciais em banco único não exige token.
5. `PENDING` envia recibo e dispara `PaymentWasCreated`; `completePendingPayment` não dispara evento.
6. Importar cartões: rota só para admin, `meta` obrigatório, token do WHMCS composto.
7. D1: cache `gateways` permanente no Redis, seeder que zera `visible`, e `public` em volume nomeado.
8. Webhook: rota pública com limite de 1000/min; reconsultar a cobrança é obrigatório.

**Faltou:** convivência WHMCS + Allberto (cobrança dupla entre sistemas); worker que morre no meio (fila não reexecuta); corrida webhook × `tokenBilling`; estorno e chargeback da Pagar.me na v1; cron em UTC; e-mail real; créditos aplicados antes da trava.

**Decisões:** concorda com D1, D2, D4 e D5 (com os critérios acima). Discorda da chave da D3: propõe o hash do `PaymentHash` para repetir a mesma execução e, entre execuções, trava por fatura + consulta do pedido, de preferência com trava no job `AutoBill`. Discorda de "testar no sandbox" na D6: a marcação de recorrência exige guardar a cobrança de origem por cartão e não é paridade com o WHMCS; especificar o armazenamento ou levar para a v1.1.

## Conferência no código (Opus)

Todos os itens acima foram conferidos e aceitos:

| Item | Evidência |
|---|---|
| Rascunho sem `auto_email_invoice` | `SendRecurring.php:80-91`; cron filtra status em `AutoBillCron.php:140` |
| Aviso de falha | `AutoBill.php:68-71`; despachos sem o parâmetro em `AutoBillCron.php:70,82` e `InvoiceController.php:775`; `compose.yml:30` |
| Saldo de centavos | `AutoBillInvoice.php:89-92` |
| Recibo e evento no `PENDING` | `BaseDriver.php:359,367`; `PaymentService.php:204-214` |
| Cache, seeder e volume | `StaticServiceProvider.php:151-159`; `PaymentLibrariesSeeder.php:113-115`; `compose.yml:34` |
| Fila sem reexecução | `config/queue.php:41` (`retry_after` 90.000.000) |
| Fuso | `config/app.php:71` (`SERVER_TIMEZONE`, padrão UTC; não definido no deploy) |
| Chave da D3 | contador zerado em `AutoBillInvoice.php:192,220-223`; hash gravado em `:151` |

Correção posterior: o item 5 estava incompleto. O Astra mostrou que o `save()` em `completePendingPayment` aciona o observer, que pode disparar o webhook de saída (`PaymentObserver.php:67-89`); só os eventos internos não se repetem. Ver [revisão Astra](astra-pagarme-mapeamento.md).

Acréscimo da conferência: os drivers carregam o JavaScript do portal por `@vite(...)` (ex.: `paytrace/pay_livewire.blade.php:77`). Por isso o levantamento propõe script inline, sem recompilar assets.
