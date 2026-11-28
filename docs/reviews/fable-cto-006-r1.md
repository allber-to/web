# Revisão CTO Fable — story 006 (rodada 1)

**Data:** 28/11/2026. **Modelo:** Fable 5.2, esforço medium, só leitura. **Objeto:** commit `9d605e4` do backend e diff do frontend.

**Veredito:** APROVADO COM RESSALVAS. O critério 7 não bloqueia: a API administrativa devolve `config` descriptografado para qualquer gateway (`CompanyGatewayTransformer.php:71`, `CompanyGateway.php:269-271`).

## Correções obrigatórias

1. **CSRF pela rota GET nativa** (`CreditCard.php:31`). `routes/client.php:85` expõe `GET payment_methods/confirm` apontando para `store`, sem CSRF, e o token era lido também da query. Recusar quando não for POST e ler o token com `$request->post('pagarmetoken')`; teste de regressão.
2. **Lista fechada de bandeiras** (`Payload.php:84-87`). Bandeira fora da lista lança exceção depois de o cartão existir na Pagar.me, deixando cartão órfão a cada tentativa. Aceitar qualquer bandeira saneada; manter validação rígida de id, final e validade.

## Ressalvas não bloqueantes

- Endereço e telefone na cobrança: o WHMCS sempre envia `billing_address`; decidir antes da 007 (sugestão: exigir endereço completo com o `require_billing_address` nativo).
- Endereço parcial enviado só com `line_1`; enviar só completo.
- Chave de idempotência fixa por cliente no cadastro pode prender um erro 4xx em cache por 24 h; incluir hash do payload ou remover.
- `customer_id` reaproveitado nunca é atualizado com mudanças de cadastro.
- `Payload::order` só aceita `card_id`; a 007 precisa de CVV e de cartão novo por token, e falta validar BRL.
- `InvoiceLock` correto (empresa + fatura, 120 s contra 20 s de timeout).
- Seeder do setup inicial esconde o gateway até rodar `pagarme:ensure-gateway` (ligar na 010).
- `env()` no driver deve virar `config()`.
- Tabela `pagarme_customers` sem chave primária nem limpeza.
- `tokenizecard.js` sem SRI e com endpoint `mundipagg` v1; compatibilidade na 011.
- Frontend: entrada `pagarme` em `gatewaysDetails` é código morto; não compilado nem visto na tela.

## Paridade WHMCS

Documento validado antes da chamada (WHMCS não valida tamanho); cliente reaproveitado e sem dados fictícios (WHMCS recria e inventa telefone/endereço); só token chega ao servidor (WHMCS recebe PAN/CVV); remoção equivalente, mas falha remota não impede a remoção local.
