# Revisão CTO Opus — story 009, fase A (rodada 1)

**Data:** 28/11/2026. **Modelo:** Opus 5.5, esforço alto, só leitura. **Objeto:** commit `bd6065a`. **Veredito:** REPROVADO (uma correção obrigatória, pontual; lógica de dinheiro correta).

**Critérios:** 1, 2, 3, 5, 6, 7 atendidos (`Webhook.php:22-212`, `OrderPayment.php:28-37`, `Refund.php:66-84`). 4 não atendido em "o painel mostra o erro": `PaymentRefundFailed` responde HTTP 401 (`PaymentRefundFailed.php:48`); o React (`request.ts:85-87`) recarrega e limpa o localStorage, deslogando o admin; `Refund.tsx:84` só trata 422. Core: só `Gateway.php`; logs sem PAN/CVV/segredo/corpo bruto.

**Seções acrescentadas à story:** fiéis, faltando: parcela com auto-bill desligado pode ficar sem cobrança; item da r3 "parcial maior que o saldo bloqueia sempre"; cabeçalho ainda "pronta".

**Correção obrigatória:** erro de estorno deve gerar 4xx ≠ 401 (ex.: `ValidationException` 422) sem alterar o core; asserções da suíte exigindo esse status com mensagem segura e saldo/refunded inalterados; teste de navegador clicando em reembolso no React, erro visível e sessão preservada.

**Ressalvas:**
- `ArgumentCountError`: provável `PaymentApplicationDateResolver.php:37` → `Carbon/Traits/Creator.php:587`; linha sempre executada (cast `timestamp` de `Paymentable.created_at`); intermitente só em HTTP sugere estado global do Carbon (`MakesDates.php:119`, `Helpers.php:181`) ou versão do Carbon. Hipótese não confirmada. Comportamento seguro (transação, rollback, 503); aceitável se a fase B reprocessar via CLI e alertar falha repetida.
- Processo morre após confirmação remota do estorno: bloqueio permanente; fase B deve alertar intenção confirmada com alvo maior que o local e intenção não confirmada parada, liberando após GET que confirme nada estornado.
- `webhook_unmatched_order`, `webhook_ambiguous_order`, `webhook_incompatible_*` devem entrar no e-mail da fase B (charge nova por reprocessamento é dinheiro recebido e não registrado).
- Falso alerta 5 quando estorno do painel é confirmado só pelo webhook.
- Estorno só local antes do estorno pelo gateway bloqueia o deste pagamento: registrar.
- Rota aceita 1000 req/min por IP; webhook forjado com ID válido gera GET à Pagar.me com a chave do lojista.
- `Payment::delete()` dentro da transação revertida pode notificar assinantes de webhook de saída sobre exclusão que não ocorreu: conferir se espera o commit.
