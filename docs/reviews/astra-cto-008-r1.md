# Revisão CTO Astra — story 008 (rodada 1)

**Data:** 28/11/2026. **Modelo:** GPT-6-Astra, sessão nova, só leitura. **Objeto:** commit `51d0100`.

**Veredito: REPROVADO**

O commit `51d0100` implementa o fluxo principal, mas não garante C3 e C6 para cobranças parciais. Os 70 PASS informados não cobrem os dois casos abaixo.

**Correções obrigatórias**

1. **C3 — impedir cobrança de uma intenção desatualizada.** Em [TokenPayment.php:54](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:54), conferir apenas `valor <= saldo` não basta. Exemplo: fatura de R$ 100, parcial de R$ 30; dois jobs preparam hashes de R$ 30. Se o segundo adquirir a trava depois da liberação pelo primeiro, encontrará saldo de R$ 70 e poderá cobrar outros R$ 30. A primeira operação já limpou a parcial em [UpdateInvoicePayment.php:90](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Payment/UpdateInvoicePayment.php:90). Invalidar intenções anteriores à cobrança registrada, sob a trava, e testar esse escalonamento. A ausência de espera não resolve essa corrida.

2. **C6 — bloquear explicitamente nova cobrança enquanto houver Payment PENDING da fatura.** [TokenPayment.php:46](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:46) procura somente tentativas `in_progress/uncertain`; [OrderPayment.php:55](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/OrderPayment.php:55) transforma também PENDING em `recorded`. Uma parcial de R$ 30 em análise deixa R$ 70 de saldo; com vencimento atingido, outro cron pode cobrar esse restante. Acrescentar a guarda antes do POST e testar PENDING com saldo remanescente. [automatic.mjs:157](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/automatic.mjs:157) cobre apenas saldo zerado.

A correção mínima deve ficar no driver e nos testes, preservando o core.

**Ressalvas**

- **C1 atendido no fluxo integral:** seleção pelo cron em [AutoBillCron.php:137](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Jobs/Cron/AutoBillCron.php:137), cartão padrão em [AutoBillInvoice.php:519](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Invoice/AutoBillInvoice.php:519) e cobrança sem CVV em [Payload.php:135](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Payload.php:135).
- **C2 atendido:** [InvoiceController.php:773](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Http/Controllers/InvoiceController.php:773) despacha o job; status e log resultam de [TokenPayment.php:133](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:133).
- **C4 atendido com bloqueio conservador:** [TokenPayment.php:141](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:141) consulta por código/cliente e confere metadata/hash. Resultado vazio, ambíguo ou paginado bloqueia indefinidamente. Após três exceções, o Ninja desliga o auto-bill; consultas futuras dependem de ação manual ou da 009.
- **C5 atendido:** [OrderPayment.php:27](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/OrderPayment.php:27) mantém recusa sem Payment; [TokenPayment.php:121](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:121) registra motivo seguro e dispara aviso.
- Há tentativa persistida antes do POST ([TokenPayment.php:82](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:82)); transporte repete uma vez com a mesma chave. Captura pode ficar temporariamente sem Payment, mas com tentativa local bloqueante. BRL, cliente, modalidade e valor positivo são validados; usa-se o valor retornado, sem exigir igualdade ao pedido.
- Perdedor da trava e incerto consomem tentativas; qualquer Payment, inclusive PENDING, zera o contador ([AutoBillInvoice.php:114](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Invoice/AutoBillInvoice.php:114), linha 192). Pagamento integral impede repetição por cron+clique ou emissão+cron; recusas podem consumir várias tentativas no mesmo dia.
- Não identifiquei PAN/CVV/segredo nos logs novos nem exposição de corpos remotos. O diff sobre `3d663ec` não altera core nem antecipa indevidamente 009/010.

**Paridade WHMCS**

Cron e admin usam cartão tokenizado sem CVV, preservando a regra principal.  
Payload em BRL/centavos, 1x e captura explícita; descritor limitado a 13 caracteres, omitido quando vazio, sem fallback `LOJA`.  
Endereço inválido é omitido com log; recorrência adicional permanece desligada por flag, conforme decisão.  
Pago e recusa têm registro/mensagem; “Cobrar” é assíncrono e avisos dependem do transporte de e-mail.  
PENDING baixa saldo e pode emitir recibo/eventos antes da confirmação; as falhas C3/C6 impedem afirmar paridade segura completa.

Não reexecutei testes, usei rede, rodei containers ou alterei arquivos. Riscos restantes: cobrança parcial repetida e recuperação operacional dependente da 009.