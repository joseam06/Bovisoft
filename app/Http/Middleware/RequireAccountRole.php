<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireAccountRole
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && $request->user()->account_role === null
            && ! $request->is('cuenta/tipo', 'logout', 'offline/session')) {
            if ($request->expectsJson()) {
                return response()->json(['error' => 'account_role_required', 'message' => 'Selecciona tu tipo de cuenta para continuar.', 'redirect' => '/cuenta/tipo'], 403)
                    ->header('Cache-Control', 'no-store, private');
            }
            return redirect('/cuenta/tipo')->header('Cache-Control', 'no-store, private');
        }
        return $next($request);
    }
}
