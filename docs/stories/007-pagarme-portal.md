# 007 — Pagamento pelo portal do cliente

**Estado:** aprovada pelos CTOs (Astra na rodada 1, Fable na rodada 2, 28/11/2026); commits locais `0168183` e `3d663ec` do backend, sem push. **Épico:** [001 — Pagar.me](../epics/001-pagarme.md). **Complexidade:** M. **Depende de:** 006.

**Valor:** O cliente novo paga a primeira fatura e deixa o cartão salvo para as próximas, sem atendimento manual.

## Contexto

O portal (`api.allber.to`) cria o `PaymentHash` e chama a tela do driver. A requisição genérica de retorno só exige `company_gateway_id` e `payment_hash` (`PaymentResponseRequest.php`), então a validação do resto é do driver. Decisão do proprietário: na área do cliente, pagar com cartão salvo exige CVV.

## Escopo

**Dentro:**

- Pagar com cartão novo, tokenizado no navegador com CVV, e opção de salvar conforme `token_billing` do gateway.
- Pagar com cartão salvo exigindo CVV. O CVV vai só na requisição de pagamento, nunca é gravado nem logado. Se a Pagar.me oferecer tokenização só do CVV, usar.
- Pedido e trava pela base da 006.
- Resposta `paid`: pagamento concluído com `transaction_reference` = id da charge e valor devolvido pela Pagar.me (não presumir igual ao saldo, D4). `processing`/`pending`: pagamento pendente (D2). Recusa: mensagem em português a partir do motivo da Pagar.me, sem criar pagamento.
- Validar no retorno: o gateway é o Pagar.me, o cartão é do cliente e do gateway, valor e moeda (BRL) batem com o `PaymentHash`.
- Quando o cartão é salvo ao pagar, gravar no `meta` do token a charge de origem (D6).

**Fora:** parcelamento, cobrança automática (008), webhook (009).

## Critérios de aceite

1. **Dado** fatura aberta e cartão novo, **quando** o cliente paga com sucesso, **então** a fatura fica paga, o pagamento referencia a charge e a Pagar.me recebeu um pedido em 1x com o valor exato.
2. **Dado** cartão salvo, **quando** o cliente tenta pagar sem CVV, **então** o formulário não envia; **e dado** uma requisição sem CVV que contorne o navegador, **então** o servidor recusa sem chamar a Pagar.me. Com CVV, a cobrança usa `card_id` e CVV.
3. **Dado** recusa do emissor, **quando** o cliente paga, **então** vê um motivo compreensível, a fatura continua aberta e nenhum pagamento é criado.
4. **Dado** resposta em análise, **quando** o cliente paga, **então** o pagamento fica pendente e a confirmação depende do webhook (009).
5. **Dado** requisição com cartão de outro cliente, outro gateway ou valor adulterado, **então** ela é recusada sem chamar a Pagar.me.
6. **Dado** clique duplo no botão de pagar, **então** só uma cobrança é feita.
7. **Dado** pagamentos de teste com CVV, **quando** se procura o CVV de teste em logs, banco e respostas, **então** nada é encontrado.
8. **Dado** cartão salvo ao pagar, **então** o `meta` do token guarda a charge de origem.

## Testes

Fluxos do portal com a Pagar.me simulada: sucesso, recusa, análise, adulteração, clique duplo. Integração real na 011.

## Riscos

CVV do cartão salvo passa pela memória do servidor, como no WHMCS atual; manter fora de logs e de exceções.

## Pronto quando

Critérios de aceite atendidos com evidência; testes da story passando; revisão do Fable aceita; nenhuma credencial ou dado de cartão em código, log ou evidência; levantamento e docs atualizados se o comportamento mudar.

## Arquivos

No backend (`/Users/luizgustavoavila/orca/projects/allberto-backend`):

- `app/PaymentDrivers/PagarmePaymentDriver.php` — entrada do pagamento.
- `app/PaymentDrivers/Pagarme/PortalPayment.php` — validação, trava, tentativa persistida, cobrança e Payment; na rodada 1, cartão salvo após o commit do Payment, log seguro de falha e distinção entre erro anterior ao pedido e tentativa incerta.
- `app/PaymentDrivers/Pagarme/DeclineReason.php` — mensagens seguras em português.
- `app/PaymentDrivers/Pagarme/ApiClient.php`, `Payload.php` e `CreditCard.php` — pedido, token/CVV/endereço, reutilização do cliente/cartão e correção de `JsonException`; na rodada 1, `Payload.php` omite descritor vazio e limita a 13 caracteres.
- `database/migrations/2026_11_28_000006_add_pagarme_gateway.php` — chave primária composta consolidada; `2026_11_28_000007_add_primary_key_to_pagarme_customers.php` removida.
- `resources/views/portal/ninja2020/gateways/pagarme/{pay,pay_script,payment,card_fields,authorize}.blade.php` — Livewire, fluxo nativo e campos compartilhados; `unavailable.blade.php` removida.
- `tests/Pagarme/{run.py,stub.mjs,browser.mjs,pure.php,integration.php}` — regressão 006 e critérios da 007; na rodada 1, respostas `paid` sem cartão completo, falhas anteriores ao pedido com nova tentativa no mesmo hash e descritor opcional/limitado.
- `tests/Pagarme/README.md`, `README-007.md`, `evidence-007.txt` e `evidence-007-r1.txt` — reprodução, decisões, limitações, documentação oficial e saídas integrais da implementação e da correção.

Nenhuma alteração no React. Nenhuma alteração adicional no core; `app/Models/Gateway.php` mantém somente o diff da 006.

## Registro de mudanças

- 28/11/2026: criada como rascunho a partir do [levantamento](../pagarme-mapeamento.md).
- 28/11/2026: GO do Fable (nota 7) com correções aplicadas: servidor recusa cartão salvo sem CVV; charge de origem gravada no token; valor devolvido pela Pagar.me. Estado: pronta.
- 28/11/2026: implementado pagamento com cartão novo tokenizado e cartão salvo com CVV obrigatório; endereço brasileiro válido obrigatório antes de chamar a API; BRL, valor, gateway e titularidade conferidos. Pedido em 1x com idempotência pelo PaymentHash e charge como referência. `paid` usa o valor retornado, inclusive captura parcial inferior à taxa; `processing`/`pending` criam Payment PENDING com a semântica nativa de baixa/eventos (D2).
- 28/11/2026: adicionadas trava por fatura com releitura de saldo e tentativa incerta persistida (D3); recusas traduzidas sem corpo remoto; `meta.origin_charge_id` preservada no recadastro (D6). CVV do cartão salvo usa o campo sensível nativo `password` no POST para impedir flash na sessão em falha de CSRF; não é persistido nem logado pelo driver. Chave primária movida à 000006, 000007 removida e catch de JsonException corrigido.
- 28/11/2026: suíte completa `PLAYWRIGHT_MODULE=/Users/luizgustavoavila/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright/index.mjs python3 tests/Pagarme/run.py` concluída com exit 0, 44 linhas PASS e saída sem erros/avisos. Evidência: `tests/Pagarme/evidence-007.txt`; matriz critério a critério, decisões e URLs oficiais: `tests/Pagarme/README-007.md`. PHP 8.3.36/8.5.12, MySQL, Redis e Chrome; 14 tokenizações interceptadas, zero chamadas à API externa. Conferidos Livewire, CVV/CSRF/Redis, recusa, análise, adulteração, concorrência em sessões independentes, origem, endereço e captura parcial com taxa. Exceções dos scripts de integração agora encerram com código 1. `git diff --check` e sintaxe Node aprovados.
- 28/11/2026: revisão/aceite de Fable e homologação real (011) pendentes; confirmar modelo Gateway para `card_token`, tokenização/CVV e marcações de recorrência na conta. Tentativas incertas aguardam a conciliação da 009 e não liberam novas cobranças automaticamente. Recibos/PDF reais e checkout com múltiplas faturas não foram exercitados. Sem tokenBilling (008), webhook/estorno/conciliação (009), imagem (010), push, PR, release ou deploy; referência WHMCS somente lida localmente.
- 28/11/2026: implementação e evidências registradas no commit local do backend `01681836da7a5ad7384b52b92f37977d3d97d1da` (`feat(pagarme): implementar pagamento pelo portal do cliente`), com a coautoria solicitada. Documentação da story mantida sem commit neste workspace.
- 28/11/2026: aplicadas as três correções obrigatórias do [Fable R1](../reviews/fable-cto-007-r1.md), considerando também o [parecer Astra R1](../reviews/astra-cto-007-r1.md): Payment/baixa confirmados antes de salvar cartão, com falha isolada e log somente de operação/status; cliente recusado ou token malformado antes do pedido exibem mensagem segura e permitem corrigir/repetir no mesmo hash sem tentativa incerta; descritor vazio omitido e limite de 13 caracteres. `card_token` mantido como teste impeditivo de produção na 011. Sem mudanças no core, nem implementação de 008/009/010, push, PR ou deploy; nenhum acesso a WHMCS, cPanel, EasyPanel ou API real da Pagar.me.
- 28/11/2026: rodada de correção validada com o comando completo de `tests/Pagarme/run.py`: **exit 0, 48 linhas PASS**, sem erros/avisos na saída final (`tests/Pagarme/evidence-007-r1.txt`). Evidências: `PASS 007 R1 cartão ausente/incompleto` confirma Payment COMPLETED, fatura paga, tentativa `recorded`, cartões preservados e log seguro; `PASS 007 R1 cliente recusado` e `token malformado` confirmam mensagem segura, zero pedidos/tentativa incerta e sucesso no mesmo hash; `PASS 007 R1 descritor` cobre vazio/espaços, zero e limite com acentos. HTTP 503 após pedido continua bloqueando nova cobrança. Regressão 006/007, sintaxe PHP/Node e `git diff --check` aprovados; auditorias sem PAN/CVV/chave em texto claro, 14 tokenizações interceptadas e recursos Docker removidos. Nova revisão das correções e homologação 011 permanecem pendentes.
- 28/11/2026: correções e evidência registradas no commit local do backend `3d663ecc7e8622dfaced2202ed3d2a1cf2ff51a2` (`fix(pagarme): corrigir falhas do pagamento no portal`), com mensagem terminando em `Co-Authored-By: GPT-6-Astra via Codex`. Seções Arquivos e Registro de mudanças atualizadas; documentação da story mantida sem commit neste workspace, preservando as alterações preexistentes.
- 28/11/2026: Astra-CTO aprovou com ressalvas na rodada 1; Fable aprovou na rodada 2 após três correções. `card_token` virou teste impeditivo da 011.
