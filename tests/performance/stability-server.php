<?php
$roots=['current'=>dirname(__DIR__,2),'stable'=>dirname(__DIR__,3).'/Bovisoft-stability','0a19701'=>dirname(__DIR__,3).'/Bovisoft-bench-0a','a207d27'=>dirname(__DIR__,3).'/Bovisoft-bench-a207'];
$key=getenv('BOVISOFT_BENCH_VERSION')?:'current';if(!isset($roots[$key]))throw new RuntimeException('Versión no permitida');
$public=realpath($roots[$key].'/public');$path=rawurldecode(parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH)?:'/');$asset=realpath($public.$path);
if($asset&&str_starts_with($asset,$public.DIRECTORY_SEPARATOR)&&is_file($asset))return false;
$app=require __DIR__.'/stability-bootstrap.php';
$queries=0;$sqlMs=0;Illuminate\Support\Facades\DB::listen(function($q)use(&$queries,&$sqlMs){$queries++;$sqlMs+=$q->time;});
$kernel=$app->make(Illuminate\Contracts\Http\Kernel::class);$start=hrtime(true);$request=Illuminate\Http\Request::capture();$response=$kernel->handle($request);
$response->headers->set('Server-Timing','laravel;dur='.round((hrtime(true)-$start)/1e6,2).', sql;dur='.round($sqlMs,2));
$response->headers->set('X-Bovi-Test-Queries',(string)$queries);$response->send();$kernel->terminate($request,$response);
