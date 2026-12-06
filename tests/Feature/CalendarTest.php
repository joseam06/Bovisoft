<?php
namespace Tests\Feature;
use App\Models\{Actividad,Animal,Finca,Salud,User};
use App\Services\{CalendarEvents,WorkspaceRecords};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Facades\Notification,Str};
use Tests\FincasTestCase;

class CalendarTest extends FincasTestCase
{
    use RefreshDatabase;
    private function fixtures(): array
    {
        Notification::fake();$owner=User::factory()->create();$other=User::factory()->create();
        $farm=Finca::create(['user_id'=>$owner->id,'codigo'=>'CAL-F','nombre'=>'Finca de prueba','activa'=>true]);
        $foreign=Finca::create(['user_id'=>$other->id,'codigo'=>'CAL-B','nombre'=>'Finca ajena','activa'=>true]);
        $animal=Animal::create(['user_id'=>$owner->id,'finca_id'=>$farm->id,'codigo'=>'CAL-A','tipo'=>'vaca','sexo'=>'hembra']);
        return [$owner,$other,$farm,$foreign,$animal];
    }
    private function payload(Finca $farm): array
    {return ['titulo'=>'Revisión planificada','categoria'=>'sanidad','finca_id'=>$farm->id,'fecha'=>'2027-01-31','hora'=>'09:00','zona_horaria'=>'America/Bogota','estado'=>'pendiente','repeticion'=>'mensual','hasta'=>'2027-03-31','recordatorio_minutos'=>1440];}
    public function test_calendar_authorization_recurrence_conflicts_and_live_sources():void
    {
        [$owner,$other,$farm,$foreign,$animal]=$this->fixtures();$payload=$this->payload($farm);
        $this->actingAs($owner)->post('/calendario',$payload)->assertRedirect();$activity=Actividad::firstOrFail();
        $this->assertTrue(CalendarEvents::occursOn($activity,'2027-02-28'));
        $this->assertFalse(CalendarEvents::occursOn($activity,'2027-02-27'));
        $this->get('/calendario?vista=mes&fecha=2027-02-01')->assertOk()->assertSee('2027-02-28');
        $this->post('/calendario',array_replace($payload,['finca_id'=>$foreign->id]))->assertNotFound();
        $this->actingAs($other)->get('/calendario/'.$activity->id)->assertNotFound();
        $this->patch('/calendario/'.$activity->id,array_replace($payload,['base_version'=>1,'titulo'=>'Ataque']))->assertNotFound();
        $this->actingAs($owner)->patch('/calendario/'.$activity->id,$payload+['base_version'=>1,'ocurrencia_fecha'=>'2027-02-28','estado_ocurrencia'=>'completada'])->assertRedirect();
        $this->assertSame('completada',$activity->fresh()->excepciones['2027-02-28']);
        $this->patch('/calendario/'.$activity->id,array_replace($payload,['base_version'=>1,'titulo'=>'Sobrescritura']))->assertSessionHasErrors('version');
        $this->assertSame('Revisión planificada',$activity->fresh()->titulo);
        $this->post('/calendario',array_replace($payload,['fecha'=>'2027-03-14','hora'=>'02:30','zona_horaria'=>'America/New_York']))->assertSessionHasErrors('hora');
        $health=Salud::create(['user_id'=>$owner->id,'finca_id'=>$farm->id,'animal_id'=>$animal->id,'codigo'=>'CAL-S','tipo'=>'vacunacion','nombre_producto'=>'Vacuna ficticia','fecha_aplicacion'=>'2027-02-01','proxima_aplicacion'=>'2027-02-10','fin_carencia'=>'2027-02-12','estado'=>'completado']);
        $service=app(CalendarEvents::class);$events=$service->forUser($owner,'2027-02-01','2027-02-28');
        $this->assertCount(4,$events);$this->assertCount(4,array_unique(array_column($events,'key')));
        $this->assertSame($events,$service->forUser($owner,'2027-02-01','2027-02-28'));
        $health->proxima_aplicacion='2027-03-01';$health->save();
        $this->assertCount(3,$service->forUser($owner,'2027-02-01','2027-02-28'));
        $health->delete();$this->assertCount(1,$service->forUser($owner,'2027-02-01','2027-02-28'));
    }
    public function test_activity_uses_shared_idempotency_versions_and_keeps_legacy_contract():void
    {
        [$owner,$other,$farm]=$this->fixtures();$this->actingAs($owner);
        $snapshot=$this->postJson('/api/offline/v1/workspace/snapshots',[])->assertOk()->json();
        $this->assertNotContains('actividades',$snapshot['references']['complete_modules']);
        $op=['operation_uuid'=>(string)Str::uuid(),'record_uuid'=>(string)Str::uuid(),'module'=>'actividades','type'=>'create','data'=>array_replace($this->payload($farm),['finca_uuid'=>$farm->client_uuid])];
        unset($op['data']['finca_id']);$body=['account_id'=>$owner->id,'device_uuid'=>(string)Str::uuid(),'operation'=>$op];
        $first=$this->postJson('/api/offline/v1/workspace/operations',$body)->assertOk()->assertJsonPath('status',201)->json();
        $this->postJson('/api/offline/v1/workspace/operations',$body)->assertOk()->assertJsonPath('status',201)->assertJsonPath('record.id',$first['record']['id']);$this->assertSame(1,Actividad::count());
        $old=$this->getJson('/api/offline/v1/workspace/changes?cursor='.urlencode($snapshot['cursor']))->assertOk()->json();
        $this->assertNotContains('actividades',array_column($old['changes'],'module'));
        $this->withHeader('X-Bovi-Workspace-Schema','5')->postJson('/api/offline/v1/workspace/snapshots',[])->assertOk()->assertJsonPath('references.workspace_schema',5);
        $record=Actividad::first();$payload=$this->payload($farm)+['base_version'=>1];app(WorkspaceRecords::class)->write($owner,'actividades','update',$payload,$record);
        $op['operation_uuid']=(string)Str::uuid();$op['type']='update';$op['base_version']=1;$body['operation']=$op;
        $this->postJson('/api/offline/v1/workspace/operations',$body)->assertOk()->assertJsonPath('status',409)->assertJsonPath('error','version_conflict');
        $this->actingAs($other)->postJson('/api/offline/v1/workspace/operations',array_replace($body,['account_id'=>$other->id]))->assertOk()->assertJsonPath('status',404);
    }
}
