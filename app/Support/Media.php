<?php

namespace App\Support;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

// UPLOADED FILES: where they're kept and their web address.
// Locally photos and avatars sit in storage/app/public and permits in storage/app/private;
// in production both go to Supabase Storage buckets (config/filesystems.php, MEDIA_DISK
// and DOCUMENTS_DISK). Code asks here instead of naming a disk, so it works on both.
class Media
{
    // Place photos and profile photos (anyone may view them)
    public static function photos(): Filesystem
    {
        return Storage::disk(self::photosDisk());
    }

    public static function photosDisk(): string
    {
        return config('filesystems.media_disk', 'public');
    }

    // Owners' permit documents (only admins see them, through the app)
    public static function documents(): Filesystem
    {
        return Storage::disk(self::documentsDisk());
    }

    public static function documentsDisk(): string
    {
        return config('filesystems.documents_disk', 'local');
    }

    // The web address of a photo, for <img src>.
    // On this computer asset() builds it from the address the visitor is using, so it
    // works on 127.0.0.1 and through a tunnel alike (Storage::url() would use APP_URL).
    // On Supabase it's the bucket's public address.
    public static function url(?string $path): ?string
    {
        if (! $path) {
            return null;
        }

        return self::photosDisk() === 'public'
            ? asset('storage/' . $path)
            : self::photos()->url($path);
    }
}
