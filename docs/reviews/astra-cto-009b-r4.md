**Veredito: APROVADO COM RESSALVAS**

**Correções da rodada 3**

- **Resolvida — encerramento antecipado:** [Refund.php:17](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Refund.php:17) exige contabilização de todo o total remoto. [Reconcile.php:94](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Reconcile.php:94) conserva a intenção enquanto encaminha o excedente; [Webhook.php:232](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Webhook.php:232) contabiliza e encerra na mesma transação. Replay limpa somente após verificar o valor persistido. As outras remoções explícitas tratam remoto zero ou rejeição definitiva do DELETE; não identifiquei outra limpeza prematura.
- **Resolvida — cobertura:** [reconcile.mjs:201](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/reconcile.mjs:201) cobre intenção confirmada/não confirmada, rollback, retomada de somente R$ 5 e ausência de duplicação. Também cobre remoto = alvo com local menor. [webhook.mjs:269](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/webhook.mjs:269) verifica excedente, HTTP 503, pendência preservada e reentrega.
- **Resolvida — identidade e retentativa:** `created_at` participa da deduplicação; [Refund.php:76](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Refund.php:76) preserva timestamp e Idempotency-Key na mesma intenção, com assertivas em [webhook.mjs:175](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/webhook.mjs:175).
- **Resolvida — motivo:** [Alerts.php:32](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Alerts.php:32) inclui motivo mesmo com intenção aberta; testes distinguem `processing`/`pending` e deduplicam replay.
- **Resolvida — documentação:** [README-009.md:125](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/README-009.md:125) registra intervenção administrativa, GET horário e dependência de nova tentativa automática para renovar o alerta 2.

**Correções obrigatórias novas**

**Ressalvas**

Core inalterado; nenhuma regressão identificada em 006/007/008/009A. Regra automático/admin sem CVV e portal com CVV preservada. Sem novo vazamento identificado; a evidência contém 177 PASS e auditoria sensível zerada.

Não executei testes, containers ou rede; os resultados executados são evidência do desenvolvedor.  
Persistem limites herdados: intervenção manual abaixo do alvo sem webhook, lease de 120 segundos e possível reenvio de e-mail após interrupção entre envio e gravação.