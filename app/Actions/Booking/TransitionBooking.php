<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Exceptions\BusinessConflict;
use App\Models\Booking;
use App\Models\Tenant;
use App\Models\User;
use App\Policies\BookingPolicy;
use App\Services\AuditTrail;
use App\Tenancy\TenantTransaction;

final class TransitionBooking
{
    public function __construct(private TenantTransaction $transactions, private BookingPolicy $policy, private AuditTrail $audit) {}

    public function handle(Tenant $tenant, User $actor, string $reference, BookingStatus $target): Booking
    {
        return $this->transactions->run($tenant, $actor, function (Tenant $tenant, ?User $actor) use ($reference, $target): Booking {
            $booking = Booking::query()->where('reference', $reference)->lockForUpdate()->firstOrFail();
            abort_unless($actor !== null && ($target === BookingStatus::Cancelled ? $this->policy->cancel($actor, $booking) : $this->policy->operate($actor, $booking)), 403);
            $current = BookingStatus::from($booking->status);
            if ($current === $target) {
                return $booking;
            }
            $allowed = match ($current) {
                BookingStatus::Pending => [BookingStatus::Cancelled],
                BookingStatus::Confirmed => $booking->payment_mode === 'at_venue' ? [BookingStatus::CheckedIn, BookingStatus::NoShow, BookingStatus::Cancelled] : [BookingStatus::CheckedIn, BookingStatus::NoShow],
                BookingStatus::CheckedIn => [BookingStatus::InProgress],
                BookingStatus::InProgress => [BookingStatus::Completed],
                default => [],
            };
            if (! in_array($target, $allowed, true)) {
                throw new BusinessConflict('Invalid booking status transition.');
            }
            if ($target === BookingStatus::Cancelled && $current === BookingStatus::Confirmed && now()->greaterThanOrEqualTo($booking->starts_at)) {
                throw new BusinessConflict('Appointment already started.');
            }
            if ($target === BookingStatus::Cancelled && $booking->payments()->whereIn('status', ['creating', 'pending', 'paid', 'review'])->exists()) {
                throw new BusinessConflict('Payment must be resolved before cancellation.');
            }
            if ($target === BookingStatus::CheckedIn && (now()->lessThan($booking->starts_at->subMinutes(15)) || now()->greaterThanOrEqualTo($booking->ends_at))) {
                throw new BusinessConflict('Check-in is outside the appointment window.');
            }
            if ($target === BookingStatus::NoShow && now()->lessThan($booking->ends_at)) {
                throw new BusinessConflict('No-show can only be recorded after the appointment.');
            }
            if ($target === BookingStatus::Cancelled) {
                $booking->hold_until = null;
            }
            $booking->status = $target->value;
            $booking->save();
            $this->audit->record($actor, 'booking.'.$target->value, 'booking', $booking->id);
            app(\App\Services\BookingNotice::class)->record($booking, $target->value);

            return $booking;
        });
    }
}
