<?php
namespace Tests\Feature;
use App\Models\{User,Finca,WorkspaceProfile,FarmAuditEvent};
use App\Services\{FarmAccess,WorkspaceRecords,AuditReversals,ProfilePhotos};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth,Storage};
use Tests\FincasTestCase;
class CollaborativeProfileTest extends FincasTestCase {
    use RefreshDatabase;
    private function login(User $user):void {Auth::forgetGuards();session()->forget(['password_hash_web','password_hash_sanctum','account_version','account_version_user']);$this->actingAs($user);}
    public function test_role_bindings_name_reversal_and_private_photo_audit():void {
        $this->withoutVite();Storage::fake('local');config(['user-files.driver'=>'local']);
        $owner=User::factory()->create(['name'=>'Propietaria ficticia']);$vet=User::factory()->make(['name'=>'Veterinaria ficticia']);$vet->forceFill(['account_role'=>'veterinario'])->save();$other=User::factory()->create();
        $farm=Finca::create(['user_id'=>$owner->id,'codigo'=>'PROFILE-A','nombre'=>'Asignada ficticia','activa'=>true]);$private=Finca::create(['user_id'=>$other->id,'codigo'=>'PROFILE-B','nombre'=>'Privada ajena','activa'=>true]);
        app(FarmAccess::class)->grant($owner,$vet,$farm->id);$this->login($vet);
        $this->get('/perfil')->assertOk()->assertSee('Veterinario')->assertSee('Asignada ficticia')->assertSee('Propietaria ficticia')->assertDontSee('Privada ajena')->assertDontSee('Administrar colaboradores e invitaciones');
        $this->login($owner);$this->get('/perfil')->assertOk()->assertSee('Propietario')->assertSee('Administrar colaboradores e invitaciones')->assertDontSee('Privada ajena');
        $profile=WorkspaceProfile::where('user_id',$owner->id)->sole();$r=app(WorkspaceRecords::class);$r->write($owner,'perfil','update',['name'=>'Nombre corregido ficticio','base_version'=>$profile->version],$profile);
        $event=FarmAuditEvent::where('module','perfil')->where('record_uuid',$profile->client_uuid)->where('action','update')->sole();$this->assertSame('Propietaria ficticia',$event->before_values['name']);$this->assertSame('Nombre corregido ficticio',$event->after_values['name']);$this->assertArrayNotHasKey('email',$event->after_values);
        app(AuditReversals::class)->revert($owner,$event->id,$profile->fresh()->version);$this->assertSame('Propietaria ficticia',$owner->fresh()->name);$this->assertSame(1,FarmAuditEvent::where('reverts_event_id',$event->id)->count());
        $image=imagecreatetruecolor(20,20);ob_start();imagepng($image);$bytes=ob_get_clean();imagedestroy($image);$owner=$owner->fresh();
        app(ProfilePhotos::class)->replace($owner,$bytes);$photo=FarmAuditEvent::where('owner_id',$owner->id)->where('module','cuenta')->sole();$this->assertNull($photo->before_values['fotografia']);$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$photo->after_values['fotografia']);$this->assertStringNotContainsString('profile_photos/',json_encode($photo->after_values));
        app(ProfilePhotos::class)->delete($owner);$this->assertSame(2,FarmAuditEvent::where('owner_id',$owner->id)->where('module','cuenta')->count());
        $this->login($vet);$this->get('/administracion/auditoria/'.$event->id)->assertNotFound();
    }
}
