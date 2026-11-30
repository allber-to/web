# 006 — Gateway Pagar.me e cartão salvo

**Estado:** aprovada pelos CTOs (Fable e Astra, rodada 2, 28/11/2026); código em commits locais `9d605e4` e `35da673` do backend, sem push. **Épico:** [001 — Pagar.me](../epics/001-pagarme.md). **Complexidade:** M. **Depende de:** nenhuma.

**Valor:** Sem gateway e cartão salvo não existe cobrança recorrente: é a base do épico.

## Contexto

O Ninja resolve o driver pelo nome do provider (`CompanyGateway.php:224`) e só oferece um gateway que tenha linha em `gateways` e `case` em `Gateway::getMethods()`, cujo padrão é vazio (`Gateway.php:287`). O painel React monta o formulário de credenciais a partir de `fields` (`Credentials.tsx:154`). Detalhes no [levantamento](../pagarme-mapeamento.md), seções 2.2 e 4.

## Escopo

**Dentro:**

- Migração idempotente (precedente: `2026_03_25_194800_add_helcim_gateway.php`) que cria ou atualiza o gateway id 9001: provider `Pagarme`, nome "Pagar.me", `fields` com `secretKey`, `publicKey` e `statementDescriptor`, `visible = 1`, tipo padrão cartão. Ao final, invalida o cache `gateways` (`StaticServiceProvider.php:151-159`).
- `case 9001` em `Gateway::getMethods()`: cartão com `refund` e `token_billing` verdadeiros e a lista de eventos de webhook.
- `PagarmePaymentDriver` e `Pagarme/CreditCard` implementando `LivewireMethodInterface` (PayTrace e Square como referência; o `Sample` está desatualizado).
- Cliente HTTP da Core API v5: Basic Auth com a chave secreta, TLS verificado, timeouts, header `Idempotency-Key` opcional, nenhum log de corpo com dado de cartão.
- Base compartilhada pela 007 e pela 008: montagem do pedido em 1x (código ligado à fatura, valor em centavos igual a `amount_with_fee` do `PaymentHash`, descritor, `metadata` com fatura e hash, `Idempotency-Key` igual ao hash do `PaymentHash`) e trava por fatura no Redis.
- Portal → Métodos de pagamento → adicionar cartão: tokenização no navegador com a chave pública, pelo script oficial da Pagar.me, carregado inline na view (sem `@vite`). O servidor cria o cliente na Pagar.me (reaproveita `gateway_customer_reference` se o cliente já tiver) e o cartão a partir do token, e grava `ClientGatewayToken` com `token` = `card_id`, `gateway_customer_reference` = `customer_id` e `meta` com bandeira, final e validade. Todo cartão novo vira padrão, como no helper nativo (`BaseDriver.php:440-445`).
- CPF/CNPJ lido de `id_number`, com `vat_number` como alternativa. Sem documento: mensagem para completar o cadastro e nenhuma chamada à API. Telefone e endereço do cliente quando houver, sem inventar valores.
- Remoção pelo portal chama `detach()`, que apaga o cartão na Pagar.me. Se a Pagar.me falhar, o portal apaga o registro local assim mesmo (`PaymentMethodController.php:141-154`); a falha fica no log.
- Tipo de log próprio (constante no driver, sem alterar `SystemLog.php`).
- Frontend (`allber-to/web`): nome do tipo de log em `src/pages/settings/system-logs/SystemLog.tsx` e nome/logo em `gatewaysDetails`.

**Fora:** pagamento (007), cobrança automática (008), webhook e estorno (009), imagem (010). A remoção pelo painel admin continua apagando só o registro local, como no Ninja; documentar.

## Critérios de aceite

1. **Dado** o backend com a migração aplicada, **quando** o admin abre "Novo gateway" no painel, **então** "Pagar.me" aparece com chave secreta, chave pública e descritor, e salvar persiste as credenciais criptografadas.
2. **Dado** um cliente com documento e o gateway ativo, **quando** ele cadastra um cartão no portal, **então** número e CVV não chegam ao servidor (só o token) e o cartão aparece no portal e no painel com bandeira e final.
3. **Dado** um cliente sem CPF/CNPJ, **quando** tenta cadastrar cartão, **então** vê a mensagem para completar o cadastro e nenhuma requisição sai para a Pagar.me.
4. **Dado** um cliente que já existe na Pagar.me, **quando** cadastra outro cartão, **então** o mesmo `customer_id` é reaproveitado.
5. **Dado** um cartão salvo, **quando** o cliente o remove pelo portal, **então** ele é apagado na Pagar.me e localmente.
6. **Dado** o gateway 9001, **quando** a suíte roda, **então** um teste confirma que `getMethods()` devolve cartão com `token_billing` e `refund`.
7. **Dado** os fluxos de teste concluídos com cartão de teste, **quando** se procura o número, o CVV e a chave secreta em logs, banco e respostas do portal, **então** nada é encontrado (a chave criptografada no banco e a devolvida ao administrador pela API de edição de gateways são comportamento nativo do Ninja para qualquer gateway, aceito pelos dois CTOs).
8. **Dado** a migração já aplicada, **quando** roda de novo, **então** não duplica o gateway nem altera credenciais salvas.
9. **Dado** um cliente com cartão padrão, **quando** cadastra um cartão novo, **então** o novo passa a ser o padrão.

## Testes

Unitários do cliente HTTP e do mapeamento de respostas, com HTTP simulado; teste do `getMethods`; fluxo do portal com a Pagar.me simulada. Integração real fica para a 011.

## Riscos

- Script e endpoint de tokenização devem ser conferidos na documentação v5 no momento da implementação.
- Falha parcial: cliente criado na Pagar.me e cartão recusado. Guardar o `customer_id` para reaproveitar e mostrar o motivo da recusa.
- A 010 só verifica cache e visibilidade; quem implementa é esta story.

## Pronto quando

Critérios de aceite atendidos com evidência; testes da story passando; revisão do Fable aceita; nenhuma credencial ou dado de cartão em código, log ou evidência; levantamento e docs atualizados se o comportamento mudar.

## Arquivos

Backend (`allberto-backend`, branch `luizstay/feat-pagarme`):

- `app/Models/Gateway.php`
- `app/Console/Commands/PagarmeEnsureGateway.php`
- `app/PaymentDrivers/Pagarme/ApiClient.php`
- `app/PaymentDrivers/Pagarme/ApiException.php`
- `app/PaymentDrivers/Pagarme/CreditCard.php`
- `app/PaymentDrivers/Pagarme/GatewayRegistration.php`
- `app/PaymentDrivers/Pagarme/InvoiceLock.php`
- `app/PaymentDrivers/Pagarme/Payload.php`
- `app/PaymentDrivers/PagarmePaymentDriver.php`
- `config/pagarme.php`
- `database/migrations/2026_11_28_000006_add_pagarme_gateway.php`
- `database/migrations/2026_11_28_000007_add_primary_key_to_pagarme_customers.php`
- `resources/views/portal/ninja2020/gateways/pagarme/authorize.blade.php`
- `resources/views/portal/ninja2020/gateways/pagarme/unavailable.blade.php`
- `tests/Pagarme/README.md`
- `tests/Pagarme/browser.mjs`
- `tests/Pagarme/evidence.txt`
- `tests/Pagarme/frontend.patch`
- `tests/Pagarme/frontend-evidence.txt`
- `tests/Pagarme/integration.php`
- `tests/Pagarme/pure.php`
- `tests/Pagarme/run.py`
- `tests/Pagarme/stub.mjs`

Frontend (`stingaree`, branch `luizstay/feat-ninja-web-ui`), aplicado e mantido sem commit:

- `src/pages/clients/show/components/Gateways.tsx`
- `src/pages/clients/show/components/GatewayTypeIcon.tsx`
- `src/pages/settings/gateways/create/Create.tsx`
- `src/pages/settings/system-logs/SystemLog.tsx`
- `tests/unit/gateway-type-icon.test.ts`

O diff atualizado também está em `allberto-backend/tests/Pagarme/frontend.patch`. Relatório e evidências em `tests/Pagarme/README.md`, `tests/Pagarme/evidence.txt` e `tests/Pagarme/frontend-evidence.txt` do backend. Este documento permanece no working tree do frontend.

## Registro de mudanças

- 28/11/2026: criada como rascunho a partir do [levantamento](../pagarme-mapeamento.md).
- 28/11/2026: GO do Fable (nota 7,5) com correções aplicadas: todo cartão novo vira padrão; pedido e trava por fatura como base comum; falha do `detach`; critérios de migração reexecutada e de busca de dados sensíveis. Estado: pronta.
- 28/11/2026: backend da 006 implementado e validado com PHP 8.3 e stack oficial isolada + stub; migração/cache, cadastro, reutilização, padrão, remoção, falhas, documento e trava Redis testados. PAN/CVV/segredo em texto claro ausentes no banco/logs/portal; critério 7 não integral por retorno nativo de credenciais na API administrativa. Frontend entregue como patch, sem aplicação; revisão do Fable e homologação real pendentes. Relatório em `allberto-backend/tests/Pagarme/README.md`; commit local `9d605e42f6c0a0046cf6bbb7af49fb2848b87509`.
- 28/11/2026: rodada 1 de CTO: Fable aprovou com ressalvas, Astra reprovou. Critério 7 esclarecido; correções de CSRF e bandeiras enviadas ao desenvolvedor.
- 28/11/2026: rodada de correção após CTOs, commit local backend `35da6735d61f8d8e5ac4448c64bd7f2081b2bfbf`. CSRF: `authorizeResponse` recusa qualquer método diferente de POST antes de efeitos e lê `pagarmetoken` somente do corpo; rota GET nativa preservada. Regressões no navegador: GET/HEAD retornam 405, POST sem CSRF é rejeitado pelo fluxo nativo (302/mensagem de token expirado) e token somente na query é ignorado, sempre sem chamadas ao stub nem tokens criados. Bandeiras abertas saneadas (`[a-z0-9 _-]`, minúsculas, até 30 caracteres, `unknown` quando vazias), mantendo id/final/validade estritos; painel exibe texto sem ícone e mapeia Amex para American Express. Entrada morta de `gatewaysDetails` removida, sem assets novos.
- 28/11/2026: recomendações pequenas concluídas: endereço somente completo, com número/complemento preservados quando existentes; URL via `config/pagarme.php` e `config()`, testada com `config:cache`; idempotência de cliente inclui hash do payload; migração adicional cria chave primária composta em `pagarme_customers`, preservando dados existentes no rollback/reaplicação. Nenhum novo arquivo do core alterado; pagamento permanece fora do escopo.
- 28/11/2026: validação final da correção: `PLAYWRIGHT_MODULE=/Users/luizgustavoavila/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs python3 tests/Pagarme/run.py` terminou com **exit 0**, incluindo as novas regressões e auditoria sem PAN/CVV/segredo em texto claro. Frontend em cópia temporária com `node:22` (22.23.5): `npm ci --no-audit --no-fund`, `npx tsc --noEmit --incremental false` e `npm run lint` com **exit 0** (1.787 arquivos); `npm test -- tests/unit/gateway-type-icon.test.ts` com **2 testes aprovados** (Visa, Elo, Amex e fallback). Cópia removida; workspace sem `node_modules`. Frontend e documentação permanecem sem commit. Evidências no backend em `tests/Pagarme/evidence.txt`, `tests/Pagarme/frontend-evidence.txt` e `tests/Pagarme/README.md`; `frontend.patch` atualizado. Pendentes: nova revisão dos CTOs, validação visual do painel completo e homologação real da 011. Sem push, PR, release, deploy ou acesso a WHMCS/cPanel/EasyPanel/API real da Pagar.me.
- 28/11/2026: rodada 2 de CTO: Fable e Astra aprovaram com ressalvas, sem correção obrigatória. Ressalvas levadas para 007, 008, 010 e 011.
