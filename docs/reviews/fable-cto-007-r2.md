# Revisão CTO Fable — story 007 (rodada 2)

**Data:** 28/11/2026. **Modelo:** Fable 5.2, só leitura. **Objeto:** commit `3d663ec`. **Veredito:** APROVADO.

1. Salvar cartão não derruba o Payment — resolvida (`PortalPayment.php:187-217`, salvamento após o commit em try/catch com log).
2. Falha antes do pedido — resolvida (`orderStarted` em `:157`; `UNCERTAIN` só depois do envio, `:104-110`).
3. Descritor — resolvida (`Payload.php:149,161`).

Ressalvas não impeditivas: 401/403 mostra ao pagador "Não foi possível autenticar na Pagar.me" (preferir texto genérico); cartão não salvo após pagamento não avisa o cliente (conferir `last_transaction.card.id` na 011). Seguem válidas: `card_token` e telefone em conta PSP (011), tentativa `uncertain` sem expiração (009).
