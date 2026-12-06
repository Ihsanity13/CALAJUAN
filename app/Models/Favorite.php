<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

// ONE SAVED PLACE (a row of the favorites table, reached as $place->pivot
// through $user->favorites): when it was saved (created_at), when the visitor
// marked it "Been there" (visited_at, null = still "Want to go"), and their note.
class Favorite extends Pivot
{
    protected $table = 'favorites';

    protected function casts(): array
    {
        return [
            'visited_at' => 'datetime',
        ];
    }
}
