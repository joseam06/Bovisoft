<?php
namespace App\Services;
use App\Models\{User,Finca};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\{Auth,DB};
use Illuminate\Support\Str;
class AuditTrail {
    // Explicit domain whitelist: no credentials, sessions, OAuth, images or
    // buyer identity documents are copied into historical audit snapshots.
    private const FIELDS=['codigo','numero','nombre','tipo','sexo','raza','peso_actual','color','estado','fecha_nacimiento',
        'finca_id','animal_id','potrero_id','madre_id','padre_id','activa','area','descripcion','direccion','municipio','departamento','latitud','longitud',
        'fecha','sesion','litros','calidad','observaciones','categoria','nombre_producto','fecha_aplicacion','proxima_aplicacion','fin_carencia','dias_carencia','costo',
        'monto','titulo','hora','zona_horaria','repeticion','hasta','recordatorio_minutos','excepciones','resultado','dias_gestacion','fecha_control','sin_servicio_registrado',
        'name','dashboard_preferences','capacidad_animales','animales_actuales','dias_descanso','fecha_ultima_rotacion','tipo_pasto','enfermedad_prevenida','diagnostico',
        'dosis','unidad_dosis','via_aplicacion','lote_medicamento','laboratorio','veterinario','crias','photo_uuid','deleted_at'];
    public function values(Model $record):array {
        $out=[];foreach(self::FIELDS as $field)if(array_key_exists($field,$record->getAttributes())){
            $value=$record->getAttribute($field);$out[$field]=$value instanceof \DateTimeInterface?$value->format($field==='deleted_at'?'Y-m-d H:i:s':'Y-m-d'):$value;
        }return $out;
    }
    public function record(Model $record,string $action,?array $before):void {
        $context=app(AuditContext::class)->current;$actor=$context['actor']??Auth::user();
        if(($context['restoring']['uuid']??null)===$record->client_uuid){$before=$context['restoring']['before'];$action='restore';}
        $after=$this->values($record);$fields=[];
        if($before!==null&&$action==='update'&&($before['photo_uuid']??null)!==($after['photo_uuid']??null))$action='photo';
        foreach(array_unique(array_merge(array_keys($before??[]),array_keys($after))) as $field)if(($before[$field]??null)!==($after[$field]??null))$fields[]=$field;
        $this->insert((int)$record->user_id,$actor,$record instanceof Finca?$record->id:$record->finca_id,WorkspaceModules::name($record),
            ($context['reverts']??null)?'revert':$action,$record->client_uuid,(int)$record->version,$before,$after,$fields);
    }
    private function insert(int $owner,?User $actor,?int $farm,string $module,string $action,string $uuid,int $version,?array $before,?array $after,array $fields):void {
        $context=app(AuditContext::class)->current;
        DB::table('farm_audit_events')->insert(['event_uuid'=>(string)Str::uuid(),'owner_id'=>$owner,'actor_id'=>$actor?->id,
            'actor_name'=>$actor?->name??'Proceso del sistema','actor_role'=>$actor?->account_role?->value??'sistema','finca_id'=>$farm,
            'module'=>$module,'action'=>$action,'record_uuid'=>$uuid,'record_version'=>$version,'operation_uuid'=>$context['operation']??(string)Str::uuid(),
            'source'=>$context['source']??(app()->runningInConsole()?'sistema':'online'),'reverts_event_id'=>$context['reverts']??null,
            'before_values'=>$before===null?null:json_encode($before,JSON_THROW_ON_ERROR),'after_values'=>$after===null?null:json_encode($after,JSON_THROW_ON_ERROR),
            'changed_fields'=>json_encode($fields,JSON_THROW_ON_ERROR),'confirmed_at'=>now(),'declared_at'=>$context['declared_at']??null]);
    }
    public function administrative(User $owner,User $actor,?int $farm,string $module,string $action,string $uuid,int $version,?array $before,array $after):void {
        $fields=array_values(array_filter(array_unique(array_merge(array_keys($before??[]),array_keys($after))),fn($f)=>($before[$f]??null)!==($after[$f]??null)));
        $this->insert($owner->id,$actor,$farm,$module,$action,$uuid,$version,$before,$after,$fields);
    }
    public function accountPhoto(User $user,?string $before,?string $after):void {
        if($before===$after)return;
        $this->administrative($user,$user,null,'cuenta','photo','perfil:'.$user->id,0,
            ['fotografia'=>$before?hash('sha256',$before):null],['fotografia'=>$after?hash('sha256',$after):null]);
    }
}
