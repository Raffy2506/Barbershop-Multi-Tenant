<?php

namespace App\Http\Controllers\Backend;

use App\Actions\Booking\ManageReservation;
use App\Actions\Tenant\ManageTenant;
use App\Enums\BookingStatus;
use App\Exceptions\BusinessConflict;
use App\Models\BarberProfile;
use App\Models\BarberSchedule;
use App\Models\BarberService;
use App\Models\BarberTimeOff;
use App\Models\Booking;
use App\Models\Branch;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Services\AuditTrail;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class OperationsController
{
    private const OPEN = ['pending', 'confirmed', 'checked_in', 'in_progress'];

    public function __construct(private TenantContext $context, private TenantAccess $access, private ManageTenant $manage, private AuditTrail $audit) {}

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->access->eligible($actor), 403);
        return $actor;
    }

    private function tenant(): Tenant
    {
        return $this->context->current() ?? abort(404);
    }

    public function confirm(Request $request, string $tenantSlug, string $reference, ManageReservation $action): JsonResponse
    {
        $booking = $action->confirmAtVenue($this->tenant(), $this->actor($request), $reference);
        return response()->json(['data' => $booking->only(['reference', 'status', 'payment_mode', 'hold_until'])]);
    }

    public function reschedule(Request $request, string $tenantSlug, string $reference, ManageReservation $action): JsonResponse
    {
        $data = $request->validate(['starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP']]);
        $booking = $action->reschedule($this->tenant(), $this->actor($request), $reference, CarbonImmutable::parse($data['starts_at']));
        return response()->json(['data' => $booking->only(['reference', 'status', 'starts_at', 'ends_at', 'total_minor', 'payment_mode', 'hold_until'])]);
    }

    public function availability(Request $request, string $tenantSlug, int $profile): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'service_ids' => ['required', 'array', 'list', 'min:1', 'max:8'], 'service_ids.*' => ['integer', 'min:1', 'distinct']]);
        $barber = BarberProfile::query()->where('is_active', true)->findOrFail($profile);
        $branch = Branch::query()->where('is_active', true)->findOrFail($barber->branch_id);
        $member = TenantMembership::query()->where('status', 'active')->where('role', 'barber')->findOrFail($barber->membership_id);
        abort_unless($this->access->eligible(User::query()->findOrFail($member->user_id)), 404);
        $services = Service::query()->where('is_active', true)->whereIn('id', $data['service_ids'])->whereIn('id', BarberService::query()->where('barber_profile_id', $profile)->select('service_id'))->get();
        abort_unless($services->count() === count($data['service_ids']), 409);
        $duration = (int) $services->sum('duration_minutes');
        $total = (int) $services->sum('price_minor');
        abort_unless($duration > 0 && $duration <= 480 && $total > 0 && $total <= 100000000, 409);
        $day = CarbonImmutable::parse($data['date'], $branch->timezone)->startOfDay();
        abort_if($day->lessThan(now($branch->timezone)->startOfDay()) || $day->greaterThan(now($branch->timezone)->addDays(60)->startOfDay()), 422);
        $start = $day->utc();
        $end = $day->addDay()->utc();
        // Cross-tenant collision queries expose only calculated free slots, never other booking data.
        $busy = DB::table('bookings')->join('barber_profiles', 'barber_profiles.id', '=', 'bookings.barber_profile_id')->join('tenant_memberships', 'tenant_memberships.id', '=', 'barber_profiles.membership_id')->where('tenant_memberships.user_id', $member->user_id)->whereIn('bookings.status', BookingStatus::blocking())->where('bookings.starts_at', '<', $end)->where('bookings.ends_at', '>', $start)->get(['bookings.starts_at', 'bookings.ends_at']);
        $off = DB::table('barber_time_off')->join('barber_profiles', 'barber_profiles.id', '=', 'barber_time_off.barber_profile_id')->join('tenant_memberships', 'tenant_memberships.id', '=', 'barber_profiles.membership_id')->where('tenant_memberships.user_id', $member->user_id)->where('barber_time_off.starts_at', '<', $end)->where('barber_time_off.ends_at', '>', $start)->get(['barber_time_off.starts_at', 'barber_time_off.ends_at']);
        $busy = $busy->concat($off);
        if ($request->user() instanceof User) {
            $busy = $busy->concat(DB::table('bookings')->where('customer_id', $request->user()->id)->whereIn('status', BookingStatus::blocking())->where('starts_at', '<', $end)->where('ends_at', '>', $start)->get(['starts_at', 'ends_at']));
        }
        $hours = BarberSchedule::query()->where('barber_profile_id', $profile)->where('weekday', $day->dayOfWeekIso)->get();
        $slots = [];
        for ($slot = $start; $slot->lessThan($end); $slot = $slot->addMinutes(5)) {
            $finish = $slot->addMinutes($duration);
            if ($slot->lessThan(now()->addMinutes(30)) || $slot->greaterThan(now()->addDays(60)) || $slot->minute % 5 !== 0 || $finish->greaterThanOrEqualTo($end)) {
                continue;
            }
            $localStart = $slot->setTimezone($branch->timezone)->format('H:i:s');
            $localEnd = $finish->setTimezone($branch->timezone)->format('H:i:s');
            if (! $hours->contains(fn ($h) => $h->starts_at <= $localStart && $h->ends_at >= $localEnd)) {
                continue;
            }
            if ($busy->contains(fn ($row) => CarbonImmutable::parse($row->starts_at, 'UTC')->lessThan($finish) && CarbonImmutable::parse($row->ends_at, 'UTC')->greaterThan($slot))) {
                continue;
            }
            $slots[] = $slot->toIso8601String();
        }
        return response()->json(['date' => $data['date'], 'timezone' => $branch->timezone, 'duration_minutes' => $duration, 'total_minor' => $total, 'currency' => 'IDR', 'slots' => $slots, 'guaranteed' => false]);
    }

    public function resources(Request $request, string $tenantSlug, string $resource): JsonResponse
    {
        abort_unless($this->access->manage($this->actor($request), $this->tenant()), 403);
        $query = match ($resource) {
            'branches' => Branch::query()->select(['id', 'name', 'slug', 'address', 'phone', 'timezone', 'is_active']),
            'services' => Service::query()->select(['id', 'name', 'slug', 'description', 'duration_minutes', 'price_minor', 'is_active']),
            'barbers' => BarberProfile::query()->select(['id', 'membership_id', 'branch_id', 'display_name', 'bio', 'is_active']),
            default => abort(404),
        };
        return response()->json($query->orderBy('id')->paginate(30));
    }

    public function barberHours(Request $request, string $tenantSlug, int $profile): JsonResponse
    {
        $actor = $this->actor($request);
        $barber = BarberProfile::query()->findOrFail($profile);
        $member = $this->access->member($actor, $this->tenant());
        abort_unless($this->access->manage($actor, $this->tenant()) || ($member?->role->value === 'barber' && $member->id === $barber->membership_id), 403);
        return response()->json([
            'weekly_hours' => BarberSchedule::query()->where('barber_profile_id', $profile)->orderBy('weekday')->orderBy('starts_at')->paginate(50, ['id', 'weekday', 'starts_at', 'ends_at'], 'hours_page'),
            'time_off' => BarberTimeOff::query()->where('barber_profile_id', $profile)->where('ends_at', '>', now())->orderBy('starts_at')->paginate(30, ['id', 'starts_at', 'ends_at'], 'off_page'),
            'services' => BarberService::query()->where('barber_profile_id', $profile)->orderBy('id')->paginate(30, ['id', 'service_id'], 'services_page'),
        ]);
    }

    public function updateResource(Request $request, string $tenantSlug, string $resource, int $id): JsonResponse
    {
        $rules = match ($resource) {
            'branches' => ['name' => ['sometimes', 'required', 'string', 'max:150'], 'address' => ['sometimes', 'nullable', 'string', 'max:500'], 'phone' => ['sometimes', 'nullable', 'string', 'max:32']],
            'services' => ['name' => ['sometimes', 'required', 'string', 'max:150'], 'description' => ['sometimes', 'nullable', 'string', 'max:1000'], 'duration_minutes' => ['sometimes', 'required', 'integer', 'between:5,480'], 'price_minor' => ['sometimes', 'required', 'integer', 'between:1,100000000']],
            'barbers' => ['display_name' => ['sometimes', 'required', 'string', 'max:150'], 'bio' => ['sometimes', 'nullable', 'string', 'max:1000']],
            default => abort(404),
        };
        $data = $request->validate([...$rules, 'is_active' => ['sometimes', 'required', 'boolean'], 'tenant_id' => ['prohibited'], 'membership_id' => ['prohibited'], 'branch_id' => ['prohibited'], 'timezone' => ['prohibited']]);
        $model = $this->manage->manage($this->tenant(), $this->actor($request), function (User $actor) use ($resource, $id, $data) {
            $model = match ($resource) {
                'branches' => Branch::query()->findOrFail($id),
                'services' => Service::query()->findOrFail($id),
                'barbers' => BarberProfile::query()->findOrFail($id),
            };
            if ($resource !== 'services' && array_key_exists('is_active', $data) && ! (bool) $data['is_active']) {
                $this->assertNoOpen(Booking::query()->where($resource === 'branches' ? 'branch_id' : 'barber_profile_id', $id));
            }
            $model->fill($data)->save();
            $this->audit->record($actor, $resource.'.updated', $resource, $id);
            return $model;
        });
        return response()->json(['data' => $model->only(['id', ...array_keys($data)])]);
    }

    public function removeSchedule(Request $request, string $tenantSlug, int $profile, int $schedule): JsonResponse
    {
        $this->manage->manage($this->tenant(), $this->actor($request), function (User $actor) use ($profile, $schedule): void {
            $row = BarberSchedule::query()->where('barber_profile_id', $profile)->findOrFail($schedule);
            $this->assertNoOpen(Booking::query()->where('barber_profile_id', $profile));
            $row->delete();
            $this->audit->record($actor, 'schedule.removed', 'barber', $profile);
        });
        return response()->json(['deleted' => true]);
    }

    public function removeTimeOff(Request $request, string $tenantSlug, int $profile, int $timeOff): JsonResponse
    {
        $this->manage->manage($this->tenant(), $this->actor($request), function (User $actor) use ($profile, $timeOff): void {
            $row = BarberTimeOff::query()->where('barber_profile_id', $profile)->findOrFail($timeOff);
            $row->delete();
            $this->audit->record($actor, 'time_off.removed', 'barber', $profile);
        });
        return response()->json(['deleted' => true]);
    }

    public function removeService(Request $request, string $tenantSlug, int $profile, int $service): JsonResponse
    {
        $this->manage->manage($this->tenant(), $this->actor($request), function (User $actor) use ($profile, $service): void {
            $row = BarberService::query()->where('barber_profile_id', $profile)->where('service_id', $service)->firstOrFail();
            $row->delete();
            $this->audit->record($actor, 'barber.service_removed', 'barber', $profile);
        });
        return response()->json(['deleted' => true]);
    }

    public function membership(Request $request, string $tenantSlug, int $id): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'suspended'])], 'role' => ['prohibited']]);
        $this->manage->manage($this->tenant(), $this->actor($request), function (User $actor) use ($id, $data): void {
            $member = TenantMembership::query()->findOrFail($id);
            abort_unless($member->role->value === 'barber' || $actor->isPlatformAdmin(), 403);
            abort_if($member->user_id === $actor->id, 409);
            User::query()->whereKey($member->user_id)->lockForUpdate()->firstOrFail();
            if ($data['status'] === 'suspended') {
                $this->assertNoOpen(Booking::query()->whereIn('barber_profile_id', BarberProfile::query()->where('membership_id', $id)->select('id')));
            }
            $member->status = $data['status'];
            $member->save();
            $this->audit->record($actor, 'membership.'.$data['status'], 'membership', $id);
        });
        return response()->json(['status' => $data['status']]);
    }

    public function report(Request $request): JsonResponse
    {
        abort_unless($this->access->manage($this->actor($request), $this->tenant()), 403);
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $from = CarbonImmutable::parse($data['from'], 'UTC');
        $to = CarbonImmutable::parse($data['to'], 'UTC')->addDay();
        abort_if($to->greaterThan($from->addDays(93)), 422);
        $rows = Booking::query()->where('starts_at', '>=', $from)->where('starts_at', '<', $to)->groupBy('status')->selectRaw('status, COUNT(*) as booking_count, SUM(total_minor) as quoted_minor')->get();
        return response()->json(['timezone' => 'UTC', 'currency' => 'IDR', 'groups' => $rows, 'note' => 'Quoted booking value, not verified revenue.']);
    }

    public function audit(Request $request): JsonResponse
    {
        abort_unless($this->access->manage($this->actor($request), $this->tenant()), 403);
        return response()->json(DB::table('audit_logs')->where('tenant_id', $this->tenant()->id)->orderByDesc('id')->paginate(30, ['id', 'actor_id', 'action', 'subject_type', 'subject_id', 'created_at']));
    }

    public function me(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        return response()->json(['user' => $actor->only(['id', 'name', 'email', 'platform_role']), 'memberships' => DB::table('tenant_memberships')->join('tenants', 'tenants.id', '=', 'tenant_memberships.tenant_id')->where('tenant_memberships.user_id', $actor->id)->where('tenant_memberships.status', 'active')->where('tenants.status', 'active')->orderBy('tenant_memberships.id')->paginate(30, ['tenants.slug', 'tenants.name', 'tenant_memberships.role'])]);
    }

    public function history(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        return response()->json(DB::table('bookings')->join('tenants', 'tenants.id', '=', 'bookings.tenant_id')->where('bookings.customer_id', $actor->id)->orderByDesc('bookings.starts_at')->orderByDesc('bookings.id')->paginate(20, ['tenants.slug as tenant', 'bookings.reference', 'bookings.status', 'bookings.payment_mode', 'bookings.starts_at', 'bookings.ends_at', 'bookings.total_minor', 'bookings.currency']));
    }

    public function inbox(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $page = $actor->notifications()->orderByDesc('created_at')->orderByDesc('id')->paginate(20);
        $page->through(fn ($n) => $n->only(['id', 'data', 'created_at', 'read_at']));
        return response()->json($page);
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        $notice = $this->actor($request)->notifications()->findOrFail($id);
        $notice->markAsRead();
        return response()->json(['read' => true]);
    }

    private function assertNoOpen($query): void
    {
        if ($query->whereIn('status', self::OPEN)->lockForUpdate()->first(['id']) !== null) {
            throw new BusinessConflict('Resolve open appointments first.');
        }
    }
}
