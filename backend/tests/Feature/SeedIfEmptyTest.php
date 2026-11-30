<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerEvent;
use App\Models\User;
use Database\Seeders\BehaviorSeeder;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class SeedIfEmptyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['demo.seed.customers' => 20]);
    }

    public function test_it_seeds_an_empty_database(): void
    {
        $this->artisan('app:seed-if-empty')->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => config('demo.user.email')]);
        $this->assertSame(20, Customer::query()->count());
    }

    public function test_it_does_not_seed_again_when_customers_exist(): void
    {
        $this->artisan('app:seed-if-empty')->assertSuccessful();
        $this->artisan('app:seed-if-empty')->assertSuccessful();

        $this->assertSame(1, User::query()->count());
        $this->assertSame(20, Customer::query()->count());
    }

    public function test_an_interrupted_seed_leaves_nothing_behind_and_runs_again_on_the_next_start(): void
    {
        $this->app->bind(BehaviorSeeder::class, fn () => new class extends BehaviorSeeder
        {
            public function run(): void
            {
                throw new RuntimeException('interrupted after the customers');
            }
        });

        try {
            $this->artisan('app:seed-if-empty')->run();
            $this->fail('The interruption was not reached.');
        } catch (RuntimeException $e) {
            $this->assertSame('interrupted after the customers', $e->getMessage());
        }

        $this->assertSame(0, Customer::query()->count());

        $this->app->bind(BehaviorSeeder::class, fn () => new BehaviorSeeder);
        $this->artisan('app:seed-if-empty')->assertSuccessful();

        $this->assertSame(20, Customer::query()->count());
        $this->assertGreaterThan(0, CustomerEvent::query()->count());
    }

    public function test_it_seeds_a_database_that_only_has_the_demo_user(): void
    {
        $this->seed(DemoUserSeeder::class);

        $this->artisan('app:seed-if-empty')->assertSuccessful();

        $this->assertSame(1, User::query()->count());
        $this->assertSame(20, Customer::query()->count());
    }
}
