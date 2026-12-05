<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

// REVIEWS: visitors write, edit and delete their own; admins can remove any.
class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private function reviewUrl(Destination $place): string
    {
        return "/destinations/{$place->id}/review";
    }

    private function reviewBy(User $user, Destination $place, int $rating = 4, ?string $comment = 'Nice'): Review
    {
        return Review::create(['user_id' => $user->id, 'destination_id' => $place->id, 'rating' => $rating, 'comment' => $comment]);
    }

    // ---- Writing ----

    public function test_a_visitor_can_post_a_review(): void
    {
        $place = Destination::factory()->create();
        $visitor = User::factory()->create();

        $this->actingAs($visitor)
            ->post($this->reviewUrl($place), ['rating' => 5, 'comment' => 'Lovely springs!'])
            ->assertRedirect(route('destinations.show', $place) . '#reviews')
            ->assertSessionHas('success', 'Thanks! Your review is posted.');

        $this->assertDatabaseHas('reviews', [
            'user_id' => $visitor->id, 'destination_id' => $place->id, 'rating' => 5, 'comment' => 'Lovely springs!',
        ]);
    }

    public function test_the_comment_is_optional(): void
    {
        $place = Destination::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post($this->reviewUrl($place), ['rating' => 3, 'comment' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull(Review::first()->comment);
    }

    public function test_a_rating_from_1_to_5_is_required(): void
    {
        $place = Destination::factory()->create();
        $this->actingAs(User::factory()->create());

        foreach ([null, 0, 6, 'great'] as $rating) {
            $this->post($this->reviewUrl($place), ['rating' => $rating])
                ->assertRedirect(route('destinations.show', $place) . '#write-review')
                ->assertSessionHasErrors(['rating' => 'Pick a star rating from 1 to 5.']);
        }

        $this->assertSame(0, Review::count());
    }

    public function test_the_comment_has_a_length_limit(): void
    {
        $place = Destination::factory()->create();

        $this->actingAs(User::factory()->create())
            ->post($this->reviewUrl($place), ['rating' => 4, 'comment' => str_repeat('a', 1001)])
            ->assertSessionHasErrors('comment');
    }

    public function test_one_review_per_visitor_per_place(): void
    {
        $place = Destination::factory()->create();
        $visitor = User::factory()->create();
        $this->reviewBy($visitor, $place, 2);

        $this->actingAs($visitor)
            ->post($this->reviewUrl($place), ['rating' => 5])
            ->assertRedirect(route('destinations.show', $place) . '#reviews');

        $this->assertSame(1, Review::count());
        $this->assertSame(2, Review::first()->rating);   // the first one is untouched
    }

    public function test_the_author_comes_from_the_login_not_the_form(): void
    {
        $place = Destination::factory()->create();
        $visitor = User::factory()->create();
        $someoneElse = User::factory()->create();

        $this->actingAs($visitor)->post($this->reviewUrl($place), [
            'rating' => 1, 'user_id' => $someoneElse->id, 'destination_id' => 999,
        ]);

        $this->assertDatabaseHas('reviews', ['user_id' => $visitor->id, 'destination_id' => $place->id]);
        $this->assertDatabaseMissing('reviews', ['user_id' => $someoneElse->id]);
    }

    public function test_places_that_arent_live_cant_be_reviewed(): void
    {
        $place = Destination::factory()->pending()->create();

        $this->actingAs(User::factory()->create())
            ->post($this->reviewUrl($place), ['rating' => 5])
            ->assertNotFound();
    }

    public function test_only_visitors_can_review(): void
    {
        $place = Destination::factory()->create();

        $this->post($this->reviewUrl($place), ['rating' => 5])->assertRedirect(route('login'));
        $this->actingAs(User::factory()->owner()->create())->post($this->reviewUrl($place), ['rating' => 5])->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->post($this->reviewUrl($place), ['rating' => 5])->assertForbidden();

        $this->assertSame(0, Review::count());
    }

    // ---- Editing and deleting your own ----

    public function test_a_visitor_can_edit_their_review(): void
    {
        $place = Destination::factory()->create();
        $visitor = User::factory()->create();
        $this->reviewBy($visitor, $place, 2, 'Meh');

        $this->actingAs($visitor)
            ->put($this->reviewUrl($place), ['rating' => 5, 'comment' => 'Better the second time'])
            ->assertSessionHas('success', 'Your review is updated.');

        $this->assertDatabaseHas('reviews', ['user_id' => $visitor->id, 'rating' => 5, 'comment' => 'Better the second time']);
    }

    public function test_a_visitor_can_delete_their_review(): void
    {
        $place = Destination::factory()->create();
        $visitor = User::factory()->create();
        $this->reviewBy($visitor, $place);

        $this->actingAs($visitor)->delete($this->reviewUrl($place))->assertSessionHas('success', 'Your review is deleted.');

        $this->assertSame(0, Review::count());
    }

    public function test_editing_or_deleting_only_ever_touches_your_own_review(): void
    {
        $place = Destination::factory()->create();
        $author = User::factory()->create();
        $this->reviewBy($author, $place, 4, 'Original');

        // Someone without a review of this place gets a 404, and the author's review stays
        $stranger = User::factory()->create();
        $this->actingAs($stranger)->put($this->reviewUrl($place), ['rating' => 1])->assertNotFound();
        $this->actingAs($stranger)->delete($this->reviewUrl($place))->assertNotFound();

        $this->assertDatabaseHas('reviews', ['user_id' => $author->id, 'rating' => 4, 'comment' => 'Original']);
    }

    // ---- Admins ----

    public function test_admins_can_remove_any_review(): void
    {
        $place = Destination::factory()->create();
        $review = $this->reviewBy(User::factory()->create(['name' => 'Spammer']), $place);

        $this->actingAs(User::factory()->admin()->create())
            ->delete("/admin/reviews/{$review->id}")
            ->assertRedirect(route('destinations.show', $place) . '#reviews')
            ->assertSessionHas('success', 'The review by Spammer was removed.');

        $this->assertSame(0, Review::count());
    }

    public function test_only_admins_can_remove_other_peoples_reviews(): void
    {
        $review = $this->reviewBy(User::factory()->create(), Destination::factory()->create());

        $this->actingAs(User::factory()->create())->delete("/admin/reviews/{$review->id}")->assertForbidden();
        $this->actingAs(User::factory()->owner()->create())->delete("/admin/reviews/{$review->id}")->assertForbidden();

        $this->assertSame(1, Review::count());
    }

    // ---- The place page ----

    public function test_visitors_see_the_form_until_they_review(): void
    {
        $place = Destination::factory()->create();
        $visitor = User::factory()->create();

        $this->actingAs($visitor)->get(route('destinations.show', $place))
            ->assertSee('Been here? Rate it')
            ->assertSee('Post review')
            ->assertSee('Be the first to share what it was like.');

        $this->reviewBy($visitor, $place, 5, 'Loved the view');

        $this->get(route('destinations.show', $place))
            ->assertDontSee('Been here? Rate it')
            ->assertSee('Your review')
            ->assertSee('Loved the view')
            ->assertSee('Save changes')   // the edit form, inside the Edit panel
            ->assertSee(route('reviews.destroy', $place));
    }

    public function test_your_own_review_isnt_listed_twice(): void
    {
        $place = Destination::factory()->create();
        $visitor = User::factory()->create();
        $this->reviewBy($visitor, $place, 5, 'My unique words');
        $this->reviewBy(User::factory()->create(), $place, 3, 'Someone else');

        $response = $this->actingAs($visitor)->get(route('destinations.show', $place));

        // Shown once as a review (it's also pre-filled in the Edit form's text box, which is fine)
        $this->assertSame(1, substr_count($response->getContent(), '<p class="review-comment">My unique words'));
        $response->assertSee('Someone else');
    }

    public function test_owners_and_admins_dont_get_the_form_and_only_admins_get_remove(): void
    {
        $place = Destination::factory()->create();
        $this->reviewBy(User::factory()->create(), $place);

        $this->actingAs(User::factory()->owner()->create())->get(route('destinations.show', $place))
            ->assertDontSee('Been here? Rate it')
            ->assertDontSee('Remove review');

        $this->actingAs(User::factory()->admin()->create())->get(route('destinations.show', $place))
            ->assertDontSee('Been here? Rate it')
            ->assertSee('Remove review');
    }

    public function test_a_new_review_counts_toward_the_rating_everywhere(): void
    {
        $place = Destination::factory()->create(['name' => 'Rated Place']);
        $this->actingAs(User::factory()->create())->post($this->reviewUrl($place), ['rating' => 4]);
        $this->actingAs(User::factory()->create())->post($this->reviewUrl($place), ['rating' => 5]);

        $this->get(route('destinations.show', $place))->assertSee('4.5');
        $this->get('/places')->assertSee('4.5 (2)');
    }
}
