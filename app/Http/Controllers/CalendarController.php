<?php
namespace App\Http\Controllers;
use App\Exceptions\WorkspaceVersionConflict;
use App\Models\{Actividad,Animal,Finca,Potrero};
use App\Services\{ActividadService,CalendarEvents,WorkspaceRecords};
use Carbon\CarbonImmutable as Day;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CalendarController extends Controller
{
    public function index(Request $request,CalendarEvents $calendar)
    {
        $filters=$request->validate(['vista'=>'nullable|in:mes,semana,dia,agenda','fecha'=>'nullable|date_format:Y-m-d',
            'desde'=>'nullable|date_format:Y-m-d','hasta'=>'nullable|date_format:Y-m-d|after_or_equal:desde',
            'finca_id'=>'nullable|integer|min:1','animal_id'=>'nullable|integer|min:1','potrero_id'=>'nullable|integer|min:1',
            'categoria'=>['nullable',Rule::in(array_keys(ActividadService::CATEGORIES))],'estado'=>'nullable|in:pendiente,completada,cancelada,vencida']);
        $date=Day::parse($filters['fecha']??Day::today()->toDateString());$view=$filters['vista']??'mes';
        [$from,$to]=match($view){'dia'=>[$date,$date],'semana'=>[$date->startOfWeek(),$date->endOfWeek()],
            'agenda'=>[Day::parse($filters['desde']??$date),Day::parse($filters['hasta']??$date->addDays(30))],
            default=>[$date->startOfMonth()->startOfWeek(),$date->startOfMonth()->startOfWeek()->addDays(41)]};
        abort_if($to->lt($from)||$from->diffInDays($to)>366,422,'Selecciona un rango válido de hasta un año; puedes cambiarlo para consultar otros periodos.');
        return view('calendario.index',$this->formData($request)+['fecha'=>$date->toDateString(),'vista'=>$view,'desde'=>$from->toDateString(),'hasta'=>$to->toDateString(),
            'eventos'=>$calendar->forUser($request->user(),$from->toDateString(),$to->toDateString(),$filters),'filtros'=>$filters]);
    }
    private function formData(Request $request, ?Actividad $record=null): array
    {
        $access=app(\App\Services\FarmAccess::class);$actor=$request->user();
        $farms=$access->farms($actor)->when($record,fn($q)=>$q->where('user_id',$record->user_id))->orderBy('nombre')->get();
        $animals=$access->records(Animal::query(),$actor)->when($record,fn($q)=>$q->where('user_id',$record->user_id))->orderBy('codigo')->get(['id','finca_id','nombre','codigo']);
        $paddocks=$access->records(Potrero::query(),$actor)->when($record,fn($q)=>$q->where('user_id',$record->user_id))->orderBy('nombre')->get(['id','finca_id','nombre']);
        if($record&&$actor->isVeterinarian()){
            $projection=app(\App\Services\FarmReadProjection::class);$projection->animals(collect([$record]),$actor);$projection->paddocks(collect([$record]),$actor);
            foreach(['animal'=>$animals,'potrero'=>$paddocks] as $name=>$rows){$reference=$record->getRelation($name);if($reference?->historical_reference&&!$rows->contains('id',$reference->id)){$reference=clone $reference;$reference->finca_id=$record->finca_id;$rows->push($reference);}}
        }
        return ['categorias'=>ActividadService::CATEGORIES,'fincas'=>$farms,'animales'=>$animals,'potreros'=>$paddocks];
    }
    private function record(Request $request,string $key): Actividad
    {abort_unless(ctype_digit($key)?filter_var($key,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])!==false:\Illuminate\Support\Str::isUuid($key),404);return app(WorkspaceRecords::class)->find($request->user(),'actividades',$key,uuid:!ctype_digit($key));}
    public function create(Request $request){return view('calendario.form',$this->formData($request)+['actividad'=>null]);}
    public function show(Request $request,string $actividad)
    {
        $record=$this->record($request,$actividad);$date=$request->validate(['ocurrencia'=>'nullable|date_format:Y-m-d'])['ocurrencia']??$record->fecha->format('Y-m-d');
        abort_unless(CalendarEvents::occursOn($record,$date),404);
        return view('calendario.show',['actividad'=>$record,'ocurrencia'=>$date,'categorias'=>ActividadService::CATEGORIES]);
    }
    public function edit(Request $request,string $actividad){$record=$this->record($request,$actividad);return view('calendario.form',$this->formData($request,$record)+['actividad'=>$record]);}
    public function store(Request $request){return $this->save($request,'create');}
    public function update(Request $request,string $actividad){return $this->save($request,'update',$this->record($request,$actividad));}
    public function destroy(Request $request,string $actividad){return $this->save($request,'delete',$this->record($request,$actividad));}
    private function save(Request $request,string $type,?Actividad $record=null)
    {
        try{$saved=app(WorkspaceRecords::class)->write($request->user(),'actividades',$type,$request->all(),$record);}
        catch(WorkspaceVersionConflict){return back()->withInput()->withErrors(['version'=>'La actividad cambió en otra pestaña o dispositivo. Reabre su versión actual antes de guardar.']);}
        $path=$type==='delete'?'/calendario':'/calendario/'.$saved->id.($request->filled('ocurrencia_fecha')?'?ocurrencia='.$request->input('ocurrencia_fecha'):'');
        return redirect($path)->with('success',$type==='delete'?'Actividad eliminada.':'Actividad guardada.');
    }
}
