<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class CollaborationOnline {
    public function handle(Request $request,Closure $next){
        if(!$request->isMethod('GET'))$request->session()->put('_previous.url',route($request->is('administracion/*')?'collaboration.index':'invitations.index'));
        $response=$next($request);
        return $response->header('Cache-Control','no-store, private')->header('Referrer-Policy','no-referrer');
    }
}
