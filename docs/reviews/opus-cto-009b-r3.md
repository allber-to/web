# Revisão CTO Opus — story 009, fase B (rodada 3)

**Data:** 29/11/2026. **Modelo:** Opus 5.5, esforço alto, só leitura. **Objeto:** commit `5ece0cb`. **Veredito:** APROVADO COM RESSALVAS, sem correção obrigatória.

**Correções da rodada 2 (todas resolvidas):** `Refund::clearCompletedIntent` (`Refund.php:14-22`) só encerra com alvo inteiro positivo, remoto e local alcançando o alvo; chamado em `Webhook.php:216` e após `refundPayment` na mesma transação (`:237`). Estorno parcial e contabilização parcial mantêm a intenção; remoto acima do alvo aplica só a diferença, encerra e alerta; sem reaplicação (total remoto vs local). `confirmedLater` com conciliações em 31 e 91 min: intenção nula, sem log, e-mail ou GET, saldos idênticos. Conciliação: `refund_stalled` só com alvo > contabilizado (`Reconcile.php:70`), encerra antes de `refund_remote_detected` (`:98-104`), caso `appliedLater`. Alertas episódicos com hash + chave da intenção ou motivo (`Alerts.php:32-33`, `Reconcile.php:77-79`), dois episódios e replay silencioso nos cinco tipos. Alerta 2 com fatura + última tentativa automática (`Alerts.php:29-30`), teste `exhaustedAgain`.

**Ressalvas:**
- Testes ausentes: conciliação com intenção travada, remoto = alvo e local menor (manter e alertar uma vez); webhook com remoto > alvo e intenção aberta.
- Estorno remoto de intenção travada sem webhook: conciliação não contabiliza, alerta uma vez e repete GET horário até o admin refazer o estorno com o mesmo valor (registrar no README).
- Chave da intenção determinística (valor anterior e alvo): nova intenção idêntica após outra encerrada com remoto zero não gera novo `refund_stalled` (incluir `created_at`).
- `reconcile_inconclusive` com intenção aberta ignora o motivo.
- Alerta 2 depende de nova tentativa automática.
- Sem regressão 006–009A; regra do CVV intacta; logs e e-mails só com IDs e hashes; core inalterado.
- Herdadas: mailer padrão (010), e-mail repetido após morte entre envio e gravação, lease de 120 s.
