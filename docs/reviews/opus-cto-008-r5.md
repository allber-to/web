# Revisão CTO Opus — story 008 (rodada 5)

**Data:** 28/11/2026. **Modelo:** Opus 5.5, esforço alto, só leitura. **Objeto:** commit `b8c8f02`. **Veredito:** APROVADO COM RESSALVAS, sem correção obrigatória.

Resolvidos: trava antes do cálculo para os três únicos chamadores de `autoBill()` no core (`InvoiceService.php:276-283`, fatura recarregada sob a trava); perdedor sem tentativa e sem exceção; reentrância e expiração corretas; hash tardio do portal bloqueado (`PortalPayment.php:145`), com risco residual não plausível (cálculo e hash na mesma requisição, `InstantPayment.php:44-291`).

Adendo da ADR-007 com `InvoiceService.php`: aprovado (9 linhas; `AutoBill.php` fora do overlay).

Ressalvas: trava depende de Redis em todos os gateways (registrar no runbook); mensagem do portal deve pedir para aguardar alguns minutos; perdedor silencioso no botão, `TriggeredActions` e `PaymentSchedule` (documentar; parcela com auto-bill desligado pode ficar sem cobrança); 500 na exclusão; 009 e 011.
