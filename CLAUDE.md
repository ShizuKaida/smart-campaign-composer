# CLAUDE.md

Instructions for Claude Code working in this repository. The team's shared rules are imported below;
this file only adds instructions specific to the AI assistant.

@CONTRIBUTING.md

## Project

Smart Campaign Composer: a marketer writes a campaign brief → Claude derives the audience rule and the SMS/email
texts for the selected channels → the marketer edits and approves → messages are sent through a queue to a mock
provider → delivery status and campaign performance are tracked on a dashboard. This is a technical case; the
delivery target is around 2026-12-05.

Before starting a change, read the related decisions in `DECISIONS.md` (rule 1).

## Way of working

- Reply in the language the developer writes in. Code, commits and documents follow the Language section of `CONTRIBUTING.md`.
- Before a significant technical choice, explain the need, the alternatives and the impact, and wait for approval (rule 2).
  Record approved decisions in `DECISIONS.md`. Keep unapproved ones in its open topics list; never write them as final.
- Put only commands that actually work and features that exist into `README.md`; state missing pieces explicitly.
- `README` and `DECISIONS` exist in English (`.md`) and Turkish (`.tr.md`). Update both in the same change and keep them saying the same thing.
- Stay within the active module's scope. The development order is in `DECISIONS.md` (D-50).

## Git: strict rule

- **Never run a git write operation without asking first:** commit, push, merge, rebase, creating or deleting
  branches, tags, creating a remote. Ask separately for each operation; an earlier approval does not cover the next one.
- Read-only operations (`git status`, `git diff`, `git log`) are fine.
- Branch model, remote and commit format: see `CONTRIBUTING.md`.

## Environment

- PHP, Composer and artisan commands run inside Docker containers, not on the host.
- Some developer machines (Windows) have no `make`; Makefile targets wrap plain `docker compose` commands.
- Tests use the fake LLM. Tests never call the real Anthropic API or a real message provider (D-03, D-38).
- Start, stop and test commands are in the Commands section of `README.md`. Run one-off backend commands with
  `docker compose run --rm app <command>` and frontend commands with `docker compose run --rm frontend <command>`.
- Format before committing: `docker compose run --rm app vendor/bin/pint` and `docker compose run --rm frontend npm run format`.
- `backend/vendor` and `frontend/node_modules` live in Docker volumes, not on the host.
- When calling the API with curl from Git Bash on Windows, send bodies with Turkish characters from a UTF-8 file
  (`--data-binary @body.json`); inline `-d` arguments are not sent as UTF-8 and the JSON arrives unreadable.
- The Laravel skeleton ships `backend/CLAUDE.md` and `backend/AGENTS.md` (Laravel Boost setup that installs PHP on the
  host); they were removed because everything runs in Docker (D-17). Do not re-add them.

## Invariants

Do not break these. Details and rationale are in the referenced decisions.

- LLM output is never executed as SQL. A segment rule is validated against the catalog and compiled into the Query Builder (D-04, D-29).
- Channel consent is not part of the segment rule; it is re-checked right before the provider call (rule 5, D-29).
- Character limits apply to the final personalized text; text is never truncated or altered (rule 5, D-07, D-41).
- Preview, approval check and sending use the same personalization code (D-31).
- The schema given to Claude and the backend's structural validation come from the same JSON Schema file (D-39).
- Claude does not write HTML or invent links; email HTML is built from a backend template (D-32).
- Rendered message text is not stored in the application database. The recipient list and product selection are fixed at approval in `campaign_recipients`; names are read at send time (D-41).
- Prompts to Claude are in English and ask for Turkish output (D-55).
- The backend returns user-facing errors as a code plus parameters, never as display text (D-56).
- Duplicate sends are prevented by four layers; retries run through the scheduling table (D-18, D-42, D-43).
- LLMs and message providers sit behind adapter interfaces; the mock provider does not use the application's other modules (rule 3, D-44).
