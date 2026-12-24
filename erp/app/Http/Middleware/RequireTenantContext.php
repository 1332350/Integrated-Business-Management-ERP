<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\TenantContextService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireTenantContext
{
    public function __construct(private readonly TenantContextService $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $tenant = $this->tenants->current($user);

        if (! $tenant) {
            if ($this->tenants->availableFor($user)->isEmpty()) {
                abort(403, 'An active tenant membership is required.');
            }

            return redirect()->route('tenant.context.index');
        }

        $request->attributes->set('tenant', $tenant);

        return $next($request);
    }
}
