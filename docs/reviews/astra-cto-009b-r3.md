**Veredito: REPROVADO**

**Correções da rodada 2**

- **Parcialmente resolvida — encerramento:** o caso original está corrigido em [Webhook.php:237](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Webhook.php:237). [webhook.mjs:235](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/webhook.mjs:235) exercita confirmação tardia, contabilização e duas conciliações sem GET, alerta ou reaplicação. Estorno intermediário e contabilização abaixo do alvo permanecem protegidos. Entretanto, existe encerramento antecipado no cenário abaixo.
- **Resolvida — alertas episódicos:** [Alerts.php:32](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Alerts.php:32) incorpora intenção/motivo; os testes verificam segundo episódio e replay silencioso.
- **Resolvida — alerta 2:** [Alerts.php:29](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Alerts.php:29) diferencia novas tentativas. O teste executa AutoBill novamente, embora ajuste artificialmente o contador para reproduzir três tentativas com cobrança ligada.

**Correções obrigatórias novas**

- **P1 — preservar pendência quando o remoto supera o contabilizado.** [Refund.php:17](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Refund.php:17) aceita `local >= alvo`, mesmo com `local < remoto`. Cenário: intenção antiga não confirmada, alvo R$ 10, contabilizado R$ 10, remoto R$ 15. [Reconcile.php:98](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Reconcile.php:98) apaga a intenção **antes** da transação que aplica os R$ 5 restantes. Se essa aplicação falhar, o rollback não restaura a intenção; a próxima conciliação deixa de selecionar o pagamento. Exigir contabilização integral do total remoto antes da limpeza. **Teste esperado:** reproduzir esses valores, injetar falha na aplicação do excedente, comprovar preservação da pendência e, após conclusão, encerramento sem duplicação. O teste atual aumenta o remoto somente depois de encerrar a intenção.

**Ressalvas**

Core inalterado; não identifiquei outras regressões em 006/007/008/009A. Regra automático/admin sem CVV e portal com CVV preservada; sem novos vazamentos identificados em logs/e-mails.

Não executei testes nem rede; conferi os 171 PASS registrados. Persiste risco de excedente remoto ficar sem conciliação.