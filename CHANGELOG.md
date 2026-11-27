# Changelog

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
