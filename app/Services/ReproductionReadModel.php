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
        $access=app(FarmAccess::class);
        $farms=$access->farms($user)->orderBy('nombre')->get(['id','client_uuid','nombre','activa']);
        $animals=$access->records(Animal::query(),$user)->orderBy('codigo')
            ->get(['id','client_uuid','finca_id','madre_id','padre_id','codigo','nombre','sexo','tipo','estado','fecha_nacimiento']);
        $paddocks=$access->records(Potrero::query(),$user)->get(['id','client_uuid','finca_id','nombre','estado']);
        $events=$access->module($user,'reproduccion')->orderBy('fecha')->orderBy('id')
            ->get(['id','client_uuid','version','codigo','finca_id','animal_id','padre_id','tipo','fecha','resultado','dias_gestacion','fecha_control','crias','observaciones','sin_servicio_registrado']);
        $farmIds=$farms->pluck('client_uuid','id');$animalIds=$animals->pluck('client_uuid','id');
        $historical=[];
        if($user->isVeterinarian()){
            // Only identity references from already-authorized events. No current
            // name, sex, status, genealogy or farm of an unassigned animal.
            $missing=$events->pluck('animal_id')->merge($events->pluck('padre_id'))->filter()->unique()->diff($animals->pluck('id'));
            if($missing->isNotEmpty())foreach(Animal::whereIn('id',$missing)->get(['id','client_uuid']) as $reference){
                $animalIds[$reference->id]=$reference->client_uuid;
                $historical[]=['id'=>$reference->id,'record_uuid'=>$reference->client_uuid,'historical_reference'=>true,'nombre'=>'Animal fuera de tus fincas asignadas','codigo'=>'Referencia histórica'];
            }
        }
        $basic=fn($row)=>['id'=>$row->id,'record_uuid'=>$row->client_uuid,'deleted'=>false];
        $model=['fincas'=>$farms->map(fn($r)=>$basic($r)+['nombre'=>$r->nombre,'activa'=>$r->activa])->all(),
            'animales'=>$animals->map(fn($r)=>$basic($r)+['finca_uuid'=>$farmIds[$r->finca_id]??null,'madre_uuid'=>$animalIds[$r->madre_id]??null,'padre_uuid'=>$animalIds[$r->padre_id]??null,'codigo'=>$r->codigo,'nombre'=>$r->nombre,'sexo'=>$r->sexo,'tipo'=>$r->tipo,'estado'=>$r->estado,'fecha_nacimiento'=>$r->getRawOriginal('fecha_nacimiento')])->all(),
            'potreros'=>$paddocks->map(fn($r)=>$basic($r)+['finca_uuid'=>$farmIds[$r->finca_id]??null,'nombre'=>$r->nombre,'estado'=>$r->estado])->all(),
            'reproduccion'=>$events->map(function($r)use($basic,$farmIds,$animalIds){$value=$basic($r)+['version'=>(int)$r->version,'finca_uuid'=>$farmIds[$r->finca_id]??null,'animal_uuid'=>$animalIds[$r->animal_id]??null,'padre_uuid'=>$animalIds[$r->padre_id]??null];foreach(['codigo','tipo','fecha','resultado','dias_gestacion','fecha_control','observaciones'] as $field)$value[$field]=$r->getRawOriginal($field);return $value+['crias'=>$r->crias??[],'sin_servicio_registrado'=>(bool)$r->sin_servicio_registrado];})->all()];
        if($historical)$model['animales']=array_merge($model['animales'],$historical);
        return ['fincas'=>$farms,'animales'=>$animals,'model'=>$model];
    }
}
