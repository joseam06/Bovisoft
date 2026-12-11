<?php

// Isolated fictitious UI fixture. No .env, real mail or production services.
require dirname(__DIR__, 2).'/vendor/autoload.php';
$database = sys_get_temp_dir().'/bovisoft-collaboration-browser-'.substr(sha1(dirname(__DIR__, 2)), 0, 12).'.sqlite';
if (PHP_SAPI === 'cli') {
    if (!in_array($argv[1] ?? '',['prepare','prepare-thumbnails'],true) || ! getenv('BOVISOFT_BROWSER_TEST_PASSWORD')) {
        throw new RuntimeException('Usa prepare y una contraseña ficticia en BOVISOFT_BROWSER_TEST_PASSWORD.');
    }
    if (! file_exists($database)) touch($database);
    $app = Tests\Support\FincasApplication::create($database, browser: true);
    $app['config']->set('offline.workspace.collaborative_client',getenv('BOVISOFT_COLLABORATIVE_FIXTURE')==='1');
    $app['config']->set('filesystems.disks.local.root',sys_get_temp_dir().'/bovisoft-collaboration-files-'.substr(sha1(dirname(__DIR__,2)),0,12));
    if (Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]) !== 0) throw new RuntimeException('Migración de fixture fallida');
    foreach (['owner', 'google-pending'] as $type) {
        if (App\Models\User::where('email', $type.'@example.test')->exists()) continue;
        $user = new App\Models\User(['name' => 'Prueba ficticia '.$type, 'email' => $type.'@example.test', 'password' => getenv('BOVISOFT_BROWSER_TEST_PASSWORD')]);
        $user->forceFill(['email_verified_at' => now(), 'account_role' => $type === 'owner' ? 'propietario' : null,
            'google_id' => $type === 'owner' ? null : 'test-google-role-'.bin2hex(random_bytes(8))])->save();
    }
    foreach (['vet'=> 'veterinario', 'other-owner'=> 'propietario'] as $name=>$role) {
        if (App\Models\User::where('email', $name.'@example.test')->exists()) continue;
        $user=new App\Models\User(['name'=>'Prueba ficticia '.$name, 'email'=>$name.'@example.test', 'password'=>getenv('BOVISOFT_BROWSER_TEST_PASSWORD')]);
        $user->forceFill(['account_role'=>$role, 'role_selected_at'=>now(), 'email_verified_at'=>now()])->save();
    }
    $owner=App\Models\User::where('email','owner@example.test')->firstOrFail();
    $other=App\Models\User::where('email','other-owner@example.test')->firstOrFail();
    $vet=App\Models\User::where('email','vet@example.test')->firstOrFail();
    foreach ([[$owner,'COL-UI-A',true],[$owner,'COL-UI-PRIVADA',false],[$other,'COL-UI-B',true]] as [$person,$code,$shared]) {
        $farm=App\Models\Finca::firstOrCreate(['codigo'=>$code],['user_id'=>$person->id,'nombre'=>$code,'activa'=>true,'latitud'=>4.5,'longitud'=>-74]);
        if ($shared) app(App\Services\FarmAccess::class)->grant($person,$vet,$farm->id);
    }
    $farm=App\Models\Finca::where('codigo','COL-UI-A')->firstOrFail();
    if(!App\Models\Animal::where('finca_id',$farm->id)->where('estado','activo')->where('tipo','vaca')->exists()){
        app(App\Services\WorkspaceRecords::class)->write($owner,'animales','create',[
            'nombre'=>'Hembra ficticia de referencia','tipo'=>'vaca','sexo'=>'hembra','finca_id'=>$farm->id]);
    }
    if($argv[1]==='prepare-thumbnails'){
        $records=app(App\Services\WorkspaceRecords::class);
        $animal=App\Models\Animal::where('finca_id',$farm->id)->where('nombre','Miniatura ficticia de referencia')->first();
        if(!$animal)$animal=$records->write($owner,'animales','create',['nombre'=>'Miniatura ficticia de referencia','tipo'=>'vaca','sexo'=>'hembra','finca_id'=>$farm->id]);
        if(!$animal->photo_uuid){
            $im=imagecreatetruecolor(100,60);imagefill($im,0,0,imagecolorallocate($im,140,60,50));ob_start();imagepng($im);$bytes=ob_get_clean();imagedestroy($im);
            $photo=app(App\Services\AnimalPhotos::class)->upload($owner,$animal->client_uuid,['photo_uuid'=>(string)Illuminate\Support\Str::uuid(),'operation_uuid'=>(string)Illuminate\Support\Str::uuid()],$bytes);
            $records->write($owner,'animales','update',['nombre'=>$animal->nombre,'tipo'=>$animal->tipo,'sexo'=>$animal->sexo,'finca_id'=>$farm->id,'photo_uuid'=>$photo['photo_uuid'],'base_version'=>$animal->version],$animal);
        }
    }
    echo "Fixture ficticio de colaboración preparado. Correo de pruebas, sin envíos reales.\n";
    exit;
}
if (PHP_SAPI !== 'cli-server' || ! file_exists($database)) { http_response_code(503); exit; }
$public = realpath(dirname(__DIR__, 2).'/public');
$asset = realpath($public.rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/'));
if ($asset && str_starts_with($asset, $public.DIRECTORY_SEPARATOR) && is_file($asset)) return false;
$app = Tests\Support\FincasApplication::create($database, browser: true);
$app['config']->set('offline.workspace.collaborative_client',getenv('BOVISOFT_COLLABORATIVE_FIXTURE')==='1');
$app['config']->set('filesystems.disks.local.root',sys_get_temp_dir().'/bovisoft-collaboration-files-'.substr(sha1(dirname(__DIR__,2)),0,12));
Illuminate\Support\Facades\Notification::fake();
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$request = Illuminate\Http\Request::capture();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
