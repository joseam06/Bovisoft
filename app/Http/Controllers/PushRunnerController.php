<?php
namespace App\Http\Controllers;
use App\Services\PushDispatcher;
use Illuminate\Http\Request;
class PushRunnerController extends Controller {
    public function __invoke(Request $r,PushDispatcher $dispatcher){$expected=(string)config('push.runner_token');$actual=(string)$r->bearerToken();abort_unless(strlen($expected)>=32&&hash_equals($expected,$actual),403);return response()->json($dispatcher->run())->header('Cache-Control','no-store');}
}
