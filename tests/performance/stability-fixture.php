<?php
// This fixture owns only the explicitly named disposable benchmark database.
$volume=(int)($argv[1]??100);if(!in_array($volume,[1,25,100,500,2000]))throw new RuntimeException('Volumen no permitido');
$registryName=getenv('BOVISOFT_BENCH_REGISTRY')?:'bovisoft-stability-volumes-runtime.json';
if(!in_array($registryName,['bovisoft-stability-runtime.json','bovisoft-stability-volumes-runtime.json','bovisoft-stability-after-runtime.json','bovisoft-stability-final-runtime.json','bovisoft-stability-fixed-runtime.json','bovisoft-collaborative-runtime.json','bovisoft-collaborative-upgrade-runtime.json']))throw new RuntimeException('Registro inválido');
$registry=sys_get_temp_dir().'/'.$registryName;
if(!is_file($registry)){
    $name='bovisoft_test_piloto_'.bin2hex(random_bytes(8));$pdo=new PDO('pgsql:host=127.0.0.1;port=55432;dbname=postgres','postgres','');$pdo->exec('CREATE DATABASE "'.$name.'"');file_put_contents($registry,json_encode(['engine'=>'pgsql','database'=>$name]));
}
putenv('BOVISOFT_BENCH_REGISTRY='.$registryName);putenv('BOVISOFT_BENCH_VERSION='.(getenv('BOVISOFT_BENCH_FIXTURE_VERSION')?:'current'));$app=require __DIR__.'/stability-bootstrap.php';
use App\Models\User;
use Illuminate\Support\Facades\{Artisan,DB,Schema};
if(!Schema::hasTable('users'))Artisan::call('migrate',['--force'=>true]);
$user=User::where('email','performance@example.test')->first()??User::factory()->create(['email'=>'performance@example.test','password'=>getenv('BOVISOFT_BROWSER_TEST_PASSWORD')?:bin2hex(random_bytes(16))]);
$existing=DB::table('animales')->where('user_id',$user->id)->count();if($existing>$volume)throw new RuntimeException('No se reduce ni borra un conjunto existente');
(new Tests\Support\PerformanceDataset($user))->grow($volume);
$animals=DB::table('animales')->where('user_id',$user->id)->whereRaw('id % 10 = 0')->get();
foreach($animals as $a){
    $common=['user_id'=>$user->id,'finca_id'=>$a->finca_id,'animal_id'=>$a->id,'client_uuid'=>(string)Illuminate\Support\Str::uuid(),'version'=>1,'created_at'=>now(),'updated_at'=>now()];
    if(!DB::table('reproducciones')->where('codigo','MEASURE-R-'.$a->id)->exists())DB::table('reproducciones')->insert($common+['codigo'=>'MEASURE-R-'.$a->id,'tipo'=>'celo','fecha'=>'2026-12-01','sin_servicio_registrado'=>false]);
    if(!DB::table('actividades')->where('codigo','MEASURE-C-'.$a->id)->exists())DB::table('actividades')->insert(array_replace($common,['client_uuid'=>(string)Illuminate\Support\Str::uuid(),'codigo'=>'MEASURE-C-'.$a->id,'titulo'=>'Control ficticio '.$a->id,'categoria'=>'sanidad','fecha'=>'2026-12-01','hora'=>'10:00','zona_horaria'=>'America/Bogota','estado'=>'pendiente','repeticion'=>'semanal','hasta'=>'2027-02-28','recordatorio_minutos'=>60]));
}
echo json_encode(['animals'=>$volume,'farms'=>DB::table('fincas')->where('user_id',$user->id)->count(),'reproduction'=>DB::table('reproducciones')->count(),'activities'=>DB::table('actividades')->count()]).PHP_EOL;
