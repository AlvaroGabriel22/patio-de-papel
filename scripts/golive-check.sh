#!/usr/bin/env bash
# Checklist técnico de go-live. Uso:
#   produção:  bash scripts/golive-check.sh
#   local:     LOCAL=http://localhost:8090 bash scripts/golive-check.sh   (simula HTTPS e os hosts por cabeçalho)
set -uo pipefail

MAIN_HOST=${MAIN_HOST:-fluxlabio.tech}
ADMIN_HOST=${ADMIN_HOST:-admin.fluxlabio.tech}
LOCAL=${LOCAL:-}
pass=0; fail=0

# req HOST PATH [curl args...] → imprime "status|headers"
req() {
  local host=$1 path=$2; shift 2
  if [[ -n "$LOCAL" ]]; then
    curl -s -o /dev/null -D - -H "Host: $host" -H 'X-Forwarded-Proto: https' "$@" "$LOCAL$path"
  else
    curl -s -o /dev/null -D - "$@" "https://$host$path"
  fi
}
status() { req "$@" | head -1 | awk '{print $2}'; }
header() { local name=$1; shift; req "$@" | grep -i "^$name:" | head -1 | cut -d: -f2- | tr -d '\r' | sed 's/^ //'; }

ok()   { echo "  ✅ $1"; pass=$((pass+1)); }
bad()  { echo "  ❌ $1"; fail=$((fail+1)); }
expect_status() { local desc=$1 want=$2; shift 2; local got; got=$(status "$@"); [[ "$want" == *"$got"* && -n "$got" ]] && ok "$desc ($got)" || bad "$desc (esperado $want, veio ${got:-sem resposta})"; }
expect_header() { local desc=$1 name=$2 pattern=$3; shift 3; local v; v=$(header "$name" "$@"); [[ "$v" =~ $pattern ]] && ok "$desc" || bad "$desc (${name}: ${v:-ausente})"; }

echo "== HTTPS e domínio"
if [[ -z "$LOCAL" ]]; then
  got=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "http://$MAIN_HOST/")
  [[ "$got" == 301\ https://$MAIN_HOST/* ]] && ok "http → https ($got)" || bad "http → https ($got)"
  got=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "https://www.$MAIN_HOST/")
  [[ "$got" == 301\ https://$MAIN_HOST/* ]] && ok "www → sem www ($got)" || bad "www → sem www ($got)"
  got=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "http://$ADMIN_HOST/")
  [[ "$got" == 301\ https://$ADMIN_HOST/* ]] && ok "admin http → https ($got)" || bad "admin http → https ($got)"
  curl -s -o /dev/null --fail "https://$ADMIN_HOST/" && ok "certificado SSL válido no admin" || bad "certificado SSL no admin"
else
  got=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -H "Host: $MAIN_HOST" "$LOCAL/")
  [[ "$got" == 301\ https://$MAIN_HOST/* ]] && ok "http → https ($got)" || bad "http → https ($got)"
  got=$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' -H "Host: www.$MAIN_HOST" -H 'X-Forwarded-Proto: https' "$LOCAL/")
  [[ "$got" == 301\ https://$MAIN_HOST/* ]] && ok "www → sem www ($got)" || bad "www → sem www ($got)"
fi

echo "== Página de vendas"
expect_status "página abre" 200 "$MAIN_HOST" /
expect_header "HSTS" strict-transport-security 'max-age=31536000' "$MAIN_HOST" /
expect_header "CSP restrita com Meta Pixel liberado" content-security-policy "default-src 'self'.*connect\.facebook\.net.*frame-ancestors 'none'" "$MAIN_HOST" /
expect_header "X-Frame-Options DENY" x-frame-options 'DENY' "$MAIN_HOST" /
expect_header "nosniff" x-content-type-options 'nosniff' "$MAIN_HOST" /
expect_header "Referrer-Policy" referrer-policy 'strict-origin' "$MAIN_HOST" /
expect_header "HTML sem cache longo" cache-control 'no-cache' "$MAIN_HOST" /index.html
asset=$( { if [[ -n "$LOCAL" ]]; then curl -s -H "Host: $MAIN_HOST" -H 'X-Forwarded-Proto: https' "$LOCAL/"; else curl -s "https://$MAIN_HOST/"; fi; } | grep -oE '/assets/index-[^"]+\.js' | head -1)
expect_header "JS com hash: cache de 1 ano" cache-control 'max-age=31536000.*immutable' "$MAIN_HOST" "$asset"
expect_header "JS comprimido" content-encoding '(gzip|br)' "$MAIN_HOST" "$asset" -H 'Accept-Encoding: gzip, br'
expect_header "fontes com cache" cache-control 'max-age=2592000' "$MAIN_HOST" /fonts/nunito-pt-var.woff2

echo "== API"
expect_status "/api/health" 200 "$MAIN_HOST" /api/health
expect_status "/api/public/offer" 200 "$MAIN_HOST" /api/public/offer
expect_header "oferta com cache de 60 s" cache-control 'max-age=60' "$MAIN_HOST" /api/public/offer
expect_status "webhook Kiwify recusa sem assinatura" 401 "$MAIN_HOST" /api/webhooks/kiwify -X POST -H 'Content-Type: application/json' --data '{}'
expect_status "manutenção recusa sem token" 401 "$MAIN_HOST" /api/ops/migrate -X POST

echo "== Nada sensível pela web"
for p in /.env /.htaccess /.git/config /_app/ /_app/api/src/App.php /_app/api/bin/migrate.php /_app/api/migrations/001_schema.sql \
         /api/migrations/001_schema.sql /storage/ /kit-natal.env /../kit-natal.env /api/.user.ini /composer.json /.hostingerignore; do
  expect_status "bloqueado: $p" "403 404" "$MAIN_HOST" "$p"
done

echo "== Painel só em $ADMIN_HOST"
expect_status "fluxlabio.tech/admin/ não existe" 404 "$MAIN_HOST" /admin/
expect_status "rotas do painel não existem no domínio principal" 404 "$MAIN_HOST" /api/admin/auth/me
expect_status "painel abre no subdomínio" 200 "$ADMIN_HOST" /
expect_header "painel com noindex" x-robots-tag 'noindex' "$ADMIN_HOST" /
expect_header "CSP do painel" content-security-policy "connect-src 'self'" "$ADMIN_HOST" /
expect_status "API do painel pede login" 401 "$ADMIN_HOST" /api/admin/auth/me
expect_status "API pública não responde no subdomínio admin" 404 "$ADMIN_HOST" /api/public/offer

echo
echo "Resultado: $pass ok, $fail com problema"
[[ $fail -eq 0 ]]
