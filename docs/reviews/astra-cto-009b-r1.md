**Veredito: REPROVADO**

**Critérios 8–11 e alertas**

- **8: não atendido integralmente.** Há liberação prematura pelo relógio usado e recuperação após interrupção incompatível com o prazo horário, detalhadas abaixo.
- **9 e 10: atendidos nos fluxos inspecionados.** Alertas 1/2/6 em [PagarmeReconcile.php:94](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Console/Commands/PagarmeReconcile.php:94); canal nativo, destinatários, deduplicação persistente e alerta 8 por empresa/hora em [Alerts.php:21](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Alerts.php:21). Alertas 3–5, 7 e incompatibilidades usam esse canal, sem conteúdo remoto sensível.
- **11: parcialmente atendido.** Referência alternativa e bloqueio de respostas ambíguas/incompletas estão implementados; o legado limitado a duas páginas pode permanecer indefinidamente sem resolução ([Reconcile.php:135](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Reconcile.php:135)).
- Exclusão local exige confirmação remota; PENDING, falha repetida de reversão e intenções paradas/parciais possuem tratamento ([Reconcile.php:54](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Reconcile.php:54)). Deduplicação por charge e travas são reutilizadas. Regra automático/admin sem CVV e portal com CVV preservada.

**Correções obrigatórias**

1. **Contar 30 minutos desde o início da tentativa.** [Reconcile.php:155](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/Reconcile.php:155) usa `PaymentHash.created_at`, mas o hash nasce ao abrir o checkout. Cliente espera 40 minutos, confirma, recebe timeout e a consulta retorna vazia: a conciliação libera imediatamente outra cobrança, embora a primeira seja recente e possivelmente paga. Persistir o início efetivo em portal/automático e usá-lo também para detectar órfãs. **Teste:** hash antigo, tentativa recém-enviada; ausência deve bloquear até completar 30 minutos da tentativa.

2. **Recuperar interrupções dentro do prazo, preservando exclusão mútua.** A trava global tem 7200 segundos ([PagarmeReconcile.php:37](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Console/Commands/PagarmeReconcile.php:37)); SIGKILL impede o `finally` e bloqueia inclusive o CLI por até duas horas. Rever também a expiração do mutex do agendador. **Teste:** interromper execução real agendada e comprovar retomada em até uma hora, sem pagamentos duplicados.

**Ressalvas**

Redis está configurado no Compose versionado; produção não foi verificada. O CLI documentado é conservador, mas não oferece resolução para legado além das duas páginas. A interrupção intermediária continua sem causa determinada; 154 PASS não esclarecem esse risco. Permanecem lease de 120 segundos, estorno administrativo parcialmente contabilizado e possível repetição de e-mail após morte entre envio e gravação.

Não executei testes, containers ou acessos de rede; nenhuma alteração. Riscos principais: cobrança duplicada por liberação precoce e conciliação atrasada após interrupção.