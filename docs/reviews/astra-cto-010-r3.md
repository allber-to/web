**Veredito: APROVADO COM RESSALVAS**

**Correções da rodada 2**

- **Resolvida — JIT:** [Dockerfile:28](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/deploy/easypanel/backend/Dockerfile:28) instala o INI compartilhado; [verify.php:30](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/deploy/easypanel/backend/verify.php:30) rejeita JIT ativo por exceção explícita. O negativo registra exit 1. Evidências CLI/FPM mostram `off`, `jit.on=false` e OPcache preservado, inclusive após a suíte arm64.
- **Resolvida — zero falhas:** [image_check.py:201](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/image_check.py:201) exige zero. Confirmei em memória que as guardas dos três runners aceitam zero e rejeitam uma falha.
- **Resolvida — reset:** [runbook:646](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/docs/architecture-easypanel.md:646) restringe empresa/IDs, recusa seleção divergente e zera tentativas sem escrever `auto_bill_enabled`. Testes cobrem ambos os estados.
- **Resolvida — negativos:** [verify_check.py:56](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/verify_check.py:56) acrescenta `resolve`; nove negativos por arquitetura exigem mensagens específicas.

Confirmei SHA e conteúdo dos 28 arquivos do pacote. Driver/core inalterados; nenhuma regressão identificada nos critérios 1–4. O critério 5 continua parcialmente atendido, sem agravamento identificado.

**Correções obrigatórias novas**

**Pré-condições para publicar**

A lista do [runbook:685](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/docs/architecture-easypanel.md:685) contempla: aceite explícito do proprietário sobre os achados herdados ou saneamento; arquitetura e homologação nativa da imagem exata, JIT desligado, suíte/FPM aquecido sem falhas e logs; autorização, commit docs/deploy, release/SHA/digest; backup/APP_KEY; reversão pausada/`!reset`; BuildKit e primeiro build no EasyPanel; sandbox, webhook, matriz 011 e entrega real de e-mail.

**Ressalvas**

O custo medido (+7–8% latência, +9–11% CPU) é aceitável para esta mitigação de estabilidade; a amostra pequena não comprova capacidade em produção.

Não reexecutei runtime nem inventariei a ordem completa de `conf.d`: os logs sustentam ausência de sobrescrita efetiva nas execuções registradas. Permanecem pendentes a homologação nativa aplicável e a aceitação do risco herdado.