**Veredito: REPROVADO**

**Critérios 1–5**

1. **Atendido.** Confirmei o SHA informado, os 28 arquivos exatamente iguais ao overlay aprovado e duas gerações idênticas em memória. Sem testes, `http.php` ou mapas Nginx. Digest correto, hash obrigatório, permissões/dono adequados e nenhum argumento de credencial: [Dockerfile:1](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/deploy/easypanel/backend/Dockerfile:1).
2. **Atendido localmente, com ressalva amd64.** Evidência convincente de volumes previamente semeados e novos, migração e gateway disponível sem intervenção: [evidence-010.txt:113](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/evidence-010.txt:113).
3. **Atendido localmente.** Reinício preserva dados/visibilidade. O wrapper delega ao `init.sh`, preservando migração/seeder; executa `ensure-gateway` antes do supervisor e aborta se falhar: [supervisord:2](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/deploy/easypanel/backend/supervisord:2).
4. **Atendido localmente.** Reversão preserva fatura/pagamento; vínculo Pagar.me comprovado somente no arm64: [evidence-010.txt:117](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/evidence-010.txt:117).
5. **Não atendido integralmente.** A varredura documentada sustenta ausência de achados no material acrescentado. Identidade com a base prova procedência, não que as ~650 ocorrências sejam falsos positivos aceitáveis: [evidence-010.txt:342](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/evidence-010.txt:342).

**Correções obrigatórias**

- [verify.php:26](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/deploy/easypanel/backend/verify.php:26): reproduzi em memória `PASS` com agendamento comentado e `autoBill()` executável sem trava. As buscas textuais aceitam comentários. Desconsiderá-los e acrescentar testes negativos. Esperado: agendamento removido/comentado, trava retirada, métodos 9001 vazios ou assinatura incompatível devem produzir saída não zero. As verificações atuais de métodos e assinatura são efetivas; scheduler/trava têm essa brecha.

**Pré-condições para publicar**

- Confirmar arquitetura e homologar a imagem exata em amd64 nativo, se aplicável: suíte completa, ciclos 2–4, HTTP após aquecimento pelos fluxos reais, JIT e grupo contábil. **HTTP 500 sem explicação bloqueia deploy**; ocorrer também na oficial não demonstra segurança.
- Classificar os achados herdados com evidência sanitizada e decisão explícita sobre pendências; não aprovar todos como falsos positivos.
- Proprietário autorizar commits/release/push/deploy; fixar URL/SHA e registrar digest; preparar backup/reversão, preservar `APP_KEY`, validar mailer padrão, chaves/webhook e matriz sandbox 011.

**Ressalvas**

Runbook cobre Redis obrigatório, PHP-FPM, proibição de Octane/estorno em fila e reversão. Composes mudam somente o build, preservando rede e configuração do banco: [runbook:588](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/deploy/easypanel/docs/../../docs/architecture-easypanel.md:588).

Não reexecutei containers/suíte nem acessei rede. Runtime amd64 e achados herdados continuam pendentes.