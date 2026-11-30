# Revisão Astra — mapeamento Pagar.me

**Data:** 28/11/2026. **Modelo:** GPT-6-Astra via Codex CLI 0.171.0, esforço xhigh, sandbox só leitura, sem rede. **Escopo:** `docs/pagarme-mapeamento.md` já com as correções do Fable, conferindo o backend 5.13.49 (commit `15ea35e`), o módulo WHMCS de produção e o deploy. A primeira execução não revisou nada: ficou parada aguardando a entrada padrão até o limite de 30 minutos. A segunda rodou com a entrada fechada.

## Parecer (resumo fiel)

**Veredito geral:** acerta a arquitetura, mas ainda subestimava riscos de repetição, estorno e pagamentos pendentes.

**Conclusões corretas:** todas as linhas das seções 2.1 a 2.4 na classificação, com ressalvas em vencimento, retentativa, análise antifraude, estorno, recusa e log.

**Erradas ou imprecisas:**

1. "Toda cobrança automática depende de e-mail real": o cron não verifica transporte de e-mail; depende de a fatura estar Enviada.
2. "Parciais usam o vencimento da parcial": há duas consultas independentes que podem selecionar a mesma fatura.
3. "Vencimento, D+1 e D+2" e "religar zera o contador": o calendário não é garantido; o contador zera na captura ou no desligamento por esgotamento. Worker morto após o incremento pode deixar 3 tentativas com auto-bill ligado, fora do alerta proposto.
4. **Discorda da correção do Fable** de que `completePendingPayment` não dispara evento: o `save()` aciona o observer, que pode emitir o webhook de saída de pagamento atualizado.
5. Estorno é "Parcial + Driver": com `success=false`, o Ninja já somou o estorno e ajustou faturas antes de lançar o erro.
6. O helper `processUnsuccessfulTransaction` fixa o tipo de log PayTrace.

**Faltou:** trava cobrindo portal, cron, webhook e estorno (créditos são do cliente); validar empresa, cliente, gateway, cartão, valor e moeda no retorno do portal; `PENDING` também dispara `InvoiceWasPaid` e o workflow da fatura; conferir conta, ambiente e titularidade ao importar cartões; manter proteção contra teste de cartões.

**Decisões:** D2 — contar tentativa na reversão não basta, porque cada `PENDING` devolvido zera o contador. D3 — persistir a tentativa antes da chamada e bloquear nova cobrança enquanto o resultado estiver incerto; timeout não prova `PENDING`. D6 — não adiar a marcação de recorrência só porque o WHMCS não envia; validar a exigência. Concorda com D1 e D4; D5 precisa dos alertas ampliados.

## Conferência no código (Opus)

| Item | Veredito | Evidência |
|---|---|---|
| Dependência do estado Enviada, não do e-mail | Aceito | `AutoBillCron.php:136-153` não consulta transporte |
| Consultas sobrepostas | Aceito | `AutoBillCron.php:54-64` e `:136-153` admitem Parcial |
| Contador e fatura presa | Aceito | `AutoBillInvoice.php:114,192,220-223` |
| Observer no `completePendingPayment` | Aceito; corrige o Fable | `PaymentService.php:204-214`, `PaymentObserver.php:67-89` |
| Estorno com falha | Aceito | `RefundPayment.php:140-145` soma antes de checar; `:92-93` só lança no fim |
| Log como PayTrace | Aceito | `BaseDriver.php:524` |
| `InvoiceWasPaid` no `PENDING` | Aceito | `BaseDriver.php:290`; workflow em `UpdateInvoicePayment.php:93` |
| Validação do retorno do portal | Aceito | `PaymentResponseRequest.php` exige só `company_gateway_id` e `payment_hash` |
| Teste de cartões | Aceito | só `throttle:10,1` no cadastro (`PaymentMethodController.php:38`) |
| D2, D3 | Aceitos | `AutoBillInvoice.php:132,188-194` |
| D6 | Divergência com o Fable mantida | pendente de confirmação com a Pagar.me |
