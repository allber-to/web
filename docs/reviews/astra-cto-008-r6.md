# Revisão CTO Astra — story 008 (rodada 6)

**Data:** 28/11/2026. **Modelo:** GPT-6-Astra, sessão nova, só leitura. **Objeto:** ponto em disputa (hash tardio do portal), commits `b8c8f02` e `3617b37`.

**Veredito: APROVADO COM RESSALVAS**

Aceito **(a)** e retiro o bloqueio da rodada 5. A justificativa é aceitar o risco residual com confirmação presencial; a janela de 120 s não elimina matematicamente o problema.

Em [InstantPayment.php:80](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/ClientPortal/InstantPayment.php:80), os valores vêm da requisição. Há validações contra a fatura, mas nenhum registro do estado utilizado na intenção. Portanto, a analogia com página antiga é válida **quando essas validações permitem o valor**, não universalmente.

O hash é persistido antes da apresentação do checkout. A tela mostra subtotal, taxas e total, e exige nova confirmação com CVV. Em [PortalPayment.php:132](/Users/luizgustavoavila/orca/projects/allberto-backend/app/PaymentDrivers/Pagarme/PortalPayment.php:132), o driver recarrega a fatura sob a trava e impede que o valor destinado à fatura ultrapasse seu saldo; eventuais taxas são exibidas separadamente.

No automático, [InvoiceService.php:276](/Users/luizgustavoavila/orca/projects/allberto-backend/app/Services/Invoice/InvoiceService.php:276) trava antes de recarregar e calcular; o driver também reconfere o valor. Isso resolve a concorrência discutida nesse caminho.

A guarda temporal bloqueia pagamentos posteriores ao hash e os ocorridos nos 120 s anteriores à sua criação. **Não cobre pausas arbitrariamente longas.** Aceito essa limitação documentada, sem exigir o quarto arquivo do core. A ampliação do README está localmente modificada, ainda sem commit.

Não reexecutei testes, acessei rede ou containers, nem validei a equivalência com WHMCS e todos os gateways. Risco aceito: após atraso superior à janela, o cliente pode confirmar outra parcial e antecipar saldo que ainda deve.