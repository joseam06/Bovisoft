<?php

namespace App\Http\Controllers;

use App\Models\Animal;
use App\Models\Finca;
use App\Services\WorkspaceRecords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class AnimalController extends Controller
{
    public function __construct(private readonly \App\Services\FarmAccess $access) {}

    public function index(Request $request)
    {
        $filters=$request->validate(['q'=>'nullable|string|max:150','tipo'=>'nullable|in:vaca,toro,ternero,novilla','finca_id'=>'nullable|integer|min:1']);
        $query=$this->authorized();
        $animalStats=(clone $query)->selectRaw('tipo, count(*) as total')->groupBy('tipo')->pluck('total','tipo')->all();
        $animalStats['total']=array_sum($animalStats);
        if(!empty($filters['q'])){$term='%'.str_replace(['!','%','_'],['!!','!%','!_'],mb_strtolower($filters['q'])).'%';$query->where(fn($q)=>$q->whereRaw("LOWER(nombre) LIKE ? ESCAPE '!'",[$term])->orWhereRaw("LOWER(codigo) LIKE ? ESCAPE '!'",[$term]));}
        if(!empty($filters['tipo']))$query->where('tipo',$filters['tipo']);
        if(!empty($filters['finca_id']))$query->where('finca_id',$filters['finca_id']);
        $pagination=$query->with(['finca:id,nombre','potrero'=>fn($q)=>$this->authorizedPaddocks($q)])->orderByDesc('created_at')->orderByDesc('id')->paginate(50)->withQueryString();
        $animales=$pagination->getCollection();
        $filterFarms=$this->access->farms(Auth::user())->whereHas('animales',fn($q)=>$q->whereColumn('animales.user_id','fincas.user_id'))->orderBy('nombre')->get(['id','nombre']);
        return view('fincas.animales.index', compact('animales','pagination','animalStats','filterFarms'));
    }

    private function authorized()
    {
        return $this->access->records(Animal::query(), Auth::user());
    }

    private function authorizedPaddocks($query): void
    {
        $query->select(['id', 'nombre'])->whereIn('id', $this->access->records(\App\Models\Potrero::query(), Auth::user())->select('potreros.id'));
    }

    public function create()
    {
        $codigo = Animal::generarCodigo();
        $fincas = $this->access->farms(Auth::user())->activas()->orderBy('nombre')->get();
        $tipos = Animal::getTipos();
        $razas = Animal::getRazas();

        return view('fincas.animales.create', compact('codigo', 'fincas', 'tipos', 'razas'));
    }

    public function store(Request $request, WorkspaceRecords $records)
    {
        $records->write($request->user(), 'animales', 'create', $request->except('estado'));

        return redirect()->route('animales.index')->with('success', 'Animal registrado exitosamente');
    }

    public function show(int $id)
    {
        $animal = $this->authorized()->with(['finca', 'potrero' => fn ($q) => $this->authorizedPaddocks($q)])->findOrFail($id);
        $ultimosSanitarios = $this->access->records(\App\Models\Salud::query(), Auth::user())->where('animal_id', $animal->id)->orderBy('fecha_aplicacion', 'desc')->take(5)->get();

        $reproductive=\Illuminate\Support\Facades\Schema::hasTable('reproducciones')?$this->access->records(\App\Models\Reproduccion::query(),Auth::user())->withAuthorizedParents($animal->user_id)->where('animal_id',$animal->id)->orderBy('fecha')->orderBy('id')->get():collect();
        $reproductionState=\App\Services\ReproductionCycle::summarize($reproductive);
        $genealogy=[];foreach(['madre','padre'] as $parent){$genealogy[$parent]=empty($animal->{$parent.'_id'})?null:$this->authorized()->find($animal->{$parent.'_id'});}
        return view('fincas.animales.show', compact('animal', 'ultimosSanitarios','reproductionState','genealogy'));
    }

    public function edit(int $id)
    {
        $animal = $this->authorized()->findOrFail($id);
        $fincas = $this->access->farms(Auth::user())->where('user_id', $animal->user_id)->where(fn ($q) => $q->activas()->orWhere('id', $animal->finca_id))->orderBy('nombre')->get();
        $tipos = Animal::getTipos();
        $razas = Animal::getRazas();

        return view('fincas.animales.edit', compact('animal', 'fincas', 'tipos', 'razas'));
    }

    public function update(Request $request, int $id, WorkspaceRecords $records)
    {
        $animal = $this->authorized()->findOrFail($id);
        $records->write($request->user(), 'animales', 'update', $request->all(), $animal);

        return redirect()->route('animales.show', $animal->id)->with('success', 'Animal actualizado exitosamente');
    }

    public function destroy(Request $request, int $id, WorkspaceRecords $records)
    {
        $animal = $this->authorized()->findOrFail($id);
        $records->write($request->user(), 'animales', 'delete', $request->all(), $animal);

        return redirect()->route('animales.index')->with('success', 'Animal eliminado exitosamente');
    }

    public function porFinca(Finca $finca)
    {
        Gate::authorize('view', $finca);

        return response()->json($this->authorized()->where('finca_id', $finca->id)->activos()->get());
    }
}
