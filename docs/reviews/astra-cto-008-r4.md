# Revisão CTO Astra — story 008 (rodada 4)

**Data:** 28/11/2026. **Modelo:** GPT-6-Astra, sessão nova, só leitura. **Objeto:** commit `bda5573`.

**Veredito: REPROVADO**

**Correções da rodada 3**

- **30/100 e 50/100 resolvidos entre execuções pelo job:** cron, botão em lote e emissão recorrente chegam à trava antes do cálculo em [AutoBill.php:70](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Jobs/Cron/AutoBill.php:70). Isso não cobre os chamadores diretos abaixo.
- **Reentrância correta:** verifica dono, separa Fibers e mantém a liberação no escopo externo, sem readquirir a trava ([InvoiceLock.php:21](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/InvoiceLock.php:21)). O lease de 120 segundos supera POST + repetição, limitados a 40 segundos; a consulta posterior tem limite de 20 segundos ([ApiClient.php:64](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/ApiClient.php:64)). Isso não estabelece teto absoluto para processamento/banco.
- **Perdedor não consome tentativa.** O próximo cron reavalia faturas habilitadas, vencidas e com saldo ([AutoBillCron.php:137](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Jobs/Cron/AutoBillCron.php:137)). Cobrança manual com automático desligado exige novo clique.
- **Portal parcialmente resolvido:** PENDING e incerteza bloqueados; hash anterior ao pagamento também ([PortalPayment.php:134](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/PortalPayment.php:134)). Permanece a janela descrita abaixo.

**Adendo da ADR-007**

Não aprovo como redigido. Alterar um terceiro arquivo é justificável, mas `AutoBill.php` não é o ponto comum mínimo. Mover essa proteção para [InvoiceService.php:269](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Invoice/InvoiceService.php:269), preservando atualização, saída sem tentativa e log, cobre os chamadores sem acrescentar um quarto arquivo.

**Correções obrigatórias novas**

1. **P1 — chamadas diretas continuam vulneráveis.** [TriggeredActions.php:41](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Invoice/TriggeredActions.php:41) é alcançável pela API de criação/edição; [PaymentSchedule.php:155](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Scheduler/PaymentSchedule.php:155) pelo parcelamento exposto no frontend. Podem calcular R$ 50, pausar, outro fluxo pagar R$ 50 e depois persistir/cobrar os R$ 50 restantes. A trava do driver entra tarde; igualdade não distingue essa intenção. Centralizar a trava antecipada e acrescentar regressões desses caminhos. **Bloqueia a story.**

2. **P1 — timestamp não cobre toda intenção tardia do portal.** [InstantPayment.php:213](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/ClientPortal/InstantPayment.php:213) calcula antes de salvar o hash em `:269`, sem trava. Se outro pagamento ocorrer nesse intervalo, o hash pode nascer depois dele: escapa da invalidação e da comparação temporal, permitindo repetir R$ 30 ou R$ 50. Vincular a intenção ao estado usado no cálculo e testar essa intercalação real; retrodatação artificial não a reproduz.

**Ressalvas**

Segunda parcial legítima pode ser recusada no mesmo segundo; reabrir depois permite prosseguir. Regra do proprietário preservada: automático/admin sem CVV; portal exige CVV. Evidência contém 100 PASS, incluindo 006/007.

Não reexecutei testes nem acessei rede/containers. Risco remanescente: cobrança repetida da parcial nos caminhos indicados.