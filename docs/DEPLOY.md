# Deploying the shop

For every person and AI agent (Claude Code, Antigravity, Codex, Cursor) who puts an update live. Read all of it first.

## What is where

| | Work copy | Live |
|---|---|---|
| Runs on | the owner's Mac | shared hosting, https://sellforce.techrealify.com |
| Database | `cng_shop_live` (an old copy since 2026-12-28, despite its name) | the database named in the server's `.env` |
| Entries made there | tests only | the real shop |

- Pushing to GitHub does **not** update the live site. Someone has to follow this page.
- The app folder on the server is not a git checkout. The file `REVISION` in it names the commit that is live. If it is missing, `ba1a9de` is live.
- This repository is public. Never commit the server's address, user name, passwords, `.env`, or a backup file.

## Rules

1. Deploy only when the owner asks for it.
2. A deploy sends code and new migrations. **Never copy a local database to the server.** It would erase the shop's real entries.
3. Never run `migrate:fresh`, `migrate:refresh`, `migrate:rollback`, `db:wipe`, `db:seed` or a demo seeder on the server. The one exception, when the owner asks for it, is `db:seed --class=ShopListsSeeder --force`: it only adds missing list items.
4. Never overwrite the server's `.env`, `storage` or backup folder.
5. If a new migration drops, renames or rewrites existing data, stop and ask the owner first.
6. Use one SSH connection for everything. Many connections in a short time get this computer blocked for a while.
7. If a step fails, stop and tell the owner. Do not try other commands on the live shop.

## Before the first deploy on a computer

Make `.env.deploy` in the project folder. Git ignores it. Ask the owner for the values.

```bash
DEPLOY_HOST=
DEPLOY_PORT=
DEPLOY_USER=
DEPLOY_KEY=~/.ssh/id_ed25519
DEPLOY_APP=          # app folder, from the home folder of the server
DEPLOY_PHP=          # full path of PHP 8.5 on the server
```

## Steps

Run all of them in the same bash terminal, from the project folder.

### 1. Check the code

```bash
php -d memory_limit=1G artisan test --parallel --processes=8
npm run build
git status --short      # must be empty: commit first
git push
```

### 2. Open one connection

```bash
set -a; source .env.deploy; set +a
SSH="ssh -p $DEPLOY_PORT -i $DEPLOY_KEY -o IdentitiesOnly=yes -o ControlMaster=auto -o ControlPath=/tmp/cngshop-%C -o ControlPersist=30m"
SERVER="$DEPLOY_USER@$DEPLOY_HOST"
$SSH $SERVER "cat $DEPLOY_APP/REVISION"
```

"Connection reset": wait 15 seconds and try once more. "Timed out": see Problems.

See what is new since the commit that is live:

```bash
git diff --stat LIVE_COMMIT HEAD -- database/migrations composer.lock
git diff --diff-filter=D --name-only LIVE_COMMIT HEAD     # deleted files, see step 4
```

### 3. Copy the live database and code, on the server

```bash
$SSH $SERVER "APP=$DEPLOY_APP bash -s" <<'REMOTE'
set -e; umask 077
mkdir -p ~/cng-shop-before-deploy; cd ~/"$APP"; NOW=$(date +%Y%m%d-%H%M%S)
eval "$(grep -E '^DB_(HOST|DATABASE|USERNAME|PASSWORD)=' .env)"
PGPASSWORD="$DB_PASSWORD" pg_dump -h "$DB_HOST" -U "$DB_USERNAME" -Fc -f ~/cng-shop-before-deploy/db-$NOW.dump "$DB_DATABASE"
pg_restore -f /dev/null ~/cng-shop-before-deploy/db-$NOW.dump
tar czf ~/cng-shop-before-deploy/app-$NOW.tgz --exclude=./vendor --exclude=./storage .
ls -l ~/cng-shop-before-deploy
REMOTE
```

Go on only when both new files are listed.

### 4. Send the code

```bash
REL=$(mktemp -d); chmod 755 "$REL"     # rsync copies this mode to the app folder
git archive HEAD | tar -x -C "$REL"
rm -rf "$REL"/{tests,docs,documents,storage,.ai,.agents,.claude}
cp -R public/build "$REL/public/"
git rev-parse HEAD > "$REL/REVISION"

$SSH $SERVER "cd $DEPLOY_APP && $DEPLOY_PHP artisan down --retry=30"
rsync -az -e "$SSH" --exclude=.env --exclude=vendor --exclude=node_modules "$REL/" "$SERVER:$DEPLOY_APP/"
```

Do not add `--delete`. Remove files that were deleted in git by name.

### 5. Finish on the server

```bash
$SSH $SERVER "APP=$DEPLOY_APP PHP=$DEPLOY_PHP bash -s" <<'REMOTE'
set -e; cd ~/"$APP"
$PHP $(readlink -f ~/bin/composer) install --no-dev -o --no-interaction
$PHP artisan migrate --force
$PHP artisan optimize:clear
$PHP artisan up
$PHP artisan accounts:check
$PHP artisan schedule:list
cat REVISION
REMOTE
```

The site stays closed when a command before `up` fails. Fix it or go back.

### 6. Check

- `accounts:check` says "All accounts match."
- https://sellforce.techrealify.com/login opens.
- `schedule:list` shows `shop:backup` at 23:30 and `accounts:check` at 02:30.
- Tell the owner what went live, and close the connection: `$SSH -O exit $SERVER`

## Going back

- **Only the code is wrong, and there was no new migration:** unpack the newest `~/cng-shop-before-deploy/app-….tgz` over the app folder, then run step 5 without `migrate`.
- **The data is wrong:** ask the owner first. Everything entered after the copy will be lost. The owner can go back to a backup in the app under Settings → Backup.

## Backups

The server's cron runs `schedule:run` every minute, and that makes the nightly backup at 23:30 Bangladesh time. Each kind of backup keeps its newest 10. The settings are `BACKUP_*` in the server's `.env`; `.env.example` explains them. The hosting's app user may not make databases, so `BACKUP_CHECK_DATABASE` names an empty one for checking a backup. Do not delete it. PHP on this site needs `exec` turned on for the Backup page.

The server has PostgreSQL 16 and the Mac has 17, so a backup made on the Mac cannot be uploaded on the live site.

## Problems

| What you see | What to do |
|---|---|
| SSH times out but the site opens | This computer's address is blocked. Wait, or the owner presses Unblock in the hosting panel under SSH & SFTP. Do not keep trying. |
| Page without styles | `public/build` was not sent. Run `npm run build`, then steps 4 and 5. |
| Error 403 on every page | The app folder is closed to the web server. Run `chmod 755` on the app folder. |
| Error 503 | The app is still down. Run `artisan up` when the deploy is finished. |
| Error 500 | Read the end of `storage/logs/laravel.log` on the server. |
| No nightly backup | Look at the cron job in the hosting panel, then run `artisan shop:backup` by hand. |
