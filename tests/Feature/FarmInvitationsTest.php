<?php
namespace Tests\Feature;
use App\Models\{User,Finca,FarmInvitation,FarmMembership};
use App\Services\{FarmAccess,FarmInvitations};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth,Notification};
use Tests\FincasTestCase;
class FarmInvitationsTest extends FincasTestCase {
    use RefreshDatabase;
    private User $owner;private User $other;private User $vet;private Finca $farm;private Finca $second;private Finca $private;
    protected function setUp():void {
        parent::setUp();$this->withoutVite();Notification::fake();
        $this->owner=User::factory()->create();$this->other=User::factory()->create();$this->vet=User::factory()->make();
        $this->vet->forceFill(['account_role'=>'veterinario'])->save();
        foreach(['farm'=>[$this->owner,'INV-A'],'second'=>[$this->owner,'INV-B'],'private'=>[$this->other,'INV-PRIVADA']] as $key=>[$owner,$code])
            $this->$key=Finca::create(['user_id'=>$owner->id,'codigo'=>$code,'nombre'=>$code,'activa'=>true]);
    }
    private function login(User $actor):void {Auth::forgetGuards();session()->forget(['password_hash_web','password_hash_sanctum','account_version','account_version_user']);$this->actingAs($actor);}
    public function test_owner_panel_invitation_verified_acceptance_and_individual_revocation():void {
        $this->login($this->owner);
        $this->get('/administracion')->assertOk()->assertHeader('Cache-Control','no-store, private')->assertDontSee('INV-PRIVADA');
        $this->post('/administracion/invitaciones',['email'=>$this->vet->email,'farm_ids'=>[$this->farm->id,$this->second->id]])->assertRedirect();
        $invite=FarmInvitation::sole();$this->assertSame(0,FarmMembership::count());$this->assertSame(64,strlen($invite->token_hash));
        $this->get('/administracion?finca_id='.$this->farm->id)->assertOk()->assertViewHas('pending',1);
        $this->get('/administracion/colaboradores/'.$this->other->id.'/foto')->assertNotFound();
        Notification::assertSentOnDemand(\App\Notifications\FarmInvitationNotice::class);
        $this->login($this->vet);
        $this->get('/administracion')->assertNotFound();
        $this->post('/administracion/invitaciones',['email'=>'desconocido@example.test','farm_ids'=>[$this->farm->id]])->assertNotFound();
        $this->get('/invitaciones')->assertOk()->assertSee('INV-A')->assertSee('INV-B')->assertDontSee('INV-PRIVADA');
        $this->getJson('/api/alertas/recientes')->assertOk()->assertJsonPath('0.titulo','Invitación para colaborar en fincas');
        $this->post('/invitaciones/'.$invite->id,['decision'=>'accept'])->assertRedirect('/invitaciones');
        $this->assertSame(2,FarmMembership::count());
        $this->post('/invitaciones/'.$invite->id,['decision'=>'accept'])->assertNotFound();
        $this->login($this->owner);$member=FarmMembership::where('finca_id',$this->farm->id)->sole();
        $this->post('/administracion/asignaciones',['finca_id'=>$this->farm->id,'veterinario_id'=>$this->vet->id,'version'=>$member->version,'action'=>'revoke'])->assertRedirect();
        $this->assertSame([$this->second->id],app(FarmAccess::class)->farms($this->vet)->pluck('id')->all());
        $this->assertSame('accepted',$invite->fresh()->status);
        $this->assertSame($this->owner->id,$this->farm->fresh()->user_id);
    }
    public function test_invitation_links_rotate_expire_and_cannot_be_forwarded_or_manipulated():void {
        $service=app(FarmInvitations::class);
        $invite=$service->send($this->owner,['email'=>$this->vet->email,'farm_ids'=>[$this->farm->id]]);
        $urls=[];Notification::assertSentOnDemand(\App\Notifications\FarmInvitationNotice::class,function($notice)use(&$urls){$urls[]=$notice->toMail(null)->viewData['url'];return true;});
        $this->login($this->vet);$this->get($urls[0])->assertOk()->assertHeader('Referrer-Policy','no-referrer');
        $this->get(route('invitations.link',[$invite->id,str_repeat('a',64)]))->assertNotFound();
        $this->login($this->other);$this->get($urls[0])->assertNotFound();
        $this->post('/invitaciones/'.$invite->id,['decision'=>'accept'])->assertForbidden();
        $this->travel(61)->seconds();
        $service->send($this->owner,['email'=>$this->vet->email,'farm_ids'=>[$this->farm->id],'version'=>1],$invite->id);
        $this->login($this->vet);$this->get($urls[0])->assertNotFound();
        $this->travel(8)->days();$this->post('/invitaciones/'.$invite->id,['decision'=>'accept'])->assertNotFound();
        $this->assertSame(0,FarmMembership::count());
    }
    public function test_cross_owner_references_unverified_recipient_and_stale_cancellation_are_rejected():void {
        $this->login($this->owner);
        $this->post('/administracion/invitaciones',['email'=>$this->vet->email,'farm_ids'=>[$this->farm->id,$this->private->id]])->assertNotFound();
        $this->assertSame(0,FarmInvitation::count());
        $invite=app(FarmInvitations::class)->send($this->owner,['email'=>$this->vet->email,'farm_ids'=>[$this->farm->id]]);
        $this->vet->forceFill(['email_verified_at'=>null])->save();
        try{app(FarmInvitations::class)->resolve($this->vet,$invite->id,true);$this->fail('No debe aceptar sin verificar');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertSame(0,FarmMembership::count());
        $this->login($this->other);$this->delete('/administracion/invitaciones/'.$invite->id,['version'=>1])->assertNotFound();
        $this->login($this->owner);$this->delete('/administracion/invitaciones/'.$invite->id,['version'=>9])->assertStatus(409);
        $this->delete('/administracion/invitaciones/'.$invite->id,['version'=>1])->assertRedirect();
        $this->assertSame('cancelled',$invite->fresh()->status);$this->assertNull($invite->fresh()->active_identity);
        $this->get('/administracion?finca_id='.$this->private->id)->assertNotFound();
    }
}
