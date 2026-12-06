<?php
// Anonymous UI preview only. No habitual environment, DB or mail transport.
require dirname(__DIR__,2).'/vendor/autoload.php';
$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)?:'/');
$public=realpath(dirname(__DIR__,2).'/public');$asset=realpath($public.$path);
if($asset&&str_starts_with($asset,$public.DIRECTORY_SEPARATOR)&&is_file($asset))return false;
$app=\Tests\Support\FincasApplication::create();
config(['app.url'=>'http://127.0.0.1:8098','session.driver'=>'array']);
$app->handleRequest(\Illuminate\Http\Request::capture());
