<?php
$app=require __DIR__.'/stability-bootstrap.php';
use App\Models\User;
use Illuminate\Support\Facades\DB;
$start=hrtime(true);DB::connection()->getPdo();$connect=(hrtime(true)-$start)/1e6;
$user=User::where('email','performance@example.test')->firstOrFail();$requests=['/dashboard','/fincas','/animales','/animales/1','/potreros','/salud','/produccion','/finanzas','/alertas','/reportes','/perfil','/api/buscar?q=PERF-A-1&module=animales'];
if(getenv('BOVISOFT_BENCH_VERSION')==='current')$requests=array_merge($requests,['/calendario','/reproduccion']);
if($selection=getenv('BOVISOFT_BENCH_ROUTES')){$paths=explode('|',$selection);foreach($paths as $path)if(!in_array($path,$requests,true))throw new RuntimeException('Ruta de medición no permitida');$requests=array_values(array_intersect($requests,$paths));}
$metrics=[];$count=0;$sql=0;DB::listen(function($q)use(&$count,&$sql){$count++;$sql+=$q->time;});
$kernel=$app->make(Illuminate\Contracts\Http\Kernel::class);
$repetitions=(int)(getenv('BOVISOFT_BENCH_SAMPLES')?:3);if($repetitions<3||$repetitions>5)throw new RuntimeException('Usa tres a cinco muestras');
foreach($requests as $url){$samples=[];
    for($i=0;$i<=$repetitions;$i++){
        $app['auth']->guard()->setUser($user);$count=0;$sql=0;memory_reset_peak_usage();$start=hrtime(true);
        $request=Illuminate\Http\Request::create('http://127.0.0.1:8101'.$url);$response=$kernel->handle($request);$body=$response->getContent();$ms=(hrtime(true)-$start)/1e6;
        if($response->getStatusCode()!==200)throw new RuntimeException($url.' status '.$response->getStatusCode());
        if($i)$samples[]=$ms;$queries=$count;$sqlMs=$sql;$bytes=strlen($body);$memory=memory_get_peak_usage(true)/1048576;$kernel->terminate($request,$response);
    }
    sort($samples);$metrics[]=['route'=>$url,'median_ms'=>round($samples[intdiv(count($samples),2)],2),'samples_ms'=>array_map(fn($v)=>round($v,2),$samples),'queries'=>$queries,'sql_ms'=>round($sqlMs,2),'bytes'=>$bytes,'peak_mib'=>$memory];
}
$volume=DB::table('animales')->where('user_id',$user->id)->count();
$label=getenv('BOVISOFT_BENCH_LABEL')?:getenv('BOVISOFT_BENCH_VERSION');if(!preg_match('/^[a-z0-9-]+$/',$label))throw new RuntimeException('Etiqueta no válida');
$result=['version'=>$label,'animals'=>$volume,'source'=>(new ReflectionClass(App\Http\Controllers\DashboardController::class))->getFileName(),'php'=>PHP_VERSION,'laravel'=>Composer\InstalledVersions::getPrettyVersion('laravel/framework'),'pdo_connect_ms'=>round($connect,2),'samples'=>$metrics];
file_put_contents(sys_get_temp_dir().'/bovisoft-stability-'.$label.'-'.$volume.'.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
