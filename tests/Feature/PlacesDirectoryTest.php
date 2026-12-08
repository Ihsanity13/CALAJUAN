<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Destination;
use App\Models\Interest;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

// THE PLACES DIRECTORY (/places): search, filters, sorting and paging.
// Each test builds only the places it needs, opens the page, then checks
// which places the controller handed to the view.
class PlacesDirectoryTest extends TestCase
{
    use RefreshDatabase;

    // The names of the places on the page, in the order shown
    private function namesOn(string $url): Collection
    {
        return $this->get($url)
            ->assertOk()
            ->viewData('places')
            ->getCollection()
            ->pluck('name');
    }

    public function test_guests_can_browse_the_directory(): void
    {
        Destination::factory()->create(['name' => 'Hidden Valley Springs']);

        $this->get('/places')
            ->assertOk()
            ->assertSee('Places to go')
            ->assertSee('Hidden Valley Springs');
    }

    public function test_only_approved_places_are_listed(): void
    {
        Destination::factory()->create(['name' => 'Live place']);
        Destination::factory()->pending()->create(['name' => 'Waiting place']);
        Destination::factory()->rejected()->create(['name' => 'Rejected place']);

        $this->assertEquals(['Live place'], $this->namesOn('/places')->all());
    }

    public function test_search_looks_in_the_name_description_and_address(): void
    {
        Destination::factory()->create(['name' => 'Lakeview Café', 'description' => 'Coffee', 'address' => 'Bangyas']);
        Destination::factory()->create(['name' => 'Old Church', 'description' => 'A view of the lake', 'address' => 'Poblacion']);
        Destination::factory()->create(['name' => 'Night Market', 'description' => 'Street food', 'address' => 'Lake Road']);
        Destination::factory()->create(['name' => 'Spring Resort', 'description' => 'Pools', 'address' => 'Limao']);

        $this->assertEqualsCanonicalizing(
            ['Lakeview Café', 'Old Church', 'Night Market'],
            $this->namesOn('/places?q=lake')->all(),
        );
    }

    public function test_search_ignores_upper_case_and_accents(): void
    {
        Destination::factory()->create(['name' => 'Lakeview Café']);
        Destination::factory()->create(['name' => 'Santo Niño Chapel']);

        $this->assertEquals(['Lakeview Café'], $this->namesOn('/places?q=LAKEVIEW%20CAFE')->all());
        $this->assertEquals(['Santo Niño Chapel'], $this->namesOn('/places?q=nino')->all());
    }

    public function test_search_also_matches_the_place_type_and_interests(): void
    {
        // (a migration already adds types like 'Resort' and 'Café', so the tests use other names)
        $resort = Category::factory()->create(['name' => 'Beach Resort']);
        $nature = Interest::factory()->create(['name' => 'Nature']);

        Destination::factory()->for($resort, 'category')->create(['name' => 'Spring Resort']);
        Destination::factory()->create(['name' => 'Waterfall'])->interests()->attach($nature);
        Destination::factory()->create(['name' => 'Bakery']);

        $this->assertEquals(['Spring Resort'], $this->namesOn('/places?q=resort')->all());
        $this->assertEquals(['Waterfall'], $this->namesOn('/places?q=nature')->all());
    }

    public function test_search_treats_percent_and_underscore_as_plain_text(): void
    {
        Destination::factory()->create(['name' => 'Ten Percent Off']);
        Destination::factory()->create(['name' => 'Spa 100% Natural']);

        $this->assertEquals(['Spa 100% Natural'], $this->namesOn('/places?q=100%25')->all());
        $this->assertEquals([], $this->namesOn('/places?q=_')->all());
    }

    public function test_type_filter_shows_only_that_type(): void
    {
        $cafe = Category::factory()->create(['name' => 'Coffee Shop']);
        Destination::factory()->for($cafe, 'category')->create(['name' => 'Bean There']);
        Destination::factory()->create(['name' => 'Some Resort']);

        $this->assertEquals(['Bean There'], $this->namesOn("/places?type={$cafe->id}")->all());
    }

    public function test_interest_filter_matches_any_of_the_chosen_interests(): void
    {
        $nature = Interest::factory()->create();
        $food = Interest::factory()->create();
        $history = Interest::factory()->create();

        Destination::factory()->create(['name' => 'Waterfall'])->interests()->attach($nature);
        Destination::factory()->create(['name' => 'Market'])->interests()->attach($food);
        Destination::factory()->create(['name' => 'Old Church'])->interests()->attach($history);
        // matches both: must appear once, not twice
        Destination::factory()->create(['name' => 'Farm Lunch'])->interests()->attach([$nature->id, $food->id]);

        $this->assertEqualsCanonicalizing(
            ['Waterfall', 'Market', 'Farm Lunch'],
            $this->namesOn("/places?interests[]={$nature->id}&interests[]={$food->id}")->all(),
        );
    }

    public function test_budget_is_a_ceiling_and_leaves_out_places_without_a_price(): void
    {
        Destination::factory()->create(['name' => 'Free Park', 'price_level' => 0]);
        Destination::factory()->create(['name' => 'Cheap Eats', 'price_level' => 1]);
        Destination::factory()->create(['name' => 'Mid Resort', 'price_level' => 2]);
        Destination::factory()->create(['name' => 'Fancy Resort', 'price_level' => 3]);
        Destination::factory()->create(['name' => 'Unknown Price', 'price_level' => null]);

        $this->assertEquals(['Cheap Eats', 'Free Park'], $this->namesOn('/places?budget=1')->all());
        $this->assertEquals(['Free Park'], $this->namesOn('/places?budget=0')->all());
        // no budget: everything, the unpriced place included
        $this->assertCount(5, $this->namesOn('/places'));
    }

    public function test_filters_combine(): void
    {
        $cafe = Category::factory()->create();
        $food = Interest::factory()->create();

        // Town Café gets a fixed address: a random one could say "Lake Street" and match the search
        Destination::factory()->for($cafe, 'category')->create(['name' => 'Lake Café', 'price_level' => 1])->interests()->attach($food);
        Destination::factory()->for($cafe, 'category')->create(['name' => 'Lake Bistro', 'price_level' => 3])->interests()->attach($food);
        Destination::factory()->for($cafe, 'category')->create(['name' => 'Town Café', 'price_level' => 1, 'address' => 'Poblacion', 'description' => 'Near the plaza.'])->interests()->attach($food);
        Destination::factory()->create(['name' => 'Lake Park', 'price_level' => 0])->interests()->attach($food);

        $this->assertEquals(
            ['Lake Café'],
            $this->namesOn("/places?q=lake&type={$cafe->id}&interests[]={$food->id}&budget=2")->all(),
        );
    }

    public function test_places_are_sorted_by_name_by_default(): void
    {
        Destination::factory()->create(['name' => 'Cafe B']);
        Destination::factory()->create(['name' => 'Altar A']);
        Destination::factory()->create(['name' => 'Dock C']);

        $this->assertEquals(['Altar A', 'Cafe B', 'Dock C'], $this->namesOn('/places')->all());
    }

    public function test_rating_sort_puts_the_best_first_and_unrated_places_last(): void
    {
        $good = Destination::factory()->create(['name' => 'Good']);
        $best = Destination::factory()->create(['name' => 'Best']);
        Destination::factory()->create(['name' => 'A New Place']);   // no reviews

        $this->review($good, 3);
        $this->review($best, 5);
        $this->review($best, 4);

        $this->assertEquals(['Best', 'Good', 'A New Place'], $this->namesOn('/places?sort=rating')->all());
    }

    public function test_rating_ties_go_to_the_place_with_more_reviews(): void
    {
        $one = Destination::factory()->create(['name' => 'A One Review']);
        $two = Destination::factory()->create(['name' => 'B Two Reviews']);

        $this->review($one, 4);
        $this->review($two, 4);
        $this->review($two, 4);

        $this->assertEquals(['B Two Reviews', 'A One Review'], $this->namesOn('/places?sort=rating')->all());
    }

    public function test_nonsense_in_the_address_bar_is_ignored_instead_of_crashing(): void
    {
        Destination::factory()->count(2)->create();

        $response = $this->get('/places?q[]=x&type[]=1&interests=abc&budget=-1&sort[]=y&page=zzz')->assertOk();

        $this->assertCount(2, $response->viewData('places'));
        $this->assertSame(
            ['q' => '', 'type' => null, 'interests' => [], 'budget' => null, 'sort' => 'name'],
            $response->viewData('filters'),
        );
    }

    public function test_unknown_ids_and_values_are_ignored(): void
    {
        Destination::factory()->count(2)->create();

        $response = $this->get('/places?type=99999&interests[]=99999&budget=3&sort=random')->assertOk();

        $this->assertCount(2, $response->viewData('places'));
        $this->assertSame([], $response->viewData('activeFilters'));
    }

    public function test_only_types_and_interests_with_live_places_are_offered(): void
    {
        $used = Category::factory()->create(['name' => 'Used Type']);
        $onlyPending = Category::factory()->create(['name' => 'Pending Type']);
        Category::factory()->create(['name' => 'Empty Type']);

        $liveInterest = Interest::factory()->create(['name' => 'Live Interest']);
        $pendingInterest = Interest::factory()->create(['name' => 'Pending Interest']);

        Destination::factory()->for($used, 'category')->create()->interests()->attach($liveInterest);
        Destination::factory()->pending()->for($onlyPending, 'category')->create()->interests()->attach($pendingInterest);

        $response = $this->get('/places')->assertOk();

        $this->assertEquals(['Used Type'], $response->viewData('types')->pluck('name')->all());
        $this->assertEquals(['Live Interest'], $response->viewData('interests')->pluck('name')->all());
    }

    public function test_results_are_paged_and_page_links_keep_the_filters(): void
    {
        $food = Interest::factory()->create();
        Destination::factory()->count(14)->create()->each(fn ($place) => $place->interests()->attach($food));

        $response = $this->get("/places?interests[]={$food->id}")->assertOk();
        $places = $response->viewData('places');

        $this->assertCount(12, $places);
        $this->assertSame(14, $places->total());
        $response->assertSee('1–12 of 14 places');
        $this->assertStringContainsString('interests', urldecode($places->nextPageUrl()));

        $this->assertCount(2, $this->namesOn("/places?interests[]={$food->id}&page=2"));
    }

    public function test_each_active_filter_links_to_the_search_without_it(): void
    {
        $nature = Interest::factory()->create(['name' => 'Nature']);
        $food = Interest::factory()->create(['name' => 'Food']);
        Destination::factory()->create()->interests()->attach([$nature->id, $food->id]);

        $chips = collect($this->get("/places?q=lake&interests[]={$nature->id}&interests[]={$food->id}&budget=1")
            ->assertOk()
            ->viewData('activeFilters'))
            ->keyBy('label');

        $this->assertEqualsCanonicalizing(['“lake”', 'Food', 'Nature', 'Up to ₱'], $chips->keys()->all());

        // removing Nature keeps the search, Food and the budget
        parse_str((string) parse_url($chips['Nature']['url'], PHP_URL_QUERY), $query);
        $this->assertEquals(['q' => 'lake', 'interests' => [(string) $food->id], 'budget' => '1'], $query);
    }

    public function test_the_empty_states(): void
    {
        $this->get('/places')->assertOk()->assertSee('No places yet');

        Destination::factory()->create(['name' => 'Something']);

        $this->get('/places?q=nothing-like-this')
            ->assertOk()
            ->assertSee('No places match')
            ->assertSee('Clear all filters');
    }

    public function test_the_explore_link_opens_the_directory(): void
    {
        $this->get('/')->assertOk()->assertSee('href="' . route('places.index') . '"', false);
    }

    // A review from a new visitor (one review per visitor per place)
    private function review(Destination $place, int $rating): void
    {
        Review::create([
            'user_id' => User::factory()->create()->id,
            'destination_id' => $place->id,
            'rating' => $rating,
        ]);
    }
}
