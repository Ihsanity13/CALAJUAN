<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Destination;
use App\Models\DestinationChange;
use App\Models\Interest;
use App\Models\OwnerVerification;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// ADMINS IN THE APP: the dashboard, place types, interests, all places,
// the approval queue, and removing reviews.
class AdminApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
        Sanctum::actingAs($this->admin);
    }

    public function test_the_dashboard_numbers(): void
    {
        Destination::factory()->count(2)->create();
        Destination::factory()->create(['is_featured' => true]);
        Destination::factory()->pending()->create();

        $this->getJson('/api/v1/admin/dashboard')
            ->assertOk()
            ->assertJsonPath('data.places.live', 3)
            ->assertJsonPath('data.places.pending', 1)
            ->assertJsonPath('data.places.featured', 1)
            ->assertJsonPath('data.waiting_for_approval', 1);
    }

    public function test_managing_place_types(): void
    {
        $id = $this->postJson('/api/v1/admin/categories', ['name' => 'Farm Stay'])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/admin/categories', ['name' => 'farm stay'])->assertJsonValidationErrors('name');

        $this->putJson("/api/v1/admin/categories/{$id}", ['name' => 'Farm Resort'])->assertOk()->assertJsonPath('data.name', 'Farm Resort');

        // In use: can't be deleted
        Destination::factory()->create(['category_id' => $id]);
        $this->deleteJson("/api/v1/admin/categories/{$id}")->assertStatus(409);

        $unused = Category::factory()->create();
        $this->deleteJson("/api/v1/admin/categories/{$unused->id}")->assertOk();
        $this->assertNull($unused->fresh());
    }

    public function test_managing_interests(): void
    {
        $this->postJson('/api/v1/admin/interests', ['name' => 'Birdwatching', 'color' => 'neon'])->assertJsonValidationErrors('color');

        $id = $this->postJson('/api/v1/admin/interests', ['name' => 'Birdwatching', 'color' => 'teal'])->assertCreated()->json('data.id');
        $this->deleteJson("/api/v1/admin/interests/{$id}")->assertOk();
        $this->assertSame(0, Interest::where('name', 'Birdwatching')->count());
    }

    public function test_an_admins_place_is_live_right_away_with_labels(): void
    {
        $this->postJson('/api/v1/admin/places', [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Town Plaza',
            'latitude' => 14.148,
            'longitude' => 121.315,
            'is_featured' => true,
        ])->assertCreated()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.labels.featured', true);

        $this->getJson('/api/v1/places/featured')->assertJsonPath('data.0.name', 'Town Plaza');
    }

    public function test_the_list_of_all_places_can_be_filtered(): void
    {
        Destination::factory()->create(['name' => 'Live One']);
        Destination::factory()->pending()->create(['name' => 'Waiting One']);

        $this->getJson('/api/v1/admin/places')->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/admin/places?show=pending')
            ->assertJsonPath('data.*.name', ['Waiting One'])
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.has_pending_change', false);
    }

    // ---- The approval queue ----

    public function test_the_queue_lists_everything_waiting(): void
    {
        $owner = User::factory()->owner()->create();
        $this->pendingVerification($owner);
        Destination::factory()->pending()->create(['owner_id' => User::factory()->verifiedOwner()->create()->id]);
        $this->pendingChange(['name' => 'Renamed']);

        $this->getJson('/api/v1/admin/approvals')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.owners.0.user.id', $owner->id)
            ->assertJsonPath('data.changes.0.changed', ['Name']);
    }

    public function test_approving_and_rejecting_a_new_place(): void
    {
        $place = Destination::factory()->pending()->create();

        $this->postJson("/api/v1/admin/approvals/places/{$place->id}/reject")
            ->assertJsonValidationErrors(['reason' => 'Tell the owner why, so they know what to fix.']);

        $this->postJson("/api/v1/admin/approvals/places/{$place->id}/approve")->assertOk();
        $this->assertTrue($place->fresh()->isApproved());
        $this->assertSame($this->admin->id, $place->fresh()->reviewed_by);

        // Already decided: nothing to approve any more
        $this->postJson("/api/v1/admin/approvals/places/{$place->id}/approve")->assertStatus(409);
    }

    public function test_reviewing_and_approving_a_change(): void
    {
        $change = $this->pendingChange(['name' => 'Brand New Name']);

        $this->getJson("/api/v1/admin/approvals/changes/{$change->id}")
            ->assertOk()
            ->assertJsonPath('data.differences.0.label', 'Name')
            ->assertJsonPath('data.differences.0.proposed', 'Brand New Name');

        $this->postJson("/api/v1/admin/approvals/changes/{$change->id}/approve")->assertOk();
        $this->assertSame('Brand New Name', $change->destination->fresh()->name);
    }

    public function test_verifying_a_business_owner_and_reading_their_permit(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('owner-documents/permit.pdf', '%PDF-1.4 test');
        $owner = User::factory()->owner()->create();
        $verification = $this->pendingVerification($owner, 'owner-documents/permit.pdf');

        $url = $this->getJson("/api/v1/admin/approvals/owners/{$verification->id}")
            ->assertOk()
            ->assertJsonPath('data.document_is_pdf', true)
            ->json('data.document_url');
        $this->get($url)->assertOk();

        $this->postJson("/api/v1/admin/approvals/owners/{$verification->id}/approve")->assertOk();
        $this->assertTrue($owner->fresh()->isVerifiedOwner());
    }

    public function test_removing_a_review(): void
    {
        $review = Review::create([
            'user_id' => User::factory()->create(['name' => 'Spammer'])->id,
            'destination_id' => Destination::factory()->create()->id,
            'rating' => 1,
        ]);

        $this->deleteJson("/api/v1/admin/reviews/{$review->id}")->assertOk()->assertJsonPath('message', 'The review by Spammer was removed.');
        $this->assertSame(0, Review::count());
    }

    public function test_nobody_else_gets_in(): void
    {
        $verification = $this->pendingVerification(User::factory()->owner()->create());

        foreach ([User::factory()->create(), User::factory()->verifiedOwner()->create()] as $user) {
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
            $this->getJson("/api/v1/admin/approvals/owners/{$verification->id}/document")->assertForbidden();
            $this->postJson("/api/v1/admin/approvals/owners/{$verification->id}/approve")->assertForbidden();
        }
    }

    private function pendingVerification(User $owner, ?string $document = null): OwnerVerification
    {
        $verification = new OwnerVerification([
            'business_name' => 'Test Business',
            'business_address' => 'Calauan',
            'business_phone' => '0917 000 1111',
            'applicant_role' => 'owner',
            'registration_type' => 'dti',
            'registration_number' => 'DTI-' . $owner->id,
        ]);
        $verification->forceFill(['user_id' => $owner->id, 'status' => OwnerVerification::STATUS_PENDING, 'document_path' => $document])->save();

        return $verification;
    }

    private function pendingChange(array $fields): DestinationChange
    {
        $owner = User::factory()->verifiedOwner()->create();
        $place = Destination::factory()->create(['owner_id' => $owner->id]);

        return DestinationChange::create([
            'destination_id' => $place->id,
            'user_id' => $owner->id,
            'payload' => ['fields' => $fields, 'interests' => [], 'hours' => []],
        ]);
    }
}
