# Revisão CTO Astra — story 008 (rodada 3)

**Data:** 28/11/2026. **Modelo:** GPT-6-Astra, sessão nova, só leitura. **Objeto:** commit `1082fe6`.

**Veredito: REPROVADO**

**Correções da rodada 2**

- **Hash tardio: parcialmente resolvida.** A igualdade solicitada está implementada em [TokenPayment.php:67](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:67), mas permanece o cenário abaixo.
- **PENDING excluído: resolvida** para cobrança automática; filtra pagamento e vínculo excluídos em [TokenPayment.php:61](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:61).
- **`attempt_consumed`: resolvida.** Marcação atômica da primeira execução em [TokenPayment.php:28](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:28); replay não volta a consumir.

Não identifiquei bloqueio legítimo introduzido pela igualdade: compara valores líquidos arredondados em centavos; a taxa permanece separada em `amount_with_fee` ([AutoBillInvoice.php:154](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Invoice/AutoBillInvoice.php:154)). Integral, parcial única, recorrente e emissão seguida de cron permanecem funcionais. A regra do proprietário continua implementada: recorrência e “Cobrar” usam cartão salvo sem CVV ([TokenPayment.php:82](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/TokenPayment.php:82)).

**Correções obrigatórias novas**

1. **P1 — igualdade monetária não identifica intenção antiga.** Fatura de R$ 100, parcial de R$ 50: B calcula R$ 50 e pausa antes do INSERT; A cobra R$ 50; B persiste depois da invalidação de [OrderPayment.php:62](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/OrderPayment.php:62). Agora `partial=0`, `balance=50`: a igualdade passa e B cobra outros R$ 50. Cron, botão e emissão compartilham esse caminho. Vincular a intenção ao estado original da fatura, validado sob trava; acrescentar regressão **50/100**. A fixture atual cobre somente **30/100**.

2. **P1 — fechar o caminho pelo portal.** [PortalPayment.php:134](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/PortalPayment.php:134) aceita hash tardio de R$ 30 após outra cobrança deixar R$ 70. Também não consulta PENDING ativo: uma tentativa `recorded` deixa de bloquear novo checkout. Aplicar proteção contra intenção desatualizada e PENDING, com regressões portal × automático.

**Ressalvas para a 009–011**

O [500 documentado](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/README-008.md:45) impede considerar validado o desbloqueio pela interface. CLI comprova o serviço; é necessário corrigir/homologar HTTP ou validar procedimento operacional alternativo. Excluir localmente não cancela a cobrança remota: confirmar sua resolução antes de recobrar. Permanecem conciliação/webhook, alertas e homologação de recorrência/endereço.

Não reexecutei testes; conferi código e evidência de 86 PASS. Risco remanescente: repetição da parcial e antecipação do saldo.