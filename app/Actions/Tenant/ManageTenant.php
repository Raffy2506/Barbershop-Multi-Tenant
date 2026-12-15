<?php

namespace App\Actions\Tenant;

use App\Enums\TenantRole;
use App\Exceptions\BusinessConflict;
use App\Models\BarberProfile;
use App\Models\BarberSchedule;
use App\Models\BarberService;
use App\Models\BarberTimeOff;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantInvitation;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AuditTrail;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantTransaction;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ManageTenant
{
    public function __construct(private TenantTransaction $transactions, private TenantAccess $access, private AuditTrail $audit) {}

    public function create(TenantContext $context, User $actor, array $data): Tenant
    {
        return DB::transaction(function () use ($context, $actor, $data): Tenant {
            $fresh = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->isPlatformAdmin() && $this->access->eligible($fresh), 403);
            if (Tenant::query()->where('slug', $data['slug'])->exists()) {
                throw new BusinessConflict('Tenant slug is taken.');
            }
            $tenant = Tenant::query()->create(['name' => $data['name'], 'slug' => $data['slug'], 'status' => 'active']);
            $context->run($tenant, function () use ($fresh, $tenant, $data): void {
                $this->audit->record($fresh, 'tenant.created', 'tenant', $tenant->id);
                $this->issueInvitation($fresh, $data['partner_email'], TenantRole::Partner);
            });
            return $tenant;
        }, 3);
    }

    public function manage(Tenant $tenant, User $actor, Closure $operation): mixed
    {
        return $this->transactions->run($tenant, $actor, function (Tenant $tenant, ?User $actor) use ($operation): mixed {
            abort_unless($actor !== null && $this->access->manage($actor, $tenant), 403);
            return $operation($actor);
        });
    }

    public function invite(Tenant $tenant, User $actor, string $email): TenantInvitation
    {
        return $this->manage($tenant, $actor, fn (User $fresh) => $this->issueInvitation($fresh, $email, TenantRole::Barber));
    }

    private function issueInvitation(User $actor, string $email, TenantRole $role): TenantInvitation
    {
        $email = Str::lower(trim($email));
        $existing = TenantInvitation::query()->where('email', $email)->where('role', $role->value)->whereNull('accepted_at')->where('expires_at', '>', now())->first();
        if ($existing !== null) {
            return $existing;
        }
        $invite = TenantInvitation::query()->create(['reference' => (string) Str::uuid(), 'email' => $email, 'role' => $role->value, 'invited_by' => $actor->id, 'expires_at' => now()->addDays(3)]);
        $this->audit->record($actor, 'tenant.invited', 'invitation', $invite->id);
        return $invite;
    }

    public function accept(User $actor, string $reference): void
    {
        $row = DB::table('tenant_invitations')->where('reference', $reference)->where('email', Str::lower($actor->email))->first(['id', 'tenant_id']);
        abort_if($row === null, 404);
        $tenant = Tenant::query()->findOrFail($row->tenant_id);
        $this->transactions->run($tenant, $actor, function (Tenant $tenant, ?User $fresh) use ($row): void {
            abort_unless($fresh !== null && ! $fresh->isPlatformAdmin(), 403);
            $invite = TenantInvitation::query()->whereKey($row->id)->lockForUpdate()->firstOrFail();
            abort_unless(hash_equals($invite->email, Str::lower($fresh->email)), 404);
            if ($invite->accepted_at !== null) {
                return;
            }
            if ($invite->expires_at->isPast()) {
                throw new BusinessConflict('Invitation expired.');
            }
            $issuer = User::query()->find($invite->invited_by);
            abort_unless($issuer !== null && $this->access->manage($issuer, $tenant) && ($invite->role !== 'partner' || $issuer->isPlatformAdmin()), 403);
            $existing = TenantMembership::query()->where('user_id', $fresh->id)->first();
            if ($existing !== null) {
                if ($existing->status !== 'active' || $existing->role->value !== $invite->role) {
                    throw new BusinessConflict('Existing membership must be resolved by an administrator.');
                }
            } else {
                TenantMembership::query()->create(['user_id' => $fresh->id, 'role' => TenantRole::from($invite->role), 'status' => 'active']);
            }
            $invite->accepted_at = now();
            $invite->save();
            $this->audit->record($fresh, 'tenant.invitation_accepted', 'invitation', $invite->id);
        });
    }

    public function branch(Tenant $tenant, User $actor, array $data): Branch
    {
        return $this->manage($tenant, $actor, function (User $fresh) use ($data): Branch {
            if (Branch::query()->where('slug', $data['slug'])->exists()) {
                throw new BusinessConflict('Branch slug is taken.');
            }
            $branch = Branch::query()->create($data);
            $this->audit->record($fresh, 'branch.created', 'branch', $branch->id);
            return $branch;
        });
    }

    public function service(Tenant $tenant, User $actor, array $data): Service
    {
        return $this->manage($tenant, $actor, function (User $fresh) use ($data): Service {
            if (Service::query()->where('slug', $data['slug'])->exists()) {
                throw new BusinessConflict('Service slug is taken.');
            }
            $service = Service::query()->create($data);
            $this->audit->record($fresh, 'service.created', 'service', $service->id);
            return $service;
        });
    }

    public function profile(Tenant $tenant, User $actor, array $data): BarberProfile
    {
        return $this->manage($tenant, $actor, function (User $fresh) use ($data): BarberProfile {
            $member = TenantMembership::query()->whereKey($data['membership_id'])->where('role', 'barber')->where('status', 'active')->firstOrFail();
            $user = User::query()->whereKey($member->user_id)->lockForUpdate()->firstOrFail();
            abort_unless($this->access->eligible($user), 409);
            Branch::query()->whereKey($data['branch_id'])->where('is_active', true)->firstOrFail();
            if (BarberProfile::query()->where('membership_id', $member->id)->where('branch_id', $data['branch_id'])->exists()) {
                throw new BusinessConflict('Barber profile already exists.');
            }
            $profile = BarberProfile::query()->create($data);
            $this->audit->record($fresh, 'barber.created', 'barber', $profile->id);
            return $profile;
        });
    }

    public function assignService(Tenant $tenant, User $actor, int $profile, int $service): void
    {
        $this->manage($tenant, $actor, function (User $fresh) use ($profile, $service): void {
            BarberProfile::query()->whereKey($profile)->firstOrFail();
            Service::query()->whereKey($service)->where('is_active', true)->firstOrFail();
            $assignment = BarberService::query()->firstOrCreate(['barber_profile_id' => $profile, 'service_id' => $service]);
            if ($assignment->wasRecentlyCreated) {
                $this->audit->record($fresh, 'barber.service_assigned', 'barber', $profile);
            }
        });
    }

    public function schedule(Tenant $tenant, User $actor, int $profileId, array $data): BarberSchedule
    {
        return $this->manage($tenant, $actor, function (User $fresh) use ($profileId, $data): BarberSchedule {
            $profile = BarberProfile::query()->findOrFail($profileId);
            if ($data['starts_at'] >= $data['ends_at'] || BarberSchedule::query()->where('barber_profile_id', $profile->id)->where('weekday', $data['weekday'])->where('starts_at', '<', $data['ends_at'])->where('ends_at', '>', $data['starts_at'])->exists()) {
                throw new BusinessConflict('Schedule interval overlaps or is invalid.');
            }
            $schedule = BarberSchedule::query()->create(['barber_profile_id' => $profile->id, ...$data]);
            $this->audit->record($fresh, 'barber.schedule_created', 'barber', $profile->id);
            return $schedule;
        });
    }

    public function timeOff(Tenant $tenant, User $actor, int $profileId, CarbonImmutable $start, CarbonImmutable $end): BarberTimeOff
    {
        return $this->manage($tenant, $actor, function (User $fresh) use ($profileId, $start, $end): BarberTimeOff {
            $profile = BarberProfile::query()->findOrFail($profileId);
            $member = TenantMembership::query()->findOrFail($profile->membership_id);
            User::query()->whereKey($member->user_id)->lockForUpdate()->firstOrFail();
            $collision = DB::table('bookings')->join('barber_profiles', 'barber_profiles.id', '=', 'bookings.barber_profile_id')
                ->join('tenant_memberships', 'tenant_memberships.id', '=', 'barber_profiles.membership_id')
                ->where('tenant_memberships.user_id', $member->user_id)->whereIn('bookings.status', ['pending', 'confirmed', 'checked_in', 'in_progress'])
                ->where('bookings.starts_at', '<', $end)->where('bookings.ends_at', '>', $start)->lockForUpdate()->first(['bookings.id']);
            if ($start->lessThan(now()) || $end->lessThanOrEqualTo($start) || $end->greaterThan($start->addDays(30)) || $collision !== null) {
                throw new BusinessConflict('Time off is invalid or overlaps a booking.');
            }
            $record = BarberTimeOff::query()->create(['barber_profile_id' => $profile->id, 'starts_at' => $start, 'ends_at' => $end]);
            $this->audit->record($fresh, 'barber.time_off_created', 'barber', $profile->id);
            return $record;
        });
    }
}
