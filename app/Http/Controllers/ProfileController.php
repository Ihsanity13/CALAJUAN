<?php

namespace App\Http\Controllers;

use App\Services\SavedPlaces;
use Illuminate\Http\Request;
use Illuminate\View\View;

// A VISITOR'S PROFILE: who they are, their numbers (want to go, been there,
// reviews), their preferences and every review they wrote.
// Their saved places have their own page (SavedPlaceController).
class ProfileController extends Controller
{
    public function show(Request $request, SavedPlaces $saved): View
    {
        $user = $request->user()->load(['preference', 'preferredInterests', 'preferredCategories']);

        // Newest first. Reviews of places taken offline stay listed, without a link.
        $reviews = $user->reviews()
            ->with(['destination' => fn ($query) => $query->with(['category', 'primaryImage'])])
            ->latest()
            ->latest('id')
            ->get();

        return view('user.profile', [
            'user' => $user,
            'counts' => $saved->counts($user),
            'reviews' => $reviews,
        ]);
    }
}
