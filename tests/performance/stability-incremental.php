<?php
// Compare the original production service and current code on the same fixture.
$app=require __DIR__.'/stability-bootstrap.php';
use App\Models\User;
use App\Services\{WorkspaceSync,WorkspaceJournal,WorkspaceRecords};
use Illuminate\Support\Facades\DB;
$source=new Symfony\Component\Process\Process(['git','show','3b8bf8c:app/Services/WorkspaceSync.php']);$source->mustRun();
$text=$source->getOutput();if(!str_contains($text,'class WorkspaceSync'))throw new RuntimeException('Origen no esperado');
$file=sys_get_temp_dir().'/bovisoft-stability-original-sync.php';file_put_contents($file,str_replace('class WorkspaceSync','class BaselineWorkspaceSync',$text));require $file;
$old=new App\Services\BaselineWorkspaceSync(app(WorkspaceJournal::class),app(WorkspaceRecords::class));$new=app(WorkspaceSync::class);
$user=User::where('email','performance@example.test')->firstOrFail();
$app['request']->headers->set('X-Bovi-Workspace-Schema','6');
$result=[];
foreach(['before'=>$old,'after'=>$new] as $name=>$service){
    $head=(int)DB::table('workspace_sync_heads')->where('user_id',$user->id)->value('sequence');
    $cursor=(new ReflectionMethod($service,'cursor'))->invoke($service,$user,$head);
    $samples=[];
    for($i=0;$i<4;$i++){
        DB::flushQueryLog();DB::enableQueryLog();memory_reset_peak_usage();$start=hrtime(true);$delta=$service->changes($user,$cursor);$ms=(hrtime(true)-$start)/1e6;
        if($i)$samples[]=$ms;$count=count(DB::getQueryLog());DB::disableQueryLog();
    }
    sort($samples);$result[$name]=['median_ms'=>round($samples[1],2),'queries'=>$count,'bytes'=>strlen(json_encode($delta)),'peak_mib'=>memory_get_peak_usage(true)/1048576];
    if($name==='before')$valid=$delta['valid'];else if($valid!==$delta['valid'])throw new RuntimeException('Cambio de membresia inesperado');
}
$result['animals']=DB::table('animales')->where('user_id',$user->id)->count();file_put_contents(sys_get_temp_dir().'/bovisoft-stability-incremental.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result).PHP_EOL;
