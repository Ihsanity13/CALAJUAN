<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Destination;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// THE SAVED PAGE (/saved): Want to go and Been there, search, type filter,
// sorts, and a private note on each place.
class SavedPlacesTest extends TestCase
{
    use RefreshDatabase;

    private User $visitor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->visitor = User::factory()->create();
    }

    private function save(Destination $place, array $pivot = []): void
    {
        $this->visitor->favorites()->attach($place, $pivot);
    }

    public function test_guests_and_other_roles_cannot_open_it(): void
    {
        $this->get('/saved')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->owner()->create())->get('/saved')->assertForbidden();
    }

    public function test_the_two_lists_are_kept_apart(): void
    {
        $want = Destination::factory()->create(['name' => 'Dampalit Falls']);
        $been = Destination::factory()->create(['name' => 'Bunot Lake']);
        $this->save($want);
        $this->save($been, ['visited_at' => now()]);

        $this->actingAs($this->visitor)->get('/saved')
            ->assertOk()
            ->assertSee('Dampalit Falls')
            ->assertDontSee('Bunot Lake');

        $this->get('/saved?list=visited')
            ->assertOk()
            ->assertSee('Bunot Lake')
            ->assertDontSee('Dampalit Falls');
    }

    public function test_marking_a_place_visited_and_back(): void
    {
        $place = Destination::factory()->create(['name' => 'Bunot Lake']);
        $this->save($place);

        $this->actingAs($this->visitor)
            ->patch("/saved/{$place->id}", ['visited' => 1])
            ->assertRedirect()
            ->assertSessionHas('success', 'Moved "Bunot Lake" to Been there.');

        $first = $this->visitor->favorites()->first()->pivot->visited_at;
        $this->assertNotNull($first);

        // Marking it again keeps the first visit date
        $this->travel(2)->days();
        $this->patch("/saved/{$place->id}", ['visited' => 1]);
        $this->assertTrue($first->equalTo($this->visitor->favorites()->first()->pivot->visited_at));

        $this->patch("/saved/{$place->id}", ['visited' => 0])
            ->assertSessionHas('success', 'Moved "Bunot Lake" back to Want to go.');
        $this->assertNull($this->visitor->favorites()->first()->pivot->visited_at);
    }

    public function test_a_visited_place_without_a_review_asks_for_one(): void
    {
        $rated = Destination::factory()->create();
        $unrated = Destination::factory()->create();
        $this->save($rated, ['visited_at' => now()]);
        $this->save($unrated, ['visited_at' => now()]);
        Review::create(['user_id' => $this->visitor->id, 'destination_id' => $rated->id, 'rating' => 5]);

        $html = $this->actingAs($this->visitor)->get('/saved?list=visited')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'Rate it'));
        $this->assertStringContainsString(route('destinations.show', $unrated) . '#write-review', $html);
    }

    public function test_notes_can_be_written_changed_and_removed(): void
    {
        $place = Destination::factory()->create();
        $this->save($place);

        $this->actingAs($this->visitor)
            ->patch("/saved/{$place->id}", ['note' => '  Bring a towel  '])
            ->assertSessionHas('success', 'Your note is saved.');
        $this->assertSame('Bring a towel', $this->visitor->favorites()->first()->pivot->note);

        $this->get('/saved')->assertSee('Bring a towel');

        $this->patch("/saved/{$place->id}", ['note' => '']);
        $this->assertNull($this->visitor->favorites()->first()->pivot->note);

        $this->patch("/saved/{$place->id}", ['note' => str_repeat('a', 501)])->assertSessionHasErrors('note');
    }

    public function test_only_your_own_saved_places_can_be_changed(): void
    {
        $place = Destination::factory()->create();
        User::factory()->create()->favorites()->attach($place);

        $this->actingAs($this->visitor)->patch("/saved/{$place->id}", ['visited' => 1])->assertNotFound();
    }

    public function test_search_and_type_filter(): void
    {
        $falls = Category::factory()->create(['name' => 'Falls']);
        $food = Category::factory()->create(['name' => 'Food']);
        $this->save(Destination::factory()->create(['name' => 'Dampalit Falls', 'category_id' => $falls->id]));
        $this->save(Destination::factory()->create(['name' => 'Lola Nena Eatery', 'category_id' => $food->id]));

        $this->actingAs($this->visitor)->get('/saved?q=dampalit')
            ->assertSee('Dampalit Falls')->assertDontSee('Lola Nena Eatery');

        $this->get("/saved?category={$food->id}")
            ->assertSee('Lola Nena Eatery')->assertDontSee('Dampalit Falls');
    }

    public function test_sorting(): void
    {
        $b = Destination::factory()->create(['name' => 'B Place', 'latitude' => 14.20, 'longitude' => 121.30]);
        $a = Destination::factory()->create(['name' => 'A Place', 'latitude' => 14.10, 'longitude' => 121.30]);
        $c = Destination::factory()->create(['name' => 'C Place', 'latitude' => 14.15, 'longitude' => 121.30]);
        $this->save($b, ['created_at' => now()->subDays(3)]);
        $this->save($a, ['created_at' => now()->subDays(2)]);
        $this->save($c, ['created_at' => now()->subDay()]);
        Review::create(['user_id' => User::factory()->create()->id, 'destination_id' => $b->id, 'rating' => 5]);
        Review::create(['user_id' => User::factory()->create()->id, 'destination_id' => $c->id, 'rating' => 3]);

        $this->actingAs($this->visitor);
        $this->get('/saved')->assertSeeInOrder(['C Place', 'A Place', 'B Place']);                  // newest first
        $this->get('/saved?sort=name')->assertSeeInOrder(['A Place', 'B Place', 'C Place']);
        $this->get('/saved?sort=rating')->assertSeeInOrder(['B Place', 'C Place', 'A Place']);      // unrated last
        $this->get('/saved?sort=distance&lat=14.21&lng=121.30')->assertSeeInOrder(['B Place', 'C Place', 'A Place']);
    }

    public function test_the_profile_counts_link_to_the_lists(): void
    {
        $this->save(Destination::factory()->create());
        $this->save(Destination::factory()->create(), ['visited_at' => now()]);
        $this->save(Destination::factory()->create(), ['visited_at' => now()]);

        $this->actingAs($this->visitor)->get('/profile')
            ->assertOk()
            ->assertSee(route('saved', ['list' => 'want']))
            ->assertSee(route('saved', ['list' => 'visited']));
    }
}
