# 011 — Homologação no sandbox da Pagar.me

**Estado:** pronta (GO do Fable em 28/11/2026). **Épico:** [001 — Pagar.me](../epics/001-pagarme.md). **Complexidade:** M. **Depende de:** 006–010, com a imagem da 010 publicada no EasyPanel por autorização do proprietário; chaves de sandbox e cadastro do webhook pelo proprietário.

**Valor:** Prova o fluxo real antes de cobrar clientes de verdade.

## Contexto

As stories anteriores testam com a Pagar.me simulada. Esta valida o fluxo real no sandbox. `api.allber.to` é o único ambiente publicado; hoje não tem cliente real (zero clientes e faturas ativos, `docs/staycloud.md`), e isso precisa continuar verdadeiro durante a homologação.

## Escopo

**Dentro:**

- Chaves de sandbox configuradas no gateway pelo painel, sem passar pelo Git.
- Webhook cadastrado na Pagar.me apontando para `https://api.allber.to/payment_webhook/{company_key}/{company_gateway_id}`.
- Cliente de teste com `auto_email_invoice` e `auto_bill` ligados; e-mails conferidos no log.
- `NINJA_AUTO_BILL_TIME` conferido, lembrando que o horário é UTC (06:20 UTC = 03:20 em Brasília).
- **Primeiro teste, impeditivo de produção:** confirmar o modelo da conta (PSP ou Gateway). Se PSP, o cartão novo no portal precisa trocar `card_token` no pedido por token → criar cartão → `card_id` antes de qualquer outro item (revisões CTO da 007).
- Telefone do cliente: contas PSP podem exigir `customer` com telefone; registrar o resultado.
- Matriz:
  1. cadastrar cartão;
  2. pagar com cartão novo;
  3. pagar com cartão salvo e CVV;
  4. recusa, com os cartões de teste da documentação;
  5. análise antifraude, se o sandbox simular;
  6. recorrente cobrada pelo cron: fatura com vencimento hoje, conferida após a execução agendada (sem console no container); antecipar o horário por `NINJA_AUTO_BILL_TIME` exige novo deploy e a mesma autorização;
  7. botão "Cobrar";
  8. clique duplo no "Cobrar";
  9. webhooks de pagamento, falha e estorno;
  10. estorno parcial e total pelo painel;
  11. estorno feito no painel da Pagar.me, se o sandbox permitir.

**Fora:** chaves e transações de produção; timeout e chargeback (testados só na simulação da 008 e da 009); reversão para a imagem oficial (testada localmente na 010; repetir no EasyPanel é deploy e exige autorização própria).

## Critérios de aceite

1. **Dado** cada item da matriz, **então** há evidência (ids de charge e pagamento, capturas e logs sem dado de cartão) ou o limite do sandbox registrado.
2. **Dado** o fim da homologação, **então** nenhum valor foi cobrado fora do sandbox e os dados de teste foram arquivados, deixando o ambiente sem cliente ativo.
3. **Dado** qualquer item reprovado, **então** a correção volta à story de origem antes do aceite do épico.

## Riscos

O sandbox pode não simular análise antifraude nem estorno pelo painel; registrar como limite, sem declarar aprovado.

## Pronto quando

Matriz executada no sandbox com evidências e limites registrados; revisão do Fable aceita; nenhuma credencial ou dado de cartão em evidência; levantamento atualizado se o comportamento divergir do previsto.

## Arquivos

Preencher durante a execução.

## Registro de mudanças

- 28/11/2026: criada como rascunho a partir do [levantamento](../pagarme-mapeamento.md).
- 28/11/2026: NO-GO do Fable (nota 6). Ambiente sem cliente real e publicação da 010 como pré-condição; timeout e chargeback só na simulação; disparo do cron definido; reversão fora da matriz; "Pronto" sem testes de código; horário UTC conferido.
- 28/11/2026: GO do Fable na revalidação (nota 8). Estado: pronta.
- 28/11/2026: incluído o teste impeditivo do modelo da conta (ressalva dos CTOs na 007).
