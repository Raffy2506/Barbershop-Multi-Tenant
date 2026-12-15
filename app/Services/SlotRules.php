<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Exceptions\BusinessConflict;
use App\Models\BarberProfile;
use App\Models\BarberSchedule;
use App\Models\Branch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SlotRules
{
    public function assertWindow(CarbonImmutable $start): void
    {
        if ($start->lessThan(now()->addMinutes(30)) || $start->greaterThan(now()->addDays(60)) || $start->second !== 0 || $start->minute % 5 !== 0) {
            throw new BusinessConflict('Choose a five-minute slot, 30 minutes to 60 days ahead.');
        }
    }

    public function assertFree(BarberProfile $barber, Branch $branch, int $identityId, int $customerId, CarbonImmutable $start, CarbonImmutable $end, ?int $exclude = null): void
    {
        $this->assertWindow($start);
        $localStart = $start->setTimezone($branch->timezone);
        $localEnd = $end->setTimezone($branch->timezone);
        if ($localStart->toDateString() !== $localEnd->toDateString() || ! BarberSchedule::query()
            ->where('barber_profile_id', $barber->id)->where('weekday', $localStart->dayOfWeekIso)
            ->where('starts_at', '<=', $localStart->format('H:i:s'))->where('ends_at', '>=', $localEnd->format('H:i:s'))->exists()) {
            throw new BusinessConflict('Outside barber working hours.');
        }
        // Explicit global queries only for collision detection. Never return foreign tenant rows.
        // Locking reads avoid stale REPEATABLE READ snapshots after waiting for the user row.
        $overlap = DB::table('bookings')->join('barber_profiles', 'barber_profiles.id', '=', 'bookings.barber_profile_id')
            ->join('tenant_memberships', 'tenant_memberships.id', '=', 'barber_profiles.membership_id')
            ->where('tenant_memberships.user_id', $identityId)->whereIn('bookings.status', BookingStatus::blocking())
            ->when($exclude !== null, fn ($q) => $q->where('bookings.id', '!=', $exclude))->where('bookings.starts_at', '<', $end)->where('bookings.ends_at', '>', $start)
            ->select('bookings.id')->lockForUpdate()->first();
        $timeOff = DB::table('barber_time_off')->join('barber_profiles', 'barber_profiles.id', '=', 'barber_time_off.barber_profile_id')
            ->join('tenant_memberships', 'tenant_memberships.id', '=', 'barber_profiles.membership_id')
            ->where('tenant_memberships.user_id', $identityId)->where('barber_time_off.starts_at', '<', $end)->where('barber_time_off.ends_at', '>', $start)->lockForUpdate()->first(['barber_time_off.id']);
        // Customers cannot reserve simultaneous appointments either, even in different tenants.
        $customerOverlap = DB::table('bookings')->where('customer_id', $customerId)->whereIn('status', BookingStatus::blocking())
            ->when($exclude !== null, fn ($q) => $q->where('id', '!=', $exclude))->where('starts_at', '<', $end)->where('ends_at', '>', $start)->lockForUpdate()->first(['id']);
        if ($overlap !== null || $timeOff !== null || $customerOverlap !== null) {
            throw new BusinessConflict('Selected slot is no longer available.');
        }
    }
}
