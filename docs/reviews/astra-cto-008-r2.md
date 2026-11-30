# Revisão CTO Astra — story 008 (rodada 2)

**Data:** 28/11/2026. **Modelo:** GPT-6-Astra, sessão nova, só leitura. **Objeto:** commit `f20e7be`.

**Veredito: REPROVADO**

**Correções da rodada 1**

- **Intenção parcial desatualizada — incompleta.** [OrderPayment.php:62](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/OrderPayment.php:62) invalida somente hashes já persistidos. Permanece a corrida descrita abaixo.
- **Payment PENDING — resolvida para cron e “Cobrar”.** Ambos passam pela guarda de [TokenPayment.php:56](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:56), inclusive com saldo remanescente.
- **Desconexão seguida de 4xx/5xx — resolvida.** A repetição mantém `uncertain`; somente uma charge validada como `failed` confirma recusa ([TokenPayment.php:106](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:106)).
- **401/403 — resolvida.** Mensagem de indisponibilidade e supressão do aviso de cartão ([TokenPayment.php:124](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:124), [PortalPayment.php:159](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/PortalPayment.php:159)).
- **Valor capturado — resolvida.** Excedente fica incerto, sem Payment; valor inferior continua registrado pelo montante recebido ([OrderPayment.php:33](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/OrderPayment.php:33)).
- **Fatura paga/saldo alterado — resolvida** em [TokenPayment.php:59](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:59).
- **`attempt_consumed` — incompleta.** [TokenPayment.php:25](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:25) usa o contador agregado da fatura, sem comprovar consumo nesta chamada.

**Correções obrigatórias novas**

1. **P1 — cobrir a criação tardia do hash.** Escalonamento permitido pelo código: B calcula parcial de R$ 30 ([AutoBillInvoice.php:97](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Invoice/AutoBillInvoice.php:97)); A cobra R$ 30 e conclui a invalidação; B só então persiste seu hash ([AutoBillInvoice.php:151](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Invoice/AutoBillInvoice.php:151)). Sem marca de invalidação, R$ 30 passa na comparação com saldo de R$ 70 e gera outra cobrança. Vincular a intenção ao estado que originou seu valor e testar suspensão **antes da persistência**. [automatic.mjs:87](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/automatic.mjs:87) testa apenas hashes previamente gravados.
2. **P2 — distinguir consumo de contador existente.** Reexecutar diretamente um hash recusado, com contador 1, volta a registrar `attempt_consumed=true`, embora nenhuma tentativa adicional tenha sido consumida. Cobrir esse replay.

**Ressalvas para a 009–011**

A regra do proprietário permanece implementada: recorrência e “Cobrar” usam cartão salvo sem CVV, conforme o WHMCS local. Não identifiquei outra regressão das 006/007 no diff. Pendências/incertezas ainda dependem de conciliação; três bloqueios podem desligar o auto-bill. Homologar endereço omitido, listagem real e marcação de recorrência.

Não reexecutei a suíte; conferi código e evidência de 80 PASS, sem alterações, rede ou containers. Risco impeditivo: repetição da parcial no escalonamento acima.