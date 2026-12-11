<?php

namespace Tests\Unit;

use App\Models\Category;
use App\Models\Destination;
use App\Services\VisitEstimate;
use Tests\TestCase;

// UNIT TEST: the trip planner's guess of how much a visit costs and how long it takes.
// The places are built in memory and never saved, so no database is used: only the
// VisitEstimate class is tested. (It extends Tests\TestCase so the models can be built.)
class VisitEstimateTest extends TestCase
{
    private function place(string $type, array $attributes = []): Destination
    {
        $place = (new Destination)->forceFill($attributes);
        $place->setRelation('category', new Category(['name' => $type]));

        return $place;
    }

    public function test_amounts_entered_by_the_place_are_used_as_they_are(): void
    {
        $estimate = VisitEstimate::for($this->place('Restaurant', ['spend_min' => 120, 'spend_max' => 180, 'visit_minutes' => 45]));

        $this->assertSame(120, $estimate->spendMin);
        $this->assertSame(180, $estimate->spendMax);
        $this->assertSame(150, $estimate->spendTypical());
        $this->assertSame('₱120–180', $estimate->spendLabel());
        $this->assertSame('45 min', $estimate->minutesLabel());
    }

    public function test_missing_amounts_are_guessed_from_the_type_and_price_level(): void
    {
        $estimate = VisitEstimate::for($this->place('Café', ['price_level' => 1]));

        $this->assertSame([80, 180], [$estimate->spendMin, $estimate->spendMax]);
        $this->assertSame('about ₱80–180', $estimate->spendLabel());
        $this->assertSame('about 30 min', $estimate->minutesLabel());
    }

    public function test_a_church_is_free_and_a_resort_takes_longer(): void
    {
        $this->assertSame('Free', VisitEstimate::for($this->place('Religious'))->spendLabel());
        $this->assertSame(240, VisitEstimate::for($this->place('Resort'))->minutes);
    }

    public function test_an_unknown_type_with_no_price_has_no_cost_guess(): void
    {
        $estimate = VisitEstimate::for($this->place('Museum'));

        $this->assertNull($estimate->spendTypical());
        $this->assertSame(VisitEstimate::DEFAULT_MINUTES, $estimate->minutes);
    }
}
