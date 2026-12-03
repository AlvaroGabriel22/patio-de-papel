# Changelog

## Ajustes: contador, provas, barra fixa, idade — 2026-12-03 (no ar)

- Contador só aceita data ISO 8601 com fuso (qualquer outro texto → contador some, igual em todo navegador);
  versão compacta "Só até o Natal: 14d 11h 58m 59s" abaixo do botão do topo. Testado em São Paulo, Manaus e Nova York.
- Barra fixa do celular some enquanto a SEÇÃO de preço está na tela (antes: só o botão dela).
- "Passo 1: Compre" com espaço para leitor de tela.
- Migration `011_ajustes_idade_provas.php`: "3 a 7 anos" → "3 a 6 anos"; Fundo do Mar "50 brincadeiras · para as férias";
  provas só com a foto 1 (alt fiel: folha de traçado). prova-2 e prova-3 apagadas.

## Entrega por e-mail + página com provas reais — 2026-12-03 (no ar)

- **Entrega por e-mail** (além da área de membros da Kiwify): compra aprovada → 1 e-mail "Seu Kit de Natal chegou! 🎄"
  com um botão por PDF (4 kits + 3 bônus, + Oficina se comprou). Links assinados (HMAC, 30 dias) servidos por
  `/api/public/download/{token}`; PDFs em `STORAGE_DIR/entregaveis/` (fora do public_html). Reembolso/chargeback revoga.
  Idempotente por pedido (`delivery_emails`), falha não derruba o webhook, cron tenta de novo até 3 vezes.
  Bump como item do pedido ou como pedido separado (Oficina sozinha → "Sua Oficina de Natal chegou! 🎄").
- Novas variáveis: `DOWNLOAD_SIGNING_SECRET`, `KIWIFY_PRODUCT_KIT`, `KIWIFY_PRODUCT_OFICINA` (opcionais os IDs).
- Testes: `api/bin/delivery-test.php` (simula o webhook local) e `prod-ops.sh delivery-test email [oficina]` (produção, sem pedido).
- Página: topo "O Natal inteiro para imprimir", "4 kits de Natal + 3 bônus", bônus com valor riscado + "Grátis hoje",
  seções "Você já passou por isso?" e "Para quem é", fotos reais "Em sala de aula de verdade" (rosto da professora
  cortado, nome da escola borrado, sem metadados), textos de entrega, og:image JPG 1200×630.
- Migrations `009_entrega_email.sql` e `010_pagina_provas.php`. PHPUnit 145 (9 novos).
- PDFs enviados por `prod-ops.sh upload-pdfs` (rota de manutenção) para `kit-natal-storage/entregaveis/`; `diag` mostra segredo e arquivos.

## Página alinhada ao checkout da Kiwify — 2026-12-02 (no ar)

- Nome "Kit de Natal" (title, rodapé, aviso sem JavaScript); contador "Só até o Natal".
- Entrega descrita como na Kiwify: acesso chega no e-mail, PDFs na área de membros (hero, "Simples assim", FAQ).
- FAQ da Oficina: + R$ 5,00 (ou 2x de R$ 2,63).
- Conteúdo de produção muda pela migration `008_alinha_checkout.php` (só esses campos); seed e fallback alinhados
  (o fallback tinha preço e link de exemplo: agora é cópia da oferta real).
- Pixel: ID não numérico (ex.: SEU_PIXEL_ID_AQUI) é ignorado — sem banner e sem Pixel quebrado.
- /sitemap.xml + linha Sitemap no robots.txt.
- Pixel 1131034976463525 ligado em produção (banner → PageView; clique → 1 InitiateCheckout).
- `prod-ops.sh diag` agora testa ao vivo: envio de evento de diagnóstico à Conversions API (test_event_code, não é compra)
  e login no SMTP (sem enviar e-mail).

## Recuperação de senha do painel por e-mail — 2026-12-01 (local; falta publicar e configurar o SMTP)

- Login do painel ganhou **"Esqueci minha senha"**: e-mail → link para criar senha nova (`#/redefinir?t=…`).
- Link com token de 256 bits (banco guarda só o sha256), **30 min**, uso único; pedido novo invalida o anterior.
- A resposta é igual exista ou não o e-mail, e o envio acontece depois da resposta (não revela quem é admin).
- Limites: 3 pedidos/hora por e-mail, 10/hora por IP; Origin conferido.
- Trocar a senha **encerra todas as sessões** e manda um e-mail de aviso. **O 2FA continua obrigatório** no login
  (quem perder o celular ainda usa `prod-ops.sh admin reset-2fa`).
- Envio por SMTP próprio, sem dependências (`api/src/Mail/`): SSL 465, STARTTLS 587 ou sem criptografia (local).
  Variáveis: `SMTP_HOST, SMTP_PORT, SMTP_ENCRYPTION, SMTP_USER, SMTP_PASS, MAIL_FROM, MAIL_FROM_NAME, ADMIN_URL`.
  Sem SMTP configurado, o pedido responde "envio de e-mail ainda não configurado" (503).
- Migration `007_password_reset.sql` (tabela `admin_password_resets`). Auditoria: `password_reset_requested`, `password_reset_email`.
- Desenvolvimento: `docker compose` sobe o **Mailpit** (caixa falsa em http://localhost:8025).
- Testes: PHPUnit 136 (7 novos), e2e no navegador (pedido → e-mail → senha nova → sessão antiga caiu → link reusado recusado → login com 2FA).

## Página nova: kits no lugar do calendário — 2026-11-30 (no ar)

- Sai o calendário de portinhas; entram as **capas dos 7 kits** (4 principais + faixa "+ 3 bônus"), com páginas e etiquetas.
- Copy curta e emocional ("Menos tela. Mais Natal."), palavras-chave em etiquetas; o valor aparece por números reais:
  7 kits · 142 páginas · ∞ impressões → preço por kit calculado do preço da oferta.
- Novas seções: **Momentos que ficam** (cenas das capas + 2 palavras), **Espie por dentro** (9 páginas reais),
  **aviso do order bump** (Oficina de Natal + R$ 2,90; o bump em si é configurado na Kiwify), preço com as capas em fila.
- "Simples assim" compacto; dúvidas rápidas atualizadas (inclui a Oficina opcional).
- Imagens geradas dos PDFs por `scripts/build-campaign-images.py` (WebP em 2–3 larguras + srcset); topo com as capas
  em leque já no HTML (aparece antes do JavaScript).
- Novos blocos editáveis no painel: Kits, Momentos, Order bump; imagens da campanha (/img/…) aceitas nos campos de imagem.
  Aba "20 dias" removida do painel. Migrations em PHP suportadas; `006_pagina_kits.php` troca a página só se o conteúdo
  ainda for o original (preserva edições e o popup).
- Produção: checklist 40/40; Lighthouse celular 4G 99/100/100/100 (LCP 1,9 s), 3G 89/100/100/100 (LCP 3,6 s), CLS 0.
- Testes: PHPUnit 129 (inclui a migration de conteúdo), Vitest 17.


## S5 — Publicação na Hostinger — 2026-11-30 (no ar)

Publicação com o Hostinger CLI (`hostinger up`, tipo `static`, que aceita PHP). Como cada deploy substitui o
`public_html` inteiro e o CLI não tem SSH:
- **Uma pasta de publicação** (`npm run deploy:prepare` → `.deploy/public_html`): vendas na raiz, painel em `admin/`
  (subdomínio `admin.fluxlabio.tech`), entrada da API em `api/` e `admin/api/`, código PHP em `_app/` (bloqueado).
- **Configuração e uploads fora do `public_html`** (não são apagados pelo deploy): `domains/fluxlabio.tech/kit-natal.env`
  e `domains/fluxlabio.tech/kit-natal-storage/`. O bootstrap detecta o layout de produção sozinho.
- **Manutenção sem SSH**: `/api/ops/migrate`, `/api/ops/admin` e `/api/ops/diag`, protegidos por `OPS_TOKEN`
  (invisíveis sem token configurado). Scripts: `scripts/prod-ops.sh migrate|diag|admin …` (senha digitada só no terminal).
- **`.htaccess`**: HTTPS e domínio sem www; HSTS, CSP restrita (Meta Pixel liberado), X-Frame-Options, nosniff,
  Referrer-Policy, Permissions-Policy; bloqueio de arquivos ocultos, `_app` e painel fora do subdomínio; rotas do
  painel só em `admin.`; cache de 1 ano para assets com hash; compressão.
- `scripts/golive-check.sh`: 38 verificações técnicas (testado num Apache local com o layout de produção: 38/38).
- `scripts/deploy.sh` (`npm run deploy` / `npm run deploy:dry-run`): monta, publica, migra e roda o checklist.

**No ar em https://fluxlabio.tech** (deploy com `hostinger up`, 76 arquivos):
- Diagnóstico: PHP 8.3.37, sodium/argon2id ativos, configuração carregada de fora do public_html, banco conectado,
  uploads fora do public_html e graváveis; o IP visto pelo PHP é o do visitante (CDN repassa) → limites por IP valem.
- Migrations 001–005 aplicadas e oferta inicial criada via /api/ops/migrate.
- Checklist de go-live em produção: **40/40**. Token do webhook da Kiwify validado no servidor (assinatura aceita).
- Lighthouse produção (celular, CPU 4x): 4G 100/100/100/100, LCP 1,5 s; 3G 94/100/100/100, LCP 2,9 s; 109 KB.
- Pendente: cron do reenvio Meta (criar no hPanel quando houver chaves da Meta), primeiro admin, link da Kiwify.

Conta Hostinger (via API): site `fluxlabio.tech` criado no plano Premium (conta u648605427), subdomínio
`admin.fluxlabio.tech` → `public_html/admin`, banco `u648605427_kitnatal`, PHP 8.3 com `sodium` ligado
(estava desligado; o painel depende dele) e `expose_php` desligado. SSL vitalício já ativo; CDN da Hostinger ligado.


## S4 — Webhooks Kiwify e rastreamento — 2026-11-29

### Webhook `POST /api/webhooks/kiwify` (https://fluxlabio.tech/api/webhooks/kiwify)
- Assinatura conforme a doc oficial da Kiwify: HMAC-SHA1 (hex) do corpo bruto com `KIWIFY_WEBHOOK_TOKEN`,
  no parâmetro `?signature=`; comparação em tempo constante; vetor de teste oficial validado. Sem token → 503;
  assinatura inválida → 401 (com limite por IP); nada é gravado sem assinatura válida.
- Todo evento válido fica cru em `webhook_events`. Idempotência por `order_id` + `webhook_event_type` (doc oficial):
  reenvio do mesmo evento responde 200 sem efeito; se o processamento falhar, responde 500 e o reenvio da Kiwify reprocessa.
- `order_approved` → pedido `compra_aprovada` (valor, produto, cliente, UTMs, `approved_at` em UTC) + Purchase na Meta.
- `pix_created`/`billet_created` → pedido aguardando pagamento + lead `abandono` (recaptação pelo WhatsApp, que ignora quem pagou).
- `order_rejected`, `order_refunded`, `chargeback` → status do pedido. Eventos fora de ordem nunca rebaixam o status.
- Carrinho abandonado (formato próprio, sem `webhook_event_type`) → lead `abandono`; mesmo telefone/e-mail em 24 h não duplica.
- Assinaturas e outros eventos: guardados e ignorados (o kit não é assinatura).
- Leitura tolerante dos campos de cliente/produto/valor/UTM (`Customer`/`customer`, `Commissions`/`payment`,
  `TrackingParameters`/`tracking`), que a Kiwify não documenta para webhooks — conferir na compra de teste.

### Meta
- Conversions API: Purchase com `event_id = order_id`, e-mail/telefone/nome em SHA-256, valor em BRL, enviado depois
  da resposta ao webhook. Falhas ficam no pedido (`capi_error`) e `api/bin/meta-capi.php` reenvia (cron, até 7 dias).
- Pixel no site **só depois do aceite de cookies** (banner simples; a escolha fica no navegador): PageView,
  ViewContent (1x ao abrir o calendário), InitiateCheckout (CTA), Lead (popup). Quem recusa não carrega nada da Meta.
  O script da Meta só é baixado depois que a página abre. ID do Pixel vem da API (`META_PIXEL_ID`), sem rebuild.
- Lighthouse celular 4G com o banner: 100 / 100 / 100 / 100 (LCP 1,7 s, CLS 0).

### Painel
- Vendas: produto, cliente, forma de pagamento, novos status (boleto, chargeback) e coluna "Meta" (Purchase enviado/pendente).

### Testes
- PHPUnit 122 (15 do webhook: vetor oficial, assinatura sobre bytes crus, adulteração, idempotência, fora de ordem,
  carrinho, Purchase com hash, falha e reenvio da Meta, comprador fora da recaptação). Vitest 15 (consentimento do Pixel).
- E2E: webhooks assinados por HTTP real (aprovado, reenvio, assinatura errada/ausente); banner + Pixel no navegador.


## Desempenho — 2026-11-29

Validação em 3 aparelhos (celular CPU 4x, tablet CPU 2x, notebook) × 3 redes (3G 700 kbps/300 ms, 4G 1,6 Mbps/150 ms,
5G 50 Mbps/30 ms), servindo comprimido como em produção. Nenhum travamento (TBT ≤ 67 ms, CLS 0 em todas).
- Fontes recortadas para o português (ASCII + acentos + aspas/travessão) e Nunito limitada aos pesos 400–800:
  **106 KB → 42 KB**, visual idêntico; caractere fora do recorte cai na fonte de reserva (`unicode-range`).
- Página inteira: **162 KB → 99 KB**. Maior conteúdo visível: celular 3G 4,3 s → **3,5 s**; 4G 2,1 s → **1,7 s**; 5G 0,4 s.
- Toque num celular lento em 3G real: abrir um dia do calendário 96 ms, próximo dia 26 ms.
- Medido (não aplicado, troca de stack): React → Preact deixaria o JS em 17 KB e o 3G em 2,8 s.
- Planejamento da área do cliente / combos registrado em `docs/S6-area-do-cliente.md`.


## S3 — Recaptação pelo WhatsApp — 2026-11-28

Mudança de rumo pedida: sem n8n. A recaptação é feita por um conector próprio de WhatsApp, inspirado na forma
de conexão do projeto whats-manha (neonize/whatsmeow), integrado à arquitetura do Pátio de Papel.

### Popup do brinde
- Oferece um PDF grátis em troca do WhatsApp (nome + celular + consentimento desmarcado por padrão).
  Desktop: mouse saindo pelo topo; celular: 25 s ou 60% de rolagem; 1x por sessão; nunca por cima de outro diálogo.
- Ao enviar, o download do PDF é liberado na hora (link assinado com a APP_KEY, vale 24 h).
- `POST /api/public/leads`: só JSON, honeypot, 5 por IP/10 min, 3 por telefone/dia, só celular (E.164),
  sem consentimento → 422; grava o texto do consentimento do servidor, IP e UTMs.
- Sem PDF de brinde configurado, o popup não aparece. Textos editáveis em Conteúdo → "Popup do brinde".
- Formulário carregado sob demanda (2 KB gzip). Lighthouse com popup: 99 / 100 / 100 / 100.

### Como funciona
- Quem deixou o WhatsApp no popup (`popup`) ou gerou Pix/abandonou o carrinho na Kiwify (`abandono`, via webhook da S4)
  e não comprou recebe UMA mensagem: texto escrito pela IA com a persona Pátio de Papel + PDF de brinde + link do site
  (com UTMs). A IA recebe a "situação" de cada lead (ex.: já baixou o presente no site).
- Nunca na hora: só entre o prazo mínimo e o máximo depois do abandono (padrão 24–48 h; mínimo travado em 12 h),
  cada lead num momento diferente dentro da faixa; ignora leads com mais de N dias (padrão 10).
- Só no horário configurado (padrão 9h–20h, Brasília), até o limite diário (padrão 40), com pausas aleatórias
  entre leads (padrão 25–75 s) para reduzir o risco de bloqueio do número.
- Uma recaptação por telefone, para sempre. Não envia para quem comprou (mesmo telefone ou e-mail) ou saiu da lista.
- Toda mensagem termina com o link e "Para não receber mais mensagens, responda SAIR." (fixo, a IA não remove).
- Respostas dos leads aparecem no painel; SAIR/PARAR/CANCELAR… tira o telefone da lista e recebe confirmação.
  Mensagens de quem não é lead da recaptação nunca saem do computador do conector.

### Conector (`connector/`, Python + neonize)
- Roda na sua máquina, só quando você quiser (ex.: 1x por semana): `docker compose --profile whatsapp run --rm whatsapp`.
  Conecta, envia o pendente, ouve respostas por alguns minutos e desliga. A Hostinger Premium não precisa mudar.
- QR code de vínculo aparece no painel (WhatsApp → Conta de WhatsApp) e se renova sozinho; sessão salva em `connector/data`.
- IA plugável: Ollama local, qualquer API compatível com OpenAI (Groq, OpenAI…) ou nenhuma (texto modelo).
  Travas antes do envio: sem preço, %, desconto, cupom, link ou urgência inventados; se reprovar, usa o texto modelo.
  `--testar-ia` mostra a mensagem que sairia, sem enviar nada.
- Regra de envio herdada do whats-manha: só repete falhas anteriores ao envio ("não conectado"); erro durante o
  envio vira "incerta" e não é repetido (evita mensagem em dobro). Reserva não confirmada em 15 min também.
- `is_on_whatsapp` antes de enviar (resolve o 9º dígito de números antigos; sem WhatsApp → "pulado").
- Canal isolado em `whatsapp.py`: trocar pela API oficial da Meta no futuro não mexe no resto.

### API
- `/api/connector/*` (status/QR, config, claim, result, contacts, replies, gift) com token Bearer gerado no painel
  (só o sha256 fica no banco; limite de tentativas inválidas por IP).
- `/api/admin/whatsapp/*`: visão geral, configuração (validada), token, desvincular, mensagens, respostas.
- Migrations `003_whatsapp.sql` (`whatsapp_settings`, `whatsapp_connector`, `recovery_messages`, `whatsapp_replies`)
  e `004_popup.sql` (bloco do popup).

### Painel
- Nova aba **WhatsApp**: vínculo da conta com QR code ao vivo, token do conector, prazos/horário/limites,
  PDF de brinde, link do site, persona da IA, texto modelo, prévia no estilo WhatsApp, fila e respostas.
- Leads: coluna "Recaptação" (enviada / incerta / sem WhatsApp…).

### Removido
- Fila/integração com n8n e variáveis `N8N_*`.

### Testes
- PHPUnit: 107 (15 de recaptação: prazo mínimo, faixa, exclusões, janela, limite diário, uma por telefone,
  retentativa, incerto, respostas, SAIR, token, QR; 9 do popup: consentimento, download assinado/expira/não
  falsificável, honeypot, limites, popup oculto sem PDF, lead do popup na recaptação). Conector (pytest): 24. Vitest: 11.
- E2E no navegador: popup → WhatsApp → download do PDF (desktop e celular).
- E2E real: o conector obteve um QR code dos servidores do WhatsApp e ele apareceu no painel em 14 s, renovando sozinho.
- IA local testada: o `qwen3-vl:2b` (modelo de raciocínio) não escreve a mensagem — o conector avisa e usa o texto modelo.

## S2 — Painel admin — 2026-11-27

### API (`/api/admin/*`)
- Login em duas etapas: e-mail + senha (argon2id) → TOTP obrigatório (RFC 6238, compatível com Google Authenticator/Authy/1Password).
  2FA cadastrado no primeiro login com QR code; segredo cifrado no banco (libsodium + `APP_KEY`); código não pode ser reutilizado.
- Sessão no MySQL (`admin_sessions`, só o sha256 do token é gravado). Cookie HttpOnly + Secure + SameSite=Strict;
  id trocado depois do 2FA; expira com 2 h parado e no máximo 12 h; sessão "meio logada" (antes do 2FA) vale 5 min.
- CSRF: header `X-CSRF-Token` obrigatório em toda gravação + checagem de `Origin`. CORS só para `ADMIN_ORIGIN`.
- Bloqueio de 15 min depois de 5 falhas (senha ou código), limite de 20 tentativas por IP a cada 15 min,
  resposta idêntica para e-mail inexistente e senha errada.
- Oferta: nome, preço, preço "de", desconto on/off, contador, checkout_url (https), ativo/inativo — com validação.
- Conteúdo: blocos validados por schema único (`BlockSchema`), que também gera os formulários do painel; 20 dias.
- Mídia: só WebP/PNG/JPEG/PDF até 20 MB, conferindo o conteúdo real (finfo + getimagesize + extensão coerente);
  SVG e PHP recusados; nome aleatório; gravado em `storage/uploads` (fora do public_html); imagens servidas por
  `/api/public/media/{arquivo}` com `nosniff` e CSP `sandbox`; PDF só pelo painel; não apaga arquivo em uso.
- Leads e Vendas: busca, filtro, período (horário de Brasília), paginação e CSV (`;` + BOM para Excel,
  proteção contra injeção de fórmula). Exportação fica registrada na auditoria (LGPD).
- `audit_log` em toda gravação, com o diff só dos campos alterados; logins e falhas também.
- CLI `php api/bin/admin.php create|password|reset-2fa|unlock email` — não existe cadastro pela web.
- Migration `002_admin.sql`: `admin_sessions`, `rate_limits`, largura/altura/nome em `media`, anti-replay do TOTP.

### Painel (`apps/admin`)
- Telas: Login/2FA, Oferta, Conteúdo, 20 dias, Mídia (arrastar e soltar), Leads, Vendas, Auditoria. `noindex`.
- Erros de validação do servidor aparecem no campo certo; aviso quando o checkout não é da Kiwify.

### Página de vendas
- Oferta desativada no painel → página "Oferta encerrada" (antes cairia na cópia local com botão de compra).

### Testes
- PHPUnit: 83 testes (17 de integração com MySQL real em `kit_natal_test`; o teste se recusa a rodar em banco
  que não termine em `_test`). TOTP validado com os vetores oficiais da RFC 6238.
- E2E no Chrome (local): login + cadastro do 2FA, preço alterado aparece no site em < 1 s, .php/.svg recusados,
  imagem no hero, auditoria, logout.
- Lighthouse mobile da página de vendas mantido: 99 / 100 / 100 / 100.

## S0 + S1 — 2026-11-27

### S0 — Fundação
- Monorepo npm workspaces: `apps/sales` e `apps/admin` (React 18 + Vite 6 + TS + Tailwind 4).
- API PHP 8 sem framework: router único (`api/public/index.php`), loader de `.env`, PDO com prepared statements,
  autoload próprio (produção não precisa de `vendor/`).
- Migrations SQL de todas as tabelas (`api/migrations/001_schema.sql`) + runner `api/bin/migrate.php --seed`.
- Seed com 1 oferta, 10 blocos de conteúdo e os 20 dias (textos em RASCUNHO).
- `GET /api/public/offer` com `Cache-Control: public, max-age=60`; `GET /api/health`.
- PHPUnit: router, env, oferta e telefone E.164 BR (35 testes). Vitest: UTMs do checkout e formatação (8 testes).
- CI (GitHub Actions): lint + testes + build + orçamento de JS + smoke test da API com MySQL.
- Ambiente local com Docker (MySQL 8 na porta 3307, PHP 8.3 na 8080).
- Colunas além do plano: `days.learns` ("o que a criança aprende"), `offers.discount_enabled`,
  `leads.consent_text`/`unsubscribed_at`, `admins.failed_logins`/`locked_until`, `webhook_events.idempotency_key`.

### S1 — Página de vendas
- Blocos na ordem: hero → calendário dos 20 dias → habilidades → como funciona → galeria → bônus →
  (depoimentos) → preço com âncora e contador → garantia → FAQ → CTA fixo no mobile.
- Hero inteiro acima da dobra em 412×823.
- Calendário: portinhas com estado "aberto", prévia em `<dialog>` (bottom sheet no celular, Esc fecha, foco preso).
- Todo CTA leva ao `checkout_url` com `utm_*`, `src`, `sck` e `fbclid` da URL repassados.
- Galeria e depoimentos ficam ocultos enquanto estiverem vazios; contador some se a data passou ou não existe.
- Se a API cair, a página usa a cópia da oferta gerada no build (`src/fallback-offer.json`).
- `lib/track.ts` como ponto único de eventos (Pixel entra na S4).
- Lighthouse mobile (local, `vite preview`): Performance 99, Acessibilidade 100, Boas práticas 100, SEO 100.
  LCP 2,0 s, CLS 0, TBT 0 ms. JS 54 KB gzip.
