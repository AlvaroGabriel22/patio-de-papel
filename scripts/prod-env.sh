#!/usr/bin/env bash
# Gera .deploy/kit-natal.env (configuração de produção) — fora do Git e fora do upload.
# Depois de gerado, copie o conteúdo para o servidor: hPanel → Gerenciador de Arquivos →
#   domains/fluxlabio.tech/kit-natal.env   (UMA PASTA ACIMA do public_html)
# Uso: DB_NAME=... DB_USER=... DB_PASS=... bash scripts/prod-env.sh
set -euo pipefail
cd "$(dirname "$0")/.."
OUT=.deploy/kit-natal.env
mkdir -p .deploy
[[ -f "$OUT" && "${FORCE:-0}" != "1" ]] && { echo "$OUT já existe (FORCE=1 para gerar de novo; isso troca APP_KEY e OPS_TOKEN)" >&2; exit 1; }

# Valores locais (Kiwify) reaproveitados do .env de desenvolvimento, sem imprimir nada
val() { grep -E "^$1=" .env 2>/dev/null | head -1 | cut -d= -f2- || true; }
: "${DB_NAME:?informe DB_NAME}" "${DB_USER:?informe DB_USER}" "${DB_PASS:?informe DB_PASS}"

umask 077
cat > "$OUT" <<ENV
# Kit Natal 20 Dias — produção (fluxlabio.tech). NUNCA comitar. Fica em domains/fluxlabio.tech/kit-natal.env
APP_ENV=production
APP_DEBUG=0

DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=${DB_NAME}
DB_USER=${DB_USER}
DB_PASS=${DB_PASS}

APP_KEY=$(head -c 32 /dev/urandom | base64)
OPS_TOKEN=$(head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n')

ADMIN_ORIGIN=https://admin.fluxlabio.tech
ADMIN_COOKIE_NAME=__Host-kn_admin
PUBLIC_SITE_URL=https://fluxlabio.tech

KIWIFY_WEBHOOK_TOKEN=$(val KIWIFY_WEBHOOK_TOKEN)
KIWIFY_CLIENT_ID=$(val KIWIFY_CLIENT_ID)
KIWIFY_CLIENT_SECRET=$(val KIWIFY_CLIENT_SECRET)
KIWIFY_ACCOUNT_ID=$(val KIWIFY_ACCOUNT_ID)

META_PIXEL_ID=$(val META_PIXEL_ID)
META_CAPI_TOKEN=$(val META_CAPI_TOKEN)
META_TEST_EVENT_CODE=
META_GRAPH_VERSION=v23.0
ENV
echo "Gerado: $OUT (permissão 600). Copie o conteúdo para domains/fluxlabio.tech/kit-natal.env no servidor."
