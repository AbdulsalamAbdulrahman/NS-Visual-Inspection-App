# Deploying KENS

KENS runs on KAEDCO's server at **https://bveic.kadunaelectric.com**: the cPanel
account `kadunael` on server.kadunaelectric.com, which also hosts
kadunaelectric.com and KEMAP. A test copy ran on DirectAdmin hosting at kens.buildingelectcert.com.ng
until December 2026; it was never public and has been dropped.

Push to `main` and the site updates itself within a few minutes.

```
git push origin main
  └─ GitHub Actions (.github/workflows/deploy.yml)
       1. tests.yml: lint, PHPStan, svelte-check, Pest (incl. MariaDB row-locking tests)
       2. build assets → publish to the `deploy` branch
  └─ Server cron, every minute (deploy/server-pull.sh)
       3. git fetch `deploy`; if new: build releases/<id>, composer install,
          migrate, cache, then switch app → releases/<id> in one step
```

GitHub never logs in to the server: the server pulls with a **read-only deploy
key**. A failed build never reaches the server, and a failed release never
replaces the live one.

The account has no root access: everything below uses cPanel and the
account's own terminal and crontab. Use the full PHP path everywhere; the
plain `php` command on this server is PHP 8.0.

```
PHP=/opt/cpanel/ea-php85/root/usr/bin/php
```

## Server layout

All under `~/bveic.kadunaelectric.com/` (called `$BASE` below), outside the
main site's `public_html`:

| Path | What |
|---|---|
| `repo.git/` | bare clone of the `deploy` branch |
| `releases/<date>-<sha>/` | one folder per release; the last 3 are kept |
| `shared/.env` | production settings; never in git |
| `shared/storage/` | uploads, logs, sessions; shared by all releases |
| `app` → `releases/…` | the live release (symlink, switched by the script) |
| `~/public_html/bveic.kadunaelectric.com` → `$BASE/app/public` | the subdomain's document root, a symlink (cPanel only allows document roots under `public_html`) |
| `deploy.log` | output of every deploy |

## First-time setup

Do these once, in this order. "Terminal" means cPanel → **Terminal** (or SSH
as `kadunael`).

### 1. cPanel

- **Subdomain**: Domains → Create A New Domain → `bveic.kadunaelectric.com`,
  untick "Share document root". cPanel puts its document root at
  `~/public_html/bveic.kadunaelectric.com` and doesn't allow one outside
  `public_html`; step 3 turns that folder into a link to the app, so nothing
  else of KENS sits under the main site's web root.
- **DNS**: if kadunaelectric.com's DNS is on this server, cPanel adds the record
  (check Zone Editor). Otherwise add an A record `bveic` → `129.121.78.118`
  where the domain's DNS is managed.
- **SSL**: SSL/TLS Status → Run AutoSSL once DNS resolves.
- **PHP**: MultiPHP Manager → `bveic.kadunaelectric.com` → **PHP 8.5**
  (`ea-php85`). In MultiPHP INI Editor for the same domain, check
  `upload_max_filesize` and `post_max_size` are at least 20M.
- **Database**: Manage My Databases → database `kadunael_kens`, user
  `kadunael_kens` with a strong password, added to the database with ALL PRIVILEGES.
- **Mail**: Email Accounts → `no-reply@kadunaelectric.com` (sent through
  server.kadunaelectric.com, port 465, as KEMAP does).

### 2. Read-only deploy key (server → GitHub)

The account already uses a GitHub key for KEMAP. KENS gets its own key under a
separate host name, so KEMAP's setup isn't touched. In the terminal:

```bash
ssh-keygen -t ed25519 -N "" -C "kens-kaedco" -f ~/.ssh/kens_github
cat >> ~/.ssh/config <<'EOF'

Host github-kens
  HostName github.com
  User git
  IdentityFile ~/.ssh/kens_github
  IdentitiesOnly yes
EOF
chmod 600 ~/.ssh/config
cat ~/.ssh/kens_github.pub
```

GitHub → AbdulsalamAbdulrahman/NS-Visual-Inspection-App → **Settings → Deploy
keys → Add deploy key**: paste the `.pub` line and leave **Allow write access
unticked**. Check with `ssh -T github-kens`; it should greet this repository.

### 3. First release on this server

In the terminal:

```bash
PHP=/opt/cpanel/ea-php85/root/usr/bin/php
BASE=~/bveic.kadunaelectric.com
cd "$BASE"

git clone --bare --single-branch --branch deploy \
  github-kens:AbdulsalamAbdulrahman/NS-Visual-Inspection-App.git repo.git

mkdir -p shared
git -C repo.git show deploy:deploy/env.production.example > shared/.env
chmod 600 shared/.env
nano shared/.env
```

In `shared/.env` fill in `DB_PASSWORD`, `MAIL_PASSWORD` and the Monnify keys.
For `APP_KEY`, keep the current value when rebuilding a server (signed links
and stored sessions depend on it). On a brand-new install, generate one with
`$PHP -r "echo 'base64:'.base64_encode(random_bytes(32)), PHP_EOL;"`.

Composer on this account is `~/bin/composer.phar` (`~/bin/composer` is a
folder); the script finds it, or set `COMPOSER_BIN` in the cron line.

The subdomain's PHP version is set by cPanel's handler block in its
document root's `.htaccess`, which the link below replaces. Copy that block
(from `# php -- BEGIN cPanel-generated handler` to `# php -- END …`, with
`ea-php85`) into `shared/htaccess.prepend`; every deploy puts it on top of the
release's `public/.htaccess`:

```bash
sed -n '/# php -- BEGIN cPanel-generated handler/,/# php -- END cPanel-generated handler/p' \
  ~/public_html/bveic.kadunaelectric.com/.htaccess > shared/htaccess.prepend
cat shared/htaccess.prepend    # must show AddHandler application/x-httpd-ea-php85
```

The main site's `~/public_html/.htaccess` also applies to the subdomain's path.
Its `RedirectMatch 404` rules block URLs whose second segment is `app`,
`config`, `storage`, `vendor` and similar; no KENS route uses those
(`tests/Feature/HostingCompatibilityTest.php` keeps it that way).

```bash
# app/ must not exist yet: the script manages it as a symlink.
git -C repo.git show deploy:deploy/server-pull.sh > ~/kens-pull.sh
KENS_BASE="$BASE" PHP_BIN="$PHP" bash ~/kens-pull.sh && rm ~/kens-pull.sh

# Serve the live release from the subdomain's document root. Check first that
# the folder holds only cPanel's defaults (.htaccess, php.ini, .user.ini,
# cgi-bin, .well-known) and that ~/public_html/.htaccess has nothing beyond
# normal rewrites: Apache applies it to this path too.
mv ~/public_html/bveic.kadunaelectric.com "$BASE/docroot.default"
ln -s "$BASE/app/public" ~/public_html/bveic.kadunaelectric.com
```

Open https://bveic.kadunaelectric.com. You should see the home page, and
`/up` should return 200.

### 4. Cron jobs

cPanel → **Cron Jobs**, both every minute (`* * * * *`):

```
/opt/cpanel/ea-php85/root/usr/bin/php /home/kadunael/bveic.kadunaelectric.com/app/artisan schedule:run >> /dev/null 2>&1
PHP_BIN=/opt/cpanel/ea-php85/root/usr/bin/php /bin/bash /home/kadunael/bveic.kadunaelectric.com/app/deploy/server-pull.sh >> /home/kadunael/bveic.kadunaelectric.com/deploy.log 2>&1
```

The first runs the scheduler, which sends queued email (there's no
Supervisor; the scheduler starts the queue worker). The second picks up new
releases; it finds `$BASE` from its own path.

### 5. Data

Load data only once, before anyone uses the site (the December 2026 move
imported a data-only dump: tables created by `migrate`, the
`settlement_parties` rows a migration seeds deleted first, then the dump
imported with foreign-key checks off).

On a brand-new install, load the 23 area offices and create the first admin:

```bash
$PHP $BASE/app/artisan db:seed --class=ServiceAreaSeeder --force
$PHP $BASE/app/artisan app:create-admin you@example.com "Your Name"
```

Then set the fees (Admin → Fee settings, or `fees:load-official`) and the
certificate signatory (Admin → More → Certificate).

### 6. Monnify

KAEDCO's Monnify account already sends its webhook to KEMAP, and an account
has one webhook URL. **Don't change it.** KENS confirms payments itself: on
the contractor's return page, and every 2 minutes for anything still pending
(`payments:check-pending`), so a paid ticket arrives within minutes with no
webhook. If KENS's own webhook is ever wanted, KEMAP would have to forward
notifications whose `paymentReference` starts with `KENS-` to
`https://bveic.kadunaelectric.com/webhooks/monnify`.

Keep `MONNIFY_VERIFY_SIGNATURE=false` on the sandbox; set it to `true` with the
live keys. Settlement sub-accounts belong to one Monnify account: after changing
accounts, set the parties' accounts again (Admin → Settlements) and have
inspectors re-save their bank details before turning `MONNIFY_SPLIT_ENABLED` on.
Every party, Admin & KE HQ included, needs a confirmed account, and
`MONNIFY_CHARGES_SUB_ACCOUNT` must hold the sub-account code that receives the
checkout charge: it bears Monnify's fee, so the main account keeps nothing.

## What runs on its own

The scheduler (first cron line) runs:

| When | What |
|---|---|
| Every minute | Starts a queue worker in the background that checks every 3 s for 50 s, so queued email (login details, password resets, receipts, review emails) goes out within seconds. A failed send is retried twice, a minute apart. |
| Every 2 minutes | `payments:check-pending`: payments pending between 2 minutes and 24 hours are checked with Monnify; paid ones are finalised (ticket issued). KENS doesn't depend on the webhook. |
| Hourly | `payments:abandon-stale`: payments pending for 24 h are checked with Monnify once more; paid ones are finalised (ticket issued), the rest marked Abandoned. Nothing changes while Monnify is unreachable. |
| Hourly | `settlements:confirm-accounts`: bank accounts saved while Monnify was unavailable are checked again; a rejected account is cleared and the inspector is sent back to onboarding. |
| Daily | Prunes failed queue jobs older than 30 days and expired password-reset tokens |

The second cron line deploys new releases (see above).

## Going live with Monnify

1. Get live keys from Monnify (API key, secret key, contract code).
2. In `shared/.env` set `MONNIFY_BASE_URL=https://api.monnify.com`, the three
   keys, and `MONNIFY_VERIFY_SIGNATURE=true`.
3. `$PHP $BASE/app/artisan optimize`. Leave the account's webhook URL as it is
   (KEMAP's); see step 6 above.
4. Make one real payment and check it on Admin → Payments.

## Backups

Not automatic in the app. Ask KAEDCO's server admin to include the database
`kadunael_kens` and the folder `bveic.kadunaelectric.com/shared` (`.env` plus
uploads, signatures and certificate signatures under `storage/app/private`) in
the account's backups, or use cPanel → Backup to download them regularly. Keep
at least one copy off the server. The releases themselves don't need backing
up: they're rebuilt from GitHub.

## Keeping an eye on it

| Check | How |
|---|---|
| App errors | `$BASE/shared/storage/logs/laravel-YYYY-MM-DD.log` (30 days kept). Lines with `Lazy loading` point to a slow list worth fixing. |
| Emails not arriving | `$PHP $BASE/app/artisan queue:failed` lists failed sends; `queue:retry all` resends them once mail settings are fixed |
| Deploys | `tail -n 30 $BASE/deploy.log` |
| Health | `https://bveic.kadunaelectric.com/up` returns 200 when the app boots |

## Day to day

| Task | How |
|---|---|
| Deploy | Push to `main`. Watch the Actions tab, then `tail -n 30 $BASE/deploy.log`. |
| What's live | `readlink $BASE/app` (release) and `cat $BASE/app/REVISION` (commit on main) |
| Roll back | `PHP_BIN=$PHP bash $BASE/app/deploy/server-pull.sh --rollback` (code only; migrations stay) |
| Retry a failed release | `PHP_BIN=$PHP bash $BASE/app/deploy/server-pull.sh --force` |
| Change settings | Edit `$BASE/shared/.env`, then `$PHP $BASE/app/artisan optimize` |
| App logs | `$BASE/shared/storage/logs/laravel-YYYY-MM-DD.log` |

## When something goes wrong

- **The Actions run is red**: nothing was deployed. Open the failed step, fix it and push.
- **`deploy.log` shows `ERROR … failed during <stage>`**: the live site kept the
  previous release. The script won't retry that commit by itself; push a fix,
  or rerun with `--force` once the cause (e.g. database credentials) is fixed.
- **`git fetch failed`**: the deploy key or the `github-kens` entry in
  `~/.ssh/config` is missing; `ssh -T github-kens` shows why.
- **`php … needs 8.4+`**: a command used the server's default PHP 8.0. Use the
  full `/opt/cpanel/ea-php85/root/usr/bin/php` path, including in cron.
- **Page loads blank after a deploy (404 on `build/assets/app-….js`)**: PHP's
  cache (OPcache) is still running the previous release. The script resets it
  through the web server after each switch and logs a `WARNING` in
  `deploy.log` if `/login` still links the old assets. To reset by hand, put a
  randomly named file in `$BASE/app/public` containing
  `<?php opcache_reset(); clearstatcache(true);`, open it once, then delete it.
- **Site shows a 500 after a settings change**: run `$PHP $BASE/app/artisan optimize`
  (config is cached), then check the app log.
