<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

// Fake place types (Café, Resort...) for the tests
/** @extends Factory<Category> */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            // unique(): the names must differ (there's a unique index on LOWER(name))
            'name' => fake()->unique()->word() . ' place',
        ];
    }
}
