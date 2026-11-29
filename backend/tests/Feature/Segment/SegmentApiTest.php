<?php

namespace Tests\Feature\Segment;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSegmentRules;
use Tests\Concerns\MakesSpaRequests;
use Tests\TestCase;

class SegmentApiTest extends TestCase
{
    use BuildsSegmentRules, MakesSpaRequests, RefreshDatabase;

    public function test_both_endpoints_require_login(): void
    {
        $this->getJson('/api/catalog', $this->spaHeaders())->assertUnauthorized();
        $this->postJson('/api/segments/preview', ['rule' => $this->istanbulRule()], $this->spaHeaders())->assertUnauthorized();
    }

    public function test_catalog_lists_what_the_editor_can_offer(): void
    {
        $this->actingAs(User::factory()->create(), 'web')
            ->getJson('/api/catalog', $this->spaHeaders())
            ->assertOk()
            ->assertJsonPath('data.limits.max_conditions', 20)
            ->assertJsonPath('data.attributes.city.operators', ['in', 'not_in'])
            ->assertJsonCount(81, 'data.attributes.city.values')
            ->assertJsonCount(7, 'data.categories')
            ->assertJsonPath('data.events.purchase.aggregates', ['count', 'total_amount'])
            ->assertJsonPath('data.sequence_events.not_followed_by', ['cart_add', 'purchase']);
    }

    public function test_preview_returns_the_normalized_rule_and_audience(): void
    {
        Customer::factory()->create(['city' => 'İstanbul', 'sms_opt_in' => true, 'email_opt_in' => false]);
        Customer::factory()->create(['city' => 'Ankara']);

        $this->actingAs(User::factory()->create(), 'web')
            ->postJson('/api/segments/preview', ['rule' => $this->istanbulRule('istanbul')], $this->spaHeaders())
            ->assertOk()
            ->assertJsonPath('data.rule.children.0.value', ['İstanbul'])
            ->assertExactJson([
                'data' => [
                    'rule' => $this->istanbulRule(),
                    'audience' => ['total' => 1, 'sms' => 1, 'email' => 0],
                ],
            ]);
    }

    public function test_invalid_rules_are_rejected_with_paths_and_codes(): void
    {
        $rule = $this->group('all', $this->attribute('gender', 'in', ['female']));

        $this->actingAs(User::factory()->create(), 'web')
            ->postJson('/api/segments/preview', ['rule' => $rule], $this->spaHeaders())
            ->assertStatus(422)
            ->assertExactJson(['error' => [
                'code' => 'invalid_segment_rule',
                'params' => ['errors' => [
                    ['path' => 'children[0].field', 'code' => 'unknown_field', 'params' => ['field' => 'gender']],
                ]],
            ]]);
    }

    public function test_a_missing_rule_is_rejected(): void
    {
        $this->actingAs(User::factory()->create(), 'web')
            ->postJson('/api/segments/preview', [], $this->spaHeaders())
            ->assertStatus(422)
            ->assertJsonPath('error.params.errors.0.code', 'missing_rule');
    }

    /**
     * @return array<string, mixed>
     */
    private function istanbulRule(string $city = 'İstanbul'): array
    {
        return $this->group('all', $this->attribute('city', 'in', [$city]));
    }
}
