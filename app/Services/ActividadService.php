<?php
namespace App\Services;
use App\Models\{Actividad,Animal,Finca,Potrero,User};
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\{Rule,ValidationException};

final class ActividadService
{
    public const CATEGORIES=['sanidad'=>'Sanidad','reproduccion'=>'Reproducción','produccion'=>'Producción','movimiento'=>'Movimientos','rotacion'=>'Rotación','finanzas'=>'Finanzas','pesaje'=>'Pesajes','personalizada'=>'Personalizada'];

    public function write(User $user,string $type,array $input,?Actividad $record=null,?string $uuid=null): Actividad
    {
        if($type==='delete'){$record->delete();return $record;}
        foreach(['animal'=>Animal::class,'potrero'=>Potrero::class] as $name=>$class) {
            $field=$name.'_uuid';
            if(array_key_exists($field,$input)) {
                Validator::make($input,[$field=>'nullable|uuid'])->validate();
                $input[$name.'_id']=empty($input[$field])?null:$class::where('user_id',$user->id)->where('client_uuid',$input[$field])->lockForUpdate()->firstOrFail()->id;
            }
        }
        $data=Validator::make($input,[
            'titulo'=>'required|string|max:160','categoria'=>['required',Rule::in(array_keys(self::CATEGORIES))],
            'finca_id'=>'required|integer|min:1','animal_id'=>'nullable|integer|min:1','potrero_id'=>'nullable|integer|min:1',
            'fecha'=>'required|date_format:Y-m-d','hora'=>'nullable|date_format:H:i','zona_horaria'=>'required|timezone:all',
            'estado'=>'required|in:pendiente,completada,cancelada','repeticion'=>'required|in:ninguna,diaria,semanal,mensual',
            'hasta'=>'nullable|required_unless:repeticion,ninguna|date_format:Y-m-d|after_or_equal:fecha',
            'recordatorio_minutos'=>'required|integer|between:0,10080','observaciones'=>'nullable|string|max:20000',
            'ocurrencia_fecha'=>'sometimes|date_format:Y-m-d','estado_ocurrencia'=>'required_with:ocurrencia_fecha|in:pendiente,completada,cancelada',
            'excepciones'=>'prohibited','origen'=>'prohibited',
        ])->validate();
        if(!empty($data['hora'])) {
            $local=\Carbon\CarbonImmutable::createFromFormat('!Y-m-d H:i',$data['fecha'].' '.$data['hora'],$data['zona_horaria']);
            if($local->format('Y-m-d H:i')!==$data['fecha'].' '.$data['hora'])throw ValidationException::withMessages(['hora'=>'Esa hora no existe en la zona horaria seleccionada. Elige otra hora.']);
        }
        $farm=Finca::delUsuario($user->id)->lockForUpdate()->findOrFail($data['finca_id']);
        if(!$farm->activa&&(!$record||$record->finca_id!==$farm->id))throw ValidationException::withMessages(['finca_id'=>'Selecciona una finca activa de tu cuenta.']);
        foreach(['animal'=>Animal::class,'potrero'=>Potrero::class] as $name=>$class) {
            $id=$data[$name.'_id']??null;$data[$name.'_id']=$id;
            if(!$id)continue;
            $parent=$class::where('user_id',$user->id)->lockForUpdate()->findOrFail($id);
            $original=$record&&(int)$record->{$name.'_id'}===(int)$id&&(int)$record->finca_id===$farm->id;
            if((int)$parent->finca_id!==$farm->id&&(!$original||$data['fecha']!==$record->fecha->format('Y-m-d')))throw ValidationException::withMessages([$name.'_id'=>'El registro asociado debe pertenecer a la finca seleccionada. Si fue trasladado, revisa la finca antes de reprogramar.']);
        }
        if(isset($data['ocurrencia_fecha'])) {
            $future=$record?clone $record:null;if($future)$future->fill(array_intersect_key($data,array_flip($future->getFillable())));
            if(!$future||!CalendarEvents::occursOn($future,$data['ocurrencia_fecha']))throw ValidationException::withMessages(['ocurrencia_fecha'=>'La fecha no pertenece a esta actividad recurrente. Revisa la serie antes de cambiar esa ocurrencia.']);
            $data['excepciones']=array_replace($record->excepciones??[],[$data['ocurrencia_fecha']=>$data['estado_ocurrencia']]);
            unset($data['ocurrencia_fecha'],$data['estado_ocurrencia']);
        }
        if(!$record){$record=new Actividad($data+['user_id'=>$user->id,'codigo'=>app(WorkspaceJournal::class)->nextCode('actividades')]);if($uuid)$record->client_uuid=$uuid;}
        else $record->fill($data);
        $record->save();return $record;
    }
}
