<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// A VISITOR'S BUDGET AND DISTANCE (one row per visitor).
// Their interests and place types are separate many-to-many lists on User:
// $user->preferredInterests, $user->preferredCategories.
// The recommendations (step 3) read all of these.
class UserPreference extends Model
{
    // DISTANCE CHOICES in km => [label, hint]. Calauan is about 10 km across.
    // "Any distance" (null) is the default, so it isn't listed here.
    public const DISTANCES = [
        2 => ['Within 2 km', 'Walking distance or a short tricycle ride'],
        5 => ['Within 5 km', 'Around town'],
        10 => ['Within 10 km', 'Anywhere in Calauan and just outside'],
    ];

    protected $fillable = ['max_price_level', 'max_distance_km'];

    protected function casts(): array
    {
        return [
            'max_price_level' => 'integer',
            'max_distance_km' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // "Up to ₱", or "Any price"
    public function budgetLabel(): string
    {
        return Destination::BUDGET_CHOICES[$this->max_price_level][0] ?? 'Any price';
    }

    // "Within 5 km", or "Any distance"
    public function distanceLabel(): string
    {
        return self::DISTANCES[$this->max_distance_km][0] ?? 'Any distance';
    }
}
