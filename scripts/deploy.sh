#!/bin/bash
# Deploy the last COMMIT of this project to the live server over SSH (rsync).
#
#   scripts/deploy.sh --dry-run    show what would change, change nothing
#   scripts/deploy.sh              deploy (asks you to confirm first)
#
# Settings live in scripts/deploy.env (copy scripts/deploy.env.example). That file stays on
# this machine and is never committed.
#
# Only committed files are sent (the script exports the last commit with `git archive`), plus the
# vendor/ folder, which git ignores. Run `composer install --no-dev --optimize-autoloader` first.
# config.php is never committed and never uploaded: create it on the server by hand.
# Nothing is deleted on the server.
set -euo pipefail

cd "$(dirname "$0")/.."
ENV_FILE="${DEPLOY_ENV_FILE:-scripts/deploy.env}"   # DEPLOY_ENV_FILE lets tests use another file

[ -f "$ENV_FILE" ] || { echo "Missing $ENV_FILE. Copy scripts/deploy.env.example to scripts/deploy.env and fill it in."; exit 1; }
# shellcheck disable=SC1090
source "$ENV_FILE"

DRY=""
case "${1:-}" in
    --dry-run) DRY="--dry-run" ;;
    "") ;;
    *) echo "Unknown option '$1'. Use --dry-run or no option."; exit 1 ;;
esac

# ---- safety checks
if [ -z "${DEPLOY_TARGET_OVERRIDE:-}" ]; then   # (the override exists only for testing on this machine)
    for v in DEPLOY_USER DEPLOY_HOST DEPLOY_PORT DEPLOY_KEY DEPLOY_PATH; do
        [ -n "${!v:-}" ] || { echo "$v is not set in $ENV_FILE."; exit 1; }
    done
    case "$DEPLOY_PATH" in
        /|/home|/home/|"~"|"~/") echo "DEPLOY_PATH ($DEPLOY_PATH) looks too broad. It should be the site's own folder, such as /home/USER/public_html."; exit 1 ;;
    esac
    [ -f "$DEPLOY_KEY" ] || { echo "SSH key not found: $DEPLOY_KEY"; exit 1; }
fi

WANT_BRANCH="${DEPLOY_BRANCH:-main}"
branch=$(git rev-parse --abbrev-ref HEAD)
[ "$branch" = "$WANT_BRANCH" ] || { echo "You are on '$branch'. Deploy from '$WANT_BRANCH' (set DEPLOY_BRANCH in $ENV_FILE to change)."; exit 1; }
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    echo "You have uncommitted changes. Commit them first; only committed code is deployed:"
    git status --short --untracked-files=no
    exit 1
fi
[ -f vendor/autoload.php ] || { echo "vendor/ is missing. Run: composer install --no-dev --optimize-autoloader"; exit 1; }
if git rev-parse -q --verify "origin/$branch" >/dev/null && [ "$(git rev-list --count "origin/$branch..HEAD")" != "0" ]; then
    echo "Note: your latest commit(s) are not pushed to GitHub yet. Run 'git push' too."
fi

COMMIT=$(git rev-parse --short HEAD)
SUBJECT=$(git log -1 --format=%s)

# ---- export exactly what was committed, then add vendor/
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
git archive HEAD | tar -x -C "$TMP"
cp -a vendor "$TMP/vendor"

# Files that must never be on the live site
rm -rf "$TMP/scripts" "$TMP/README.md" "$TMP/.gitignore" "$TMP/composer.json" "$TMP/composer.lock" \
       "$TMP/config.example.php" "$TMP/config.php" "$TMP/.env"

# ---- where to
if [ -n "${DEPLOY_TARGET_OVERRIDE:-}" ]; then
    TARGET="${DEPLOY_TARGET_OVERRIDE%/}/"
    DESC="$TARGET (local test folder)"
    RSYNC_RSH=()
else
    TARGET="${DEPLOY_USER}@${DEPLOY_HOST}:${DEPLOY_PATH%/}/"
    DESC="$TARGET (port $DEPLOY_PORT)"
    RSYNC_RSH=(-e "ssh -i $DEPLOY_KEY -p $DEPLOY_PORT -o IdentitiesOnly=yes")
fi

echo "Commit : $COMMIT  $SUBJECT"
echo "Target : $DESC"
[ -n "$DRY" ] && echo "Mode   : DRY RUN (nothing will be changed)"
echo

if [ -z "$DRY" ] && [ -z "${DEPLOY_YES:-}" ]; then
    read -r -p "Deploy this to the live site? [y/N] " answer
    [ "$answer" = "y" ] || [ "$answer" = "Y" ] || { echo "Cancelled."; exit 0; }
fi

# Permissions: 644 files / 755 folders. rsync is not asked to preserve permissions, so existing
# folders (including public_html, which cPanel keeps at 750) are left as they are.
find "$TMP" -type d -exec chmod 755 {} +
find "$TMP" -type f -exec chmod 644 {} +

# No --delete: the live config.php can never be removed by a deploy.
# --checksum: compare contents, so re-deploying unchanged files copies nothing.
rsync -rltz --omit-dir-times --checksum --itemize-changes \
      --exclude 'config.php' \
      ${RSYNC_RSH[@]+"${RSYNC_RSH[@]}"} $DRY "$TMP"/ "$TARGET"

echo
if [ -n "$DRY" ]; then
    echo "Dry run finished. Nothing was changed."
    exit 0
fi
echo "Deployed $COMMIT."
echo "Reminder: config.php is not uploaded. It must already exist on the server (chmod 600)."
