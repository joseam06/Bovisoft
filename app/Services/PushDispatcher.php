<?php
namespace App\Services;
use App\Models\{PushDelivery,PushPreference,PushSubscription};
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\{Facades\DB,Str};

final class PushDispatcher {
    public function __construct(private PushTransport $transport,private PushPlanner $planner){}
    public function run():array{
        if(!$this->transport->ready())return ['status'=>'not_configured'];
        $lease=(string)Str::uuid();$clock=Time::now('UTC');
        $cursor=DB::transaction(function()use($lease,$clock){DB::table('push_dispatch_state')->insertOrIgnore(['name'=>'reminders','last_user_id'=>0]);$row=DB::table('push_dispatch_state')->where('name','reminders')->lockForUpdate()->first();if($row->lease_until&&Time::parse($row->lease_until,'UTC')->gt($clock))return null;DB::table('push_dispatch_state')->where('name','reminders')->update(['lease_uuid'=>$lease,'lease_until'=>$clock->addSeconds(120)->format('Y-m-d H:i:s')]);return (int)$row->last_user_id;});
        if($cursor===null)return ['status'=>'busy'];
        $start=microtime(true);$planned=0;$results=[];
        try{
            $query=fn()=>PushPreference::where('enabled',true)->whereIn('user_id',PushSubscription::whereNull('revoked_at')->select('user_id'))->orderBy('user_id');
            $users=$query()->where('user_id','>',$cursor)->limit(20)->get();if($users->isEmpty())$users=$query()->limit(20)->get();
            foreach($users as $p){if(microtime(true)-$start>config('push.max_runtime_seconds'))break;$planned+=$this->planner->plan($p,$start+config('push.max_runtime_seconds'));DB::table('push_dispatch_state')->where('name','reminders')->where('lease_uuid',$lease)->update(['last_user_id'=>$p->user_id]);}
            $ids=PushDelivery::where('due_at','<=',Time::now('UTC')->format('Y-m-d H:i:s'))->where(fn($q)=>$q->where('status','pending')->orWhere(fn($q)=>$q->where('status','sending')->where('lease_until','<',Time::now('UTC')->format('Y-m-d H:i:s'))))->orderBy('due_at')->limit(config('push.batch_size'))->pluck('id');
            foreach($ids as $id){if(microtime(true)-$start>config('push.max_runtime_seconds'))break;$status=$this->deliver($id);$results[$status]=($results[$status]??0)+1;}
            return ['status'=>'processed','planned'=>$planned,'results'=>$results];
        }finally{DB::table('push_dispatch_state')->where('name','reminders')->where('lease_uuid',$lease)->update(['lease_uuid'=>null,'lease_until'=>null]);}
    }
    public function deliver(string $id):string{
        if(!$this->transport->ready())return 'not_configured';$claim=(string)Str::uuid();
        $work=DB::transaction(function()use($id,$claim){
            $d=PushDelivery::lockForUpdate()->findOrFail($id);$now=Time::now('UTC');
            if(!in_array($d->status,['pending','sending'])||$d->due_at->gt($now)||$d->status==='sending'&&$d->lease_until?->gt($now))return null;
            $p=PushPreference::where('user_id',$d->user_id)->first();$s=PushSubscription::where('user_id',$d->user_id)->find($d->subscription_id);
            if(!$p?->enabled||!$s||$s->revoked_at||!in_array($d->category,$p->categories,true)&&!str_starts_with($d->event_key,'test:')){$d->status='cancelled';$d->save();return null;}
            if(!str_starts_with($d->event_key,'test:')){$next=PushSchedule::nextAllowed($now,$p,false);if($next->gt($now)){$d->due_at=$next;$d->status='pending';$d->save();return null;}}
            if($d->attempts>=config('push.max_attempts')){$d->status='failed';$d->last_error='retry_limit';$d->save();return null;}
            $event=$this->planner->current($d,$p);if(!$event){$d->status='cancelled';$d->save();return null;}
            if(isset($event['fecha'])){
                $eventAt=Time::parse($event['fecha'].' '.($event['hora']??$p->preferred_time??'09:00'),$event['zona_horaria']??$p->timezone);
                $lead=$event['editable']?(int)($event['recordatorio_minutos']??0):$p->lead_minutes;$due=PushSchedule::nextAllowed($eventAt->subMinutes($lead),$p);
                if($due->gt($now)){$d->due_at=$due;$d->status='pending';$d->save();return null;}
            }
            $d->fill(['status'=>'sending','claim_uuid'=>$claim,'lease_until'=>$now->addSeconds(120),'attempts'=>$d->attempts+1])->save();
            return [$d,$s,['id'=>$d->id,'account_id'=>(string)$d->user_id,'title'=>$p->discreet?'BoviSoft — tienes un recordatorio':mb_substr($event['titulo'],0,160),'body'=>$p->discreet?'Abre BoviSoft para revisar tus actividades.':'Consulta los detalles en BoviSoft.','url'=>$event['url']]];
        });
        if(!$work)return PushDelivery::findOrFail($id)->status;
        [$delivery,$subscription,$payload]=$work;
        try{$report=$this->transport->send($subscription,$payload);}catch(\Throwable){$report=['accepted'=>false,'expired'=>false,'status'=>0];}
        return DB::transaction(function()use($id,$claim,$report,$subscription){$d=PushDelivery::lockForUpdate()->findOrFail($id);if($d->claim_uuid!==$claim)return $d->status;
            if($report['accepted']){$d->status='accepted';$d->accepted_at=Time::now('UTC');$d->last_error=null;$subscription->last_accepted_at=now();$subscription->save();}
            elseif($report['expired']){$d->status='expired';$d->last_error='subscription_expired';$subscription->revoked_at=now();$subscription->save();}
            elseif($report['status']>=400&&$report['status']<500&&!in_array($report['status'],[408,429])){$d->status='failed';$d->last_error='provider_rejected';}
            else{$d->status=$d->attempts>=config('push.max_attempts')?'failed':'pending';$d->last_error=$report['status']?'provider_retry':'network_or_unknown';$d->due_at=Time::now('UTC')->addSeconds(min(3600,30*(2**min($d->attempts,7))));}
            $d->claim_uuid=null;$d->lease_until=null;$d->save();return $d->status;
        });
    }
    public function security(int $owner,string $event):void{
        if(!config('push.enabled')||!\Illuminate\Support\Facades\Schema::hasTable('push_preferences'))return;
        $p=PushPreference::where('user_id',$owner)->where('enabled',true)->first();if(!$p||!in_array('seguridad',$p->categories,true))return;$key='security:'.$event;
        foreach(PushSubscription::where('user_id',$owner)->whereNull('revoked_at')->get() as $s)PushDelivery::firstOrCreate(['subscription_id'=>$s->id,'event_key'=>$key],['id'=>(string)Str::uuid(),'user_id'=>$owner,'category'=>'seguridad','title'=>'BoviSoft — cambio de seguridad en tu cuenta','target'=>'/perfil','due_at'=>Time::now('UTC')]);
    }
}
