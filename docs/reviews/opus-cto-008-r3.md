# Revisão CTO Opus — story 008 (rodada 3)

**Data:** 28/11/2026. **Modelo:** Opus 5.5, esforço alto, só leitura. **Objeto:** commit `1082fe6`. **Veredito:** APROVADO COM RESSALVAS, sem correção obrigatória.

Correções da rodada 2 resolvidas: igualdade de valor sob a trava (`TokenPayment.php:65-67`), PENDING excluído ignorado (`:61-62`), `attempt_consumed` atômico (`:27-31`). A igualdade não barra cobrança legítima (taxa fora da comparação; mesmo decimal nos dois lados).

Ressalvas: 500 na exclusão de pagamento é do core da imagem (`PaymentApplicationDateResolver.php:37`, via `DeletePaymentV2`) e afeta qualquer exclusão; até a 009, desbloqueio manual só por CLI — corrigir a imagem ou documentar o roteiro antes de produção. PENDING, `processing`, `uncertain` e excedente travam até a 009; faltam alertas para excedente e 401/403. Parcial maior que o saldo bloqueia sempre (registrar). Validar na 011 a listagem real, endereço omitido e `payment_origin`.

Nota do coordenador: o caso 50/100 apontado pelo Astra-CTO na mesma rodada (igualdade passa quando o restante é igual à parcial) não foi considerado nesta revisão e levou à correção da rodada 4.
