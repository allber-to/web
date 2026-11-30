# Revisão CTO Astra — story 006 (rodada 2)

**Data:** 28/11/2026. **Modelo:** GPT-6-Astra, sessão nova, só leitura. **Objeto:** commit `35da673` e working tree do frontend.

**Veredito: APROVADO COM RESSALVAS**

**Correções da rodada 1**

- **CSRF — resolvida.** [CreditCard.php:31](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/CreditCard.php:31) exige POST antes dos efeitos e lê o token exclusivamente do corpo. [browser.mjs:136](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/browser.mjs:136) verifica GET/HEAD, POST sem CSRF e token somente na query, sem chamadas remotas nem cartões criados.
- **Lista fechada de bandeiras — resolvida.** [Payload.php:85](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Payload.php:85) aceita bandeiras saneadas, limita a 30 caracteres e usa `unknown` quando necessário; preserva as validações de identificador, final e validade.
- **Bandeiras no painel — resolvida.** [GatewayTypeIcon.tsx:100](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/src/pages/clients/show/components/GatewayTypeIcon.tsx:100) compatibiliza Amex; o fallback textual na linha 289 identifica Elo, Hipercard e outras. [gateway-type-icon.test.ts:7](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/tests/unit/gateway-type-icon.test.ts:7) cobre Visa, Amex e fallback.
- **Endereço parcial — resolvida.** [Payload.php:64](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Payload.php:64) exige os cinco campos preenchidos; complemento permanece opcional, sem valores inventados.
- **Configuração — resolvida.** [config/pagarme.php:4](/Users/luizgustavoavila/orca/projects/allberto-backend/config/pagarme.php:4) centraliza a URL, consumida por `config()` no driver, com evidência de funcionamento após `config:cache`.
- **Idempotência do cliente — resolvida.** [CreditCard.php:70](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/CreditCard.php:70) inclui escopo e payload no hash: repetição mantém a chave; cadastro corrigido muda.
- **Chave primária — resolvida.** [2026_11_28_000007_add_primary_key_to_pagarme_customers.php:11](/Users/luizgustavoavila/orca/projects/allberto-backend/database/migrations/2026_11_28_000007_add_primary_key_to_pagarme_customers.php:11) preserva a unicidade composta; rollback/reaplicação têm verificação de preservação dos dados.
- **Entrada morta do frontend — resolvida.** [Create.tsx:498](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/src/pages/settings/gateways/create/Create.tsx:498) identifica o provider diretamente e apresenta Pagar.me.

Não identifiquei regressão bloqueante nas recomendações aplicadas. O critério 7 esclarecido corresponde ao contrato administrativo nativo.

**Correções obrigatórias novas**

**Ressalvas para as próximas stories**

A referência WHMCS local confirma a sequência cliente/cartão e DELETE. Permanecem as diferenças aceitas: tokenização no navegador, reutilização do cliente e exclusão local mesmo quando a remoção remota falha.

Nas 007/008: definir endereço/telefone obrigatórios, validar BRL, contemplar CVV/cartão novo, atualização cadastral remota e reconciliação de resultados incertos. Na 010: executar `ensure-gateway` após seeders e definir limpeza das referências. Na 011: homologar tokenização real e validar visualmente o painel.

Não reexecutei suítes; conferi código e evidências, considerando os 27 PASS informados pelo coordenador. Risco remanescente: integração real e paridade da cobrança ainda pendentes.