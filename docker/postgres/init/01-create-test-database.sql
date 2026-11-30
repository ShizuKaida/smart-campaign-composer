-- Separate database for the backend test suite (D-16). Runs only when the data volume is created.
CREATE DATABASE scc_test OWNER scc;

-- The mock provider's own database (D-83). Existing volumes get it from `php artisan mock-provider:create-database`.
CREATE DATABASE scc_provider OWNER scc;
