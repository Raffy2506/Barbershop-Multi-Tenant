<?php

namespace App\Tenancy;

use App\Models\Tenant;
use Closure;
use LogicException;

final class TenantContext
{
    private ?Tenant $tenant = null;

    public function current(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): int
    {
        return $this->tenant?->id ?? throw new LogicException('Tenant context is required.');
    }

    /**
     * @template T
     * @param Closure(): T $callback
     * @return T
     */
    public function run(Tenant $tenant, Closure $callback): mixed
    {
        $previous = $this->tenant;
        $this->tenant = $tenant;

        try {
            return $callback();
        } finally {
            $this->tenant = $previous;
        }
    }
}
