<?php
// Exact old-column fingerprints before/after the five incremental migrations.
// Registry is restricted by the shared loader to a disposable local PG database.
putenv('BOVISOFT_BENCH_REGISTRY=bovisoft-collaborative-upgrade-runtime.json');
$mode=$argv[1]??'';if(!in_array($mode,['capture','verify'],true))throw new RuntimeException('capture|verify required');
putenv('BOVISOFT_BENCH_VERSION='.($mode==='capture'?'stable':'current'));
$app=require __DIR__.'/stability-bootstrap.php';
use Illuminate\Support\Facades\{Artisan,DB,Schema,Storage};
$evidence=sys_get_temp_dir().'/bovisoft-collaborative-upgrade-evidence.json';
$photo=sys_get_temp_dir().'/bovisoft-collaborative-upgrade-photo';
config(['filesystems.disks.public.root'=>$photo]);
if($mode==='capture'){
    $user=App\Models\User::where('email','performance@example.test')->firstOrFail();
    $user->forceFill(['email_verified_at'=>null])->save();
    $image=imagecreatetruecolor(24,24);imagefill($image,0,0,imagecolorallocate($image,180,20,20));ob_start();imagejpeg($image);$bytes=ob_get_clean();imagedestroy($image);
    $path='profile_photos/'.$user->id.'_collaborative_upgrade.jpg';Storage::disk('public')->put($path,$bytes);
    $user->forceFill(['profile_photo_path'=>$path])->save();
    $profile=App\Models\WorkspaceProfile::firstOrCreate(['user_id'=>$user->id],['name'=>$user->name]);
    $profile->forceFill(['dashboard_preferences'=>['focus'=>'leche','widgets'=>['animales','produccion','agenda']]])->save();
    $tables=['users','fincas','animales','potreros','producciones','salud','ingresos','egresos','actividades','reproducciones','workspace_profiles','workspace_sync_receipts','workspace_sync_changes'];
    $result=[];
    foreach($tables as$table){if(!Schema::hasTable($table))continue;$columns=Schema::getColumnListing($table);sort($columns);$rows=DB::table($table)->select($columns)->get()->map(fn($r)=>json_encode($r,JSON_THROW_ON_ERROR))->all();sort($rows);$result[$table]=['columns'=>$columns,'count'=>count($rows),'hash'=>hash('sha256',json_encode($rows))];}
    file_put_contents($evidence,json_encode(['tables'=>$result,'photo'=>hash_file('sha256',$photo.'/'.$path),'reference'=>$path,'user'=>$user->id],JSON_THROW_ON_ERROR));
    echo PHP_EOL.'Captured original columns and private test photo.'.PHP_EOL;
}else{
    $before=json_decode(file_get_contents($evidence),true,flags:JSON_THROW_ON_ERROR);
    Artisan::call('migrate',['--force'=>true]);echo Artisan::output();
    foreach($before['tables']as$table=>$proof){$rows=DB::table($table)->select($proof['columns'])->get()->map(fn($r)=>json_encode($r,JSON_THROW_ON_ERROR))->all();sort($rows);if(count($rows)!==$proof['count']||hash('sha256',json_encode($rows))!==$proof['hash'])throw new RuntimeException('Original data changed in '.$table);}
    if(hash_file('sha256',$photo.'/'.$before['reference'])!==$before['photo'])throw new RuntimeException('Photo bytes changed');
    $user=App\Models\User::findOrFail($before['user']);
    if(!$user->isOwner()||!$user->role_selected_at||$user->email_verified_at)throw new RuntimeException('Invalid legacy transition');
    echo json_encode(['original_tables'=>count($before['tables']),'original_columns_and_rows'=>'identical','photo'=>'identical','legacy_role'=>'owner','verification'=>'still unverified']).PHP_EOL;
}
