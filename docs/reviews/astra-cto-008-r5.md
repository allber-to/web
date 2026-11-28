# Revisão CTO Astra — story 008 (rodada 5)

**Data:** 28/11/2026. **Modelo:** GPT-6-Astra, sessão nova, só leitura. **Objeto:** commit `b8c8f02`.

**Veredito: REPROVADO**

**Correções da rodada 4**

- **Trava antecipada resolvida:** os três chamadores do core — `AutoBill.php:66`, `TriggeredActions.php:41` e `PaymentSchedule.php:155` — passam por [InvoiceService.php:276](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Invoice/InvoiceService.php:276). A fatura é recarregada dentro da trava, antes do cálculo. Contenção não cria hash nem consome tentativa; preserva retorno fluente. As demais exceções continuam propagadas aos tratamentos existentes.
- **Reentrância preservada:** [InvoiceLock.php:21](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/InvoiceLock.php:21) verifica o dono, isola Fibers e impede reentrada após perda da trava. Liberação permanece externa. O prazo de 120 segundos supera os 40 segundos dos dois POSTs, mas não limita processamento/banco.
- **Portal parcialmente resolvido:** [PortalPayment.php:145](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/PortalPayment.php:145) bloqueia a intercalação real testada. Entretanto, [automatic.php:199](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/automatic.php:199) exige explicitamente atraso inferior a 120 segundos.

**Adendo da ADR-007**

Aprovado quanto à inclusão de `InvoiceService.php`: é o ponto comum adequado. Confirmei `AutoBill.php` restaurado e o diff atual limitado a `Gateway.php` e `InvoiceService.php`; `Kernel.php` permanece previsto na ADR.

**Correções obrigatórias novas**

**P1 — concluir a proteção da intenção tardia, pendência da rodada 4.** Exemplo: checkout calcula R$ 30; automático paga R$ 30; checkout retoma e cria o hash 121 segundos depois. O pagamento fica fora da janela, o hash escapou da invalidação e R$ 30 ainda cabe no saldo de R$ 70: outra cobrança é permitida. O mesmo vale para 50/100.

Esse atraso é plausível sob pausa do worker ou espera de I/O; não há limite obrigatório demonstrado entre leitura e criação do hash. Vincular a intenção ao estado utilizado no cálculo, validar sob a trava e acrescentar regressão acima de 120 segundos.

**Ressalvas**

Regra do proprietário preservada: automático/admin sem CVV; cartão salvo no portal exige CVV. Evidência contém 109 PASS, incluindo 006/007. Recusar uma parcial legítima durante a janela é aceitável; permitir repetição indevida não.

Não reexecutei testes, acessei rede ou containers, nem alterei arquivos. Risco bloqueante: repetição da parcial com hash tardio.