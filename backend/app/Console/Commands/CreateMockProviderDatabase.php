<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Creates the mock provider's database when it is missing (D-83). A new data volume gets it from the PostgreSQL init
 * script; this covers volumes created before the mock provider existed. Run by the init service before migrating.
 */
class CreateMockProviderDatabase extends Command
{
    protected $signature = 'mock-provider:create-database';

    protected $description = "Create the mock provider's database if it does not exist";

    public function handle(): int
    {
        $name = (string) config('database.connections.provider.database');

        if (preg_match('/^[a-z_][a-z0-9_]*$/', $name) !== 1) {
            throw new RuntimeException("Unexpected provider database name: {$name}");
        }

        if (DB::selectOne('SELECT 1 AS found FROM pg_database WHERE datname = ?', [$name]) !== null) {
            return self::SUCCESS;
        }

        DB::statement("CREATE DATABASE \"{$name}\"");
        $this->components->info("Created the {$name} database.");

        return self::SUCCESS;
    }
}
