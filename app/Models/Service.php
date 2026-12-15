<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'slug', 'description', 'duration_minutes', 'price_minor', 'is_active'])]
class Service extends TenantModel
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'duration_minutes' => 'integer',
            'price_minor' => 'integer',
        ];
    }

    /** @return HasMany<BarberService, $this> */
    public function barberServices(): HasMany
    {
        return $this->hasMany(BarberService::class);
    }
}
