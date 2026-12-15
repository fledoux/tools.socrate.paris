<?php

namespace Database\Factories;

use App\Models\XeroxProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<XeroxProduct>
 */
class XeroxProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => fake()->unique()->bothify('REF-####??'),
            'name' => fake()->words(3, true),
        ];
    }
}
