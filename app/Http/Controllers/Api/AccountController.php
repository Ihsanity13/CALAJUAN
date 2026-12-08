<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\AccountDetailsRequest;
use App\Http\Requests\DeleteAccountRequest;
use App\Http\Requests\PasswordUpdateRequest;
use App\Http\Resources\UserResource;
use App\Services\AvatarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// ACCOUNT SETTINGS for everyone logged in (the app's version of the website's
// AccountController): name and email, password, profile photo. Visitors can
// also delete their account. Same rules as the website.
class AccountController extends Controller
{
    // PUT /me { name, email }
    public function update(AccountDetailsRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update($request->validated());

        // A new email has to be confirmed again (User::booted sends the link)
        $message = $user->wasChanged('email')
            ? 'Saved. We sent a link to ' . $user->email . ': open it to confirm your new email.'
            : 'Your name and email are saved.';

        return response()->json(['message' => $message, 'data' => new UserResource($user->fresh())]);
    }

    // PUT /me/password { current_password, password, password_confirmation }.
    // This phone stays logged in; every other phone and browser is logged out.
    public function updatePassword(PasswordUpdateRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->update(['password' => $request->validated('password')]);

        $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();

        return response()->json(['message' => 'Your password is changed.']);
    }

    // POST /me/photo (multipart: photo)
    public function updatePhoto(Request $request, AvatarService $avatars): JsonResponse
    {
        $request->validate(['photo' => AvatarService::RULES], AvatarService::MESSAGES);
        $avatars->replace($request->user(), $request->file('photo'));

        return response()->json(['message' => 'Your profile photo is updated.', 'data' => new UserResource($request->user()->fresh())]);
    }

    // DELETE /me/photo
    public function destroyPhoto(Request $request, AvatarService $avatars): JsonResponse
    {
        $avatars->remove($request->user());

        return response()->json(['message' => 'Your profile photo is removed.', 'data' => new UserResource($request->user()->fresh())]);
    }

    // DELETE /me { password } (visitors only). Reviews, saved places, notes and
    // preferences go with the account; so do every login and the photo.
    public function destroy(DeleteAccountRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->delete();

        return response()->json(['message' => 'Your account is deleted.']);
    }
}
