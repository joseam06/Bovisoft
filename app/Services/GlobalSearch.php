<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class GlobalSearch
{
    public const FIELDS = [
        'fincas'=>['nombre','codigo','municipio','departamento','direccion'],
        'animales'=>['nombre','codigo','numero','raza','tipo'],
        'potreros'=>['nombre','codigo','tipo_pasto','estado'],
        'produccion'=>['codigo','sesion','calidad'],
        'salud'=>['codigo','tipo','nombre_producto','diagnostico','enfermedad_prevenida'],
        'ingresos'=>['codigo','tipo','descripcion','comprador_nombre'],
        'egresos'=>['codigo','categoria','descripcion'],
        'actividades'=>['codigo','titulo','categoria','observaciones'],
        'reproduccion'=>['codigo','tipo','resultado','observaciones'],
    ];

    private static function folded(string $column): string
    {
        // Same Spanish accent folding on PostgreSQL and MariaDB, no extensions.
        $sql="LOWER(COALESCE($column, ''))";
        if(DB::connection()->getDriverName()==='pgsql')return "TRANSLATE($sql, 'áéíóúüñÁÉÍÓÚÜÑ', 'aeiouunaeiouun')";
        foreach (['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n'] as $from=>$to) {
            $sql="REPLACE($sql, '$from', '$to')";
        }
        return $sql;
    }

    private static function authorized(string $module,User $user)
    {
        $class=WorkspaceModules::MODELS[$module];
        $query=in_array($module,['ingresos','egresos'])?FinancialService::authorized($class,$user->id):$class::where('user_id',$user->id);
        if($module!=='fincas')$query->whereHas('finca',fn($q)=>$q->delUsuario($user->id));
        if(in_array($module,['salud','produccion']))$query->whereHas('animal',fn($q)=>$q->where('user_id',$user->id));
        if(in_array($module,['actividades','reproduccion']))$query->withAuthorizedParents($user->id);
        return $query;
    }

    public function query(User $user, array $input): array
    {
        $term=Str::ascii(mb_strtolower(trim($input['q'])));
        $tokens=array_slice(preg_split('/\s+/u',$term,-1,PREG_SPLIT_NO_EMPTY),0,5);
        $union=null;
        foreach(self::FIELDS as $module=>$fields){
            if(!empty($input['module']) && $input['module']!==$module)continue;
            if(in_array($module,['actividades','reproduccion'])&&!\Illuminate\Support\Facades\Schema::hasTable($module==='actividades'?'actividades':'reproducciones')){
                abort_if(($input['module']??null)===$module,503,'Calendario requiere aplicar su migración local.');continue;
            }
            $query=self::authorized($module,$user);
            if(!empty($input['farm'])){
                if($module==='fincas')$query->where('client_uuid',$input['farm']);
                else $query->whereHas('finca',fn($q)=>$q->where('client_uuid',$input['farm']));
            }
            foreach($tokens as $token){
                // Escape LIKE metacharacters so user input stays literal.
                $pattern='%'.str_replace(['!','%','_'],['!!','!%','!_'],$token).'%';
                $query->where(function($q)use($fields,$pattern,$module,$user,$token){
                    $q->whereRaw(self::folded("CONCAT_WS(' ', ".implode(', ',$fields).')')." LIKE ? ESCAPE '!'",[$pattern]);
                    if($module!=='fincas')$q->orWhereIn('finca_id',\App\Models\Finca::delUsuario($user->id)->select('id')->whereRaw(self::folded("CONCAT_WS(' ', nombre, codigo)")." LIKE ? ESCAPE '!'",[$pattern]));
                    if(in_array($module,['salud','produccion','ingresos','egresos']))$q->orWhereIn('animal_id',\App\Models\Animal::where('user_id',$user->id)->whereHas('finca',fn($f)=>$f->delUsuario($user->id))->select('id')->whereRaw(self::folded("CONCAT_WS(' ', nombre, codigo)")." LIKE ? ESCAPE '!'",[$pattern]));
                    $date=['produccion'=>'fecha','salud'=>'fecha_aplicacion','ingresos'=>'fecha','egresos'=>'fecha','actividades'=>'fecha','reproduccion'=>'fecha'][$module]??null;
                    if($date&&preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$token,$parts)
                        &&checkdate((int)$parts[2],(int)$parts[3],(int)$parts[1]))$q->orWhereDate($date,$token);
                });
            }
            $query->select(['id','client_uuid'])->selectRaw('? AS module',[$module])->selectRaw('CASE WHEN '.self::folded('codigo').' = ? THEN 0 ELSE 1 END AS search_rank',[$term]);
            $sql=$query->toBase();
            if($union===null)$union=$sql;else $union->unionAll($sql);
        }
        $page=DB::query()->fromSub($union,'matches')->orderBy('search_rank')->orderBy('module')->orderBy('id')->paginate(20,['*'],'page',$input['page']??1);
        $records=[];$animals=[];
        foreach(collect($page->items())->groupBy('module') as $module=>$hits){
            $fields=array_merge(['id','client_uuid'],self::FIELDS[$module],match($module){
                'animales'=>['finca_id','estado'], 'potreros'=>['finca_id'],
                'produccion'=>['finca_id','animal_id','fecha','litros'], 'salud'=>['finca_id','animal_id','fecha_aplicacion','estado'],
                'ingresos','egresos'=>['finca_id','animal_id','fecha','monto'],
                'actividades'=>['finca_id','animal_id','fecha','estado'], 'reproduccion'=>['finca_id','animal_id','fecha'], default=>[]});
            $rows=self::authorized($module,$user)->whereIn('id',$hits->pluck('id'))->get(array_unique($fields));
            foreach($rows as $row){
                $preview=$row->getAttributes();$preview['record_uuid']=$row->client_uuid;
                unset($preview['client_uuid']);
                if(isset($preview['descripcion']))$preview['descripcion']=mb_substr($preview['descripcion'],0,160);
                $records[$module.':'.$row->id]=['module'=>$module]+$preview;
            }
            $animals=array_merge($animals,$rows->pluck('animal_id')->filter()->all());
        }
        $farmRows=\App\Models\Finca::where('user_id',$user->id)->get(['id','client_uuid','nombre','codigo']);
        $animalRows=\App\Models\Animal::where('user_id',$user->id)->whereHas('finca',fn($q)=>$q->delUsuario($user->id))->whereIn('id',array_unique($animals))->get(['id','client_uuid','nombre','codigo']);
        $farms=$farmRows->pluck('client_uuid','id');$animalUuids=$animalRows->pluck('client_uuid','id');
        foreach($records as &$record){
            if(isset($record['finca_id']))$record['finca_uuid']=$farms[$record['finca_id']]??null;
            if(isset($record['animal_id']))$record['animal_uuid']=$animalUuids[$record['animal_id']]??null;
            unset($record['finca_id'],$record['animal_id']);
        }unset($record);
        return ['account_id'=>$user->id,'records'=>collect($page->items())->map(fn($hit)=>$records[$hit->module.':'.$hit->id]??null)->filter()->values()->all(),
            'references'=>['fincas'=>$farmRows,'animales'=>$animalRows],'page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()];
    }
}
