<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeedIfEmptyTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_demo_user_on_an_empty_database(): void
    {
        $this->artisan('app:seed-if-empty')->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => config('demo.user.email')]);
    }

    public function test_it_does_not_seed_again_when_data_exists(): void
    {
        $this->artisan('app:seed-if-empty')->assertSuccessful();
        $this->artisan('app:seed-if-empty')->assertSuccessful();

        $this->assertSame(1, User::query()->count());
    }
}
