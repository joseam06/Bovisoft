<?php
namespace App\Services;
use App\Models\{Actividad,Finca,User};
use Carbon\CarbonImmutable as Day;

final class CalendarEvents
{
    public static function dates(Actividad $activity,Day $from,Day $to): array
    {
        $start=Day::parse($activity->fecha)->startOfDay();$end=$activity->hasta?Day::parse($activity->hasta)->startOfDay():$start;
        if($activity->repeticion==='ninguna')return $start->betweenIncluded($from,$to)?[$start->toDateString()]:[];
        $first=$from->max($start);$last=$to->min($end);if($last->lessThan($first))return [];
        $dates=[];
        if($activity->repeticion==='mensual') {
            for($month=$first->startOfMonth();$month->lessThanOrEqualTo($last);$month=$month->addMonth()) {
                $day=$month->day(min($start->day,$month->daysInMonth));
                if($day->betweenIncluded($first,$last))$dates[]=$day->toDateString();
            }
        } else {
            $step=$activity->repeticion==='semanal'?7:1;
            $distance=(int)$start->diffInDays($first);$offset=($step-$distance%$step)%$step;
            for($day=$first->addDays($offset);$day->lessThanOrEqualTo($last);$day=$day->addDays($step))$dates[]=$day->toDateString();
        }
        return $dates;
    }
    public static function occursOn(Actividad $activity,string $date): bool
    { $day=Day::parse($date)->startOfDay();return in_array($date,self::dates($activity,$day,$day),true); }

    public function forUser(User $user,string $from,string $to,array $filters=[],?CalendarReadSources $sources=null): array
    {
        abort_unless(!$sources||$sources->owner===$user->id,403);
        $first=Day::parse($from)->startOfDay();$last=Day::parse($to)->startOfDay();$today=Day::today(config('app.timezone','America/Bogota'))->toDateString();$events=[];
        $zoneToday=[];
        $push=function(string $origin,object $row,string $date,string $title,string $category,string $status='pendiente',?string $time=null)use(&$events,&$zoneToday,$filters,$today){
            if($status==='pendiente'){
                if($row instanceof Actividad){$localToday=$zoneToday[$row->zona_horaria]??=Day::today($row->zona_horaria)->toDateString();$past=$date<$localToday||$date===$localToday&&Day::parse($date.' '.($time?:'23:59'),$row->zona_horaria)->isPast();}
                else $past=$date<$today;
                if($past)$status='vencida';
            }
            if(!empty($filters['finca_id'])&&(int)$row->finca_id!==(int)$filters['finca_id']
                ||!empty($filters['animal_id'])&&(int)($row->animal_id??0)!==(int)$filters['animal_id']
                ||!empty($filters['potrero_id'])&&(int)($row->potrero_id??0)!==(int)$filters['potrero_id']
                ||!empty($filters['categoria'])&&$category!==$filters['categoria']
                ||!empty($filters['estado'])&&$status!==$filters['estado'])return;
            $module=explode(':',$origin)[0];$custom=$module==='actividades';
            $path=match($module){'ingresos','egresos'=>'/finanzas/'.$module.'/'.$row->id,default=>'/'.$module.'/'.$row->id};
            $events[]=['key'=>$origin.':'.$row->client_uuid.':'.$date,'titulo'=>$title,'fecha'=>$date,'hora'=>$time,'categoria'=>$category,'estado'=>$status,
                'finca_id'=>$row->finca_id,'animal_id'=>$row->animal_id??null,'potrero_id'=>$row->potrero_id??null,'origen'=>$module,'editable'=>$custom,
                'url'=>$custom?'/calendario/'.$row->id.'?ocurrencia='.$date:$path,'id'=>$row->id,'record_uuid'=>$row->client_uuid,
                'zona_horaria'=>$custom?$row->zona_horaria:null,'recordatorio_minutos'=>$custom?$row->recordatorio_minutos:null];
        };
        $owned=function($class)use($user,$filters){$module=array_search($class,WorkspaceModules::MODELS,true);$query=app(FarmAccess::class)->module($user,$module);foreach(['finca_id','animal_id'] as $field)if(!empty($filters[$field])&&($field!=='animal_id'||$class!==\App\Models\Potrero::class))$query->where($field,$filters[$field]);return $query;};
        $activities=$owned(Actividad::class)->whereDate('fecha','<=',$to)->where(fn($q)=>$q->whereDate('fecha','>=',$from)->orWhere(fn($q)=>$q->where('repeticion','!=','ninguna')->whereDate('hasta','>=',$from)))->get();
        foreach($activities as $a)foreach(self::dates($a,$first,$last) as $date)$push('actividades',$a,$date,$a->titulo,$a->categoria,$a->estado==='cancelada'?'cancelada':($a->excepciones[$date]??$a->estado),$a->hora);
        if($sources||\Illuminate\Support\Facades\Schema::hasTable('reproducciones')){
            if($sources){$history=$sources->history->filter(fn($r)=>(empty($filters['finca_id'])||(int)$r->finca_id===(int)$filters['finca_id'])&&(empty($filters['animal_id'])||(int)$r->animal_id===(int)$filters['animal_id']))->all();usort($history,fn($a,$b)=>[$a->fecha,$a->id]<=>[$b->fecha,$b->id]);$history=collect($history);}
            else $history=$owned(\App\Models\Reproduccion::class)->select(['id','client_uuid','finca_id','animal_id','tipo','fecha','fecha_control','resultado','dias_gestacion','sin_servicio_registrado'])->orderBy('fecha')->orderBy('id')->toBase()->get();
            foreach($history as $row){$date=substr($row->fecha,0,10);if($date>=$from&&$date<=$to)$push('reproduccion',$row,$date,ReproductionCycle::TYPES[$row->tipo],'reproduccion','completada');$date=$row->fecha_control?substr($row->fecha_control,0,10):null;if($date&&$date>=$from&&$date<=$to)$push('reproduccion:control',$row,$date,'Control reproductivo programado','reproduccion');}
            $currentAnimals=$user->isVeterinarian()?app(FarmAccess::class)->records(\App\Models\Animal::query(),$user)->whereIn('id',$history->pluck('animal_id')->unique())->pluck('id')->all():null;
            foreach($history->groupBy('animal_id') as $animalId=>$cycleEvents){if($currentAnimals!==null&&!in_array($animalId,$currentAnimals))continue;$state=ReproductionCycle::summarize($cycleEvents->map(fn($event)=>(array)$event));$row=$cycleEvents->last();foreach(['parto_estimado'=>'Parto estimado','diagnostico_estimado'=>'Diagnóstico de gestación sugerido'] as $field=>$title){$date=$state[$field];if($date&&$date>=$from&&$date<=$to&&($field!=='diagnostico_estimado'||!$cycleEvents->contains(fn($e)=>$e->fecha_control===$date)))$push('reproduccion:'.$field,$row,$date,$title.' (estimación)','reproduccion');}}
        }
        if(empty($filters['_origins_only'])){
        $health=$sources?$sources->health->filter(fn($row)=>$row->estado!=='cancelado'):$owned(\App\Models\Salud::class)->where('estado','!=','cancelado')->where(function($q)use($from,$to){foreach(['fecha_aplicacion','proxima_aplicacion','fin_carencia'] as $field)$q->orWhereBetween($field,[$from,$to]);})->select(['id','client_uuid','finca_id','animal_id','tipo','nombre_producto','fecha_aplicacion','proxima_aplicacion','fin_carencia'])->toBase()->get();
        foreach($health as $row)foreach(['fecha_aplicacion'=>'Registro sanitario','proxima_aplicacion'=>'Próxima aplicación','fin_carencia'=>'Fin de carencia'] as $field=>$title){$date=$row->$field?substr($row->$field,0,10):null;if($date&&$date>=$from&&$date<=$to)$push('salud:'.$field,$row,$date,$title.': '.($row->nombre_producto?:$row->tipo),'sanidad',$field==='fecha_aplicacion'||$field==='fin_carencia'&&$date<$today?'completada':'pendiente');}
        $paddocks=$sources?$sources->paddocks->filter(fn($row)=>$row->estado==='activo'&&$row->fecha_ultima_rotacion):$owned(\App\Models\Potrero::class)->where('estado','activo')->whereNotNull('fecha_ultima_rotacion')->select(['id','client_uuid','finca_id','nombre','dias_descanso','fecha_ultima_rotacion'])->toBase()->get();
        foreach($paddocks as $source){$row=clone $source;if(!$row->dias_descanso)continue;$date=Day::parse($row->fecha_ultima_rotacion)->addDays($row->dias_descanso)->toDateString();if($date>=$from&&$date<=$to){$row->potrero_id=$row->id;$push('potreros:rotacion',$row,$date,'Rotación: '.$row->nombre,'rotacion');}}
        }
        if(empty($filters['_planning_only'])){
            foreach($owned(\App\Models\Produccion::class)->whereBetween('fecha',[$from,$to])->get() as $row)$push('produccion',$row,$row->fecha->format('Y-m-d'),'Producción: '.$row->litros.' L','produccion','completada');
            foreach(['ingresos'=>\App\Models\Ingreso::class,'egresos'=>\App\Models\Egreso::class] as $module=>$class)foreach(FinancialService::authorized($class,$user)->whereBetween('fecha',[$from,$to])->get() as $row)$push($module,$row,$row->fecha->format('Y-m-d'),($module==='ingresos'?'Ingreso registrado: ':'Egreso registrado: ').$row->codigo,'finanzas','completada');
        }
        usort($events,fn($a,$b)=>[$a['fecha'],$a['hora']??'',$a['key']]<=>[$b['fecha'],$b['hora']??'',$b['key']]);
        return $events;
    }
}
