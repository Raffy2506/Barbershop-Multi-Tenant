<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable(['barber_profile_id', 'starts_at', 'ends_at'])]
class BarberTimeOff extends TenantModel
{
    protected $table = 'barber_time_off';

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'ends_at' => 'immutable_datetime'];
    }
}
