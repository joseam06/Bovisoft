<?php
namespace Tests\Feature;
use App\Models\{Animal,Finca,Reproduccion,User};
use App\Services\{CalendarEvents,ReproductionCycle,WorkspaceRecords};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Facades\Notification,Str};
use Tests\FincasTestCase;

class ReproductionTest extends FincasTestCase {
    use RefreshDatabase;
    private function fixtures():array{
        Notification::fake();$a=User::factory()->create();$b=User::factory()->create();
        $f=Finca::create(['user_id'=>$a->id,'codigo'=>'REP-F','nombre'=>'Finca reproductiva ficticia','activa'=>true]);$g=Finca::create(['user_id'=>$b->id,'codigo'=>'REP-G','nombre'=>'Otra finca ficticia','activa'=>true]);
        $cow=Animal::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'REP-A','nombre'=>'Madre ficticia','sexo'=>'hembra','tipo'=>'vaca','estado'=>'activo','fecha_nacimiento'=>'2020-01-01']);
        $male=Animal::create(['user_id'=>$a->id,'finca_id'=>$f->id,'codigo'=>'REP-P','sexo'=>'macho','tipo'=>'toro','estado'=>'activo']);
        $foreign=Animal::create(['user_id'=>$b->id,'finca_id'=>$g->id,'codigo'=>'REP-B','sexo'=>'hembra','tipo'=>'vaca','estado'=>'activo']);
        return [$a,$b,$f,$g,$cow,$male,$foreign];
    }
    private function value($farm,$cow,string $type,string $date):array{return ['finca_id'=>$farm->id,'animal_id'=>$cow->id,'tipo'=>$type,'fecha'=>$date,'dias_gestacion'=>283];}
    public function test_initial_pregnancy_is_explicit_without_fabricated_service_and_calves_can_be_weaned():void{
        [$a,$b,$f,$g,$cow,$male]=$this->fixtures();$this->actingAs($a);$input=$this->value($f,$cow,'diagnostico',today()->toDateString())+['resultado'=>'positivo'];
        $this->post('/reproduccion',$input)->assertSessionHasErrors('tipo');
        $this->post('/reproduccion',$input+['sin_servicio_registrado'=>1])->assertRedirect();$state=app(\App\Services\ReproductionService::class)->checkHistory($a,$cow);$this->assertSame('gestante',$state['estado']);$this->assertNull($state['parto_estimado']);$this->assertNull($state['dias_gestacion']);
        $calf=app(WorkspaceRecords::class)->write($a,'animales','create',['finca_id'=>$f->id,'sexo'=>'macho','tipo'=>'ternero','estado'=>'activo','fecha_nacimiento'=>today()->subMonths(7)->toDateString()]);
        $this->post('/reproduccion',$this->value($f,$calf,'destete',today()->toDateString()))->assertRedirect();
        $this->assertSame('sin_historial',app(\App\Services\ReproductionService::class)->checkHistory($a,$calf)['estado']);
        $this->post('/reproduccion',$this->value($f,$calf,'monta',today()->toDateString()))->assertSessionHasErrors('animal_id');
    }
    public function test_reproductive_states_authorization_history_and_estimated_calendar():void{
        [$a,$b,$f,$g,$cow,$male,$foreign]=$this->fixtures();$this->actingAs($a);
        $date=today()->subDays(45)->toDateString();$input=$this->value($f,$cow,'monta',$date);
        $this->post('/reproduccion',array_replace($input,['animal_id'=>$foreign->id]))->assertNotFound();
        $this->post('/reproduccion',array_replace($input,['animal_id'=>$male->id]))->assertSessionHasErrors('animal_id');
        $this->post('/reproduccion',$input)->assertRedirect();$service=Reproduccion::firstOrFail();
        $this->post('/reproduccion',$input)->assertSessionHasErrors('tipo');$this->assertSame(1,Reproduccion::count());
        $state=app(\App\Services\ReproductionService::class)->checkHistory($a,$cow);$this->assertSame('pendiente_diagnostico',$state['estado']);
        $this->post('/reproduccion',$this->value($f,$cow,'diagnostico',today()->subDays(10)->toDateString())+['resultado'=>'positivo'])->assertRedirect();
        $state=app(\App\Services\ReproductionService::class)->checkHistory($a,$cow);$this->assertSame('gestante',$state['estado']);$this->assertSame(45,$state['dias_gestacion']);
        $events=app(CalendarEvents::class)->forUser($a,$date,today()->addDays(300)->toDateString());$this->assertContains('Parto estimado (estimación)',array_column($events,'titulo'));
        $this->actingAs($b)->get('/reproduccion/'.$service->id)->assertNotFound();
        $this->actingAs($a)->delete('/reproduccion/'.$service->id,['base_version'=>1])->assertSessionHasErrors('tipo');$this->assertFalse($service->fresh()->trashed());
        $this->patch('/reproduccion/'.$service->id,$input+['base_version'=>1,'observaciones'=>'Controlado'])->assertRedirect();
        $this->patch('/reproduccion/'.$service->id,$input+['base_version'=>1])->assertSessionHasErrors('version');
        $this->get('/reproduccion')->assertOk()->assertSee('Reproducción bovina');
    }
    public function test_birth_is_atomic_idempotent_and_keeps_genealogy_and_shared_receipts():void{
        [$a,$b,$f,$g,$cow,$male]=$this->fixtures();$this->actingAs($a);$records=app(WorkspaceRecords::class);
        $records->write($a,'reproduccion','create',$this->value($f,$cow,'monta',today()->subDays(283)->toDateString())+['padre_id'=>$male->id]);
        $records->write($a,'reproduccion','create',$this->value($f,$cow,'diagnostico',today()->subDays(240)->toDateString())+['resultado'=>'positivo']);
        $child=(string)Str::uuid();$op=['operation_uuid'=>(string)Str::uuid(),'record_uuid'=>(string)Str::uuid(),'module'=>'reproduccion','type'=>'create','data'=>['finca_uuid'=>$f->client_uuid,'animal_uuid'=>$cow->client_uuid,'padre_uuid'=>$male->client_uuid,'tipo'=>'parto','fecha'=>today()->toDateString(),'dias_gestacion'=>283,'crias'=>[['record_uuid'=>$child,'nombre'=>'Cría ficticia','sexo'=>'hembra']]]];
        $body=['account_id'=>$a->id,'device_uuid'=>(string)Str::uuid(),'operation'=>$op];
        $bad=$body;$bad['operation']['operation_uuid']=(string)Str::uuid();$bad['operation']['record_uuid']=(string)Str::uuid();$rolledBack=(string)Str::uuid();
        $bad['operation']['data']['crias']=[['record_uuid'=>$rolledBack,'sexo'=>'hembra'],['record_uuid'=>$cow->client_uuid,'sexo'=>'macho']];
        $this->postJson('/api/offline/v1/workspace/operations',$bad)->assertOk()->assertJsonPath('status',422);
        $this->assertFalse(Animal::where('client_uuid',$rolledBack)->exists());$this->assertSame(2,Reproduccion::count());$this->assertSame(3,Animal::count());
        $first=$this->postJson('/api/offline/v1/workspace/operations',$body)->assertOk()->assertJsonPath('status',201)->assertJsonPath('record.version',1)->json();
        $this->postJson('/api/offline/v1/workspace/operations',$body)->assertOk()->assertJsonPath('record.id',$first['record']['id']);
        $baby=Animal::where('client_uuid',$child)->firstOrFail();$this->assertSame($cow->id,$baby->madre_id);$this->assertSame($male->id,$baby->padre_id);$this->assertSame(4,Animal::count());
        $this->assertCount(1,$first['related']);$this->assertSame($child,$first['related'][0]['record']['record_uuid']);$this->assertSame($cow->client_uuid,$first['related'][0]['record']['madre_uuid']);$this->assertSame(1,$first['related'][0]['record']['version']);
        $body['operation']['operation_uuid']=(string)Str::uuid();$body['operation']['record_uuid']=(string)Str::uuid();$body['operation']['data']['crias'][0]['record_uuid']=(string)Str::uuid();
        $this->postJson('/api/offline/v1/workspace/operations',$body)->assertOk()->assertJsonPath('status',422);$this->assertSame(4,Animal::count());$this->assertSame(1,Reproduccion::where('tipo','parto')->count());
        $this->delete('/reproduccion/'.$first['record']['id'],['base_version'=>1])->assertSessionHasErrors('crias');
        $this->withHeader('X-Bovi-Workspace-Schema','6')->postJson('/api/offline/v1/workspace/snapshots',[])->assertOk()->assertJsonPath('references.workspace_schema',6);
    }
}
