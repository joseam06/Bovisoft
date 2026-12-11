<?php
namespace App\Services;
use App\Models\{Finca,User};
use Carbon\CarbonImmutable as Day;
use Illuminate\Support\Facades\Schema;

final class DashboardInsights {
    public function forUser(User $user,array $filters):array{
        $raw=[];$model=[];$complete=[];
        foreach(WorkspaceModules::MODELS as $module=>$class){
            if($module==='perfil')continue;if(!Schema::hasTable((new $class)->getTable()))continue;
            if($module==='actividades'){$model[$module]=[];$complete[]=$module;continue;} // CalendarEvents supplies these once below.
            if($user->isVeterinarian())$q=app(FarmAccess::class)->module($user,$module);
            else {
            $q=in_array($module,['ingresos','egresos'])?FinancialService::authorized($class,$user->id):$class::where('user_id',$user->id);
            if($module!=='fincas')$q->whereHas('finca',fn($f)=>$f->delUsuario($user->id));
            if(in_array($module,['actividades','reproduccion']))$q->withAuthorizedParents($user->id);
            if(in_array($module,['produccion','salud']))$q->whereHas('animal',fn($a)=>$a->where('user_id',$user->id)->whereHas('finca',fn($f)=>$f->delUsuario($user->id)));
            }
            if(in_array($module,['produccion','ingresos','egresos']))$q->whereBetween('fecha',[$filters['prev_desde'],$filters['hasta']]);
            // Do not load observations, photographs or prescription text into analytics.
            $common=['id','user_id','client_uuid','version','deleted_at','created_at','updated_at'];
            $fields=match($module){
                'fincas'=>['nombre','codigo','area','direccion','activa','latitud','longitud'],
                'animales'=>['finca_id','potrero_id','madre_id','padre_id','codigo','nombre','tipo','sexo','estado','fecha_nacimiento','ingreso_venta_id'],
                'potreros'=>['finca_id','codigo','nombre','estado','animales_actuales','capacidad_animales','dias_descanso','fecha_ultima_rotacion'],
                'produccion'=>['finca_id','animal_id','codigo','fecha','litros','sesion','calidad'],
                'salud'=>['finca_id','animal_id','codigo','tipo','categoria','estado','fecha_aplicacion','proxima_aplicacion','fin_carencia','dias_carencia','nombre_producto'],
                'ingresos'=>['finca_id','animal_id','codigo','fecha','monto','tipo'],
                'egresos'=>['finca_id','animal_id','salud_id','codigo','fecha','monto','categoria'],
                'reproduccion'=>['finca_id','animal_id','padre_id','codigo','tipo','fecha','resultado','dias_gestacion','fecha_control','crias','sin_servicio_registrado'],
                'actividades'=>['finca_id','animal_id','potrero_id','codigo','titulo','categoria','fecha','hora','zona_horaria','estado','repeticion','hasta','recordatorio_minutos','excepciones'],
                default=>null};
            if($fields){if($module==='animales'&&!Schema::hasColumn('animales','madre_id'))$fields=array_diff($fields,['madre_id','padre_id']);$q->select(array_merge($common,$fields));}
            $raw[$module]=$q->toBase()->get();$model[$module]=[];$complete[]=$module;
        }
        // Analytics is a small projection, not the full synchronization contract.
        $refs=[];foreach(['fincas','animales','potreros'] as $module)$refs[$module]=($raw[$module]??collect())->pluck('client_uuid','id')->all();
        foreach($raw as $module=>$rows)foreach($rows as $row){
            $value=(array)$row;$value['record_uuid']=$row->client_uuid;$value['deleted']=false;
            if(isset($value['created_at']))$value['created_at']=str_replace(' ','T',$value['created_at']);
            if($module==='fincas')$value['activa']=filter_var($row->activa,FILTER_VALIDATE_BOOLEAN);
            if($module==='reproduccion')$value['crias']=json_decode($row->crias??'[]',true)??[];
            foreach(['finca'=>'fincas','animal'=>'animales','potrero'=>'potreros'] as $field=>$parent)if(property_exists($row,$field.'_id'))$value[$field.'_uuid']=$refs[$parent][$row->{$field.'_id'}]??null;
            $model[$module][$row->client_uuid]=$value;
        }
        $sources=new CalendarReadSources($user->id,$raw['salud']??collect(),$raw['potreros']??collect(),$raw['reproduccion']??collect());
        $events=in_array('actividades',$complete,true)?app(CalendarEvents::class)->forUser($user,Day::parse($filters['today'])->subDays(30)->toDateString(),Day::parse($filters['today'])->addDays(14)->toDateString(),['_planning_only'=>true]+($filters['finca_id']?['finca_id'=>$filters['finca_id']]:[]),$sources):[];
        return ['summary'=>$this->summarize($model,$filters,$events),'fincas'=>array_values($model['fincas']??[]),'complete_modules'=>$complete];
    }
    public function summarize(array $model,array $f,array $events=[]):array{
        $today=$f['today'];$next=Day::parse($today)->addDays(14)->toDateString();$farm=$f['finca_uuid']??null;
        $rows=function($module)use($model,$farm){return array_values(array_filter($model[$module]??[],fn($r)=>!($r['deleted']??false)&&(!$farm||($module==='fincas'?$r['record_uuid']:($r['finca_uuid']??null))===$farm)));};
        $farms=$rows('fincas');$animals=array_filter($rows('animales'),fn($a)=>$a['estado']==='activo');$paddocks=$rows('potreros');$health=array_values(array_filter($rows('salud'),fn($r)=>$r['estado']!=='cancelado'));
        $in=fn($r,$from,$to,$field='fecha')=>($r[$field]??'')>=$from&&($r[$field]??'')<=$to;
        $production=$rows('produccion');$income=$rows('ingresos');$expense=$rows('egresos');$sum=fn($rows,$field='monto')=>Money::sum(array_map(fn($r)=>$r[$field]??'0',$rows));
        $current=fn($r)=>$in($r,$f['desde'],$f['hasta']);$previous=fn($r)=>$in($r,$f['prev_desde'],$f['prev_hasta']);
        $prod=$sum(array_filter($production,$current),'litros');$inc=$sum(array_filter($income,$current));$exp=$sum(array_filter($expense,$current));
        $counts=['animales'=>count($animals),'fincas'=>count($farms),'fincas_activas'=>count(array_filter($farms,fn($r)=>$r['activa'])),'potreros'=>count($paddocks),'ocupacion'=>count(array_filter($animals,fn($r)=>!empty($r['potrero_uuid']))),
            'salud'=>count(array_filter($health,fn($r)=>$in($r,$f['desde'],$f['hasta'],'fecha_aplicacion'))),'produccion'=>$prod];
        $enrichedHealth=array_map(fn($r)=>$r+['animal_nombre'=>$model['animales'][$r['animal_uuid']]['nombre']??$model['animales'][$r['animal_uuid']]['codigo']??'Animal','finca_nombre'=>$model['fincas'][$r['finca_uuid']]['nombre']??'Finca'],$health);
        $enrichedPaddocks=array_map(fn($r)=>$r+['finca_nombre'=>$model['fincas'][$r['finca_uuid']]['nombre']??'Finca'],$paddocks);
        $alerts=array_merge(AlertRules::generate($enrichedHealth,$today,$enrichedPaddocks),PlanningAlerts::fromEvents($events,$today));$rank=['critico'=>0,'urgente'=>1,'advertencia'=>2,'info'=>3];usort($alerts,fn($a,$b)=>($rank[$a['nivel']]<=>$rank[$b['nivel']])?:strcmp($a['id'],$b['id']));
        $counts['alertas']=count($alerts);$counts['carencia']=count(array_filter($health,fn($r)=>!empty($r['fin_carencia'])&&$r['fin_carencia']>=$today));$counts['proximas']=count(array_filter($health,fn($r)=>!empty($r['proxima_aplicacion'])&&$r['proxima_aplicacion']>=$today&&$r['proxima_aplicacion']<=$next));
        $sanitary=['en_tratamiento'=>count(array_unique(array_map(fn($r)=>$r['animal_uuid']??('historical:'.($r['animal_id']??$r['record_uuid'])),array_filter($health,fn($r)=>$r['estado']==='en_tratamiento')))),'vacunaciones'=>count(array_filter($health,fn($r)=>$r['tipo']==='vacunacion'&&!empty($r['proxima_aplicacion'])&&$r['proxima_aplicacion']>=$today&&$r['proxima_aplicacion']<=$next)),
            'pendientes'=>count(array_filter($health,fn($r)=>$r['tipo']==='tratamiento'&&$r['estado']==='pendiente')),'carencia'=>$counts['carencia'],'controles'=>count(array_filter($health,fn($r)=>in_array($r['tipo'],['control','revision','diagnostico'])&&!empty($r['proxima_aplicacion'])&&$r['proxima_aplicacion']>=$today&&$r['proxima_aplicacion']<=$next))];
        $histories=[];foreach($model['reproduccion']??[] as $event)if(!$event['deleted'])$histories[$event['animal_uuid']][]=$event;
        $reproductive=[];foreach($animals as $animal)if($animal['sexo']==='hembra'&&in_array($animal['tipo'],['vaca','novilla'])){$history=$histories[$animal['record_uuid']]??[];usort($history,fn($a,$b)=>[$a['fecha'],$a['id']]<=>[$b['fecha'],$b['id']]);$reproductive[]=ReproductionCycle::summarize($history,$today);}
        $gestating=count(array_filter($reproductive,fn($r)=>in_array($r['estado'],['gestante','proxima_parto'])));$known=count(array_filter($reproductive,fn($r)=>$r['estado']!=='sin_historial'));
        $rep=['elegibles'=>count($reproductive),'gestantes'=>$gestating,'vacias'=>count(array_filter($reproductive,fn($r)=>$r['estado']==='vacia')),'diagnosticos'=>count(array_filter($reproductive,fn($r)=>$r['estado']==='pendiente_diagnostico')),'proximos_partos'=>count(array_filter($reproductive,fn($r)=>$r['estado']==='proxima_parto')),'sin_historial'=>count($reproductive)-$known,'tasa'=>$known?round($gestating/$known*100,1):null,
            'partos'=>count(array_filter($rows('reproduccion'),fn($r)=>$r['tipo']==='parto'&&$current($r))),
            'nacimientos'=>array_sum(array_map(fn($r)=>count($r['crias']??[]),array_filter($rows('reproduccion'),fn($r)=>$r['tipo']==='parto'&&$current($r))))];
        $agenda=['hoy'=>[],'proximos'=>[],'vencidas'=>[]];foreach($events as $e)if(in_array($e['estado'],['pendiente','vencida']))$agenda[$e['fecha']<$today?'vencidas':($e['fecha']===$today?'hoy':'proximos')][]=$e;
        $days=(int)Day::parse($f['desde'])->diffInDays(Day::parse($f['hasta']));$keys=[];for($day=Day::parse($f['desde']);$day->toDateString()<=$f['hasta'];$day=$days>31?$day->startOfMonth()->addMonth():$day->addDay())$keys[]=$day->format($days>31?'Y-m':'Y-m-d');$keys=array_values(array_unique($keys));
        $bucket=fn($date)=>substr($date,0,$days>31?7:10);$buckets=[];foreach($keys as $key)$buckets[$key]=['litros'=>0,'ingresos'=>0,'egresos'=>0,'altas'=>0,'salud'=>0];
        foreach([[$production,'litros','litros'],[$income,'monto','ingresos'],[$expense,'monto','egresos']] as [$set,$field,$target])foreach(array_filter($set,$current) as $r)$buckets[$bucket($r['fecha'])][$target]+=Money::cents($r[$field]);
        foreach($rows('animales') as $r)if(!empty($r['created_at'])&&$in($r,$f['desde'].'T00:00:00',$f['hasta'].'T23:59:59','created_at'))$buckets[$bucket($r['created_at'])]['altas']++;
        foreach($health as $r)if($in($r,$f['desde'],$f['hasta'],'fecha_aplicacion'))$buckets[$bucket($r['fecha_aplicacion'])]['salud']++;
        $distribution=[];foreach(['vaca','ternero','toro','novilla'] as $type)$distribution[$type]=count(array_filter($animals,fn($a)=>$a['tipo']===$type));
        $farmComparison=[];foreach($farms as $r){$scope=fn($e)=>$e['finca_uuid']===$r['record_uuid']&&$current($e);$a=$sum(array_filter($income,$scope));$b=$sum(array_filter($expense,$scope));$farmComparison[]=['nombre'=>$r['nombre'],'uuid'=>$r['record_uuid'],'litros'=>$sum(array_filter($production,$scope),'litros'),'ingresos'=>$a,'egresos'=>$b,'neto'=>Money::decimal(Money::cents($a)-Money::cents($b))];}
        return ['filters'=>$f,'counts'=>$counts,'money'=>['ingresos'=>$inc,'egresos'=>$exp,'neto'=>Money::decimal(Money::cents($inc)-Money::cents($exp))],
            'previous'=>['produccion'=>$sum(array_filter($production,$previous),'litros'),'ingresos'=>$sum(array_filter($income,$previous)),'egresos'=>$sum(array_filter($expense,$previous)),'has_data'=>count(array_filter(array_merge($production,$income,$expense),$previous))>0],
            'sanitary'=>$sanitary,'reproduction'=>$rep,'agenda'=>$agenda,'alerts'=>array_slice($alerts,0,5),'distribution'=>$distribution,'buckets'=>$buckets,'farm_comparison'=>$farmComparison,'map_farms'=>$farms];
    }
}
