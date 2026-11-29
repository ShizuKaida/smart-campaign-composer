.PHONY: up down fresh test test-backend test-frontend

up:
	docker compose up --build

down:
	docker compose down

# Removes all data volumes and starts again from a clean state.
fresh:
	docker compose down -v
	docker compose up --build

test: test-backend test-frontend

test-backend:
	docker compose run --rm app php artisan test

test-frontend:
	docker compose run --rm frontend npm run test:unit -- --run
