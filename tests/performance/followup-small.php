<?php
putenv('BOVISOFT_BENCH_REGISTRY=bovisoft-stability-fixed-runtime.json');$app=require __DIR__.'/stability-bootstrap.php';
use App\Models\{Animal,Finca,Potrero,Produccion,Salud,User};
use App\Services\{CalendarEvents,DashboardFilters,DashboardInsights};
use Illuminate\Support\Facades\DB;
$small=($argv[1]??'small')==='small';$user=User::where('email',$small?'perf-small@example.test':'performance@example.test')->first();
if(!$small&&!$user)throw new RuntimeException('Falta el conjunto grande existente');
if(!$user){
    $user=User::factory()->create(['email'=>'perf-small@example.test']);$farm=Finca::create(['user_id'=>$user->id,'codigo'=>'SMALL-F','nombre'=>'Finca ficticia pequeña','area'=>100,'activa'=>true]);
    $potrero=Potrero::create(['user_id'=>$user->id,'finca_id'=>$farm->id,'codigo'=>'SMALL-P','nombre'=>'Potrero ficticio','estado'=>'activo','capacidad_animales'=>100]);
    foreach(['animales','salud','producciones'] as $table)DB::statement("SELECT setval(pg_get_serial_sequence('$table','id'),COALESCE((SELECT MAX(id) FROM $table),1),EXISTS(SELECT 1 FROM $table))");
    $animal=Animal::create(['user_id'=>$user->id,'finca_id'=>$farm->id,'potrero_id'=>$potrero->id,'codigo'=>'SMALL-A','nombre'=>'Animal ficticio','tipo'=>'vaca','sexo'=>'hembra','estado'=>'activo']);
    Salud::create(['user_id'=>$user->id,'finca_id'=>$farm->id,'animal_id'=>$animal->id,'codigo'=>'SMALL-S','tipo'=>'tratamiento','categoria'=>'clinico','nombre_producto'=>'Producto ficticio','fecha_aplicacion'=>'2026-11-24','proxima_aplicacion'=>'2026-11-25','fin_carencia'=>'2026-11-26','estado'=>'en_tratamiento']);
    Produccion::create(['user_id'=>$user->id,'finca_id'=>$farm->id,'animal_id'=>$animal->id,'codigo'=>'SMALL-L','fecha'=>'2026-11-24','litros'=>'12.35','sesion'=>'manana']);
}
foreach(['DashboardInsights','CalendarEvents'] as $name){$git=new Symfony\Component\Process\Process(['git','show','e2f34bf:app/Services/'.$name.'.php']);$git->mustRun();$text=str_replace('final class '.$name,'final class Baseline'.$name,$git->getOutput());$path=sys_get_temp_dir().'/bovi-followup-'.$name.'.php';file_put_contents($path,$text);require $path;}
$request=Illuminate\Http\Request::create('/dashboard');$request->setUserResolver(fn()=>$user);$filters=DashboardFilters::from($request);$samples=['before'=>[],'after'=>[]];$queries=[];
for($round=0;$round<4;$round++)foreach($round%2?['after','before']:['before','after'] as $version){
    $app->instance(CalendarEvents::class,$version==='before'?new App\Services\BaselineCalendarEvents:new CalendarEvents);
    DB::flushQueryLog();DB::enableQueryLog();$start=hrtime(true);$summary=($version==='before'?new App\Services\BaselineDashboardInsights:new DashboardInsights)->forUser($user,$filters)['summary'];$ms=(hrtime(true)-$start)/1e6;$queries[$version]=count(DB::getQueryLog());DB::disableQueryLog();if($round)$samples[$version][]=$ms;
    if($version==='before')$expected=$summary;else if(isset($expected)&&$summary!==$expected)throw new RuntimeException('Cambio inesperado en indicadores');
}
foreach($samples as &$values)sort($values);unset($values);$result=['animals'=>Animal::where('user_id',$user->id)->count(),'before_ms'=>round($samples['before'][1],2),'after_ms'=>round($samples['after'][1],2),'queries'=>$queries,'samples'=>$samples];file_put_contents(sys_get_temp_dir().'/bovisoft-followup-'.($small?'small':'large').'.json',json_encode($result));echo json_encode($result).PHP_EOL;
