<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Destination;
use Illuminate\Database\Eloquent\Factories\Factory;

// Fake places for the tests: approved and somewhere in Calauan by default.
// Destination::factory()->pending()->create() makes one waiting for approval.
/** @extends Factory<Destination> */
class DestinationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name' => fake()->unique()->company(),
            'description' => fake()->sentence(12),
            'address' => fake()->streetAddress() . ', Calauan, Laguna',
            // a point around Calauan's town center
            'latitude' => fake()->latitude(14.12, 14.18),
            'longitude' => fake()->longitude(121.28, 121.34),
            'price_level' => fake()->randomElement(array_keys(Destination::PRICE_LEVELS)),
            'status' => Destination::STATUS_APPROVED,
        ];
    }

    public function pending(): static
    {
        return $this->state(['status' => Destination::STATUS_PENDING]);
    }

    public function rejected(): static
    {
        return $this->state(['status' => Destination::STATUS_REJECTED]);
    }
}
