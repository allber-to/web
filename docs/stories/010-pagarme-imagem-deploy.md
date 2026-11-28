# 010 — Imagem própria do backend

**Estado:** pronta (GO do Fable em 28/11/2026, correções aplicadas). **Épico:** [001 — Pagar.me](../epics/001-pagarme.md). **Complexidade:** M. **Depende de:** 006 (pacote mínimo); a publicação final depende de 007–009.

**Valor:** Sem imagem própria o driver não chega ao ambiente; mantém o caminho de volta para a imagem oficial.

## Contexto

[ADR-007](../architecture.md): imagem *overlay* sobre o digest oficial 5.13.49, com o pacote do fork publicado em release e fixado por SHA-256, como já é feito com o frontend (`deploy/easypanel/Dockerfile`). A lista de gateways fica em cache permanente no Redis, o seeder zera `visible` de todos, e `public` é volume nomeado (`deploy/easypanel/compose.yml:34`).

## Escopo

**Dentro:**

- Pacote do overlay (arquivos do fork) publicado em release do `allber-to/invoiceninja` com SHA-256.
- `deploy/easypanel/backend/Dockerfile`: `FROM` o digest oficial atual, baixa e confere o pacote, copia para `/var/www/html` preservando permissões. Compose do EasyPanel e do `local-backend` passam a usar `build`.
- Conferir no script de entrada (`init.sh`): roda `migrate` na subida e quando roda o seeder. Em banco novo o seeder zera `visible` de todos e não conhece o 9001 (`PaymentLibrariesSeeder.php:113-115`, via `DatabaseSeeder.php:39`), então a migração sozinha não basta: esta story escreve um comando idempotente (`pagarme:ensure-gateway`, carregado de `app/Console/Commands`, `Kernel.php:185`) e um ponto de entrada próprio que envolve o original, rodando o comando a cada subida antes de entregar o processo ao supervisor. O comando reafirma linha, visibilidade e cache.
- Nenhum asset novo depende de `public`.
- Verificação em PHP puro no build, sem `phpunit` (dependência de desenvolvimento, ausente na imagem oficial): `getMethods()` do 9001 não vazio e a linha do agendador da 009 presente.
- A invalidação de cache da migração é da 006; esta story escreve o comando e verifica o conjunto.
- Validação local com `local-backend`: imagem nova sobe, migra e mostra o gateway; cadastro de cartão com a Pagar.me simulada.
- Reversão para o digest oficial testada localmente.
- Atualizar `architecture-easypanel.md`.
- Publicação no EasyPanel só com autorização do proprietário.

**Fora:** mudanças de rede, domínio ou banco; atualização de versão do upstream.

## Critérios de aceite

1. **Dado** o Dockerfile, **quando** construído, **então** o SHA-256 do pacote é conferido e o build falha se divergir.
2. **Dado** a imagem nova no `local-backend`, com volume existente e com volume novo (banco vazio semeado na primeira subida), **então** ela sobe saudável, migra, e "Pagar.me" aparece na lista de gateways sem limpar cache à mão.
3. **Dado** reinício do container, **então** o gateway continua visível e os dados são preservados.
4. **Dado** reversão para a imagem oficial, **então** o backend sobe e faturas e pagamentos continuam acessíveis; só o gateway Pagar.me fica inoperante.
5. Nenhuma credencial no repositório, no pacote ou na imagem.

## Testes

Build local, subida no `local-backend`, reinício, reversão.

## Riscos

Comportamento real do `init.sh` e do cache só se confirma rodando a imagem; não presumir.

## Pronto quando

Critérios de aceite atendidos com evidência; testes da story passando; revisão do Fable aceita; nenhuma credencial ou dado de cartão em código, log ou evidência; levantamento e docs atualizados se o comportamento mudar. Publicação no EasyPanel autorizada pelo proprietário.

## Arquivos

Preencher durante a implementação.

## Registro de mudanças

- 28/11/2026: criada como rascunho a partir do [levantamento](../pagarme-mapeamento.md).
- 28/11/2026: GO do Fable (nota 7) com correção: visibilidade garantida por comando a cada subida, não pela migração; critério com volume novo; verificação sem `phpunit`.
- 28/11/2026: ressalvas da revisão da 009 fase A (`docs/reviews/opus-cto-009a-r2.md`, `astra-cto-009a-r2.md`) que entram nesta story: a verificação de build confere, na imagem e na arquitetura de produção, a fábrica numérica do Carbon via HTTP após aquecimento do FPM, `opcache.jit`, a assinatura de `PaymentApplicationDateResolver` resolvido por `app()`, o grupo de testes "009A R1 data contábil" e que o mapa Nginx de `tests/Pagarme/http.php` não vai para produção; o runbook registra que a trava por fatura exige Redis em todos os gateways e que a liberação no fim da requisição só vale em PHP-FPM (não usar Octane nem estorno em worker de fila).
