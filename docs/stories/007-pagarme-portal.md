# 007 — Pagamento pelo portal do cliente

**Estado:** pronta (GO do Fable em 28/11/2026, correções aplicadas). **Épico:** [001 — Pagar.me](../epics/001-pagarme.md). **Complexidade:** M. **Depende de:** 006.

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

Preencher durante a implementação.

## Registro de mudanças

- 28/11/2026: criada como rascunho a partir do [levantamento](../pagarme-mapeamento.md).
- 28/11/2026: GO do Fable (nota 7) com correções aplicadas: servidor recusa cartão salvo sem CVV; charge de origem gravada no token; valor devolvido pela Pagar.me. Estado: pronta.
