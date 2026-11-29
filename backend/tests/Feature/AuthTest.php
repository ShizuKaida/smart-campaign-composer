<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\MakesSpaRequests;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use MakesSpaRequests, RefreshDatabase;

    public function test_user_can_log_in_and_fetch_their_profile(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->login($user->email, 'secret-password')
            ->assertOk()
            ->assertExactJson(['data' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email]]);

        $this->assertAuthenticatedAs($user, 'web');

        $this->getJson('/api/me', $this->spaHeaders())
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_wrong_password_is_rejected_with_an_error_code(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->login($user->email, 'wrong-password')
            ->assertStatus(422)
            ->assertExactJson(['error' => ['code' => 'invalid_credentials', 'params' => []]]);

        $this->assertGuest('web');
    }

    public function test_api_requires_a_logged_in_user(): void
    {
        $this->getJson('/api/me', $this->spaHeaders())
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        // A page opened directly in the browser, such as the email preview, does not ask for JSON.
        $this->get('/api/me', $this->spaHeaders())
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_login_attempts_are_limited_to_five_per_minute(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->login($user->email, 'wrong-password')->assertStatus(422);
        }

        $this->login($user->email, 'secret-password')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_attempts')
            ->assertJsonStructure(['error' => ['params' => ['retry_after']]]);

        $this->assertGuest('web');
    }

    public function test_user_can_log_out(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web')
            ->postJson('/api/logout', [], $this->spaHeaders())
            ->assertNoContent();

        $this->assertGuest('web');
    }

    public function test_horizon_dashboard_requires_a_logged_in_user(): void
    {
        $this->get('/horizon')->assertForbidden();

        $this->actingAs(User::factory()->create(), 'web')
            ->get('/horizon')
            ->assertOk();
    }

    private function login(string $email, string $password): TestResponse
    {
        return $this->postJson('/api/login', ['email' => $email, 'password' => $password], $this->spaHeaders());
    }
}
