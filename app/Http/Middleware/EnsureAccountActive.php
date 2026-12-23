<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Akun yang dinonaktifkan langsung dikeluarkan, termasuk yang sedang login
 * (sesi web & token API mobile).
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user() ?? ($request->bearerToken() ? $request->user('sanctum') : null);

        if ($user instanceof User && ! $user->isActiveAccount()) {
            if ($request->bearerToken()) {
                $user->currentAccessToken()?->delete();

                return response()->json(['status' => false, 'message' => User::INACTIVE_MESSAGE], 403);
            }

            Auth::guard('web')->logout();
            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            if ($request->expectsJson()) {
                return response()->json(['message' => User::INACTIVE_MESSAGE], 403);
            }

            $loginRoute = $request->is('manage', 'manage/*', 'direksi', 'direksi/*') ? 'login' : 'applicant-login';

            return redirect()->route($loginRoute)->with('error', User::INACTIVE_MESSAGE);
        }

        return $next($request);
    }
}
