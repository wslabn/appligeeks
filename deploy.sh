#!/usr/bin/env bash
# Upload the site to the web host with rsync over SSH.
# Usage: ./deploy.sh        (dry run, shows what would change)
#        ./deploy.sh --go   (uploads for real)
#
# Settings come from deploy.env (ignored by git). Copy deploy.env.example to
# deploy.env and fill it in. Only the whitelisted files below are uploaded,
# so config.php, .git and old files are never sent and nothing is deleted
# on the server.
set -euo pipefail
cd "$(dirname "$0")"

if [ ! -f deploy.env ]; then
  echo "Missing deploy.env. Copy deploy.env.example to deploy.env and fill it in." >&2
  exit 1
fi
# shellcheck disable=SC1091
source deploy.env
: "${DEPLOY_HOST:?set DEPLOY_HOST in deploy.env}"
: "${DEPLOY_USER:?set DEPLOY_USER in deploy.env}"
: "${DEPLOY_PATH:?set DEPLOY_PATH in deploy.env}"
DEPLOY_PORT="${DEPLOY_PORT:-22}"
DEPLOY_KEY="${DEPLOY_KEY:-$HOME/.ssh/namecheap_deploy}"

if [ ! -d vendor ]; then
  echo "vendor/ is missing. Run: composer install --no-dev --optimize-autoloader" >&2
  exit 1
fi

FILES=(index.html contact.php .htaccess css/styles.css js/main.js assets vendor)

MODE=(--dry-run)
[ "${1:-}" = "--go" ] && MODE=()

echo "Target: ${DEPLOY_USER}@${DEPLOY_HOST}:${DEPLOY_PATH} (port ${DEPLOY_PORT})"
[ ${#MODE[@]} -gt 0 ] && echo "DRY RUN: nothing will be uploaded. Use --go to upload."

rsync -rltvz --relative --chmod=D755,F644 "${MODE[@]}" \
  -e "ssh -p ${DEPLOY_PORT} -i ${DEPLOY_KEY} -o IdentitiesOnly=yes" \
  "${FILES[@]}" "${DEPLOY_USER}@${DEPLOY_HOST}:${DEPLOY_PATH}/"

echo "Reminder: config.php is not uploaded. Create it on the server and chmod 600."
