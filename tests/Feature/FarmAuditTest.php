<?php
namespace Tests\Feature;
use App\Models\{User,Finca,Animal,FarmAuditEvent};
use App\Services\{FarmAccess,WorkspaceRecords,WorkspaceSync,AuditContext};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Support\Str;
use Tests\FincasTestCase;
class FarmAuditTest extends FincasTestCase {
    use RefreshDatabase;
    private function login(User $user):void {Auth::forgetGuards();session()->forget(['password_hash_web','password_hash_sanctum','account_version','account_version_user']);$this->actingAs($user);}
    public function test_actor_receipt_reversal_versions_and_owner_isolation():void {
        $this->withoutVite();$owner=User::factory()->create();$other=User::factory()->create();$vet=User::factory()->make();$vet->forceFill(['account_role'=>'veterinario'])->save();
        $farm=Finca::create(['user_id'=>$owner->id,'codigo'=>'AUD-FIN','nombre'=>'Auditoría','activa'=>true,'latitud'=>4,'longitud'=>-74]);
        app(FarmAccess::class)->grant($owner,$vet,$farm->id);$this->login($owner);
        $op=['operation_uuid'=>(string)Str::uuid(),'record_uuid'=>(string)Str::uuid(),'module'=>'animales','type'=>'create',
            'data'=>['finca_uuid'=>$farm->client_uuid,'nombre'=>'Nombre original','tipo'=>'vaca','sexo'=>'hembra']];
        $sync=app(WorkspaceSync::class);$device=(string)Str::uuid();$created=$sync->apply($vet,$device,$op);
        $this->assertSame(201,$created['status']);$this->assertSame($created,$sync->apply($vet,$device,$op));
        $event=FarmAuditEvent::where('operation_uuid',$op['operation_uuid'])->sole();
        $this->assertSame($vet->id,$event->actor_id);$this->assertSame('veterinario',$event->actor_role);$this->assertSame($owner->id,$event->owner_id);
        $cow=Animal::where('client_uuid',$op['record_uuid'])->sole();
        app(WorkspaceRecords::class)->write($vet,'animales','update',['finca_id'=>$farm->id,'nombre'=>'Nombre corregido','tipo'=>'vaca','sexo'=>'hembra','base_version'=>1],$cow);
        $edit=FarmAuditEvent::where('record_uuid',$cow->client_uuid)->where('action','update')->sole();
        $this->assertSame('Nombre original',$edit->before_values['nombre']);$this->assertSame('Nombre corregido',$edit->after_values['nombre']);
        $this->get('/administracion/auditoria/'.$edit->id.'/revertir')->assertOk()->assertSee('Nombre original');
        $original=$edit->getRawOriginal();
        $this->post('/administracion/auditoria/'.$edit->id.'/revertir',['base_version'=>2,'confirmar'=>1])->assertRedirect('/administracion/auditoria');
        $this->assertSame('Nombre original',$cow->fresh()->nombre);$this->assertSame(3,$cow->fresh()->version);
        $this->assertSame($original,$edit->fresh()->getRawOriginal());
        $this->assertSame(1,FarmAuditEvent::where('reverts_event_id',$edit->id)->where('action','revert')->count());
        $this->post('/administracion/auditoria/'.$edit->id.'/revertir',['base_version'=>2,'confirmar'=>1])->assertStatus(409);
        $this->login($vet);$this->get('/administracion/auditoria')->assertNotFound();$this->get('/administracion/auditoria/'.$edit->id)->assertNotFound();
        $this->login($other);$this->get('/administracion/auditoria/'.$edit->id)->assertNotFound();
        $this->assertSame([],app(AuditContext::class)->current);
    }
    public function test_administrative_audit_filters_and_verified_acceptance_actor():void {
        $this->withoutVite();\Illuminate\Support\Facades\Notification::fake();
        $owner=User::factory()->create();$vet=User::factory()->make();$vet->forceFill(['account_role'=>'veterinario'])->save();
        $farm=Finca::create(['user_id'=>$owner->id,'codigo'=>'AUD-INV','nombre'=>'Invitación auditada','activa'=>true]);
        $service=app(\App\Services\FarmInvitations::class);
        $invite=$service->send($owner,['email'=>$vet->email,'farm_ids'=>[$farm->id]]);$service->resolve($vet,$invite->id,true);
        $accepted=FarmAuditEvent::where('record_uuid',$invite->id)->where('action','accept')->sole();
        $this->assertSame($vet->id,$accepted->actor_id);
        $this->assertSame(1,FarmAuditEvent::where('operation_uuid',$accepted->operation_uuid)->where('module','accesos')->where('actor_id',$vet->id)->count());
        $this->login($owner);
        $this->get('/administracion/auditoria?module=invitaciones&finca_id='.$farm->id)->assertOk()->assertViewHas('events',fn($events)=>$events->total()===2);
        $this->get('/administracion/auditoria?module=fincas&q=AUD-INV')->assertOk()->assertViewHas('events',fn($events)=>$events->total()===1);
        $this->get('/administracion/auditoria?actor_id='.$vet->id.'&action=accept')->assertOk()->assertViewHas('events',fn($events)=>$events->total()===1);
    }

    public function test_production_versions_and_legacy_receipt_share_the_same_audit():void {
        $owner=User::factory()->create();$this->login($owner);
        $farm=Finca::create(['user_id'=>$owner->id,'codigo'=>'AUD-LECHE','nombre'=>'Leche','activa'=>true]);
        $animal=app(WorkspaceRecords::class)->write($owner,'animales','create',['finca_id'=>$farm->id,'tipo'=>'vaca','sexo'=>'hembra']);
        $op=['operation_uuid'=>(string)Str::uuid(),'record_uuid'=>(string)Str::uuid(),'type'=>'create',
            'data'=>['finca_id'=>$farm->id,'animal_id'=>$animal->id,'fecha'=>today()->toDateString(),'sesion'=>'manana','litros'=>'10.00','calidad'=>'normal']];
        $sync=app(\App\Services\ProductionSyncService::class);$device=(string)Str::uuid();
        $first=$sync->applyOperation($owner,$device,$op);$this->assertSame(201,$first['status']);
        $this->assertSame($first,$sync->applyOperation($owner,$device,$op));
        $this->assertSame(1,FarmAuditEvent::where('operation_uuid',$op['operation_uuid'])->count());
        $record=\App\Models\Produccion::sole();
        app(WorkspaceRecords::class)->write($owner,'produccion','update',array_replace($op['data'],['litros'=>'12.00','base_version'=>1]),$record);
        $edit=FarmAuditEvent::where('record_uuid',$record->client_uuid)->where('action','update')->sole();
        $this->assertSame('10.00',$edit->before_values['litros']);$this->assertSame('12.00',$edit->after_values['litros']);
        app(WorkspaceRecords::class)->write($owner,'produccion','delete',['base_version'=>2],$record->fresh());
        $this->assertSame(1,FarmAuditEvent::where('record_uuid',$record->client_uuid)->where('action','delete')->where('record_version',3)->count());
    }

    public function test_domain_rollback_removes_audit_and_private_identity_fields_are_not_copied():void {
        $owner=User::factory()->create();$farm=Finca::create(['user_id'=>$owner->id,'codigo'=>'AUD-ROLL','nombre'=>'Rollback','activa'=>true]);
        $records=app(WorkspaceRecords::class);$before=FarmAuditEvent::count();
        try{DB::transaction(function()use($records,$owner,$farm){$records->write($owner,'animales','create',['finca_id'=>$farm->id,'tipo'=>'vaca','sexo'=>'hembra']);throw new \RuntimeException('Fallo ficticio');});}catch(\RuntimeException $e){$this->assertSame('Fallo ficticio',$e->getMessage());}
        $this->assertSame($before,FarmAuditEvent::count());$this->assertSame(0,Animal::count());
        $income=$records->write($owner,'ingresos','create',['finca_id'=>$farm->id,'tipo'=>'otro','monto'=>'1.23','fecha'=>today()->toDateString(),'comprador_documento'=>'DOCUMENTO-PRIVADO']);
        $audit=FarmAuditEvent::where('record_uuid',$income->client_uuid)->sole();
        $this->assertSame('1.23',$audit->after_values['monto']);$this->assertArrayNotHasKey('comprador_documento',$audit->after_values);
        $this->assertStringNotContainsString('DOCUMENTO-PRIVADO',json_encode($audit->after_values));
        $this->expectException(\LogicException::class);$audit->save();
    }
}
