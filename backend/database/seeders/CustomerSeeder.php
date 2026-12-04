<?php

namespace Database\Seeders;

use App\Enums\ActivityPattern;
use App\Models\Customer;
use App\Models\CustomerActivityProfile;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeededRandom;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Fake customers with consent flags and phone usage profiles (D-64).
 */
class CustomerSeeder extends Seeder
{
    /** Share of the customer base per city, in percent. */
    private const CITY_WEIGHTS = [
        'İstanbul' => 35, 'Ankara' => 12, 'İzmir' => 10, 'Bursa' => 6, 'Antalya' => 6, 'Kocaeli' => 4, 'Konya' => 4,
        'Adana' => 4, 'Gaziantep' => 3, 'Mersin' => 3, 'Eskişehir' => 3, 'Kayseri' => 3, 'Samsun' => 3,
        'Trabzon' => 2, 'Diyarbakır' => 2,
    ];

    /** Deliberately long names, so the limit check after personalization has real cases (D-07). */
    private const LONG_FIRST_NAMES = [
        'male' => ['Mehmet Abdurrahman', 'Muhammed Mustafa', 'Abdülkerim Kemalettin', 'Mustafa Kemalettin'],
        'female' => ['Ayşe Gülsüm', 'Fatma Nurhayat', 'Zeynep Gülizar', 'Emine Gülşen'],
    ];

    private const LONG_LAST_NAMES = [
        'Karaosmanoğlu', 'Hacıhüseyinoğlu', 'Kocabıyıkoğlu', 'Abdurrahmanoğulları', 'Çakırbeyoğlu', 'Hacıalioğulları',
    ];

    private const LONG_NAME_SHARE = 0.05;

    private const NO_PROFILE_SHARE = 0.05;

    public function run(): void
    {
        $random = SeededRandom::for('customers');
        $now = CarbonImmutable::now();
        $count = config('demo.seed.customers');

        $rows = [];

        for ($i = 1; $i <= $count; $i++) {
            $gender = $random->pick(['male', 'female']);
            $long = $random->chance(self::LONG_NAME_SHARE);
            $firstName = $long ? $random->pick(self::LONG_FIRST_NAMES[$gender]) : $random->faker->firstName($gender);
            $lastName = $long ? $random->pick(self::LONG_LAST_NAMES) : $random->faker->lastName();

            // About 10% are new customers who signed up within the behavior window.
            $signedUpDaysAgo = $random->chance(0.1) ? $random->between(5, 120) : $random->between(121, 1095);

            $rows[] = [
                'first_name' => $firstName,
                'last_name' => $lastName,
                // The name above is drawn for the same gender (D-91).
                'gender' => $gender,
                'email' => Str::slug("{$firstName} {$lastName}", '.').".{$i}@example.com",
                // Unique and random-looking; these numbers only ever reach the mock provider (D-02).
                'phone' => sprintf('+905%02d%07d', 30 + $i % 30, ($i * 104729) % 10_000_000),
                'city' => $random->weighted(self::CITY_WEIGHTS),
                'birth_date' => $now->subDays($random->between(18 * 365, 70 * 365))->toDateString(),
                'signed_up_at' => $now->subDays($signedUpDaysAgo)->subMinutes($random->between(0, 1439)),
                'sms_opt_in' => $random->chance(0.65),
                'email_opt_in' => $random->chance(0.75),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            Customer::query()->insert($chunk);
        }

        $ids = Customer::query()->whereIn('email', array_column($rows, 'email'))->orderBy('id')->pluck('id');

        $profiles = [];

        foreach ($ids as $customerId) {
            if ($random->chance(self::NO_PROFILE_SHARE)) {
                continue;
            }

            $pattern = $random->pick(ActivityPattern::cases());

            $profiles[] = [
                'customer_id' => $customerId,
                'pattern' => $pattern->value,
                'hourly_weights' => json_encode($this->hourlyWeights($pattern, $random)),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($profiles, 500) as $chunk) {
            CustomerActivityProfile::query()->insert($chunk);
        }
    }

    /**
     * @return list<float>
     */
    private function hourlyWeights(ActivityPattern $pattern, SeededRandom $random): array
    {
        $weights = [];

        for ($hour = 0; $hour < 24; $hour++) {
            $base = match (true) {
                in_array($hour, $pattern->peakHours(), true) => 6.0,
                $hour >= 8 && $hour <= 22 => 1.0,
                default => 0.2,
            };

            $weights[] = round($base + $random->faker->randomFloat(2, 0, 1), 2);
        }

        return $weights;
    }
}
