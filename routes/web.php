<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\ApprovalController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DestinationController;
use App\Http\Controllers\Admin\DestinationImageController;
use App\Http\Controllers\Admin\InterestController;
use App\Http\Controllers\Admin\OwnerVerificationController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\AuthController;
// "as PublicDestinationController": the admin one above is also called
// DestinationController, and one file can't import two classes with the same name.
use App\Http\Controllers\DestinationController as PublicDestinationController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\Owner\PlaceController;
use App\Http\Controllers\Owner\PlaceImageController;
use App\Http\Controllers\Owner\VerificationController;
use App\Http\Controllers\PlannerController;
use App\Http\Controllers\PreferenceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RouteController;
use App\Http\Controllers\SavedPlaceController;
use App\Http\Controllers\TripPlanController;
use Illuminate\Support\Facades\Route;

// PUBLIC: anyone can open the home page.
// The route only points to the controller. The logic lives elsewhere (MVC).
// ->name('home') gives the route a nickname, so other code can write
// route('home') instead of hard-coding the URL "/".
Route::get('/', [HomeController::class, 'index'])->name('home');

// PUBLIC: the directory of every approved place, with search and filters.
// Anyone can browse it; opening one place still needs an account (below).
// Owners and admins are sent to their own start page ('visitor.pages').
Route::get('/places', [PublicDestinationController::class, 'index'])
    ->middleware('visitor.pages')
    ->name('places.index');

// LOGGED-IN VISITORS: the trip planner. Fits places into the time and budget a
// visitor has, places that fit their preferences first. Guests are sent to log in
// and come back here after; owners and admins go to their own start page.
Route::get('/plan', [PlannerController::class, 'show'])
    ->middleware(['auth', 'visitor.pages'])
    ->name('planner');

// LOGGED-IN ONLY: one destination's page. Guests can only see the home page;
// clicking a place sends them to log in ('auth' middleware), and after logging in
// they land back on that place (Laravel remembers it as the "intended" page).
// {destination} is "route model binding": Laravel finds the Destination with that id,
// or shows a 404 page if there's none.
Route::get('/destinations/{destination}', [PublicDestinationController::class, 'show'])
    ->middleware('auth')
    ->name('destinations.show');

// DIRECTIONS: the place page's script asks for a route from the visitor's location
// (car or walking) and gets back the summary and steps to show, plus the line to draw.
// Each request may call TomTom, which has a monthly limit, so it's rate limited.
Route::get('/destinations/{destination}/route', [RouteController::class, 'show'])
    ->middleware(['auth', 'throttle:20,1'])
    ->name('destinations.route');

// GUEST ONLY: the 'guest' middleware blocks people who are already
// logged in. Registering or logging in twice makes no sense.
Route::middleware('guest')->group(function () {
    // GET = the browser asks to SEE a page (the empty form)
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    // POST = the browser SUBMITS data (the filled-in form)
    // throttle:10,1 = at most 10 tries a minute, so passwords can't be guessed quickly
    Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');

    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

    // FORGOT PASSWORD: ask for a link, then choose a new password (the link works 60 minutes)
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])
        ->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])
        ->middleware('throttle:10,1')->name('password.update');
});

// CONFIRM YOUR EMAIL: the "check your inbox" page and its resend button need a login.
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/verify/resend', [EmailVerificationController::class, 'send'])
        ->middleware('throttle:6,1')->name('verification.send');
});

// The link in the email doesn't: it's signed (can't be changed or reused after it expires),
// so it also works when opened on a phone where they aren't logged in.
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');

// LOGGED-IN ONLY: the 'auth' middleware sends visitors who aren't logged in
// to the route named 'login'. Logout uses POST because it changes the
// session; GET links can be triggered accidentally by other websites.
Route::post('/logout', [AuthController::class, 'logout'])
    ->middleware('auth')
    ->name('logout');

// ROLE-PROTECTED PAGES
// All admin pages share one group: they need login + the admin role,
// their URLs start with /admin, and their route names start with "admin.".
Route::middleware(['auth', 'role:admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        // Final name: admin.dashboard, URL: /admin
        Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

        // resource() creates all the CRUD routes at once:
        // index, create, store, edit, update, destroy.
        Route::resource('categories', CategoryController::class)
            ->except('show');

        Route::resource('destinations', DestinationController::class)
            ->except('show');

        // Interests (Nature, Food, Adventure...) that places can be tagged with
        Route::resource('interests', InterestController::class)
            ->except('show');

        // MODERATION: remove a review (spam, insults). The button is on the place page.
        Route::delete('reviews/{review}', [ReviewController::class, 'destroyAsAdmin'])->name('reviews.destroy');

        // APPROVAL QUEUE: business owners' new places and changes.
        // {change} finds a DestinationChange by id (the type-hint in the controller says which model).
        Route::controller(ApprovalController::class)
            ->prefix('approvals')
            ->name('approvals.')
            ->group(function () {
                Route::get('/', 'index')->name('index');

                Route::get('places/{destination}', 'showPlace')->name('places.show');
                Route::post('places/{destination}/approve', 'approvePlace')->name('places.approve');
                Route::post('places/{destination}/reject', 'rejectPlace')->name('places.reject');

                Route::get('changes/{change}', 'showChange')->name('changes.show');
                Route::post('changes/{change}/approve', 'approveChange')->name('changes.approve');
                Route::post('changes/{change}/reject', 'rejectChange')->name('changes.reject');
            });

        // BUSINESS OWNER VERIFICATION (the waiting list is on the Approvals page)
        Route::controller(OwnerVerificationController::class)
            ->prefix('approvals/owners')
            ->name('approvals.owners.')
            ->group(function () {
                Route::get('{verification}', 'show')->name('show');
                Route::get('{verification}/document', 'document')->name('document');
                Route::post('{verification}/approve', 'approve')->name('approve');
                Route::post('{verification}/reject', 'reject')->name('reject');
            });

        // PHOTOS of a destination (the upload itself happens in the destination form).
        // scopeBindings(): the {image} must belong to the {destination} in the URL,
        // otherwise Laravel answers 404. So nobody can change another place's photo
        // by editing the numbers in the address.
        Route::scopeBindings()->group(function () {
            // Final name: admin.destinations.images.primary
            Route::patch('destinations/{destination}/images/{image}/primary', [DestinationImageController::class, 'makePrimary'])
                ->name('destinations.images.primary');

            // Final name: admin.destinations.images.destroy
            Route::delete('destinations/{destination}/images/{image}', [DestinationImageController::class, 'destroy'])
                ->name('destinations.images.destroy');
        });
    });

// BUSINESS OWNER PORTAL: owners manage their own places at /business.
// The role check lets only owners in; DestinationPolicy (in the controller)
// then makes sure each owner only touches their OWN places.
Route::middleware(['auth', 'role:owner'])
    ->prefix('business')
    ->name('owner.')
    ->group(function () {
        // VERIFICATION: open to every owner, verified or not
        Route::get('verification', [VerificationController::class, 'show'])->name('verification.show');
        Route::put('verification', [VerificationController::class, 'update'])->name('verification.update');
    });

// The place pages: only for owners whose business an admin has verified
// (owner.verified sends everyone else to the verification page).
Route::middleware(['auth', 'role:owner', 'owner.verified'])
    ->prefix('business')
    ->name('owner.')
    ->group(function () {
        // Final names: owner.places.index, owner.places.create, ...
        // parameters(): the URL piece is {destination}, matching the Destination type-hint
        Route::resource('places', PlaceController::class)
            ->except('show')
            ->parameters(['places' => 'destination']);

        Route::delete('places/{destination}/pending-changes', [PlaceController::class, 'withdrawChange'])
            ->name('places.withdraw');

        // Live photos of the owner's place (same scoping as the admin photo routes)
        Route::scopeBindings()->group(function () {
            Route::patch('places/{destination}/images/{image}/primary', [PlaceImageController::class, 'makePrimary'])
                ->name('places.images.primary');
            Route::delete('places/{destination}/images/{image}', [PlaceImageController::class, 'destroy'])
                ->name('places.images.destroy');
        });
    });

// ACCOUNT SETTINGS, for everyone logged in: photo, name and email, password.
// Deleting the account is for visitors only (DeleteAccountRequest).
Route::middleware('auth')->prefix('account')->name('account.')->group(function () {
    Route::get('/', [AccountController::class, 'edit'])->name('edit');
    Route::put('/', [AccountController::class, 'update'])->name('update');
    Route::put('/password', [AccountController::class, 'updatePassword'])->name('password');
    Route::post('/photo', [AccountController::class, 'updatePhoto'])->name('photo');
    Route::delete('/photo', [AccountController::class, 'destroyPhoto'])->name('photo.destroy');
    Route::delete('/', [AccountController::class, 'destroy'])->name('destroy');
});

// VISITORS ONLY: their profile, their saved places, and the Save button.
// (Saving is a visitor feature; owners and admins have their own pages.)
Route::middleware(['auth', 'role:user'])->group(function () {
    // PROFILE: who they are, their numbers, preferences and reviews
    Route::get('/profile', [ProfileController::class, 'show'])->name('user.profile');

    // SAVED: "Want to go" and "Been there", with search, filter, sort and notes
    Route::get('/saved', [SavedPlaceController::class, 'index'])->name('saved');
    Route::patch('/saved/{destination}', [SavedPlaceController::class, 'update'])
        ->middleware('verified')->name('saved.update');

    // SAVED TRIP PLANS (Saved > Plans). Opening one plans it again in the planner.
    Route::get('/saved/plans', [TripPlanController::class, 'index'])->name('saved.plans');
    Route::post('/plans', [TripPlanController::class, 'store'])->middleware('verified')->name('plans.store');
    Route::get('/plans/{plan}', [TripPlanController::class, 'show'])->name('plans.show');
    Route::patch('/plans/{plan}', [TripPlanController::class, 'update'])->middleware('verified')->name('plans.update');
    Route::delete('/plans/{plan}', [TripPlanController::class, 'destroy'])->name('plans.destroy');

    // PREFERENCES: what they enjoy, budget and distance (for the recommendations).
    // New visitors are sent here right after signing up; "Skip for now" uses the skip route.
    Route::get('/preferences', [PreferenceController::class, 'edit'])->name('preferences.edit');
    Route::put('/preferences', [PreferenceController::class, 'update'])->name('preferences.update');
    Route::get('/preferences/skip', [PreferenceController::class, 'skip'])->name('preferences.skip');

    // RECOMMENDATIONS with distance: the home page's script calls this once the
    // browser shares the visitor's location, and swaps in the returned section
    Route::get('/recommendations', [RecommendationController::class, 'index'])->name('recommendations');

    // SAVING AND REVIEWS need a confirmed email ('verified'): unconfirmed visitors are
    // sent to the "Confirm your email" page. Deleting their own things never does.
    Route::middleware('verified')->group(function () {
        // One button saves or un-saves (POST, because it changes data)
        Route::post('/destinations/{destination}/save', [SavedPlaceController::class, 'toggle'])
            ->name('destinations.save');

        // REVIEWS: write or edit your own review of a place.
        // One review per visitor per place, so the place is enough to find it.
        Route::post('/destinations/{destination}/review', [ReviewController::class, 'store'])->name('reviews.store');
        Route::put('/destinations/{destination}/review', [ReviewController::class, 'update'])->name('reviews.update');
    });
    Route::delete('/destinations/{destination}/review', [ReviewController::class, 'destroy'])->name('reviews.destroy');
});

// ANY OTHER ADDRESS: "We can't find that page". Going through here (instead of
// Laravel's built-in 404) keeps the visitor's login, so the header stays theirs.
Route::fallback(fn () => abort(404));

// TEMPORARY (staging only): which visitor address Laravel sees behind Render.
// Shows only the caller's own address. Remove after the rate-limit fix.
if (app()->environment('staging')) {
    Route::get('/_debug/client-ip', fn (\Illuminate\Http\Request $r) => response()->json([
        'ip' => $r->ip(),
        'ips' => $r->ips(),
        'remote_addr' => $r->server('REMOTE_ADDR'),
        'x_forwarded_for' => $r->header('X-Forwarded-For'),
        'true_client_ip' => $r->header('True-Client-IP'),
        'cf_connecting_ip' => $r->header('CF-Connecting-IP'),
        'x_real_ip' => $r->header('X-Real-IP'),
    ]));
}
