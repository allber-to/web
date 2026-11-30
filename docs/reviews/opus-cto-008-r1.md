# Revisão CTO Opus — story 008 (rodada 1)

**Data:** 28/11/2026. **Modelo:** Opus 5.5, esforço alto, só leitura. **Objeto:** commit `51d0100`.

**Veredito:** APROVADO COM RESSALVAS, dependente de uma correção obrigatória. Critérios 1–6 atendidos; core inalterado; nada de 009/010 antecipado; sem PAN, CVV ou chave na evidência.

## Correção obrigatória

1. **Cobrança dupla após repetição** (`TokenPayment.php:85-100`): se o primeiro POST cai por timeout de leitura e a repetição com a mesma chave volta 400/401/403/404/412/422, a tentativa vira `declined` e deixa de bloquear; no dia seguinte um hash novo cobra outra vez. Depois de repetir, qualquer resposta fora de 2xx vira `uncertain`; só charge `failed` no corpo é recusa definitiva. Teste: 422 na repetição após desconexão, próximo cron só faz GET.

## Ressalvas

- 401/403 enviam ao cliente e aos administradores "Confira seu cadastro e cartão"; com chave errada, todos os clientes recebem e o auto-bill desliga em 3 dias. Usar texto de serviço indisponível ou não avisar o cliente nesses casos.
- Tentativa incerta pode travar a fatura até a 009 (pedido não encontrado, várias faturas, mais de 30 pedidos); a 008 não entra em produção sem a 009 ou procedimento manual documentado.
- Resolução depende de `charges[0].customer.id` na listagem real (011).
- Valor capturado acima do pedido é aceito; rejeitar acima de `amount_with_fee`.
- Fatura já paga ou saldo alterado devolve "cobrança já em andamento"; usar mensagem própria.
- Endereço omitido precisa de validação na 011.
- `attempt_consumed=true` também aparece em sucesso.

## Paridade WHMCS

Igual na regra do proprietário: cron e captura pelo admin com cartão salvo e sem CVV; paid, pending e recusa equivalentes. Diferenças melhores: trava, tentativa persistida, idempotência, falha de rede como incerta. Diferenças aceitas: PENDING baixa saldo, endereço condicional, botão por job.
