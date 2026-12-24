<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\UserSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackUserSession
{
    public function __construct(private readonly UserSessionService $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return $next($request);
        }

        $sessionHash = hash('sha256', $request->session()->getId());
        if (! $this->sessions->mayContinue($user, $sessionHash)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'This session has been revoked.'], 401);
            }

            return redirect()->route('login')->with('error', 'Your session was revoked. Please sign in again.');
        }

        $response = $next($request);

        if (Auth::id() === $user->id) {
            $this->sessions->track($user, $request, $sessionHash);
        }

        return $response;
    }
}
