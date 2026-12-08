<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Facades\Schema;
final class PlanningAlerts {
    public function forUser(User $user):array{
        if(!Schema::hasTable('actividades'))return [];
        $today=today()->toDateString();$events=app(CalendarEvents::class)->forUser($user,today()->subDays(30)->toDateString(),today()->addDays(14)->toDateString(),['_planning_only'=>true,'_origins_only'=>true]);return self::fromEvents($events,$today);
    }
    public static function fromEvents(array $events,string $today):array{
        $alerts=[];
        foreach($events as $e){if(!in_array($e['origen'],['actividades','reproduccion'])||!in_array($e['estado'],['pendiente','vencida']))continue;
            $alerts[]=['id'=>'plan-'.$e['key'],'tipo'=>$e['categoria'],'nivel'=>$e['fecha']<$today?'urgente':'info','titulo'=>$e['titulo'],'descripcion'=>$e['fecha'].' · '.($e['hora']?:'Todo el día'),'animal'=>'Actividad ganadera','finca'=>'Consulta el registro de origen','fecha'=>implode('/',array_reverse(explode('-',$e['fecha']))),'salud_id'=>null,'url'=>$e['url'],'categoria'=>null,'icono'=>$e['categoria']==='reproduccion'?'fa-dna':'fa-calendar-days','color'=>'red'];
        }
        return $alerts;
    }
}
