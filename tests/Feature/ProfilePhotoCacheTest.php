<?php
namespace Tests\Feature;
use App\Models\User;
use App\Services\ProfilePhotos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache,Http};
use Illuminate\Support\Str;
use Tests\FincasTestCase;
class ProfilePhotoCacheTest extends FincasTestCase
{
    use RefreshDatabase;
    public function test_private_cache_avoids_repeat_downloads_without_bypassing_ownership_or_upload_verification():void
    {
        $this->withoutVite();$a=User::factory()->create();$b=User::factory()->create();$reference='supabase:profile_photos/'.$a->id.'/'.Str::uuid().'.jpg';$a->forceFill(['profile_photo_path'=>$reference])->save();
        config(['user-files.supabase_url'=>'https://storage.example.test','user-files.supabase_key'=>'local-fictitious','user-files.bucket'=>'bovisoft-private']);
        $image=imagecreatetruecolor(8,8);ob_start();imagejpeg($image);$bytes=ob_get_clean();imagedestroy($image);
        Http::preventStrayRequests();Http::fake(['storage.example.test/*'=>Http::response($bytes)]);$photos=app(ProfilePhotos::class);
        $this->assertSame($bytes,$photos->read($a));$this->assertSame($bytes,$photos->read($a));Http::assertSentCount(1);
        $key='bovi-private-photo:'.hash('sha256',config('user-files.supabase_url').':'.config('user-files.bucket').':'.$a->id.':'.$reference);$this->assertNotSame($bytes,Cache::store('file')->get($key));
        $this->actingAs($b)->get('/perfil/foto?v=otra')->assertNotFound();Http::assertSentCount(1);
        $this->actingAs($a)->get('/perfil/foto')->assertOk()->assertHeader('Cache-Control','no-store, private');Http::assertSentCount(1);
        $this->assertSame($bytes,$photos->read($a,$reference,fresh:true));Http::assertSentCount(2);
        $this->travel(61)->seconds();$photos->read($a);Http::assertSentCount(3);
        config(['user-files.bucket'=>'otro-privado']);$photos->read($a);Http::assertSentCount(4);Cache::store('file')->forget($key);
    }
}
