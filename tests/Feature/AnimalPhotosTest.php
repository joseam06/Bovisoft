<?php
namespace Tests\Feature;
use App\Models\{User,Finca,Animal,AnimalPhoto,FarmAuditEvent,FarmMembership};
use App\Services\{FarmAccess,WorkspaceRecords,AnimalPhotos,FarmTrash,AuditReversals};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Auth,Http,Storage};
use Illuminate\Support\Str;
use Tests\FincasTestCase;
class AnimalPhotosTest extends FincasTestCase {
    use RefreshDatabase;
    private User $owner;private User $vet;private Finca $farm;private Animal $animal;
    protected function setUp():void {
        parent::setUp();$this->withoutVite();Storage::fake('local');config(['user-files.driver'=>'local','user-files.local_persistent'=>true]);Http::preventStrayRequests();
        $this->owner=User::factory()->create();$this->vet=User::factory()->make();$this->vet->forceFill(['account_role'=>'veterinario'])->save();
        $this->farm=Finca::create(['user_id'=>$this->owner->id,'codigo'=>'PHOTO-FARM','nombre'=>'Fotos ficticias','activa'=>true]);
        app(FarmAccess::class)->grant($this->owner,$this->vet,$this->farm->id);
        $this->animal=app(WorkspaceRecords::class)->write($this->owner,'animales','create',$this->data());
    }
    private function data():array {return ['finca_id'=>$this->farm->id,'nombre'=>'Animal ficticio','tipo'=>'vaca','sexo'=>'hembra'];}
    private function image(int $color=100):string {
        $im=imagecreatetruecolor(2000,1000);imagefill($im,0,0,imagecolorallocate($im,$color,30,60));ob_start();imagepng($im);$bytes=ob_get_clean();imagedestroy($im);return $bytes;
    }
    private function keys():array {return ['photo_uuid'=>(string)Str::uuid(),'operation_uuid'=>(string)Str::uuid()];}
    private function login(User $actor):void {Auth::forgetGuards();session()->forget(['password_hash_web','password_hash_sanctum','account_version','account_version_user']);$this->actingAs($actor);}
    public function test_reencoding_change_cannot_publish_different_bytes_under_an_old_reservation():void {
        $photos=app(AnimalPhotos::class);$keys=$this->keys();$bytes=$this->image();
        $store=app(\App\Services\PrivateImageStorage::class);$broken=\Mockery::mock(\App\Services\PrivateImageStorage::class)->makePartial();
        $broken->shouldReceive('putVerified')->once()->andThrow(new \RuntimeException('Interrupción ficticia'));app()->instance(\App\Services\PrivateImageStorage::class,$broken);
        try{$photos->upload($this->owner,$this->animal->client_uuid,$keys,$bytes);$this->fail('Debe conservar la reserva incompleta.');}catch(\RuntimeException $e){$this->assertSame('Interrupción ficticia',$e->getMessage());}
        app()->instance(\App\Services\PrivateImageStorage::class,$store);
        $encoder=app(\App\Services\AnimalImageVariants::class);$other=$encoder->make($this->image(180));$changed=\Mockery::mock(\App\Services\AnimalImageVariants::class);$changed->shouldReceive('make')->once()->with($bytes)->andReturn($other);app()->instance(\App\Services\AnimalImageVariants::class,$changed);
        try{$photos->upload($this->owner,$this->animal->client_uuid,$keys,$bytes);$this->fail('No debe confirmar otra codificación.');}catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        $this->assertSame('uploading',AnimalPhoto::sole()->state);$this->assertCount(0,Storage::disk('local')->allFiles('animal_photos'));$this->assertNull($this->animal->fresh()->photo_uuid);
        app()->instance(\App\Services\AnimalImageVariants::class,$encoder);$photos->upload($this->owner,$this->animal->client_uuid,$keys,$bytes);
        $this->assertSame('ready',AnimalPhoto::sole()->state);$this->assertCount(2,Storage::disk('local')->allFiles('animal_photos'));
    }
    public function test_versions_survive_unlink_soft_delete_restore_and_purge_cleanup():void {
        $photos=app(AnimalPhotos::class);$r=app(WorkspaceRecords::class);$keys=$this->keys();$bytes=$this->image();
        $meta=$photos->upload($this->vet,$this->animal->client_uuid,$keys,$bytes);
        $this->assertSame($meta,$photos->upload($this->vet,$this->animal->client_uuid,$keys,$bytes));$this->assertSame(1,AnimalPhoto::count());
        $this->assertSame(1600,$meta['width']);$this->assertSame(800,$meta['height']);$this->assertCount(2,Storage::disk('local')->allFiles('animal_photos'));
        $photo=AnimalPhoto::sole();$thumb=Storage::disk('local')->get($photo->thumb_key);$this->assertSame(256,getimagesizefromstring($thumb)[0]);$this->assertSame('image/jpeg',getimagesizefromstring($thumb)['mime']);
        $a=$r->write($this->vet,'animales','update',$this->data()+['photo_uuid'=>$photo->id,'base_version'=>1],$this->animal);
        $this->assertSame($photo->id,$a->photo_uuid);$this->assertSame($this->vet->id,FarmAuditEvent::where('record_uuid',$a->client_uuid)->where('action','photo')->sole()->actor_id);
        $a=$r->write($this->vet,'animales','update',$this->data()+['photo_uuid'=>null,'base_version'=>2],$a);
        $event=FarmAuditEvent::where('record_uuid',$a->client_uuid)->where('action','photo')->latest('id')->firstOrFail();app(AuditReversals::class)->revert($this->owner,$event->id,3);
        $a=$a->fresh();$this->assertSame($photo->id,$a->photo_uuid);$this->assertCount(2,Storage::disk('local')->allFiles('animal_photos'));
        $r->write($this->vet,'animales','delete',['base_version'=>4],$a);$this->assertNotEmpty($photos->read($this->owner,$a->client_uuid,$photo->id,'main'));
        $this->login($this->vet);$url=route('animal-photos.read',[$a->client_uuid,$photo->id,'thumb']);$this->get($url)->assertNotFound();
        $trash=app(FarmTrash::class);$a=$trash->restore($this->owner,'animales',$a->client_uuid,5);$this->assertSame($photo->id,$a->photo_uuid);
        $r->write($this->owner,'animales','delete',['base_version'=>6],$a);$trash->purge($this->owner,'animales',$a->client_uuid,7,$a->codigo);
        $this->assertNotNull(AnimalPhoto::sole()->purge_requested_at);$this->assertCount(2,Storage::disk('local')->allFiles('animal_photos'));
        $this->assertSame(['deleted'=>1,'deferred'=>0],$photos->cleanup());$this->assertSame(0,AnimalPhoto::count());$this->assertCount(0,Storage::disk('local')->allFiles('animal_photos'));
    }
    public function test_authorization_precedes_cache_and_invalid_images_never_replace_the_pointer():void {
        $photos=app(AnimalPhotos::class);$keys=$this->keys();$meta=$photos->upload($this->vet,$this->animal->client_uuid,$keys,$this->image());
        $url=route('animal-photos.read',[$this->animal->client_uuid,$meta['photo_uuid'],'thumb']);
        $this->login($this->vet);$this->get($url)->assertOk()->assertHeader('Cache-Control','no-store, private');
        $membership=FarmMembership::where('finca_id',$this->farm->id)->where('user_id',$this->vet->id)->sole();app(FarmAccess::class)->revoke($this->owner,$this->farm->id,$this->vet->id,$membership->version);
        $this->get($url)->assertNotFound();$this->login(User::factory()->create());$this->get($url)->assertNotFound();
        $this->login($this->owner);$this->get($url)->assertOk();
        $invalid=\Illuminate\Http\UploadedFile::fake()->createWithContent('falsa.jpg','<?php echo 1;?>');
        $this->postJson(route('animal-photos.upload',$this->animal->client_uuid),$this->keys()+['photo'=>$invalid])->assertUnprocessable();
        $this->assertNull($this->animal->fresh()->photo_uuid);$this->assertSame(1,AnimalPhoto::count());
        $other=app(WorkspaceRecords::class)->write($this->owner,'animales','create',$this->data());
        try{app(WorkspaceRecords::class)->write($this->owner,'animales','update',$this->data()+['photo_uuid'=>$meta['photo_uuid'],'base_version'=>1],$other);$this->fail('No debe asociar la foto de otro animal');}catch(\Illuminate\Database\Eloquent\ModelNotFoundException){}
        $this->assertNull($other->fresh()->photo_uuid);
    }
    public function test_partial_remote_upload_retries_without_duplicates_and_cleanup_remains_durable():void {
        config(['user-files.driver'=>'supabase','user-files.supabase_url'=>'https://storage.example.test','user-files.supabase_key'=>'sb_secret_fictitious_only','user-files.read_cache_seconds'=>0]);
        $objects=[];$lost=true;$denyDelete=true;
        Http::fake(function($request)use(&$objects,&$lost,&$denyDelete){
            $key=preg_replace('~^/storage/v1/object/(authenticated/)?bovisoft-private/~','',parse_url($request->url(),PHP_URL_PATH));
            if($request->method()==='POST'){
                if(isset($objects[$key]))return Http::response(['statusCode'=>'409'],400);
                $objects[$key]=$request->body();if($lost){$lost=false;return Http::response([],503);}return Http::response([],200);
            }
            if($request->method()==='DELETE'){if($denyDelete)return Http::response([],503);foreach($request['prefixes'] as $path)unset($objects[$path]);return Http::response([],200);}
            return isset($objects[$key])?Http::response($objects[$key],200):Http::response([],404);
        });
        $photos=app(AnimalPhotos::class);$keys=$this->keys();$bytes=$this->image();
        try{$photos->upload($this->owner,$this->animal->client_uuid,$keys,$bytes);$this->fail('La respuesta perdida no confirma la carga');}catch(\RuntimeException){}
        $this->assertSame('uploading',AnimalPhoto::sole()->state);$this->assertNull($this->animal->fresh()->photo_uuid);
        $meta=$photos->upload($this->owner,$this->animal->client_uuid,$keys,$bytes);$this->assertCount(2,$objects);$this->assertSame(1,AnimalPhoto::count());
        $this->assertSame($meta,$photos->upload($this->owner,$this->animal->client_uuid,$keys,$bytes));
        try{$photos->upload($this->owner,$this->animal->client_uuid,$keys,$this->image(101));$this->fail('Un reintento no puede sustituir la imagen original');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        $r=app(WorkspaceRecords::class);$a=$r->write($this->owner,'animales','update',$this->data()+['photo_uuid'=>$meta['photo_uuid'],'base_version'=>1],$this->animal);
        Storage::fake('local');$this->assertNotEmpty((new AnimalPhotos)->read($this->owner,$a->client_uuid,$meta['photo_uuid'],'main'));
        $r->write($this->owner,'animales','delete',['base_version'=>2],$a);app(FarmTrash::class)->purge($this->owner,'animales',$a->client_uuid,3,$a->codigo);
        $this->assertSame(['deleted'=>0,'deferred'=>1],$photos->cleanup());$this->assertSame(1,AnimalPhoto::count());
        $denyDelete=false;$this->assertSame(['deleted'=>1,'deferred'=>0],$photos->cleanup());$this->assertSame(0,AnimalPhoto::count());$this->assertCount(0,$objects);
    }
    public function test_parallel_photo_choices_require_current_version_and_preserve_both_files():void {
        $photos=app(AnimalPhotos::class);$r=app(WorkspaceRecords::class);
        $one=$photos->upload($this->vet,$this->animal->client_uuid,$this->keys(),$this->image());
        $two=$photos->upload($this->owner,$this->animal->client_uuid,$this->keys(),$this->image(150));
        $r->write($this->vet,'animales','update',$this->data()+['photo_uuid'=>$one['photo_uuid'],'base_version'=>1],$this->animal);
        try{$r->write($this->owner,'animales','update',$this->data()+['photo_uuid'=>$two['photo_uuid'],'base_version'=>1],$this->animal);$this->fail('Una elección paralela requiere revisar la versión');}
        catch(\App\Exceptions\WorkspaceVersionConflict $e){$this->assertSame($one['photo_uuid'],$e->current->photo_uuid);}
        $this->assertSame(2,AnimalPhoto::count());$this->assertCount(4,Storage::disk('local')->allFiles('animal_photos'));
        $r->write($this->owner,'animales','update',$this->data()+['photo_uuid'=>$two['photo_uuid'],'base_version'=>2],$this->animal->fresh());
        $this->assertSame($two['photo_uuid'],$this->animal->fresh()->photo_uuid);$this->assertSame(3,$this->animal->fresh()->version);
    }

    public function test_jpeg_orientation_is_applied_and_metadata_is_removed():void {
        if(!function_exists('exif_read_data'))$this->markTestSkipped('EXIF no disponible en este PHP.');
        $im=imagecreatetruecolor(30,10);ob_start();imagejpeg($im);$jpeg=ob_get_clean();imagedestroy($im);
        $exif="Exif\0\0II".pack('v',42).pack('V',8).pack('v',1).pack('v',0x112).pack('v',3).pack('V',1).pack('v',6).pack('v',0).pack('V',0);
        $oriented=substr($jpeg,0,2)."\xff\xe1".pack('n',strlen($exif)+2).$exif.substr($jpeg,2);
        $variants=app(\App\Services\AnimalImageVariants::class)->make($oriented);
        $this->assertSame(10,$variants['main']['width']);$this->assertSame(30,$variants['main']['height']);$this->assertStringNotContainsString("Exif\0\0",$variants['main']['bytes']);
    }
    public function test_mid_upload_revocation_prevents_confirmation_and_does_not_publish_the_asset():void {
        config(['user-files.driver'=>'supabase','user-files.supabase_url'=>'https://storage.example.test','user-files.supabase_key'=>'sb_secret_fictitious_only']);
        $objects=[];$revoked=false;
        Http::fake(function($request)use(&$objects,&$revoked){
            $key=preg_replace('~^/storage/v1/object/(authenticated/)?bovisoft-private/~','',parse_url($request->url(),PHP_URL_PATH));
            if($request->method()==='POST'){$objects[$key]=$request->body();return Http::response([],200);}
            if(!$revoked){$revoked=true;$member=FarmMembership::where('finca_id',$this->farm->id)->where('user_id',$this->vet->id)->sole();app(FarmAccess::class)->revoke($this->owner,$this->farm->id,$this->vet->id,$member->version);}
            return isset($objects[$key])?Http::response($objects[$key],200):Http::response([],404);
        });
        try{app(AnimalPhotos::class)->upload($this->vet,$this->animal->client_uuid,$this->keys(),$this->image());$this->fail('La revocación debe impedir confirmar la foto');}
        catch(\Illuminate\Database\Eloquent\ModelNotFoundException){}
        $this->assertTrue($revoked);$this->assertSame('uploading',AnimalPhoto::sole()->state);$this->assertNull($this->animal->fresh()->photo_uuid);
    }
}
