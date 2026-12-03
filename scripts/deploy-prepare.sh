#!/usr/bin/env bash
# Monta .deploy/public_html para `hostinger up` (cada deploy substitui o public_html inteiro):
#   /             página de vendas (apps/sales/dist)
#   /admin/       painel (apps/admin/dist) — servido por admin.fluxlabio.tech
#   /api/         entrada da API (index.php) → código em /_app
#   /admin/api/   mesma entrada, só rotas do painel
#   /_app/        código PHP (bloqueado para a web)
# Configuração (kit-natal.env) e uploads (kit-natal-storage/) ficam UMA PASTA ACIMA do public_html, fora do deploy.
set -euo pipefail
cd "$(dirname "$0")/.."

OUT=.deploy/public_html
SRV=deploy/server

if [[ "${SKIP_BUILD:-0}" != "1" ]]; then
  npm ci --no-audit --no-fund
  npm run build
fi
[[ -f apps/sales/dist/index.html && -f apps/admin/dist/index.html ]] || { echo "build ausente" >&2; exit 1; }

rm -rf .deploy/public_html
mkdir -p "$OUT/admin/api" "$OUT/api" "$OUT/_app/api"

cp -R apps/sales/dist/. "$OUT/"
cp -R apps/admin/dist/. "$OUT/admin/"
for d in src bin migrations seeds public; do cp -R "api/$d" "$OUT/_app/api/$d"; done

cp "$SRV/root.htaccess"       "$OUT/.htaccess"
cp "$SRV/admin.htaccess"      "$OUT/admin/.htaccess"
cp "$SRV/api-main.htaccess"   "$OUT/api/.htaccess"
cp "$SRV/api-admin.htaccess"  "$OUT/admin/api/.htaccess"
cp "$SRV/api-entry.php"       "$OUT/api/index.php"
cp "$SRV/api-entry.php"       "$OUT/admin/api/index.php"
cp "$SRV/api.user.ini"        "$OUT/api/.user.ini"
cp "$SRV/api.user.ini"        "$OUT/admin/api/.user.ini"
cp "$SRV/deny.htaccess"       "$OUT/_app/.htaccess"
cp "$SRV/immutable.htaccess"  "$OUT/assets/.htaccess"
cp "$SRV/immutable.htaccess"  "$OUT/admin/assets/.htaccess"
cp "$SRV/fonts.htaccess"      "$OUT/fonts/.htaccess"

# O CLI ignora o que estiver no .gitignore; este arquivo substitui essas regras dentro da pasta de publicação.
printf '%s\n' '# nada a ignorar além do padrão do CLI (node_modules, .git, .env)' > "$OUT/.hostingerignore"

# Nenhum segredo pode ir junto
if grep -rIl --exclude=.hostingerignore -E '(KIWIFY_CLIENT_SECRET|META_CAPI_TOKEN|DB_PASS|APP_KEY)=[^[:space:]]+' "$OUT" >/dev/null 2>&1; then
  echo "ERRO: possível segredo na pasta de publicação" >&2; exit 1
fi
find "$OUT" -name '.env*' -o -name '*.env' | grep . && { echo "ERRO: arquivo .env na pasta de publicação" >&2; exit 1; } || true

echo "Pronto: $OUT ($(find "$OUT" -type f | wc -l) arquivos, $(du -sh "$OUT" | cut -f1))"
