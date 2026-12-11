<?php
namespace App\Http\Controllers;
use App\Models\{Finca,Animal,FarmAuditEvent};
use App\Services\{FarmTrash,WorkspaceModules,AuditTrail,AccountSecurity};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
class FarmTrashController extends Controller {
    public function index(Request $r,FarmTrash $trash){
        abort_unless($r->user()->isOwner(),404);
        $d=$r->validate(['module'=>'nullable|in:'.implode(',',array_diff(array_keys(WorkspaceModules::MODELS),['perfil'])),'finca_id'=>'nullable|integer|min:1']);
        $module=$d['module']??'animales';$owner=$r->user();$q=$trash->query($owner,$module);
        if(!empty($d['finca_id'])){
            Finca::withTrashed()->where('user_id',$owner->id)->findOrFail($d['finca_id']);
            $q->where($module==='fincas'?'id':'finca_id',$d['finca_id']);
        }
        $records=$q->orderByDesc('deleted_at')->paginate(25)->withQueryString();
        $events=FarmAuditEvent::where('owner_id',$owner->id)->where('module',$module)->where('action','delete')->whereIn('record_uuid',$records->pluck('client_uuid'))->latest('id')->get()->unique('record_uuid')->keyBy('record_uuid');
        $reviews=DB::table('farm_trash_reviews')->where('owner_id',$owner->id)->where('module',$module)->whereIn('record_uuid',$records->pluck('client_uuid'))->pluck('version','record_uuid');
        $farms=Finca::withTrashed()->where('user_id',$owner->id)->get(['id','nombre']);$counts=[];
        foreach(array_diff(array_keys(WorkspaceModules::MODELS),['perfil']) as $key)$counts[$key]=$trash->query($owner,$key)->count();
        return response()->view('administracion.papelera',compact('records','events','reviews','farms','counts','module'));
    }
    public function show(Request $r,string $module,string $uuid,FarmTrash $trash){
        $record=$trash->find($r->user(),$module,$uuid);$dependencies=$trash->dependencies($record,$module);$values=app(AuditTrail::class)->values($record);
        $parents=[];
        foreach(['finca_id'=>Finca::class,'animal_id'=>Animal::class,'potrero_id'=>\App\Models\Potrero::class,'madre_id'=>Animal::class,'padre_id'=>Animal::class,'salud_id'=>\App\Models\Salud::class] as $field=>$class){
            if(!$record->$field)continue;
            $parent=$class::withTrashed()->where('user_id',$r->user()->id)->find($record->$field);
            $parents[]=['field'=>$field,'name'=>$parent?->nombre??$parent?->codigo??'No disponible','state'=>$parent?($parent->trashed()?'Primero debes restaurarlo':'Conservado'):'Referencia no disponible'];
        }
        $animalVersion=$record instanceof \App\Models\Ingreso&&$record->tipo==='venta_animal'?Animal::where('user_id',$r->user()->id)->whereKey($record->animal_id)->value('version'):null;
        return response()->view('administracion.trash-detail',compact('record','module','dependencies','values','parents','animalVersion'));
    }
    public function restore(Request $r,string $module,string $uuid,FarmTrash $trash){
        abort_unless($r->user()->isOwner(),404);
        $d=$r->validate(['base_version'=>'required|integer|min:1','animal_base_version'=>'nullable|integer|min:1','confirmar'=>'accepted']);
        $trash->restore($r->user(),$module,$uuid,$d['base_version'],$d['animal_base_version']??null);
        return redirect()->route('trash.index',['module'=>$module])->with('success','Registro restaurado con su identidad original. Sus cambios se comunicarán a las cuentas autorizadas.');
    }
    public function review(Request $r,string $module,string $uuid,FarmTrash $trash){
        abort_unless($r->user()->isOwner(),404);$d=$r->validate(['base_version'=>'required|integer|min:1']);$trash->review($r->user(),$module,$uuid,$d['base_version']);
        return redirect()->route('trash.index',['module'=>$module])->with('success','Registro revisado. Permanece en la papelera sin vencimiento automático.');
    }
    public function purge(Request $r,string $module,string $uuid,FarmTrash $trash,AccountSecurity $security){
        abort_unless($r->user()->isOwner(),404);$d=$r->validate(['base_version'=>'required|integer|min:1','codigo_confirmacion'=>'required|string|max:255','confirmar'=>'accepted','current_password'=>'nullable|string']);
        $trash->find($r->user(),$module,$uuid);$security->confirmIdentity($r,$r->user(),$d);
        $trash->purge($r->user(),$module,$uuid,$d['base_version'],$d['codigo_confirmacion']);
        return redirect()->route('trash.index',['module'=>$module])->with('success','Eliminación definitiva confirmada. Se conservó una traza mínima y el identificador no podrá reutilizarse.');
    }
}
