<?php

namespace Tests\Feature\Api;

use App\Models\Category;
use App\Models\Destination;
use App\Models\DestinationChange;
use App\Models\DestinationImage;
use App\Models\OwnerVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// BUSINESS OWNERS IN THE APP: verification, then their places, which always
// wait for an admin (the same rules as the website).
class OwnerApiTest extends TestCase
{
    use RefreshDatabase;

    private function placeForm(array $overrides = []): array
    {
        return $overrides + [
            'category_id' => Category::factory()->create()->id,
            'name' => 'Lakeside Grill',
            'latitude' => 14.15,
            'longitude' => 121.31,
            'phone' => '0917 222 3333',
            'hours' => [1 => ['open' => true, 'opens_at' => '09:00', 'closes_at' => '21:00']],
        ];
    }

    // ---- Verification ----

    public function test_an_unverified_owner_is_told_to_verify_first(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->getJson('/api/v1/business/places')
            ->assertForbidden()
            ->assertJsonPath('message', 'Your business needs to be verified before you can manage places.');

        $this->getJson('/api/v1/business/verification')->assertOk()->assertJsonPath('data', null);
    }

    public function test_sending_the_business_details_and_permit(): void
    {
        Storage::fake('local');
        $owner = User::factory()->owner()->create();
        Sanctum::actingAs($owner);

        $form = [
            'business_name' => 'Lakeside Grill',
            'category_id' => Category::factory()->create()->id,
            'business_phone' => '0917 222 3333',
            'business_address' => 'Brgy. Bangyas, Calauan',
            'applicant_role' => 'owner',
            'registration_type' => 'dti',
            'registration_number' => 'DTI-12345',
            'permit_document' => UploadedFile::fake()->image('permit.jpg'),
            'confirm_legit' => '1',
        ];

        $this->post('/api/v1/business/verification', $form, ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.status', OwnerVerification::STATUS_PENDING)
            ->assertJsonPath('data.has_document', true)
            ->assertJsonMissingPath('data.document_url');   // admins only

        Storage::disk('local')->assertExists($owner->ownerVerification->document_path);

        // While it's being checked, it's locked
        $this->post('/api/v1/business/verification', $form, ['Accept' => 'application/json'])->assertStatus(409);
    }

    public function test_the_permit_is_required_the_first_time(): void
    {
        Sanctum::actingAs(User::factory()->owner()->create());

        $this->postJson('/api/v1/business/verification', ['business_name' => 'X'])
            ->assertJsonValidationErrors(['permit_document', 'registration_number', 'confirm_legit']);
    }

    // ---- Places ----

    public function test_a_new_place_waits_for_approval(): void
    {
        Storage::fake('public');
        $owner = User::factory()->verifiedOwner()->create();
        Sanctum::actingAs($owner);

        $this->post('/api/v1/business/places', $this->placeForm(['photos' => [UploadedFile::fake()->image('front.jpg')]]), ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.place.status', 'pending')
            ->assertJsonPath('data.place.hours.0.label', '9:00 AM – 9:00 PM')
            ->assertJsonCount(1, 'data.place.images');

        $place = Destination::firstWhere('name', 'Lakeside Grill');
        $this->assertSame($owner->id, $place->owner_id);
        $this->assertFalse($place->is_featured);   // owners can't set the labels

        $this->getJson('/api/v1/business/places')->assertJsonPath('data.0.place.id', $place->id);
        $this->getJson('/api/v1/places')->assertJsonCount(0, 'data');   // not public yet
    }

    public function test_owners_cant_give_their_place_labels(): void
    {
        Sanctum::actingAs(User::factory()->verifiedOwner()->create());

        $this->postJson('/api/v1/business/places', $this->placeForm(['is_featured' => true, 'is_hot' => true]))->assertCreated();

        $this->assertFalse(Destination::first()->is_featured);
        $this->assertFalse(Destination::first()->is_hot);
    }

    public function test_editing_a_live_place_sends_a_change_and_keeps_the_live_version(): void
    {
        $owner = User::factory()->verifiedOwner()->create();
        $place = Destination::factory()->create(['owner_id' => $owner->id, 'name' => 'Old Name']);
        Sanctum::actingAs($owner);

        $this->putJson("/api/v1/business/places/{$place->id}", $this->placeForm(['name' => 'New Name']))
            ->assertOk()
            ->assertJsonPath('result', 'change')
            ->assertJsonPath('data.place.name', 'Old Name')
            ->assertJsonPath('data.pending_change.proposed.fields.name', 'New Name');

        $this->assertSame('Old Name', $place->fresh()->name);

        // ...and can take it back
        $this->deleteJson("/api/v1/business/places/{$place->id}/pending-change")->assertOk();
        $this->assertSame(0, DestinationChange::count());
    }

    public function test_editing_a_rejected_place_changes_it_and_sends_it_again(): void
    {
        $owner = User::factory()->verifiedOwner()->create();
        $place = Destination::factory()->rejected()->create(['owner_id' => $owner->id, 'rejection_reason' => 'No photos']);
        Sanctum::actingAs($owner);

        $this->putJson("/api/v1/business/places/{$place->id}", $this->placeForm(['name' => 'Fixed']))
            ->assertOk()
            ->assertJsonPath('result', 'resubmitted')
            ->assertJsonPath('data.place.status', 'pending')
            ->assertJsonPath('data.place.rejection_reason', null);
    }

    public function test_owners_only_touch_their_own_places(): void
    {
        $place = Destination::factory()->pending()->create(['owner_id' => User::factory()->verifiedOwner()->create()->id]);
        Sanctum::actingAs(User::factory()->verifiedOwner()->create());

        $this->getJson("/api/v1/business/places/{$place->id}")->assertForbidden();
        $this->putJson("/api/v1/business/places/{$place->id}", $this->placeForm())->assertForbidden();
        $this->deleteJson("/api/v1/business/places/{$place->id}")->assertForbidden();
        $this->assertNotNull($place->fresh());
    }

    public function test_only_places_that_arent_live_can_be_deleted(): void
    {
        $owner = User::factory()->verifiedOwner()->create();
        $live = Destination::factory()->create(['owner_id' => $owner->id]);
        $pending = Destination::factory()->pending()->create(['owner_id' => $owner->id]);
        Sanctum::actingAs($owner);

        $this->deleteJson("/api/v1/business/places/{$live->id}")->assertForbidden();
        $this->deleteJson("/api/v1/business/places/{$pending->id}")->assertOk();

        $this->assertNotNull($live->fresh());
        $this->assertNull($pending->fresh());
    }

    public function test_choosing_the_cover_photo_only_works_with_this_places_photos(): void
    {
        Storage::fake('public');
        $owner = User::factory()->verifiedOwner()->create();
        $place = Destination::factory()->create(['owner_id' => $owner->id]);
        $first = DestinationImage::create(['destination_id' => $place->id, 'image_path' => 'a.jpg', 'is_primary' => true]);
        $second = DestinationImage::create(['destination_id' => $place->id, 'image_path' => 'b.jpg', 'is_primary' => false]);
        $elsewhere = DestinationImage::create(['destination_id' => Destination::factory()->create()->id, 'image_path' => 'c.jpg', 'is_primary' => true]);
        Sanctum::actingAs($owner);

        $this->patchJson("/api/v1/business/places/{$place->id}/images/{$second->id}/cover")->assertOk();
        $this->assertTrue($second->fresh()->is_primary);
        $this->assertFalse($first->fresh()->is_primary);

        $this->patchJson("/api/v1/business/places/{$place->id}/images/{$elsewhere->id}/cover")->assertNotFound();
    }

    public function test_visitors_cant_use_the_business_screens(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/business/verification')->assertForbidden();
        $this->postJson('/api/v1/business/places', [])->assertForbidden();
    }
}
