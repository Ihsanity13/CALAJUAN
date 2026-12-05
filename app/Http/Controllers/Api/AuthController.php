<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\OwnerVerificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

// MOBILE APP LOGIN with Sanctum tokens. The app keeps the token (in secure storage)
// and sends it on every request as:  Authorization: Bearer <token>
// Each phone gets its own token, named after the device, so logging out on one
// phone doesn't log out the others.
class AuthController extends Controller
{
    // Same rules as the website's sign-up (RegisterRequest): visitors or business owners
    public function register(RegisterRequest $request, OwnerVerificationService $verifications): JsonResponse
    {
        $validated = $request->validated();
        $isOwner = ($validated['account_type'] ?? 'visitor') === 'owner';

        $user = DB::transaction(function () use ($validated, $isOwner, $verifications) {
            $user = new User(Arr::only($validated, ['name', 'email', 'password']));
            // role isn't fillable: set it here, and never to 'admin'
            $user->forceFill(['role' => $isOwner ? 'owner' : 'user'])->save();

            if ($isOwner) {
                $verifications->startDraft($user, $validated);
            }

            return $user;
        });

        return $this->withToken($user, $request, 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->validated('email'))->first();

        // The same answer for "no such email" and "wrong password",
        // so nobody can find out which emails have accounts
        if (! $user || ! Hash::check($request->validated('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => 'These credentials do not match our records.']);
        }

        return $this->withToken($user, $request);
    }

    // Log out THIS phone (its token stops working)
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    // Who am I? The app calls this on start-up to check the saved token is still good.
    public function me(Request $request): UserResource
    {
        return new UserResource($request->user()->load('ownerVerification'));
    }

    private function withToken(User $user, Request $request, int $status = 200): JsonResponse
    {
        $device = trim((string) $request->input('device_name')) ?: 'Mobile app';
        $token = $user->createToken(mb_substr($device, 0, 100))->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user->load('ownerVerification')),
        ], $status);
    }
}
