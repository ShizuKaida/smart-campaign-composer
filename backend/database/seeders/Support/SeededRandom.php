<?php

namespace Database\Seeders\Support;

use Faker\Factory as FakerFactory;
use Faker\Generator;

/**
 * Deterministic randomness for the seeders: the same configured seed gives the same data on every machine (D-64).
 *
 * Faker seeds PHP's global Mersenne Twister, so seeders must use one instance at a time, created at their start.
 */
final class SeededRandom
{
    private function __construct(public readonly Generator $faker) {}

    /**
     * Each seeder gets its own stream, so changing one seeder does not change the data of another.
     */
    public static function for(string $purpose): self
    {
        $faker = FakerFactory::create('tr_TR');
        $faker->seed(config('demo.seed.random_seed') + crc32($purpose));

        return new self($faker);
    }

    public function chance(float $probability): bool
    {
        return $this->faker->randomFloat(6, 0, 1) < $probability;
    }

    public function between(int $min, int $max): int
    {
        return $this->faker->numberBetween($min, $max);
    }

    /**
     * @template T
     *
     * @param  array<array-key, T>  $items
     * @return T
     */
    public function pick(array $items): mixed
    {
        $values = array_values($items);

        return $values[$this->between(0, count($values) - 1)];
    }

    /**
     * Picks a key with a probability proportional to its weight.
     *
     * @param  array<array-key, int|float>  $weights
     */
    public function weighted(array $weights): int|string
    {
        $roll = $this->faker->randomFloat(6, 0, array_sum($weights));

        foreach ($weights as $key => $weight) {
            $roll -= $weight;

            if ($roll <= 0) {
                return $key;
            }
        }

        return array_key_last($weights);
    }
}
