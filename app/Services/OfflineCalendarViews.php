<?php
namespace App\Services;
use App\Models\{Actividad,Animal,Finca};

final class OfflineCalendarViews
{
    public function render(Finca $farm,Animal $animal): array
    {
        $activity=(new Actividad)->forceFill(['id'=>0,'user_id'=>$farm->user_id,'finca_id'=>0,'titulo'=>'Actividad','codigo'=>'Código al sincronizar','categoria'=>'personalizada','fecha'=>today(),'estado'=>'pendiente','repeticion'=>'ninguna','zona_horaria'=>'America/Bogota','recordatorio_minutos'=>0,'version'=>1]);
        $shared=['categorias'=>ActividadService::CATEGORIES,'fincas'=>collect([$farm]),'animales'=>collect([$animal]),'potreros'=>collect(),
            'offlineTemplate'=>true,'fecha'=>today()->toDateString(),'vista'=>'mes','desde'=>today()->startOfMonth()->startOfWeek()->toDateString(),'hasta'=>today()->startOfMonth()->startOfWeek()->addDays(41)->toDateString(),'eventos'=>[],'filtros'=>[],'ocurrencia'=>today()->toDateString()];
        $views=[];
        foreach(['index','create','show','edit','index-empty','create-empty'] as $kind){$view=match($kind){'index','index-empty'=>'index','show'=>'show',default=>'form'};$views[$kind]=view('calendario.'.$view,$shared+['actividad'=>str_starts_with($kind,'create')?null:$activity])->render();}
        return ['actividades'=>$views];
    }
}
