# Pagar.me no Allberto: o que o Invoice Ninja faz e o que falta

**Data:** 28/11/2026. **Estado:** levantamento concluído e revisado por Fable 5.2 e Astra. Nada foi implementado; nenhuma cobrança, chamada à API da Pagar.me ou acesso à produção foi feito nesta etapa.

**Regra pedida pelo proprietário:** funcionar igual ao módulo do WHMCS — cobrança recorrente e conseguir cobrar o cliente quando houver fatura aberta e cartão tokenizado.

**Fontes**

- Módulo WHMCS de produção, baixado pelo Astra em 28/11/2026: `~/Downloads/pagarme-review-20261128` (ZIP SHA-256 `7f9ae86c464779dced96945f92bbfb4ea95ed472621753a5c5f5886f30f474b7`, análise em `ANALISE.md`). Fica fora do Git: inclui a tabela de taxas de produção.
- Backend: `allber-to/invoiceninja`, branch `v5-stable`, commit `15ea35e` (5.13.49, mesma versão da imagem publicada). Referências como `ninja:caminho:linha`.
- Frontend: este repositório, `origin/main` `f9cfdde39`.
- Documentação Pagar.me v5 (links no fim).

## Resumo

1. **O motor de cobrança do WHMCS já existe no Ninja.** Fatura recorrente, cobrança automática no cartão salvo, botão para cobrar fatura aberta, retentativa, créditos antes do cartão, estorno, cartão padrão e webhook por gateway são nativos.
2. **Falta o driver Pagar.me, e ele roda no backend PHP.** O Allberto publica a imagem oficial do Invoice Ninja sem customização ([ADR-006](architecture.md)). Ter Pagar.me exige publicar uma imagem própria. Essa é a decisão principal.
3. **A regra pedida é atendida pelo nativo + driver.** Fatura Enviada/Parcial com saldo + cartão salvo: o cron diário cobra no vencimento e o botão "Cobrar" cobra na hora (em fila).
4. **Diferenças que mudam regra de negócio:** a cobrança automática só funciona com faturas marcadas como enviadas (envio automático ligado); pagamento em análise já conta como pago e dispara "fatura paga"; a retentativa é fixa (3 tentativas e desliga); a cobrança manual não devolve o resultado na tela.
5. **O que é específico da StayCloud no WHMCS não existe no Ninja:** parcelamento com juros por ciclo, painel de taxas, antifraude com cooldown e as APIs dos apps. Os contornos do WHMCS para cartão de outro gateway deixam de ser necessários.
6. **A nova versão deve corrigir lacunas do módulo atual:** webhook sem autenticação que dá baixa pelo valor do corpo, cobrança sem chave de idempotência e PAN/CVV passando pelo servidor.
7. **Revisado por Fable 5.2 e Astra (GPT-6-Astra).** A arquitetura se manteve; as correções, todas conferidas no código, estão na seção 7.

## 1. A regra pedida, ponta a ponta

```text
Recorrente ──(RecurringInvoicesCron, de hora em hora)──> fatura nova
  auto_bill: always liga, off desliga, optin/optout herdam a escolha da recorrente
             ──> auto_bill_enabled na fatura
                                   │
        ┌──────────────────────────┴────────────────────────────┐
  na emissão                                           no vencimento (padrão)
  (auto_bill_date = on_send_date                       AutoBillCron 1x/dia, 06:20
   e envio automático ligado)                          (NINJA_AUTO_BILL_TIME)
        └──────────────────────────┬────────────────────────────┘
                                   ▼
Botão "Cobrar" ──────────> job AutoBill (fila) ──> AutoBillInvoice
 (fatura Enviada/Parcial,                           1. créditos e pagamentos não aplicados
  saldo > 0, cliente com                            2. token padrão do cliente
  cartão salvo)                                     3. driver->tokenBilling()   <── Pagar.me (a construir)
                                                    4. Payment + baixa da fatura
```

Evidências: `ninja:app/Jobs/RecurringInvoice/SendRecurring.php:92-147`, `ninja:app/Jobs/Cron/AutoBillCron.php:136-153`, `ninja:app/Console/Kernel.php:133`, `ninja:config/ninja.php:283`, `ninja:app/Services/Invoice/AutoBillInvoice.php:61-200`, `src/pages/invoices/edit/components/Actions.tsx:72-79,347-365`, `ninja:app/Http/Controllers/InvoiceController.php:773-776`.

## 2. Mapa de capacidades

Legenda: **Nativo** funciona sem código novo. **Driver** o Ninja tem o encaixe e o driver Pagar.me implementa. **Parcial** existe com limitação. **Não existe** exige trabalho próprio. **Não precisa** era contorno do WHMCS.

### 2.1 Recorrência e cobrança

| Capacidade | WHMCS hoje | Invoice Ninja 5.13.49 | Situação |
|---|---|---|---|
| Gerar fatura recorrente | Cron do WHMCS | Recorrentes com frequência, ciclos restantes e vencimento; cron de hora em hora | Nativo |
| Cobrar no vencimento com cartão salvo | Cron chama `pagarme_capture` com o `gatewayid` salvo | `AutoBillCron` diário às 06:20 UTC (03:20 em Brasília): faturas Enviada/Parcial, saldo > 0, vencimento ≤ hoje (uma segunda consulta pega parciais pelo vencimento da parcial; as duas podem selecionar a mesma fatura e despachar dois jobs na mesma execução: `AutoBillCron.php:54-64,136-153`), auto-bill ligado, cliente com token. Pré-requisito: envio automático da fatura (`auto_email_invoice`); sem ele a recorrente nasce rascunho e o cron a ignora (`SendRecurring.php:80-91`) | Nativo + Driver (`tokenBilling`) |
| Cobrar na emissão | Configuração do WHMCS | `auto_bill_date = on_send_date`, exige envio automático da fatura ligado | Nativo |
| Política por cliente/recorrente | Por cliente e gateway | `auto_bill` off/optin/optout/always em empresa, cliente e recorrente; `auto_bill_enabled` por fatura (always liga, off desliga, optin/optout copiam o valor da recorrente: `SendRecurring.php:92-99`, `RecurringInvoiceToInvoiceFactory.php:67`) | Nativo |
| Retentativa | Configurável na automação (valores de produção a confirmar) | Até 3 tentativas; na 3ª falha desliga o auto-bill da fatura. `MAX_TRIES = 3` fixo no código. A tentativa é gasta antes de achar o cartão (cliente sem cartão elegível queima as três), o clique manual também conta e, se a recorrente vence no dia da emissão, emissão e cron podem tentar no mesmo dia. Se o worker morrer depois do incremento, a fatura pode ficar com 3 tentativas e auto-bill ligado, fora do cron para sempre (`AutoBillInvoice.php:47,114-126,210-224`, `SendRecurring.php:132-134`) | Parcial |
| Cobrar fatura aberta pelo painel | "Tentar Capturar": resposta imediata, sem CVV | Ação "Cobrar" (`auto_bill`) com saldo > 0, status Enviada/Parcial e cliente com token; roda em fila (`$tries = 1`), sem resultado na tela | Nativo, assíncrono |
| Créditos antes do cartão | Crédito do cliente | `use_credits_payment` e `use_unapplied_payment` antes de cobrar | Nativo |
| Fatura de valor zero ou centavos | Guarda no módulo | Saldo zero é marcado como pago. Saldo entre R$ 0,01 e R$ 0,99 nunca é cobrado nem gasta tentativa, e volta à fila todo dia (`(int)` em `AutoBillInvoice.php:90`) | Parcial (defeito do upstream) |
| Aviso de falha | E-mail do WHMCS | O job só reenvia a fatura quando a falha vem da emissão da recorrente; cron e botão não avisam e a exceção é engolida (`AutoBill.php:68-71`). O driver pode disparar `sendFailureMail`. O deploy atual usa `MAIL_MAILER: log` (`deploy/easypanel/compose.yml:30`) | Parcial; sem e-mail real hoje |

### 2.2 Cartões

| Capacidade | WHMCS hoje | Invoice Ninja | Situação |
|---|---|---|---|
| Cliente cadastra cartão | `pagarme_storeremote`: cria cliente e cartão na Pagar.me com PAN/CVV recebidos pelo servidor | Portal do cliente (`api.allber.to`) → Métodos de pagamento → `authorizeView`/`authorizeResponse`; "salvar cartão" ao pagar conforme `token_billing` do gateway | Driver |
| Admin cadastra cartão | Área admin (Pay Methods) | Painel só lista, remove e define padrão; cadastro pelo portal ou pela API | Não existe (por desenho) |
| Cartão padrão | `paymethods.php` contorna o WHMCS escolhendo cartão de outro gateway (Iugu) | `is_default` e "Definir padrão"; a cobrança começa pelo padrão, entre os gateways permitidos ao cliente (`AutoBillInvoice.php:503-552`) | Nativo; contorno Não precisa |
| Remover cartão | `pagarme_removeremote` apaga na Pagar.me | Portal chama `detach()` do driver; remoção pelo painel apaga só o registro local | Driver; lacuna no painel |
| Importar cartões já salvos | — | `POST /api/v1/client_gateway_tokens` (admin, `meta` obrigatório) aceita `token` e `gateway_customer_reference`: leva `customer_id`/`card_id` sem o cliente recadastrar. O token do WHMCS é composto (`customer_id\|card_id\|bandeira\|data`, `pagarme.php:2268-2307`) e precisa ser desmontado. Conferir conta, ambiente e titularidade de cada cartão na Pagar.me antes de gravar | Possível; depende de migrar os clientes |

### 2.3 Pagamento, estorno e conciliação

| Capacidade | WHMCS hoje | Invoice Ninja | Situação |
|---|---|---|---|
| Cliente paga no portal | Checkout do WHMCS e apps | Portal em Livewire; o driver fornece a tela de cartão novo ou salvo | Driver |
| Antifraude em análise | `pending`: fatura fica aberta até o webhook | `createPayment(PENDING)` já baixa o saldo, envia recibo (se configurado) e dispara `PaymentWasCreated` e `InvoiceWasPaid`, com o workflow da fatura (`BaseDriver.php:290,359,367`, `UpdateInvoicePayment.php:93`). O webhook conclui ou reverte (`deletePayment` + `FAILED`); `completePendingPayment` só troca o status e não repete os eventos internos, mas o observer avisa os assinantes de webhook de saída (`PaymentService.php:204-214`, `PaymentObserver.php:67-89`) | Driver; semântica diferente |
| Webhook | `callback/pagarme.php`, sem autenticação, baixa pelo valor do corpo | Rota por gateway `payment_webhook/{company_key}/{company_gateway_id}` → `processWebhookRequest()` (`ninja:routes/api.php:525`). Rota pública, sem autenticação própria e com limite de 1000/min: reconsultar a cobrança é obrigatório | Driver |
| Estorno total ou parcial | `DELETE /charges/{id}` + linha de juros `_fee` | "Reembolsar" com "Estornar no gateway" → `refund(Payment, valor)`. Se o driver devolver `success=false`, o Ninja já somou o estorno ao pagamento e ainda ajusta as faturas antes de lançar o erro (`RefundPayment.php:52-59,92-93,140-145`) | Parcial + Driver: lançar exceção na falha e consultar a charge em timeout |
| Estorno ou chargeback feito na Pagar.me | Só registra log | O driver pode refletir no pagamento | Driver, na v1: sem isso a fatura fica paga com o dinheiro devolvido |
| Idempotência | Não envia chave | `payments.idempotency_key` e deduplicação por `transaction_reference`, que só acontece depois de confirmar a taxa do gateway (`BaseDriver.php:305-316`); o hash do `PaymentHash` é aleatório a cada execução. Pagar.me aceita `Idempotency-key` por 24 h | Driver |
| Concorrência | Uma captura por vez no WHMCS | A trava da ação em lote dura 1 s e não cobre o job (`BulkInvoiceRequest.php:90-101`); com 2 workers, clique duplo ou cron + clique rodam em paralelo | Driver (trava por fatura) |
| Taxa repassada ao cliente | Juros de parcelamento lançados como item | `fees_and_limits`: fixo, percentual, teto e limites por tipo, lançado como item | Parcial (não varia por parcelas) |
| Custo MDR do lojista | `fee` no lançamento (`tblaccounts.fees`) | Sem campo equivalente no pagamento | Não existe |
| Motivo da recusa | Mapa EMV, mensagem amigável, último erro para os apps, Axiom | `processUnsuccessfulTransaction`: log do sistema e e-mail de falha; mensagem montada pelo driver. O helper grava o log como PayTrace (`BaseDriver.php:524`): o driver registra o próprio tipo e o painel precisa do nome (`src/pages/settings/system-logs/SystemLog.tsx:182`) | Parcial |
| Log | Gateway Log + Axiom | Log do sistema por gateway | Nativo |
| Chaves, modo teste, descritor | Campos do módulo | `fields` do gateway (credenciais criptografadas) e `getStatementDescriptor()` | Nativo |
| CPF/CNPJ | Campo personalizado ou Tax ID | `id_number`/`vat_number` ou campo personalizado do cliente | Nativo |

### 2.4 Específico da StayCloud

| Capacidade | WHMCS hoje | Invoice Ninja | Situação |
|---|---|---|---|
| Parcelamento com juros por ciclo | `installments.php` + JSONs (composto 2% a.m.; faixas sem juros por ciclo), seletor no checkout, juros como item da fatura | Sem parcelamento no cartão. `PaymentSchedule` divide a fatura em parciais no tempo, que é outra coisa | Não existe |
| Painel de taxas e promoções | Addon `pagarme_fee_rates` | — | Não existe |
| Antifraude próprio | Recusas, cartões novos em 24 h, cooldown | Só o limite genérico de 10 cadastros de cartão por minuto (`PaymentMethodController.php:38`) | Não existe; proteção contra teste de cartões precisa de decisão (pergunta 7) |
| APIs dos apps | 10 ações em `includes/api` | API REST do Ninja, sem esses endpoints | Não existe (depende de os apps usarem o Allberto) |
| Pix e boleto | Fora deste módulo | Sem tipo nativo | Fora do escopo |
| Ativar/suspender serviço ao pagar | Núcleo do WHMCS | O Ninja não provisiona; emite eventos e webhooks | Fora deste módulo |

## 3. Diferenças que mudam regra de negócio

1. **Em análise conta como paga.** Com `PENDING`, a fatura deixa de estar aberta antes da confirmação e o recibo já sai. Se o antifraude recusar, o webhook reverte, como fazem Mollie e Braintree (`ninja:app/PaymentDrivers/MolliePaymentDriver.php:368-411`). Em troca, o cron do dia seguinte não cobra de novo.
2. **Retentativa fixa.** Em geral uma tentativa por dia até a 3ª falha, quando o auto-bill da fatura desliga. O calendário não é garantido: emissão e cron podem tentar no mesmo dia e as consultas se sobrepõem. O contador zera na captura e quando o próprio Ninja desliga por esgotamento; desligar e religar à mão não zera. Um "Cobrar" manual que falha consome uma tentativa.
3. **"Cobrar" é assíncrono.** A resposta volta antes da cobrança; o resultado aparece no status da fatura e no log. Em falha, o painel não mostra erro imediato.
4. **Não existe "pedido novo".** O WHMCS usa serviço Pending para exigir CVV. No Ninja, quem paga no portal está presente (dá para pedir CVV no cartão salvo); cron e painel nunca têm CVV. A regra fica mais simples.
5. **A cobrança automática depende de a fatura estar como Enviada.** Na recorrente, isso só acontece com o envio automático ligado (`auto_email_invoice`); sem ele, a fatura vira rascunho e nunca é cobrada. O transporte de e-mail não bloqueia a cobrança, mas sem e-mail real (hoje o deploy grava em log) o cliente não recebe fatura, recibo nem aviso.
6. **O cron roda em UTC.** 06:20 UTC são 03:20 em Brasília; ajustável por `NINJA_AUTO_BILL_TIME`.

## 4. O que construir

**Backend** (fork `allber-to/invoiceninja`):

- `PagarmePaymentDriver` e `Pagarme/CreditCard` implementando `LivewireMethodInterface`. O `Sample` do repositório está desatualizado; PayTrace e Square são referências melhores.
  - Cadastrar cartão: tokenização no navegador com a chave pública; o servidor cria cliente e cartão na Pagar.me e grava `ClientGatewayToken` (`token` = `card_id`, `gateway_customer_reference` = `customer_id`, `meta` com bandeira, final e validade).
  - Pagar no portal: cartão novo (com CVV) ou salvo.
  - `tokenBilling`: `card_id` sem CVV e `Idempotency-key` igual ao hash do `PaymentHash` (D3).
  - Trava por fatura cobrindo portal, cron, botão, webhook e estorno; por cliente se o uso de créditos for ligado, porque créditos são do cliente e entram antes do driver (`AutoBillInvoice.php:353,435`). De preferência no job `AutoBill` (mudança pequena no fork), para o perdedor da corrida não gastar tentativa.
  - Validar no retorno do portal que gateway, cliente, cartão, valor e moeda batem: a requisição genérica só exige `company_gateway_id` e `payment_hash` (`PaymentResponseRequest.php`).
  - `refund` lança exceção quando o estorno falha, em vez de devolver `success=false`.
  - `detach` e `processWebhookRequest`: o webhook reconsulta a cobrança na API antes de alterar qualquer coisa, checa duplicidade antes de `createPayment` e trata estorno e chargeback feitos na Pagar.me.
  - Tipo de log próprio (constante no driver, sem alterar `SystemLog.php`).
  - Conciliação periódica obrigatória na v1: pagamentos `PENDING` sem webhook e cobranças interrompidas. Worker que morre no meio deixa tentativa gasta e resultado desconhecido, porque a fila não reexecuta (`config/queue.php:41`, `retry_after` 90.000.000; job com `$tries = 1`).
  - Alerta de faturas com auto-bill desligado e das presas com 3 tentativas e auto-bill ligado.
  - JavaScript do portal inline na view, carregando o script de tokenização da Pagar.me. Os drivers atuais usam `@vite(...)`, o que obrigaria a recompilar os assets, e `public` é volume nomeado (`deploy/easypanel/compose.yml:34`).
- Registro do gateway: migração com a linha em `gateways` (provider `Pagarme`, `fields`), `case` em `Gateway::getMethods()` (o padrão devolve vazio, `ninja:app/Models/Gateway.php:287`) e visibilidade.
- Testes PHPUnit com HTTP simulado.
- Imagem própria e ajuste do deploy, revisando a ADR-006.

**Frontend** (este repositório): pouco. A configuração do gateway é gerada a partir de `fields` (`src/pages/settings/gateways/create/components/Credentials.tsx:154`) e o botão "Cobrar" já existe. Falta o nome do tipo de log da Pagar.me em `SystemLog.tsx`. Opcional: nome e logo em `gatewaysDetails` (`src/pages/settings/gateways/create/Create.tsx:63-81`).

**Operação:** cadastrar na Pagar.me o webhook `https://api.allber.to/payment_webhook/{company_key}/{company_gateway_id}`; validar no sandbox antes da produção.

## 5. Decisões propostas

Decisões de arquitetura consultadas com o Fable 5.2 (esforço medium), ajustadas após as revisões do Fable e do Astra (seção 7) e conferidas no código. Tudo aqui é proposta até o aceite do proprietário.

| # | Tema | Proposta | Por quê | Risco ou condição |
|---|---|---|---|---|
| D1 | Entrega do driver | Código no fork `allber-to/invoiceninja` (um commit sobre a 5.13.49) e imagem *overlay* `FROM` o digest oficial já fixado, copiando só driver, views, migração do gateway e `Gateway.php` alterado. Id alto (ex.: 9001) para não colidir com o upstream, hoje no 69 | O driver precisa rodar dentro do Ninja: o auto-bill chama `tokenBilling()` e a classe é resolvida pelo nome (`CompanyGateway.php:224`). Um serviço externo refaria cron, tentativas e portal; build completo herda composer, assets e supervisor sem ganho. Há precedente de migração de gateway novo (`2026_03_25_194800_add_helcim_gateway.php`) | `Gateway.php` sobrescrito: refazer o diff a cada upgrade, com teste que falha se `getMethods()` do id novo voltar vazio. Critérios de aceite: a migração invalida o cache `gateways` (`Cache::forever` no Redis, `StaticServiceProvider.php:151-159`); o gateway continua visível se o seeder rodar de novo (ele zera `visible` de todos, `PaymentLibrariesSeeder.php:113-115`); nada depende de asset novo em `public`. Revisar formalmente a ADR-006 |
| D2 | Cobrança em análise | Pagamento `PENDING` com o id da charge como referência; o webhook reconsulta a charge e conclui ou reverte (padrão de `Square/SquareWebhook.php`). Reversão por antifraude desliga o auto-bill da fatura e gera alerta | Sem pagamento, o cron do dia seguinte cobra a mesma fatura de novo. Contar tentativa na reversão não basta: cada `PENDING` devolvido zera o contador (`AutoBillInvoice.php:188-194`) e o ciclo se repetiria | `PENDING` envia recibo e dispara `InvoiceWasPaid`: automações de "fatura paga" rodam antes da confirmação e o cliente pode ver a fatura reaberta depois. Alternativa à desativação: mudar o `AutoBillInvoice` no fork para zerar só com pagamento confirmado |
| D3 | Cobrança dupla | Trava no início do fluxo, reconferindo o saldo. Antes de chamar a Pagar.me, gravar a tentativa (dá para reaproveitar o `PaymentHash`, criado antes da chamada e ligado à fatura por `fee_invoice_id`) com `Idempotency-key` = hash do `PaymentHash`. Enquanto houver tentativa com resultado incerto, nenhuma nova cobrança da fatura; a conciliação consulta a Pagar.me pelo código da fatura e resolve | O hash muda a cada execução (`AutoBillInvoice.php:132`) e só serve para repetir a mesma chamada. Uma chave com `auto_bill_tries` se repetiria em menos de 24 h (`:192,220-223`) e a Pagar.me devolveria o pedido antigo. Timeout não prova `PENDING` nem devolve charge. A trava do lote não cobre o job | Depende do job de conciliação |
| D4 | Parcelamento | Fora da v1: tudo em 1x. A v1 deixa `installments` como parâmetro fixo em 1, grava a resposta da charge e não supõe valor cobrado igual ao saldo | Recorrência é à vista; juros por parcela não cabem em `fees_and_limits`; mexer na fatura durante a cobrança é a parte mais frágil do módulo atual (`pagarme.php:267-312`) | Perda de paridade em pedido novo de valor alto; exige aceite |
| D5 | Retentativa | Manter as 3 tentativas nativas; o alerta das faturas com auto-bill desligado é obrigatório | O contador zera após captura; o botão manual segue disponível com auto-bill desligado | O nativo não avisa ninguém: três recusas seguidas desligam o auto-bill em silêncio |
| D6 | Cartão, CVV e recorrência | Cartão novo tokenizado no navegador; PAN e CVV nunca passam pelo servidor. Cron e painel sem CVV, como no WHMCS (`pagarme.php:425-438`). Marcação de recorrência (`recurrence_cycle`, `payment_origin`): confirmar com a Pagar.me se é exigida para a nossa conta; se for, entra na v1. Em qualquer caso, gravar no token a cobrança de origem quando houver | Tokenizar no navegador tira o servidor do escopo PCI mais pesado. A marcação exige guardar a origem por cartão e renovar a referência quando cartão ou valor mudam; cartões importados não têm origem. O Fable propôs v1.1; o Astra não aceita adiar só porque o WHMCS não envia | CVV do cartão salvo no portal é a pergunta 3 |

## 6. Respostas do proprietário (28/11/2026)

| # | Pergunta | Resposta | Efeito |
|---|---|---|---|
| 1 | Publicar imagem própria do backend? | Sim | D1 aprovada; [ADR-007](architecture.md) |
| 2 | Parcelamento na v1? | Não agora | D4 confirmada: tudo à vista |
| 3 | CVV no cartão salvo? | Área do cliente sim; admin não | Portal exige CVV no cartão salvo; botão "Cobrar" e cron cobram sem CVV |
| 4 | Retentativa do WHMCS | Sem resposta | Fica a regra nativa (D5), com alerta |
| 5 | Apps da StayCloud cobram pelo Allberto? | Não; usarão outra API | APIs dos apps fora do escopo |
| 6 | Migrar clientes e cartões do WHMCS? | Não; só clientes novos | Sem importação de cartões e sem convivência de cobrança entre sistemas. Todo cartão nasce no Allberto, então existe cobrança de origem para a marcação de recorrência (D6) |
| 7 | Proteção contra teste de cartões na v1? | Depois | Fora da v1; fica o limite nativo de 10 cadastros por minuto |

## 7. Revisões (Fable e Astra)

Revisão final em paralelo: Fable 5.2 (medium, instância nova) e Astra (GPT-6-Astra, via Codex), ambos só leitura. Cada apontamento foi conferido no código antes de entrar aqui. Pareceres completos: [Fable](reviews/fable-pagarme-mapeamento.md) e [Astra](reviews/astra-pagarme-mapeamento.md).

| Apontamento | Quem | Veredito após conferir | Onde ficou |
|---|---|---|---|
| Rede `backend` sem saída bloquearia a Pagar.me | Fable (consulta) | Errado: o adendo §16 deu saída ao `app` (`compose.yml:36`) | Descartado |
| optin/optout herdam a recorrente; deduplicação vem depois da taxa | Fable (consulta) | Certo | §2.1, §2.3 |
| Recorrente sem `auto_email_invoice` nasce rascunho e nunca é cobrada | Fable | Certo (`SendRecurring.php:80-91`) | §2.1, §3 |
| Cobrança exigiria "e-mail real" | Astra, contra o texto | Certo: depende do estado Enviada, não da entrega (`AutoBillCron.php:136-153`) | §3 |
| Falha no cron e no botão não avisa ninguém; e-mail em log | Fable | Certo (`AutoBill.php:68-71`, `compose.yml:30`) | §2.1 |
| Saldo de centavos nunca é cobrado | Fable | Certo (`AutoBillInvoice.php:90`) | §2.1 |
| Retentativa: tentativa gasta antes do cartão, duas no mesmo dia, consultas sobrepostas, religar não zera, fatura presa após worker morto | Fable + Astra | Certo (`AutoBillInvoice.php:114-126,192,220-223`, `AutoBillCron.php:54-64,136-153`) | §2.1, §3, §4 |
| `PENDING` envia recibo e dispara `PaymentWasCreated` e `InvoiceWasPaid` | Fable + Astra | Certo (`BaseDriver.php:290,359,367`) | §2.3, D2 |
| `completePendingPayment` "sem evento" | Fable afirmou; Astra discordou | Astra certo: o observer dispara o webhook de saída (`PaymentObserver.php:67-89`); os eventos internos não se repetem | §2.3 |
| Estorno com falha já altera o registro local | Astra | Certo (`RefundPayment.php:92-93,140-145`) | §2.3, §4 |
| Helper de recusa grava o log como PayTrace | Astra | Certo (`BaseDriver.php:524`) | §2.3, §4 |
| Cache de gateways, seeder que zera `visible`, volume `public` | Fable | Certo (`StaticServiceProvider.php:151-159`, `PaymentLibrariesSeeder.php:113-115`, `compose.yml:34`) | D1 |
| Fila não reexecuta job interrompido; cron em UTC | Fable | Certo (`config/queue.php:41`, `config/app.php:71`) | §3, §4 |
| Trava no webhook e no estorno, por cliente com créditos; validar o retorno do portal | Fable + Astra | Certo (`AutoBillInvoice.php:353,435`, `PaymentResponseRequest.php`) | §4 |
| Chave com `auto_bill_tries` se repete em menos de 24 h | Fable | Certo (`AutoBillInvoice.php:192,220-223`) | D3 |
| Hash do `PaymentHash` não basta entre execuções; persistir a tentativa | Astra | Certo (`AutoBillInvoice.php:132`) | D3 |
| `PENDING` devolvido zera o contador e anula a contagem na reversão | Astra | Certo (`AutoBillInvoice.php:188-194`) | D2 |
| Marcação de recorrência: v1.1 (Fable) ou não adiar sem validar (Astra) | Divergência | Pendente de confirmação com a Pagar.me | D6 |
| Importar cartões: rota de admin, token composto, conferir titularidade | Fable + Astra | Certo (`StoreClientGatewayTokenRequest.php:28-46`) | §2.2 |
| Proteção contra teste de cartões | Astra | Certo: só há limite de 10/min (`PaymentMethodController.php:38`) | Pergunta 7 |
| Convivência WHMCS + Allberto | Fable | Risco real; não é questão de código | Pergunta 6 |
| Concorrência entre workers | Opus | Conferido (`BulkInvoiceRequest.php:90-101`) | §2.3, D3 |
| JavaScript do portal passa pelo Vite | Opus | Conferido (`paytrace/pay_livewire.blade.php:77`) | §4 |

## Próximo passo

Épico e stories abertos a partir deste levantamento: [épico Pagar.me](epics/001-pagarme.md), stories 006 a 011 em `docs/stories/`. Em paralelo, perguntar à Pagar.me se a marcação de recorrência é exigida para a nossa conta (D6).

## Fontes Pagar.me

- [Idempotência](https://docs.pagar.me/docs/o-que-%C3%A9)
- [Objeto credit_card](https://docs.pagar.me/reference/cart%C3%A3o-de-cr%C3%A9dito-1)
- [Identificador de recorrência para assinaturas externas (Visa e Elo)](https://docs.pagar.me/docs/api-v5-identificador-de-recorr%C3%AAncia-para-assinaturas-externas)
- [Webhooks](https://docs.pagar.me/docs/webhooks)
- [Autenticação](https://docs.pagar.me/reference/autentica%C3%A7%C3%A3o-2)
