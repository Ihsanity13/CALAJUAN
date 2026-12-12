<?php

namespace Tests\Feature;

use App\Exceptions\FriendlyErrors;
use App\Exceptions\UploadFailed;
use App\Models\Category;
use App\Models\Destination;
use App\Models\OwnerVerification;
use App\Models\User;
use App\Services\AvatarService;
use App\Services\OwnerVerificationService;
use App\Support\Media;
use Illuminate\Database\QueryException;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

// When storage, the database or the timing fails: nothing half-saved, and plain words.
class ErrorHandlingTest extends TestCase
{
    use RefreshDatabase;

    // A disk that refuses every file, the way Supabase does when it's down:
    // Laravel answers false instead of failing
    private function breakDisk(string $name): void
    {
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('putFileAs', 'delete', 'deleteDirectory')->andReturn(false);
        $disk->shouldReceive('exists')->andThrow(new \RuntimeException('storage is down'));
        Storage::set($name, $disk);
    }

    public function test_a_refused_profile_photo_keeps_the_old_one(): void
    {
        $this->breakDisk(Media::photosDisk());
        $user = User::factory()->create();
        $user->forceFill(['avatar_path' => 'avatars/1/old.jpg'])->save();

        $this->actingAs($user)->from('/account')
            ->post('/account/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 200, 200)])
            ->assertRedirect('/account')->assertSessionHas('error', UploadFailed::MESSAGE);

        $this->assertSame('avatars/1/old.jpg', $user->fresh()->avatar_path);
        $this->get('/account')->assertSee('so nothing was changed');
    }

    public function test_the_app_hears_about_a_refused_photo(): void
    {
        $this->breakDisk(Media::photosDisk());

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->post('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 200, 200)])
            ->assertStatus(503)->assertExactJson(['message' => UploadFailed::MESSAGE]);
    }

    public function test_a_permit_that_cannot_be_stored_is_not_sent_for_approval(): void
    {
        $this->breakDisk(Media::documentsDisk());
        $owner = User::factory()->create(['role' => 'owner']);

        try {
            app(OwnerVerificationService::class)->submit($owner, ['registration_number' => '1'], UploadedFile::fake()->create('permit.pdf', 10));
            $this->fail('The failed upload went unnoticed.');
        } catch (UploadFailed) {
            $this->assertSame(0, OwnerVerification::count());
        }
    }

    public function test_removing_a_photo_works_while_storage_is_down(): void
    {
        $this->breakDisk(Media::photosDisk());
        $user = User::factory()->create();
        $user->forceFill(['avatar_path' => 'avatars/1/old.jpg'])->save();

        app(AvatarService::class)->remove($user);

        $this->assertNull($user->fresh()->avatar_path);
    }

    public function test_a_document_says_when_storage_is_down(): void
    {
        $this->breakDisk(Media::documentsDisk());
        $owner = User::factory()->create(['role' => 'owner']);
        $verification = app(OwnerVerificationService::class)->startDraft($owner, ['business_name' => 'Kusina', 'business_phone' => '0917']);
        $verification->forceFill(['document_path' => 'x.pdf'])->save();

        $this->actingAs(User::factory()->create(['role' => 'admin']), 'sanctum')
            ->getJson("/api/v1/admin/approvals/owners/{$verification->id}/document")
            ->assertStatus(503)->assertJsonPath('message', "We can't open the document right now. Try again in a minute.");
    }

    public function test_a_decision_made_twice_says_so(): void
    {
        $place = Destination::create(['name' => 'Falls', 'category_id' => Category::create(['name' => 'Nature'])->id, 'latitude' => 14.1, 'longitude' => 121.3]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post("/admin/approvals/places/{$place->id}/approve")
            ->assertStatus(409)->assertSee('already decided');
    }

    public function test_the_second_of_two_identical_saves_is_explained(): void
    {
        $twice = function () {
            Category::create(['name' => 'Cafe']);
            DB::transaction(fn () => Category::create(['name' => 'cafe']));
        };
        Route::middleware('web')->post('/_test/twice', $twice);
        Route::post('/api/_test/twice', $twice);

        $this->from('/login')->post('/_test/twice', ['password' => 'secret'])
            ->assertRedirect('/login')->assertSessionHas('error', FriendlyErrors::ALREADY_SAVED)
            ->assertSessionMissing('_old_input.password');
        Category::query()->delete();
        $this->postJson('/api/_test/twice')->assertStatus(409)->assertJsonPath('message', FriendlyErrors::ALREADY_SAVED);
    }

    public function test_a_database_that_is_down_is_a_503_not_a_crash(): void
    {
        $down = fn () => throw new QueryException('pgsql', 'select 1', [], new \PDOException('could not connect', 7));
        Route::middleware('web')->get('/_test/down', $down);
        Route::get('/api/_test/down', $down);

        $this->get('/_test/down')->assertStatus(503)->assertSee('reach our records')->assertDontSee('Log in');
        $this->getJson('/api/_test/down')->assertStatus(503)->assertJsonPath('message', FriendlyErrors::DATABASE_DOWN);
    }

    public function test_a_nonsense_filter_opens_the_page_without_it(): void
    {
        $this->actingAs(User::factory()->create());

        // Twice: the second time "back" would be this same address, round and round
        $this->get('/saved?list=nonsense')->assertRedirect('/saved');
        $this->get('/saved?list=nonsense')->assertRedirect('/saved');
        $this->get('/saved')->assertOk();
    }

    public function test_the_api_never_shows_technical_messages(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/_test/bug', fn () => throw new \LogicException('secret detail'));

        $this->getJson('/api/_test/bug')->assertStatus(500)
            ->assertExactJson(['message' => 'Something went wrong on our side. Try again in a moment.']);
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/v1/places/999999')->assertNotFound()
            ->assertExactJson(['message' => "This isn't available any more."]);
    }

    public function test_too_much_at_once_shows_the_413_page(): void
    {
        $this->call('POST', '/account/photo', server: ['CONTENT_LENGTH' => 10 ** 10])
            ->assertStatus(413)->assertSee('Those files are too big')->assertSee('Go back');
    }
}
