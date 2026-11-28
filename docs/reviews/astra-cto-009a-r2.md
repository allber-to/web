**Veredito: APROVADO COM RESSALVAS**

**Correções da rodada 1**

- **Resolvida — erro no painel:** [Refund.php:93](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Refund.php:93) lança 422 com mensagem fixa antes da contabilização, preservando saldo/refunded nas falhas remotas. [refund-browser.mjs:14](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/refund-browser.mjs:14) navega pelo React real, preenche e salva; verifica erro visível, ausência de navegação, token preservado e consulta autenticada. Exercita o tratamento de `Refund.tsx:84` e evita o logout de `request.ts:85`.
- **Resolvida, dentro da lease — concorrência:** [InvoiceLock.php:55](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/InvoiceLock.php:55) retém as travas até `Application::terminating`, abrangendo paymentables, faturas, cliente e Payment posteriores ao retorno do driver. Não depende de `PaymentWasRefunded`. Ordenação dos IDs, reentrância pelo proprietário e aquisição sem espera das demais travas não introduzem deadlock com webhook/cron. O teste pausa dentro da contabilização e confere os totais.
- **Resolvida por contorno — reversão:** [ApplicationDateResolver.php:13](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/ApplicationDateResolver.php:13) substitui temporariamente a instância no container e usa a data original, evitando a fábrica numérica do Carbon. A evidência reproduz aridade correta falhando no FPM; o defeito interno do runtime não foi isolado. Webhook restaura em `finally`; painel, no término.
- **Resolvidas — documentação, alerta e saída:** atribuição corrigida em `009-pagarme-webhook-estorno.md:36`; confirmação tardia do alvo não gera alerta 5 em [Webhook.php:216](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Webhook.php:216). `PaymentObserver.php:26` usa `afterCommit`; o teste distingue rollback sem entregas de commit com entregas.

**Correções obrigatórias novas**

**Ressalvas**

- O painel continua **sem transação abrangente**: exceção intermediária pode deixar contabilização parcial. O término normal libera a trava; intenção confirmada com `target > refunded` bloqueia reaplicação, exigindo conferência. Não confundir isso com o rollback integral do webhook.
- **120 s não garantem cobertura irrestrita:** até três chamadas HTTP consomem 60 s; banco e contabilização não têm limite global demonstrado. Expiração durante execução permite concorrência.
- O binding afeta consumidores naquele intervalo, sem corrigir outros gateways ou a exclusão administrativa geral; o 500 da 008 permanece possível. **A 010 deve acrescentar** verificação de compatibilidade do resolver, datas, restauração e regressão HTTP/FPM antes de upgrade; atualmente verifica gateway/agendador.
- Fase B registra intenções paradas, falhas repetidas, incompatibilidades, conciliação e alertas. Core preservado; nenhuma regressão identificada em 006/007/008 ou na regra do proprietário. Logs novos usam campos restritos; a evidência contém 130 PASS e auditoria sensível zerada.

Não reexecutei testes nem acessei rede/containers; apenas leitura, sem alterações.
Riscos residuais: contabilização parcial e expiração da lease.