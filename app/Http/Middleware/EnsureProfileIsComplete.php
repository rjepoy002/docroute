<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureProfileIsComplete
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && ! $request->user()->hasCompleteProfile()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Complete your employee profile.', 'url' => route('profile.complete')], 403);
            }
            return to_route('profile.complete');
        }

        return $next($request);
    }
}
