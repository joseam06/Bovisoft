<?php
namespace App\Services;
use App\Models\{Animal,Finca,Potrero,Reproduccion,User};

/** Read-only presentation DTO. The encrypted Workspace and write services stay complete. */
final class ReproductionReadModel
{
    public static function presentation(array $model):array
    {
        // Missing optional attributes retain the same unknown/not-deleted
        // semantics in the presentation renderer. Never trim actual records.
        return array_map(fn($rows)=>array_map(fn($row)=>array_filter($row,fn($value,$field)=>$value!==null&&($field!=='deleted'||$value!==false),ARRAY_FILTER_USE_BOTH),$rows),$model);
    }
    public function forUser(User $user):array
    {
        $owner=$user->id;
        $farms=Finca::delUsuario($owner)->orderBy('nombre')->get(['id','client_uuid','nombre','activa']);
        $animals=Animal::where('user_id',$owner)->whereHas('finca',fn($q)=>$q->delUsuario($owner))->orderBy('codigo')
            ->get(['id','client_uuid','finca_id','madre_id','padre_id','codigo','nombre','sexo','tipo','estado','fecha_nacimiento']);
        $paddocks=Potrero::where('user_id',$owner)->whereHas('finca',fn($q)=>$q->delUsuario($owner))->get(['id','client_uuid','finca_id','nombre','estado']);
        $events=Reproduccion::where('user_id',$owner)->withAuthorizedParents($owner)->whereHas('finca',fn($q)=>$q->delUsuario($owner))->orderBy('fecha')->orderBy('id')
            ->get(['id','client_uuid','version','codigo','finca_id','animal_id','padre_id','tipo','fecha','resultado','dias_gestacion','fecha_control','crias','observaciones','sin_servicio_registrado']);
        $farmIds=$farms->pluck('client_uuid','id');$animalIds=$animals->pluck('client_uuid','id');
        $basic=fn($row)=>['id'=>$row->id,'record_uuid'=>$row->client_uuid,'deleted'=>false];
        $model=['fincas'=>$farms->map(fn($r)=>$basic($r)+['nombre'=>$r->nombre,'activa'=>$r->activa])->all(),
            'animales'=>$animals->map(fn($r)=>$basic($r)+['finca_uuid'=>$farmIds[$r->finca_id]??null,'madre_uuid'=>$animalIds[$r->madre_id]??null,'padre_uuid'=>$animalIds[$r->padre_id]??null,'codigo'=>$r->codigo,'nombre'=>$r->nombre,'sexo'=>$r->sexo,'tipo'=>$r->tipo,'estado'=>$r->estado,'fecha_nacimiento'=>$r->getRawOriginal('fecha_nacimiento')])->all(),
            'potreros'=>$paddocks->map(fn($r)=>$basic($r)+['finca_uuid'=>$farmIds[$r->finca_id]??null,'nombre'=>$r->nombre,'estado'=>$r->estado])->all(),
            'reproduccion'=>$events->map(function($r)use($basic,$farmIds,$animalIds){$value=$basic($r)+['version'=>(int)$r->version,'finca_uuid'=>$farmIds[$r->finca_id]??null,'animal_uuid'=>$animalIds[$r->animal_id]??null,'padre_uuid'=>$animalIds[$r->padre_id]??null];foreach(['codigo','tipo','fecha','resultado','dias_gestacion','fecha_control','observaciones'] as $field)$value[$field]=$r->getRawOriginal($field);return $value+['crias'=>$r->crias??[],'sin_servicio_registrado'=>(bool)$r->sin_servicio_registrado];})->all()];
        return ['fincas'=>$farms,'animales'=>$animals,'model'=>$model];
    }
}
