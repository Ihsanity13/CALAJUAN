<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Destination;
use App\Models\Interest;
use App\Services\NearbyFood;
use App\Services\RouteService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;

// PUBLIC destination pages (the admin's add/edit/delete live in Admin\DestinationController).
class DestinationController extends Controller
{
    // The sort choices on /places: the value in the URL => the words shown
    public const SORTS = Destination::SORTS;

    // How many cards per page
    private const PER_PAGE = 12;

    // THE PLACES DIRECTORY (/places): every approved place, with search, filters and sorting.
    // Everything comes from the URL (?q=lake&type=3&interests[]=1&budget=2&sort=rating),
    // so a filtered list can be bookmarked or shared, and the Back button works.
    public function index(Request $request): View
    {
        // Only offer choices that lead somewhere: types and interests
        // that at least one approved place has.
        $types = Category::whereHas('destinations', fn ($q) => $q->approved())
            ->orderBy('name')
            ->get(['id', 'name']);

        $interests = Interest::whereHas('destinations', fn ($q) => $q->approved())
            ->orderBy('name')
            ->get(['id', 'name', 'color']);

        // READ THE FILTERS. Values that don't make sense (a type that doesn't exist,
        // ?budget=9, ?sort=hack) are simply ignored instead of showing an error:
        // it's a search page, so the worst case is an unfiltered list.
        // text(): the value as a string, or '' when it's missing or isn't text
        // (someone could type ?q[]=x in the address bar)
        $text = fn (string $key): string => is_string($value = $request->query($key)) ? trim($value) : '';

        $keyword = Str::limit($text('q'), 100, '');

        $typeId = (int) $text('type');
        $typeId = $types->contains('id', $typeId) ? $typeId : null;

        $chosenInterests = (array) $request->query('interests', []);
        $interestIds = array_values(array_intersect(
            $interests->pluck('id')->all(),
            array_map('intval', array_filter($chosenInterests, 'is_string')),
        ));

        $budget = $text('budget');
        $budget = ctype_digit($budget) && array_key_exists((int) $budget, Destination::BUDGET_CHOICES)
            ? (int) $budget
            : null;

        $sort = array_key_exists($text('sort'), self::SORTS) ? $text('sort') : 'name';

        // THE QUERY: approved places only, then each filter (empty filters do nothing)
        $query = Destination::with(['category', 'primaryImage', 'interests'])
            ->withAvg('reviews', 'rating')
            ->withCount('reviews')
            ->approved()
            ->search($keyword)
            ->ofType($typeId)
            ->withAnyInterest($interestIds)
            ->withinBudget($budget);

        // Name, or best rated first (Destination::scopeDirectorySort)
        $places = $query->directorySort($sort)
            ->paginate(self::PER_PAGE)
            ->withQueryString();   // page links keep the filters

        // The current search as URL parameters, leaving out the defaults
        // so the address stays short (/places?type=3, not /places?q=&type=3&sort=name)
        $params = array_filter([
            'q' => $keyword !== '' ? $keyword : null,
            'type' => $typeId,
            'interests' => $interestIds ?: null,
            'budget' => $budget,   // 0 (Free) is a real choice, so only null is dropped
            'sort' => $sort !== 'name' ? $sort : null,
        ], fn ($value) => $value !== null);

        return view('destinations.index', [
            'places' => $places,
            'types' => $types,
            'interests' => $interests,
            'filters' => [
                'q' => $keyword,
                'type' => $typeId,
                'interests' => $interestIds,
                'budget' => $budget,
                'sort' => $sort,
            ],
            'activeFilters' => $this->activeFilters($params, $types, $interests),
            // Filters inside the collapsible panel (experiences + budget),
            // for the "Filters (2)" button on phones
            'panelFilterCount' => count($interestIds) + ($budget !== null ? 1 : 0),
        ]);
    }

    // THE "YOU SEARCHED FOR" CHIPS above the results: one per filter that's on,
    // each with the link to the same search without it (the × removes it).
    // Returns [['label' => 'Nature', 'url' => '/places?budget=1'], ...]
    private function activeFilters(array $params, Collection $types, Collection $interests): array
    {
        $without = fn (array $changes) => route('places.index', array_filter(
            array_merge($params, $changes),
            fn ($value) => $value !== null && $value !== [],
        ));

        $chips = [];

        if (isset($params['q'])) {
            $chips[] = ['label' => '“' . $params['q'] . '”', 'url' => $without(['q' => null])];
        }

        if (isset($params['type'])) {
            $chips[] = ['label' => $types->firstWhere('id', $params['type'])->name, 'url' => $without(['type' => null])];
        }

        foreach ($params['interests'] ?? [] as $id) {
            $chips[] = [
                'label' => $interests->firstWhere('id', $id)->name,
                'url' => $without(['interests' => array_values(array_diff($params['interests'], [$id]))]),
            ];
        }

        if (isset($params['budget'])) {
            $chips[] = ['label' => Destination::BUDGET_CHOICES[$params['budget']][0], 'url' => $without(['budget' => null])];
        }

        return $chips;
    }

    // Show one destination: photos, details, map and reviews.
    // If the id in the URL doesn't exist, route model binding already answered 404.
    public function show(Destination $destination, NearbyFood $nearbyFood): View|RedirectResponse
    {
        // A place that isn't approved yet acts as if it doesn't exist (404),
        // except for its owner and the admins, who see a preview (DestinationPolicy::view).
        abort_unless(Gate::allows('view', $destination), 404);

        // Business owners' accounts are for their own places: other places send
        // them back to My places. (Admins open every place, to moderate it.)
        $user = auth()->user();
        if ($user?->isOwner() && $destination->owner_id !== $user->id) {
            return redirect()->route('owner.places.index');
        }

        // load() = eager loading: everything the page needs, in a few queries
        // instead of one query per photo or review (the N+1 problem).
        $destination->load([
            'category',
            'images',
            'interests',
            'hours',
            // newest reviews first, each with its author's name
            'reviews' => fn ($query) => $query->latest()->with('user:id,name,avatar_path'),
        ]);

        // Average rating from our PostgreSQL function destination_avg_rating()
        // (see the 2026_10_14 migration). It returns NULL when there are no reviews yet.
        $averageRating = DB::scalar('SELECT destination_avg_rating(?)', [$destination->id]);

        // REVIEWS: only visitors write them, and only for live places.
        // Their own review (if any) shows on its own, with Edit and Delete,
        // so it's left out of the list of everyone else's.
        $canReview = $user?->role === 'user' && $destination->isApproved();
        $myReview = $canReview ? $destination->reviews->firstWhere('user_id', $user->id) : null;

        return view('destinations.show', [
            'destination' => $destination,
            'averageRating' => $averageRating !== null ? (float) $averageRating : null,
            'reviewCount' => $destination->reviews->count(),
            'canReview' => $canReview,
            'myReview' => $myReview,
            'otherReviews' => $myReview
                ? $destination->reviews->reject(fn ($review) => $review->is($myReview))
                : $destination->reviews,
            // Only visitors (role 'user') can save; null = no Save button for owners and admins
            'isSaved' => auth()->user()?->role === 'user'
                ? auth()->user()->favorites()->whereKey($destination->id)->exists()
                : null,
            // In-app directions need a TomTom key (.env TOMTOM_API_KEY); without one,
            // the page keeps just the Google Maps button
            'directionsEnabled' => app(RouteService::class)->isConfigured(),
            // The food pop-up: on a food place, other food that fits the visitor's
            // preferences; on any other place, "Hungry?" and the food nearby
            'foodBanner' => $this->foodBanner($destination, $nearbyFood),
        ]);
    }

    // null = no pop-up (a place in review, no food around, or an owner or admin
    // looking: the pop-up is for visitors)
    private function foodBanner(Destination $destination, NearbyFood $nearbyFood): ?array
    {
        $user = auth()->user();
        if (! $destination->isApproved() || $user?->isAdmin() || $user?->isOwner()) {
            return null;
        }

        $banner = $nearbyFood->isFood($destination)
            ? ['mode' => 'alternatives', ...$nearbyFood->alternatives($destination, auth()->user())]
            : ['mode' => 'hungry', 'places' => $nearbyFood->near($destination), 'matched' => false,
                'radius_km' => NearbyFood::RADIUS_KM, 'has_preferences' => false];

        return $banner['places']->isEmpty() ? null : $banner;
    }
}
