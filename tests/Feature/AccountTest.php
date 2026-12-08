<?php

namespace Tests\Feature;

use App\Models\Destination;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// THE PROFILE PAGE and ACCOUNT SETTINGS on the website: name and email,
// password, profile photo, deleting the account, and the visitor's reviews.
class AccountTest extends TestCase
{
    use RefreshDatabase;

    // ---- Profile ----

    public function test_the_profile_lists_your_reviews(): void
    {
        $visitor = User::factory()->create(['name' => 'Ana Reyes']);
        $place = Destination::factory()->create(['name' => 'Bunot Lake']);
        Review::create(['user_id' => $visitor->id, 'destination_id' => $place->id, 'rating' => 4, 'comment' => 'Calm and green']);

        $this->actingAs($visitor)->get('/profile')
            ->assertOk()
            ->assertSee('Ana Reyes')
            ->assertSee('AR')                 // initials, no photo yet
            ->assertSee('Bunot Lake')
            ->assertSee('Calm and green');
    }

    public function test_deleting_a_review_from_the_profile_returns_there(): void
    {
        $visitor = User::factory()->create();
        $place = Destination::factory()->create();
        Review::create(['user_id' => $visitor->id, 'destination_id' => $place->id, 'rating' => 4]);

        $this->actingAs($visitor)
            ->delete("/destinations/{$place->id}/review", ['from' => 'profile'])
            ->assertRedirect(route('user.profile') . '#my-reviews');
    }

    // ---- Name and email ----

    public function test_everyone_can_open_the_settings(): void
    {
        foreach ([User::factory()->create(), User::factory()->owner()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->get('/account')->assertOk()->assertSee('Account settings');
        }
        auth()->logout();
        $this->get('/account')->assertRedirect(route('login'));
    }

    public function test_changing_name_and_email(): void
    {
        $user = User::factory()->create();
        $taken = User::factory()->create(['email' => 'taken@example.com']);

        $this->actingAs($user)->put('/account', ['name' => 'New Name', 'email' => 'taken@example.com'])
            ->assertSessionHasErrors(['email' => 'Another account already uses this email.']);

        $this->put('/account', ['name' => 'New Name', 'email' => 'new@example.com'])
            ->assertSessionHas('success', 'Saved. We sent a link to new@example.com: open it to confirm your new email.');
        $this->assertSame('new@example.com', $user->fresh()->email);

        // Keeping your own email is fine
        $this->put('/account', ['name' => 'Again', 'email' => 'new@example.com'])->assertSessionHasNoErrors();
    }

    // ---- Password ----

    public function test_changing_the_password_logs_out_the_phone_app(): void
    {
        $user = User::factory()->create();
        $user->createToken('phone');

        $this->actingAs($user)->put('/account/password', [
            'current_password' => 'wrong', 'password' => 'newpassword1', 'password_confirmation' => 'newpassword1',
        ])->assertSessionHasErrors(['current_password' => "That isn't your current password."]);

        $this->put('/account/password', [
            'current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short',
        ])->assertSessionHasErrors('password');

        $this->put('/account/password', [
            'current_password' => 'password', 'password' => 'newpassword1', 'password_confirmation' => 'newpassword1',
        ])->assertSessionHas('success', 'Your password is changed.');

        $this->assertTrue(Hash::check('newpassword1', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->assertAuthenticatedAs($user);
    }

    // ---- Photo ----

    public function test_uploading_and_removing_a_photo(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)->post('/account/photo', ['photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('photo');
        $this->post('/account/photo', ['photo' => UploadedFile::fake()->image('tiny.jpg', 40, 40)])
            ->assertSessionHasErrors('photo');

        $this->post('/account/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)])
            ->assertSessionHas('success', 'Your profile photo is updated.');
        $first = $user->fresh()->avatar_path;
        Storage::disk('public')->assertExists($first);

        // A new photo replaces the old file
        $this->post('/account/photo', ['photo' => UploadedFile::fake()->image('me2.png', 300, 300)]);
        $second = $user->fresh()->avatar_path;
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->delete('/account/photo')->assertSessionHas('success', 'Your profile photo is removed.');
        $this->assertNull($user->fresh()->avatar_path);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_the_photo_shows_next_to_reviews(): void
    {
        $user = User::factory()->create(['avatar_path' => 'avatars/1/me.jpg']);
        $place = Destination::factory()->create();
        Review::create(['user_id' => $user->id, 'destination_id' => $place->id, 'rating' => 5]);

        $this->actingAs(User::factory()->create())->get(route('destinations.show', $place))
            ->assertOk()
            ->assertSee('storage/avatars/1/me.jpg');
    }

    // ---- Deleting the account ----

    public function test_a_visitor_can_delete_their_account(): void
    {
        Storage::fake('public');
        $visitor = User::factory()->create(['avatar_path' => 'avatars/x/me.jpg']);
        Storage::disk('public')->put('avatars/' . $visitor->id . '/me.jpg', 'x');
        $place = Destination::factory()->create();
        $visitor->favorites()->attach($place);
        Review::create(['user_id' => $visitor->id, 'destination_id' => $place->id, 'rating' => 4]);

        $this->actingAs($visitor)->delete('/account', ['password' => 'wrong'])
            ->assertSessionHasErrorsIn('deleteAccount', 'password');
        $this->assertModelExists($visitor);

        $this->delete('/account', ['password' => 'password'])
            ->assertRedirect(route('home'))
            ->assertSessionHas('success');

        $this->assertGuest();
        $this->assertModelMissing($visitor);
        $this->assertDatabaseMissing('reviews', ['user_id' => $visitor->id]);
        $this->assertDatabaseMissing('favorites', ['user_id' => $visitor->id]);
        Storage::disk('public')->assertMissing('avatars/' . $visitor->id . '/me.jpg');
    }

    public function test_owners_and_admins_cannot_delete_their_account_themselves(): void
    {
        foreach ([User::factory()->owner()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->get('/account')->assertDontSee('Delete my account');
            $this->delete('/account', ['password' => 'password'])->assertForbidden();
            $this->assertModelExists($user);
        }
    }
}
