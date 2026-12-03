# S6 — Área do cliente, produtos e combos (depois do go-live de 01/12)

Decisões (29/11): checkout continua na **Kiwify**; senha criada **logo após pagar**; PDFs **sem marca d'água**;
**lançar 01/12** com a Kiwify entregando o PDF e migrar os compradores para a área nova em seguida.

## O que o cliente vê
1. Paga na Kiwify → redirecionado para `/obrigado` no nosso site: "Pagamento aprovado! Enviamos um link para criar sua senha."
2. Em segundos chega o e-mail "Crie sua senha" (link de uso único, vale 7 dias). Ao criar a senha, entra direto na conta.
3. `/conta`: lista **só os PDFs que ele comprou** (de todos os pedidos), com botão de download. Acesso vitalício.
4. Entradas seguintes: e-mail + senha. "Esqueci a senha" manda novo link por e-mail.
5. Comprou outro produto/combo depois? Os PDFs novos aparecem na mesma conta logo após o pagamento (mesmo e-mail).

Por que e-mail e não a senha direto em `/obrigado`: a Kiwify não documenta se o redirecionamento leva o número do pedido;
sem isso, qualquer pessoa que soubesse o e-mail de um comprador poderia criar a senha dele. Se a compra de teste da S4
mostrar que o redirecionamento traz o pedido (validável contra o webhook), a senha passa a ser criada direto em `/obrigado`.

## O que o admin faz
- **Produtos**: cada item vendável é um produto com 1 ou vários PDFs (um combo é um produto com vários PDFs),
  preço, link do checkout Kiwify e o ID do produto na Kiwify (é por ele que o webhook sabe o que liberar).
- **Clientes**: lista, PDFs liberados, liberar/remover acesso manualmente, reenviar link de senha.
- **Importar compradores** de antes da S6 (reprocessando os webhooks guardados desde a S4, ou CSV exportado da Kiwify).

## Regras
- Acesso só aos arquivos dos produtos com pedido aprovado; reembolso/chargeback remove o acesso daquele pedido.
- Download sempre autenticado (nunca link público); PDFs continuam fora do `public_html`.
- Senha argon2id, sessão HttpOnly/Secure/SameSite, limite de tentativas — mesmo padrão do painel (sem 2FA para cliente).
- E-mail via SMTP de uma caixa da Hostinger (ex.: `contato@dominio`).

## Modelo de dados (rascunho)
`products` (title, description, price_cents, checkout_url, kiwify_product_id, cover_media_id, active) ·
`product_files` (product_id, media_id, sort) · `customers` (email único, name, phone, password_hash, last_login) ·
`entitlements` (customer_id, product_id, order_id, granted_at, revoked_at) · `customer_tokens` (criar/redefinir senha, uso único).

## Pendências para decidir na S6
- Onde os combos são vendidos: seção "Mais kits" na página atual, página própria por combo, ou só como order bump na Kiwify.
- Remetente e caixa de e-mail (credenciais SMTP).
