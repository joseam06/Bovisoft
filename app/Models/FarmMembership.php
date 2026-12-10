<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Memberships are written only through FarmAccess, never from request mass assignment. */
class FarmMembership extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime', 'revoked_at' => 'datetime', 'version' => 'integer'];
    }

    public function finca(): BelongsTo { return $this->belongsTo(Finca::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
