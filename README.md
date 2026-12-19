# Family Hub

A family management app: calendar, chores & rewards, recipes, meal plans, shopping lists, budgeting, contacts and games. Laravel 12 · Inertia v2 · Vue 3 + TypeScript · shadcn-vue · installable PWA.

## Local development

```bash
composer install && npm install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed      # roles/permissions + sample data
composer dev                    # server, queue worker, logs and Vite together
```

The **first account registered becomes the admin** and owns the family. Everyone else joins through an invite link (Family → *Invite someone*), or an admin can link an existing account.

```bash
./vendor/bin/pest          # tests (SQLite in-memory)
composer lint              # Pint
composer analyse           # PHPStan level 5 (legacy findings in phpstan-baseline.neon)
npm run lint && npm run build
```

## Going to production — checklist

**Environment**

- `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://your.domain` (the calendar feed link is built from it).
- `SESSION_SECURE_COOKIE=true` (sessions are already encrypted by default in `.env.example`).
- `REGISTRATION_OPEN=false` once your family has joined, so sign-ups are invite-only.
- Real `MAIL_*` settings. The example uses `MAIL_MAILER=log`, which means **no email is actually sent**.
- `VAPID_PUBLIC_KEY`, `VAPID_PRIVATE_KEY`, `VAPID_SUBJECT` for push notifications. Generate once with `php artisan webpush:vapid` and **never regenerate** — existing subscriptions stop working if the keys change.

**Processes** (nothing is delivered without these)

- A queue worker: `php artisan queue:work` (use Supervisor/systemd). Notifications are queued.
- The scheduler, every minute: `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1`. It drives the daily digest and Sunday recap, every reminder (events, medications, rides, **pets**, maintenance, lists), allowance payouts, chore rotation and the nightly database backup. Check it from *Admin → System health* (scheduler heartbeat, queue, last backup).

**Deploy steps**

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
php artisan migrate --force
php artisan db:seed --class=RoleAndPermissionSeeder --force   # creates any new permissions; safe to re-run
php artisan config:cache && php artisan route:cache && php artisan view:cache
php artisan queue:restart
```

The `RoleAndPermissionSeeder` step matters on every upgrade that adds a permission (e.g. `pets.*`): without it the new pages return 403 for everyone except admins who happen to have it. It only adds missing permissions to the default roles; it does not touch custom roles, so grant new `*.view/create/edit/delete` permissions to those under *Settings → Roles*.

**After deploying, check**

1. *Admin → System health* shows a recent scheduler heartbeat and an empty/healthy queue.
2. Open `/pets`, add a pet, tap **Fed**. It should appear under Recent activity with your name.
3. Give the pet a meal time a few minutes from now and confirm the push/email reminder arrives (this proves the scheduler, queue worker and VAPID/mail settings together).
4. As a child account, `/pets` should load, Fed/Walked should work, and editing should be refused.

**HTTPS is required** for push notifications and for installing the PWA. On iPhone the app must be added to the Home Screen first.

**Backups.** `db:backup` runs nightly (03:15) and writes every table as compressed JSON lines to the gallery disk under `backups/` (the last 14 are kept); `db:restore [path]` loads one. Still take your own database dumps and keep a copy of `.env` somewhere safe. Family owners can also download a JSON export from *Settings → Profile*.

**Content-Security-Policy.** It ships in report-only mode (`CSP_MODE=report-only`); violations are logged as `CSP violation`. Once the logs are quiet, set `CSP_MODE=enforce`. New external origins must be added to `config/security.php` or via `CSP_EXTRA_SCRIPT` / `CSP_EXTRA_CONNECT`.

## Architecture notes

See [CLAUDE.md](CLAUDE.md) for conventions: the multi-family ownership model, permission naming, notification scheduling, chore approval, invites, and the rules around the recipe importer's URL fetching.

## Photo & video gallery (Backblaze B2)

Files are stored in a **private** Backblaze B2 bucket through its S3-compatible API. Browsers upload straight to the
bucket with presigned URLs (so large videos never touch PHP limits) and view files through short-lived signed URLs.

1. In B2 create a **private** bucket, then an *Application Key* limited to that bucket (read + write).
2. Add to `.env`: `GALLERY_DISK=gallery`, `B2_KEY_ID`, `B2_APPLICATION_KEY`, `B2_BUCKET`, and `B2_ENDPOINT` / `B2_REGION`
   from the bucket page (e.g. `https://s3.us-west-004.backblazeb2.com` / `us-west-004`).
3. Add a **CORS rule** to the bucket, otherwise uploads and videos are blocked by the browser. With the B2 CLI:

   ```bash
   b2 bucket update --cors-rules '[{
     "corsRuleName": "czirr-gallery",
     "allowedOrigins": ["https://YOUR-APP-DOMAIN"],
     "allowedOperations": ["s3_put", "s3_get", "s3_head"],
     "allowedHeaders": ["*"],
     "exposeHeaders": ["ETag"],
     "maxAgeSeconds": 3600
   }]' YOUR-BUCKET allPrivate
   ```

4. `php artisan migrate` (adds the gallery tables and `gallery.*` permissions) and make sure the scheduler runs
   (`gallery:prune-pending` clears abandoned uploads daily).

Set `GALLERY_DISK=local` to keep files on the server instead (development / no B2 yet).
