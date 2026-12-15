<?php

namespace App\Actions\Booking;

use App\Models\Booking;
use App\Models\Tenant;
use App\Services\AuditTrail;
use App\Tenancy\TenantTransaction;

final class ExpireBookings
{
    public function __construct(private TenantTransaction $transactions, private AuditTrail $audit) {}

    public function handle(): int
    {
        $count = 0;
        Tenant::query()->where('status', 'active')->chunkById(50, function ($tenants) use (&$count): void {
            foreach ($tenants as $tenant) {
                $count += $this->transactions->run($tenant, null, function (): int {
                    $changed = 0;
                    $bookings = Booking::query()->where('status', 'pending')->whereNotNull('hold_until')->where('hold_until', '<=', now())->whereDoesntHave('payments', fn ($q) => $q->whereIn('status', ['creating', 'pending', 'paid', 'review']))->orderBy('id')->limit(100)->lockForUpdate()->get();
                    foreach ($bookings as $booking) {
                        // An unknown remote checkout may still settle. Do not release it blindly.
                        if ($booking->payments()->whereIn('status', ['creating', 'pending', 'paid', 'review'])->exists()) {
                            continue;
                        }
                        $booking->status = 'expired';
                        $booking->hold_until = null;
                        $booking->save();
                        $this->audit->record(null, 'booking.expired', 'booking', $booking->id);
                        app(\App\Services\BookingNotice::class)->record($booking, 'expired');
                        $changed++;
                    }

                    return $changed;
                });
            }
        });

        return $count;
    }
}
