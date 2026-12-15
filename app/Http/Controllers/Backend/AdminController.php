<?php

namespace App\Http\Controllers\Backend;

use App\Exceptions\BusinessConflict;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditTrail;
use App\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class AdminController
{
    private const OPEN = ['pending', 'confirmed', 'checked_in', 'in_progress'];

    private function admin(Request $request): User
    {
        $actor = $request->user();
        abort_unless($actor instanceof User && $actor->isPlatformAdmin() && ! $actor->is_suspended && $actor->hasVerifiedEmail(), 403);
        return $actor;
    }

    public function tenants(Request $request): JsonResponse
    {
        $this->admin($request);
        return response()->json(Tenant::query()->orderByDesc('id')->paginate(30, ['id', 'slug', 'name', 'status']));
    }

    public function users(Request $request): JsonResponse
    {
        $this->admin($request);
        return response()->json(User::query()->orderByDesc('id')->paginate(30, ['id', 'name', 'email', 'email_verified_at', 'platform_role', 'is_suspended']));
    }

    public function tenantStatus(Request $request, string $slug, AuditTrail $audit, TenantContext $context): JsonResponse
    {
        $actor = $this->admin($request);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'suspended'])]]);
        DB::transaction(function () use ($actor, $slug, $data, $audit, $context): void {
            $tenant = Tenant::query()->where('slug', $slug)->lockForUpdate()->firstOrFail();
            $fresh = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->isPlatformAdmin() && ! $fresh->is_suspended && $fresh->hasVerifiedEmail(), 403);
            if ($data['status'] === 'suspended' && (DB::table('bookings')->where('tenant_id', $tenant->id)->whereIn('status', self::OPEN)->lockForUpdate()->first(['id']) || DB::table('payments')->where('tenant_id', $tenant->id)->whereIn('status', ['creating', 'pending', 'review'])->lockForUpdate()->first(['id']))) {
                throw new BusinessConflict('Resolve open appointments and payments first.');
            }
            if ($tenant->status !== $data['status']) {
                $tenant->status = $data['status'];
                $tenant->save();
                $context->run($tenant, fn () => $audit->record($fresh, 'tenant.'.$data['status'], 'tenant', $tenant->id));
            }
        }, 3);
        return response()->json(['status' => $data['status']]);
    }

    public function userStatus(Request $request, int $id, AuditTrail $audit): JsonResponse
    {
        $actor = $this->admin($request);
        $data = $request->validate(['is_suspended' => ['required', 'boolean'], 'platform_role' => ['prohibited']]);
        DB::transaction(function () use ($actor, $id, $data, $audit): void {
            $fresh = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_unless($fresh->isPlatformAdmin() && ! $fresh->is_suspended && $fresh->hasVerifiedEmail(), 403);
            $target = User::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_if($target->isPlatformAdmin(), 403);
            if ((bool) $data['is_suspended']) {
                $customer = DB::table('bookings')->where('customer_id', $id)->whereIn('status', self::OPEN)->lockForUpdate()->first(['id']);
                $barber = DB::table('bookings')->join('barber_profiles', 'barber_profiles.id', '=', 'bookings.barber_profile_id')->join('tenant_memberships', 'tenant_memberships.id', '=', 'barber_profiles.membership_id')->where('tenant_memberships.user_id', $id)->whereIn('bookings.status', self::OPEN)->lockForUpdate()->first(['bookings.id']);
                if ($customer || $barber) {
                    throw new BusinessConflict('Resolve open appointments first.');
                }
                $target->setRememberToken(Str::random(60));
                // Production and local defaults use database sessions. Never interpolate table names from request.
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $id)->delete();
                }
            }
            $target->is_suspended = (bool) $data['is_suspended'];
            $target->save();
            $audit->record($fresh, $target->is_suspended ? 'user.suspended' : 'user.reactivated', 'user', $id);
        }, 3);
        return response()->json(['is_suspended' => (bool) $data['is_suspended']]);
    }
}
