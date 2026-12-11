<?php
// Local benchmark only. Never reads .env or production connection settings.
$benchRoot=dirname(__DIR__,2);
$version=getenv('BOVISOFT_BENCH_VERSION')?:'current';
$paths=['current'=>$benchRoot,'stable'=>dirname($benchRoot).'/Bovisoft-stability','0a19701'=>dirname($benchRoot).'/Bovisoft-bench-0a','a207d27'=>dirname($benchRoot).'/Bovisoft-bench-a207'];
if(!isset($paths[$version]))throw new RuntimeException('Versión no permitida');
$versionRoot=realpath($paths[$version]);
$loader=require $benchRoot.'/vendor/autoload.php';
// Vendor dependencies are identical for the measured paths; App code, routes,
// Blade and bundles come from the actual historical checkout, not mock classes.
$replacement=new Composer\Autoload\ClassLoader();
$appPrefix='App'.chr(92);
foreach($loader->getPrefixesPsr4() as $prefix=>$dirs)$replacement->setPsr4($prefix,$prefix===$appPrefix?[$versionRoot.'/app']:$dirs);
$map=$loader->getClassMap();foreach($map as $class=>$path)if(str_starts_with($class,$appPrefix)){ $target=$versionRoot.'/app/'.str_replace(chr(92),'/',substr($class,4)).'.php';if(is_file($target))$map[$class]=$target;else unset($map[$class]);}
$replacement->addClassMap($map);$loader->unregister();$replacement->register();
$registryName=getenv('BOVISOFT_BENCH_REGISTRY')?:'bovisoft-stability-runtime.json';
if(!in_array($registryName,['bovisoft-stability-runtime.json','bovisoft-stability-volumes-runtime.json','bovisoft-stability-after-runtime.json','bovisoft-stability-final-runtime.json','bovisoft-stability-fixed-runtime.json','bovisoft-collaborative-runtime.json','bovisoft-collaborative-upgrade-runtime.json']))throw new RuntimeException('Registro no permitido');
$registry=json_decode(file_get_contents(sys_get_temp_dir().'/'.$registryName),true,flags:JSON_THROW_ON_ERROR);
if($registry['engine']!=='pgsql'||!preg_match('/^bovisoft_test_piloto_[a-f0-9]{16}$/',$registry['database']))throw new RuntimeException('Solo PostgreSQL local desechable');
foreach(['APP_CONFIG_CACHE','APP_ROUTES_CACHE','APP_SERVICES_CACHE','APP_PACKAGES_CACHE'] as $name)Illuminate\Support\Env::getRepository()->set($name,'bootstrap/cache/bench-'.$version.'-'.$name.'.php');
$app=require $versionRoot.'/bootstrap/app.php';$app->loadEnvironmentFrom('.env.example');
$app->afterBootstrapping(Illuminate\Foundation\Bootstrap\LoadConfiguration::class,function($app)use($registry,$benchRoot,$versionRoot){
    $connection=$app['config']->get('database.connections.pgsql');$connection=array_replace($connection,['url'=>null,'host'=>'127.0.0.1','port'=>55432,'database'=>$registry['database'],'username'=>'postgres','password'=>'','options'=>[]]);
    $app['config']->set(['app.env'=>'local','app.debug'=>false,'app.key'=>'base64:'.base64_encode(str_repeat('t',32)),
        'app.url'=>'http://127.0.0.1:8101','database.default'=>'pgsql','database.connections'=>['pgsql'=>$connection],
        'view.compiled'=>$benchRoot.'/storage/framework/bench-'.basename($versionRoot),'cache.default'=>'array','session.driver'=>'database','session.cookie'=>'bovi_stability_bench','session.domain'=>null,'session.secure'=>false,
        'queue.default'=>'sync','mail.default'=>'array','logging.default'=>'null','hashing.bcrypt.rounds'=>4,'push.enabled'=>false,'offline.workspace.enabled'=>true,'offline.production.enabled'=>true]);
    if(!is_dir(config('view.compiled')))mkdir(config('view.compiled'),0777,true);
});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if($registryName==='bovisoft-stability-fixed-runtime.json'){
    // The original measurements ran on Dec 6 in Bogota. Keep the same day
    // after midnight, including fixture creation, date filters and alerts.
    Carbon\Carbon::setTestNow('2026-12-06 12:00:00 America/Bogota');
    Carbon\CarbonImmutable::setTestNow('2026-12-06 12:00:00 America/Bogota');
}
if(str_starts_with($registryName,'bovisoft-collaborative-')){
    Carbon\Carbon::setTestNow('2026-12-11 12:00:00 America/Bogota');
    Carbon\CarbonImmutable::setTestNow('2026-12-11 12:00:00 America/Bogota');
}
return $app;
