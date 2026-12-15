<?php

namespace App\Policies;

use App\Enums\TenantRole;
use App\Models\BarberProfile;
use App\Models\Booking;
use App\Models\User;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;

final class BookingPolicy
{
    public function __construct(private TenantAccess $access, private TenantContext $context) {}

    public function view(User $user, Booking $booking): bool
    {
        $tenant = $this->context->current();
        if ($tenant === null || (int) $booking->tenant_id !== $tenant->id || ! $this->access->eligible($user)) {
            return false;
        }

        return (int) $booking->customer_id === $user->id || $this->access->manage($user, $tenant) || $this->assigned($user, $booking);
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $this->view($user, $booking) && ((int) $booking->customer_id === $user->id || $this->access->manage($user, $this->context->current()));
    }

    public function operate(User $user, Booking $booking): bool
    {
        return $this->view($user, $booking) && ($this->access->manage($user, $this->context->current()) || $this->assigned($user, $booking));
    }

    public function pay(User $user, Booking $booking): bool
    {
        return $this->view($user, $booking) && $this->access->customer($user) && (int) $booking->customer_id === $user->id;
    }

    private function assigned(User $user, Booking $booking): bool
    {
        $tenant = $this->context->current();
        if ($tenant === null) {
            return false;
        }
        $member = $this->access->member($user, $tenant);

        return $member?->role === TenantRole::Barber && BarberProfile::query()->whereKey($booking->barber_profile_id)->where('membership_id', $member->id)->exists();
    }
}
