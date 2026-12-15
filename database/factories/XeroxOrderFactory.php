<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\XeroxOrder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<XeroxOrder>
 */
class XeroxOrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'requester_email' => fake()->safeEmail(),
            'submission_key' => Str::random(64),
            'lines' => [
                ['reference' => fake()->bothify('REF-####'), 'name' => 'Toner noir', 'quantity' => 1],
            ],
            'sent_at' => now(),
        ];
    }
}
