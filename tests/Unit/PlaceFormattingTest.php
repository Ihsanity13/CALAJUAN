<?php

namespace Tests\Unit;

use App\Models\Destination;
use PHPUnit\Framework\TestCase;

// UNIT TEST: the two small helpers that turn numbers into the words a visitor reads
// on a place card ("₱150–300", "1 hr 30 min"). No database, no web page: only the
// helper itself, given a value, checked against the answer we expect.
class PlaceFormattingTest extends TestCase
{
    public function test_a_price_range_shows_both_ends_with_the_peso_sign(): void
    {
        $this->assertSame('₱150–300', Destination::formatSpend(150, 300));
        $this->assertSame('₱1,000–2,500', Destination::formatSpend(1000, 2500));
    }

    public function test_one_amount_counts_for_both_ends(): void
    {
        $this->assertSame('₱200', Destination::formatSpend(200, 200));
        $this->assertSame('₱200', Destination::formatSpend(200, null));
        $this->assertSame('₱200', Destination::formatSpend(null, 200));
    }

    public function test_zero_is_free_and_nothing_is_unknown(): void
    {
        $this->assertSame('Free', Destination::formatSpend(0, 0));
        $this->assertNull(Destination::formatSpend(null, null));
    }

    public function test_minutes_are_written_as_hours_and_minutes(): void
    {
        $this->assertSame('45 min', Destination::formatMinutes(45));
        $this->assertSame('1 hr', Destination::formatMinutes(60));
        $this->assertSame('1 hr 30 min', Destination::formatMinutes(90));
        $this->assertSame('4 hr', Destination::formatMinutes(240));
    }
}
