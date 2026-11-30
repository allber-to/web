# Revisão CTO Opus — story 008 (rodada 2)

**Data:** 28/11/2026. **Modelo:** Opus 5.5, esforço alto, só leitura. **Objeto:** commit `f20e7be`. **Veredito:** REPROVADO (duas correções pontuais).

## Correções da rodada 1

1. Repetição com 4xx: resolvida (`TokenPayment.php:89-106`; só `failed` no corpo é recusa, `OrderPayment.php:28-31`).
2. Intenção desatualizada: resolvida só em parte. Hash gravado depois do UPDATE de outra cobrança (`AutoBillInvoice.php:76` x `:151`) escapa da marcação e cobra de novo.
3. Payment PENDING: resolvida (`TokenPayment.php:56`), mas com bloqueio novo (abaixo).
4. Ressalvas (401/403, captura excedente, mensagem de saldo alterado, `attempt_consumed`): resolvidas.

## Correções obrigatórias novas

1. Guarda de PENDING considera pagamentos excluídos (`Invoice::payments()` com `withTrashed`, `Invoice.php:401`; excluir não muda o status, `DeletePayment.php:70-71`): o admin exclui o PENDING travado e a fatura fica bloqueada para sempre. Filtrar `payments.is_deleted = false` e `paymentables.deleted_at` nulo em `TokenPayment.php:56`; teste.
2. Fechar a janela: sob a trava, exigir valor do hash igual ao valor cobrável atual em centavos (`partial > 0 ? partial : balance`, regra de `AutoBillInvoice.php:97`) em `TokenPayment.php:59-60`; teste com intenção preparada antes de pagar a parcial.

## Ressalvas para a 009–011

PENDING/processing trava a fatura até o webhook (008 não vai a produção sem a 009 ou procedimento manual); captura excedente só gera log (falta alerta e estorno manual); chave errada desliga auto-bill em 3 dias sem e-mail ao admin; validar listagem real e endereço omitido na 011.
