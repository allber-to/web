# Revisão CTO Astra — story 007 (rodada 1)

**Data:** 28/11/2026. **Modelo:** GPT-6-Astra, sessão nova, só leitura. **Objeto:** commit `0168183`.

**Veredito: APROVADO COM RESSALVAS**

O commit `0168183` atende aos oito critérios no fluxo implementado, com cobertura simulada compatível com os 44 PASS apresentados. A aprovação da story não comprova compatibilidade com a conta real.

Referências abaixo: `PortalPayment.php` e `Payload.php` estão em `app/PaymentDrivers/Pagarme/`.

- **C1:** token novo em `PortalPayment.php:80`; pedido em centavos, BRL e 1x em `Payload.php:144`; Payment com charge e valor retornado em `PortalPayment.php:171` e `:196`. Captura parcial preserva saldo restante.
- **C2:** navegador exige CVV em `resources/views/portal/ninja2020/gateways/pagarme/pay.blade.php:22`; servidor valida em `Payload.php:132`, antes de qualquer chamada remota (`PortalPayment.php:83`). Usa `card_id` + `card.cvv`.
- **C3:** recusa encerra antes da criação do Payment em `PortalPayment.php:166`; traduções seguras em `DeclineReason.php:9`.
- **C4:** `processing`/`pending` viram PENDING em `PortalPayment.php:200`, conforme D2.
- **C5:** gateway, BRL e valor comparados ao hash em `PortalPayment.php:53`; cartão restrito ao cliente/gateway em `:74` e `:109`; faturas conferidas em `:85`.
- **C6:** travas ordenadas em `PortalPayment.php:90`, releitura do hash/saldo em `:119` e `:127`, idempotência em `Payload.php:151`. A evidência cobre sessões independentes, inclusive hashes diferentes.
- **C7:** Request limpo em `PortalPayment.php:44`; log guarda somente operação/status em `PagarmePaymentDriver.php:102`. CVV usa `password`, excluído do flash inclusive no erro CSRF (`app/Exceptions/Handler.php:92` e `:236`). CSRF permanece ativo em `app/Http/Kernel.php:114`.
- **C8:** origem persistida em `PortalPayment.php:193` e preservada no recadastro em `CreditCard.php:103`.

**Correções obrigatórias**

**Ressalvas**

1. **`card_token` é risco real de compatibilidade.** A restrição registrada em [README-007.md:51](/Users/luizgustavoavila/orca/projects/allberto-backend/tests/Pagarme/README-007.md:51) não permite concluir que a conta seja Gateway. Basta deixar a comprovação para a **011 como condição impeditiva de produção**. Se a conta for PSP, mudar para token → criar cartão → `card_id`, reaproveitando `ApiClient.php:23`, e homologar o comportamento do CVV nesse fluxo. Não exigiria essa mudança agora sem conhecer o modelo da conta.
2. **Registro local existe antes da cobrança:** `PortalPayment.php:147` persiste a tentativa. Isso não garante Payment imediato: falha após captura pode deixar somente a tentativa incerta, bloqueando novas cobranças até a conciliação da 009.
3. **PENDING baixa saldo e dispara eventos/possível recibo antecipadamente**, pelo helper nativo (`BaseDriver.php:305`, `:355`, `:359`). Diferença aceita por D2.
4. Endereço é obrigatório, sem preenchimento fictício; a validação é estrutural (`Payload.php:53`), inclusive UF apenas por duas letras. Cadastro remoto existente continua sem atualização.
5. O core permanece limitado a [Gateway.php:287](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Models/Gateway.php:287). A 007 não amplia esse diff. Chave primária consolidada na 000006 conforme decisão.

**Paridade WHMCS**

- Ambos usam cliente, itens, cartão salvo com CVV/endereço, descritor e charge como referência; metadata agora identifica faturas/hash do Ninja.
- Novo cartão tokenizado no navegador, 1x fixo, idempotência e endereço obrigatório são diferenças deliberadas.
- CVV obrigatório em todo pagamento com cartão salvo no portal é mais estrito que o WHMCS; admin/cron pertencem à 008.
- Recusas mantêm mensagens seguras em português; HTTP 4xx usa mensagem genérica. O descritor não reproduz o fallback/limite de 13 caracteres do WHMCS (`Payload.php:159`; `pagarme.php:1597`).

Não reexecutei testes, acessei rede ou alterei arquivos; recibos/PDF e múltiplas faturas permanecem sem evidência funcional.
Risco remanescente: compatibilidade da conta na 011 e resolução de pagamentos incertos/PENDING na 009.