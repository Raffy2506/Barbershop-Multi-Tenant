<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

final class TenantTransaction
{
    /**
     * Serialize tenant mutations; reload actor authorization inside the transaction.
     * @template T
     * @param Closure(Tenant, ?User): T $operation
     * @return T
     */
    public function run(Tenant $tenant, ?User $actor, Closure $operation): mixed
    {
        return DB::transaction(function () use ($tenant, $actor, $operation) {
            $locked = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'active', 404);
            $fresh = $actor === null ? null : User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
            abort_if($fresh !== null && ($fresh->is_suspended || ! $fresh->hasVerifiedEmail()), 403);

            return app(TenantContext::class)->run($locked, fn () => $operation($locked, $fresh));
        }, 3);
    }
}
