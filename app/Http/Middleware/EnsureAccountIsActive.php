<?php

namespace App\Http\Middleware;

use App\Services\LegacyAuthentication;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && ! $request->attributes->get('docroute.account_refreshed')) {
            $request->user()->refresh();
            $request->attributes->set('docroute.account_refreshed', true);
        }
        if ($request->user() && (! $request->user()->is_active || ! $this->hasCurrentLegacySession($request))) {
            Auth::logout();

            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')
                ->withErrors([
                    'email' => 'Your account is inactive. Contact the administrator.',
                ]);
        }

        if ($request->user()?->association_reset_version && ! $request->user()->hasCompleteProfile()
            && ! $request->routeIs('profile.complete', 'profile.complete.store', 'notifications.*', 'logout', 'auth.google.callback')) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Complete your employee profile.', 'url' => route('profile.complete')], 403);
            }

            return to_route('profile.complete');
        }

        return $next($request);
    }

    private function hasCurrentLegacySession(Request $request): bool
    {
        $user = $request->user();
        $generation = $request->session()->get('legacy_login_generation');
        if (! $user->hasPlaceholderEmail() && $generation === null) {
            return true;
        }
        $mapping = DB::table('legacy_identity_mappings')->where('user_id', $user->id)->first();
        if (! $mapping || ($user->hasPlaceholderEmail() && ! $mapping->legacy_login_enabled)) {
            return false;
        }

        $current = (int) $mapping->legacy_login_generation;
        if ($generation === null && $user->hasPlaceholderEmail() && Auth::viaRemember()
            && str_starts_with((string) $user->getRememberToken(), LegacyAuthentication::rememberPrefix($current))) {
            $request->session()->put('legacy_login_generation', $current);

            return true;
        }

        return $generation === $current;
    }
}
