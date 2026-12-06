<?php

namespace App\Http\Controllers;

use App\Models\Destination;
use App\Services\SavedPlaces;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

// SAVED PLACES: the visitor's "Want to go" and "Been there" lists, with search,
// a type filter, sorting and a private note on each place.
// Stored in the favorites table (User::favorites(), App\Models\Favorite).
class SavedPlaceController extends Controller
{
    public function index(Request $request, SavedPlaces $saved): View
    {
        $filters = $request->validate([
            'list' => ['nullable', 'in:want,visited'],
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'sort' => ['nullable', 'in:' . implode(',', array_keys(SavedPlaces::SORTS))],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-180,180'],
        ]);
        $filters['list'] ??= 'want';
        $user = $request->user();

        return view('user.saved', [
            'places' => $saved->list($user, $filters),
            'filters' => $filters,
            'counts' => $saved->counts($user) + ['plans' => $user->tripPlans()->count()],
            'categories' => $saved->categories($user),
            // "Nearest" without a location falls back to "recent"; the page says so
            'sortIgnored' => ($filters['sort'] ?? null) === 'distance' && ! isset($filters['lat']),
        ]);
    }

    // Move between the lists ("Been there" / "Want to go") or change the note
    public function update(Request $request, Destination $destination, SavedPlaces $saved): RedirectResponse
    {
        $data = $request->validate([
            'visited' => ['sometimes', 'boolean'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        abort_unless($saved->update($request->user(), $destination, $data), 404);

        $message = match (true) {
            array_key_exists('visited', $data) && $data['visited'] => 'Moved "' . $destination->name . '" to Been there.',
            array_key_exists('visited', $data) => 'Moved "' . $destination->name . '" back to Want to go.',
            default => 'Your note is saved.',
        };

        return back()->with('success', $message);
    }

    // Save the place, or un-save it if it's already saved (one button does both)
    public function toggle(Request $request, Destination $destination): RedirectResponse
    {
        // Only live places can be saved
        abort_unless($destination->isApproved(), 404);

        // toggle(): attaches the row if it's missing, removes it if it's there.
        // The unique (user_id, destination_id) index means it can never be saved twice.
        $result = $request->user()->favorites()->toggle($destination->id);
        $saved = ! empty($result['attached']);

        return back()->with('success', $saved
            ? 'Saved "' . $destination->name . '". Find it under Saved.'
            : 'Removed "' . $destination->name . '" from your saved places.');
    }
}
