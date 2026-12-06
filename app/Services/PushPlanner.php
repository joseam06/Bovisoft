<?php
namespace App\Services;
use App\Models\{PushDelivery,PushPreference,PushSubscription,User};
use Carbon\CarbonImmutable as Time;
use Illuminate\Support\Str;

final class PushPlanner {
    public function events(User $user,string $from,string $to):array{return app(CalendarEvents::class)->forUser($user,$from,$to,['_planning_only'=>true]);}
    public static function relevant(array $e):bool{return in_array($e['estado'],['pendiente','vencida'])||str_starts_with($e['key'],'salud:fin_carencia:');}
    public function plan(PushPreference $p,?float $deadline=null):int{
        $user=User::find($p->user_id);if(!$user||!$p->enabled)return 0;
        $today=Time::now($p->timezone)->startOfDay();$through=Time::parse($p->planned_through??$today->subDay()->toDateString(),$p->timezone);
        $from=$through->lt($today->subDay())?$through->addDay():$today->subDay();$to=$from->addDays(30)->min($today->addDays(8));
        // Revisit the current window for edits/newly-synchronized activities;
        // advance an old cursor in bounded batches after a prolonged interruption.
        $windows=[[$from,$to]];if($to->lt($today))$windows[]=[$today->subDay(),$today->addDays(8)];
        $subscriptions=PushSubscription::where('user_id',$p->user_id)->whereNull('revoked_at')->get();$count=0;
        foreach($windows as [$first,$last])foreach($this->events($user,$first->toDateString(),$last->toDateString()) as $e){
            if($deadline!==null&&microtime(true)>$deadline)return $count;
            if(!self::relevant($e)||!in_array($e['categoria'],$p->categories,true))continue;
            $zone=$e['zona_horaria']??$p->timezone;$eventAt=Time::parse($e['fecha'].' '.($e['hora']??$p->preferred_time??'09:00'),$zone);
            $lead=$e['editable']?(int)($e['recordatorio_minutos']??0):$p->lead_minutes;$due=PushSchedule::nextAllowed($eventAt->subMinutes($lead),$p);
            foreach($subscriptions as $s){$delivery=PushDelivery::firstOrCreate(['subscription_id'=>$s->id,'event_key'=>$e['key']],['id'=>(string)Str::uuid(),'user_id'=>$p->user_id,'category'=>$e['categoria'],'title'=>mb_substr($e['titulo'],0,160),'target'=>$e['url'],'event_date'=>$e['fecha'],'due_at'=>$due]);
                if($delivery->wasRecentlyCreated)$count++;
                elseif(in_array($delivery->status,['pending','failed','cancelled'])&&$delivery->attempts===0)$delivery->fill(['due_at'=>$due,'title'=>mb_substr($e['titulo'],0,160),'target'=>$e['url'],'status'=>'pending'])->save();
            }
        }
        $p->planned_through=$to->max($through)->toDateString();$p->save();return $count;
    }
    public function current(PushDelivery $d,PushPreference $p):?array{
        if(str_starts_with($d->event_key,'test:')||str_starts_with($d->event_key,'security:'))return ['titulo'=>$d->title,'url'=>$d->target];
        $date=$d->event_date?->format('Y-m-d');if(!$date)return null;$user=User::find($d->user_id);if(!$user)return null;
        foreach($this->events($user,$date,$date) as $event)if($event['key']===$d->event_key&&self::relevant($event)&&in_array($event['categoria'],$p->categories,true))return $event;
        return null;
    }
}
