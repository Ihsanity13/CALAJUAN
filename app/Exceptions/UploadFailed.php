<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

// A file couldn't be written to storage (Supabase down, disk full...). Thrown by
// App\Support\Media::store(). The form comes back with what was typed and says so;
// the app gets the same words as a 503.
class UploadFailed extends RuntimeException
{
    public const MESSAGE = 'We couldn\'t save your file just now, so nothing was changed. Try again in a moment.';

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson() || $request->is('api/*')
            ? response()->json(['message' => self::MESSAGE], 503)
            : back()->withInput($request->except(FriendlyErrors::NEVER_FLASH))->with('error', self::MESSAGE);
    }
}
