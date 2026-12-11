<?php
namespace Tests\Feature;
use App\Models\{User,Finca,Animal,Potrero,Ingreso,Salud,Egreso,FarmAuditEvent};
use App\Services\{FarmAccess,FarmTrash,WorkspaceRecords,WorkspaceSync};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\FincasTestCase;
class FarmTrashTest extends FincasTestCase {
    use RefreshDatabase;
    private User $owner;private User $vet;private Finca $farm;
    protected function setUp():void {
        parent::setUp();$this->withoutVite();$this->owner=User::factory()->create();$this->vet=User::factory()->make();$this->vet->forceFill(['account_role'=>'veterinario'])->save();
        $this->farm=Finca::create(['user_id'=>$this->owner->id,'codigo'=>'TRASH-FIN','nombre'=>'Papelera','activa'=>true,'latitud'=>4,'longitud'=>-74]);
        app(FarmAccess::class)->grant($this->owner,$this->vet,$this->farm->id);
    }
    public function test_restore_original_relations_requires_parent_and_updates_occupancy_once():void {
        $r=app(WorkspaceRecords::class);$trash=app(FarmTrash::class);
        $p=$r->write($this->owner,'potreros','create',['finca_id'=>$this->farm->id,'nombre'=>'Potrero','estado'=>'activo','capacidad_animales'=>1]);
        $a=$r->write($this->vet,'animales','create',['finca_id'=>$this->farm->id,'potrero_id'=>$p->id,'nombre'=>'Recuperable','tipo'=>'vaca','sexo'=>'hembra']);
        $r->write($this->vet,'animales','delete',['base_version'=>1],$a);
        $this->assertSame(0,$p->fresh()->animales_actuales);$this->assertSame(1,$trash->unreviewed($this->owner));
        $trash->review($this->owner,'animales',$a->client_uuid,2);$this->assertSame(0,$trash->unreviewed($this->owner));
        $r->write($this->owner,'potreros','delete',['base_version'=>$p->fresh()->version],$p->fresh());
        try{$trash->restore($this->owner,'animales',$a->client_uuid,2);$this->fail('Falta restaurar el potrero');}catch(\Illuminate\Database\Eloquent\ModelNotFoundException){}
        $this->assertTrue(Animal::withTrashed()->findOrFail($a->id)->trashed());
        $trash->restore($this->owner,'potreros',$p->client_uuid,Potrero::withTrashed()->findOrFail($p->id)->version);
        $restored=$trash->restore($this->owner,'animales',$a->client_uuid,2);
        $this->assertSame($a->id,$restored->id);$this->assertSame($a->client_uuid,$restored->client_uuid);$this->assertSame($p->id,$restored->potrero_id);
        $this->assertSame(3,$restored->version);$this->assertSame(1,$p->fresh()->animales_actuales);
        $event=FarmAuditEvent::where('module','animales')->where('record_uuid',$a->client_uuid)->where('action','restore')->sole();
        $this->assertNotNull($event->before_values['deleted_at']);$this->assertNull($event->after_values['deleted_at']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);$trash->query($this->vet,'animales');
    }
    public function test_legacy_farm_restores_original_nullable_location_without_relaxing_new_forms():void {
        $r=app(WorkspaceRecords::class);$trash=app(FarmTrash::class);
        $f=Finca::create(['user_id'=>$this->owner->id,'codigo'=>'TRASH-LEGACY','nombre'=>'Ubicación no registrada','activa'=>true]);
        $r->write($this->owner,'fincas','delete',['base_version'=>1],$f);
        $restored=$trash->restore($this->owner,'fincas',$f->client_uuid,2);
        $this->assertSame($f->id,$restored->id);$this->assertNull($restored->latitud);$this->assertNull($restored->longitud);$this->assertSame(3,$restored->version);
        try{$r->write($this->owner,'fincas','create',['nombre'=>'Nueva sin ubicación']);$this->fail('El alta mantiene sus reglas');}
        catch(ValidationException $e){$this->assertArrayHasKey('latitud',$e->errors());}
    }

    public function test_deleted_side_effects_require_review_of_the_latest_version():void {
        $r=app(WorkspaceRecords::class);$trash=app(FarmTrash::class);
        $a=$r->write($this->owner,'animales','create',['finca_id'=>$this->farm->id,'tipo'=>'vaca','sexo'=>'hembra']);
        $r->write($this->vet,'animales','delete',['base_version'=>1],$a);$trash->review($this->owner,'animales',$a->client_uuid,2);
        $this->assertSame(0,$trash->unreviewed($this->owner));
        Animal::withTrashed()->findOrFail($a->id)->touch();
        $this->assertSame(1,$trash->unreviewed($this->owner));
        $trash->review($this->owner,'animales',$a->client_uuid,3);$this->assertSame(0,$trash->unreviewed($this->owner));
    }

    public function test_sale_restoration_is_atomic_and_cannot_replace_a_new_sale():void {
        $r=app(WorkspaceRecords::class);$trash=app(FarmTrash::class);
        $a=$r->write($this->owner,'animales','create',['finca_id'=>$this->farm->id,'tipo'=>'vaca','sexo'=>'hembra']);
        $data=['finca_id'=>$this->farm->id,'animal_id'=>$a->id,'animal_base_version'=>1,'tipo'=>'venta_animal','monto'=>'123.45','fecha'=>today()->toDateString()];
        $sale=$r->write($this->owner,'ingresos','create',$data);$r->write($this->vet,'ingresos','delete',['base_version'=>1],$sale);
        $restored=$trash->restore($this->owner,'ingresos',$sale->client_uuid,2,3);
        $this->assertSame($sale->id,$restored->id);$this->assertSame(3,$restored->version);$this->assertSame('vendido',$a->fresh()->estado);$this->assertSame($sale->id,$a->fresh()->ingreso_venta_id);
        $r->write($this->owner,'ingresos','delete',['base_version'=>3],$restored);
        $new=$r->write($this->owner,'ingresos','create',array_replace($data,['animal_base_version'=>5]));
        try{$trash->restore($this->owner,'ingresos',$sale->client_uuid,4,6);$this->fail('No debe sustituir otra venta');}catch(ValidationException){}
        $this->assertTrue(Ingreso::withTrashed()->findOrFail($sale->id)->trashed());$this->assertSame($new->id,$a->fresh()->ingreso_venta_id);
        $this->assertSame('123.45',\App\Services\Money::sum(Ingreso::pluck('monto')));$this->assertSame(1,Ingreso::count());
        try{app(\App\Services\FinancialService::class)->write($this->owner,'ingresos','restore',$data,$new,null);$this->fail('No debe permitir edición financiera simulando una restauración');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(404,$e->getStatusCode());}
    }
    public function test_purge_blocks_recoverable_references_and_never_resurrects_receipts_or_uuids():void {
        $r=app(WorkspaceRecords::class);$trash=app(FarmTrash::class);$sync=app(WorkspaceSync::class);
        $p=$r->write($this->owner,'potreros','create',['finca_id'=>$this->farm->id,'nombre'=>'Con referencia','estado'=>'activo']);
        $op=['operation_uuid'=>(string)Str::uuid(),'record_uuid'=>(string)Str::uuid(),'module'=>'animales','type'=>'create','data'=>['finca_uuid'=>$this->farm->client_uuid,'potrero_uuid'=>$p->client_uuid,'nombre'=>'DATO-A-PURGAR','tipo'=>'vaca','sexo'=>'hembra']];
        $device=(string)Str::uuid();$sync->apply($this->owner,$device,$op);$a=Animal::where('client_uuid',$op['record_uuid'])->sole();
        $r->write($this->owner,'animales','delete',['base_version'=>1],$a);$r->write($this->owner,'potreros','delete',['base_version'=>$p->fresh()->version],$p->fresh());
        try{$trash->purge($this->owner,'potreros',$p->client_uuid,Potrero::withTrashed()->findOrFail($p->id)->version,$p->codigo);$this->fail('La referencia recuperable debe impedir la purga');}catch(ValidationException){}
        $sync->snapshot($this->owner);
        $trash->purge($this->owner,'animales',$a->client_uuid,2,$a->codigo);
        $this->assertFalse(Animal::withTrashed()->whereKey($a->id)->exists());$this->assertTrue(Potrero::withTrashed()->whereKey($p->id)->exists());
        $this->assertSame(0,DB::table('workspace_sync_snapshots')->count());
        $this->assertSame(404,$sync->apply($this->owner,$device,$op)['status']);
        $op['operation_uuid']=(string)Str::uuid();$this->assertSame(404,$sync->apply($this->owner,$device,$op)['status']);
        $this->assertSame(0,Animal::withTrashed()->count());
        $this->assertFalse(DB::table('farm_audit_events')->where('record_uuid',$a->client_uuid)->whereNotNull('after_values')->where('action','!=','purge')->exists());
        $this->assertStringNotContainsString('DATO-A-PURGAR',implode('',DB::table('workspace_sync_changes')->where('record_uuid',$a->client_uuid)->pluck('payload')->all()));
        $this->assertSame(1,FarmAuditEvent::where('record_uuid',$a->client_uuid)->where('action','purge')->count());
        // Simulate a restored old counter in this disposable DB: even then the
        // reserved official code cannot be allocated to a different animal.
        DB::table('workspace_code_counters')->where('name','animales')->update(['value'=>0]);
        $new=$r->write($this->owner,'animales','create',['finca_id'=>$this->farm->id,'tipo'=>'vaca','sexo'=>'hembra']);
        $this->assertNotSame($a->codigo,$new->codigo);
    }
    public function test_existing_domain_adapters_restore_history_and_linked_expenses_without_new_records():void {
        $r=app(WorkspaceRecords::class);$trash=app(FarmTrash::class);
        $a=$r->write($this->owner,'animales','create',['finca_id'=>$this->farm->id,'tipo'=>'vaca','sexo'=>'hembra']);
        $refs=['finca_id'=>$this->farm->id,'animal_id'=>$a->id];
        $cases=['produccion'=>$refs+['fecha'=>today()->toDateString(),'sesion'=>'manana','litros'=>'10.25','calidad'=>'normal'],
            'actividades'=>$refs+['titulo'=>'Actividad recuperable','categoria'=>'personalizada','fecha'=>today()->toDateString(),'estado'=>'pendiente','repeticion'=>'ninguna','zona_horaria'=>'America/Bogota','recordatorio_minutos'=>0],
            'reproduccion'=>$refs+['tipo'=>'celo','fecha'=>today()->toDateString(),'dias_gestacion'=>283]];
        foreach($cases as $module=>$data){
            $record=$r->write($this->owner,$module,'create',$data);$r->write($this->vet,$module,'delete',['base_version'=>1],$record);
            $restored=$trash->restore($this->owner,$module,$record->client_uuid,2);
            $this->assertSame($record->id,$restored->id);$this->assertSame(3,$restored->version);
            $this->assertSame(1,FarmAuditEvent::where('module',$module)->where('record_uuid',$record->client_uuid)->where('action','restore')->count());
        }
        $health=$r->write($this->owner,'salud','create',$refs+['tipo'=>'vacunacion','nombre_producto'=>'Vacuna conservada','fecha_aplicacion'=>today()->toDateString(),'estado'=>'completado']);
        $expense=$r->write($this->owner,'egresos','create',$refs+['salud_id'=>$health->id,'categoria'=>array_key_first(Egreso::getCategorias()),'monto'=>'12.34','fecha'=>today()->toDateString()]);
        $r->write($this->owner,'egresos','delete',['base_version'=>1],$expense);$healthVersion=$health->fresh()->version;
        $r->write($this->owner,'salud','delete',['base_version'=>$healthVersion],$health->fresh());
        try{$trash->restore($this->owner,'egresos',$expense->client_uuid,2);$this->fail('Falta restaurar Salud');}catch(\Illuminate\Database\Eloquent\ModelNotFoundException){}
        $trash->restore($this->owner,'salud',$health->client_uuid,$healthVersion+1);$restored=$trash->restore($this->owner,'egresos',$expense->client_uuid,2);
        $this->assertSame($health->id,$restored->salud_id);$this->assertSame($expense->id,$restored->id);$this->assertSame('12.34',$restored->monto);$this->assertSame(1,Egreso::count());
    }
    public function test_production_purge_keeps_legacy_removals_and_receipts_compatible():void {
        $r=app(WorkspaceRecords::class);$trash=app(FarmTrash::class);$sync=app(\App\Services\ProductionSyncService::class);
        $a=$r->write($this->owner,'animales','create',['finca_id'=>$this->farm->id,'tipo'=>'vaca','sexo'=>'hembra']);
        $op=['operation_uuid'=>(string)Str::uuid(),'record_uuid'=>(string)Str::uuid(),'type'=>'create','data'=>['finca_id'=>$this->farm->id,'animal_id'=>$a->id,'fecha'=>today()->toDateString(),'sesion'=>'manana','litros'=>'10.25','calidad'=>'normal']];
        $device=(string)Str::uuid();$sync->applyOperation($this->owner,$device,$op);
        $snapshot=$sync->snapshot($this->owner,['finca_ids'=>[$this->farm->id]]);
        $p=\App\Models\Produccion::sole();$r->write($this->owner,'produccion','delete',['base_version'=>1],$p);
        $trash->purge($this->owner,'produccion',$p->client_uuid,2,$p->codigo);
        $delta=$sync->changes($this->owner,$snapshot['cursor'],100);
        $this->assertSame('remove',$delta['changes'][0]['action']);$this->assertSame(3,$delta['changes'][0]['version']);
        $this->assertSame(404,$sync->applyOperation($this->owner,$device,$op)['status']);
        $op['operation_uuid']=(string)Str::uuid();$this->assertSame(404,$sync->applyOperation($this->owner,$device,$op)['status']);
        $this->assertSame(0,\App\Models\Produccion::withTrashed()->count());
    }

    public function test_trash_http_owner_only_and_purge_requires_current_identity_code_and_version():void {
        $r=app(WorkspaceRecords::class);$a=$r->write($this->owner,'animales','create',['finca_id'=>$this->farm->id,'nombre'=>'Borrado por veterinario','tipo'=>'vaca','sexo'=>'hembra']);
        $r->write($this->vet,'animales','delete',['base_version'=>1],$a);$path='/administracion/papelera/animales/'.$a->client_uuid;
        $login=function($user){\Illuminate\Support\Facades\Auth::forgetGuards();session()->forget(['password_hash_web','password_hash_sanctum','account_version','account_version_user']);$this->actingAs($user);};
        $login($this->vet);$this->get('/administracion/papelera')->assertNotFound();$this->get($path)->assertNotFound();
        $this->postJson($path.'/restaurar',['base_version'=>2,'confirmar'=>1])->assertNotFound();
        $login(User::factory()->create());$this->get($path)->assertNotFound();
        $login($this->owner);$this->get('/administracion/papelera')->assertOk()->assertSee('Borrado por veterinario')->assertSee($this->vet->name);
        $this->getJson('/api/alertas/recientes')->assertOk()->assertJsonFragment(['tipo'=>'papelera']);
        $this->get($path)->assertOk()->assertSee('Restaurar registro')->assertSee('Eliminar definitivamente');
        $input=['base_version'=>2,'confirmar'=>1,'codigo_confirmacion'=>$a->codigo,'current_password'=>'Incorrecta'];
        $this->deleteJson($path,$input)->assertUnprocessable();$this->assertTrue(Animal::withTrashed()->whereKey($a->id)->exists());
        $input['current_password']='password';$input['base_version']=1;$this->deleteJson($path,$input)->assertStatus(409);
        $input['base_version']=2;$this->deleteJson($path,$input)->assertRedirect();$this->assertFalse(Animal::withTrashed()->whereKey($a->id)->exists());
    }
}
