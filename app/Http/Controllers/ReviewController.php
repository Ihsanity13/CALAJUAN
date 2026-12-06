<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReviewRequest;
use App\Models\Destination;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// REVIEWS: visitors rate the places they've been to (1 to 5 stars, words optional).
// Each visitor has at most ONE review per place (a unique index in the database),
// so their own review is found by the place alone: no review id in the URL,
// and nobody can touch someone else's review by changing a number.
// Admins can remove any review (spam, insults) with destroyAsAdmin().
class ReviewController extends Controller
{
    public function store(ReviewRequest $request, Destination $destination): RedirectResponse
    {
        // Only live places can be reviewed
        abort_unless($destination->isApproved(), 404);

        $alreadyReviewed = $request->user()->reviews()->where('destination_id', $destination->id)->exists();

        if ($alreadyReviewed) {
            return $this->backToReviews($destination)
                ->with('success', 'You already reviewed this place. You can edit your review below.');
        }

        // user_id and destination_id come from the login and the URL, never from the form
        $request->user()->reviews()->create([
            'destination_id' => $destination->id,
            ...$request->validated(),
        ]);

        return $this->backToReviews($destination)
            ->with('success', 'Thanks! Your review is posted.');
    }

    public function update(ReviewRequest $request, Destination $destination): RedirectResponse
    {
        $this->ownReview($request, $destination)->update($request->validated());

        return $this->backToReviews($destination)
            ->with('success', 'Your review is updated.');
    }

    public function destroy(Request $request, Destination $destination): RedirectResponse
    {
        $this->ownReview($request, $destination)->delete();

        // Deleted from the profile's "My reviews": stay there
        $back = $request->input('from') === 'profile'
            ? redirect()->to(route('user.profile') . '#my-reviews')
            : $this->backToReviews($destination);

        return $back->with('success', 'Your review is deleted.');
    }

    // ADMINS: remove anyone's review
    public function destroyAsAdmin(Review $review): RedirectResponse
    {
        $review->delete();

        return $this->backToReviews($review->destination)
            ->with('success', 'The review by ' . $review->user->name . ' was removed.');
    }

    // The visitor's own review of this place, or a 404 if they haven't written one
    private function ownReview(Request $request, Destination $destination): Review
    {
        return $request->user()->reviews()->where('destination_id', $destination->id)->firstOrFail();
    }

    private function backToReviews(Destination $destination): RedirectResponse
    {
        return redirect()->to(route('destinations.show', $destination) . '#reviews');
    }
}
