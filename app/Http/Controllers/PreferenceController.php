<?php

namespace App\Http\Controllers;

use App\Http\Requests\PreferencesRequest;
use App\Models\Category;
use App\Models\Interest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

// A VISITOR'S PREFERENCES: what they enjoy, the place types they like,
// their budget and how far they'd go. New visitors see this page right after
// signing up (they can skip it); later they edit it from their profile.
class PreferenceController extends Controller
{
    public function edit(Request $request): View
    {
        $user = $request->user();
        $user->load(['preference', 'preferredInterests:id', 'preferredCategories:id']);

        return view('user.preferences', [
            // "setup" = first time (no preferences saved yet): the page says
            // "Set your preferences" and offers "Skip for now"
            'isSetup' => $user->preference === null,
            'interests' => Interest::orderBy('name')->get(['id', 'name', 'color']),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'chosen' => [
                'interests' => $user->preferredInterests->pluck('id')->all(),
                'categories' => $user->preferredCategories->pluck('id')->all(),
                'budget' => $user->preference?->max_price_level,
                'distance' => $user->preference?->max_distance_km,
            ],
        ]);
    }

    public function update(PreferencesRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $wasSetup = ! $user->hasPreferences();

        // One transaction: the budget/distance row and both lists are saved together
        DB::transaction(function () use ($user, $data) {
            $user->preference()->updateOrCreate([], [
                'max_price_level' => $data['budget'] ?? null,
                'max_distance_km' => $data['distance'] ?? null,
            ]);

            // sync(): keeps exactly these ids, adding and removing rows as needed
            $user->preferredInterests()->sync($data['interests']);
            $user->preferredCategories()->sync($data['categories'] ?? []);
        });

        // First time: carry on to the place they clicked before signing up (or home).
        // Editing later: back to the profile, where the preferences are shown.
        return $wasSetup
            ? redirect()->intended(route('home'))->with('success', 'Preferences saved. You can change them anytime on your profile.')
            : redirect()->route('user.profile')->with('success', 'Your preferences are updated.');
    }

    // "Skip for now": nothing is saved; go where they were headed (or home).
    // The profile keeps reminding them until they set their preferences.
    public function skip(): RedirectResponse
    {
        return redirect()->intended(route('home'));
    }
}
