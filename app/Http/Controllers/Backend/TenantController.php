<?php

namespace App\Http\Controllers\Backend;

use App\Actions\Tenant\ManageTenant;
use App\Models\BarberProfile;
use App\Models\BarberSchedule;
use App\Models\BarberService;
use App\Models\Branch;
use App\Models\Service;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use App\Tenancy\TenantAccess;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TenantController
{
    public function __construct(private TenantContext $context, private TenantAccess $access, private ManageTenant $action) {}

    public function create(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        abort_unless($actor->isPlatformAdmin(), 403);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'slug' => ['required', 'string', 'max:100', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'], 'partner_email' => ['required', 'email', 'max:255']]);
        $tenant = $this->action->create($this->context, $actor, $data);
        return response()->json(['data' => $tenant->only(['id', 'name', 'slug'])], 201);
    }

    public function discover(): JsonResponse
    {
        return response()->json(Tenant::query()->where('status', 'active')->orderBy('id')->paginate(20, ['slug', 'name']));
    }

    public function catalog(): JsonResponse
    {
        $branches = Branch::query()->where('is_active', true)->orderBy('id')->paginate(50, ['id', 'name', 'slug', 'address', 'timezone'], 'branches_page');
        $services = Service::query()->where('is_active', true)->orderBy('id')->paginate(50, ['id', 'name', 'slug', 'description', 'duration_minutes', 'price_minor'], 'services_page');
        $barbers = BarberProfile::query()->where('is_active', true)->whereHas('branch', fn ($q) => $q->where('is_active', true))->whereHas('membership', fn ($q) => $q->where('status', 'active')->where('role', 'barber')->whereHas('user', fn ($q) => $q->where('is_suspended', false)->whereNotNull('email_verified_at')))->orderBy('id')->paginate(50, ['id', 'branch_id', 'display_name', 'bio'], 'barbers_page');
        return response()->json(['tenant' => $this->tenant()->only(['name', 'slug']), 'branches' => $branches, 'services' => $services, 'barbers' => $barbers]);
    }

    public function staff(Request $request): JsonResponse
    {
        abort_unless($this->access->manage($this->actor($request), $this->tenant()), 403);
        return response()->json(TenantMembership::query()->orderBy('id')->paginate(30, ['id', 'user_id', 'role', 'status']));
    }

    public function invitations(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        return response()->json(DB::table('tenant_invitations')->join('tenants', 'tenants.id', '=', 'tenant_invitations.tenant_id')->where('tenants.status', 'active')->where('tenant_invitations.email', Str::lower($actor->email))->whereNull('tenant_invitations.accepted_at')->where('tenant_invitations.expires_at', '>', now())->orderBy('tenant_invitations.id')->paginate(20, ['tenant_invitations.reference', 'tenant_invitations.role', 'tenant_invitations.expires_at', 'tenants.name', 'tenants.slug']));
    }

    public function accept(Request $request, string $reference): JsonResponse
    {
        $this->action->accept($this->actor($request), $reference);
        return response()->json(['accepted' => true]);
    }

    public function invite(Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'role' => ['prohibited'], 'tenant_id' => ['prohibited']]);
        $invite = $this->action->invite($this->tenant(), $actor, $data['email']);
        return response()->json(['data' => $invite->only(['reference', 'expires_at'])], 201);
    }

    public function branch(Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'slug' => ['required', 'string', 'max:100', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'], 'address' => ['nullable', 'string', 'max:500'], 'phone' => ['nullable', 'string', 'max:32'], 'timezone' => ['required', 'in:Asia/Jakarta,Asia/Pontianak,Asia/Makassar,Asia/Jayapura'], 'tenant_id' => ['prohibited']]);
        $branch = $this->action->branch($this->tenant(), $actor, $data);
        return response()->json(['data' => $branch->only(['id', 'name', 'slug', 'timezone'])], 201);
    }

    public function service(Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:150'], 'slug' => ['required', 'string', 'max:100', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'], 'description' => ['nullable', 'string', 'max:1000'], 'duration_minutes' => ['required', 'integer', 'min:5', 'max:480'], 'price_minor' => ['required', 'integer', 'min:1', 'max:100000000'], 'tenant_id' => ['prohibited']]);
        $service = $this->action->service($this->tenant(), $actor, $data);
        return response()->json(['data' => $service->only(['id', 'name', 'slug', 'duration_minutes', 'price_minor'])], 201);
    }

    public function profile(Request $request): JsonResponse
    {
        $actor = $this->manager($request);
        $data = $request->validate(['membership_id' => ['required', 'integer', 'min:1'], 'branch_id' => ['required', 'integer', 'min:1'], 'display_name' => ['required', 'string', 'max:150'], 'bio' => ['nullable', 'string', 'max:1000'], 'tenant_id' => ['prohibited']]);
        $profile = $this->action->profile($this->tenant(), $actor, $data);
        return response()->json(['data' => $profile->only(['id', 'branch_id', 'display_name'])], 201);
    }

    public function assignService(Request $request, string $tenantSlug, int $profile): JsonResponse
    {
        $actor = $this->manager($request);
        $data = $request->validate(['service_id' => ['required', 'integer', 'min:1']]);
        $this->action->assignService($this->tenant(), $actor, $profile, (int) $data['service_id']);
        return response()->json(['assigned' => true]);
    }

    public function schedule(Request $request, string $tenantSlug, int $profile): JsonResponse
    {
        $actor = $this->manager($request);
        $data = $request->validate(['weekday' => ['required', 'integer', 'between:1,7'], 'starts_at' => ['required', 'date_format:H:i'], 'ends_at' => ['required', 'date_format:H:i', 'after:starts_at']]);
        $schedule = $this->action->schedule($this->tenant(), $actor, $profile, $data);
        return response()->json(['data' => $schedule->only(['id', 'weekday', 'starts_at', 'ends_at'])], 201);
    }

    public function timeOff(Request $request, string $tenantSlug, int $profile): JsonResponse
    {
        $actor = $this->manager($request);
        $data = $request->validate(['starts_at' => ['required', 'date_format:Y-m-d\TH:i:sP'], 'ends_at' => ['required', 'date_format:Y-m-d\TH:i:sP', 'after:starts_at']]);
        $timeOff = $this->action->timeOff($this->tenant(), $actor, $profile, CarbonImmutable::parse($data['starts_at'])->utc(), CarbonImmutable::parse($data['ends_at'])->utc());
        return response()->json(['data' => $timeOff->only(['id', 'starts_at', 'ends_at'])], 201);
    }

    public function barberCatalog(string $tenantSlug, int $profile): JsonResponse
    {
        $barber = BarberProfile::query()->where('is_active', true)->whereHas('branch', fn ($q) => $q->where('is_active', true))->whereHas('membership', fn ($q) => $q->where('status', 'active')->where('role', 'barber')->whereHas('user', fn ($q) => $q->where('is_suspended', false)->whereNotNull('email_verified_at')))->findOrFail($profile);
        return response()->json(['services' => Service::query()->where('is_active', true)->whereIn('id', BarberService::query()->where('barber_profile_id', $barber->id)->select('service_id'))->orderBy('id')->paginate(50, ['id', 'name', 'duration_minutes', 'price_minor']), 'weekly_hours' => BarberSchedule::query()->where('barber_profile_id', $barber->id)->orderBy('weekday')->orderBy('starts_at')->paginate(50, ['weekday', 'starts_at', 'ends_at'], 'hours_page')]);
    }

    private function tenant(): Tenant
    {
        return $this->context->current() ?? abort(404);
    }

    private function actor(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $this->access->eligible($actor), 403);
        return $actor;
    }

    private function manager(Request $request): User
    {
        $actor = $this->actor($request);
        abort_unless($this->access->manage($actor, $this->tenant()), 403);
        return $actor;
    }
}
