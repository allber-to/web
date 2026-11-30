# Revisão CTO Fable — story 006 (rodada 2)

**Data:** 28/11/2026. **Modelo:** Fable 5.2, esforço medium, só leitura. **Objeto:** commit `35da673` e working tree do frontend.

**Veredito:** APROVADO COM RESSALVAS. Nenhuma correção obrigatória nova.

## Correções da rodada 1

1. CSRF — resolvida: `CreditCard.php:31` recusa não-POST com 405 antes de qualquer efeito; `:36` lê o token só do corpo; regressão em `browser.mjs:135-159`.
2. Bandeiras — resolvida: `Payload.php:85-86,98` saneia; id, final e validade continuam estritos.
3. Bandeira no painel — resolvida: `GatewayTypeIcon.tsx:100` (amex) e `:289` (texto); sem regressão nos outros usos.

Recomendadas (endereço só completo, `config/pagarme.php`, idempotência com hash, chave primária) corretas.

## Ressalvas para as próximas stories

- Migração `000007` sem guarda de reexecução: mover a chave primária para a `000006` (nada foi implantado) ou proteger com `Schema::hasIndex`, até a 010.
- Endereço: enviar só com UF de 2 letras e CEP de 8 dígitos; validar no sandbox (011).
- `billing_address` na cobrança (007): decidir se cliente sem endereço completo pode pagar.
- Idempotência de respostas 4xx a confirmar no sandbox (011).
- `JsonException` em `CreditCard.php:70` fora do `catch`.
- Texto cru da bandeira no painel (cosmético).
- Abertas: `customer_id` nunca atualizado; `Payload::order` só com `card_id` e sem validar BRL (007); `ensure-gateway` após seeders (010); `tokenizecard.js` v1 sem SRI (011); validação visual do painel.
