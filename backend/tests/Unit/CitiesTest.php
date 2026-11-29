<?php

namespace Tests\Unit;

use App\Domain\Catalog\Cities;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CitiesTest extends TestCase
{
    public function test_there_are_81_distinct_provinces(): void
    {
        $this->assertCount(81, Cities::ALL);
        $this->assertCount(81, array_unique(array_map(fn (string $city) => Cities::normalize($city), Cities::ALL)));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function spellings(): array
    {
        return [
            'lower case' => ['istanbul', 'İstanbul'],
            'upper case without Turkish letters' => ['ISTANBUL', 'İstanbul'],
            'with spaces' => ['  İzmir ', 'İzmir'],
            'dotless i' => ['ığdır', 'Iğdır'],
            'without Turkish letters' => ['sanliurfa', 'Şanlıurfa'],
        ];
    }

    #[DataProvider('spellings')]
    public function test_names_are_normalized_to_the_official_spelling(string $input, string $expected): void
    {
        $this->assertSame($expected, Cities::normalize($input));
    }

    public function test_unknown_names_are_rejected(): void
    {
        $this->assertNull(Cities::normalize('Londra'));
        $this->assertNull(Cities::normalize(''));
    }
}
