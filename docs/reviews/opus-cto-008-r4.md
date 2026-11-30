# Revisão CTO Opus — story 008 (rodada 4)

**Data:** 28/11/2026. **Modelo:** Opus 5.5, esforço alto, só leitura. **Objeto:** commit `bda5573`. **Veredito:** APROVADO COM RESSALVAS, sem correção obrigatória. Reconheceu não ter visto o caso 50/100 na rodada 3.

Resolvidos: 50/100 e 30/100 em cron, botão e emissão (valor calculado sob a trava, `AutoBill.php:70`); reentrância sem deadlock (`InvoiceLock.php:21-38`); trava de 120 s contra ~45 s de pior caso; perdedor não gasta tentativa e o cron tenta no dia seguinte; portal bloqueia PENDING, incerto e intenção antiga sem barrar segunda parcial legítima.

Adendo da ADR-007: aprovado (alteração mínima).

Ressalvas: `TriggeredActions.php:41` (API com `auto_bill=true`) e `PaymentSchedule.php:155` (parcelamento programado, agendador horário) calculam fora da trava; correção mínima é mover a trava para `InvoiceService::autoBill()` (`InvoiceService.php:269`). Não bloqueia a 008, mas é condição de produção se esses recursos forem usados. Botão sem retorno ao perdedor; 500 na exclusão; conciliação e alertas na 009; homologação na 011.
