<?php

namespace App\Console\Commands;

use App\Models\Customer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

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

        // All or nothing: a seed interrupted halfway, for example after the customers but before their behavior,
        // leaves no customers behind, so the next start seeds again instead of skipping an incomplete database.
        return DB::transaction(function () {
            $code = $this->call('db:seed', ['--force' => true]);

            if ($code !== self::SUCCESS) {
                throw new RuntimeException("Seeding failed with exit code {$code}.");
            }

            return $code;
        });
    }
}
