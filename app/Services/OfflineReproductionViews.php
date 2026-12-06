<?php
namespace App\Services;
use App\Models\{Animal,Finca,Reproduccion};
final class OfflineReproductionViews {
    public function render(Finca $farm,Animal $animal):array {
        $record=(new Reproduccion)->forceFill(['id'=>0,'user_id'=>$farm->user_id,'finca_id'=>0,'animal_id'=>0,'codigo'=>'Código al sincronizar','tipo'=>'celo','fecha'=>today(),'dias_gestacion'=>283,'version'=>1]);
        $shared=['fincas'=>collect([$farm]),'animales'=>collect([$animal]),'tipos'=>ReproductionCycle::TYPES,'estados'=>ReproductionCycle::STATES,'model'=>null,'offlineTemplate'=>true];$views=[];
        foreach(['index','create','show','edit','index-empty','create-empty'] as $kind){$view=match($kind){'index','index-empty'=>'index','show'=>'show',default=>'form'};$views[$kind]=view('reproduccion.'.$view,$shared+['registro'=>str_starts_with($kind,'create')?null:$record])->render();}
        return ['reproduccion'=>$views];
    }
}
