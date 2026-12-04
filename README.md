# Smart Campaign Composer

**Language:** English · [Türkçe](README.tr.md)

A marketer writes a campaign brief; Claude derives the audience rule and the SMS and email texts for the selected
channels; the marketer edits and approves them; messages go through a queue to a mock provider; delivery status and
campaign performance are tracked on a dashboard. No message reaches real people: users are fake and sending is mocked.

**Status:** the MVP works end to end. These parts are done:
- the infrastructure (M0)
- the data model with seed data (M1)
- the segment engine (M2)
- segment generation from a brief with the LLM layer (M3)
- the first screens (M4: login, campaign list, brief and audience steps)
- SMS and email content generation with streaming, personalization checks and the email template (M5, backend)
- the content and review screens (M6: wizard steps 3 and 4)
- the mock SMS and email provider with its inbox, and the application's provider adapter (M7)
- approval, scheduling with quiet hours, queued and rate-limited sending with retries, and cancelling (M8)
- readiness and Prometheus metrics, the Prometheus server and the sending dashboard (M9)

The features planned after the MVP (multiple sends, click tracking and others) are listed under
[Not implemented yet](#not-implemented-yet).

## Requirements

- Docker with Docker Compose 2.23 or newer, which `configs` with inline content need (verified with Docker Engine 29.9
  and Compose 5.7)
- Free ports `8080`, `8081`, `5173` and `9090`
- `make` is optional: every target below has a plain `docker compose` equivalent

## Setup and run

```sh
docker compose up --build
```

The first start builds the PHP image, installs the Composer and npm dependencies, creates `backend/.env` from
`backend/.env.example` with a new application key, runs the migrations and seeds the demo data. Later starts skip
whatever is already in place; the seed runs only while there are no customers.

| URL | What it is |
|---|---|
| http://localhost:5173 | Marketer screens (Turkish) |
| http://localhost:5173/dashboard | Sending dashboard (login required) |
| http://localhost:8080/health | Backend health check: the process answers |
| http://localhost:8080/health/ready | Readiness: 200 when the database and Redis answer, otherwise 503; also reports the workers and the scheduler |
| http://localhost:8080/metrics | Prometheus metrics (bearer token, see below) |
| http://localhost:9090 | Prometheus, reading `/metrics` every 5 seconds |
| http://localhost:8080/horizon | Horizon queue dashboard (login required) |
| http://localhost:8081 | Mock provider inbox: every SMS and email it accepted (no login; it is a local fake service) |

**Demo login:** `marketer@example.com` / `password` (set by `DEMO_USER_EMAIL` and `DEMO_USER_PASSWORD` in `backend/.env`).

### Metrics token

`/metrics` answers only requests with `Authorization: Bearer <METRICS_TOKEN>` (D-61, D-85). The app and Prometheus get
the token from the same compose variable; its default is `local-metrics-token`:

```sh
curl -H "Authorization: Bearer local-metrics-token" http://localhost:8080/metrics
```

To change it, set `METRICS_TOKEN` in the shell or in a `.env` file next to `compose.yaml`, then run
`docker compose up -d app prometheus`.

### Claude or the fake LLM

By default the backend uses a fake LLM (`LLM_DRIVER=fake`), so everything runs without an API key. The fake builds a
rule from simple patterns in the brief (city names, "kadın" / "erkek", "sepet", "son N gün", age ranges, category words), reads an offer such as "%15" or "3 al 2 öde" and says so in
the assumptions. It writes SMS and email texts from a template, using a discount such as "%30" from the brief. It
streams its answer in small pieces, with a pause between them set by `LLM_FAKE_STREAM_DELAY_MS`.

To use Claude, set these in `backend/.env`:

```env
LLM_DRIVER=anthropic
ANTHROPIC_API_KEY=sk-ant-...
```

The model is `claude-sonnet-5-5` (`ANTHROPIC_MODEL`), effort `medium` (`ANTHROPIC_EFFORT`). The Claude path is covered
by tests with the HTTP layer mocked, and was run once against the live API on 2026-12-02: a brief became a valid
rule on the first try (about 4,100 input and 600 output tokens, 10 s); the SMS passed after one repair attempt
because it was too long for 3 recipients, and the email passed at once. That run also showed Claude attaching a
suffix to a placeholder, which is now rejected (D-80). API usage is billed separately from a Claude.ai subscription
and comes from the Claude Console.

### The mock provider

SMS and email go to a fake provider service, never to real people (D-02, D-83). It simulates a real provider's failures
(rate limits, 5xx, timeouts, invalid recipients) at small rates. Set `MOCK_PROVIDER_FAILURES=off` in `backend/.env`
for a demo without failures. Its simulated latency is set by `MOCK_PROVIDER_LATENCY_MS` (default `30-200`).

Outcomes can be scripted for one recipient, to show how a failure is handled, for example a rate limit and then success:

```sh
curl -X POST http://localhost:8081/mock/scenarios -H "Content-Type: application/json" \
  -d '{"to": "+905551112233", "outcomes": ["rate_limited", "accepted"]}'
```

The outcomes are:
- `accepted`, `invalid_recipient`, `rate_limited`, `unavailable`
- `server_error_before_store`, `server_error_after_store`
- `timeout_before_store`, `timeout_after_store`

`DELETE /mock/scenarios` clears them.

### Sending rate

Each channel sends at most `DELIVERY_RATE_PER_SECOND` messages per second (default 50, so 100 in total; at most 100
per channel), shared by every campaign (D-12, D-84). Sends are spaced evenly, so no second ever carries more. Set it in
`backend/.env` and restart `horizon` and `scheduler`.

## Demo walkthrough

Verified on a fresh clone with the fake LLM:

1. Run `docker compose up --build` and wait until http://localhost:8080/health/ready answers `"status":"ready"`.
2. Open http://localhost:5173 and log in with the demo user.
3. "Yeni kampanya": write a brief, for example *Son 30 günde sepetine ürün ekleyip alışveriş yapmayan İstanbul'daki
   kullanıcılara %30 indirim hatırlatması gönder. Samimi ama kısa olsun.* Select SMS and Email, then
   "Kaydet ve kitleyi oluştur".
4. Step 2 shows the rule in Turkish sentences, the assumptions and the audience per channel. Click "İçeriğe geç".
5. Step 3 writes the SMS and the email while you watch and checks every recipient against the limits. Edit if you
   like, then "Kontrole geç".
6. Step 4: keep "Hemen gönder", click "Onayla ve zamanla" and confirm. The sending card updates every second.
   Between 22:00 and 09:00 Turkey time the plan moves the start to 09:00; to send at once, set both quiet-hour fields
   to the same time.
7. "Gönderim paneli" shows the speed per channel, the system state and the campaign. Some messages are retried or
   fail on purpose: the mock provider simulates errors at small rates.
8. http://localhost:8081 lists the messages the provider accepted.
9. http://localhost:9090 is Prometheus; try `scc_deliveries` or `rate(scc_provider_requests_total[1m])`.

To show a specific failure, queue it for a phone number before approving (see [The mock provider](#the-mock-provider));
for a demo without errors set `MOCK_PROVIDER_FAILURES=off` in `backend/.env` and restart `mock-provider`.

## Commands

| make | Without make | What it does |
|---|---|---|
| `make up` | `docker compose up --build` | Starts the whole system |
| `make down` | `docker compose down` | Stops it |
| `make fresh` | `docker compose down -v` then `docker compose up --build` | Deletes the data volumes and starts from a clean state |
| `make test` | the two commands below | Runs all tests |
| `make test-backend` | `docker compose run --rm app php artisan test` | Backend tests (PHPUnit, on a separate PostgreSQL test database) |
| `make test-frontend` | `docker compose run --rm frontend npm run test:unit -- --run` | Frontend unit tests (Vitest) |

Tests need no API key and send no messages.

## Seed data

Every machine gets the same fake data, generated from a fixed random seed:

| Data | Amount |
|---|---|
| Customers | 5,000 (`SEED_CUSTOMERS`): Turkish names, about 5% deliberately long; gender (female / male); `@example.com` emails; SMS and email consent flags; a phone usage profile for most customers |
| Products | 184 in 7 categories, with Turkish names and TRY prices. Images are webp files on an external CDN (DummyJSON) |
| Behavior | About 120 days of product views and cart additions, plus orders with items. Each customer has a persona: random browsing, window shopper, several products left in the cart, cart partly or fully bought, the same product carted again and again, loyal buyer, quiet for 60 days, one-category shopper, expensive product left in the cart |

To change the amount, set `SEED_CUSTOMERS` in `backend/.env` and run `make fresh`. With 5,000 customers the seed
writes about 77,000 behavior events and 7,200 orders in about 30 seconds. The seed runs in one transaction: if it
stops halfway, nothing is left behind and the next start seeds again. Product images need internet access; without it
the images are not shown and everything else still works.

To reload only the data while the stack is running (this deletes all campaigns and the mock provider's inbox):

```sh
docker compose run --rm --no-deps app sh -c "php artisan db:wipe --database=provider --force && php artisan migrate:fresh --seed --force"
```

## Architecture overview

```
browser ──▶ frontend (Vite, :5173) ──proxy /api, /sanctum, /health──▶ nginx (:8080) ──▶ app (Laravel, php-fpm)
                                                                                          │
                                         horizon (queue workers) ◀── redis ◀──────────────┤
                                         scheduler ───────────────────────────────────────┤
                                                                                          ▼
                                                                                 postgres (scc)

app / horizon ──HTTP──▶ nginx (:8081) ──▶ mock-provider (same code, own process) ──▶ postgres (scc_provider)
browser ──▶ http://localhost:8081 (provider inbox)
prometheus (:9090) ──every 5 s, bearer token──▶ nginx (:8080) /metrics
```

How a campaign is sent (D-84):

```
approve ──one transaction──▶ campaign_recipients + one deliveries row per message (with its send time)
scheduler, every second ──▶ due rows ──▶ redis queues `sms` / `email` (at most one second of the rate waiting)
horizon worker ──▶ ask the provider first if the last attempt was uncertain
               ──▶ cancelled? consent? limit? ──▶ send slot (even spacing) ──▶ quiet hours? ──▶ claim ──▶ provider
               ──▶ sent / failed / retry_wait (next time outside quiet hours) / cancelled
```

The dashboard polls `GET /api/dashboard` every second; Prometheus reads `/metrics` (D-14, D-85).

| Service | Role |
|---|---|
| `postgres` | PostgreSQL 18: application database `scc`, test database `scc_test` and the mock provider's database `scc_provider` |
| `redis` | Redis 8.10: queues and cache |
| `init` | One-shot setup: dependencies, `.env`, databases, migrations, seed. The services below wait for it |
| `app` | Laravel 13 API on PHP 8.5 (php-fpm) |
| `mock-provider` | Fake SMS and email provider: the same code with only the provider's routes, its own php-fpm pool and database (D-83) |
| `nginx` | Serves the API on port 8080 and the mock provider on port 8081 |
| `horizon` | Laravel Horizon queue workers; the `sms` and `email` queues send messages |
| `scheduler` | Laravel scheduler; queues due messages every second |
| `frontend` | Vue 3 + TypeScript dev server on port 5173 |
| `prometheus` | Prometheus 3.16 on port 9090; reads the application's `/metrics` every 5 seconds (D-57) |

| Directory | Contents |
|---|---|
| `backend/` | Laravel API |
| `frontend/` | Vue application |
| `docker/` | PHP image, init script, nginx config, PostgreSQL init script, frontend entrypoint |

The frontend proxies API calls, so the browser sees the frontend and the API on one origin. Login uses Laravel
Sanctum's SPA mode with a session cookie (D-61).

## Current features

- The whole stack starts with one command; the `init` service prepares dependencies, configuration, migrations and seed data.
- Backend health check at `/health`.
- Session login with CSRF protection: `POST /api/login`, `POST /api/logout`, `GET /api/me`. Every other API endpoint
  requires login. Login attempts are limited to 5 per minute.
- API errors for login, unauthenticated requests and rate limiting are returned as a code plus parameters, for example
  `{"error": {"code": "invalid_credentials", "params": {}}}`.
- Horizon runs and its dashboard is only available to logged-in users.
- Data model for customers, products, behavior events (product views, cart additions), orders with items and phone
  usage profiles, with the seed data described above.
- Segment engine: rules are JSON trees of groups (`all`, `any`, `none`) with `attribute`, `event` and `sequence`
  conditions (D-67). A rule is checked against a JSON Schema and the field catalog, then turned into a parameter-bound
  database query; rule text is never run as SQL.
  - `GET /api/catalog`: fields, operators, events, filters, limits, the 81 provinces and the product categories.
  - `POST /api/segments/preview` with `{"rule": ...}`: the normalized rule and the audience size (`total`, `sms`,
    `email`), or a 422 error listing each problem with its path and code.
- Campaigns and segment generation:
  - `POST /api/campaigns` with `brief` and `channels` (`sms`, `email` or both) creates a draft.
  - `POST /api/campaigns/{id}/segment/generate` turns the brief into a rule with the LLM. The answer must match the
    rule's JSON Schema (structured outputs) and goes through the same validation as an edited rule; if it fails, the
    LLM gets the problems back and tries once more. The response has the rule, the assumptions (in Turkish) and the audience.
    With a changed `brief` in the body, the rule is read from it and the brief is stored only together with that rule
    (D-87); content saved before the change is marked with `brief_changed`.
  - `PUT /api/campaigns/{id}/segment` stores a manually edited rule and clears Claude's assumptions (D-87); `GET /api/campaigns/{id}` returns the campaign;
    `GET /api/campaigns` lists campaigns, newest first, 20 per page.
  - Every LLM call is logged in `llm_calls` with tokens, latency and validation errors.
- Campaign links (D-79): texts contain `{{link}}`, which the backend fills for each recipient. Claude proposes the
  link target with the rule:
  - `product`: the product the recipient left in the cart, or else viewed, without buying it
  - `cart`, `category` or `home`
  - `custom`: an address the marketer enters, which must be on the shop's host or `CAMPAIGN_LINK_HOSTS`

  `PUT /api/campaigns/{id}/link` changes the target. Links point to the fake shop at `SHOP_URL`.
- Campaign offer (D-92): Claude also reads the offer on the products from the brief: none, a percentage off (1-90) or
  "buy X, pay for Y" (X up to 10). `PUT /api/campaigns/{id}/offer` changes it until approval. The email's product cards
  show it: the old price struck through and the discounted price with a "%N" badge, or a diagonal "3 AL 2 ÖDE" ribbon.
- Content generation (D-80, D-81):
  - `POST /api/campaigns/{id}/contents/{sms|email}/generate` writes the channel's texts with the LLM and streams them
    as Server-Sent Events: `attempt`, `delta` pieces, then `done` or `error`.
  - SMS content is one text. Email content is subject, preheader, headline, 1–3 paragraphs and button text; the backend
    builds the HTML from its template.
  - Texts may use `{{first_name}}`, `{{last_name}}`, `{{city}}` and, in SMS, `{{link}}`. HTML, URLs, unknown
    placeholders and suffixes attached to a placeholder (such as `{{city}}'deki`) are rejected.
  - The SMS text (160) and the email subject (80) are checked for every recipient after personalization, for example:
    8 recipients over the limit, longest 167 characters, shorten by 7. A failing answer goes back to the LLM once.
  - `PUT /api/campaigns/{id}/contents/{channel}` stores edited texts after the same checks.
  - `POST .../contents/{channel}/preview` renders unsaved texts for a sample recipient (the longest name by default)
    and checks every recipient. It also returns the longest personalized length of the SMS text and the email subject.
  - `GET .../contents/email/preview` returns the stored email as HTML. It is meant for the app's own pages: the session
    only counts for requests coming from the frontend.
  - A campaign becomes `content_ready` when every selected channel has content.
- Marketer screens in Turkish (Vue 3 with Element Plus), usable on phones from 360 px width and on desktops (D-78):
  - Layout (D-88): from 1024 px a step has a main column and a side panel that stays in view (the audience size in
    step 2, the approval or the sending status in step 4). Each step's buttons sit in a bar at the bottom of the
    screen, with the way on as the large main button. Below 1024 px the panel follows the main column.
  - Theme (D-89): one orange accent (`#f27a1a`) for main buttons, the selected channel, the active tab and key
    numbers, on a light grey page with white cards; statuses are pills. It is set in `frontend/src/assets/theme.css`.
  - Login, and a campaign list with name, channels, status and creation date (a table on desktops, cards on phones).
  - Step 1: brief, optional name and channels. Saving creates the campaign and starts rule generation.
  - Step 2: the rule as plain Turkish sentences, the LLM's assumptions, a tag when the fake LLM wrote it, and the
    audience size with a ring per selected channel showing the share that allows it. LLM errors are shown with a retry or a way to build the rule by hand.
  - Rule editor: groups up to 3 levels and the catalog's conditions. 400 ms after each change the backend checks the
    rule and counts the audience; its problems are shown next to the condition they belong to, and saving waits until
    the rule is valid. While editing, the live count stays in the side panel and the save buttons at the bottom of the screen.
    Regenerating a hand-edited rule asks for confirmation first. "İçeriğe geç" opens step 3.
    The assumptions are shown under the rule; the audience size is in the side panel.
  - "Kuralı düzenle" also makes the brief editable (D-87). Saving a changed brief has Claude read a new rule,
    assumptions and link from it, after a confirmation when hand edits would be lost; saving only a changed rule stores
    the rule and explains that Claude's assumptions were removed. Content written before a brief change shows a warning
    in step 3 until it is regenerated or edited and saved.
  - Step 3, content (D-82, D-88):
    - Each channel has its own tab, marked as saved, unsaved or missing; the link target is a row above the tabs. A
      hidden tab keeps its edits and a running generation.
    - Coming from step 2, the missing channels are generated in parallel and the text appears as Claude writes it:
      SMS in a phone bubble, email as its fields. While Claude writes, only the writing is shown; the editor, its
      preview, the link row and the step bar appear together once the first check of the written text is back.
    - If both attempts fail, Claude's last answer is loaded into the editor with its problems marked.
    - The SMS text and the email fields can be edited, with buttons that insert placeholders at the cursor. 400 ms
      after each change the backend checks every recipient. The editor shows the sample recipient's message, the
      template length and the longest personalized length against the limit (160 or 80). Problems appear next to
      their field.
    - The email is previewed with the backend's HTML; on a phone, form and preview are two tabs.
    - The email shows the products the recipient left in the cart (D-23): the latest three with image, name and price,
      each opening its product page, and a "+N ürün daha" card for the rest. Approval fixes up to ten per recipient.
    - Saving is per channel and only possible when the check passes. Regenerating edited text asks first.
    - The link target (product page, cart, category page, home page or a custom address) is chosen here; saving it
      checks every channel again.
    - With email, an "İndirim" row under the link sets the offer the product cards show (D-92); saving it renders the
      preview again.
  - Step 4, review and approval (D-82, D-84):
    - A summary of the campaign, audience, link, offer and rule, and a final check of each channel's saved content against
      every recipient with the sample message.
    - The send settings: now or at a date and time, and the quiet hours (default 22:00–09:00, Turkey time). The plan
      shows when sending starts and whether quiet hours moved it.
    - "Onayla ve zamanla" asks for confirmation and is enabled when every channel's check passed. If approval is
      blocked, the problems are listed with their fields.
    - After approval the page shows the sending card, updated every second: progress, a ring and counts per channel,
      start and last send time, and "Gönderimi iptal et". The audience and content steps open read-only.
  - The step bar opens the steps the campaign's status allows. The list opens a campaign at its review step when its
    content is ready or it is approved, otherwise at its audience.
  - "Gönderim paneli" (sending dashboard, D-85), in the header next to "Kampanyalar", refreshed every second:
    - SMS and email: messages sent per second against the limit, all messages by status, and a ring of the results
      with the share of settled messages that were sent.
    - The system state: database, Redis, Horizon, the scheduler's last run and the workers per queue.
    - The latest approved campaigns: a ring of the results, counts per channel, start and end time, why messages were not sent,
      and a link to the campaign at the card's bottom left. Failed counts are red; the red "Gönderilemeyenler" box
      opens who did not get the campaign: name, address, channel, reason, attempts and time, 20 per page (D-90).
    - "Başarısızları yeniden dene" asks for confirmation and retries messages that ran out of attempts. The same button
      is on the campaign's sending card.
    - A note says that clicks, conversion and revenue are not tracked yet.
- Mock SMS and email provider (D-83), a separate service at http://localhost:8081:
  - `POST /v1/sms` and `POST /v1/email` require an `Idempotency-Key`. A repeated key returns the first answer and
    sends nothing again, also when a failure is simulated for that recipient.
  - `GET /v1/messages/{key}` says whether a message was accepted.
  - Simulated failures and scripted scenarios, as described above.
  - The inbox page lists accepted messages by channel and campaign and shows emails as they would arrive. Each
    message shows the campaign's and the recipient's name, which the application sends in its metadata, and the address.
- Provider adapter in the application:
  - Reads each answer as sent, rejected, rate limited, not sent or uncertain. A 500 or a timeout is uncertain,
    because the provider may already have the message.
  - After an uncertain attempt, the next one asks the provider before sending again, so a message is never sent twice.
- Approval, scheduling and sending (D-84):
  - `POST /api/campaigns/{id}/plan` returns when sending would start with the given settings (`mode` `immediate` or
    `scheduled`, `starts_at`, `quiet_start`, `quiet_end`), and whether quiet hours moved it. Nothing is stored.
  - `POST /api/campaigns/{id}/approve` with the same settings runs in one transaction:
    - It checks the content against every recipient once more; a text over its limit blocks approval with
      `approval_blocked`.
    - It fixes the recipients and their products, creates one message per recipient and channel, and locks the
      campaign.
    - Approving again changes nothing.
  - After approval, the rule, content and link endpoints answer `campaign_locked`.
  - `POST /api/campaigns/{id}/cancel` cancels the messages not yet handed to the provider. Nothing of a cancelled
    campaign is sent again; a message whose last attempt was uncertain is first looked up at the provider and closed
    as sent or cancelled.
  - `GET /api/campaigns/{id}/deliveries/summary` returns message counts by status, per channel and in total.
  - `GET /api/campaigns/{id}/deliveries/not-sent?channel=&page=` lists the messages that failed or were skipped, with
    the recipient and the reason code (D-90).
  - Every second the scheduler moves due messages to the `sms` and `email` queues. Horizon's workers send them:
    - After an uncertain attempt the provider is asked first; a message it already has counts as sent.
    - Consent and the limit are checked again right before sending; a message without consent is skipped, and one
      now over its limit fails, never shortened.
    - The rate is spaced evenly per channel.
    - 429 waits for `Retry-After`. Other failures are retried after about 5 s, 20 s, 1 min, 3 min and 10 min, with
      at most 5 attempts.
    - Retries and late jobs respect the campaign's quiet hours and wait for their end.
  - A measured run on the development stack sent 707 messages in about 20 seconds. No second exceeded the limit, and
    the provider received every message exactly once.
  - A run with 5,000 customers approved 7,007 messages in 2.2 seconds and sent them in 170 seconds, limited by the
    mock provider. No channel went above 38 messages in a second, at most about 100 messages waited in the queues,
    the provider received each message once, and the dashboard and `/metrics` answered in under 0.4 seconds while
    sending.
- Monitoring (D-85):
  - `/health/ready` and `/metrics` as described above. Metrics include provider requests by outcome and their
    duration, messages by channel and status, due messages waiting to be queued, queue lengths and workers, the
    scheduler's last run, campaigns by status and LLM calls with tokens. Names start with `scc_`.
  - Prometheus reads them every 5 seconds; for example `rate(scc_provider_requests_total[1m])` in its UI shows the
    sending speed per channel and outcome.
  - `GET /api/dashboard`, polled every second by the sending dashboard: sending speed per channel against the limit,
    messages by status, the system state and the latest 20 approved campaigns with their counts and the reasons
    messages were not sent.
  - `POST /api/campaigns/{id}/retry-failed` gives messages that ran out of attempts a new round, outside quiet hours;
    an uncertain one is asked about first. Permanent failures (invalid recipient, text over its limit, no consent)
    are not retried.
- Tests: 200 backend tests and 120 frontend tests.

## Not implemented yet

- Known limit: on Docker Desktop for Windows the mock provider takes about 60 messages per second in total (measured),
  less than the default sending limit of 50 per second per channel. Sending is then limited by the provider: we
  measured about 15–30 per second per channel, depending on the load of the machine. This is accepted as a limit of
  the development environment (D-83)
- Clicks, conversion and revenue on the dashboard: they need click tracking (P4, D-47)
- Grafana: not planned; Prometheus's own UI is used (D-57)
- Everything planned after the MVP: multiple sends, the planner with its demo time acceleration (D-34), product
  blocks, skipping purchasers, click tracking, the behavior simulator (P1–P6)
- `make` is not available on Windows by default; use the commands in the "Without make" column there

The full plan is in [DECISIONS.md](DECISIONS.md) (D-50).

## Documents

| File | Contents |
|---|---|
| [DECISIONS.md](DECISIONS.md) | Decisions and their rationale |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Shared rules and git workflow |
| [CLAUDE.md](CLAUDE.md) | Instructions for the AI assistant |
