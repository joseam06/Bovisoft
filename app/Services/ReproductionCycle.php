<?php
namespace App\Services;
use Carbon\CarbonImmutable as Day;
use Illuminate\Validation\ValidationException;

final class ReproductionCycle {
    public const TYPES=['celo'=>'Detección de celo','monta'=>'Monta natural','inseminacion'=>'Inseminación artificial','diagnostico'=>'Diagnóstico de gestación','control'=>'Control reproductivo','parto'=>'Parto y nacimientos','aborto'=>'Aborto','destete'=>'Destete','descanso'=>'Descanso reproductivo'];
    public const STATES=['vacia'=>'Vacía','servida'=>'Servida','pendiente_diagnostico'=>'Pendiente de diagnóstico','gestante'=>'Gestante','proxima_parto'=>'Próxima al parto','posparto'=>'Posparto','descanso'=>'En descanso reproductivo','sin_historial'=>'Sin historial suficiente'];
    public static function summarize(iterable $events,?string $today=null,bool $strict=false):array {
        $today??=today()->toDateString();$state='sin_historial';$service=null;$due=null;$lastBirth=null;$births=[];$abortions=0;$diagnosis=null;
        foreach($events as $e){
            $e=is_array($e)?$e:$e->toArray();$date=substr($e['fecha'],0,10);if($date>$today)continue;
            $pregnant=in_array($state,['gestante','proxima_parto'],true);$served=in_array($state,['servida','pendiente_diagnostico'],true);$valid=true;
            switch($e['tipo']){
                case 'celo':$valid=!$pregnant&&!$served;$state='vacia';break;
                case 'monta':case 'inseminacion':$valid=!$pregnant&&!$served;$state='servida';$service=$date;$due=Day::parse($date)->addDays((int)($e['dias_gestacion']??283))->toDateString();$diagnosis=$e['fecha_control']??Day::parse($date)->addDays(30)->toDateString();break;
                case 'diagnostico':$valid=$served||$pregnant||!empty($e['sin_servicio_registrado']);$state=($e['resultado']??'')==='positivo'?'gestante':'vacia';if($state==='vacia'){$due=null;$service=null;}$diagnosis=null;break;
                case 'parto':$valid=$pregnant||$state==='sin_historial'&&!empty($e['sin_servicio_registrado']);$state='posparto';$lastBirth=$date;$births[]=$date;$service=null;$due=null;$diagnosis=null;break;
                case 'aborto':$valid=$pregnant||$state==='sin_historial'&&!empty($e['sin_servicio_registrado']);$state='vacia';$abortions++;$service=null;$due=null;$diagnosis=null;break;
                case 'destete':break; // Applied to the calf; it does not alter a dam's pregnancy state.
                case 'descanso':$valid=!$pregnant&&!$served;$state='descanso';break;
            }
            if(!$valid&&$strict)throw ValidationException::withMessages(['tipo'=>'El evento '.$e['tipo'].' del '.$date.' contradice el historial reproductivo. Revisa primero los eventos de origen.']);
        }
        if($state==='servida'&&$diagnosis&&$diagnosis<=$today)$state='pendiente_diagnostico';
        if($state==='gestante'&&$due&&Day::parse($today)->diffInDays(Day::parse($due),false)<=14)$state='proxima_parto';
        $intervals=[];foreach($births as $i=>$date)if($i)$intervals[]=(int)Day::parse($births[$i-1])->diffInDays(Day::parse($date));
        return ['estado'=>$state,'servicio'=>$service,'parto_estimado'=>$due,'diagnostico_estimado'=>$diagnosis,'dias_gestacion'=>$service?(int)Day::parse($service)->diffInDays(Day::parse($today)):null,
            'ultimo_parto'=>$lastBirth,'partos'=>count($births),'abortos'=>$abortions,'intervalo_partos'=>$intervals?array_sum($intervals)/count($intervals):null,
            'dias_abiertos'=>$lastBirth?(int)Day::parse($lastBirth)->diffInDays(Day::parse($service??$today)):null];
    }
}
