<?php
// Reuse the same version loader, clock and disposable database as page metrics.
$app=require __DIR__.'/stability-bootstrap.php';
$user=App\Models\User::where('email','performance@example.test')->firstOrFail();
$sync=$app->make(App\Services\WorkspaceSync::class);
$queries=0;Illuminate\Support\Facades\DB::listen(function()use(&$queries){$queries++;});
$rows=[];
for($i=0;$i<4;$i++){
    $queries=0;memory_reset_peak_usage();$start=hrtime(true);
    $snapshot=$sync->snapshot($user,true);$snapshotMs=(hrtime(true)-$start)/1e6;
    $snapshotQueries=$queries;$bytes=strlen(json_encode($snapshot));$parts=1;
    $cursor=$snapshot['cursor']??null;
    while(!empty($snapshot['next_page'])){
        $snapshot=$sync->page($user,$snapshot['snapshot_uuid'],(int)$snapshot['next_page']);
        $bytes+=strlen(json_encode($snapshot));$cursor=$snapshot['cursor']??$cursor;$parts++;
    }
    if(!$cursor)throw new RuntimeException('Snapshot without a terminal cursor');
    $catalogMs=(hrtime(true)-$start)/1e6;$queries=0;$start=hrtime(true);
    $delta=$sync->changes($user,$cursor);$deltaMs=(hrtime(true)-$start)/1e6;
    if($i)$rows[]=['first_ms'=>$snapshotMs,'catalog_ms'=>$catalogMs,'snapshot_queries'=>$snapshotQueries,'parts'=>$parts,'wire_bytes'=>$bytes,'idle_ms'=>$deltaMs,'idle_queries'=>$queries,'idle_bytes'=>strlen(json_encode($delta)),'peak_mib'=>memory_get_peak_usage(true)/1048576];
}
$result=[];foreach(array_keys($rows[0])as$key){$v=array_column($rows,$key);sort($v);$result[$key]=round($v[1],2);}
echo json_encode($result).PHP_EOL;
