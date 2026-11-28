# Revisão CTO Opus — story 009, fase A (rodada 2)

**Data:** 28/11/2026. **Modelo:** Opus 5.5, esforço alto, só leitura. **Objeto:** commit `13f0fa8`. **Veredito:** APROVADO COM RESSALVAS, sem correção obrigatória.

**Correções da rodada 1:** erro de estorno 422 em `errors.invoices` (`Refund.php:93`; `Refund.tsx:84,229`; fora do logout de `request.ts:85-87`), coberto por `webhook.mjs` e `refund-browser.mjs` com o React real — resolvida. Trava do estorno liberada em `app()->terminating` (`InvoiceLock.php:57`, `Refund.php:90`), após o core salvar faturas, aplicações, cliente e Payment; falha no meio deixa intenção `confirmed` e webhook 503 sem dupla aplicação; ordem crescente, sem deadlock; pior caso ~75 s de HTTP dentro da lease de 120 s — resolvida. `ArgumentCountError`: defeito do runtime PHP 8.5.12 aarch64 com JIT tracing no FPM; contorno por `app()->instance()` com a data original do banco (`ApplicationDateResolver.php:21`), só nas requisições de webhook e estorno da Pagar.me; resultados iguais ao nativo — contornado. Alerta 5 sem falso positivo (`Webhook.php:216`). Webhooks de saída com `afterCommit` (`PaymentObserver.php:26`). Itens da fase B em `README-009.md:101`.

**Ressalvas:**
1. Verificação de build da 010 (obrigatória lá): fábrica numérica do Carbon via HTTP após aquecimento do FPM; `opcache.jit`; `PaymentApplicationDateResolver` resolvido por `app()` com as mesmas assinaturas; grupo "009A R1 data contábil" passando; mapa Nginx de `tests/Pagarme/http.php` fora da produção. Fora das rotas da Pagar.me o defeito continua (500 da exclusão manual da 008, relatórios/templates com `createFromTimestamp*`, estorno nativo de outros gateways).
2. `$owners` estático e liberação em `terminating` só valem em HTTP com PHP-FPM; em worker de fila ou Octane a trava ficaria órfã. Registrar no runbook.
3. Estorno do painel sem transação no core: falha no meio deixa contabilização parcial e webhook bloqueado; alerta e conferência manual na fase B.
4. Copiar para a story a lista da fase B do README.
