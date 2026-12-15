<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveBookingTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Tenant::query()->where('slug', $request->route('tenantSlug'))->where('status', 'active')->firstOrFail();

        return app(TenantContext::class)->run($tenant, fn () => $next($request));
    }
}
