# Smart Campaign Composer

**Language:** English · [Türkçe](README.tr.md)

A marketer writes a campaign brief; Claude derives the audience rule and the SMS and email texts for the selected
channels; the marketer edits and approves them; messages go through a queue to a mock provider; delivery status and
campaign performance are tracked on a dashboard. No message reaches real people: users are fake and sending is mocked.

**Status:** in development. The infrastructure (M0), the data model with seed data (M1) and the segment engine (M2)
are done; the screens, the Claude integration and sending are not built yet (see [Not implemented yet](#not-implemented-yet)).

## Requirements

- Docker with Docker Compose v2 (verified with Docker Engine 29.9 and Compose 5.7)
- Free ports `8080` and `5173`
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
| http://localhost:5173 | Frontend; for now it shows whether the backend is up |
| http://localhost:8080/health | Backend health check |
| http://localhost:8080/horizon | Horizon queue dashboard (login required) |

**Demo login:** `marketer@example.com` / `password` (set by `DEMO_USER_EMAIL` and `DEMO_USER_PASSWORD` in `backend/.env`).
The login screen comes in M4; until then the login API is `POST /api/login`.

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
| Customers | 500 (`SEED_CUSTOMERS`): Turkish names, about 5% deliberately long; `@example.com` emails; SMS and email consent flags; a phone usage profile for most customers |
| Products | 65 in 7 categories, with Turkish names and TRY prices. Images are webp files on an external CDN (DummyJSON) |
| Behavior | About 120 days of product views and cart additions, plus orders with items; many carts are left without an order |

To change the amount, set `SEED_CUSTOMERS` in `backend/.env` and run `make fresh`. Product images need internet
access; without it the images are not shown and everything else still works.

## Architecture overview

```
browser ──▶ frontend (Vite, :5173) ──proxy /api, /sanctum, /health──▶ nginx (:8080) ──▶ app (Laravel, php-fpm)
                                                                                          │
                                         horizon (queue workers) ◀── redis ◀──────────────┤
                                         scheduler ───────────────────────────────────────┤
                                                                                          ▼
                                                                                       postgres
```

| Service | Role |
|---|---|
| `postgres` | PostgreSQL 18: application database `scc` and test database `scc_test` |
| `redis` | Redis 8.10: queues and cache |
| `init` | One-shot setup: dependencies, `.env`, migrations, seed. The services below wait for it |
| `app` | Laravel 13 API on PHP 8.5 (php-fpm) |
| `nginx` | Serves the API on port 8080 |
| `horizon` | Laravel Horizon queue workers |
| `scheduler` | Laravel scheduler |
| `frontend` | Vue 3 + TypeScript dev server on port 5173 |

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
- The frontend shows whether the backend is reachable.
- Data model for customers, products, behavior events (product views, cart additions), orders with items and phone
  usage profiles, with the seed data described above.
- Segment engine: rules are JSON trees of groups (`all`, `any`, `none`) with `attribute`, `event` and `sequence`
  conditions (D-67). A rule is checked against a JSON Schema and the field catalog, then turned into a parameter-bound
  database query; rule text is never run as SQL.
  - `GET /api/catalog`: fields, operators, events, filters, limits, the 81 provinces and the product categories.
  - `POST /api/segments/preview` with `{"rule": ...}`: the normalized rule and the audience size (`total`, `sms`,
    `email`), or a 422 error listing each problem with its path and code.
- Tests: 52 backend tests and 3 frontend tests.

## Not implemented yet

- Login screen and the campaign wizard screens (M4, M6)
- Claude integration and the fake LLM (M3, M5)
- Mock SMS and email provider (M7)
- Approval, scheduling, queued sending, rate limiting and retries (M8)
- Dashboard, `/health/ready`, `/metrics` and the Prometheus server (M9)
- Everything planned after the MVP: multiple sends, the planner, product blocks, skipping purchasers, click tracking,
  the behavior simulator (P1–P6)
- `make` is not available on Windows by default; use the commands in the "Without make" column there

The full plan is in [DECISIONS.md](DECISIONS.md) (D-50).

## Documents

| File | Contents |
|---|---|
| [DECISIONS.md](DECISIONS.md) | Decisions and their rationale |
| [CONTRIBUTING.md](CONTRIBUTING.md) | Shared rules and git workflow |
| [CLAUDE.md](CLAUDE.md) | Instructions for the AI assistant |
