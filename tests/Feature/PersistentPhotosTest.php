<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\ProfilePhotos;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Http,Storage,Artisan,Schema};
use Tests\FincasTestCase;

final class PersistentPhotosTest extends FincasTestCase {
    protected function setUp():void {parent::setUp();if(!Schema::hasTable('users'))Artisan::call('migrate',['--force'=>true]);}
    private function image():string { $i=imagecreatetruecolor(8,8);imagefill($i,0,0,imagecolorallocate($i,180,15,15));ob_start();imagepng($i);$bytes=ob_get_clean();imagedestroy($i);return $bytes; }
    public function test_private_remote_photo_survives_lost_local_files_and_replacement_failures():void {
        $this->withoutVite();Storage::fake('public');Storage::fake('local');
        config(['user-files.driver'=>'supabase','user-files.supabase_url'=>'https://storage.example.test','user-files.supabase_key'=>'sb_secret_fictitious_test_only','user-files.bucket'=>'bovisoft-private']);
        $a=User::factory()->create();$b=User::factory()->create();$old='profile_photos/'.$a->id.'_1.jpg';Storage::disk('public')->put($old,$this->image());$a->forceFill(['profile_photo_path'=>$old])->save();
        $objects=[];$unavailable=false;
        Http::preventStrayRequests();Http::fake(function($r)use(&$objects,&$unavailable){
            if($unavailable)return Http::response([],503);
            $key=urldecode(parse_url($r->url(),PHP_URL_PATH));
            if($r->method()==='POST'){$objects[$key]=$r->body();return Http::response(['Key'=>$key],200);}
            if($r->method()==='DELETE'){foreach($r->data()['prefixes'] as $p)unset($objects['/storage/v1/object/bovisoft-private/'.$p]);return Http::response([],200);}
            $key=str_replace('/object/authenticated/','/object/',$key);return isset($objects[$key])?Http::response($objects[$key],200,['Content-Type'=>'image/jpeg']):Http::response([],404);
        });
        $this->actingAs($a)->post('/perfil/foto',['photo'=>'data:image/png;base64,'.base64_encode($this->image())])->assertSessionHasNoErrors();
        $reference=$a->fresh()->profile_photo_path;$this->assertStringStartsWith('supabase:profile_photos/'.$a->id.'/',$reference);$this->assertCount(1,$objects);Storage::disk('public')->assertMissing($old);
        // Simulate another app instance/container with none of the old local files.
        Storage::fake('public');Storage::fake('local');$fresh=User::findOrFail($a->id);
        $this->assertNotNull((new ProfilePhotos)->read($fresh));$this->actingAs($fresh)->get($fresh->foto_url)->assertOk()->assertHeader('Content-Type','image/jpeg')->assertHeader('Cache-Control','no-store, private');
        $this->assertStringNotContainsString('sb_secret_',json_encode($fresh->toArray()));
        $this->actingAs($b)->get($fresh->foto_url)->assertNotFound();$this->assertSame($reference,$a->fresh()->profile_photo_path);
        $unavailable=true;$this->actingAs($a)->post('/perfil/foto',['photo'=>'data:image/png;base64,'.base64_encode($this->image())])->assertSessionHasErrors('photo');$this->assertSame($reference,$a->fresh()->profile_photo_path);
        $unavailable=false;$a->refresh();$a->updateProfilePhoto(UploadedFile::fake()->image('photo.png',8,8));$this->assertNotSame($reference,$a->fresh()->profile_photo_path);$this->assertCount(1,$objects);
        $a->deleteProfilePhoto();$this->assertNull($a->fresh()->profile_photo_path);$this->assertCount(0,$objects);
    }
    public function test_migration_preserves_originals_and_rejects_malicious_photos_and_ephemeral_production():void {
        $this->withoutVite();Storage::fake('public');Storage::fake('local');$a=User::factory()->create();
        $old='profile_photos/'.$a->id.'_2.jpg';Storage::disk('public')->put($old,$this->image());$a->forceFill(['profile_photo_path'=>$old])->save();
        $this->actingAs($a)->post('/perfil/foto',['photo'=>'data:image/jpeg;base64,'.base64_encode('<?php echo 1;?>')])->assertSessionHasErrors('photo');$this->assertSame($old,$a->fresh()->profile_photo_path);Storage::disk('public')->assertExists($old);
        config(['user-files.driver'=>'local','user-files.local_persistent'=>false]);$this->app->instance('env','production');
        try{app(ProfilePhotos::class)->replace($a,$this->image());$this->fail('No debe escribir en un disco efímero en producción.');}catch(\Illuminate\Validation\ValidationException $e){$this->assertArrayHasKey('photo',$e->errors());}finally{$this->app->instance('env','testing');}$this->assertSame($old,$a->fresh()->profile_photo_path);
        $this->artisan('bovi:photos-migrate')->assertSuccessful();Storage::disk('public')->assertExists($old);
        config(['user-files.driver'=>'supabase','user-files.supabase_url'=>'https://storage.example.test','user-files.supabase_key'=>'sb_secret_fictitious_test_only']);
        $copy=null;Http::preventStrayRequests();Http::fake(function($request)use(&$copy){if($request->method()==='POST'){$copy=$request->body();return Http::response([],200);}return Http::response($copy,200);});
        $this->artisan('bovi:photos-migrate',['--apply'=>true,'--user'=>(string)$a->id])->assertSuccessful();$this->assertStringStartsWith('supabase:',$a->fresh()->profile_photo_path);Storage::disk('public')->assertExists($old);
        $a->forceFill(['profile_photo_path'=>'https://lh3.googleusercontent.com/fictitious'])->save();$this->assertSame($a->foto_url,$a->profile_photo_url);
    }
}
