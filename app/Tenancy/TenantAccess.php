<?php

namespace App\Tenancy;

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;

final class TenantAccess
{
    public function member(User $user, Tenant $tenant): ?TenantMembership
    {
        return $user->memberships()->where('tenant_id', $tenant->id)->where('status', 'active')->first();
    }

    public function eligible(User $user): bool
    {
        return ! $user->is_suspended && $user->hasVerifiedEmail();
    }

    public function manage(User $user, Tenant $tenant): bool
    {
        return $this->eligible($user) && $tenant->status === 'active'
            && ($user->isPlatformAdmin() || $this->member($user, $tenant)?->role === TenantRole::Partner);
    }

    public function customer(User $user): bool
    {
        return $this->eligible($user) && ! $user->isPlatformAdmin();
    }
}
