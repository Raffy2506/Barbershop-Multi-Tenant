<?php

namespace App\Actions\Booking;

use App\Exceptions\BusinessConflict;
use App\Models\BarberProfile;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Policies\BookingPolicy;
use App\Services\AuditTrail;
use App\Services\BookingNotice;
use App\Services\SlotRules;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantTransaction;
use Carbon\CarbonImmutable;

final class ManageReservation
{
    public function __construct(private TenantTransaction $transactions, private TenantAccess $access, private BookingPolicy $policy, private AuditTrail $audit, private BookingNotice $notice, private SlotRules $slots) {}

    public function confirmAtVenue(Tenant $tenant, User $actor, string $reference): Booking
    {
        abort_unless(config('cutlane.pay_at_venue') === true, 404);
        return $this->transactions->run($tenant, $actor, function (Tenant $tenant, User $fresh) use ($reference): Booking {
            abort_unless($this->access->manage($fresh, $tenant), 403);
            $booking = Booking::query()->where('reference', $reference)->lockForUpdate()->firstOrFail();
            if ($booking->status === 'confirmed' && $booking->payment_mode === 'at_venue') {
                return $booking;
            }
            if ($booking->status !== 'pending' || $booking->hold_until === null || $booking->hold_until->lessThanOrEqualTo(now()) || $booking->starts_at->lessThanOrEqualTo(now())) {
                throw new BusinessConflict('Booking is no longer confirmable.');
            }
            $this->assertNoPayment($booking);
            $booking->payment_mode = 'at_venue';
            $booking->status = 'confirmed';
            $booking->hold_until = null;
            $booking->save();
            $this->audit->record($fresh, 'booking.confirmed_at_venue', 'booking', $booking->id);
            $this->notice->record($booking, 'confirmed');
            return $booking;
        });
    }

    public function reschedule(Tenant $tenant, User $actor, string $reference, CarbonImmutable $start): Booking
    {
        return $this->transactions->run($tenant, $actor, function (Tenant $tenant, User $fresh) use ($reference, $start): Booking {
            $booking = Booking::query()->where('reference', $reference)->lockForUpdate()->firstOrFail();
            abort_unless($this->policy->cancel($fresh, $booking), 404);
            if (! ($booking->status === 'pending' && $booking->hold_until?->isFuture() || $booking->status === 'confirmed' && $booking->payment_mode === 'at_venue') || $booking->starts_at->lessThanOrEqualTo(now())) {
                throw new BusinessConflict('Booking cannot be rescheduled.');
            }
            $this->assertNoPayment($booking);
            $customer = User::query()->whereKey($booking->customer_id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->customer($customer), 409);
            $barber = BarberProfile::query()->where('is_active', true)->findOrFail($booking->barber_profile_id);
            $membership = TenantMembership::query()->where('status', 'active')->where('role', 'barber')->findOrFail($barber->membership_id);
            $identity = User::query()->whereKey($membership->user_id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->eligible($identity), 409);
            $branch = Branch::query()->where('is_active', true)->findOrFail($barber->branch_id);
            $duration = (int) $booking->items()->sum('duration_minutes');
            abort_unless($duration > 0 && $duration <= 480, 409);
            $start = $start->utc();
            $end = $start->addMinutes($duration);
            $this->slots->assertFree($barber, $branch, $identity->id, $customer->id, $start, $end, $booking->id);
            if ($booking->starts_at->equalTo($start)) {
                return $booking;
            }
            $booking->starts_at = $start;
            $booking->ends_at = $end;
            $booking->save(); // Retain original quote, reference, idempotency key and hold deadline.
            $this->audit->record($fresh, 'booking.rescheduled', 'booking', $booking->id);
            $this->notice->record($booking, 'rescheduled');
            return $booking;
        });
    }

    private function assertNoPayment(Booking $booking): void
    {
        if ($booking->payments()->whereNotIn('status', ['failed', 'expired'])->exists()) {
            throw new BusinessConflict('Payment requires resolution.');
        }
    }
}
