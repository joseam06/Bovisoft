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
        foreach (['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n'] as $from=>$to) {
            foreach ([$from,mb_strtoupper($from)] as $accent) $sql="REPLACE($sql, '$accent', '$to')";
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
                    foreach($fields as $field)$q->orWhereRaw(self::folded($field)." LIKE ? ESCAPE '!'",[$pattern]);
                    if($module!=='fincas')$q->orWhereHas('finca',fn($f)=>$f->whereRaw(self::folded('nombre')." LIKE ? ESCAPE '!'",[$pattern])->orWhereRaw(self::folded('codigo')." LIKE ? ESCAPE '!'",[$pattern]));
                    if(in_array($module,['salud','produccion','ingresos','egresos']))$q->orWhereHas('animal',fn($a)=>$a->where('user_id',$user->id)->whereHas('finca',fn($f)=>$f->delUsuario($user->id))->where(function($n)use($pattern){$n->whereRaw(self::folded('nombre')." LIKE ? ESCAPE '!'",[$pattern])->orWhereRaw(self::folded('codigo')." LIKE ? ESCAPE '!'",[$pattern]);}));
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
            $rows=self::authorized($module,$user)->whereIn('id',$hits->pluck('id'))->get();
            foreach(WorkspaceJournal::serializeMany($rows) as $row){
                $preview=\Illuminate\Support\Arr::only($row,['id','record_uuid','codigo','numero','nombre','titulo','raza','tipo','categoria','nombre_producto','diagnostico','enfermedad_prevenida','sesion','calidad','fecha','fecha_aplicacion','monto','litros','estado','finca_uuid','animal_uuid']);
                if(isset($row['descripcion']))$preview['descripcion']=mb_substr($row['descripcion'],0,160);
                $records[$module.':'.$row['id']]=['module'=>$module]+$preview;
            }
            $animals=array_merge($animals,$rows->pluck('animal_id')->filter()->all());
        }
        $farmRows=\App\Models\Finca::where('user_id',$user->id)->get(['id','client_uuid','nombre','codigo']);
        $animalRows=\App\Models\Animal::where('user_id',$user->id)->whereHas('finca',fn($q)=>$q->delUsuario($user->id))->whereIn('id',array_unique($animals))->get(['id','client_uuid','nombre','codigo']);
        return ['account_id'=>$user->id,'records'=>collect($page->items())->map(fn($hit)=>$records[$hit->module.':'.$hit->id]??null)->filter()->values()->all(),
            'references'=>['fincas'=>$farmRows,'animales'=>$animalRows],'page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()];
    }
}
