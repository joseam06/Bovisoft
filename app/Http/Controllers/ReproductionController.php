<?php
namespace App\Http\Controllers;
use App\Exceptions\WorkspaceVersionConflict;
use App\Models\{Animal,Finca,Potrero,Reproduccion};
use App\Services\{ReproductionCycle,WorkspaceJournal,WorkspaceRecords};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ReproductionController extends Controller {
    private function data(Request $request):array {
        abort_unless(Schema::hasTable('reproducciones'),503,'Aplica las migraciones locales para habilitar Reproducción.');
        $owner=$request->user()->id;$farms=Finca::delUsuario($owner)->orderBy('nombre')->get();
        $animals=Animal::where('user_id',$owner)->whereHas('finca',fn($q)=>$q->delUsuario($owner))->orderBy('codigo')->get();
        $events=Reproduccion::where('user_id',$owner)->withAuthorizedParents($owner)->whereHas('finca',fn($q)=>$q->delUsuario($owner))->orderBy('fecha')->orderBy('id')->get();
        $paddocks=Potrero::where('user_id',$owner)->whereHas('finca',fn($q)=>$q->delUsuario($owner))->get();
        return ['fincas'=>$farms,'animales'=>$animals,'tipos'=>ReproductionCycle::TYPES,'estados'=>ReproductionCycle::STATES,'model'=>['fincas'=>WorkspaceJournal::serializeMany($farms),'animales'=>WorkspaceJournal::serializeMany($animals),'potreros'=>WorkspaceJournal::serializeMany($paddocks),'reproduccion'=>WorkspaceJournal::serializeMany($events)]];
    }
    private function record(Request $r,string $key):Reproduccion{abort_unless(ctype_digit($key)?filter_var($key,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])!==false:\Illuminate\Support\Str::isUuid($key),404);return app(WorkspaceRecords::class)->find($r->user(),'reproduccion',$key,uuid:!ctype_digit($key));}
    public function index(Request $r){return view('reproduccion.index',$this->data($r));}
    public function report(Request $r){return view('reproduccion.index',$this->data($r)+['reproductionReport'=>true]);}
    public function create(Request $r){return view('reproduccion.form',$this->data($r)+['registro'=>null]);}
    public function show(Request $r,string $reproduccion){return view('reproduccion.show',$this->data($r)+['registro'=>$this->record($r,$reproduccion)]);}
    public function edit(Request $r,string $reproduccion){return view('reproduccion.form',$this->data($r)+['registro'=>$this->record($r,$reproduccion)]);}
    public function store(Request $r){return $this->save($r,'create');}
    public function update(Request $r,string $reproduccion){return $this->save($r,'update',$this->record($r,$reproduccion));}
    public function destroy(Request $r,string $reproduccion){return $this->save($r,'delete',$this->record($r,$reproduccion));}
    private function save(Request $r,string $type,?Reproduccion $record=null){
        try{$saved=app(WorkspaceRecords::class)->write($r->user(),'reproduccion',$type,$r->all(),$record);}catch(WorkspaceVersionConflict){return back()->withInput()->withErrors(['version'=>'Este evento cambió. Abre su versión actual antes de guardar.']);}
        return redirect($type==='delete'?'/reproduccion':'/reproduccion/'.$saved->id)->with('success',$type==='delete'?'Evento eliminado.':'Evento reproductivo guardado.');
    }
    public function animal(Request $r,string $animal){$a=Animal::where('user_id',$r->user()->id)->whereHas('finca',fn($q)=>$q->delUsuario($r->user()->id))->findOrFail($animal);return redirect('/reproduccion?animal_id='.$a->id);}
}
