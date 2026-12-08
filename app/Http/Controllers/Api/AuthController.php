<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\OwnerVerificationService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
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

        // The "confirm your email" link (the same email as the website's)
        event(new Registered($user));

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

    // FORGOT PASSWORD: emails a link to the website's "Choose a new password" page.
    // The answer is the same whether or not the email has an account.
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']], [
            'email.required' => 'Enter the email you signed up with.',
            'email.email' => 'Enter a valid email, like name@example.com.',
        ]);

        try {
            Password::sendResetLink($request->only('email'));
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json(['message' => PasswordResetController::SENT]);
    }

    // Send the "confirm your email" link again
    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email is already confirmed.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'A new link is on its way to ' . $user->email . '.']);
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
