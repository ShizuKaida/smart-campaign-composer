<?php

namespace App\Console\Commands;

use App\Models\Customer;
use Illuminate\Console\Command;

/**
 * Run by the `init` compose service on every start; seeds only a database without customers (D-17, D-64).
 */
class SeedIfEmpty extends Command
{
    protected $signature = 'app:seed-if-empty';

    protected $description = 'Seed the database unless it already has customers';

    public function handle(): int
    {
        if (Customer::query()->exists()) {
            $this->components->info('Database already seeded; skipping.');

            return self::SUCCESS;
        }

        return $this->call('db:seed', ['--force' => true]);
    }
}
