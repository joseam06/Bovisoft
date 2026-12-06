<?php
require dirname(__DIR__,2).'/vendor/autoload.php';
$settings=json_decode(file_get_contents(sys_get_temp_dir().'/bovisoft-performance-runtime.json'),true);
if(!preg_match('/^bovisoft_test_piloto_[a-f0-9]{16}$/',$settings['database'])||!in_array($settings['engine'],['mysql','pgsql']))throw new RuntimeException('Solo base desechable local.');
putenv('BOVISOFT_TEST_ENGINE='.$settings['engine']);putenv('BOVISOFT_TEST_DATABASE='.$settings['database']);Tests\Support\FincasApplication::create();
$owner=App\Models\User::where('email','performance@example.test')->firstOrFail();$farm=App\Models\Finca::delUsuario($owner->id)->where('activa',true)->firstOrFail();
$records=app(App\Services\WorkspaceRecords::class);$cow=$records->write($owner,'animales','create',['finca_id'=>$farm->id,'nombre'=>'Madre de prueba '.bin2hex(random_bytes(3)),'sexo'=>'hembra','tipo'=>'vaca','estado'=>'activo','fecha_nacimiento'=>'2020-01-01']);
foreach([['monta',today()->subDays(283)->toDateString(),null],['diagnostico',today()->subDays(240)->toDateString(),'positivo']] as [$type,$date,$result])$records->write($owner,'reproduccion','create',['finca_id'=>$farm->id,'animal_id'=>$cow->id,'tipo'=>$type,'fecha'=>$date,'dias_gestacion'=>283,'resultado'=>$result]);
echo json_encode(['animal'=>$cow->id,'nombre'=>$cow->nombre,'finca'=>$farm->id,'today'=>today()->toDateString()]);
