<?php

namespace App\Models;

use App\Support\Media;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

// MASS ASSIGNMENT: only these columns can be filled in bulk.
// 'role' is deliberately NOT here. If it were, anyone registering could send
// role=admin in the form and make themselves an admin.
#[Fillable(['name', 'email', 'password'])]
// HIDDEN: these columns are left out whenever a user is converted to JSON,
// so passwords never leak through the API.
#[Hidden(['password', 'remember_token'])]
// MustVerifyEmail: new accounts get a "confirm your email" link (see AppServiceProvider).
// Visitors confirm before saving places or writing reviews (the 'verified' middleware).
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    // CASTS: convert values when reading/writing.
    // 'hashed' automatically encrypts the password whenever it's set.
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // PROFILE PHOTO: $user->avatar_url is its web address, or null (then the
    // initials are shown). asset() like the place photos, so it works on any address.
    protected function avatarUrl(): Attribute
    {
        return Attribute::get(fn () => $this->avatar_path ? Media::url($this->avatar_path) : null);
    }

    // "MR" for Maria Reyes: shown in the circle when there's no photo
    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))
            ->filter()
            ->take(2)
            ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
            ->join('');
    }

    // The "confirm your email" link. If the email service is down, signing up or
    // changing email still works: the error is logged, and "Send the link again" retries.
    public function sendEmailVerificationNotification(): void
    {
        try {
            $this->notify(new VerifyEmail);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // When an account is deleted, its photo goes too
    protected static function booted(): void
    {
        // A new email address has to be confirmed again; the link goes to the new one
        static::updating(function (User $user) {
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
        });
        static::updated(function (User $user) {
            if ($user->wasChanged('email')) {
                $user->sendEmailVerificationNotification();
            }
        });

        static::deleted(function (User $user) {
            if ($user->avatar_path) {
                Media::removeFolder(Media::photos(), 'avatars/' . $user->id);
            }
        });
    }

    // HELPER: true if this user is an admin. Used later by the role check
    // on admin-only routes: if ($user->isAdmin()) { ... }
    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    // The page each role starts on after logging in:
    // admins -> dashboard, business owners -> My places, visitors -> home
    public function homeUrl(): string
    {
        return match (true) {
            $this->isAdmin() => route('admin.dashboard'),
            $this->isOwner() => route('owner.places.index'),
            default => route('home'),
        };
    }

    // How many submissions wait for an admin: owners to verify + new places + changes.
    // Shown on the dashboard and as a badge on the Approvals menu link.
    public static function pendingApprovalCount(): int
    {
        return OwnerVerification::where('status', OwnerVerification::STATUS_PENDING)->count()
            + Destination::where('status', Destination::STATUS_PENDING)->count()
            + DestinationChange::where('status', DestinationChange::STATUS_PENDING)->count();
    }

    // HELPER: true if this user is a business owner (manages their own places)
    public function isOwner(): bool
    {
        return $this->role === 'owner';
    }

    // HELPER: an owner whose business an admin has checked and approved.
    // Only verified owners may add or edit places.
    public function isVerifiedOwner(): bool
    {
        return $this->isOwner() && $this->ownerVerification?->isApproved() === true;
    }

    // RELATIONSHIP: the business details this owner sent for checking (or null)
    public function ownerVerification(): HasOne
    {
        return $this->hasOne(OwnerVerification::class);
    }

    // RELATIONSHIP: the places this business owner manages
    public function ownedDestinations(): HasMany
    {
        return $this->hasMany(Destination::class, 'owner_id');
    }

    // RELATIONSHIP: destinations this user saved (many-to-many via favorites).
    // $user->favorites gives you the list.
    // The row also says whether they've been there (visited_at) and holds their own note.
    public function favorites(): BelongsToMany
    {
        return $this->belongsToMany(Destination::class, 'favorites')
            ->using(Favorite::class)
            ->withPivot(['visited_at', 'note'])
            ->withTimestamps();
    }

    // ---------------------------------------------------------------
    // PREFERENCES (visitors): what they enjoy, their budget and distance.
    // The recommendations read these.
    // ---------------------------------------------------------------

    // RELATIONSHIP: trip plans they saved (Saved > Plans)
    public function tripPlans(): HasMany
    {
        return $this->hasMany(TripPlan::class);
    }

    // RELATIONSHIP: budget and distance (one row), or null if not set yet
    public function preference(): HasOne
    {
        return $this->hasOne(UserPreference::class);
    }

    // RELATIONSHIP: interests this visitor enjoys (many-to-many via interest_user)
    public function preferredInterests(): BelongsToMany
    {
        return $this->belongsToMany(Interest::class)->withTimestamps()->orderBy('name');
    }

    // RELATIONSHIP: place types this visitor likes (many-to-many via category_user)
    public function preferredCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class)->withTimestamps()->orderBy('name');
    }

    // Has this visitor set their preferences? (Skipping the setup doesn't count.)
    public function hasPreferences(): bool
    {
        return $this->preference()->exists();
    }

    // RELATIONSHIP: reviews this user wrote (one user, many reviews).
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }
}
