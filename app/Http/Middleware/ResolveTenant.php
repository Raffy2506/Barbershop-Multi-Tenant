<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        // Use a slug route parameter, never a user-supplied tenant_id header/body.
        $slug = $request->route('tenantSlug');
        abort_unless(is_string($slug), 404);

        $tenant = Tenant::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();
        $user = $request->user();

        abort_unless($user && $user->hasVerifiedEmail() && ! $user->is_suspended && ($user->isPlatformAdmin() || $user->memberships()
            ->where('tenant_id', $tenant->id)->where('status', 'active')->exists()), 403);

        return app(TenantContext::class)->run($tenant, fn () => $next($request));
    }
}
