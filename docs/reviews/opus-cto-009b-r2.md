# Revisão CTO Opus — story 009, fase B (rodada 2)

**Data:** 28/11/2026. **Modelo:** Opus 5.5, esforço alto, só leitura. **Objeto:** commit `e510bb2`. **Veredito:** APROVADO COM RESSALVAS, sem correção obrigatória.

**Correções da rodada 1 (todas resolvidas):** `started_at` antes do POST no portal (`PortalPayment.php:159`) e no automático (`TokenPayment.php:96`), usado nas regras de órfã e não encontrada (`Reconcile.php:52,160-163`), ausência bloqueia (`:182-186`); `withoutOverlapping(50)` (`Kernel.php:57`) e trava global 3000 s (`PagarmeReconcile.php:43`), SIGKILL coberto; `failed` sem `paid_amount` aceito, `canceled` exige zero (`Reconcile.php:188-193`), indecisão gera `reconcile_inconclusive`; dedupe por evento (`Webhook.php:129`, `OrderPayment.php:51`), 1/2/6 por fatura e situação, 8 por empresa/hora (`Alerts.php:27-33`); legado removido e CLI manual com quatro opções, sob travas, validando code, metadata, charge única, cliente, valor, BRL, cartão (`Reconcile.php:195-214`), sem duplicar Payment; e-mail após a última liberação da trava (`Alerts.php:46-52`, `InvoiceLock.php:11-21,60-70`); try/catch no 401/403 (`ApiClient.php:115-120`); intenções concluídas limpas (`Reconcile.php:61-64`); alerta 1 após reativação (`Alerts.php:29-30`). Sem regressão 006–009A; regra do CVV preservada; logs e e-mails só com IDs e hashes.

**Ressalvas:**
- `refund_stalled`, `refund_incomplete`, `refund_remote_detected`, `reconcile_inconclusive`, `deleted_payment_remote_active` deduplicam só pelo hash, sem expiração: segundo episódio no mesmo Payment fica sem e-mail. Sem risco de dinheiro; recomendo incluir a chave da intenção ou o motivo, com teste de dois episódios.
- Alerta 2 (`auto_bill_exhausted`) não volta após reativação e novo esgotamento; aplicar o mesmo tratamento do alerta 1.
- Tentativas sem `started_at` ficam bloqueadas sem alerta (aceitável: nada em produção).
- Execução acima de 50 min pode se sobrepor à seguinte; proteção fica nas travas por fatura e no dedupe por charge.
- Herdadas: mailer padrão em vez do da empresa (010); e-mail pode repetir se o processo morrer entre envio e gravação; lease de 120 s; interrupção da entrega `5a14399` sem causa.
