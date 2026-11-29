**Veredito: REPROVADO**

**Correções da rodada 1**

- **Resolvida — verificador:** [verify.php:15](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/deploy/easypanel/backend/verify.php:15) elimina comentários por tokens, verifica assinaturas por reflexão, `class_exists` e registro real no Artisan. Os [oito negativos:35](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/verify_check.py:35) exercitam as quebras pretendidas; confirmei mutações efetivas e sintaxe válida em memória. Os logs registram falhas específicas nas duas arquiteturas.
- **Resolvida — integridade:** [Dockerfile:4](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/deploy/easypanel/backend/Dockerfile:4) fixa URL/SHA; Composes não sobrescrevem; override local explícito documentado. Confirmei SHA e conteúdo dos 28 arquivos. O [empacotador:40](/Users/luizgustavoavila/orca/projects/allberto-backend/scripts/package-pagarme.py:40) recusa caminhos externos, exceto testes/scripts; os três hashes originais conferem com `15ea35e` e antecedem a sobreposição.
- **Resolvida — reversão:** [runbook:602](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/docs/architecture-easypanel.md:602) pausa cobranças, scheduler e workers. Reset restrito por empresa/IDs, com recusa de seleção divergente; altera tentativas/habilitação, preservando saldo/pagamentos. A habilitação original exige conferência humana com o backup.
- **Critério 5 parcialmente resolvido:** classificação entregue; aceitação residual ainda pendente.

**Correções obrigatórias novas**

Desligar JIT **por padrão na imagem**, com `opcache.jit="off"`, preservando OPcache. Os 20 HTTP/20.000 chamadas sem falhas sustentam uma mitigação, não causalidade comprovada. Falta confirmar seu efeito no Carbon arm64 aquecido; manter `ApplicationDateResolver` da 009. A homologação deve exigir zero falhas das fábricas: [image_check.py:195](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/image_check.py:195) atualmente apenas imprime essa contagem.

**Pré-condições para publicar**

As condições estão registradas na [story:70](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/docs/stories/010-pagarme-imagem-deploy.md:70) e no [runbook:671](/Users/luizgustavoavila/orca/workspaces/allberto/stingaree/docs/architecture-easypanel.md:671): arquitetura confirmada; imagem exata homologada nativamente, suíte completa, FPM aquecido e logs; release/SHA/digest; backup/APP_KEY; reversão/`!reset`; autorização; sandbox/webhook/011/e-mail. Acrescentar a configuração definitiva de JIT.

Os **429 inócuos e 221/219 pendentes** são críveis como triagem contextual. A herança idêntica à oficial em produção permite aceitação fundamentada, sem exigir saneamento integral nesta story, mas **requer decisão explícita do proprietário antes do deploy**.

Texto proposto para C5: “Nenhuma credencial operacional introduzida pelas alterações no repositório, pacote, imagem, metadados ou evidências; achados herdados inventariados, com pendências saneadas ou risco residual explicitamente aceito pelo proprietário.”

**Ressalvas**

Desligar JIT tende a custar menos em fluxos dominados por I/O; cálculo intensivo pode perder desempenho. Sem benchmark, não quantifico: medir CPU/latência.

Não editei nem acessei rede ou containers; runtime não foi reexecutado. Risco remanescente: mitigação JIT ainda sem homologação nativa completa.