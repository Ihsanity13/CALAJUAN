<?php

namespace App\Services;

use App\Support\Media;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// PROFILE PHOTOS: one per user, in storage/app/public/avatars/{user id}/.
// A new photo replaces the old file. Used by the website and the app.
class AvatarService
{
    // The upload rules, shared by the website form and the API
    public const RULES = ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=96,min_height=96'];

    public const MESSAGES = [
        'photo.max' => 'The photo can be up to 2 MB.',
        'photo.dimensions' => 'The photo is too small. Use one at least 96 × 96 pixels.',
        'photo.mimes' => 'Use a JPG, PNG or WebP photo.',
    ];

    public function replace(User $user, UploadedFile $file): void
    {
        $old = $user->avatar_path;
        $user->forceFill(['avatar_path' => Media::store($file, 'avatars/' . $user->id, Media::photosDisk())])->save();

        Media::remove(Media::photos(), $old);
    }

    public function remove(User $user): void
    {
        if ($user->avatar_path) {
            $old = $user->avatar_path;
            $user->forceFill(['avatar_path' => null])->save();
            Media::remove(Media::photos(), $old);
        }
    }
}
