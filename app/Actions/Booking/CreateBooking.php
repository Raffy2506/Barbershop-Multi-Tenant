<?php

namespace App\Actions\Booking;

use App\Enums\BookingStatus;
use App\Enums\TenantRole;
use App\Exceptions\BusinessConflict;
use App\Models\BarberProfile;
use App\Models\BarberService;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AuditTrail;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantTransaction;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;

final class CreateBooking
{
    public function __construct(private TenantTransaction $transactions, private TenantAccess $access, private AuditTrail $audit) {}

    public function handle(Tenant $tenant, User $actor, BookingInput $input): Booking
    {
        return $this->transactions->run($tenant, $actor, function (Tenant $tenant, ?User $customer) use ($input): Booking {
            abort_unless($customer !== null && $this->access->customer($customer), 403);
            $existing = Booking::query()->where('customer_id', $customer->id)->where('request_key', $input->requestKey)->first();
            if ($existing !== null) {
                if (! hash_equals((string) $existing->request_hash, $input->hash())) {
                    throw new BusinessConflict('Idempotency key already used for a different request.');
                }

                return $existing;
            }
            // Cap simultaneous holds across tenants. Actor identity is locked by TenantTransaction.
            if (DB::table('bookings')->where('customer_id', $customer->id)->where('status', 'pending')->lockForUpdate()->limit(5)->get(['id'])->count() >= 5) {
                throw new BusinessConflict('Too many pending reservations. Resolve existing holds first.');
            }
            $start = $input->startsAt->utc();
            $barber = BarberProfile::query()->whereKey($input->barberId)->where('is_active', true)->firstOrFail();
            $member = TenantMembership::query()->whereKey($barber->membership_id)->where('status', 'active')->where('role', TenantRole::Barber->value)->firstOrFail();
            // A physical barber may have multiple profiles, including across tenants.
            $identity = User::query()->whereKey($member->user_id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->eligible($identity) && $identity->id !== $customer->id, 409, 'Barber unavailable.');
            $branch = Branch::query()->whereKey($barber->branch_id)->where('is_active', true)->firstOrFail();
            $services = Service::query()->whereIn('id', $input->serviceIds)->where('is_active', true)->orderBy('id')->get();
            $assigned = BarberService::query()->where('barber_profile_id', $barber->id)->whereIn('service_id', $input->serviceIds)->count();
            if ($services->count() !== count($input->serviceIds) || $assigned !== count($input->serviceIds)) {
                throw new BusinessConflict('One or more services are unavailable for this barber.');
            }
            $duration = (int) $services->sum('duration_minutes');
            $total = (int) $services->sum('price_minor');
            if ($duration < 1 || $duration > 480 || $total < 1 || $total > 100000000) {
                throw new BusinessConflict('Service configuration is invalid.');
            }
            $end = $start->addMinutes($duration);
            app(\App\Services\SlotRules::class)->assertFree($barber, $branch, $identity->id, $customer->id, $start, $end);
            $booking = new Booking([
                'branch_id' => $branch->id, 'barber_profile_id' => $barber->id, 'customer_id' => $customer->id,
                'reference' => (string) Str::uuid(), 'status' => BookingStatus::Pending->value,
                'starts_at' => $start, 'ends_at' => $end, 'total_minor' => $total, 'currency' => 'IDR', 'notes' => $input->notes,
            ]);
            $booking->hold_until = now()->addMinutes(15);
            $booking->request_key = $input->requestKey;
            $booking->request_hash = $input->hash();
            $booking->save();
            foreach ($services as $service) {
                $booking->items()->create(['service_id' => $service->id, 'service_name' => $service->name, 'duration_minutes' => $service->duration_minutes, 'price_minor' => $service->price_minor]);
            }
            $this->audit->record($customer, 'booking.created', 'booking', $booking->id);
            app(\App\Services\BookingNotice::class)->record($booking, 'created');

            return $booking;
        });
    }
}
