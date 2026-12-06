<?php
namespace App\Http\Controllers;
use App\Models\{PushDelivery,PushPreference,PushSubscription};
use App\Services\{PushSchedule,PushTransport};
use Illuminate\Http\Request;
use Illuminate\Support\{Facades\DB,Str};
use Illuminate\Validation\{Rule,ValidationException};

class PushSettingsController extends Controller {
    public const CATEGORIES=['sanidad'=>'Sanidad','reproduccion'=>'Reproducción','produccion'=>'Producción','movimiento'=>'Movimientos','rotacion'=>'Rotaciones','finanzas'=>'Compromisos financieros','personalizada'=>'Actividades','pesaje'=>'Pesajes','seguridad'=>'Seguridad'];
    private function preference(Request $r):PushPreference{return PushPreference::firstOrCreate(['user_id'=>$r->user()->id],['categories'=>array_keys(self::CATEGORIES)]);}
    public function status(Request $r,PushTransport $transport){$p=$this->preference($r);$ready=$transport->ready();return response()->json(['account_id'=>$r->user()->id,'configured'=>$ready,'public_key'=>$ready?$transport->keys()['public_key']:null,'preferences'=>$p->only(['enabled','categories','lead_minutes','timezone','preferred_time','quiet_start','quiet_end','discreet']),
        'subscriptions'=>PushSubscription::where('user_id',$r->user()->id)->whereNull('revoked_at')->get()->map->only(['id','device_uuid','label','last_accepted_at','created_at']),
        'delivery_counts'=>PushDelivery::where('user_id',$r->user()->id)->select('status')->selectRaw('count(*) as total')->groupBy('status')->pluck('total','status')])->header('Cache-Control','no-store, private');}
    public function preferences(Request $r){
        $data=$r->validate(['enabled'=>'required|boolean','categories'=>'present|array','categories.*'=>['string',Rule::in(array_keys(self::CATEGORIES))],'lead_minutes'=>'required|integer|between:0,10080','timezone'=>'required|timezone:all','preferred_time'=>'nullable|date_format:H:i','quiet_start'=>'nullable|required_with:quiet_end|date_format:H:i','quiet_end'=>'nullable|required_with:quiet_start|date_format:H:i','discreet'=>'required|boolean']);
        if(!empty($data['quiet_start'])&&$data['quiet_start']===$data['quiet_end'])throw ValidationException::withMessages(['quiet_end'=>'El horario de silencio debe terminar a una hora diferente.']);
        if(!empty($data['preferred_time'])&&PushSchedule::quiet($data['preferred_time'],$data['quiet_start']??null,$data['quiet_end']??null))throw ValidationException::withMessages(['preferred_time'=>'El horario preferido debe quedar fuera del horario de silencio.']);
        DB::transaction(function()use($r,$data){$this->preference($r);$p=PushPreference::where('user_id',$r->user()->id)->lockForUpdate()->firstOrFail();if(!$p->enabled&&$data['enabled'])$p->planned_through=now($data['timezone'])->subDay()->toDateString();$p->fill($data)->save();if(!$p->enabled)PushDelivery::where('user_id',$p->user_id)->whereIn('status',['pending','failed'])->update(['status'=>'cancelled']);});
        return response()->json(['message'=>'Preferencias guardadas.'])->header('Cache-Control','no-store, private');
    }
    public static function validEndpoint(string $endpoint):bool{
        $url=parse_url($endpoint);if(!$url||($url['scheme']??'')!=='https'||isset($url['user'])||isset($url['pass'])||isset($url['fragment'])||isset($url['port'])&&$url['port']!==443)return false;
        $host=strtolower($url['host']??'');foreach(['fcm.googleapis.com','push.services.mozilla.com','push.apple.com','notify.windows.com'] as $allowed)if($host===$allowed||str_ends_with($host,'.'.$allowed))return true;return false;
    }
    private function decodeKey(string $key):string|false{if(!preg_match('/^[A-Za-z0-9_-]+$/D',$key))return false;return base64_decode(strtr($key,'-_','+/').str_repeat('=',(4-strlen($key)%4)%4),true);}
    public function subscribe(Request $r,PushTransport $transport){
        abort_unless($transport->ready(),503,'Web Push todavía requiere configuración del servidor.');abort_unless($this->preference($r)->enabled,422,'Activa primero las notificaciones en tus preferencias.');
        $data=$r->validate(['device_uuid'=>'required|uuid','label'=>'required|string|max:80','endpoint'=>'required|string|max:2048','keys'=>'required|array:p256dh,auth','keys.p256dh'=>'required|string|max:120','keys.auth'=>'required|string|max:50']);
        if(!self::validEndpoint($data['endpoint']))throw ValidationException::withMessages(['endpoint'=>'El servicio push del navegador no está autorizado.']);
        $public=$this->decodeKey($data['keys']['p256dh']);$auth=$this->decodeKey($data['keys']['auth']);
        if($public===false||strlen($public)!==65||ord($public[0])!==4||$auth===false||strlen($auth)!==16)throw ValidationException::withMessages(['keys'=>'La suscripción del navegador no es válida.']);
        $pem="-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$public),64,"\n")."-----END PUBLIC KEY-----\n";
        if(openssl_pkey_get_public($pem)===false)throw ValidationException::withMessages(['keys'=>'La clave del navegador no es válida.']);
        try{$id=DB::transaction(function()use($r,$data){DB::table('users')->where('id',$r->user()->id)->lockForUpdate()->first();$hash=hash('sha256',$data['endpoint']);$existing=PushSubscription::where('endpoint_hash',$hash)->lockForUpdate()->first();abort_if($existing&&$existing->user_id!==$r->user()->id,409,'Renueva la suscripción de este navegador antes de vincularla a esta cuenta.');
            PushSubscription::where('user_id',$r->user()->id)->where('device_uuid',$data['device_uuid'])->where('endpoint_hash','!=',$hash)->update(['revoked_at'=>now()]);
            $s=$existing??new PushSubscription(['id'=>(string)Str::uuid(),'user_id'=>$r->user()->id,'endpoint_hash'=>$hash]);$s->fill(['device_uuid'=>strtolower($data['device_uuid']),'label'=>$data['label'],'endpoint'=>$data['endpoint'],'public_key'=>$data['keys']['p256dh'],'auth_key'=>$data['keys']['auth'],'revoked_at'=>null])->save();return $s->id;});}catch(\Illuminate\Database\UniqueConstraintViolationException){abort(409,'La suscripción cambió durante el registro. Renueva este dispositivo y vuelve a intentar.');}
        return response()->json(['id'=>$id,'message'=>'Este dispositivo quedó suscrito.'],201)->header('Cache-Control','no-store, private');
    }
    public function revoke(Request $r,string $subscription){$s=PushSubscription::where('user_id',$r->user()->id)->findOrFail($subscription);DB::transaction(function()use($s){$s->revoked_at=now();$s->save();PushDelivery::where('subscription_id',$s->id)->whereIn('status',['pending','failed'])->update(['status'=>'cancelled']);});return response()->json(['message'=>'Dispositivo revocado.'])->header('Cache-Control','no-store, private');}
    public function retry(Request $r){abort_unless($this->preference($r)->enabled,422);PushDelivery::where('user_id',$r->user()->id)->where('status','failed')->whereIn('subscription_id',PushSubscription::where('user_id',$r->user()->id)->whereNull('revoked_at')->select('id'))->update(['status'=>'pending','attempts'=>0,'due_at'=>now('UTC')->format('Y-m-d H:i:s'),'last_error'=>null]);return response()->json(['message'=>'Los avisos pendientes se reintentarán con sus mismos identificadores.']);}
    public function test(Request $r,string $subscription){$s=PushSubscription::where('user_id',$r->user()->id)->whereNull('revoked_at')->findOrFail($subscription);abort_unless($this->preference($r)->enabled&&app(PushTransport::class)->ready(),422);$id=(string)Str::uuid();PushDelivery::create(['id'=>$id,'user_id'=>$s->user_id,'subscription_id'=>$s->id,'event_key'=>'test:'.$id,'category'=>'seguridad','title'=>'BoviSoft — notificación de prueba','target'=>'/perfil','due_at'=>now('UTC')]);$result=app(\App\Services\PushDispatcher::class)->deliver($id);return response()->json(['status'=>$result,'message'=>$result==='accepted'?'El servicio push aceptó el aviso. Esto no confirma que el dispositivo lo haya mostrado.':'El aviso sigue pendiente o requiere revisar la configuración.'])->header('Cache-Control','no-store, private');}
}
