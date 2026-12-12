<?php

namespace App\Models;

use App\Support\Media;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Destination extends Model
{
    // HasFactory: lets tests create fake rows (Destination::factory()->create())
    use HasFactory;

    // APPROVAL STATUS: owners' new places start as pending; only approved ones are public
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    // Calauan's time zone, for "Open now". The app itself runs in UTC.
    public const TIMEZONE = 'Asia/Manila';

    // PRICE LEVELS: the number is saved (so the budget filter can compare them),
    // the symbol and words are shown.
    // How long a visit usually takes (minutes => words), for the place form's list
    public const VISIT_LENGTHS = [
        15 => '15 minutes',
        30 => '30 minutes',
        45 => '45 minutes',
        60 => '1 hour',
        90 => '1½ hours',
        120 => '2 hours',
        180 => '3 hours',
        240 => '4 hours (half a day)',
        480 => '8 hours (a whole day)',
    ];

    public const PRICE_LEVELS = [
        0 => ['symbol' => 'Free', 'label' => 'Free'],
        1 => ['symbol' => '₱', 'label' => 'Budget-friendly'],
        2 => ['symbol' => '₱₱', 'label' => 'Mid-range'],
        3 => ['symbol' => '₱₱₱', 'label' => 'Premium'],
    ];

    // BUDGET CHOICES: a ceiling on the price levels above, used by the /places
    // filter and the visitors' preferences. [short label, the words under it]
    // "Any price" (no ceiling) is the default, so it isn't listed here.
    public const BUDGET_CHOICES = [
        0 => ['Free only', 'No fee to visit'],
        1 => ['Up to ₱', 'Budget-friendly'],
        2 => ['Up to ₱₱', 'Budget-friendly or mid-range'],
    ];

    // MASS ASSIGNMENT: the columns that can be filled in bulk
    protected $fillable = [
        'category_id',
        'name',
        'description',
        'address',
        'latitude',
        'longitude',
        'is_featured',
        'is_hot',
        'is_new',
        'phone',
        'email',
        'website',
        'facebook',
        'price_level',
        'price_note',
        // For the trip planner: usual spend per person (pesos) and visit length
        'spend_min',
        'spend_max',
        'visit_minutes',
    ];

    // CASTS: convert database values into proper PHP types when reading.
    // Without these, PostgreSQL booleans and decimals may come back as plain strings.
    protected function casts(): array
    {
        return [
            'is_featured' => 'boolean',
            'is_hot' => 'boolean',
            'is_new' => 'boolean',
            'price_level' => 'integer',
            'spend_min' => 'integer',
            'spend_max' => 'integer',
            'visit_minutes' => 'integer',
            'reviewed_at' => 'datetime',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
        ];
    }

    // QUERY SCOPE: only the places the public may see (approved by an admin).
    // Every public list must use this: Destination::approved()->...
    public function scopeApproved(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_APPROVED);
    }

    // ADMIN LIST FILTERS: ?show=featured etc. on the destinations list.
    // Featured / Hot / New count live places only (the same as the dashboard numbers).
    public const LIST_FILTERS = [
        'live' => 'Live',
        'featured' => '⭐ Featured',
        'hot' => '🔥 Hot',
        'new' => '✨ New',
        'pending' => 'Waiting for approval',
        'rejected' => 'Not approved',
    ];

    public function scopeListFilter(Builder $query, ?string $filter): Builder
    {
        return match ($filter) {
            'live' => $query->approved(),
            'featured' => $query->approved()->where('is_featured', true),
            'hot' => $query->approved()->where('is_hot', true),
            'new' => $query->approved()->where('is_new', true),
            'pending' => $query->where('status', self::STATUS_PENDING),
            'rejected' => $query->where('status', self::STATUS_REJECTED),
            default => $query,   // no filter: everything
        };
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    // QUERY SCOPE: a reusable, named piece of a query.
    // Destination::featured() = the places the admin marked as featured.
    // The word 'scope' in the method name is how Laravel recognizes it,
    // and you call it without that word: ->featured()
    public function scopeFeatured(Builder $query): Builder
    {
        return $query->where('is_featured', true);
    }

    // ---------------------------------------------------------------
    // DIRECTORY FILTERS (the /places page; the recommendations will reuse them)
    // Each one does nothing when its value is empty, so they can be chained freely:
    // Destination::approved()->search($q)->ofType($type)->withinBudget($budget)
    // ---------------------------------------------------------------

    // KEYWORD SEARCH: the words can be in the name, description or address,
    // or be the name of the place's type ("café") or one of its interests ("nature").
    // ILIKE ignores upper/lower case, and unaccent() (a PostgreSQL extension, see the
    // 2026_12_05 migration) ignores accents, so "cafe" finds "Café".
    // The OR's are wrapped in one where(...) so they stay in brackets:
    // ... AND (name ILIKE ... OR description ILIKE ... OR ...)
    public function scopeSearch(Builder $query, ?string $keyword): Builder
    {
        $keyword = trim((string) $keyword);

        if ($keyword === '') {
            return $query;
        }

        // % and _ are wildcards in LIKE; escape them so they're searched as plain text.
        // The ? placeholder sends the words separately from the SQL (no SQL injection).
        $pattern = '%' . addcslashes($keyword, '%_\\') . '%';
        $matches = fn (string $column) => ["unaccent({$column}) ILIKE unaccent(?)", [$pattern]];

        return $query->where(function (Builder $query) use ($matches) {
            $query->whereRaw(...$matches('destinations.name'))
                ->orWhereRaw(...$matches('destinations.description'))
                ->orWhereRaw(...$matches('destinations.address'))
                ->orWhereHas('category', fn (Builder $q) => $q->whereRaw(...$matches('categories.name')))
                ->orWhereHas('interests', fn (Builder $q) => $q->whereRaw(...$matches('interests.name')));
        });
    }

    // PLACE TYPE: only places of this category (null = all types)
    public function scopeOfType(Builder $query, ?int $categoryId): Builder
    {
        return $categoryId ? $query->where('category_id', $categoryId) : $query;
    }

    // INTERESTS: places that match AT LEAST ONE of the given interests
    // (picking Nature + Food shows places with either)
    public function scopeWithAnyInterest(Builder $query, array $interestIds): Builder
    {
        if ($interestIds === []) {
            return $query;
        }

        return $query->whereHas('interests', fn (Builder $q) => $q->whereIn('interests.id', $interestIds));
    }

    // BUDGET: a ceiling. Budget 2 (₱₱) shows Free, ₱ and ₱₱ places.
    // Places with no price listed are left out, since we can't promise they fit,
    // unless $includeUnpriced is true (the recommendations keep them, ranked lower).
    public function scopeWithinBudget(Builder $query, ?int $maxPriceLevel, bool $includeUnpriced = false): Builder
    {
        if ($maxPriceLevel === null) {
            return $query;
        }

        return $query->where(function (Builder $query) use ($maxPriceLevel, $includeUnpriced) {
            $query->where('price_level', '<=', $maxPriceLevel)
                ->when($includeUnpriced, fn (Builder $q) => $q->orWhereNull('price_level'));
        });
    }

    // DIRECTORY SORTING (the /places page and the mobile API).
    // 'rating': best average first; places without reviews go last (NULLS LAST);
    // ties: more reviews first. Then the name, always.
    // Needs withAvg('reviews', 'rating') and withCount('reviews') on the query.
    public const SORTS = [
        'name' => 'Name (A to Z)',
        'rating' => 'Highest rated',
    ];

    public function scopeDirectorySort(Builder $query, string $sort): Builder
    {
        if ($sort === 'rating') {
            $query->orderByRaw('reviews_avg_rating DESC NULLS LAST')->orderByDesc('reviews_count');
        }

        return $query->orderBy('name');
    }

    // RELATIONSHIP: each destination belongs to one category.
    // $destination->category gives you its category.
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    // RELATIONSHIP: a destination matches many interests (Nature, Food...), many-to-many.
    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Interest::class)->orderBy('name');
    }

    // RELATIONSHIP: the opening hours, one row per open day.
    public function hours(): HasMany
    {
        return $this->hasMany(DestinationHour::class)->orderBy('day');
    }

    // RELATIONSHIP: the LIVE photos (not the ones waiting in a change request).
    // Sorted with the primary photo first, then in upload order.
    public function images(): HasMany
    {
        return $this->hasMany(DestinationImage::class)
            ->whereNull('destination_change_id')
            ->orderByDesc('is_primary')
            ->orderBy('id');
    }

    // RELATIONSHIP: the one primary photo (the cover shown on cards), or null.
    public function primaryImage(): HasOne
    {
        return $this->hasOne(DestinationImage::class)
            ->whereNull('destination_change_id')
            ->where('is_primary', true);
    }

    // RELATIONSHIP: the business owner who manages this place (null = admins only)
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    // RELATIONSHIP: the admin who last approved or rejected this place
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    // RELATIONSHIP: every change request ever submitted for this place
    public function changes(): HasMany
    {
        return $this->hasMany(DestinationChange::class);
    }

    // RELATIONSHIP: the change waiting for approval, or null (there's at most one)
    public function pendingChange(): HasOne
    {
        return $this->hasOne(DestinationChange::class)->where('status', DestinationChange::STATUS_PENDING);
    }

    // RELATIONSHIP: the most recent change request, whatever its status
    // (the owner's list uses it to show "Changes rejected: reason")
    public function latestChange(): HasOne
    {
        return $this->hasOne(DestinationChange::class)->latestOfMany();
    }

    // When a destination is deleted, the database removes its photo rows
    // (cascadeOnDelete), but not the files. This deletes its whole photo folder.
    protected static function booted(): void
    {
        static::deleted(function (Destination $destination) {
            Media::removeFolder(Media::photos(), 'destinations/' . $destination->id);
        });
    }

    // RELATIONSHIP: one destination has many reviews.
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    // RELATIONSHIP: many users can favorite this destination (many-to-many),
    // stored in the favorites pivot table.
    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }

    // ---------------------------------------------------------------
    // HELPERS used by the pages (and later by the API)
    // ---------------------------------------------------------------

    // ['symbol' => '₱₱', 'label' => 'Mid-range'], or null when no price is set
    public function price(): ?array
    {
        return self::PRICE_LEVELS[$this->price_level] ?? null;
    }

    // "₱150–300", "₱200", "Free", or null when not entered
    public function spendLabel(): ?string
    {
        return self::formatSpend($this->spend_min, $this->spend_max);
    }

    public static function formatSpend(?int $min, ?int $max): ?string
    {
        if ($min === null && $max === null) {
            return null;
        }
        [$min, $max] = [$min ?? $max, $max ?? $min];
        if ($max === 0) {
            return 'Free';
        }

        return $min === $max
            ? '₱' . number_format($min)
            : '₱' . number_format($min) . '–' . number_format($max);
    }

    // 90 => "1 hr 30 min", 45 => "45 min"
    public static function formatMinutes(int $minutes): string
    {
        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return trim(($hours ? $hours . ' hr ' : '') . ($rest ? $rest . ' min' : ''));
    }

    // Replace all opening hours with the given ones.
    // $hours: [day number => ['opens_at' => '08:00', 'closes_at' => '17:00']], only the open days.
    // Runs in a transaction, so a failure never leaves a half-saved week.
    public function syncHours(array $hours): void
    {
        DB::transaction(function () use ($hours) {
            $this->hours()->delete();

            foreach ($hours as $day => $times) {
                $this->hours()->create([
                    'day' => $day,
                    'opens_at' => $times['opens_at'],
                    'closes_at' => $times['closes_at'],
                ]);
            }
        });

        $this->unsetRelation('hours');
    }

    // Open right now? true / false, or null when the hours aren't listed.
    // Checks today's hours, and yesterday's in case they run past midnight.
    public function isOpenAt(?CarbonInterface $moment = null): ?bool
    {
        if ($this->hours->isEmpty()) {
            return null;
        }

        $moment ??= now(self::TIMEZONE);
        $yesterday = $moment->copy()->subDay()->dayOfWeek;

        return $this->hours
            ->filter(fn (DestinationHour $hour) => in_array($hour->day, [$moment->dayOfWeek, $yesterday], true))
            ->contains(fn (DestinationHour $hour) => $hour->covers($moment));
    }
}
