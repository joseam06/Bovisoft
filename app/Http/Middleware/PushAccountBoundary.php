<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class PushAccountBoundary {
    public function handle(Request $request,Closure $next){abort_unless($request->user()&&hash_equals((string)$request->user()->id,(string)$request->header('X-Bovi-Push-Account')),409,'La cuenta cambió. Abre nuevamente Mi perfil.');return $next($request)->header('Cache-Control','no-store, private');}
}
