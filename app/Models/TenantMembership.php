<?php

namespace App\Models;

use App\Enums\TenantRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'role', 'status'])]
class TenantMembership extends TenantModel
{
    protected function casts(): array
    {
        return [
            'role' => TenantRole::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<BarberProfile, $this> */
    public function barberProfiles(): HasMany
    {
        return $this->hasMany(BarberProfile::class, 'membership_id');
    }
}
