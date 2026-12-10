<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\ApprovalController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\OwnerController;
use App\Http\Controllers\Api\PlaceController;
use App\Http\Controllers\Api\VisitorController;
use Illuminate\Support\Facades\Route;

/*
| THE MOBILE APP'S API: https://<site>/api/v1/...
| Everything answers JSON (send "Accept: application/json").
| Login gives a token; send it on every request as "Authorization: Bearer <token>".
| The full list with examples is in docs/api.md.
|
| The rules are the website's: the same validation (app/Http/Requests), the same
| approval services (app/Services) and the same policy (DestinationPolicy).
| Route names start with "api." (api.places.index ...), so they never clash with the website's.
*/

Route::prefix('v1')->name('api.')->middleware('throttle:120,1')->group(function () {

    // ---- PUBLIC ----

    // Sign up / log in: 10 tries a minute, against password guessing
    Route::middleware('throttle:auth-tries')->group(function () {
        Route::post('auth/register', [AuthController::class, 'register'])->name('register');
        Route::post('auth/login', [AuthController::class, 'login'])->name('login');
    });

    // Forgot password: emails a link that opens the website's "Choose a new password" page.
    // Always the same answer, so nobody can find out which emails have accounts.
    Route::post('auth/forgot-password', [AuthController::class, 'forgotPassword'])
        ->middleware('throttle:reset-links')->name('password.email');

    // The lists forms and filters need, and the weather
    Route::get('categories', [CatalogController::class, 'categories'])->name('categories');
    Route::get('interests', [CatalogController::class, 'interests'])->name('interests');
    Route::get('options', [CatalogController::class, 'options'])->name('options');
    Route::get('weather', [CatalogController::class, 'weather'])->name('weather');

    // Browsing: the directory and featured places are public (as on the website)
    Route::get('places', [PlaceController::class, 'index'])->name('places.index');
    Route::get('places/featured', [PlaceController::class, 'featured'])->name('places.featured');

    // ---- LOGGED IN (any role) ----
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('me', [AuthController::class, 'me'])->name('me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('logout');
        // Send the "confirm your email" link again
        Route::post('auth/verify-email', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:verification-links')->name('verification.send');

        // Account settings: name and email, password, profile photo; visitors can delete their account
        Route::put('me', [AccountController::class, 'update'])->name('me.update');
        Route::put('me/password', [AccountController::class, 'updatePassword'])->name('me.password');
        Route::post('me/photo', [AccountController::class, 'updatePhoto'])->name('me.photo');
        Route::delete('me/photo', [AccountController::class, 'destroyPhoto'])->name('me.photo.destroy');
        Route::delete('me', [AccountController::class, 'destroy'])->name('me.destroy');

        // One place in full, its reviews, and directions (TomTom has a monthly limit)
        Route::get('places/{destination}', [PlaceController::class, 'show'])->name('places.show');
        Route::get('places/{destination}/reviews', [PlaceController::class, 'reviews'])->name('places.reviews');
        Route::get('places/{destination}/route', [PlaceController::class, 'route'])
            ->middleware('throttle:route-lookups')->name('places.route');

        // ---- VISITORS ----
        Route::middleware('role:user')->group(function () {
            Route::get('profile', [VisitorController::class, 'profile'])->name('profile');

            Route::get('saved', [VisitorController::class, 'saved'])->name('saved');
            // Saving and reviewing need a confirmed email: otherwise 403
            // "Your email address is not verified." (user.email_verified says which)
            Route::patch('saved/{destination}', [VisitorController::class, 'updateSaved'])
                ->middleware('verified')->name('saved.update');
            Route::put('places/{destination}/save', [VisitorController::class, 'save'])
                ->middleware('verified')->name('places.save');
            Route::delete('places/{destination}/save', [VisitorController::class, 'unsave'])->name('places.unsave');

            Route::get('preferences', [VisitorController::class, 'preferences'])->name('preferences');
            Route::put('preferences', [VisitorController::class, 'updatePreferences'])->name('preferences.update');

            Route::get('recommendations', [VisitorController::class, 'recommendations'])->name('recommendations');

            // Your own review of a place (one per place, so the place is enough to find it)
            Route::post('places/{destination}/review', [VisitorController::class, 'storeReview'])
                ->middleware('verified')->name('reviews.store');
            Route::put('places/{destination}/review', [VisitorController::class, 'updateReview'])
                ->middleware('verified')->name('reviews.update');
            Route::delete('places/{destination}/review', [VisitorController::class, 'destroyReview'])->name('reviews.destroy');
        });

        // ---- BUSINESS OWNERS ----
        Route::middleware('role:owner')->prefix('business')->name('owner.')->group(function () {
            Route::get('verification', [OwnerController::class, 'verification'])->name('verification');
            Route::post('verification', [OwnerController::class, 'submitVerification'])->name('verification.submit');

            // Places: only once an admin verified the business
            Route::middleware('owner.verified')->group(function () {
                Route::get('places', [OwnerController::class, 'places'])->name('places.index');
                Route::post('places', [OwnerController::class, 'storePlace'])->name('places.store');
                Route::get('places/{destination}', [OwnerController::class, 'place'])->name('places.show');
                Route::put('places/{destination}', [OwnerController::class, 'updatePlace'])->name('places.update');
                Route::delete('places/{destination}', [OwnerController::class, 'destroyPlace'])->name('places.destroy');
                Route::delete('places/{destination}/pending-change', [OwnerController::class, 'withdrawChange'])->name('places.withdraw');

                // The {image} must be a live photo of that {destination}, or 404
                Route::scopeBindings()->group(function () {
                    Route::patch('places/{destination}/images/{image}/cover', [OwnerController::class, 'makeCover'])->name('places.images.cover');
                    Route::delete('places/{destination}/images/{image}', [OwnerController::class, 'destroyImage'])->name('places.images.destroy');
                });
            });
        });

        // ---- ADMINS ----
        Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
            Route::get('dashboard', [AdminController::class, 'dashboard'])->name('dashboard');

            Route::get('categories', [AdminController::class, 'categories'])->name('categories.index');
            Route::post('categories', [AdminController::class, 'storeCategory'])->name('categories.store');
            Route::put('categories/{category}', [AdminController::class, 'updateCategory'])->name('categories.update');
            Route::delete('categories/{category}', [AdminController::class, 'destroyCategory'])->name('categories.destroy');

            Route::get('interests', [AdminController::class, 'interests'])->name('interests.index');
            Route::post('interests', [AdminController::class, 'storeInterest'])->name('interests.store');
            Route::put('interests/{interest}', [AdminController::class, 'updateInterest'])->name('interests.update');
            Route::delete('interests/{interest}', [AdminController::class, 'destroyInterest'])->name('interests.destroy');

            Route::get('places', [AdminController::class, 'places'])->name('places.index');
            Route::post('places', [AdminController::class, 'storePlace'])->name('places.store');
            Route::get('places/{destination}', [AdminController::class, 'place'])->name('places.show');
            Route::put('places/{destination}', [AdminController::class, 'updatePlace'])->name('places.update');
            Route::delete('places/{destination}', [AdminController::class, 'destroyPlace'])->name('places.destroy');
            Route::scopeBindings()->group(function () {
                Route::patch('places/{destination}/images/{image}/cover', [AdminController::class, 'makeCover'])->name('places.images.cover');
                Route::delete('places/{destination}/images/{image}', [AdminController::class, 'destroyImage'])->name('places.images.destroy');
            });

            Route::delete('reviews/{review}', [AdminController::class, 'destroyReview'])->name('reviews.destroy');

            // The approval queue
            Route::prefix('approvals')->name('approvals.')->controller(ApprovalController::class)->group(function () {
                Route::get('/', 'index')->name('index');

                Route::get('places/{destination}', 'place')->name('places.show');
                Route::post('places/{destination}/approve', 'approvePlace')->name('places.approve');
                Route::post('places/{destination}/reject', 'rejectPlace')->name('places.reject');

                Route::get('changes/{change}', 'change')->name('changes.show');
                Route::post('changes/{change}/approve', 'approveChange')->name('changes.approve');
                Route::post('changes/{change}/reject', 'rejectChange')->name('changes.reject');

                Route::get('owners/{verification}', 'owner')->name('owners.show');
                Route::get('owners/{verification}/document', 'document')->name('owners.document');
                Route::post('owners/{verification}/approve', 'approveOwner')->name('owners.approve');
                Route::post('owners/{verification}/reject', 'rejectOwner')->name('owners.reject');
            });
        });
    });
});
