<?php

namespace Tests\Feature\Segment;

use App\Domain\Segment\SegmentRuleSchema;
use App\Domain\Segment\SegmentRuleValidator;
use App\Domain\Segment\ValidationResult;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsSegmentRules;
use Tests\TestCase;

class SegmentRuleValidatorTest extends TestCase
{
    use BuildsSegmentRules, RefreshDatabase;

    public function test_both_readings_of_the_sample_brief_are_valid(): void
    {
        $readingA = $this->group('all',
            $this->attribute('city', 'in', ['İstanbul']),
            $this->event('cart_add', 30, 'count', 'gte', 1),
            $this->event('purchase', 30, 'count', 'eq', 0),
        );

        $readingB = $this->group('all',
            $this->attribute('city', 'in', ['İstanbul']),
            $this->sequence('cart_add', 30, 'purchase', true),
        );

        $this->assertTrue($this->validate($readingA)->isValid());
        $this->assertTrue($this->validate($readingB)->isValid());
    }

    public function test_city_names_are_normalized(): void
    {
        $result = $this->validate($this->group('all', $this->attribute('city', 'in', ['istanbul', 'İSTANBUL', 'izmir'])));

        $this->assertSame(['İstanbul', 'İzmir'], $result->rule()['children'][0]['value']);
    }

    public function test_a_normalized_rule_is_valid_when_sent_back(): void
    {
        $product = Product::factory()->create();

        $json = json_encode($this->validate('{"type":"group","match":"all","children":['
            .'{"type":"event","event":"cart_add","within_days":30,"filters":{},"aggregate":"count","op":"gte","value":1},'
            .'{"type":"event","event":"purchase","within_days":30,"filters":{"product_ids":['.$product->id.']},"aggregate":"count","op":"eq","value":0},'
            .'{"type":"sequence","first":{"event":"cart_add","within_days":30,"filters":{}},"not_followed_by":{"event":"purchase","same_product":true}}'
            .']}')->rule());

        $this->assertStringNotContainsString('"filters":[]', $json);
        $this->assertTrue($this->validate($json)->isValid(), $json);
    }

    public function test_structure_errors_point_at_the_problem(): void
    {
        $result = $this->validate('{"type":"group","match":"some","children":[{"type":"event","event":"cart_add"}],"extra":1}');

        $this->assertEqualsCanonicalizing(
            [['match', 'enum'], ['children[0]', 'required'], ['', 'additionalProperties']],
            array_map(fn (array $error) => [$error['path'], $error['params']['keyword']], $result->errors()),
        );
        $this->assertSame('invalid_structure', $result->errors()[0]['code']);
    }

    public function test_structure_errors_inside_a_condition_name_only_that_condition_kind(): void
    {
        $result = $this->validate($this->group('all', ['type' => 'event', 'event' => 'cart_add', 'within_days' => 30,
            'aggregate' => 'count', 'op' => 'about', 'value' => 1]));

        $this->assertSame([['path' => 'children[0].op', 'code' => 'invalid_structure', 'params' => ['keyword' => 'enum']]],
            array_map(fn (array $error) => ['path' => $error['path'], 'code' => $error['code'], 'params' => ['keyword' => $error['params']['keyword']]], $result->errors()));
    }

    public function test_an_unknown_node_type_is_reported_once(): void
    {
        $result = $this->validate($this->group('all', ['type' => 'magic']));

        $this->assertCount(1, $result->errors());
        $this->assertSame('children[0]', $result->errors()[0]['path']);
    }

    public function test_groups_cannot_be_empty(): void
    {
        $this->assertError('children', 'empty_group', $this->group('all'));
        $this->assertError('children[0].children', 'empty_group', $this->group('all', $this->group('any')));
    }

    public function test_the_schema_has_no_constructs_that_structured_outputs_reject(): void
    {
        $schema = file_get_contents(SegmentRuleSchema::path());

        foreach (['"if"', '"then"', '"minItems"', '"maxItems"', '"minimum"', '"maximum"', '"oneOf"', '"$ref": "#/$defs/group_level_1"'] as $construct) {
            if ($construct === '"$ref": "#/$defs/group_level_1"') {
                // Only the root may point at the level-1 group; anything else would make the schema recursive.
                $this->assertSame(1, substr_count($schema, $construct));

                continue;
            }

            $this->assertStringNotContainsString($construct, $schema);
        }
    }

    public function test_invalid_json_is_reported(): void
    {
        $this->assertSame('invalid_json', $this->validate('{"type":')->errors()[0]['code']);
    }

    public function test_the_root_must_be_a_group(): void
    {
        $this->assertFalse($this->validate($this->attribute('city', 'in', ['İstanbul']))->isValid());
    }

    public function test_a_field_name_cannot_smuggle_sql(): void
    {
        $result = $this->validate($this->group('all', $this->attribute('city; drop table customers', 'in', ['x'])));

        $this->assertSame(
            [['path' => 'children[0].field', 'code' => 'unknown_field', 'params' => ['field' => 'city; drop table customers']]],
            $result->errors(),
        );
    }

    public function test_operators_must_fit_the_field(): void
    {
        $this->assertError('children[0].op', 'operator_not_allowed', $this->group('all', $this->attribute('city', 'gte', 3)));
        $this->assertError('children[0].op', 'operator_not_allowed', $this->group('all', $this->attribute('age', 'in', [30])));
    }

    public function test_values_must_fit_the_field(): void
    {
        $this->assertError('children[0].value[0]', 'unknown_city', $this->group('all', $this->attribute('city', 'in', ['Londra'])));
        $this->assertError('children[0].value', 'invalid_value', $this->group('all', $this->attribute('city', 'in', [])));
        $this->assertError('children[0].value', 'invalid_value', $this->group('all', $this->attribute('gender', 'in', ['other'])));
        $this->assertError('children[0].value', 'invalid_value', $this->group('all', $this->attribute('gender', 'in', [])));
        $this->assertTrue($this->validate($this->group('all', $this->attribute('gender', 'not_in', ['male'])))->isValid());
        $this->assertError('children[0].value', 'invalid_value', $this->group('all', $this->attribute('age', 'between', [40, 25])));
        $this->assertError('children[0].value', 'invalid_value', $this->group('all', $this->attribute('age', 'gte', 300)));
        // A string where a number belongs is caught by the schema itself, which types the value (D-71).
        $this->assertError('children[0].value', 'invalid_structure', $this->group('all', $this->attribute('age', 'gte', '30')));
    }

    public function test_events_aggregates_and_windows_are_checked(): void
    {
        $this->assertError('children[0].event', 'unknown_event', $this->group('all', $this->event('page_like', 30, 'count', 'gte', 1)));
        $this->assertError('children[0].aggregate', 'aggregate_not_allowed', $this->group('all', $this->event('cart_add', 30, 'total_amount', 'gte', 1)));
        $this->assertError('children[0].within_days', 'window_out_of_range', $this->group('all', $this->event('cart_add', 0, 'count', 'gte', 1)));
        $this->assertError('children[0].within_days', 'window_out_of_range', $this->group('all', $this->event('cart_add', 366, 'count', 'gte', 1)));
        $this->assertError('children[0].value', 'invalid_value', $this->group('all', $this->event('cart_add', 30, 'count', 'gte', 1.5)));
    }

    public function test_filters_must_reference_existing_categories_and_products(): void
    {
        $product = Product::factory()->create();

        $this->assertTrue($this->validate($this->group('all',
            $this->event('cart_add', 30, 'count', 'gte', 1, ['categories' => ['beauty'], 'product_ids' => [$product->id]]),
        ))->isValid());

        $this->assertError('children[0].filters.categories[0]', 'unknown_category', $this->group('all',
            $this->event('cart_add', 30, 'count', 'gte', 1, ['categories' => ['cars']])));
        $this->assertError('children[0].filters.product_ids[0]', 'unknown_product', $this->group('all',
            $this->event('cart_add', 30, 'count', 'gte', 1, ['product_ids' => [999999]])));
    }

    public function test_sequences_must_use_allowed_event_pairs(): void
    {
        $this->assertError('children[0].first.event', 'unknown_event', $this->group('all', $this->sequence('purchase', 30, 'cart_add', true)));
        $this->assertError('children[0]', 'invalid_sequence', $this->group('all', $this->sequence('cart_add', 30, 'cart_add', true)));
        $this->assertError('children[0].not_followed_by.within_days', 'window_out_of_range', $this->group('all',
            $this->sequence('cart_add', 30, 'purchase', true, 400)));
    }

    public function test_groups_may_be_nested_three_levels_deep(): void
    {
        $city = $this->attribute('city', 'in', ['İstanbul']);

        $this->assertTrue($this->validate($this->group('all', $this->group('any', $this->group('none', $city))))->isValid());
        $this->assertError('children[0].children[0].children[0]', 'too_deep', $this->group('all',
            $this->group('any', $this->group('none', $this->group('all', $city)))));
    }

    public function test_a_rule_has_at_most_twenty_conditions(): void
    {
        $city = $this->attribute('city', 'in', ['İstanbul']);

        $this->assertTrue($this->validate($this->group('all', ...array_fill(0, 20, $city)))->isValid());
        $this->assertError('', 'too_many_conditions', $this->group('all', ...array_fill(0, 21, $city)));
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    private function assertError(string $path, string $code, array $rule): void
    {
        $errors = array_map(fn (array $error) => "{$error['path']} {$error['code']}", $this->validate($rule)->errors());

        $this->assertContains("{$path} {$code}", $errors);
    }

    /**
     * @param  string|array<string, mixed>  $rule
     */
    private function validate(string|array $rule): ValidationResult
    {
        return $this->app->make(SegmentRuleValidator::class)->validate($rule);
    }
}
