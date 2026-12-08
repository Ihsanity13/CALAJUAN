<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// PRODUCTION ON SUPABASE: uploads follow MEDIA_DISK / DOCUMENTS_DISK, and every
// table has row level security switched on.
class SupabaseReadyTest extends TestCase
{
    use RefreshDatabase;

    public function test_locally_photos_are_served_from_this_site(): void
    {
        $this->assertSame('public', Media::photosDisk());
        $this->assertSame(asset('storage/avatars/1/me.jpg'), Media::url('avatars/1/me.jpg'));
        $this->assertNull(Media::url(null));
    }

    public function test_with_the_supabase_disks_uploads_go_to_the_buckets(): void
    {
        config(['filesystems.media_disk' => 'supabase_photos', 'filesystems.documents_disk' => 'supabase_documents']);
        Storage::fake('supabase_photos');
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)->post('/account/photo', ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)]);

        $path = $user->fresh()->avatar_path;
        Storage::disk('supabase_photos')->assertExists($path);
        Storage::disk('public')->assertMissing($path);
        $this->assertSame(Storage::disk('supabase_photos')->url($path), $user->fresh()->avatar_url);
    }

    public function test_the_supabase_photo_address_is_the_public_bucket(): void
    {
        config(['filesystems.disks.supabase_photos.url' => 'https://abc.supabase.co/storage/v1/object/public/calajuan-photos']);
        config(['filesystems.media_disk' => 'supabase_photos']);

        $this->assertSame(
            'https://abc.supabase.co/storage/v1/object/public/calajuan-photos/destinations/4/a.jpg',
            Media::url('destinations/4/a.jpg'),
        );
    }

    public function test_every_table_has_row_level_security_on(): void
    {
        $open = DB::select("select relname from pg_class c join pg_namespace n on n.oid = c.relnamespace
                            where n.nspname = 'public' and c.relkind = 'r' and not c.relrowsecurity");

        $this->assertSame([], array_column($open, 'relname'));
    }
}
