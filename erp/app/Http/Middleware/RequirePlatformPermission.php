<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\PlatformPermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePlatformPermission
{
    public function __construct(private readonly PlatformPermissionService $permissions) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        abort_unless($this->permissions->allows($user, $permission), 403);

        return $next($request);
    }
}
