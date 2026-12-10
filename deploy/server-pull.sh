#!/usr/bin/env bash
#
# KENS pull deploy, run on the server by cron every minute (docs/DEPLOY.md):
#
#   * * * * * PHP_BIN=/opt/cpanel/ea-php85/root/usr/bin/php /bin/bash $HOME/bveic.kadunaelectric.com/app/deploy/server-pull.sh >> $HOME/bveic.kadunaelectric.com/deploy.log 2>&1
#
# GitHub Actions publishes a ready-to-run build to the `deploy` branch (the
# host blocks inbound SSH, so the server pulls). When that branch has a new
# commit, this builds a release next to the live one and only switches over
# once Composer, migrations and caching have all succeeded:
#
#   <base>/repo.git               bare clone of the deploy branch (read-only deploy key)
#   <base>/releases/<id>/         one directory per release; the last 3 are kept
#   <base>/shared/.env            production settings (never in git)
#   <base>/shared/htaccess.prepend   optional server-only lines put on top of public/.htaccess
#   <base>/shared/storage/        uploads, logs, sessions — shared by every release
#   <base>/app -> releases/<id>   the live release
#   <base>/public_html -> app/public   web root (the subdomain's document root; one-time setup)
#
# Usage:
#   server-pull.sh             deploy when there's a new commit (silent otherwise)
#   server-pull.sh --force     deploy the latest commit even if it's live or failed before
#   server-pull.sh --rollback  point app/ back at the previous release (migrations are not undone)
#
# Environment: KENS_BASE (the folder holding repo.git, releases, shared and app;
# found automatically when run through <base>/app), PHP_BIN (full path; cron's default php may be another version),
# COMPOSER_BIN (default: ~/bin/composer, or ~/bin/composer.phar when that's the file).

set -Eeuo pipefail

# Run as <base>/app/deploy/server-pull.sh, the base is two folders up (through the
# app symlink, not the release it points at). Run from anywhere else, set KENS_BASE.
script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -L)"
if [ -z "${KENS_BASE:-}" ] && [ "$(basename "$(dirname "$script_dir")")" = "app" ]; then
    KENS_BASE="$(dirname "$(dirname "$script_dir")")"
fi
BASE="${KENS_BASE:?Set KENS_BASE to the deploy folder, e.g. KENS_BASE=\$HOME/bveic.kadunaelectric.com}"
PHP="${PHP_BIN:-$(command -v php || true)}"
# Composer: COMPOSER_BIN, else ~/bin/composer or ~/bin/composer.phar (whichever is a file).
if [ -n "${COMPOSER_BIN:-}" ]; then
    COMPOSER="$COMPOSER_BIN"
elif [ -f "$HOME/bin/composer" ]; then
    COMPOSER="$HOME/bin/composer"
else
    COMPOSER="$HOME/bin/composer.phar"
fi
KEEP=3

REPO="$BASE/repo.git"
RELEASES="$BASE/releases"
SHARED="$BASE/shared"
LIVE="$BASE/app"
FAILED="$BASE/.deploy-failed"
LOCK="$BASE/.deploy.lock"

MODE="deploy"
case "${1:-}" in
    --force) MODE="force" ;;
    --rollback) MODE="rollback" ;;
    "") ;;
    *) echo "Usage: $0 [--force|--rollback]" >&2; exit 2 ;;
esac

log() { printf '[%s] %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"; }
fail() { log "ERROR: $*"; exit 1; }

# One run at a time: cron fires every minute and a deploy can take longer.
# (mkdir is atomic and needs no extra tools inside CageFS.)
if ! mkdir "$LOCK" 2>/dev/null; then
    if [ -n "$(find "$LOCK" -maxdepth 0 -mmin +30 2>/dev/null)" ]; then
        log "Removing a stale lock left by an interrupted run."
        rmdir "$LOCK" && mkdir "$LOCK"
    else
        exit 0
    fi
fi
trap 'rmdir "$LOCK" 2>/dev/null || true' EXIT

# Point app/ at a release in one rename, so requests never see a half-switched state.
switch_to() {
    ln -sfn "releases/$1" "$BASE/app.next"
    mv -Tf "$BASE/app.next" "$LIVE"
}

# The site is served through the app symlink, and PHP-FPM's OPcache keeps
# running the previous release's code after a switch (the CLI can't clear the
# web server's cache). Reset it from inside the web server with a one-off,
# randomly named script, then check /login links the new release's assets.
reset_web_opcache() {
    local dir="$1" url expected name attempt
    url="$(grep -E '^APP_URL=' "$SHARED/.env" | tail -n 1 | cut -d= -f2- | tr -d "\"'" | sed 's:/*$::' || true)"
    if [ -z "$url" ]; then
        log "WARNING: APP_URL is not set; OPcache was not reset."
        return 0
    fi
    expected="$("$PHP" -r '$m = json_decode((string) @file_get_contents($argv[1]), true) ?: []; foreach ($m as $e) { if (! empty($e["isEntry"]) && str_ends_with($e["file"], ".js")) { echo $e["file"]; break; } }' "$dir/public/build/manifest.json" 2>/dev/null || true)"
    for attempt in 1 2 3; do
        name="reset-$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n').php"
        printf '%s\n' '<?php if (function_exists("opcache_reset")) { opcache_reset(); } clearstatcache(true); echo "ok";' > "$dir/public/$name"
        curl -fsS -m 20 -o /dev/null "$url/$name" 2>/dev/null || true
        rm -f "$dir/public/$name"
        if [ -z "$expected" ] || curl -fsS -m 20 "$url/login" 2>/dev/null | grep -qF "$expected"; then
            return 0
        fi
        sleep 3
    done
    log "WARNING: $url/login still doesn't link $expected after resetting OPcache; the site may be serving the previous release."
}

# Keep the previous release's built assets in the new one, so pages already
# open in a browser (or served before the cache reset) don't 404 on them.
carry_assets() {
    local from="$1" to="$2" file
    [ -f "$from/public/build/manifest.json" ] || return 0
    "$PHP" -r '$m = json_decode((string) file_get_contents($argv[1]), true) ?: []; $f = []; foreach ($m as $e) { $f[] = $e["file"]; foreach ($e["css"] ?? [] as $c) { $f[] = $c; } foreach ($e["assets"] ?? [] as $a) { $f[] = $a; } } echo implode("\n", array_unique($f)), "\n";' "$from/public/build/manifest.json" 2>/dev/null \
        | while read -r file; do
            if [ -n "$file" ] && [ -f "$from/public/build/$file" ] && [ ! -e "$to/public/build/$file" ]; then
                cp -p "$from/public/build/$file" "$to/public/build/$file" || true
            fi
        done
}

live_release() {
    local target
    target="$(readlink "$LIVE" 2>/dev/null || true)"
    printf '%s' "${target##*/}"
}

if [ -e "$LIVE" ] && [ ! -L "$LIVE" ]; then
    fail "$LIVE is a real directory; it must be a symlink managed by this script. Move it aside (see docs/DEPLOY.md)."
fi

if [ "$MODE" = "rollback" ]; then
    current="$(live_release)"
    previous="$(ls -1 "$RELEASES" 2>/dev/null | sort | awk -v c="$current" '$0 < c' | tail -n 1)"
    [ -n "$previous" ] || fail "No earlier release to roll back to."
    switch_to "$previous"
    reset_web_opcache "$RELEASES/$previous"
    # Hold back the newest commit on the branch so cron doesn't redeploy it.
    git -C "$REPO" rev-parse deploy > "$FAILED"
    log "Rolled back from $current to $previous. Push a fix (or run --force) to deploy again."
    exit 0
fi

[ -d "$REPO" ] || fail "Missing $REPO. Run the first-time setup in docs/DEPLOY.md."
[ -n "$PHP" ] || fail "php not found. Set PHP_BIN in the cron line."

git -C "$REPO" fetch --quiet origin '+refs/heads/deploy:refs/heads/deploy' \
    || fail "git fetch failed. Check the deploy key: ssh -T git@github.com"

commit="$(git -C "$REPO" rev-parse deploy)"
short="${commit:0:7}"
live_commit="$(cat "$LIVE/.deploy-commit" 2>/dev/null || true)"
failed_commit="$(cat "$FAILED" 2>/dev/null || true)"

if [ "$MODE" != "force" ]; then
    # Nothing new, or this commit already failed: stay quiet until the next push.
    [ "$commit" = "$live_commit" ] && exit 0
    [ "$commit" = "$failed_commit" ] && exit 0
fi

"$PHP" -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);' \
    || fail "$PHP is PHP $("$PHP" -r 'echo PHP_VERSION;'); KENS needs 8.4+. Set PHP_BIN (e.g. /usr/local/php85/bin/php) in the cron line."
[ -f "$SHARED/.env" ] || fail "Missing $SHARED/.env. Run the first-time setup in docs/DEPLOY.md."
[ -f "$COMPOSER" ] || fail "Composer not found at $COMPOSER (it must be a file, e.g. composer.phar). Set COMPOSER_BIN in the cron line."

id="$(date '+%Y%m%d%H%M%S')-$short"
release="$RELEASES/$id"
stage="checkout"

on_error() {
    log "ERROR: deploy of $short failed during $stage (line $1). The live site was not switched."
    if [ "$stage" = "caches" ]; then
        log "Migrations for $short had already run; the previous code is still serving."
    fi
    printf '%s\n' "$commit" > "$FAILED"
    rm -rf "$release"
    log "Fix and push again, or retry with: bash $LIVE/deploy/server-pull.sh --force"
}
trap 'on_error $LINENO' ERR

log "Deploying $short as release $id ($("$PHP" -r 'echo PHP_VERSION;'))"

mkdir -p "$release"
git -C "$REPO" archive "$commit" | tar -x -C "$release"
printf '%s\n' "$commit" > "$release/.deploy-commit"

# Shared state lives outside the releases.
mkdir -p "$SHARED/storage/app/private" \
    "$SHARED/storage/framework/cache/data" \
    "$SHARED/storage/framework/sessions" \
    "$SHARED/storage/framework/views" \
    "$SHARED/storage/logs"
rm -rf "$release/storage"
ln -s "$SHARED/storage" "$release/storage"
ln -sfn "$SHARED/.env" "$release/.env"
mkdir -p "$release/bootstrap/cache"

# Server-only web settings (e.g. cPanel's PHP handler, which normally lives in
# the document root's .htaccess that the release replaces) go on top of the
# release's public/.htaccess.
if [ -f "$SHARED/htaccess.prepend" ]; then
    { cat "$SHARED/htaccess.prepend"; printf '\n'; cat "$release/public/.htaccess"; } > "$release/public/.htaccess.new"
    mv -f "$release/public/.htaccess.new" "$release/public/.htaccess"
fi

stage="composer"
# Start from the live vendor/ so Composer only fetches what changed.
if [ -d "$LIVE/vendor" ]; then
    cp -a "$LIVE/vendor" "$release/vendor"
fi
"$PHP" -d memory_limit=-1 "$COMPOSER" install --working-dir="$release" \
    --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress --quiet
[ -f "$release/vendor/autoload.php" ] || { log "ERROR: composer install left no vendor/autoload.php (COMPOSER_BIN=$COMPOSER)."; false; }

stage="migrations"
"$PHP" "$release/artisan" migrate --force --no-interaction

stage="caches"
"$PHP" "$release/artisan" optimize --no-interaction

stage="assets"
if [ -d "$LIVE/public/build" ]; then
    carry_assets "$(cd "$LIVE" && pwd -P)" "$release"
fi

stage="switch"
switch_to "$id"
trap - ERR
rm -f "$FAILED"
reset_web_opcache "$release"

# Queue workers started by the scheduler pick up the new code on their next run.
"$PHP" "$LIVE/artisan" queue:restart --no-interaction >/dev/null 2>&1 || true

# Keep the newest releases (the live one is always the newest).
ls -1 "$RELEASES" | sort | head -n "-$KEEP" | while read -r old; do
    rm -rf "${RELEASES:?}/$old"
done
git -C "$REPO" gc --auto --quiet || true

log "Live: $short ($(cat "$release/REVISION" 2>/dev/null | cut -c1-7 || echo '?') on main)"
