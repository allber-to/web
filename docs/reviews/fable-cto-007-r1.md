# Revisão CTO Fable — story 007 (rodada 1)

**Data:** 28/11/2026. **Modelo:** Fable 5.2, esforço medium, só leitura. **Objeto:** commit `0168183` do backend.

**Veredito:** APROVADO COM RESSALVAS, condicionado a três correções. Critérios 1–8 atendidos; dinheiro, segurança e core corretos, salvo a correção 1.

## Correções obrigatórias

1. **`PortalPayment.php:191-195`:** salvar o cartão dentro da transação do Payment pode impedir o registro de uma charge já paga (`Payload::card()` lança se a resposta não trouxer o cartão completo). Gravar o Payment mesmo se o cartão não for salvo.
2. **`PortalPayment.php:139-145` e `:99-103`:** falhas antes do `createOrder` (cliente recusado, token malformado) mostram "aguarda confirmação, não tente novamente" sem nada ter sido cobrado. Converter em erro com mensagem segura; reservar `UNCERTAIN` para depois da chamada do pedido.
3. **`Payload.php:159` e `PortalPayment.php:145`:** descritor enviado vazio e sem limite. Omitir quando vazio e cortar em 13 caracteres, como o WHMCS (`pagarme.php:1597-1601`).

## Ressalvas

- `card_token` no pedido só vale para contas Gateway; a doc recomenda `card_id` a contas PSP. Não é risco de dinheiro (falha antes de cobrar), mas impediria todo cartão novo em produção. Há indício de conta PSP (o WHMCS cria o cartão e cobra por `card_id`). Confirmar o modelo da conta antes da 011; se PSP, token → `createCard` → `card_id`.
- Contas PSP exigem `customer` completo com telefone; validar na 011.
- Tentativa `uncertain` não expira e depende da 009; 429 também cai nela.
- Eventos e e-mail do `createPayment` disparam dentro da transação.
- Consulta de `uncertain` varre JSON sem índice.
- Sem limite contra teste de cartões; `tokenizecard.js` sem SRI; checkout com várias faturas não exercitado.

## Paridade WHMCS

Cartão salvo no mesmo formato (`customer_id`, `card_id`, `card.cvv`, `billing_address`, descritor, 1x), com CVV sempre exigido no portal. Cartão novo por token em vez de PAN no servidor. Endereço incompleto bloqueia em vez de inventar. Pedido acrescenta `code`, `currency`, idempotência e metadata. Resultados equivalentes; falha de comunicação vira `uncertain` com bloqueio em vez de recusa.
