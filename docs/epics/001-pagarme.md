# Épico 001 — Pagar.me no Allberto

**Estado:** aberto em 28/11/2026. **Origem:** [levantamento](../pagarme-mapeamento.md), revisado por Fable 5.2 e Astra; respostas do proprietário na seção 6 do levantamento; [ADR-007](../architecture.md).

## Objetivo

Cobrar clientes novos do Allberto no cartão de crédito pela Pagar.me, com a regra do WHMCS: cobrança recorrente automática e cobrança de fatura aberta quando o cliente tem cartão salvo.

## Escopo da v1

**Dentro:** driver Pagar.me no backend (cartão de crédito à vista); cadastro e remoção de cartão no portal; pagamento no portal com cartão novo ou salvo (CVV obrigatório no salvo); cobrança automática e botão "Cobrar" sem CVV; análise antifraude como pagamento pendente; webhook com reconsulta à API; estorno pelo painel e reflexo de estorno/chargeback feitos na Pagar.me; travas contra cobrança dupla; conciliação; alertas; imagem própria do backend; homologação no sandbox.

**Fora:** parcelamento; Pix e boleto; antifraude próprio (cooldown); APIs para os apps da StayCloud; migração de clientes ou cartões do WHMCS; provisionamento de serviços; e-mail real em produção (pré-requisito de operação, fora do épico).

## Stories

| # | Story | Depende de | Complexidade |
|---|---|---|---|
| [006](../stories/006-pagarme-gateway-cartao.md) | Gateway Pagar.me e cartão salvo | — | M |
| [007](../stories/007-pagarme-portal.md) | Pagamento pelo portal | 006 | M |
| [008](../stories/008-pagarme-cobranca-automatica.md) | Cobrança automática e botão "Cobrar" | 006 | G |
| [009](../stories/009-pagarme-webhook-estorno.md) | Webhook, estorno, conciliação e alertas | 007, 008 | G |
| [010](../stories/010-pagarme-imagem-deploy.md) | Imagem própria do backend | 006 | M |
| [011](../stories/011-pagarme-sandbox.md) | Homologação no sandbox | 006–010 | M |

Ordem: 006, que entrega a base comum (pedido e trava por fatura); depois 007 e 008 em paralelo; depois 009. A 010 pode começar após a 006. A 011 fecha o épico.

## Forma de trabalho

- Código no fork `allber-to/invoiceninja`, numa branch sobre a 5.13.49 (`15ea35e`). Só arquivos novos, mais três do core: `app/Models/Gateway.php`, `app/Console/Kernel.php` (agendamento da conciliação) e `app/Services/Invoice/InvoiceService.php` (trava por fatura desde o cálculo do valor em todos os caminhos de auto-bill; adendo da ADR-007, story 008). Revisa a ADR-006 pela [ADR-007](../architecture.md).
- Decisão do proprietário (28/11/2026), substituindo a anterior: o Astra (GPT-6-Astra) escreve o código; Fable 5.2 e uma sessão independente do Astra revisam como CTO (até a 007; a partir da 008, por nova decisão do proprietário, a revisão de CTO é do Opus com esforço alto e de uma sessão independente do Astra, sem o Fable), conferindo paridade com o WHMCS; nenhuma story avança sem aprovação do CTO. O Opus coordena, roda os testes e confere evidências. O desenvolvimento segue sem depender do proprietário, exceto push, release, deploy e credenciais.
- Push, release e deploy só com autorização explícita do proprietário.
- Nenhuma credencial no Git, em pacote ou em imagem.

## Pré-requisitos do proprietário

- Perguntar à Pagar.me (gerente ou suporte) se a marcação de recorrência (`recurrence_cycle`, `payment_origin`) é exigida para a nossa conta, antes da 008. Responsável: Luiz.
- Chaves de sandbox da Pagar.me (secreta e pública), entregues fora do Git, antes da 011.
- Cadastro do webhook no painel da Pagar.me (pode ser feito pelo Chrome).
- Para produção, fora do épico: transporte de e-mail real, `auto_email_invoice` ligado e política `auto_bill` definida.

## Pronto do épico

Todas as stories aceitas pelo revisor; matriz da 011 aprovada no sandbox com evidências; nenhuma credencial versionada; reversão para a imagem oficial documentada e testada.

## Riscos

- Cobrança dupla (dois workers, clique duplo, timeout): travas e tentativa persistida (008).
- Pendente conta como pago e dispara "fatura paga" (D2 do levantamento).
- Estorno com falha marcado como feito pelo Ninja (009).
- Upgrade do upstream exige refazer o diff de `Gateway.php` (010).

## Andamento

- 29/11/2026: stories 006, 007, 008 e 009 aprovadas pelos CTOs (código local no fork do backend, sem push). Próximas: 010 (imagem e deploy; publicar exige autorização do proprietário) e 011 (sandbox; exige chaves e configuração do webhook pelo proprietário).
- 29/11/2026: story 010 aprovada pelos CTOs para o escopo local (imagem overlay com JIT desligado, pacote SHA-256 `5af6e14d…97f6`). Publicação aguarda as pré-condições do proprietário listadas na story. Próxima: 011 (sandbox), que depende de chaves e webhook do proprietário.
