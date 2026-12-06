<?php
namespace App\Services;
use App\Models\{Animal,Finca,Potrero,Reproduccion,User};
use Illuminate\Support\{Facades\Validator,Str};
use Illuminate\Validation\{Rule,ValidationException};

final class ReproductionService {
    public function write(User $user,string $type,array $input,?Reproduccion $record,?string $uuid):Reproduccion {
        // WorkspaceJournal serializes writes per owner. Lock the animal as well for direct domain callers.
        if($type==='delete'){
            if($record->crias)throw ValidationException::withMessages(['crias'=>'El parto tiene fichas de crías. Conserva la trazabilidad y corrige sus observaciones; no se elimina junto con los animales.']);
            $animal=Animal::where('user_id',$user->id)->lockForUpdate()->findOrFail($record->animal_id);$record->delete();$this->checkHistory($user,$animal);return $record;
        }
        foreach(['animal','padre'] as $field)if(array_key_exists($field.'_uuid',$input)){
            Validator::make($input,[$field.'_uuid'=>($field==='animal'?'required':'nullable').'|uuid'])->validate();
            $input[$field.'_id']=empty($input[$field.'_uuid'])?null:Animal::where('user_id',$user->id)->where('client_uuid',strtolower($input[$field.'_uuid']))->lockForUpdate()->firstOrFail()->id;
        }
        $data=Validator::make($input,['finca_id'=>'required|integer|min:1','animal_id'=>'required|integer|min:1','padre_id'=>'nullable|integer|min:1',
            'tipo'=>['required',Rule::in(array_keys(ReproductionCycle::TYPES))],'fecha'=>'required|date_format:Y-m-d|before_or_equal:today',
            'resultado'=>'nullable|in:positivo,negativo','sin_servicio_registrado'=>'sometimes|boolean','dias_gestacion'=>'required|integer|between:240,310','fecha_control'=>'nullable|date_format:Y-m-d|after_or_equal:fecha',
            'observaciones'=>'nullable|string|max:20000','crias'=>'nullable|array|max:10','crias.*'=>'array:record_uuid,numero,nombre,sexo,raza,peso_actual,potrero_uuid',
            'crias.*.record_uuid'=>'required|uuid|distinct','crias.*.numero'=>'nullable|string|max:100','crias.*.nombre'=>'nullable|string|max:255','crias.*.sexo'=>'required|in:macho,hembra',
            'crias.*.raza'=>'nullable|string|max:100','crias.*.peso_actual'=>'nullable|numeric|between:0,9999.99','crias.*.potrero_uuid'=>'nullable|uuid'])->validate();
        $farm=Finca::delUsuario($user->id)->lockForUpdate()->findOrFail($data['finca_id']);
        $animal=Animal::where('user_id',$user->id)->whereHas('finca',fn($q)=>$q->delUsuario($user->id))->lockForUpdate()->findOrFail($data['animal_id']);
        if($data['tipo']!=='destete'&&($animal->sexo!=='hembra'||!in_array($animal->tipo,['vaca','novilla'],true)))throw ValidationException::withMessages(['animal_id'=>'Selecciona una hembra reproductora (vaca o novilla); los destetes se registran sobre la cría.']);
        $data['sin_servicio_registrado']??=false;
        if($data['sin_servicio_registrado']&&!in_array($data['tipo'],['diagnostico','parto','aborto'],true))throw ValidationException::withMessages(['sin_servicio_registrado'=>'El registro inicial sin servicio se utiliza únicamente en diagnóstico, parto o aborto.']);
        if($record&&($record->animal_id!==$animal->id||$record->finca_id!==$farm->id))throw ValidationException::withMessages(['animal_id'=>'El animal y la finca originales se conservan.']);
        if((!$record||$record->fecha->format('Y-m-d')!==$data['fecha'])&&(!$farm->activa||$animal->estado!=='activo'||$animal->finca_id!==$farm->id))throw ValidationException::withMessages(['fecha'=>'Para registrar o reprogramar, el animal debe estar activo en la finca seleccionada. Conserva la fecha del historial trasladado.']);
        if($animal->fecha_nacimiento&&$animal->fecha_nacimiento->format('Y-m-d')>$data['fecha'])throw ValidationException::withMessages(['fecha'=>'El evento no puede ocurrir antes del nacimiento del animal.']);
        if(!empty($data['padre_id'])){$father=Animal::where('user_id',$user->id)->whereHas('finca',fn($q)=>$q->delUsuario($user->id))->lockForUpdate()->findOrFail($data['padre_id']);if($father->sexo!=='macho'||$father->id===$animal->id||$father->fecha_nacimiento&&$father->fecha_nacimiento->format('Y-m-d')>$data['fecha'])throw ValidationException::withMessages(['padre_id'=>'El padre debe ser un macho autorizado nacido antes del evento.']);}
        if($data['tipo']==='diagnostico'&&empty($data['resultado']))throw ValidationException::withMessages(['resultado'=>'Indica el resultado del diagnóstico.']);
        if($data['tipo']!=='diagnostico')$data['resultado']=null;
        $children=$data['crias']??[];unset($data['crias']);
        if($children&&$data['tipo']!=='parto')throw ValidationException::withMessages(['crias'=>'Solo un parto permite registrar fichas de crías.']);
        if($record?->crias&&($data['tipo']!==$record->tipo||$data['fecha']!==$record->fecha->format('Y-m-d')||($data['padre_id']??null)!==$record->padre_id))throw ValidationException::withMessages(['crias'=>'El parto tiene crías vinculadas; conserva tipo, fecha y parentesco para mantener su trazabilidad.']);
        if($record&&$children)throw ValidationException::withMessages(['crias'=>'Las crías se crean al registrar el parto; no se vuelven a crear al editar.']);
        if(!$record){$record=new Reproduccion(['user_id'=>$user->id,'codigo'=>app(WorkspaceJournal::class)->nextCode('reproduccion')]);$record->client_uuid=$uuid??(string)Str::uuid();}
        $record->fill($data);
        $history=Reproduccion::where('user_id',$user->id)->where('animal_id',$animal->id)->when($record->exists,fn($q)=>$q->whereKeyNot($record->id))->get();
        $candidate=$record->replicate();$candidate->id=$record->id??PHP_INT_MAX;$history->push($candidate);
        ReproductionCycle::summarize($history->sortBy(fn($e)=>$e->fecha->format('Y-m-d').str_pad((string)$e->id,20,'0',STR_PAD_LEFT)),strict:true);
        if($children){$linked=[];foreach($children as $child){
            if(Animal::withTrashed()->where('client_uuid',$child['record_uuid'])->exists())throw ValidationException::withMessages(['crias'=>'Una cría ya fue registrada. Revisa su ficha antes de continuar.']);
            $paddock=empty($child['potrero_uuid'])?null:Potrero::where('user_id',$user->id)->where('finca_id',$farm->id)->where('client_uuid',$child['potrero_uuid'])->lockForUpdate()->firstOrFail();
            $baby=app(WorkspaceRecords::class)->write($user,'animales','create',array_intersect_key($child,array_flip(['numero','nombre','sexo','raza','peso_actual']))+['tipo'=>'ternero','estado'=>'activo','fecha_nacimiento'=>$data['fecha'],'finca_id'=>$farm->id,'potrero_id'=>$paddock?->id,'madre_id'=>$animal->id,'padre_id'=>$data['padre_id']??null],null,strtolower($child['record_uuid']));
            $linked[]=$child+['finca_uuid'=>$farm->client_uuid,'madre_uuid'=>$animal->client_uuid,'padre_uuid'=>isset($father)?$father->client_uuid:null,'fecha_nacimiento'=>$data['fecha']];
        }$record->crias=$linked;}
        $record->save();
        return $record;
    }
    public function checkHistory(User $user,Animal $animal):array {return ReproductionCycle::summarize(Reproduccion::where('user_id',$user->id)->where('animal_id',$animal->id)->orderBy('fecha')->orderBy('id')->get(),strict:true);}
}
