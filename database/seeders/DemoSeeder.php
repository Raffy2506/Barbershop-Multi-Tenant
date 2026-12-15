<?php

namespace Database\Seeders;

use App\Enums\PlatformRole;
use App\Enums\TenantRole;
use App\Models\BarberProfile;
use App\Models\BarberSchedule;
use App\Models\BarberService;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Branch;
use App\Models\Payment;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo data is allowed only in local/testing environments.');
        }

        DB::transaction(function (): void {
            $this->account('admin', 'Cutlane Admin', PlatformRole::Admin);
            $customer = $this->account('customer', 'Demo Customer');

            foreach (['north' => 'Cutlane North Demo', 'south' => 'Cutlane South Demo'] as $slug => $name) {
                $tenant = Tenant::query()->firstOrCreate(['slug' => $slug], ['name' => $name]);
                $partner = $this->account("partner.{$slug}", "Partner {$name}");
                $barber = $this->account("barber.{$slug}", "Barber {$name}");

                app(TenantContext::class)->run($tenant, function () use ($slug, $partner, $barber, $customer): void {
                    TenantMembership::query()->firstOrCreate([
                        'user_id' => $partner->id,
                    ], ['role' => TenantRole::Partner, 'status' => 'active']);

                    $membership = TenantMembership::query()->firstOrCreate([
                        'user_id' => $barber->id,
                    ], ['role' => TenantRole::Barber, 'status' => 'active']);

                    $branch = Branch::query()->firstOrCreate(['slug' => 'main'], [
                        'name' => 'Main Branch', 'address' => 'Surabaya (demo)', 'timezone' => 'Asia/Jakarta',
                    ]);
                    Branch::query()->firstOrCreate(['slug' => 'second'], [
                        'name' => 'Second Branch', 'timezone' => 'Asia/Jakarta',
                    ]);
                    $profile = BarberProfile::query()->firstOrCreate([
                        'membership_id' => $membership->id, 'branch_id' => $branch->id,
                    ], ['display_name' => $barber->name]);

                    $haircut = null;
                    foreach ([['haircut', 'Signature Haircut', 45, 75000], ['beard', 'Beard Trim', 20, 35000], ['wash', 'Hair Wash', 15, 25000]] as [$serviceSlug, $serviceName, $duration, $price]) {
                        $service = Service::query()->firstOrCreate(['slug' => $serviceSlug], [
                            'name' => $serviceName, 'duration_minutes' => $duration, 'price_minor' => $price,
                        ]);
                        BarberService::query()->firstOrCreate(['barber_profile_id' => $profile->id, 'service_id' => $service->id]);
                        if ($serviceSlug === 'haircut') {
                            $haircut = $service;
                        }
                    }
                    if ($haircut === null) {
                        throw new RuntimeException('Missing demo haircut.');
                    }
                    foreach (range(1, 6) as $weekday) {
                        BarberSchedule::query()->firstOrCreate([
                            'barber_profile_id' => $profile->id, 'weekday' => $weekday, 'starts_at' => '10:00:00',
                        ], ['ends_at' => '19:00:00']);
                    }
                    $suffix = $slug === 'north' ? '1' : '2';
                    $start = now('Asia/Jakarta')->next('Monday')->setTime($slug === 'north' ? 11 : 13, 0)->utc();
                    $booking = Booking::query()->firstOrCreate([
                        'reference' => '10000000-0000-4000-8000-00000000000'.$suffix,
                    ], [
                        'branch_id' => $branch->id, 'barber_profile_id' => $profile->id,
                        'customer_id' => $customer->id, 'status' => 'pending', 'starts_at' => $start,
                        'ends_at' => $start->addMinutes(45), 'currency' => 'IDR', 'total_minor' => 75000,
                    ]);
                    if ($booking->wasRecentlyCreated) {
                        $booking->hold_until = now()->addMinutes(15);
                        $booking->save();
                    }
                    BookingItem::query()->firstOrCreate(['booking_id' => $booking->id, 'service_id' => $haircut->id], [
                        'service_name' => 'Signature Haircut', 'duration_minutes' => 45, 'price_minor' => 75000,
                    ]);
                    Payment::query()->firstOrCreate(['reference' => '20000000-0000-4000-8000-00000000000'.$suffix], [
                        'booking_id' => $booking->id, 'provider' => 'demo', 'status' => 'failed',
                        'currency' => 'IDR', 'amount_minor' => 75000,
                    ]);
                });
            }
        });
    }

    private function account(string $key, string $name, PlatformRole $role = PlatformRole::Customer): User
    {
        $email = $key.'@cutlane.test';
        $user = User::query()->where('email', $email)->first();
        if ($user !== null) {
            if ($user->platform_role !== $role) {
                throw new RuntimeException('Demo email already exists with a different platform role: '.$email);
            }

            return $user;
        }

        $user = new User(['email' => $email, 'name' => $name, 'password' => 'CutlaneDemo!2026']);
        $user->platform_role = $role;
        $user->email_verified_at = now();
        $user->save();

        return $user;
    }
}
