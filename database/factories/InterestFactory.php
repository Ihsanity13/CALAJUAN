<?php

namespace Database\Factories;

use App\Models\Interest;
use Illuminate\Database\Eloquent\Factories\Factory;

// Fake interests (Nature, Food...) for the tests
/** @extends Factory<Interest> */
class InterestFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word() . ' trips',
            'color' => fake()->randomElement(array_keys(Interest::COLORS)),
        ];
    }
}
