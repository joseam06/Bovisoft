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
}
