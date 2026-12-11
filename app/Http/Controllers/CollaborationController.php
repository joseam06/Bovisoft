<?php
namespace App\Http\Controllers;
use App\Models\{FarmInvitation,FarmMembership,User};
use App\Services\{FarmAccess,FarmInvitations,WorkspaceModules};
use Illuminate\Http\Request;

class CollaborationController extends Controller {
    private function view(string $name,array $data=[]){return response()->view($name,$data)->header('Cache-Control','no-store, private')->header('Referrer-Policy','no-referrer');}
    public function index(Request $request,FarmInvitations $service){
        $actor=$request->user();$service->owner($actor);
        $input=$request->validate(['finca_id'=>'nullable|integer|min:1','q'=>'nullable|string|max:100']);
        $farms=app(FarmAccess::class)->farms($actor)->orderBy('nombre')->get();
        if(!empty($input['finca_id']))app(FarmAccess::class)->authorize($actor,(int)$input['finca_id'],configure:true);
        $ids=empty($input['finca_id'])?$farms->pluck('id')->all():[(int)$input['finca_id']];
        $members=FarmMembership::whereIn('finca_id',$ids)->with(['user:id,name,email,profile_photo_path','finca:id,nombre'])
            ->when(!empty($input['q']),fn($q)=>$q->whereHas('user',fn($u)=>$u->where('name','like','%'.$input['q'].'%')))->orderBy('id')->get();
        $invitationQuery=FarmInvitation::where('owner_id',$actor->id)->when(!empty($input['finca_id']),fn($q)=>$q->whereJsonContains('farm_ids',(int)$input['finca_id']));
        $invitations=(clone $invitationQuery)->orderByDesc('created_at')->paginate(20)->withQueryString();
        $trash=0;foreach(WorkspaceModules::MODELS as $module=>$class){if($module==='perfil')continue;
            $q=$class::onlyTrashed()->where('user_id',$actor->id);
            if($module==='fincas'){if(!empty($input['finca_id']))$q->whereKey($ids);}else $q->whereIn('finca_id',$ids);
            $trash+=$q->count();
        }
        $recent=\Illuminate\Support\Facades\DB::table('workspace_sync_changes')->where('user_id',$actor->id);
        if(!empty($input['finca_id']))$recent->where(function($q)use($actor,$ids){foreach(WorkspaceModules::MODELS as $module=>$class){if($module==='perfil')continue;
            $q->orWhere(fn($e)=>$e->where('module',$module)->whereIn('record_uuid',$class::withTrashed()->where('user_id',$actor->id)->whereIn($module==='fincas'?'id':'finca_id',$ids)->select('client_uuid')));
        }});
        $recent=$recent->latest('sequence')->limit(8)->get(['module','created_at']);
        $pending=(clone $invitationQuery)->where('status','pending')->where('expires_at','>',now())->count();
        $known=User::where(fn($q)=>$q->whereIn('id',FarmInvitation::where('owner_id',$actor->id)->where('status','accepted')->whereNotNull('accepted_by')->select('accepted_by'))
            ->orWhereIn('id',FarmMembership::whereNotNull('accepted_at')->whereHas('finca',fn($f)=>$f->where('user_id',$actor->id))->select('user_id')))->orderBy('name')->get(['id','name']);
        return $this->view('administracion.index',compact('farms','members','invitations','trash','recent','pending','known'));
    }
    public function send(Request $request,FarmInvitations $service){
        $service->send($request->user(),$request->all());return redirect()->route('collaboration.index')->with('success','Invitación creada. El destinatario debe aceptarla para obtener acceso.');
    }
    public function resend(Request $request,string $invitation,FarmInvitations $service){
        $service->owner($request->user());$row=FarmInvitation::where('owner_id',$request->user()->id)->findOrFail($invitation);
        $service->send($request->user(),['email'=>$row->email_identity,'farm_ids'=>$row->farm_ids,'version'=>$request->input('version')],$row->id);
        return redirect()->route('collaboration.index')->with('success','Enlace renovado. El enlace anterior ya no es válido.');
    }
    public function cancel(Request $request,string $invitation,FarmInvitations $service){
        $data=$request->validate(['version'=>'required|integer|min:1']);$service->cancel($request->user(),$invitation,$data['version']);
        return redirect()->route('collaboration.index')->with('success','Invitación cancelada.');
    }
    public function membership(Request $request,FarmInvitations $service){
        $service->owner($request->user());$d=$request->validate(['finca_id'=>'required|integer|min:1','veterinario_id'=>'required|integer|min:1',
            'action'=>'required|in:assign,suspend,revoke','version'=>'required_unless:action,assign|integer|min:1']);
        if($d['action']==='assign')$service->assignKnown($request->user(),User::findOrFail($d['veterinario_id']),$d['finca_id']);
        else app(FarmAccess::class)->revoke($request->user(),$d['finca_id'],$d['veterinario_id'],$d['version'],$d['action']==='suspend');
        return redirect()->route('collaboration.index')->with('success','Asignación actualizada. Las demás fincas conservan sus accesos.');
    }
    public function inbox(Request $request,FarmInvitations $service){
        abort_unless($request->user()->isVeterinarian(),404);
        $invitations=$service->inbox($request->user())->latest()->paginate(20);
        $owners=User::whereIn('id',$invitations->pluck('owner_id'))->pluck('name','id');
        $farms=\App\Models\Finca::whereIn('id',$invitations->getCollection()->flatMap(fn($i)=>$i->farm_ids)->unique())->get(['id','nombre','user_id']);
        foreach($invitations as $invite){$invite->owner_name=$owners[$invite->owner_id]??'Propietario';$invite->farm_names=$farms->where('user_id',$invite->owner_id)->whereIn('id',$invite->farm_ids)->pluck('nombre')->all();}
        return $this->view('administracion.invitaciones',compact('invitations'));
    }
    public function link(Request $request,string $invitation,string $token,FarmInvitations $service){
        $row=$service->inbox($request->user())->whereKey($invitation)->firstOrFail();
        abort_unless(strlen($token)===64&&hash_equals($row->token_hash,hash('sha256',$token)),404);
        return $this->inbox($request,$service);
    }
    public function resolve(Request $request,string $invitation,FarmInvitations $service){
        $d=$request->validate(['decision'=>'required|in:accept,decline']);$service->resolve($request->user(),$invitation,$d['decision']==='accept');
        return redirect()->route('invitations.index')->with('success',$d['decision']==='accept'?'Invitación aceptada. Tus fincas ya están disponibles.':'Invitación rechazada.');
    }
    public function photo(Request $request,int $user,FarmInvitations $service){
        $service->owner($request->user());
        FarmMembership::where('user_id',$user)->whereIn('status',['active','suspended'])->whereHas('finca',fn($q)=>$q->where('user_id',$request->user()->id))->firstOrFail();
        try{$bytes=app(\App\Services\ProfilePhotos::class)->read(User::findOrFail($user));}catch(\Throwable){abort(503,'La fotografía no está disponible temporalmente.');}
        abort_unless($bytes,404);return response($bytes)->header('Content-Type','image/jpeg')->header('Cache-Control','no-store, private')->header('X-Content-Type-Options','nosniff');
    }
}
