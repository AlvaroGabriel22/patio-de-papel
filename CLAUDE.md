# Projeto: Kit Natal 20 Dias — página de vendas + painel

## Contexto
Infoproduto low ticket (PDF, 21 páginas, crianças de 3 a 6 anos) vendido via tráfego Meta.
Checkout = Kiwify (link externo). Nós fazemos: página de vendas, painel admin, captura de leads,
webhooks, Pixel + Conversions API. Idioma: pt-BR. Prazo: produção até 01/12.

## Domínio
- Página de vendas: https://fluxlabio.tech · Painel: https://admin.fluxlabio.tech (criar na S5)
- Webhook Kiwify: https://fluxlabio.tech/api/webhooks/kiwify

## Stack (não mudar sem perguntar)
- Hospedagem: Hostinger Premium (Apache + PHP 8.x + MySQL, SEM Node em produção)
- Frontend: React 18 + Vite + TypeScript + Tailwind; build estático
- API: PHP 8 puro (PDO, sem framework), router único em api/public/index.php
- Banco: MySQL (migrations SQL versionadas)
- Deploy: Hostinger CLI (`npm run deploy`) — pasta única `.deploy/public_html`; sem SSH: manutenção via /api/ops (OPS_TOKEN)
  Produção: config em domains/fluxlabio.tech/kit-natal.env e uploads em domains/fluxlabio.tech/kit-natal-storage (fora do public_html)
- Conector WhatsApp (connector/): Python + neonize, roda FORA da Hostinger e só quando o dono quiser
  (ex.: 1x/semana). Conversa com a API por /api/connector/* (token gerado no painel). Sem n8n.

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

## Ambiente local (esta máquina não tem PHP/MySQL instalados)
- `docker compose up -d` sobe MySQL (porta 3307) e a API (http://localhost:8080)
- `npm run api:migrate` aplica migrations + seed; `npm run api:test` roda o PHPUnit no container
- O Vite (dev e preview) faz proxy de /api para http://localhost:8080 (ou `API_TARGET`)
- Admin do painel: `docker compose exec api php api/bin/admin.php create email@dominio` (2FA é cadastrado no 1º login)
- E-mails da API (recuperação de senha) caem no Mailpit local: http://localhost:8025 (SMTP_HOST=mailpit no .env)
- Conector WhatsApp: `docker compose --profile whatsapp run --rm whatsapp` (config em connector/.env)
  - testar a IA sem enviar nada: `docker compose --profile whatsapp run --rm whatsapp python -m patio_conector --testar-ia`
  - testes: `docker build -t patio-conector connector && docker run --rm patio-conector python -m pytest`
- Reenvio do Purchase para a Meta: `docker compose exec api php api/bin/meta-capi.php` (produção: cron a cada 15 min)
- Testes de integração usam o banco `kit_natal_test` e APAGAM as tabelas dele. Nunca apontar TEST_DB_NAME para outro banco.
