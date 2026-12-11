<?php
namespace App\Http\Controllers;
use App\Models\FarmAuditEvent;
use App\Services\{FarmAccess,FarmInvitations,AuditReversals,WorkspaceModules};
use Illuminate\Http\Request;
class FarmAuditController extends Controller {
    public function index(Request $r,FarmInvitations $access){
        $access->owner($r->user());$d=$r->validate(['finca_id'=>'nullable|integer|min:1','actor_id'=>'nullable|integer|min:1',
            'module'=>'nullable|in:'.implode(',',array_merge(array_keys(WorkspaceModules::MODELS),['invitaciones','accesos','cuenta'])),
            'action'=>'nullable|in:create,update,delete,restore,purge,review,photo,revert,assign,revoke,suspend,invite,resend,accept,decline,cancel',
            'desde'=>'nullable|date_format:Y-m-d','hasta'=>'nullable|date_format:Y-m-d|after_or_equal:desde','q'=>'nullable|string|max:100']);
        if(!empty($d['finca_id']))app(FarmAccess::class)->authorize($r->user(),$d['finca_id']);
        $q=FarmAuditEvent::where('owner_id',$r->user()->id);
        if(!empty($d['finca_id']))$q->where(fn($q)=>$q->where('finca_id',$d['finca_id'])->orWhere(fn($q)=>$q->where('module','invitaciones')->whereJsonContains('after_values->farm_ids',(int)$d['finca_id'])));
        foreach(['actor_id','module','action'] as $field)if(!empty($d[$field]))$q->where($field,$d[$field]);
        if(!empty($d['desde']))$q->where('confirmed_at','>=',$d['desde'].' 00:00:00');if(!empty($d['hasta']))$q->where('confirmed_at','<=',$d['hasta'].' 23:59:59');
        if(!empty($d['q']))$q->where(fn($q)=>$q->where('record_uuid','like','%'.$d['q'].'%')->orWhere('after_values->codigo','like','%'.$d['q'].'%'));
        $events=$q->latest('id')->paginate(30)->withQueryString();$farms=app(FarmAccess::class)->farms($r->user())->get(['id','nombre']);
        $actors=FarmAuditEvent::where('owner_id',$r->user()->id)->whereNotNull('actor_id')->select('actor_id','actor_name')->distinct()->get()->unique('actor_id');
        return response()->view('administracion.auditoria',compact('events','farms','actors'));
    }
    public function show(Request $r,int $event,FarmInvitations $access){
        $access->owner($r->user());$event=FarmAuditEvent::where('owner_id',$r->user()->id)->findOrFail($event);
        return response()->view('administracion.audit-detail',compact('event'));
    }
    public function preview(Request $r,int $event,AuditReversals $service){return response()->view('administracion.audit-detail',$service->preview($r->user(),$event)+['preview'=>true]);}
    public function revert(Request $r,int $event,AuditReversals $service){
        abort_unless($r->user()->isOwner(),404);
        $d=$r->validate(['base_version'=>'required|integer|min:1','confirmar'=>'accepted']);$service->revert($r->user(),$event,$d['base_version']);
        return redirect()->route('audit.index')->with('success','Reversión confirmada. Se conservó el evento original y se creó una nueva versión.');
    }
}
