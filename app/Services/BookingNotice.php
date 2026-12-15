<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BookingNotice
{
    // Insert inside the same transaction. No external network effects or duplicate job retries.
    public function record(Booking $booking, string $event): void
    {
        if ($booking->customer_id === null) {
            return;
        }
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(), 'type' => 'booking', 'notifiable_type' => (new User)->getMorphClass(),
            'notifiable_id' => $booking->customer_id,
            'data' => json_encode(['event' => $event, 'reference' => $booking->reference, 'tenant' => app(TenantContext::class)->current()?->slug, 'status' => $booking->status], JSON_THROW_ON_ERROR),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
