# Deploying Pixelforge Studio

The app is a normal Laravel application with three runtime processes: the web
server, a queue worker, and the scheduler. Reverb is optional but recommended
for live updates.

## 1. Requirements

- PHP 8.5+ with `pdo_pgsql`, `mbstring`, `openssl`, `redis` (optional)
- PostgreSQL 16+
- Node 22+ at build time
- A queue worker and the scheduler (`php artisan schedule:work`, or a cron
  entry running `php artisan schedule:run` every minute)
- A Pixelforge API key **dedicated to this environment**, plus its webhook
  signing secret

## 2. Environment

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-app.example.com

DB_CONNECTION=pgsql
DB_HOST=...
DB_DATABASE=...
DB_USERNAME=...
DB_PASSWORD=...

QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database

BROADCAST_CONNECTION=reverb
REVERB_APP_ID=...
REVERB_APP_KEY=...
REVERB_APP_SECRET=...
REVERB_HOST=your-app.example.com
REVERB_PORT=443
REVERB_SCHEME=https

PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
PIXELFORGE_API_KEY=pf_...
PIXELFORGE_WEBHOOK_SECRET=whsec_...
PIXELFORGE_MARKUP_BASIS_POINTS=2500
PIXELFORGE_WEBHOOK_TOLERANCE_SECONDS=300
PIXELFORGE_MAX_IN_FLIGHT=3
```

If the host cannot run a persistent WebSocket process, set
`BROADCAST_CONNECTION=log`; history still refreshes every 10 seconds.

## 3. Build and migrate

```bash
composer install --no-dev --optimize-autoloader
bun install --frozen-lockfile && bun run build
php artisan migrate --force
php artisan db:seed --class=AdminSeeder --force
php artisan config:cache
php artisan route:cache
```

Do **not** run `DemoSeeder` in production: seeded credits and generations
would not reconcile with Pixelforge's usage report.

Admin login after seeding: `admin@pixelforge.test` / `password`. Change it
immediately, or create your own user and set `is_admin = true`.

## 4. Processes

| Process           | Command                                                                    |
| ----------------- | -------------------------------------------------------------------------- |
| Web               | the platform's PHP/Nginx runtime                                           |
| Queue             | `php artisan queue:work --tries=12 --timeout=60`                           |
| Scheduler         | `php artisan schedule:work` (or cron `* * * * * php artisan schedule:run`) |
| Reverb (optional) | `php artisan reverb:start --host=0.0.0.0 --port=8080`                      |

The scheduler runs:

- `pixelforge:poll` every minute — re-reads non-terminal generations and
  replays unlinked webhook events;
- `pixelforge:reap` every five minutes — re-dispatches or fails generations
  that never reached the provider, so no hold is stranded.

## 5. Webhook

In the Pixelforge dashboard for the deployed key, set:

```
https://your-app.example.com/webhooks/pixelforge
```

Send the dashboard's test event (`ping`); it should return 200 with
`{"result":"ping"}`. The signature secret must be the one belonging to this
key.

## 6. Verify after deploy

1. Sign in, buy a little credit, and generate one image with a normal prompt.
2. Trigger `[fail]` and confirm the card fails, shows the reason, and charges
   nothing.
3. Trigger `[succeed]`, wait for completion, and compare the charged amount
   with the provider cost in the report.
4. Trigger `[duplicate]` and confirm the dashboard shows two deliveries but
   the balance moves once.
5. Resend a webhook from the Pixelforge dashboard and confirm no second charge.
6. Open `/admin/report` for today and confirm the reconciliation delta is
   `0.000000000`.

Leave a few real generations on the deployed app: those are what reviewers
compare against Pixelforge's own records.
