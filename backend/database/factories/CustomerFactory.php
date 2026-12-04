<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gender = fake()->randomElement(Gender::cases());

        return [
            'first_name' => fake()->firstName($gender->value),
            'gender' => $gender,
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->userName().'@example.com',
            'phone' => fake()->unique()->numerify('+905#########'),
            'city' => fake()->randomElement(['İstanbul', 'Ankara', 'İzmir', 'Bursa', 'Antalya']),
            'birth_date' => fake()->dateTimeBetween('-70 years', '-18 years'),
            'signed_up_at' => fake()->dateTimeBetween('-3 years', '-1 month'),
            'sms_opt_in' => true,
            'email_opt_in' => true,
        ];
    }

    public function withoutConsent(): static
    {
        return $this->state(fn (array $attributes) => [
            'sms_opt_in' => false,
            'email_opt_in' => false,
        ]);
    }
}
