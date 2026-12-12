<?php

namespace App\Support;

use App\Exceptions\UploadFailed;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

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

    // SAVE an upload under a random, unique name and return its path.
    // Laravel answers false when the storage refuses the file, and a false path in the
    // database is a photo that's gone, so here it's always an exception (UploadFailed).
    public static function store(UploadedFile $file, string $folder, string $disk): string
    {
        try {
            $path = $file->store($folder, $disk);
        } catch (Throwable $e) {
            throw new UploadFailed("Storing a file on \"{$disk}\" failed: " . $e->getMessage(), previous: $e);
        }

        return $path ?: throw new UploadFailed("The disk \"{$disk}\" refused a file for {$folder}.");
    }

    // DELETE files that aren't needed any more. If storage is down they stay behind,
    // which is harmless: it's logged, and what the person was doing carries on.
    public static function remove(Filesystem $disk, array|string|null $paths): void
    {
        $paths = array_values(array_filter((array) $paths));

        try {
            if ($paths && ! $disk->delete($paths)) {
                report(new \RuntimeException('Files left behind in storage: ' . implode(', ', $paths)));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    // Delete a whole folder (a deleted place's photos, a deleted account's). Same rule.
    public static function removeFolder(Filesystem $disk, string $folder): void
    {
        try {
            if (! $disk->deleteDirectory($folder)) {
                report(new \RuntimeException("Folder left behind in storage: {$folder}"));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    // Show a private document (an owner's permit) in the browser or the app
    public static function showDocument(?string $path): StreamedResponse
    {
        try {
            $found = $path && self::documents()->exists($path);
        } catch (Throwable $e) {
            report($e);
            abort(503, 'We can\'t open the document right now. Try again in a minute.');
        }
        abort_unless($found, 404, 'The document is no longer in storage.');

        return self::documents()->response($path);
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
