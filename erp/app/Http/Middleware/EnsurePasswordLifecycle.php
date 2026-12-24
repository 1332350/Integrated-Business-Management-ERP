<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\PasswordLifecycleService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordLifecycle
{
    public function __construct(private readonly PasswordLifecycleService $passwords) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        if (in_array($request->route()?->getName(), [
            'password.change',
            'password.change.update',
            'logout',
            'logout-all',
        ], true)) {
            return $next($request);
        }

        if ($this->passwords->requiresPasswordChange($user)) {
            return redirect()->route('password.change')
                ->with('error', 'You must update your password before continuing.');
        }

        return $next($request);
    }
}
