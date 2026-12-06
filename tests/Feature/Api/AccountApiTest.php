<?php

namespace Tests\Feature\Api;

use App\Models\Destination;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// ACCOUNT SETTINGS AND THE PROFILE IN THE APP. These log in with real tokens
// (not Sanctum::actingAs), so "this phone stays logged in" can be checked.
class AccountApiTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $user, string $name = 'phone'): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken($name)->plainTextToken];
    }

    public function test_changing_name_and_email(): void
    {
        $user = User::factory()->create();
        User::factory()->create(['email' => 'taken@example.com']);
        $auth = $this->tokenFor($user);

        $this->putJson('/api/v1/me', ['name' => 'X', 'email' => 'taken@example.com'], $auth)
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Another account already uses this email.');

        $this->putJson('/api/v1/me', ['name' => 'Ana', 'email' => 'ana@example.com'], $auth)
            ->assertOk()
            ->assertJsonPath('data.name', 'Ana')
            ->assertJsonPath('data.email', 'ana@example.com');
    }

    public function test_changing_the_password_keeps_this_phone_only(): void
    {
        $user = User::factory()->create();
        $this->tokenFor($user, 'other phone');
        $auth = $this->tokenFor($user);

        $this->putJson('/api/v1/me/password', [
            'current_password' => 'nope', 'password' => 'newpassword1', 'password_confirmation' => 'newpassword1',
        ], $auth)->assertUnprocessable()->assertJsonValidationErrors('current_password');

        $this->putJson('/api/v1/me/password', [
            'current_password' => 'password', 'password' => 'newpassword1', 'password_confirmation' => 'newpassword1',
        ], $auth)->assertOk();

        $this->assertTrue(Hash::check('newpassword1', $user->fresh()->password));
        $this->assertSame(['phone'], $user->tokens()->pluck('name')->all());
    }

    public function test_photo_upload_and_removal(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $auth = $this->tokenFor($user);

        $this->getJson('/api/v1/me', $auth)->assertJsonPath('data.avatar_url', null);

        $url = $this->postJson('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 200, 200)], $auth)
            ->assertOk()
            ->json('data.avatar_url');
        $this->assertStringContainsString('storage/avatars/' . $user->id . '/', $url);

        $this->deleteJson('/api/v1/me/photo', [], $auth)->assertOk()->assertJsonPath('data.avatar_url', null);
    }

    public function test_a_visitor_can_delete_their_account(): void
    {
        $user = User::factory()->create();
        $auth = $this->tokenFor($user);

        $this->deleteJson('/api/v1/me', ['password' => 'wrong'], $auth)->assertUnprocessable();
        $this->deleteJson('/api/v1/me', ['password' => 'password'], $auth)->assertOk();

        $this->assertModelMissing($user);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_owners_cannot_delete_their_account_themselves(): void
    {
        $owner = User::factory()->owner()->create();

        $this->deleteJson('/api/v1/me', ['password' => 'password'], $this->tokenFor($owner))->assertForbidden();
        $this->assertModelExists($owner);
    }

    public function test_the_profile_has_counts_and_reviews(): void
    {
        $user = User::factory()->create();
        $live = Destination::factory()->create(['name' => 'Bunot Lake']);
        $gone = Destination::factory()->create();
        $user->favorites()->attach($live, ['visited_at' => now()]);
        $user->favorites()->attach(Destination::factory()->create());
        Review::create(['user_id' => $user->id, 'destination_id' => $live->id, 'rating' => 5, 'comment' => 'Lovely']);
        Review::create(['user_id' => $user->id, 'destination_id' => $gone->id, 'rating' => 2]);
        $gone->forceFill(['status' => Destination::STATUS_PENDING])->save();

        $response = $this->getJson('/api/v1/profile', $this->tokenFor($user))
            ->assertOk()
            ->assertJsonPath('data.counts', ['want' => 1, 'visited' => 1, 'reviews' => 2])
            ->assertJsonCount(2, 'data.reviews');

        $reviews = collect($response->json('data.reviews'))->keyBy('place.id');
        $this->assertTrue($reviews[$live->id]['place_is_live']);
        $this->assertSame('Bunot Lake', $reviews[$live->id]['place']['name']);
        $this->assertFalse($reviews[$gone->id]['place_is_live']);
    }
}
