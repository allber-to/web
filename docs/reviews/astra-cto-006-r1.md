# Revisão CTO Astra — story 006 (rodada 1)

**Data:** 28/11/2026. **Modelo:** GPT-6-Astra, sessão nova, só leitura. **Objeto:** commit `9d605e4` do backend e diff do frontend.

**Veredito: REPROVADO**

**Correções obrigatórias**

1. **P1 — CSRF no cadastro.** [CreditCard.php:29](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/CreditCard.php:29) aceita qualquer método HTTP e lê `pagarmetoken` também da query. A rota GET [client.php:85](/Users/luizgustavoavila/orca/projects/allberto-backend/routes/client.php:85) chama esse mesmo fluxo. Assim, `/client/payment_methods/confirm?method=1&pagarmetoken=...` pode cadastrar um cartão e torná-lo padrão na sessão da vítima sem validação CSRF. **Exigir POST no driver antes de qualquer operação e ler o token do corpo**, preservando a rota compartilhada. Acrescentar regressões: GET/HEAD sem efeitos e POST sem CSRF rejeitado.

2. **P2 — Bandeiras ausentes no painel; critério 2 parcial.** [Gateways.tsx:209](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/src/pages/clients/show/components/Gateways.tsx:209) exibe a bandeira exclusivamente pelo ícone. O driver aceita `elo`, `hipercard`, `amex` etc., mas [GatewayTypeIcon.tsx:285](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/src/pages/clients/show/components/GatewayTypeIcon.tsx:285) devolve vazio para esses valores; American Express espera `american_express`. **Adicionar identificação textual quando faltar ícone e compatibilizar Amex**, verificando Visa, Elo e Amex. A alternativa menor é texto, sem criar novos assets.

Conferência dos nove aceites:

| Critério | Resultado e evidência |
|---|---|
| 1 | Atendido no código: registro/campos em [GatewayRegistration.php:13](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/GatewayRegistration.php:13); criptografia em [CompanyGateway.php:239](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Models/CompanyGateway.php:239). UI administrativa não exercitada. |
| 2 | Parcial: formulário sem nomes para PAN/CVV e envio separado do token em [authorize.blade.php:8](/Users/luizgustavoavila/orca/projects/allberto-backend/resources/views/portal/ninja2020/gateways/pagarme/authorize.blade.php:8); falta exibir algumas bandeiras. |
| 3 | Atendido: documento verificado na view e novamente antes da API, [CreditCard.php:21](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/CreditCard.php:21) e linha 33. |
| 4 | Atendido: reutilização e persistência anterior ao cartão em [CreditCard.php:64](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/CreditCard.php:64), inclusive após recusa. |
| 5 | Atendido conforme escopo: DELETE remoto em [PagarmePaymentDriver.php:95](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/PagarmePaymentDriver.php:95), exclusão local em [PaymentMethodController.php:151](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Http/Controllers/ClientPortal/PaymentMethodController.php:151). |
| 6 | Atendido: capacidades verificadas em [pure.php:40](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/pure.php:40). |
| 7 | Parcial literalmente; exceção administrativa não bloqueante, explicada abaixo. |
| 8 | Atendido: migração idempotente; repetição, cache e credenciais conferidos em [integration.php:23](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/integration.php:23). |
| 9 | Atendido: usa o helper nativo que redefine o padrão, [BaseDriver.php:440](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/BaseDriver.php:440). |

**Ressalvas não bloqueantes**

O retorno administrativo de `secretKey` **não bloqueia esta story**: decorre do contrato nativo em [CompanyGatewayTransformer.php:71](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Transformers/CompanyGatewayTransformer.php:71). Registrar a exceção no critério 7; não alterar esse contrato isoladamente. O cliente HTTP preserva TLS, Basic Auth, timeouts e erros sem corpos; logs novos registram somente operação/status. A titularidade está protegida pelo cliente autenticado no cadastro, pelo request de exclusão e pela conferência adicional em [PagarmePaymentDriver.php:90](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/PagarmePaymentDriver.php:90).

A base está consistente com a 006: [Payload.php:100](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Payload.php:100) usa `amount_with_fee`, centavos, 1x, descritor, metadados e hash como idempotência; [InvoiceLock.php:9](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/InvoiceLock.php:9) trava por empresa/fatura. As 007/008 ainda precisam aplicar essas primitivas, reconferir saldo e impedir novas tentativas com resultado incerto.

Resolução por provider, interface Livewire, métodos, migração/cache e descoberta do comando estão corretos. `ensure-gateway` precisa entrar após seeders na 010. Apenas `Gateway.php` mudou no core. O diff React é pequeno e coerente para identificação/logs, mas incompleto quanto às bandeiras.

**Paridade WHMCS**

Cliente: mantém nome, e-mail, documento, tipo e endereço; acrescenta `code`/`document_type` e usa o nome cadastral.  
Documento: `id_number`→`vat_number` substitui campo personalizado→Tax ID; telefone/endereço fictícios são deliberadamente omitidos.  
Cartão: tokenização no navegador substitui PAN/CVV no servidor; reutilizar `customer_id` melhora o WHMCS, que chama `createCustomer` novamente ([pagarme.php:1440](/Users/luizgustavoavila/Downloads/pagarme-review-20261128/modules/gateways/pagarme.php:1440)).  
Remoção: mesmo DELETE; falha remota retorna recusa no WHMCS, enquanto o Ninja exclui localmente e registra a falha. Administração permanece apenas local.

Não reexecutei suítes nem validei UI/sandbox; revisão exclusivamente local, sem alterações ou rede.  
Risco bloqueante: cadastro e troca de cartão padrão por CSRF até a correção.