<?php

namespace App\Models;

use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** @property int|null $tenant_id */
abstract class TenantModel extends Model
{
    protected static function booted(): void
    {
        static::addGlobalScope(new TenantScope);

        static::saving(function (TenantModel $model): void {
            $tenantId = app(TenantContext::class)->id();

            if (($model->tenant_id !== null && (int) $model->tenant_id !== $tenantId)
                || ($model->exists && (int) $model->getOriginal('tenant_id') !== $tenantId)) {
                throw new LogicException('Cross-tenant write rejected.');
            }

            $model->tenant_id = $tenantId;
        });

        static::deleting(function (TenantModel $model): void {
            if ((int) $model->tenant_id !== app(TenantContext::class)->id()) {
                throw new LogicException('Cross-tenant delete rejected.');
            }
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
