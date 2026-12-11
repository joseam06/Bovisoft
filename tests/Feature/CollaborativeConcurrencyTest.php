<?php
namespace Tests\Feature;

use App\Models\{Animal,Finca,Potrero,User};
use App\Services\{FarmAccess,FarmInvitations,FarmTrash};
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\{DB,Notification};
use Illuminate\Support\Str;
use Tests\FincasTestCase;

class CollaborativeConcurrencyTest extends FincasTestCase
{
    use DatabaseMigrations;

    private function race(array $jobs):array
    {
        if(DB::getDriverName()!=='pgsql')$this->markTestSkipped('Real PostgreSQL processes required.');
        $directory=sys_get_temp_dir().'/bovisoft-collaborative-race-'.Str::uuid();mkdir($directory);$processes=[];
        try {
            foreach($jobs as$i=>$job){$path=$directory.'/job-'.$i;file_put_contents($path,json_encode($job+['barrier'=>$directory.'/start'],JSON_THROW_ON_ERROR));
                $processes[]=proc_open([PHP_BINARY,'-d','extension=pdo_pgsql',base_path('tests/Support/production-sync-worker.php'),$path],[0=>['pipe','r'],1=>['file',$path.'.out','w'],2=>['file',$path.'.err','w']],$pipes,base_path());fclose($pipes[0]);}
            $deadline=microtime(true)+20;
            while(!file_exists($directory.'/job-0.ready')||!file_exists($directory.'/job-1.ready')){if(microtime(true)>$deadline)$this->fail('Worker barrier not reached');usleep(10000);}
            touch($directory.'/start');$results=[];
            foreach($processes as$i=>$process){$this->assertSame(0,proc_close($process),file_get_contents($directory.'/job-'.$i.'.err'));$results[]=json_decode(file_get_contents($directory.'/job-'.$i.'.out'),true,flags:JSON_THROW_ON_ERROR);}
            return $results;
        } finally {
            foreach($processes as$process)if(is_resource($process)){proc_terminate($process);proc_close($process);}
            foreach(glob($directory.'/*')as$file)unlink($file);rmdir($directory);
        }
    }

    private function farm(User $owner):Finca
    {
        return Finca::create(['user_id'=>$owner->id,'codigo'=>'RACE-F','nombre'=>'Finca ficticia','area'=>10,'activa'=>true,'latitud'=>4.5,'longitud'=>-74]);
    }

    public function test_concurrent_acceptance_assigns_once_and_retains_one_administrative_event():void
    {
        Notification::fake();$owner=User::factory()->create();$vet=User::factory()->make();$vet->forceFill(['account_role'=>'veterinario'])->save();$farm=$this->farm($owner);
        $invitation=app(FarmInvitations::class)->send($owner,['email'=>$vet->email,'farm_ids'=>[$farm->id]]);
        $job=['user_id'=>$vet->id,'administrative'=>'accept','invitation'=>$invitation->id];$results=$this->race([$job,$job]);
        $statuses=array_column($results,'status');sort($statuses);$this->assertSame([200,404],$statuses);
        $this->assertDatabaseCount('farm_memberships',1);$this->assertDatabaseHas('farm_memberships',['finca_id'=>$farm->id,'user_id'=>$vet->id,'status'=>'active','version'=>1]);
        $this->assertSame(1,DB::table('farm_audit_events')->where('action','accept')->count());
        $this->assertSame(1,DB::table('farm_audit_events')->where('action','assign')->count());
        $this->assertSame('accepted',$invitation->fresh()->status);
    }

    public function test_restore_and_explicit_purge_are_serialized_without_partial_relations():void
    {
        $owner=User::factory()->create();$farm=$this->farm($owner);
        $pad=Potrero::create(['user_id'=>$owner->id,'finca_id'=>$farm->id,'codigo'=>'RACE-P','nombre'=>'Ficticio','estado'=>'activo']);
        $animal=Animal::create(['user_id'=>$owner->id,'finca_id'=>$farm->id,'potrero_id'=>$pad->id,'codigo'=>'RACE-A','nombre'=>'Ficticio','tipo'=>'vaca','sexo'=>'hembra','estado'=>'activo']);
        $animal->delete();$animal->refresh();$trash=app(FarmTrash::class);$trash->review($owner,'animales',$animal->client_uuid,$animal->version);
        $job=['user_id'=>$owner->id,'module'=>'animales','uuid'=>$animal->client_uuid,'version'=>$animal->version,'code'=>$animal->codigo];
        $results=$this->race([$job+['administrative'=>'restore'],$job+['administrative'=>'purge']]);$statuses=array_column($results,'status');sort($statuses);$this->assertSame([200,404],$statuses);
        $this->assertSame(1,DB::table('farm_audit_events')->where('record_uuid',$animal->client_uuid)->whereIn('action',['restore','purge'])->count());
        if($live=Animal::find($animal->id)){
            $this->assertSame($animal->client_uuid,$live->client_uuid);$this->assertSame($animal->version+1,$live->version);$this->assertSame($pad->id,$live->potrero_id);
            $this->assertSame(1,$pad->fresh()->animales_actuales);$this->assertDatabaseCount('farm_purged_records',0);
        }else{
            $this->assertDatabaseMissing('animales',['id'=>$animal->id]);$this->assertDatabaseHas('farm_purged_records',['record_uuid'=>$animal->client_uuid,'version'=>$animal->version+1]);$this->assertSame(0,$pad->fresh()->animales_actuales);
        }
        $this->assertNotNull($farm->fresh());$this->assertNotNull($pad->fresh());
    }

    public function test_concurrent_shared_retry_keeps_one_receipt_version_and_authenticated_audit_actor():void
    {
        $this->withoutVite();$owner=User::factory()->create();$vet=User::factory()->make();$vet->forceFill(['account_role'=>'veterinario'])->save();$farm=$this->farm($owner);
        app(FarmAccess::class)->grant($owner,$vet,$farm->id);
        $animal=Animal::create(['user_id'=>$owner->id,'finca_id'=>$farm->id,'codigo'=>'RACE-A','nombre'=>'Antes','tipo'=>'vaca','sexo'=>'hembra','estado'=>'activo']);
        $operation=['operation_uuid'=>(string)Str::uuid(),'record_uuid'=>$animal->client_uuid,'module'=>'animales','type'=>'update','base_version'=>$animal->version,
            'data'=>['nombre'=>'Una sola escritura','tipo'=>'vaca','sexo'=>'hembra','estado'=>'activo','finca_uuid'=>$farm->client_uuid]];
        $job=['user_id'=>$vet->id,'workspace'=>true,'device_uuid'=>(string)Str::uuid(),'operation'=>$operation];$results=$this->race([$job,$job]);
        $this->assertSame(200,$results[0]['status']);$this->assertSame($results[0],$results[1]);
        $this->assertSame(2,$animal->fresh()->version);$this->assertSame('Una sola escritura',$animal->fresh()->nombre);$this->assertSame($owner->id,$animal->fresh()->user_id);
        $this->assertDatabaseCount('workspace_sync_receipts',1);
        $audit=DB::table('farm_audit_events')->where('operation_uuid',$operation['operation_uuid'])->get();$this->assertCount(1,$audit);
        $this->assertSame($vet->id,$audit[0]->actor_id);$this->assertSame($owner->id,$audit[0]->owner_id);
        app(FarmAccess::class)->revoke($owner,$farm->id,$vet->id,1);
        $this->actingAs($vet)->postJson('/api/offline/v1/workspace/operations',['account_id'=>$vet->id,'device_uuid'=>$job['device_uuid'],'operation'=>$operation])
            ->assertOk()->assertJsonPath('status',404)->assertJsonMissingPath('record');
        $this->assertSame(2,$animal->fresh()->version);$this->assertDatabaseCount('workspace_sync_receipts',1);
    }
}
