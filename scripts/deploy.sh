#!/usr/bin/env bash
# Publica fluxlabio.tech com o Hostinger CLI:
#   1) build + pasta de publicação   2) hostinger up   3) migrations   4) checklist de go-live
# Use DRY_RUN=1 para só ver o plano do CLI, sem publicar.
set -euo pipefail
cd "$(dirname "$0")/.."
DOMAIN=${DOMAIN:-fluxlabio.tech}
HOSTINGER=${HOSTINGER:-$(command -v hostinger || echo "$HOME/.local/bin/hostinger")}

bash scripts/deploy-prepare.sh
if [[ "${DRY_RUN:-0}" == "1" ]]; then
  "$HOSTINGER" up .deploy/public_html --domain "$DOMAIN" --type static --dry-run --format json
  exit 0
fi
"$HOSTINGER" up .deploy/public_html --domain "$DOMAIN" --type static --yes --format json
bash scripts/prod-ops.sh migrate
bash scripts/golive-check.sh
