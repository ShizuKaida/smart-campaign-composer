# Smart Campaign Composer

**Language:** English · [Türkçe](README.tr.md)

A marketer writes a campaign brief; Claude derives the audience rule and the SMS and email texts for the selected
channels; the marketer edits and approves them; messages go through a queue to a mock provider; delivery status and
campaign performance are tracked on a dashboard. No message reaches real people: users are fake and sending is mocked.

**Status:** the MVP works end to end. The features planned after it are listed under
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
| http://localhost:8080/metrics | Prometheus metrics (bearer token, see [Configuration](#configuration)) |
| http://localhost:9090 | Prometheus, reading `/metrics` every 5 seconds |
| http://localhost:8080/horizon | Horizon queue dashboard (login required) |
| http://localhost:8081 | Mock provider inbox: every SMS and email it accepted (no login; it is a local fake service) |

**Demo login:** `marketer@example.com` / `password` (set by `DEMO_USER_EMAIL` and `DEMO_USER_PASSWORD` in `backend/.env`).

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

## Configuration

Everything works with the defaults. Variables are set in `backend/.env` unless noted.

| Variable | Default | What it does |
|---|---|---|
| `LLM_DRIVER` | `fake` | `fake` runs without an API key; `anthropic` calls Claude (also set `ANTHROPIC_API_KEY`) |
| `ANTHROPIC_MODEL`, `ANTHROPIC_EFFORT` | `claude-sonnet-5-5`, `medium` | The Claude model and effort |
| `LLM_FAKE_STREAM_DELAY_MS` | `15` | Pause between the fake LLM's streamed pieces |
| `MOCK_PROVIDER_FAILURES` | `on` | `off` turns off the simulated failures; restart `mock-provider` |
| `MOCK_PROVIDER_LATENCY_MS` | `30-200` | The mock provider's simulated latency |
| `DELIVERY_RATE_PER_SECOND` | `50` | Messages per second per channel (at most 100), shared by every campaign; restart `horizon` and `scheduler` |
| `SEED_CUSTOMERS` | `5000` | Number of seeded customers; run `make fresh` |
| `METRICS_TOKEN` | `local-metrics-token` | Bearer token for `/metrics`. Set it in the shell or in a `.env` next to `compose.yaml`, then run `docker compose up -d app prometheus` |

```sh
curl -H "Authorization: Bearer local-metrics-token" http://localhost:8080/metrics
```

The fake LLM builds a rule from simple patterns in the brief (city names, "kadın" / "erkek", "sepet", "son N gün", age
ranges, category words), reads an offer such as "%15" or "3 al 2 öde", and writes the texts from a template. The Claude
path is covered by tests with the HTTP layer mocked and was checked once against the live API. API usage is billed
separately from a Claude.ai subscription.

**Scripted provider failures:** to show how a failure is handled, queue outcomes for one recipient before approving:

```sh
curl -X POST http://localhost:8081/mock/scenarios -H "Content-Type: application/json" \
  -d '{"to": "+905551112233", "outcomes": ["rate_limited", "accepted"]}'
```

The outcomes are `accepted`, `invalid_recipient`, `rate_limited`, `unavailable`, `server_error_before_store`,
`server_error_after_store`, `timeout_before_store` and `timeout_after_store`. `DELETE /mock/scenarios` clears them.

## Seed data

Every machine gets the same fake data, generated from a fixed random seed: 5,000 customers with Turkish names (about
5% deliberately long), consent flags and phone usage profiles; 184 products in 7 categories with TRY prices; and
about 120 days of product views, cart additions and orders, shaped by customer personas (window shopper, cart
abandoner, loyal buyer, quiet for 60 days and others). The seed takes about 30 seconds and runs in one transaction.
Product images come from an external CDN (DummyJSON); without internet they are not shown and everything else works.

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

The code is in `backend/` (Laravel API), `frontend/` (Vue application) and `docker/` (images, init script, nginx and
PostgreSQL configuration). The frontend proxies API calls, so the browser sees one origin; login uses Laravel
Sanctum's SPA mode with a session cookie (D-61).

## Current features

- **Segment engine:** a rule is a JSON tree of groups (`all`, `any`, `none`) with attribute, event and sequence
  conditions (D-67). It is checked against a JSON Schema and the field catalog and compiled into a parameter-bound
  query; LLM output is never run as SQL.
- **Rule from the brief:** Claude turns the brief into a rule with Turkish assumptions, a link target and an offer
  (percentage off or "buy X, pay for Y"). The answer is validated like a hand-edited rule; on failure Claude gets the
  problems back once. Every LLM call is logged with tokens and latency.
- **Content:** SMS and email texts are streamed as Claude writes them. Texts may use `{{first_name}}`,
  `{{last_name}}`, `{{city}}` and `{{link}}`; HTML, URLs and unknown placeholders are rejected. The email HTML,
  including the recipient's cart products and the offer, is built from a backend template (D-32, D-80, D-81).
- **Limits per recipient:** the SMS (160) and email subject (80) are checked for every recipient after
  personalization, in preview, at approval and right before sending. Text is never shortened.
- **Marketer screens** in Turkish, from 360 px phones to desktops (D-78, D-88): campaign list, a four-step wizard
  (brief, audience with a live rule editor, content with live checks and preview, review and approval) and a sending
  dashboard.
- **Approval and sending** (D-84): approval fixes the recipients and their products in one transaction and locks the
  campaign. Sending starts now or at a set time, respects quiet hours (default 22:00–09:00 Turkey time), is spaced
  evenly to the per-channel rate, re-checks consent and limits, and retries with backoff. Campaigns can be cancelled
  and exhausted messages retried.
- **No duplicate sends:** the mock provider requires an `Idempotency-Key`, and after an uncertain attempt (5xx,
  timeout) the worker asks the provider before sending again (D-18, D-42, D-43).
- **Mock provider** (D-83): a separate service that simulates failures and shows an inbox of accepted messages.
- **Monitoring** (D-85): `/health/ready`, Prometheus metrics prefixed `scc_`, and a dashboard refreshed every second
  with speed per channel, message statuses, system state, and per-campaign results with the list of who was not reached.
- **Measured:** with 5,000 customers, 7,007 messages were approved in 2.2 seconds and sent in 170 seconds; no channel
  exceeded its rate and the provider received each message exactly once.
- **Tests:** 200 backend tests and 120 frontend tests.

<details>
<summary>API endpoints</summary>

All endpoints except login require a session. Errors are returned as a code plus parameters, for example
`{"error": {"code": "invalid_credentials", "params": {}}}`.

| Endpoint | Purpose |
|---|---|
| `POST /api/login`, `POST /api/logout`, `GET /api/me` | Session login with CSRF protection (5 attempts per minute) |
| `GET /api/catalog` | Fields, operators, events, limits, provinces and categories for rules |
| `POST /api/segments/preview` | Validates a rule and returns the audience size per channel |
| `GET`, `POST /api/campaigns`; `GET /api/campaigns/{id}` | List, create and read campaigns |
| `POST /api/campaigns/{id}/segment/generate` | Rule from the brief with the LLM |
| `PUT /api/campaigns/{id}/segment`, `/link`, `/offer` | Store an edited rule, link target or offer |
| `POST /api/campaigns/{id}/contents/{channel}/generate` | Writes the channel's texts, streamed as Server-Sent Events |
| `PUT /api/campaigns/{id}/contents/{channel}` | Stores edited texts after the checks |
| `POST /api/campaigns/{id}/contents/{channel}/preview` | Renders unsaved texts and checks every recipient |
| `GET /api/campaigns/{id}/contents/email/preview` | The stored email as HTML |
| `POST /api/campaigns/{id}/plan`, `/approve`, `/cancel`, `/retry-failed` | Plan, approve, cancel and retry sending |
| `GET /api/campaigns/{id}/deliveries/summary`, `/deliveries/not-sent` | Message counts and the messages that were not sent |
| `GET /api/dashboard` | Data for the sending dashboard |
| `POST /v1/sms`, `POST /v1/email`, `GET /v1/messages/{key}` | Mock provider (port 8081) |

</details>

## Not implemented yet

- Known limit: on Docker Desktop for Windows the mock provider takes about 60 messages per second in total (measured),
  less than the default sending limit of 50 per second per channel. Sending is then limited by the provider: we
  measured about 15–30 per second per channel, depending on the load of the machine. This is accepted as a limit of
  the development environment (D-83)
- Clicks, conversion and revenue on the dashboard: they need click tracking (P4, D-47)
- Grafana: not planned; Prometheus's own UI is used (D-57)
- Everything planned after the MVP: multiple sends, the planner with its demo time acceleration (D-34), product
  blocks, skipping purchasers, click tracking, the behavior simulator (P1–P6)

Bonus items from the case that were not done for lack of time:
- **A/B variants:** a campaign has one content per channel. Variants would need several contents per channel, a split
  of the recipients at approval (`campaign_recipients`) and results per variant on the dashboard.
- **Content in the recipient's language:** all content is Turkish (D-55) and customers have no language field. It
  would need that field and one content per language.
- **CI pipeline:** there is none; tests run locally with `make test`. Because they need no API key, the same commands
  could run in a CI service.

The full plan is in [DECISIONS.md](DECISIONS.md) (D-50).

## Documents

| File | Contents |
|---|---|
| [DECISIONS.md](DECISIONS.md) | Decisions and their rationale |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Shared rules and git workflow |
| [CLAUDE.md](CLAUDE.md) | Instructions for the AI assistant |
