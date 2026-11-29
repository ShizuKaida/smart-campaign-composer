<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * Run by the `init` compose service on every start; seeds only a fresh database (D-17).
 */
class SeedIfEmpty extends Command
{
    protected $signature = 'app:seed-if-empty';

    protected $description = 'Seed the database unless it has already been seeded';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->components->info('Database already seeded; skipping.');

            return self::SUCCESS;
        }

        return $this->call('db:seed', ['--force' => true]);
    }
}
