<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Exceptions\WorkspaceVersionConflict;
use App\Models\{Animal,Finca,Potrero,User};
use App\Services\{FarmAccess,WorkspaceRecords};
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Validation\ValidationException;
use Tests\FincasTestCase;

class CollaborativeOperationsTest extends FincasTestCase
{
    use RefreshDatabase;

    private User $owner; private User $other; private User $vet;
    private Finca $farm; private Finca $hidden; private Finca $second;

    protected function setUp(): void
    {
        parent::setUp(); $this->withoutVite();
        $this->owner=User::factory()->create(); $this->other=User::factory()->create();
        $this->vet=new User(['name'=>'Veterinaria ficticia','email'=>'operaciones-vet@example.test','password'=>'Ficticia123!']);
        $this->vet->forceFill(['account_role'=>AccountRole::Veterinarian,'email_verified_at'=>now(),'role_selected_at'=>now()])->save();
        foreach (['farm'=>[$this->owner,'COMPARTIDA'],'hidden'=>[$this->owner,'RESERVADA'],'second'=>[$this->other,'OTRO-PROPIETARIO']] as $field=>[$owner,$code]) {
            $this->$field=Finca::create(['user_id'=>$owner->id,'codigo'=>$code,'nombre'=>$code,'latitud'=>4.5,'longitud'=>-74,'activa'=>true]);
        }
        app(FarmAccess::class)->grant($this->owner,$this->vet,$this->farm->id);
        app(FarmAccess::class)->grant($this->other,$this->vet,$this->second->id);
    }

    private function login(User $actor): void
    {
        Auth::forgetGuards();
        session()->forget(['password_hash_web','password_hash_sanctum','account_version','account_version_user']);
        $this->actingAs($actor,'web');
    }

    private function animal(Finca $farm, string $name): Animal
    {
        return Animal::create(['user_id'=>$farm->user_id,'finca_id'=>$farm->id,'codigo'=>$name,'nombre'=>$name,'tipo'=>'vaca','sexo'=>'hembra','estado'=>'activo']);
    }

    private function animalData(Finca $farm): array
    {
        return ['finca_id'=>$farm->id,'nombre'=>'Animal compartido','tipo'=>'vaca','sexo'=>'hembra','estado'=>'activo'];
    }

    public function test_collaborative_client_gate_keeps_legacy_production_private_and_session_uncached(): void
    {
        config(['offline.workspace.enabled'=>true,'offline.production.enabled'=>true,'offline.workspace.collaborative_client'=>false]);
        $this->login($this->vet);
        $this->getJson('/offline/session')->assertOk()->assertJsonPath('workspace_enabled',false)->assertJsonPath('production_enabled',false);
        config(['offline.workspace.collaborative_client'=>true]);
        $response=$this->getJson('/offline/session')->assertOk()->assertJsonPath('workspace_enabled',true)->assertJsonPath('production_enabled',false)
            ->assertJsonCount(2,'fincas')->assertJsonMissing(['id'=>$this->hidden->id,'nombre'=>$this->hidden->nombre]);
        $this->assertStringContainsString('no-store',$response->headers->get('Cache-Control'));
        app(FarmAccess::class)->revoke($this->owner,$this->farm->id,$this->vet->id,1);
        $this->getJson('/offline/session')->assertOk()->assertJsonCount(1,'fincas')->assertJsonPath('fincas.0.id',$this->second->id);
        $this->login($this->owner);
        $this->getJson('/offline/session')->assertOk()->assertJsonPath('workspace_enabled',true)->assertJsonPath('production_enabled',true);
    }

    public function test_direct_farms_map_and_animals_are_limited_to_each_membership(): void
    {
        $a=$this->animal($this->farm,'VISIBLE-A'); $b=$this->animal($this->second,'VISIBLE-B'); $secret=$this->animal($this->hidden,'ANIMAL-RESERVADO');
        $this->login($this->vet);
        $this->get('/fincas')->assertOk()->assertSee('COMPARTIDA')->assertSee('OTRO-PROPIETARIO')->assertDontSee('RESERVADA')->assertDontSee('Nueva Finca');
        $this->getJson('/api/fincas/mapa')->assertOk()->assertJsonCount(2)->assertJsonMissing(['id'=>$this->hidden->id]);
        $this->get('/fincas/'.$this->farm->id)->assertOk()->assertDontSee('id="btn-toggle-estado"', false)->assertDontSee(route('fincas.edit',$this->farm));
        $this->get('/fincas/'.$this->hidden->id)->assertNotFound();
        $this->get('/fincas/'.$this->farm->id.'/edit')->assertNotFound();
        $before=$this->farm->fresh()->getRawOriginal();
        $this->putJson('/fincas/'.$this->farm->id,['base_version'=>1,'nombre'=>'Manipulada'])->assertNotFound();
        $this->deleteJson('/fincas/'.$this->farm->id,['base_version'=>1])->assertNotFound();
        $this->assertSame($before,$this->farm->fresh()->getRawOriginal());
        $this->get('/animales')->assertOk()->assertSee('VISIBLE-A')->assertSee('VISIBLE-B')->assertDontSee('ANIMAL-RESERVADO');
        $this->get('/animales/'.$a->id)->assertOk();
        $this->get('/animales/'.$secret->id)->assertNotFound();
        $this->getJson('/fincas/'.$this->farm->id.'/animales')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id',$a->id);
        $this->getJson('/fincas/'.$this->hidden->id.'/animales')->assertNotFound();
        $this->login($this->owner);
        $this->get('/animales/'.$b->id)->assertNotFound();
        $this->get('/animales/'.$secret->id)->assertOk();
    }

    public function test_shared_writes_preserve_owner_versions_and_deny_hidden_references(): void
    {
        $records=app(WorkspaceRecords::class);
        $created=$records->write($this->vet,'animales','create',$this->animalData($this->farm));
        $this->assertSame($this->owner->id,$created->user_id);
        $second=$records->write($this->vet,'animales','create',$this->animalData($this->second));
        $this->assertSame($this->other->id,$second->user_id);
        $secret=$this->animal($this->hidden,'MADRE-RESERVADA');
        $journal=DB::table('workspace_sync_changes')->count();
        try {
            $records->write($this->vet,'animales','create',$this->animalData($this->farm)+['madre_id'=>$secret->id]);
            $this->fail('Parentesco de finca no asignada');
        } catch (ModelNotFoundException) { $this->assertSame($journal,DB::table('workspace_sync_changes')->count()); }
        $changed=$records->write($this->owner,'animales','update',$this->animalData($this->farm)+['base_version'=>1],$created);
        try {
            $records->write($this->vet,'animales','update',$this->animalData($this->farm)+['base_version'=>1],$created);
            $this->fail('Sobrescritura silenciosa');
        } catch (WorkspaceVersionConflict) { $this->assertSame(2,$created->fresh()->version); }
        try {
            $records->write($this->vet,'animales','update',$this->animalData($this->second)+['base_version'=>2],$changed);
            $this->fail('Reasignación de propiedad');
        } catch (ValidationException) { $this->assertSame($this->farm->id,$created->fresh()->finca_id); }
        $membership=$this->vet->farmMemberships()->where('finca_id',$this->farm->id)->firstOrFail();
        app(FarmAccess::class)->revoke($this->owner,$this->farm->id,$this->vet->id,$membership->version);
        try {
            $records->write($this->vet,'animales','delete',['base_version'=>2],$created);
            $this->fail('Escritura tras revocación');
        } catch (ModelNotFoundException) { $this->assertNotSoftDeleted($created); }
        $records->write($this->vet,'animales','delete',['base_version'=>1],$second);
        $this->assertSoftDeleted($second);
        $this->assertSame(0,DB::table('workspace_sync_changes')->where('user_id',$this->vet->id)->count());
    }

    public function test_normal_animal_forms_share_the_original_record_and_rollback_denied_writes(): void
    {
        $this->login($this->vet);
        $this->post('/animales',$this->animalData($this->farm))->assertRedirect(route('animales.index'));
        $animal=Animal::sole();
        $this->assertSame($this->owner->id,$animal->user_id);
        $this->get('/animales/'.$animal->id.'/edit')->assertOk()->assertSee('COMPARTIDA')->assertDontSee('RESERVADA');
        $data=$this->animalData($this->farm); $data['nombre']='Corregido por veterinaria';
        $this->put('/animales/'.$animal->id,$data+['base_version'=>1])->assertRedirect(route('animales.show',$animal));
        $this->assertSame('Corregido por veterinaria',$animal->fresh()->nombre);
        $before=$animal->fresh()->getRawOriginal();
        $this->putJson('/animales/'.$animal->id,$this->animalData($this->hidden)+['base_version'=>2])->assertNotFound();
        $this->assertSame($before,$animal->fresh()->getRawOriginal());
        $this->delete('/animales/'.$animal->id,['base_version'=>2])->assertRedirect(route('animales.index'));
        $this->assertSoftDeleted($animal);
    }

    public function test_paddock_reads_forms_and_state_changes_respect_membership(): void
    {
        $records=app(WorkspaceRecords::class);
        $data=['nombre'=>'Potrero compartido','estado'=>'activo','finca_id'=>$this->farm->id,'capacidad_animales'=>3];
        $paddock=$records->write($this->vet,'potreros','create',$data);
        $secret=$records->write($this->owner,'potreros','create',array_replace($data,['nombre'=>'Potrero reservado','finca_id'=>$this->hidden->id]));
        $this->login($this->vet);
        $this->get('/potreros')->assertOk()->assertSee('Potrero compartido')->assertDontSee('Potrero reservado');
        $this->get('/fincas/'.$this->farm->id.'/potreros')->assertOk()->assertSee('Potrero compartido');
        $this->get('/potreros/'.$paddock->id)->assertOk();
        $this->get('/potreros/'.$secret->id)->assertNotFound();
        $this->getJson('/api/fincas/'.$this->farm->id.'/potreros')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id',$paddock->id);
        $this->getJson('/api/fincas/'.$this->hidden->id.'/potreros')->assertNotFound();
        $this->postJson('/potreros/'.$paddock->id.'/cambiar-estado',['estado'=>'en_descanso','base_version'=>1])->assertOk()->assertJsonPath('estado','en_descanso');
        $this->assertSame('en_descanso',$paddock->fresh()->estado);
        $this->assertSame($this->owner->id,$paddock->fresh()->user_id);
        $this->delete('/potreros/'.$paddock->id,['base_version'=>2])->assertRedirect(route('potreros.index'));
        $this->assertSoftDeleted($paddock);
    }

    public function test_shared_movements_and_historical_production_keep_integrity(): void
    {
        $records=app(WorkspaceRecords::class);
        $data=['nombre'=>'Potrero','estado'=>'activo','finca_id'=>$this->farm->id,'capacidad_animales'=>3];
        $first=$records->write($this->vet,'potreros','create',$data);
        $second=$records->write($this->vet,'potreros','create',$data);
        $cow=$records->write($this->vet,'animales','create',$this->animalData($this->farm)+['potrero_id'=>$first->id]);
        $this->assertSame(1,(int)$first->fresh()->animales_actuales);
        $milk=['animal_id'=>$cow->id,'finca_id'=>$this->farm->id,'fecha'=>today()->toDateString(),'sesion'=>'manana','litros'=>'10.25','calidad'=>'normal'];
        $production=$records->write($this->vet,'produccion','create',$milk);
        $this->assertSame($this->owner->id,$production->user_id);
        $records->write($this->vet,'animales','update',$this->animalData($this->farm)+['potrero_id'=>$second->id,'base_version'=>1],$cow);
        $this->assertSame(0,(int)$first->fresh()->animales_actuales);
        $this->assertSame(1,(int)$second->fresh()->animales_actuales);
        // The owner may move an animal to a farm not assigned to this vet.
        $records->write($this->owner,'animales','update',$this->animalData($this->hidden)+['base_version'=>2],$cow);
        $edited=$records->write($this->vet,'produccion','update',array_replace($milk,['litros'=>'12.50','base_version'=>1]),$production);
        $this->assertSame('12.50',$edited->litros);
        $this->assertSame($this->farm->id,$edited->finca_id);
        $this->assertSame($cow->id,$edited->animal_id);
        $before=$edited->fresh()->getRawOriginal();
        try {
            $records->write($this->vet,'produccion','update',array_replace($milk,['fecha'=>today()->subDay()->toDateString(),'base_version'=>2]),$edited);
            $this->fail('Se cambió la fecha del historial trasladado');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fecha',$e->errors());
            $this->assertSame($before,$edited->fresh()->getRawOriginal());
        }
        $this->expectException(ModelNotFoundException::class);
        $records->find($this->vet,'animales',$cow->id);
    }

    public function test_inconsistent_paddock_reference_does_not_expose_unassigned_farm_data(): void
    {
        $secret=app(WorkspaceRecords::class)->write($this->owner,'potreros','create',[
            'nombre'=>'POTRERO-PRIVADO-OCULTO','finca_id'=>$this->hidden->id,'estado'=>'activo']);
        $cow=$this->animal($this->farm,'ANIMAL-AUTORIZADO');
        // Simulate inconsistent legacy data without an application write or journal.
        DB::table('animales')->where('id',$cow->id)->update(['potrero_id'=>$secret->id]);
        $this->login($this->vet);
        $this->get('/animales')->assertOk()->assertSee('ANIMAL-AUTORIZADO')->assertDontSee('POTRERO-PRIVADO-OCULTO');
        $this->get('/animales/'.$cow->id)->assertOk()->assertSee('ANIMAL-AUTORIZADO')->assertDontSee('POTRERO-PRIVADO-OCULTO');
    }

    public function test_production_native_forms_and_historical_views_preserve_access_and_privacy(): void
    {
        $records=app(WorkspaceRecords::class);
        $cow=$this->animal($this->farm,'LECHERA-COMPARTIDA');
        $secret=$this->animal($this->hidden,'LECHERA-PRIVADA');
        $milk=['animal_id'=>$cow->id,'finca_id'=>$this->farm->id,'fecha'=>today()->toDateString(),'sesion'=>'manana','litros'=>'10.25'];
        $hidden=$records->write($this->owner,'produccion','create',array_replace($milk,['animal_id'=>$secret->id,'finca_id'=>$this->hidden->id,'observaciones'=>'PRODUCCION-RESERVADA']));
        $this->login($this->vet);
        $this->get('/produccion/create')->assertOk()->assertSee('LECHERA-COMPARTIDA')->assertDontSee('LECHERA-PRIVADA');
        $this->post('/produccion',$milk)->assertRedirect(route('produccion.index'));
        $record=\App\Models\Produccion::where('animal_id',$cow->id)->sole();
        $this->assertSame($this->owner->id,$record->user_id);
        $this->get('/produccion')->assertOk()->assertSee('LECHERA-COMPARTIDA')->assertDontSee('PRODUCCION-RESERVADA');
        $this->get('/produccion/'.$hidden->id)->assertNotFound();
        $this->getJson('/api/produccion/chart')->assertOk();
        $move=$this->animalData($this->hidden); $move['nombre']='NOMBRE-PRIVADO-TRASLADO';
        $records->write($this->owner,'animales','update',$move+['base_version'=>1],$cow);
        $this->get('/produccion')->assertOk()->assertSee('Animal fuera de tus fincas asignadas')->assertDontSee('NOMBRE-PRIVADO-TRASLADO');
        $this->get('/produccion/'.$record->id)->assertOk()->assertSee('Conservas el historial')->assertDontSee('NOMBRE-PRIVADO-TRASLADO')->assertDontSee('Ver ficha del animal');
        $this->get('/produccion/'.$record->id.'/edit')->assertOk()->assertSee('Animal fuera de tus fincas asignadas')->assertDontSee('NOMBRE-PRIVADO-TRASLADO');
        $this->put('/produccion/'.$record->id,array_replace($milk,['litros'=>'13.00','base_version'=>1]))->assertRedirect(route('produccion.show',$record));
        $this->assertSame('13.00',$record->fresh()->litros);
        $this->assertSame($this->farm->id,$record->fresh()->finca_id);
        $this->assertSame($cow->id,$record->fresh()->animal_id);
        $before=$record->fresh()->getRawOriginal();
        $this->put('/produccion/'.$record->id,array_replace($milk,['fecha'=>today()->subDay()->toDateString(),'base_version'=>2]))->assertSessionHasErrors('fecha');
        $this->assertSame($before,$record->fresh()->getRawOriginal());
        $this->delete('/produccion/'.$record->id,['base_version'=>2])->assertRedirect(route('produccion.index'));
        $this->assertSoftDeleted($record);
    }

    public function test_health_sharing_preserves_history_and_financial_guards_without_private_search_leaks(): void
    {
        $records=app(WorkspaceRecords::class);
        $cow=$this->animal($this->farm,'SANIDAD-COMPARTIDA');
        $secret=$this->animal($this->hidden,'SANIDAD-PRIVADA');
        $data=['animal_id'=>$cow->id,'finca_id'=>$this->farm->id,'tipo'=>'vacunacion','nombre_producto'=>'VACUNA-COMPARTIDA',
            'fecha_aplicacion'=>today()->toDateString(),'estado'=>'completado','costo'=>'12.50'];
        $private=$records->write($this->owner,'salud','create',array_replace($data,['animal_id'=>$secret->id,'finca_id'=>$this->hidden->id,'nombre_producto'=>'VACUNA-RESERVADA']));
        $this->login($this->vet);
        $this->get('/salud/create')->assertOk()->assertSee('SANIDAD-COMPARTIDA')->assertDontSee('SANIDAD-PRIVADA');
        $this->post('/salud',$data)->assertRedirect(route('salud.index'));
        $record=\App\Models\Salud::where('animal_id',$cow->id)->sole();
        $this->assertSame($this->owner->id,$record->user_id);
        $this->get('/salud/preventivo')->assertOk()->assertSee('VACUNA-COMPARTIDA')->assertDontSee('VACUNA-RESERVADA');
        $this->get('/salud/'.$private->id)->assertNotFound();
        $deletable=$records->write($this->vet,'salud','create',$data);
        \App\Models\Egreso::create(['codigo'=>'COL-EGRESO','user_id'=>$this->owner->id,'finca_id'=>$this->farm->id,'animal_id'=>$cow->id,
            'salud_id'=>$record->id,'categoria'=>'salud_animal','fecha'=>today(),'monto'=>'12.50']);
        $this->assertSame(2,$record->fresh()->version);
        $move=$this->animalData($this->hidden); $move['nombre']='NOMBRE-PRIVADO-SALUD';
        $records->write($this->owner,'animales','update',$move+['base_version'=>1],$cow);
        $this->get('/salud/'.$record->id)->assertOk()->assertSee('Animal fuera de tus fincas asignadas')->assertDontSee('NOMBRE-PRIVADO-SALUD')->assertDontSee('Ver ficha del animal');
        $this->get('/salud/'.$record->id.'/edit')->assertOk()->assertSee('Animal fuera de tus fincas asignadas')->assertDontSee('NOMBRE-PRIVADO-SALUD');
        $this->assertSame(0,$this->get('/salud/preventivo?buscar=NOMBRE-PRIVADO-SALUD')->assertOk()->viewData('registros')->total());
        $this->put('/salud/'.$record->id,$data+['observaciones'=>'Corrección veterinaria','base_version'=>2])->assertRedirect(route('salud.show',$record));
        $this->assertSame('Corrección veterinaria',$record->fresh()->observaciones);
        $before=$record->fresh()->getRawOriginal();
        $this->put('/salud/'.$record->id,array_replace($data,['costo'=>'99.99','base_version'=>3]))->assertSessionHasErrors('costo');
        $this->delete('/salud/'.$record->id,['base_version'=>3])->assertSessionHasErrors('egreso');
        $this->assertSame($before,$record->fresh()->getRawOriginal());
        $this->delete('/salud/'.$deletable->id,['base_version'=>1])->assertRedirect(route('salud.index'));
        $this->assertSoftDeleted($deletable);
        $this->assertDatabaseCount('egresos',1);
    }

    private function financialKeys(): array
    {
        return ['operation_uuid'=>(string)\Illuminate\Support\Str::uuid(),'record_uuid'=>(string)\Illuminate\Support\Str::uuid(),'device_uuid'=>(string)\Illuminate\Support\Str::uuid()];
    }

    public function test_shared_financial_forms_replay_sale_and_reversal_once_and_isolate_accounts(): void
    {
        $cow=$this->animal($this->farm,'VENTA-COMPARTIDA');
        $secret=$this->animal($this->hidden,'VENTA-RESERVADA');
        app(WorkspaceRecords::class)->write($this->owner,'ingresos','create',['finca_id'=>$this->hidden->id,'tipo'=>'otro','monto'=>'999.99','fecha'=>today()->toDateString(),'descripcion'=>'INGRESO-PRIVADO']);
        $this->login($this->vet);
        $this->get('/finanzas')->assertOk()->assertDontSee('INGRESO-PRIVADO')->assertDontSee('RESERVADA');
        $this->get('/finanzas/ingresos/nuevo')->assertOk()->assertSee('VENTA-COMPARTIDA')->assertDontSee('VENTA-RESERVADA');
        $payload=$this->financialKeys()+['finca_id'=>$this->farm->id,'animal_id'=>$cow->id,'animal_base_version'=>1,'tipo'=>'venta_animal','monto'=>'123.45','fecha'=>today()->toDateString()];
        $first=$this->postJson('/finanzas/ingresos',$payload)->assertOk()->assertJsonPath('status',201)->json();
        $this->postJson('/finanzas/ingresos',$payload)->assertExactJson($first);
        $sale=\App\Models\Ingreso::where('animal_id',$cow->id)->sole();
        $this->assertSame($this->owner->id,$sale->user_id);
        $this->assertSame('vendido',$cow->fresh()->estado);
        $this->assertSame(2,$cow->fresh()->version);
        $this->get('/finanzas/ingresos/'.$sale->id)->assertOk()->assertSee($sale->codigo);
        $foreign=$payload;$foreign['operation_uuid']=(string)\Illuminate\Support\Str::uuid();$foreign['record_uuid']=(string)\Illuminate\Support\Str::uuid();$foreign['animal_id']=$secret->id;
        $this->postJson('/finanzas/ingresos',$foreign)->assertNotFound();
        $this->assertSame('activo',$secret->fresh()->estado);
        $delete=$this->financialKeys()+['base_version'=>1];
        $reversed=$this->deleteJson('/finanzas/ingresos/'.$sale->id,$delete)->assertOk()->assertJsonPath('status',200)->json();
        $this->deleteJson('/finanzas/ingresos/'.$sale->id,$delete)->assertExactJson($reversed);
        $this->assertSame('activo',$cow->fresh()->estado);
        $this->assertSame(3,$cow->fresh()->version);
        $this->assertSoftDeleted($sale);
        $this->assertSame(2,DB::table('workspace_sync_receipts')->where('user_id',$this->vet->id)->count());
        $this->assertSame(0,DB::table('workspace_sync_receipts')->where('user_id',$this->owner->id)->count());
    }

    public function test_shared_receipt_and_financial_effects_are_reauthorized_after_moves_and_revocation(): void
    {
        $cow=$this->animal($this->farm,'VENTA-HISTORICA');
        $this->login($this->vet);
        $payload=$this->financialKeys()+['finca_id'=>$this->farm->id,'animal_id'=>$cow->id,'animal_base_version'=>1,'tipo'=>'venta_animal','monto'=>'50.25','fecha'=>today()->toDateString()];
        $this->postJson('/finanzas/ingresos',$payload)->assertOk()->assertJsonPath('status',201);
        $sale=\App\Models\Ingreso::sole();
        $move=$this->animalData($this->hidden);$move['nombre']='NOMBRE-VENTA-PRIVADO';$move['estado']='vendido';
        app(WorkspaceRecords::class)->write($this->owner,'animales','update',$move+['base_version'=>2],$cow);
        $this->get('/finanzas/ingresos/'.$sale->id)->assertOk()->assertDontSee('NOMBRE-VENTA-PRIVADO')->assertSee('referencia histórica');
        $before=$cow->fresh()->getRawOriginal();
        $this->deleteJson('/finanzas/ingresos/'.$sale->id,$this->financialKeys()+['base_version'=>1])->assertNotFound();
        $this->assertSame($before,$cow->fresh()->getRawOriginal());
        $this->assertNotSoftDeleted($sale);
        $membership=$this->vet->farmMemberships()->where('finca_id',$this->farm->id)->firstOrFail();
        app(FarmAccess::class)->revoke($this->owner,$this->farm->id,$this->vet->id,$membership->version);
        $op=['operation_uuid'=>$payload['operation_uuid'],'record_uuid'=>$payload['record_uuid'],'module'=>'ingresos','type'=>'create',
            'data'=>['finca_uuid'=>$this->farm->client_uuid,'animal_uuid'=>$cow->client_uuid,'salud_uuid'=>null,'animal_base_version'=>1,'tipo'=>'venta_animal','monto'=>'50.25','fecha'=>$payload['fecha']]];
        $this->postJson('/api/offline/v1/workspace/operations',['account_id'=>$this->vet->id,'device_uuid'=>$payload['device_uuid'],'operation'=>$op])->assertOk()->assertJsonPath('status',404)->assertJsonPath('error','record_unavailable');
        $this->get('/finanzas/ingresos/'.$sale->id)->assertNotFound();
        $this->assertSame(1,\App\Models\Ingreso::count());
    }

    public function test_authorization_rechecks_the_locked_record_after_a_concurrent_move(): void
    {
        $cow=$this->animal($this->farm,'CAMBIO-ENTRE-LECTURAS');$moved=false;
        DB::listen(function($query)use(&$moved,$cow){
            if(!$moved&&str_starts_with(strtolower($query->sql),'select')&&str_contains($query->sql,'authorized_farm')&&str_contains($query->sql,'animales')){
                $moved=true;
                DB::table('animales')->where('id',$cow->id)->update(['finca_id'=>$this->hidden->id]);
            }
        });
        try {app(WorkspaceRecords::class)->find($this->vet,'animales',$cow->id);$this->fail('Se autorizó una ubicación anterior');}
        catch(ModelNotFoundException){$this->assertTrue($moved);$this->assertSame($this->hidden->id,$cow->fresh()->finca_id);}
    }

    public function test_global_search_authorizes_every_module_and_does_not_infer_private_animal_names(): void
    {
        $records=app(WorkspaceRecords::class);
        $this->farm->nombre='BUSQ-FINCA';$this->farm->save();
        $this->hidden->nombre='BUSQ-PRIVADA';$this->hidden->save();
        $cow=$this->animal($this->farm,'BUSQ-ANIMAL');$secret=$this->animal($this->hidden,'BUSQ-SECRETO');
        $records->write($this->owner,'potreros','create',['finca_id'=>$this->farm->id,'nombre'=>'BUSQ-POTRERO','estado'=>'activo']);
        $refs=['finca_id'=>$this->farm->id,'animal_id'=>$cow->id];
        $records->write($this->owner,'produccion','create',$refs+['fecha'=>today()->toDateString(),'litros'=>'10.25']);
        $records->write($this->owner,'salud','create',$refs+['tipo'=>'vacunacion','nombre_producto'=>'BUSQ-VACUNA','fecha_aplicacion'=>today()->toDateString(),'estado'=>'completado']);
        $records->write($this->owner,'ingresos','create',$refs+['tipo'=>'otro','monto'=>'12.50','fecha'=>today()->toDateString(),'descripcion'=>'BUSQ-INGRESO']);
        $records->write($this->owner,'egresos','create',$refs+['categoria'=>'otro','monto'=>'1.25','fecha'=>today()->toDateString(),'descripcion'=>'BUSQ-EGRESO']);
        $records->write($this->owner,'actividades','create',$refs+['titulo'=>'BUSQ-ACTIVIDAD','categoria'=>'personalizada','fecha'=>today()->toDateString(),'estado'=>'pendiente','repeticion'=>'ninguna','zona_horaria'=>'America/Bogota','recordatorio_minutos'=>0]);
        $records->write($this->owner,'reproduccion','create',$refs+['tipo'=>'celo','fecha'=>today()->toDateString(),'dias_gestacion'=>283,'observaciones'=>'BUSQ-REPRODUCCION']);
        $this->login($this->vet);
        $result=$this->getJson('/api/buscar?q=BUSQ')->assertOk()->json();
        $this->assertEqualsCanonicalizing(['fincas','animales','potreros','produccion','salud','ingresos','egresos','actividades','reproduccion'],array_values(array_unique(array_column($result['records'],'module'))));
        $this->assertStringNotContainsString('BUSQ-SECRETO',json_encode($result));
        $this->assertStringNotContainsString('BUSQ-PRIVADA',json_encode($result));
        $move=$this->animalData($this->hidden);$move['nombre']='BUSQ-NOMBRE-MOVIDO';
        $records->write($this->owner,'animales','update',$move+['base_version'=>1],$cow);
        $this->getJson('/api/buscar?q=NOMBRE-MOVIDO')->assertOk()->assertJsonPath('total',0);
        $this->getJson('/api/buscar?q=BUSQ&farm='.$this->hidden->client_uuid)->assertOk()->assertJsonPath('total',0);
        $history=$this->getJson('/api/buscar?q=BUSQ-FINCA')->assertOk()->json();
        $this->assertNotEmpty($history['records']);
        $this->assertStringNotContainsString('BUSQ-NOMBRE-MOVIDO',json_encode($history));
        $membership=$this->vet->farmMemberships()->where('finca_id',$this->farm->id)->firstOrFail();
        app(FarmAccess::class)->revoke($this->owner,$this->farm->id,$this->vet->id,$membership->version);
        $this->getJson('/api/buscar?q=BUSQ')->assertOk()->assertJsonPath('total',0);
    }

    private function sharedSnapshot(bool $chunks=false): array
    {
        $base='/api/offline/v1/workspace';
        $first=$this->postJson($base.'/snapshots',$chunks?['format'=>'catalog-chunks-v1']:[])->assertOk()->json();$last=$first;
        while(!$last['complete'])$last=$this->getJson($base.'/snapshots/'.$first['snapshot_uuid'].'?page='.$last['next_page'])->assertOk()->json();
        return $last+['first_snapshot_uuid'=>$first['snapshot_uuid']];
    }

    public function test_shared_snapshot_reauthorizes_chunks_and_hides_private_parent_attributes(): void
    {
        $cow=$this->animal($this->farm,'SNAPSHOT-COMPARTIDO');$secret=$this->animal($this->hidden,'SNAPSHOT-PRIVADO');
        $cow->forceFill(['madre_id'=>$secret->id])->save();
        $this->login($this->vet);$this->withHeader('X-Bovi-Workspace-Schema','6');
        $snapshot=$this->sharedSnapshot();$rows=collect($snapshot['records']);
        $this->assertCount(2,$rows->where('module','fincas'));
        $visible=$rows->firstWhere('record_uuid',$cow->client_uuid);
        $this->assertNull($visible['madre_uuid']);
        $this->assertStringNotContainsString('SNAPSHOT-PRIVADO',json_encode($snapshot));
        $this->assertFalse($rows->contains('record_uuid',$secret->client_uuid));
        $chunk=$this->sharedSnapshot(true);
        $membership=\App\Models\FarmMembership::where('finca_id',$this->farm->id)->where('user_id',$this->vet->id)->sole();
        app(FarmAccess::class)->revoke($this->owner,$this->farm->id,$this->vet->id,$membership->version);
        foreach([$snapshot,$chunk] as $copy)$this->getJson('/api/offline/v1/workspace/snapshots/'.$copy['first_snapshot_uuid'].'?page=1')->assertStatus(409)->assertDontSee('SNAPSHOT-COMPARTIDO');
        $this->login($this->other);
        $this->getJson('/api/offline/v1/workspace/snapshots/'.$snapshot['first_snapshot_uuid'].'?page=1')->assertNotFound();
    }

    public function test_vector_cursor_delivers_both_owners_without_private_diary_entries_and_revokes_without_mutations(): void
    {
        $a=$this->animal($this->farm,'VECTOR-A');$b=$this->animal($this->second,'VECTOR-B');$private=$this->animal($this->hidden,'VECTOR-PRIVADO');
        $this->login($this->vet);$snapshot=$this->sharedSnapshot();$records=app(WorkspaceRecords::class);
        foreach([[$this->owner,$a,$this->farm],[$this->other,$b,$this->second],[$this->owner,$private,$this->hidden]] as [$owner,$animal,$farm])
            $records->write($owner,'animales','update',$this->animalData($farm)+['base_version'=>1],$animal);
        $url='/api/offline/v1/workspace/changes?cursor=';
        $delta=$this->getJson($url.urlencode($snapshot['cursor']))->assertOk()->json();
        $this->assertEqualsCanonicalizing([$a->client_uuid,$b->client_uuid],array_column(array_column($delta['changes'],'record'),'record_uuid'));
        $this->assertStringNotContainsString($private->client_uuid,json_encode($delta));
        $this->getJson($url.urlencode($delta['cursor']))->assertOk()->assertJsonCount(0,'changes')->assertJsonPath('has_more',false);
        $records->write($this->other,'animales','delete',['base_version'=>2],$b->fresh());
        $deleted=$this->getJson($url.urlencode($delta['cursor']))->assertOk()->json();
        $this->assertNotContains($b->client_uuid,$deleted['valid']['animales']);
        $membership=\App\Models\FarmMembership::where('finca_id',$this->farm->id)->where('user_id',$this->vet->id)->sole();
        app(FarmAccess::class)->revoke($this->owner,$this->farm->id,$this->vet->id,$membership->version);
        $reset=$this->getJson($url.urlencode($deleted['cursor']))->assertOk()->assertJsonPath('reset_required',true)->json();
        $this->assertNotContains($a->client_uuid,$reset['valid']['animales']);
        $this->assertSame([$this->second->client_uuid],$reset['access']['farms']);
        app(FarmAccess::class)->grant($this->owner,$this->vet,$this->farm->id);
        $this->getJson($url.urlencode($deleted['cursor']))->assertOk()->assertJsonPath('reset_required',true);
        $this->login($this->other);$this->getJson($url.urlencode($deleted['cursor']))->assertNotFound();
    }

    public function test_vector_pages_advance_independently_and_snapshot_rejects_a_newly_hidden_animal(): void
    {
        $a=$this->animal($this->farm,'PAGINA-A');$b=$this->animal($this->second,'PAGINA-B');
        $this->login($this->vet);$snapshot=$this->sharedSnapshot();
        app(WorkspaceRecords::class)->write($this->other,'animales','update',$this->animalData($this->second)+['base_version'=>1],$b);
        app(\App\Services\WorkspaceJournal::class)->transaction($this->owner->id,function($head)use($a){
            $rows=[];for($i=1;$i<=201;$i++)$rows[]=['user_id'=>$this->owner->id,'sequence'=>$head+$i,'module'=>'animales','record_uuid'=>$a->client_uuid,'payload'=>'{}','created_at'=>now()];
            DB::table('workspace_sync_changes')->insert($rows);
            DB::table('workspace_sync_heads')->where('user_id',$this->owner->id)->update(['sequence'=>$head+201]);
        });
        $url='/api/offline/v1/workspace/changes?cursor=';
        $first=$this->getJson($url.urlencode($snapshot['cursor']))->assertOk()->assertJsonPath('has_more',true)->json();
        $second=$this->getJson($url.urlencode($first['cursor']))->assertOk()->assertJsonPath('has_more',false)->json();
        $this->assertContains($b->client_uuid,array_column(array_column($second['changes'],'record'),'record_uuid'));
        $this->getJson($url.urlencode($second['cursor']))->assertOk()->assertJsonCount(0,'changes');
        app(WorkspaceRecords::class)->write($this->owner,'animales','update',$this->animalData($this->hidden)+['base_version'=>1],$a);
        $this->getJson('/api/offline/v1/workspace/snapshots/'.$snapshot['first_snapshot_uuid'].'?page=1')->assertStatus(409);
    }

    public function test_shared_download_rechecks_a_mid_page_revocation_and_a_new_module_contract(): void
    {
        $this->login($this->vet);$snapshot=$this->sharedSnapshot();
        $this->withHeader('X-Bovi-Workspace-Schema','6');
        $this->getJson('/api/offline/v1/workspace/changes?cursor='.urlencode($snapshot['cursor']))->assertOk()->assertJsonPath('reset_required',true);
        $changed=false;
        DB::listen(function($q)use(&$changed){
            if(!$changed&&str_contains(strtolower($q->sql),'select count(*) as aggregate')&&str_contains($q->sql,'fincas')){
                $changed=true;
                $member=\App\Models\FarmMembership::where('user_id',$this->vet->id)->where('finca_id',$this->farm->id)->sole();
                app(FarmAccess::class)->revoke($this->owner,$this->farm->id,$this->vet->id,$member->version);
            }
        });
        $this->getJson('/api/offline/v1/workspace/snapshots/'.$snapshot['first_snapshot_uuid'].'?page=1')->assertStatus(409);
        $this->assertTrue($changed);
    }

    public function test_six_reports_authorize_filters_and_project_all_historical_sections(): void
    {
        $records=app(WorkspaceRecords::class);$cow=$this->animal($this->farm,'REPORTE-VISIBLE');$secret=$this->animal($this->hidden,'REPORTE-PRIVADO');
        foreach([[$cow,$this->farm],[$secret,$this->hidden]] as [$animal,$farm]){
            $records->write($this->owner,'ingresos','create',['finca_id'=>$farm->id,'tipo'=>'otro','monto'=>'123.45','fecha'=>today()->toDateString(),'descripcion'=>$animal->nombre]);
            $records->write($this->owner,'salud','create',['finca_id'=>$farm->id,'animal_id'=>$animal->id,
                'tipo'=>'vacunacion','nombre_producto'=>'Vacuna reporte','fecha_aplicacion'=>today()->toDateString(),
                'proxima_aplicacion'=>today()->addDays(2)->toDateString(),'estado'=>'completado','dias_carencia'=>4]);
        }
        $moved=$this->animal($this->farm,'REPORTE-HISTORICO');
        $records->write($this->owner,'salud','create',['finca_id'=>$this->farm->id,'animal_id'=>$moved->id,'tipo'=>'tratamiento',
            'nombre_producto'=>'Tratamiento histórico','fecha_aplicacion'=>today()->toDateString(),'proxima_aplicacion'=>today()->addDay()->toDateString(),
            'estado'=>'en_tratamiento','dias_carencia'=>4]);
        $records->write($this->owner,'animales','update',array_replace($this->animalData($this->hidden),['nombre'=>'ATRIBUTO-PRIVADO','base_version'=>1]),$moved);
        $this->login($this->vet);
        $this->get('/reportes')->assertOk()->assertSee('REPORTE-VISIBLE')->assertDontSee('REPORTE-PRIVADO')->assertDontSee('ATRIBUTO-PRIVADO');
        $captured=[];
        $pdf=\Mockery::mock(\Barryvdh\DomPDF\PDF::class);$pdf->shouldReceive('setPaper','setOptions')->andReturnSelf();
        $pdf->shouldReceive('stream')->andReturnUsing(fn()=>response('PDF comprobado'));
        \Barryvdh\DomPDF\Facade\Pdf::shouldReceive('loadView')->andReturnUsing(function($view,$data)use(&$captured,$pdf){
            $html=view($view,$data)->render();
            $this->assertStringNotContainsString('REPORTE-PRIVADO',$html);
            $this->assertStringNotContainsString('ATRIBUTO-PRIVADO',$html);
            $captured[$view]=$data;
            return $pdf;
        });
        foreach(['inventario','salud','vacunacion','tratamientos','historial','financiero'] as $kind){
            $this->get('/reportes/preview/'.$kind.'?periodo=todos&animal_id='.$cow->id)->assertOk();
            $this->get('/reportes/preview/'.$kind.'?finca_id='.$this->hidden->id.'&animal_id='.$cow->id)->assertNotFound();
        }
        $this->assertSame(1,$captured['reportes.pdf.inventario']['totalAnimales']);
        $this->assertSame('123.45',$captured['reportes.pdf.financiero']['totalIngresos']);
        $this->assertCount(1,$captured['reportes.pdf.financiero']['ingresos']);
        foreach(['registros','enCarencia','alertasProximas','registrosTratamientos'] as $key)
            foreach($captured['reportes.pdf.salud'][$key] as $row)if($row->animal_id===$moved->id)$this->assertTrue($row->animal->historical_reference);
        $this->get('/reportes/preview/historial?periodo=todos&animal_id='.$moved->id)->assertNotFound();
        $this->get('/reportes/preview/historial?periodo=todos&animal_id='.$secret->id)->assertNotFound();
    }

    public function test_dashboard_and_alerts_follow_assignments_and_hide_moved_animal_attributes(): void
    {
        $records=app(WorkspaceRecords::class);$cows=[];
        foreach([$this->farm,$this->farm,$this->second,$this->hidden] as $i=>$farm){
            $cow=$this->animal($farm,'INDICADOR-'.$i);$cows[]=$cow;
            $records->write($farm->user_id===$this->owner->id?$this->owner:$this->other,'salud','create',[
                'finca_id'=>$farm->id,'animal_id'=>$cow->id,'tipo'=>'tratamiento','nombre_producto'=>'Tratamiento indicador',
                'fecha_aplicacion'=>today()->toDateString(),'proxima_aplicacion'=>today()->addDay()->toDateString(),'estado'=>'en_tratamiento']);
        }
        $this->login($this->vet);
        $filters=\App\Services\DashboardFilters::from(request());
        $summary=app(\App\Services\DashboardInsights::class)->forUser($this->vet,$filters);
        $this->assertSame(2,$summary['summary']['counts']['fincas']);
        $this->assertSame(3,$summary['summary']['counts']['animales']);
        $this->assertSame(3,$summary['summary']['sanitary']['en_tratamiento']);
        $this->get('/dashboard?finca_id='.$this->farm->id)->assertOk();
        $this->get('/dashboard?finca_id='.$this->hidden->id)->assertNotFound();
        $this->getJson('/api/alertas/recientes')->assertOk()->assertDontSee('INDICADOR-3');
        foreach(array_slice($cows,0,2) as $cow)$records->write($this->owner,'animales','update',$this->animalData($this->hidden)+['base_version'=>1],$cow);
        $summary=app(\App\Services\DashboardInsights::class)->forUser($this->vet,$filters);
        $this->assertSame(1,$summary['summary']['counts']['animales']);
        $this->assertSame(3,$summary['summary']['sanitary']['en_tratamiento']);
        $this->get('/alertas')->assertOk()->assertSee('Animal fuera de tus fincas asignadas')->assertDontSee('INDICADOR-3');
        $membership=\App\Models\FarmMembership::where('finca_id',$this->farm->id)->where('user_id',$this->vet->id)->sole();
        app(FarmAccess::class)->revoke($this->owner,$this->farm->id,$this->vet->id,$membership->version);
        $summary=app(\App\Services\DashboardInsights::class)->forUser($this->vet,$filters);
        $this->assertSame(1,$summary['summary']['counts']['fincas']);
        $this->assertSame(1,$summary['summary']['sanitary']['en_tratamiento']);
        $this->getJson('/api/alertas/recientes')->assertOk()->assertDontSee('COMPARTIDA');
    }

    public function test_shared_calendar_keeps_original_references_without_exposing_moved_parents(): void
    {
        $records=app(WorkspaceRecords::class);$cow=$this->animal($this->farm,'AGENDA-COMPARTIDA');
        $paddock=$records->write($this->owner,'potreros','create',['finca_id'=>$this->farm->id,'nombre'=>'Potrero agenda','estado'=>'activo']);
        $data=['finca_id'=>$this->farm->id,'animal_id'=>$cow->id,'potrero_id'=>$paddock->id,'titulo'=>'Agenda compartida','categoria'=>'personalizada','fecha'=>today()->toDateString(),'estado'=>'pendiente','repeticion'=>'ninguna','zona_horaria'=>'America/Bogota','recordatorio_minutos'=>0];
        $private=$records->write($this->owner,'actividades','create',array_replace($data,['finca_id'=>$this->hidden->id,'animal_id'=>null,'potrero_id'=>null,'titulo'=>'AGENDA-PRIVADA']));
        $this->login($this->vet);
        $this->post('/calendario',$data)->assertRedirect();
        $activity=\App\Models\Actividad::where('finca_id',$this->farm->id)->sole();
        $this->assertSame($this->owner->id,$activity->user_id);
        $this->get('/calendario')->assertOk()->assertSee('Agenda compartida')->assertDontSee('AGENDA-PRIVADA');
        $this->get('/calendario/'.$private->id)->assertNotFound();
        $move=$this->animalData($this->hidden);$move['nombre']='ANIMAL-AGENDA-PRIVADO';
        $records->write($this->owner,'animales','update',$move+['base_version'=>1],$cow);
        $records->write($this->owner,'potreros','update',['finca_id'=>$this->hidden->id,'nombre'=>'POTRERO-AGENDA-PRIVADO','estado'=>'activo','base_version'=>$paddock->fresh()->version],$paddock);
        $this->get('/calendario/'.$activity->id.'/edit')->assertOk()->assertSee('Animal fuera de tus fincas asignadas')->assertSee('Potrero fuera de tus fincas asignadas')->assertDontSee('ANIMAL-AGENDA-PRIVADO')->assertDontSee('POTRERO-AGENDA-PRIVADO');
        $this->put('/calendario/'.$activity->id,array_replace($data,['titulo'=>'Agenda corregida','base_version'=>1]))->assertRedirect();
        $this->assertSame($cow->id,$activity->fresh()->animal_id);
        $this->assertSame($paddock->id,$activity->fresh()->potrero_id);
        $this->assertSame($this->farm->id,$activity->fresh()->finca_id);
        $this->delete('/calendario/'.$activity->id,['base_version'=>2])->assertRedirect('/calendario');
        $this->assertSoftDeleted($activity);
    }

    public function test_shared_reproduction_keeps_historical_events_without_private_female_attributes(): void
    {
        $records=app(WorkspaceRecords::class);$cow=$this->animal($this->farm,'REPRO-COMPARTIDA');$secret=$this->animal($this->hidden,'REPRO-PRIVADA');
        $data=['finca_id'=>$this->farm->id,'animal_id'=>$cow->id,'tipo'=>'celo','fecha'=>today()->toDateString(),'dias_gestacion'=>283];
        $private=$records->write($this->owner,'reproduccion','create',array_replace($data,['finca_id'=>$this->hidden->id,'animal_id'=>$secret->id]));
        $this->login($this->vet);
        $this->get('/reproduccion/create')->assertOk()->assertSee('REPRO-COMPARTIDA')->assertDontSee('REPRO-PRIVADA');
        $this->post('/reproduccion',$data)->assertRedirect();
        $record=\App\Models\Reproduccion::where('animal_id',$cow->id)->sole();
        $this->get('/reproduccion/'.$private->id)->assertNotFound();
        $model=$this->get('/reproduccion')->assertOk()->viewData('model');
        $this->assertCount(1,$model['reproduccion']);
        $this->assertSame($cow->client_uuid,$model['reproduccion'][0]['animal_uuid']);
        $move=$this->animalData($this->hidden);$move['nombre']='HEMBRA-REPRO-PRIVADA';
        $records->write($this->owner,'animales','update',$move+['base_version'=>1],$cow);
        $response=$this->get('/reproduccion')->assertOk()->assertDontSee('HEMBRA-REPRO-PRIVADA');
        $model=$response->viewData('model');
        $reference=collect($model['animales'])->firstWhere('record_uuid',$cow->client_uuid);
        $this->assertTrue($reference['historical_reference']);
        $this->assertArrayNotHasKey('sexo',$reference);
        $this->assertArrayNotHasKey('estado',$reference);
        $this->get('/reproduccion/'.$record->id.'/edit')->assertOk()->assertSee('Referencia histórica fuera de tus fincas asignadas')->assertDontSee('HEMBRA-REPRO-PRIVADA');
        $this->put('/reproduccion/'.$record->id,$data+['observaciones'=>'Corrección histórica','base_version'=>1])->assertRedirect();
        $this->assertSame($cow->id,$record->fresh()->animal_id);
        $this->assertSame('Corrección histórica',$record->fresh()->observaciones);
        $this->get('/animales/'.$cow->id.'/reproduccion')->assertNotFound();
        $this->get('/reportes/reproduccion')->assertOk()->assertDontSee('HEMBRA-REPRO-PRIVADA');
    }
}
