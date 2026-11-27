# Kit Natal 20 Dias — Sprints para o Claude Code

Nov 27, 2026 · @Alvaro Gabriel

## Decisão de hospedagem

**Vamos usar o plano Premium como está, com site estático + API em PHP + MySQL.** O Premium não roda Node.js: a Hostinger só libera apps Node nos planos Business e Cloud ([fonte](https://www.hostinger.com/support/how-to-deploy-a-nodejs-website-in-hostinger/)). Isso não atrapalha o projeto, porque a página de vendas e o painel não precisam de servidor Node.

- **Frontend:** React + Vite + TypeScript, gerado como arquivos estáticos. Carrega rápido e não tem servidor para cair.
- **Backend:** PHP 8 puro, sem framework, só alguns endpoints: login do painel, CRUD de conteúdo, upload, leads e webhooks da Kiwify. PHP é o que o Premium roda nativamente.
- **Banco:** o MySQL que já vem no plano.
- **Alternativa:** subir para o Business e fazer tudo em Next.js. Só vale se você quiser o stack todo em TypeScript. Para esta v1, o ganho não paga o custo.

Pendente: não consegui acessar sua conta. Não existe conector da Hostinger nesta sessão. Se você instalar o conector oficial (deixei a sugestão no chat), o Claude Code consegue configurar DNS, subdomínio e deploy direto. Sem ele, o deploy é por SSH/Git, explicado na seção de deploy.

## Visão e escopo da v1

**Objetivo: página de vendas no ar e convertendo tráfego da Meta até 01/12, com o checkout da Kiwify.** O painel permite editar a oferta sem mexer em código.

**Entra na v1:**

- Página de vendas em uma única tela que rola (`/`), pensada primeiro para celular, com o calendário interativo dos 20 dias.
- Popup de saída oferecendo "3 atividades grátis no WhatsApp" em troca do telefone, com consentimento LGPD.
- Painel em `admin.` + domínio: login com 2FA e edição de produto, preço, desconto, imagens, textos, prévias dos 20 dias e link do checkout.
- Receptor dos webhooks da Kiwify, que grava leads e vendas e repassa os eventos ao n8n.
- Pixel da Meta no navegador e Conversions API no servidor.
- Páginas de política de privacidade e termos de uso.

**Fica para a v2 (janeiro):**

- Checkout próprio com Mercado Pago.
- Entrega do PDF com link que expira e marca d'água.
- Versões em inglês e espanhol.
- Testes A/B dentro do painel.

## Arquitetura e modelo de dados

**Um repositório com três partes: duas aplicações estáticas (venda e admin) e uma API PHP. Tudo no mesmo plano Premium.** A página de vendas lê a configuração da oferta em `GET /api/public/offer` e guarda o resultado em cache de 60 segundos. Assim, o que você muda no painel aparece no site em até 1 minuto, sem precisar de novo deploy.

&#91;embedded content: arquitetura · 3 partes no Premium, 3 serviços externos\]

O anúncio leva à página, o clique no CTA leva à Kiwify, e a Kiwify devolve os eventos para a nossa API. A API alimenta o n8n e a Meta.

```
kit-natal/
├─ apps/
│  ├─ sales/        # React+Vite → public_html/
│  └─ admin/        # React+Vite → admin.dominio/
├─ api/             # PHP 8 → public_html/api/
│  ├─ public/index.php   # router único
│  ├─ src/ (Auth, Offer, Leads, Webhooks, Capi, Upload)
│  └─ migrations/*.sql
├─ storage/         # FORA do public_html (uploads, logs)
├─ .github/workflows/deploy.yml
└─ CLAUDE.md
```

| Tabela | Campos principais | Para que serve |
| --- | --- | --- |
| `offers` | slug, title, price\_cents, compare\_cents, checkout\_url, countdown\_until, active | Oferta exibida na página |
| `offer_blocks` | offer\_id, type (hero, faq, bonus…), json, sort | Textos e seções editáveis |
| `days` | offer\_id, day\_num 1–20, title, skill, preview\_image | Calendário interativo |
| `media` | path, mime, size, sha256, alt | Imagens e PDFs enviados |
| `leads` | phone\_e164, name, email, source (popup, checkout, abandono), consent\_at, utm\_\* | Base de recaptação |
| `orders` | kiwify\_order\_id, status, amount\_cents, bumps\_json, phone, email, utm\_\* | Vendas vindas dos webhooks |
| `webhook_events` | provider, event, payload\_json, signature\_ok, processed\_at | Auditoria e idempotência |
| `admins` | email, password\_hash, totp\_secret, last\_login | Acesso ao painel |
| `audit_log` | admin\_id, action, diff\_json, ip, at | Registro de quem mudou o quê |

## Prompt mestre (CLAUDE.md)

**Salve este texto como `CLAUDE.md` na raiz do repositório antes da Sprint 0.** O Claude Code lê esse arquivo em toda sessão. Cada sprint depois disso usa um prompt curto que só aponta para a próxima etapa.

```markdown
# Projeto: Kit Natal 20 Dias — página de vendas + painel

## Contexto
Infoproduto low ticket (PDF, 21 páginas, crianças de 3 a 6 anos) vendido via tráfego Meta.
Checkout = Kiwify (link externo). Nós fazemos: página de vendas, painel admin, captura de leads,
webhooks, Pixel + Conversions API. Idioma: pt-BR. Prazo: produção até 01/12.

## Stack (não mudar sem perguntar)
- Hospedagem: Hostinger Premium (Apache + PHP 8.x + MySQL, SEM Node em produção)
- Frontend: React 18 + Vite + TypeScript + Tailwind; build estático
- API: PHP 8 puro (PDO, sem framework), router único em api/public/index.php
- Banco: MySQL (migrations SQL versionadas)
- Deploy: GitHub Actions → SSH/rsync para a Hostinger

## Regras
1. Mobile-first. LCP < 2s em 4G; JS da página de vendas < 120 KB gzip; imagens WebP com width/height.
2. Nenhum segredo no repositório: tudo em .env fora do public_html (exemplo em .env.example).
3. Toda entrada validada no servidor; SQL só com prepared statements; saída escapada.
4. Webhooks: validar token/assinatura, gravar o evento cru, processar de forma idempotente (chave = order_id + evento).
5. Uploads: lista de MIME permitidos (image/webp, image/png, image/jpeg, application/pdf), limite 20 MB,
   nome aleatório, gravar fora da raiz pública e servir por endpoint.
6. LGPD: telefone só com checkbox de consentimento explícito, gravar consent_at e texto aceito.
7. Não inventar depoimentos, números de vendas ou avaliações. Se não houver, a seção fica oculta.
8. Código com testes para: router, auth, webhooks, validação de telefone (E.164 BR).
9. Ao fim de cada sprint: rodar os testes, atualizar CHANGELOG.md, listar o que falta e PARAR para revisão.
10. Em dúvida de produto ou copy: perguntar, não supor.

## Comandos
- npm run dev:sales | dev:admin | build
- php -S localhost:8080 -t api/public
- composer test (PHPUnit)
```

## Sprints

**São 6 sprints. A S0 e a S1 podem rodar em paralelo. A S5 só começa com tudo testado.** Cole cada prompt numa sessão do Claude Code e só libere a sprint seguinte depois de conferir o critério de aceite.

### S0 — Fundação (sáb 28/11)

```
Leia o CLAUDE.md. Monte o monorepo conforme a estrutura descrita: apps/sales e apps/admin (Vite+React+TS+Tailwind),
api/ (PHP 8, router único, PDO, .env loader, PHPUnit), migrations SQL de todas as tabelas, seed com 1 oferta
e os 20 dias do kit, e workflow de CI rodando lint + testes. Ainda sem deploy. Ao final, rode tudo localmente e me mostre.
```

Aceite: `npm run build` sem erro, `composer test` passando, `GET /api/public/offer` devolvendo o JSON da oferta do seed.

### S1 — Página de vendas (sáb 28 a dom 29/11)

```
Construa apps/sales consumindo /api/public/offer. Ordem dos blocos: hero (mockup + promessa + preço + CTA,
tudo visível antes da rolagem no mobile), calendário interativo dos 20 dias (toque no dia abre a prévia com
"o que a criança aprende"), habilidades, como funciona em 3 passos, galeria, bônus, preço com âncora e contador
(countdown_until), garantia de 7 dias, FAQ, CTA fixo no rodapé do mobile. Estética: natalina acolhedora,
papel e crayon, nada genérico. Todo CTA leva ao checkout_url com os UTMs da URL repassados.
Esconda a seção de depoimentos se ela estiver vazia. Rode Lighthouse no mobile e reporte o resultado.
```

Aceite: Lighthouse mobile com Performance ≥ 90 e Acessibilidade ≥ 95; UTMs chegando até o link da Kiwify.

### S2 — Painel admin (dom 29/11)

```
Construa apps/admin + endpoints /api/admin/*. Login com e-mail + senha (argon2id) + TOTP obrigatório,
sessão em cookie HttpOnly/Secure/SameSite=Strict, CSRF token, bloqueio por 15 min depois de 5 tentativas.
Telas: Oferta (preço, preço "de", desconto on/off, contador, checkout_url, ativo), Conteúdo (blocos
e os 20 dias), Mídia (upload com prévia, regras de upload do CLAUDE.md), Leads e Vendas (filtro + exportar CSV),
Log de auditoria. Toda gravação vai para o audit_log.
```

Aceite: uma mudança de preço no painel aparece no site em até 60 s; upload de .php ou .svg é recusado.

### S3 — Leads e WhatsApp (seg 30/11)

```
Implemente o popup de saída (desktop: mouse saindo pelo topo; mobile: 25 s ou 60% de rolagem; 1x por
sessão) oferecendo "3 atividades grátis no WhatsApp". Campos: nome e telefone com máscara BR, checkbox de
consentimento desmarcado por padrão. POST /api/public/leads com rate limit por IP e honeypot. Normalize
para E.164, grave em leads e envie para N8N_WEBHOOK_URL (fila com retentativa se o n8n estiver fora).
```

Aceite: um lead de teste chega ao n8n em menos de 5 s; o envio é recusado sem o consentimento.

### S4 — Webhooks Kiwify e rastreamento (seg 30/11)

```
Crie POST /api/webhooks/kiwify: validar o token, gravar em webhook_events, tratar os eventos
pix_gerado, carrinho_abandonado, compra_aprovada, compra_recusada e compra_reembolsada de forma idempotente.
carrinho_abandonado e pix_gerado: gravar o lead (source=abandono) e repassar ao n8n. compra_aprovada:
gravar o pedido e disparar o evento Purchase na Meta Conversions API (dados com hash SHA-256, event_id
= order_id para deduplicar com o Pixel). No site: Pixel com PageView, ViewContent (calendário)
e InitiateCheckout (clique no CTA). Banner de cookies simples.
```

Aceite: evento de teste aparece no Gerenciador de Eventos da Meta; reenviar o mesmo webhook não duplica o pedido.

### S5 — Deploy e go-live (ter 01/12)

```
Configure .github/workflows/deploy.yml: na branch main, build dos apps, rsync via SSH de apps/sales/dist para
public_html/, apps/admin/dist para o docroot do subdomínio admin, api/ para public_html/api/ (só public/ exposto)
e storage/ fora do public_html. Rode as migrations remotamente. .htaccess: HTTPS forçado, cabeçalhos de segurança,
bloqueio de arquivos ocultos, cache longo para assets com hash. Depois do deploy, rode o checklist de go-live
e me reporte item por item.
```

Aceite: todos os itens do checklist de go-live marcados.

## Segurança e LGPD

**Nada vai para produção com algum item desta lista aberto.** Os que mais derrubam projetos low ticket são o painel exposto e o webhook sem validação.

- [ ] Painel só em `admin.` + domínio, fora de qualquer menu, com `noindex` e 2FA obrigatório
- [ ] Senha em argon2id; sessão com HttpOnly, Secure, SameSite=Strict; token CSRF em toda gravação
- [ ] Rate limit no login (5 tentativas), nos leads (por IP) e nos webhooks
- [ ] Webhook da Kiwify recusa requisições sem token válido e é idempotente
- [ ] Upload com lista de MIME, checagem do conteúdo real (não só da extensão) e gravação fora do public\_html
- [ ] `.env`, `storage/` e `migrations/` inacessíveis pela web (teste com curl)
- [ ] Cabeçalhos: HSTS, CSP restrita (Meta Pixel na lista de permitidos), X-Frame-Options DENY, nosniff, Referrer-Policy
- [ ] Backup diário do MySQL (o Premium tem backup; confirme no hPanel)
- [ ] Consentimento: checkbox desmarcado, texto claro de finalidade (envio de atividades e ofertas por WhatsApp), gravação de consent\_at
- [ ] Política de privacidade com controlador, finalidade, retenção, compartilhamento (Kiwify, Meta, n8n) e canal para exclusão
- [ ] Link de "sair da lista" respeitado: o lead que pedir para sair é marcado e o n8n não envia mais nada

## Deploy e go-live

**O deploy é automático: cada push na branch `main` envia o site para a Hostinger por SSH.** Antes da primeira vez, você faz uma configuração rápida no hPanel.

1. Ativar o acesso SSH e anotar host, porta e usuário.
2. Gerar uma chave SSH só para o deploy e cadastrar a parte pública no hPanel.
3. Criar o subdomínio `admin` e o banco MySQL, e anotar nome, usuário e senha.
4. Ativar o SSL gratuito para o domínio e o subdomínio.
5. No GitHub, cadastrar em Secrets: `SSH_HOST`, `SSH_PORT`, `SSH_USER`, `SSH_KEY`, `DB_*`, `KIWIFY_WEBHOOK_TOKEN`, `META_PIXEL_ID`, `META_CAPI_TOKEN`, `N8N_WEBHOOK_URL`.

**Checklist de go-live (o Claude Code reporta, você confirma):**

- [ ] HTTPS funcionando no domínio e em `admin.`, com redirecionamento de http
- [ ] Compra real de R$ 1 na Kiwify (produto de teste) → pedido no painel + Purchase na Meta + evento no n8n
- [ ] Pix gerado e não pago → lead de abandono no painel
- [ ] Lead pelo popup → chega ao n8n e aparece no painel
- [ ] Preço alterado no painel aparece no site em até 60 s
- [ ] Lighthouse mobile em produção: Performance ≥ 90
- [ ] Teste em iPhone e Android reais: CTA fixo, calendário, popup
- [ ] Domínio verificado no Gerenciador de Negócios da Meta e o evento Purchase configurado como prioritário
- [ ] `/.env`, `/storage` e `/api/migrations` retornam 403 ou 404

## O que você precisa providenciar

**O código não é o gargalo. O que trava o go-live são estes itens, que só você consegue fazer.** Comece pelo PDF, que é o item mais demorado.

- [ ] Domínio definido e apontado para a Hostinger
- [ ] Produto principal e 2 order bumps criados na Kiwify, com o PDF de cada um já enviado
- [ ] Produto de teste de R$ 1 na Kiwify, para validar o fluxo de ponta a ponta
- [ ] Token do webhook da Kiwify
- [ ] Pixel da Meta criado e token da Conversions API gerado
- [ ] Fluxo no n8n com webhook de entrada e envio de WhatsApp (API oficial ou número separado)
- [ ] As 3 atividades grátis do popup, em PDF
- [ ] Arte: foto do kit (mockup), 20 imagens de prévia (uma por dia) e capa
- [ ] Textos finais: promessa, FAQ, garantia e bônus (o Claude Code entrega rascunhos, você aprova)
- [ ] Razão social ou nome e CPF/CNPJ do controlador dos dados, para a política de privacidade
