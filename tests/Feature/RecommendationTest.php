<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Destination;
use App\Models\Interest;
use App\Models\Review;
use App\Models\User;
use App\Services\Recommendation;
use App\Services\RecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

// RECOMMENDATIONS: the filter rules, the scoring, and the home page section.
class RecommendationTest extends TestCase
{
    use RefreshDatabase;

    // The visitor stands here: Calauan's town center
    private const HERE = [14.1480, 121.3150];

    // 0.009 degrees of latitude is about 1 km
    private const ONE_KM = 0.009;

    private Interest $nature;

    private Interest $food;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nature = Interest::factory()->create(['name' => 'Nature Walks']);
        $this->food = Interest::factory()->create(['name' => 'Food Trips']);
    }

    // A visitor with preferences: by default enjoys Nature, any budget, any distance, no types
    private function visitor(?array $interests = null, ?int $budget = null, ?int $distance = null, array $types = []): User
    {
        $user = User::factory()->create();
        $user->preference()->create(['max_price_level' => $budget, 'max_distance_km' => $distance]);
        $user->preferredInterests()->attach(collect($interests ?? [$this->nature])->pluck('id'));
        $user->preferredCategories()->attach(collect($types)->pluck('id'));

        return $user;
    }

    // An approved place $km north of HERE, with these interests
    private function place(string $name, ?array $interests = null, float $km = 1, array $attributes = []): Destination
    {
        $place = Destination::factory()->create(array_merge([
            'name' => $name,
            'latitude' => self::HERE[0] + $km * self::ONE_KM,
            'longitude' => self::HERE[1],
            'price_level' => 1,
        ], $attributes));
        $place->interests()->attach(collect($interests ?? [$this->nature])->pluck('id'));

        return $place;
    }

    private function rate(Destination $place, int ...$ratings): void
    {
        foreach ($ratings as $rating) {
            Review::create(['user_id' => User::factory()->create()->id, 'destination_id' => $place->id, 'rating' => $rating]);
        }
    }

    /** @return Collection<int, Recommendation> */
    private function recommend(User $user, bool $withLocation = false, int $limit = 6): Collection
    {
        return app(RecommendationService::class)->for(
            $user,
            $withLocation ? self::HERE[0] : null,
            $withLocation ? self::HERE[1] : null,
            $limit,
        );
    }

    private function names(Collection $recommendations): array
    {
        return $recommendations->map(fn (Recommendation $r) => $r->destination->name)->all();
    }

    // ---- STEP 1: FILTER ----

    public function test_no_preferences_means_no_recommendations(): void
    {
        $this->place('Waterfall');

        $this->assertCount(0, $this->recommend(User::factory()->create()));
    }

    public function test_only_places_with_one_of_the_visitors_interests(): void
    {
        $this->place('Waterfall', [$this->nature]);
        $this->place('Market', [$this->food]);
        $this->place('Farm', [$this->nature, $this->food]);

        $this->assertEqualsCanonicalizing(['Waterfall', 'Farm'], $this->names($this->recommend($this->visitor([$this->nature]))));
    }

    public function test_only_approved_places(): void
    {
        $this->place('Live');
        $this->place('Waiting', attributes: ['status' => Destination::STATUS_PENDING]);

        $this->assertSame(['Live'], $this->names($this->recommend($this->visitor())));
    }

    public function test_budget_leaves_out_pricier_places_but_keeps_unpriced_ones(): void
    {
        $this->place('Free Park', attributes: ['price_level' => 0]);
        $this->place('Cheap Eats', attributes: ['price_level' => 1]);
        $this->place('Fancy Resort', attributes: ['price_level' => 3]);
        $this->place('No Price', attributes: ['price_level' => null]);

        $recs = $this->recommend($this->visitor(budget: 1))->keyBy(fn ($r) => $r->destination->name);

        $this->assertEqualsCanonicalizing(['Free Park', 'Cheap Eats', 'No Price'], $recs->keys()->all());
        $this->assertTrue($recs['No Price']->priceUnknown);
        $this->assertFalse($recs['Cheap Eats']->priceUnknown);
    }

    public function test_an_unpriced_place_ranks_a_little_below_an_identical_priced_one(): void
    {
        $this->place('A No Price', attributes: ['price_level' => null]);
        $this->place('B Priced', attributes: ['price_level' => 1]);

        $recs = $this->recommend($this->visitor(budget: 2));

        $this->assertSame(['B Priced', 'A No Price'], $this->names($recs));
        $this->assertSame((int) round($recs[0]->score * RecommendationService::UNKNOWN_PRICE_FACTOR), $recs[1]->score);
    }

    public function test_without_a_budget_unpriced_places_are_not_marked_down(): void
    {
        $this->place('No Price', attributes: ['price_level' => null]);

        $this->assertFalse($this->recommend($this->visitor())->first()->priceUnknown);
    }

    public function test_the_distance_limit_applies_when_we_know_the_location(): void
    {
        $this->place('Near', km: 2);
        $this->place('Far', km: 8);

        $visitor = $this->visitor(distance: 5);

        $this->assertSame(['Near'], $this->names($this->recommend($visitor, withLocation: true)));
    }

    public function test_without_a_location_the_distance_limit_is_skipped(): void
    {
        $this->place('Near', km: 2);
        $this->place('Far', km: 8);

        $recs = $this->recommend($this->visitor(distance: 5));

        $this->assertCount(2, $recs);
        $this->assertNull($recs->first()->distanceKm);
    }

    // ---- STEP 2 AND 3: SCORE AND RANK ----

    public function test_more_matching_interests_rank_higher(): void
    {
        $this->place('One Match', [$this->nature]);
        $this->place('Two Matches', [$this->nature, $this->food]);

        $this->assertSame(['Two Matches', 'One Match'], $this->names($this->recommend($this->visitor([$this->nature, $this->food]))));
    }

    public function test_closer_places_rank_higher_when_we_know_the_location(): void
    {
        $this->place('A Far', km: 7);
        $this->place('B Near', km: 1);

        $recs = $this->recommend($this->visitor(), withLocation: true);

        $this->assertSame(['B Near', 'A Far'], $this->names($recs));
        $this->assertEqualsWithDelta(1.0, $recs[0]->distanceKm, 0.05);
    }

    public function test_better_rated_places_rank_higher_and_unrated_ones_sit_in_the_middle(): void
    {
        $this->rate($this->place('Great'), 5, 5);
        $this->rate($this->place('Poor'), 1, 2);
        $this->place('New');   // no reviews: counts as 3 out of 5

        $this->assertSame(['Great', 'New', 'Poor'], $this->names($this->recommend($this->visitor())));
    }

    public function test_a_preferred_place_type_ranks_higher(): void
    {
        $resort = Category::factory()->create();
        $this->place('A Other Type');
        $this->place('B Resort', attributes: ['category_id' => $resort->id]);

        $recs = $this->recommend($this->visitor(types: [$resort]));

        $this->assertSame(['B Resort', 'A Other Type'], $this->names($recs));
        $this->assertTrue($recs[0]->matchesType);
    }

    public function test_a_perfect_place_scores_100(): void
    {
        $resort = Category::factory()->create();
        $this->rate($this->place('Perfect', [$this->nature, $this->food], km: 0, attributes: ['category_id' => $resort->id]), 5);

        $rec = $this->recommend($this->visitor([$this->nature, $this->food], types: [$resort]), withLocation: true)->first();

        $this->assertSame(100, $rec->score);
        $this->assertCount(2, $rec->matchedInterests);
    }

    public function test_the_score_matches_the_weights(): void
    {
        // Half the interests (0.5), no reviews (3/5 = 0.6), no location or type picks:
        // only interests (45) and rating (20) count -> (45 x 0.5 + 20 x 0.6) / 65 = 53%
        $this->place('Half', [$this->nature]);

        $this->assertSame(53, $this->recommend($this->visitor([$this->nature, $this->food]))->first()->score);
    }

    public function test_only_the_top_ones_are_returned(): void
    {
        foreach (range(1, 8) as $i) {
            $this->place("Place {$i}");
        }

        $this->assertCount(6, $this->recommend($this->visitor()));
        $this->assertCount(3, $this->recommend($this->visitor(), limit: 3));
    }

    public function test_haversine_distance(): void
    {
        // One degree of latitude is about 111.2 km anywhere on Earth
        $this->assertEqualsWithDelta(111.2, RecommendationService::distanceKm(14, 121, 15, 121), 0.1);
        $this->assertSame(0.0, RecommendationService::distanceKm(14.1, 121.3, 14.1, 121.3));
    }

    // ---- THE HOME PAGE ----

    public function test_visitors_see_their_recommendations_on_the_home_page(): void
    {
        $this->place('Waterfall');

        $this->actingAs($this->visitor())
            ->get('/')
            ->assertOk()
            ->assertSee('Recommended for you')
            ->assertSee('Waterfall')
            ->assertDontSee('% match', false)   // the score decides the order but isn't shown
            ->assertSee('Matches Nature Walks')
            ->assertSee('₱ · Budget-friendly')
            ->assertSee('Use my location');
    }

    public function test_visitors_who_skipped_preferences_are_asked_to_set_them(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertSee('Recommended for you')
            ->assertSee('Tell us what you enjoy')
            ->assertSee(route('preferences.edit'));
    }

    public function test_an_empty_list_explains_what_to_change(): void
    {
        $this->place('Market', [$this->food]);

        $this->actingAs($this->visitor([$this->nature]))
            ->get('/')
            ->assertSee('Nothing fits your preferences yet');
    }

    public function test_cards_show_the_price_or_say_it_isnt_listed(): void
    {
        $this->place('Free Park', attributes: ['price_level' => 0]);
        $this->place('No Price', attributes: ['price_level' => null]);

        // Even with no budget set, the price line is there
        $this->actingAs($this->visitor())
            ->get('/')
            ->assertSee('Free to visit')
            ->assertSee('Price not listed yet');
    }

    public function test_guests_owners_and_admins_dont_get_recommendations(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Recommended for you');
        $this->actingAs(User::factory()->owner()->create())->get('/')->assertDontSee('Recommended for you');
        $this->actingAs(User::factory()->admin()->create())->get('/')->assertDontSee('Recommended for you');
    }

    // ---- WITH LOCATION (the page's script calls /recommendations) ----

    public function test_the_location_version_shows_distances_and_applies_the_limit(): void
    {
        $this->place('Near', km: 1.5);
        $this->place('Far', km: 9);

        $this->actingAs($this->visitor(distance: 5))
            ->get('/recommendations?lat=' . self::HERE[0] . '&lng=' . self::HERE[1])
            ->assertOk()
            ->assertSee('Distances are from where you are now.')
            ->assertSee('1.5 km away')
            ->assertSee('Near')
            ->assertDontSee('Far')
            ->assertDontSee('<html', false);   // just the section, not a whole page
    }

    public function test_the_location_must_be_valid(): void
    {
        $this->actingAs($this->visitor());

        $this->getJson('/recommendations')->assertUnprocessable();
        $this->getJson('/recommendations?lat=95&lng=121')->assertUnprocessable();
        $this->getJson('/recommendations?lat=14&lng=abc')->assertUnprocessable();
    }

    public function test_only_visitors_can_ask_for_recommendations(): void
    {
        $url = '/recommendations?lat=14.1&lng=121.3';

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->owner()->create())->get($url)->assertForbidden();
    }
}
