# Contributing

Shared rules for everyone working on this project, developers and AI assistants alike.
Decisions and their rationale live in [`DECISIONS.md`](DECISIONS.md) ([Türkçe](DECISIONS.tr.md)); setup and current
features live in `README.md` (Turkish: `README.tr.md`).

## Golden rules

### 1. Understand the current behavior before changing it.
Read the related code, tests and project decisions. Do not refactor or switch technologies in ways unrelated to the active task.

### 2. Evaluate significant changes first.
For new dependencies, data model changes, API contract changes and architectural changes, explain the need,
the alternatives and the impact. Record significant decisions in `DECISIONS.md`.

### 3. Keep responsibilities clear.
Controllers handle HTTP requests and responses; business rules live in services. LLMs and message providers are
used through separate adapters. Reuse the existing solution; do not build general-purpose infrastructure before
there is a need for it.

### 4. Keep shared business logic in one place.
Before writing a new function, check whether an existing service already does the same job. Centralize a business
rule used by more than one module in an appropriate service and use that service. Do not copy functions into other files.

### 5. Channel consent and content limits are protected.
Channel consent is re-checked right before the provider call. Character limits apply to the final personalized text:
SMS at most 160 characters, email subject at most 80 characters. Text is never silently truncated or altered.

### 6. Verify in a clean environment before delivery.
Before delivery, verify `docker compose up` and `make test` in a clean environment.

### 7. Every screen is easy to use on a phone too.
When a screen is built or changed, make its mobile view responsive in the same change and check it at 360 px width
and on a desktop screen: no horizontal page scrolling, no cut-off text or controls, controls large enough to tap, and
the main action easy to find. The goal is the highest usability: the marketer gets the task done without effort.

## Language

- **English:** code (identifiers, comments, test names), data model (tables, columns, enum values), segment rules and
  catalog keys, API fields, commit messages, branch names, prompts sent to Claude, `CONTRIBUTING.md` and `CLAUDE.md`.
- **English and Turkish:** `README.md` / `README.tr.md` and `DECISIONS.md` / `DECISIONS.tr.md`. Update both versions in the same change.
- **Turkish:** the marketer UI and the generated campaign content (SMS, email). Prompts explicitly ask Claude for Turkish output.
- **User-facing errors:** the backend returns a code and parameters, never display text; the UI turns them into
  Turkish text. UI texts are kept in a single file.

## Git workflow

- `main`: the final deliverable. It is merged from `develop` at the end.
- `develop`: the main development branch.
- Each module is developed on its own branch created from `develop` and merged back into `develop` when done.
  Branch name: `feature/<module>` (e.g. `feature/m2-segment`).
- The remote repository is private.

## Commit messages

[Conventional Commits](https://www.conventionalcommits.org/), in English: `<type>(<scope>): <summary>`

- `type`: `feat`, `fix`, `refactor`, `test`, `docs`, `chore`, `build`
- `scope`: the module, e.g. `segment`, `delivery`, `infra`
- Example: `feat(segment): add rule validator`

## Before finishing a module

- [ ] New behavior is covered by tests and `make test` passes.
- [ ] Tests run without a real API key, using the fake LLM; no code path can send messages to real people.
- [ ] Every new or changed screen was checked at 360 px width and on a desktop screen (rule 7).
- [ ] Significant decisions are recorded in `DECISIONS.md`; undecided topics stay in its open topics list.
- [ ] `README.md` describes only commands that actually work and features that exist; missing pieces are stated explicitly.
- [ ] The English and Turkish versions of `README` and `DECISIONS` say the same thing.

## Documents

| File | Contents |
|---|---|
| `README.md`, `README.tr.md` | Setup, short architecture overview, commands that actually work, current features and missing pieces |
| `DECISIONS.md`, `DECISIONS.tr.md` | Agreed decisions and their rationale; topics not decided yet |
| `CONTRIBUTING.md` | Shared rules and git workflow (this file) |
| `CLAUDE.md` | Instructions for the AI assistant; imports this file |

## Development environment

Everything runs in Docker; PHP, Composer or Node on the host are not required.
Start, stop and test commands are in the Commands section of `README.md`.

After switching git branches while the stack is running, restart the frontend dev server
(`docker compose restart frontend`): files that disappear for a moment during the switch can leave Vite running
without its config, and it then stops answering on port 5173.

Format code before committing:

```sh
docker compose run --rm app vendor/bin/pint
docker compose run --rm frontend npm run format
```
