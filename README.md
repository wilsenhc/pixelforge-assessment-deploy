# Pixelforge Studio

A Laravel 13 + Vue 3 + Inertia application for generating images through the
[Pixelforge](https://pixelforge.promptedit.dev/docs) API, pricing every
generation exactly, and reconciling what users are charged against what
Pixelforge charges us.

- Submit a prompt, size, quality and optional reference images.
- See the price — including Pixelforge's 25% markup — before submitting.
- Watch generations resolve live (`queued → processing → succeeded | failed`).
- Every succeeded generation is charged exactly once, at
  `ceil(provider_cost × 1.25)`; failed generations are free.
- An operator report shows charged, provider cost and profit per day and per
  user, and reconciles the provider cost against `GET /v1/usage`.

## Stack

| Layer           | Choice                                         |
| --------------- | ---------------------------------------------- |
| Framework       | Laravel 13, PHP 8.5+, PostgreSQL               |
| Front end       | Vue 3, Inertia 3, Tailwind 4                   |
| Provider client | Saloon 4 + cache and rate-limit plugins        |
| DTOs            | `spatie/laravel-data`                          |
| Realtime        | Laravel Reverb + Echo, 10 s polling fallback   |
| Auth            | Fortify (starter kit): password, 2FA, passkeys |

## Local setup

The repository is already wired for lerd (`.lerd.yaml`: PHP 8.6, Postgres,
queue and scheduler). For a fresh clone:

```bash
composer install
bun install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
bun run build
```

Then fill in the provider credentials:

```dotenv
PIXELFORGE_BASE_URL=https://pixelforge.promptedit.dev/v1
PIXELFORGE_API_KEY=pf_...
PIXELFORGE_WEBHOOK_SECRET=whsec_...
```

Seed credentials (local only):

| Account   | Email                                       | Password   |
| --------- | ------------------------------------------- | ---------- |
| Operator  | `admin@pixelforge.test`                     | `password` |
| Demo user | `demo@pixelforge.test` (local seeding only) | `password` |

Run the queue worker and scheduler — the queue is not optional: retries and
page-load refreshes run as jobs.

```bash
php artisan queue:work
php artisan schedule:work
php artisan reverb:start   # only if you want live updates in the browser
```

### Webhooks in development

Pixelforge needs a public URL. Expose the local site and paste the resulting
URL plus `/webhooks/pixelforge` into the Pixelforge dashboard for the key you
are using:

```bash
expose share https://pixelforge-assessment.test --subdomain=pixelforge-dev
# dashboard webhook URL: https://pixelforge-dev.sharedwithexpose.com/webhooks/pixelforge
```

The tunnel URL changes when Expose restarts, so update the dashboard then.
Each API key has its own webhook URL and signing secret. Use one key per
environment so `GET /v1/usage` can be matched against the deployed app.

## How the money works

Rates are USD per 1,000,000 tokens: text `5.00`, image `10.00`, output `40.00`,
reasoning `12.50`. All arithmetic is in **integer nanodollars** (`Usd`), and
money columns are `numeric(20,9)`. No float ever touches a price.

Some token counts are only known when the generation finishes:

| Token kind                            | Known at submit? |
| ------------------------------------- | ---------------- |
| reference images (765 each)           | exact            |
| output (size × quality table)         | exact            |
| prompt text (`ceil(chars / 4)`, ±15%) | estimate         |
| reasoning (bounded per quality)       | unknown          |

So every quote is a range, and the top of the range is reserved:

```
1,000-character prompt · 1024×1024 · medium · no references

provider cost   $0.047560  ─  $0.059000  ─  $0.070440
user price      $0.059450  ─  $0.073750  ─  $0.088050   ← held
```

The charge is `ceil(cost × 1.25)` at nanodollar precision. Actual cost always
uses the `rates` frozen on the generation at creation time, never the cached
pricing table, so a provider price change never rewrites history.

### Guarantees

- **One charge per generation**: `credit_transactions` has a unique
  `(generation_id, type)` index, and the charge is written inside the same
  locked transaction that moves the generation to `succeeded`. A duplicate
  webhook, a late poll or a retried job cannot charge twice.
- **Failed is free**: a failure writes no charge, releases the hold once, and
  the UI says so.
- **No overdraft**: a hold for the quote maximum is taken before submission;
  the submit path also checks it under a row lock. Two fast clicks cannot
  spend the same dollar twice.
- **The ledger is the balance**: every mutation writes one ledger row in the
  same transaction as the balance update, and a test asserts the sum of a
  user's ledger equals the stored balance.

## Webhooks

`POST /webhooks/pixelforge` accepts unsigned-nothing: it verifies
`Pixelforge-Signature: t=<unix>,v1=<hex>` over the **raw body** with
HMAC-SHA256, in constant time, and rejects timestamps older than 300 seconds.
The response body is always JSON; any failure returns a non-2xx so Pixelforge
retries.

Handling is built for at-least-once delivery in any order:

| Situation                        | Behaviour                                                                                       |
| -------------------------------- | ----------------------------------------------------------------------------------------------- |
| Same event delivered twice       | Unique `provider_event_id`; second delivery returns 200 with no side effects                    |
| `processing` after `succeeded`   | Rejected as stale; terminal states never change                                                 |
| Event before the create response | Routed by `metadata.app_generation_id`, sets `provider_id`, applies the status                  |
| Unknown generation               | Stored as `unlinked`, 200 returned; the poller retries it for 24 hours                          |
| Processing throws                | Event insert and state change share one transaction, so both roll back and the provider retries |
| Webhook never arrives            | `pixelforge:poll` runs every minute as a backstop                                               |

Submission failures map as follows: concurrency and rate limits retry after
`Retry-After`; overload retries up to three times; the daily limit, content
policy rejections and validation errors are terminal and free. Every submit
carries our generation UUID as `Idempotency-Key`, so a retry cannot create a
second provider generation.

Concurrency is gated locally at three in flight. The application also enforces
the account's 60 requests/minute budget through Saloon's rate-limit plugin,
with automatic 429 detection disabled so a concurrency 429 does not poison the
request budget.

## Admin report

`/admin/report` (users with `is_admin`) accepts a UTC date range, defaulting to
30 days and capped at 92. It shows:

- charged, provider cost, profit and margin;
- a day × user table and per-user totals;
- a reconciliation block that compares our recorded provider cost with
  `GET /v1/usage` **per day and in total**, with an explicit delta.

A zero delta is the proof the money model is right. If Pixelforge is
unreachable the block says so instead of showing a fake zero.

## Tests

```bash
composer ci:check      # Pint, Rector, PHPStan level 7 (Larastan), vue-tsc, lint, Pest
php artisan test       # 136 tests
```

Coverage highlights: quote math for every size and quality; markup ceiling;
Saloon error mapping for every provider code; inline submission and every
retry path; webhook signature, duplicate, out-of-order, early and unlinked
events; charge-once and hold-once; poller and reaper; balance ledger
invariants; report aggregation and reconciliation delta.

Tests never touch the network: `Config::preventStrayRequests()` is set in the
base test case and every provider call is faked with Saloon's `MockClient`.

## Layout

```
app/
├── Actions/Generations/       submit, apply webhook events, poll, fail
├── Console/Commands/          pixelforge:poll, pixelforge:reap
├── Enums/                     GenerationStatus, CreditTransactionType
├── Events/GenerationUpdated   private per-user broadcast
├── Http/Controllers/          generate, history, billing, admin, webhook
├── Jobs/                      SubmitGenerationJob, PollGenerationJob
├── Models/                    Generation, WebhookEvent, CreditTransaction
├── Services/
│   ├── Credit/CreditLedger    the only writer of a balance
│   ├── Generations/           slot reservation, presenter, locator
│   ├── Pixelforge/            connector, requests, DTOs, signature
│   ├── Pricing/               rates, quote, calculator
│   └── Reports/               usage reconciliation
└── Support/Usd.php            integer-nanodollar money
```

## Deliberate trade-offs

- **Image URLs are not copied.** Pixelforge URLs expire 24 hours after
  completion; the UI marks an expired link instead of pretending it still
  works. Copying bytes to object storage is the obvious next step.
- **The quote is a range.** Text tokenisation and reasoning are only final at
  completion, so the headline number is an estimate and the hold covers the
  maximum.
- **No cancel.** Pixelforge has no cancel endpoint; an abandoned generation
  resolves on its own and its hold is released by the poller or reaper.
- **Polling fallback is deliberate.** Reverb is used when available; a 10 s
  reload keeps history correct when the socket is down.

See [docs/deploy.md](docs/deploy.md) for the deployment checklist.
