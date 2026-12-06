<?php
namespace Tests\Feature;
use App\Models\{Actividad,Finca,PushDelivery,PushPreference,PushSubscription,User};
use App\Services\{PushDispatcher,PushPlanner,PushTransport,WorkspaceRecords};
use Carbon\CarbonImmutable as Time;
use GuzzleHttp\{Client,HandlerStack};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\{Facades\DB,Facades\Notification,Str};
use Minishlink\WebPush\VAPID;
use Tests\FincasTestCase;

class PushTest extends FincasTestCase {
    use RefreshDatabase;
    private function keys():array{$keys=VAPID::createVapidKeys();config(['push.enabled'=>true,'push.vapid'=>['subject'=>'mailto:push@example.test','public_key'=>$keys['publicKey'],'private_key'=>$keys['privateKey']]]);return $keys;}
    private function subData(string $suffix):array{$keys=VAPID::createVapidKeys();return ['device_uuid'=>(string)Str::uuid(),'label'=>'Dispositivo ficticio','endpoint'=>'https://fcm.googleapis.com/fcm/send/'.$suffix,'keys'=>['p256dh'=>$keys['publicKey'],'auth'=>rtrim(strtr(base64_encode(random_bytes(16)),'+/','-_'),'=')]];}
    private function user():User{Notification::fake();return User::factory()->create();}
    private function act(User $user):self{$this->actingAs($user)->withHeader('X-Bovi-Push-Account',(string)$user->id);return $this;}
    private function prefs(User $user):PushPreference{return PushPreference::create(['user_id'=>$user->id,'enabled'=>true,'categories'=>['personalizada','seguridad'],'lead_minutes'=>0,'timezone'=>'America/Bogota','quiet_start'=>null,'quiet_end'=>null,'discreet'=>true]);}
    private function subscription(User $user,string $suffix):PushSubscription{$data=$this->subData($suffix);return PushSubscription::create(['id'=>(string)Str::uuid(),'user_id'=>$user->id,'device_uuid'=>$data['device_uuid'],'label'=>$data['label'],'endpoint_hash'=>hash('sha256',$data['endpoint']),'endpoint'=>$data['endpoint'],'public_key'=>$data['keys']['p256dh'],'auth_key'=>$data['keys']['auth']]);}
    private function activity(User $user,string $title):Actividad{$farm=Finca::create(['user_id'=>$user->id,'codigo'=>'PUSH-'.Str::random(6),'nombre'=>'Finca ficticia','activa'=>true]);return app(WorkspaceRecords::class)->write($user,'actividades','create',['finca_id'=>$farm->id,'titulo'=>$title,'categoria'=>'personalizada','fecha'=>today()->toDateString(),'hora'=>'09:00','zona_horaria'=>'America/Bogota','estado'=>'pendiente','repeticion'=>'ninguna','recordatorio_minutos'=>0]);}
    public function test_subscriptions_have_account_boundary_encryption_and_no_ssrf():void{
        $keys=$this->keys();$a=$this->user();$b=$this->user();$this->prefs($a);$this->prefs($b);$data=$this->subData('owner-a');
        $this->actingAs($a)->getJson('/perfil/notificaciones/estado')->assertStatus(409);
        $this->act($a)->postJson('/perfil/notificaciones/dispositivos',array_replace($data,['endpoint'=>'https://127.0.0.1/private']))->assertUnprocessable();
        $this->postJson('/perfil/notificaciones/dispositivos',array_replace($data,['endpoint'=>'https://fcm.googleapis.com.evil.example.test/private']))->assertUnprocessable();
        $id=$this->postJson('/perfil/notificaciones/dispositivos',$data)->assertCreated()->json('id');
        $this->postJson('/perfil/notificaciones/dispositivos',$data)->assertCreated()->assertJsonPath('id',$id);$this->assertSame(1,PushSubscription::count());
        $raw=DB::table('push_subscriptions')->first();$this->assertNotSame($data['endpoint'],$raw->endpoint);$this->assertNotSame($data['keys']['auth'],$raw->auth_key);
        if(DB::getDriverName()==='pgsql'){
            $this->assertTrue((bool)DB::table('pg_class')->where('relname','push_subscriptions')->value('relrowsecurity'));
            DB::transaction(function(){DB::statement('SET LOCAL ROLE pg_read_all_data');try{$this->assertSame(0,DB::table('push_subscriptions')->count());}finally{DB::statement('RESET ROLE');}});
        }
        $json=$this->getJson('/perfil/notificaciones/estado')->assertOk()->assertJsonPath('account_id',$a->id)->assertHeader('Cache-Control','no-store, private')->getContent();$this->assertStringNotContainsString($data['endpoint'],$json);$this->assertStringNotContainsString($keys['privateKey'],$json);
        $this->act($b)->postJson('/perfil/notificaciones/dispositivos',$data)->assertStatus(409);
        $this->withHeader('X-Bovi-Push-Account',(string)$a->id)->postJson('/perfil/notificaciones/preferencias',['enabled'=>false])->assertStatus(409);
        $this->act($b);
        $this->deleteJson('/perfil/notificaciones/dispositivos/'.$id)->assertNotFound();
        $this->getJson('/perfil/notificaciones/estado')->assertOk()->assertJsonCount(0,'subscriptions');
        $this->act($a)->deleteJson('/perfil/notificaciones/dispositivos/'.$id)->assertOk();$this->assertNotNull(PushSubscription::find($id)->revoked_at);
        $p=PushPreference::where('user_id',$a->id)->first();$p->quiet_start='21:00';$p->quiet_end='07:00';
        $this->assertSame('2026-12-07 12:00',\App\Services\PushSchedule::nextAllowed(Time::parse('2026-12-07 03:00','UTC'),$p)->format('Y-m-d H:i'));
    }
    public function test_dispatcher_retries_with_stable_ids_checks_current_sources_and_serializes_runs():void{
        $this->keys();\Carbon\Carbon::setTestNow('2026-12-06 10:00:00');Time::setTestNow('2026-12-06 10:00:00');
        try{
            $a=$this->user();$p=$this->prefs($a);$p->preferred_time='09:00';$p->save();$s=$this->subscription($a,'dispatch');$event=$this->activity($a,'Control ficticio');
            $fake=new class extends PushTransport {public array $payloads=[];public bool $fail=true;public function send(PushSubscription $s,array $p):array{$this->payloads[]=$p;if($this->fail){$this->fail=false;throw new \RuntimeException('Respuesta perdida');}return ['accepted'=>true,'expired'=>false,'status'=>201];}};
            $dispatcher=new PushDispatcher($fake,new PushPlanner);$this->assertSame('processed',$dispatcher->run()['status']);$d=PushDelivery::firstOrFail();$this->assertSame('pending',$d->status);$this->assertSame('network_or_unknown',$d->last_error);$this->assertSame(1,$d->attempts);
            \Carbon\Carbon::setTestNow('2026-12-06 10:02:00');Time::setTestNow('2026-12-06 10:02:00');$dispatcher->run();$this->assertSame('accepted',$d->fresh()->status);$this->assertSame($fake->payloads[0]['id'],$fake->payloads[1]['id']);$this->assertSame((string)$a->id,$fake->payloads[1]['account_id']);$this->assertStringNotContainsString('Control ficticio',$fake->payloads[1]['title']);
            $dispatcher->run();$this->assertCount(2,$fake->payloads);$this->assertSame(1,PushDelivery::count());
            $next=$this->activity($a,'Actividad cancelada');(new PushPlanner)->plan($p->fresh());$pending=PushDelivery::where('event_key','like','%'.$next->client_uuid.'%')->firstOrFail();$next->estado='cancelada';$next->save();$this->assertSame('cancelled',$dispatcher->deliver($pending->id));$this->assertCount(2,$fake->payloads);
            DB::table('push_dispatch_state')->where('name','reminders')->update(['lease_uuid'=>(string)Str::uuid(),'lease_until'=>Time::now('UTC')->addMinute()->format('Y-m-d H:i:s')]);$this->assertSame('busy',$dispatcher->run()['status']);
            $this->postJson('/api/internal/push/run')->assertForbidden();config(['push.runner_token'=>str_repeat('x',32)]);$this->withHeader('Authorization','Bearer '.str_repeat('y',32))->postJson('/api/internal/push/run')->assertForbidden();
        }finally{\Carbon\Carbon::setTestNow();Time::setTestNow();}
    }
    public function test_real_webpush_library_encrypts_and_signs_without_real_network():void{
        $this->keys();$a=$this->user();$s=$this->subscription($a,'crypto');$requests=[];$stack=HandlerStack::create(new MockHandler([new Response(201),new Response(410)]));$stack->push(\GuzzleHttp\Middleware::history($requests));
        $transport=new PushTransport(new Client(['handler'=>$stack]));$payload=['id'=>(string)Str::uuid(),'account_id'=>(string)$a->id,'title'=>'Mensaje ficticio privado','body'=>'Contenido de prueba','url'=>'/perfil'];
        $this->assertTrue($transport->send($s,$payload)['accepted']);$this->assertTrue($transport->send($s,$payload)['expired']);
        $request=$requests[0]['request'];$this->assertStringNotContainsString($payload['title'],(string)$request->getBody());$this->assertGreaterThan(100,strlen((string)$request->getBody()));$this->assertStringContainsString('vapid',$request->getHeaderLine('Authorization'));$this->assertSame('aes128gcm',$request->getHeaderLine('Content-Encoding'));$this->assertSame($request->getHeaderLine('Topic'),$requests[1]['request']->getHeaderLine('Topic'));
    }
}
