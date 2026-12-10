<?php

namespace App\Http\Controllers;

use App\Models\Salud;
use App\Models\Animal;
use App\Models\Finca;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class SaludController extends Controller
{
    private function authorized()
    {
        return app(\App\Services\FarmAccess::class)->records(Salud::query(), Auth::user())
            ->whereHas('animal', fn ($q) => $q->whereColumn('animales.user_id', 'salud.user_id'));
    }

    private function farms() { return app(\App\Services\FarmAccess::class)->farms(Auth::user()); }
    private function animals() { return app(\App\Services\FarmAccess::class)->records(Animal::query(), Auth::user()); }

    // ─── index (Panel principal de categorías) ─────────────────────────────────

    public function index()
    {
        $base = $this->authorized();

        $estadisticas = [
            'total'          => (clone $base)->count(),
            'vacunaciones'   => (clone $base)->where('tipo', 'vacunacion')->count(),
            'tratamientos'   => (clone $base)->where('tipo', 'tratamiento')->count(),
            'proximas_7dias' => (clone $base)
                ->whereNotNull('proxima_aplicacion')
                ->whereBetween('proxima_aplicacion', [Carbon::today(), Carbon::today()->addDays(7)])
                ->count(),
            'en_carencia'    => (clone $base)
                ->whereNotNull('fin_carencia')
                ->where('fin_carencia', '>=', Carbon::today())
                ->count(),
        ];

        $categorias = [
            [
                'codigo'      => 'preventivo',
                'nombre'      => 'Preventivo',
                'icono'       => 'fa-shield-virus',
                'descripcion' => 'Vacunación, vitaminización, desparasitación y bioseguridad.',
                'items'       => ['Vacunación', 'Vitaminización', 'Desparasitación', 'Bioseguridad'],
                'color_borde' => 'border-blue-400',
                'gradiente'   => 'from-blue-500 to-blue-700',
                'count'       => (clone $base)->where('categoria', 'preventivo')->count(),
                'url'         => route('salud.preventivo'),
            ],
            [
                'codigo'      => 'clinico',
                'nombre'      => 'Clínico',
                'icono'       => 'fa-stethoscope',
                'descripcion' => 'Enfermedades, tratamientos, diagnósticos y cirugías.',
                'items'       => ['Enfermedades', 'Tratamientos', 'Diagnósticos', 'Cirugías'],
                'color_borde' => 'border-purple-400',
                'gradiente'   => 'from-purple-500 to-purple-700',
                'count'       => (clone $base)->where('categoria', 'clinico')->count(),
                'url'         => route('salud.clinico'),
            ],
            [
                'codigo'      => 'reproductivo',
                'nombre'      => 'Reproductivo Sanitario',
                'icono'       => 'fa-venus-mars',
                'descripcion' => 'Sincronización, hormonas, protocolos y preparación IATF.',
                'items'       => ['Sincronización', 'Hormonas', 'Protocolos', 'Preparación IATF'],
                'color_borde' => 'border-pink-400',
                'gradiente'   => 'from-pink-500 to-pink-700',
                'count'       => (clone $base)->where('categoria', 'reproductivo')->count(),
                'url'         => route('salud.reproductivo'),
            ],
            [
                'codigo'      => 'seguimiento',
                'nombre'      => 'Seguimiento',
                'icono'       => 'fa-calendar-check',
                'descripcion' => 'Alertas, próximas aplicaciones, carencias y controles.',
                'items'       => ['Alertas', 'Próximas aplicaciones', 'Carencias', 'Controles'],
                'color_borde' => 'border-yellow-400',
                'gradiente'   => 'from-yellow-500 to-yellow-700',
                'count'       => (clone $base)->where('categoria', 'seguimiento')->count(),
                'url'         => route('salud.seguimiento'),
            ],
        ];

        return view('salud.index', compact('estadisticas', 'categorias'));
    }

    // ─── Método reutilizable para vistas de categoría ──────────────────────────

    private function listadoPorCategoria(string $categoria, string $titulo, string $descripcion)
    {
        $query = $this->authorized()->with(['animal', 'finca'])
            ->where('categoria', $categoria);

        // Filtros (exactamente los mismos que tenía el index original)
        if (request()->filled('buscar')) {
            $b = request('buscar');
            $query->where(function ($q) use ($b) {
                $q->where('codigo', 'like', "%{$b}%")
                  ->orWhere('nombre_producto', 'like', "%{$b}%")
                  ->orWhere('veterinario', 'like', "%{$b}%")
                  ->orWhereHas('animal', fn($a) => $a->whereIn('id', $this->animals()->select('animales.id'))
                      ->where(fn($names) => $names->where('nombre', 'like', "%{$b}%")->orWhere('codigo', 'like', "%{$b}%")));
            });
        }

        if (request()->filled('finca_id'))  $query->where('finca_id',  request('finca_id'));
        if (request()->filled('tipo'))      $query->where('tipo',       request('tipo'));
        if (request()->filled('estado'))    $query->where('estado',     request('estado'));
        if (request()->filled('animal_id')) $query->where('animal_id',  request('animal_id'));

        $registros = $query->orderBy('fecha_aplicacion', 'desc')
                           ->paginate(10)
                           ->appends(request()->query());

        app(\App\Services\FarmReadProjection::class)->animals($registros->getCollection(), Auth::user());
        $fincas  = $this->farms()->orderBy('nombre')->get();
        $tipos   = Salud::getTipos();
        $estados = Salud::getEstados();

        return view('salud.categoria', compact(
            'registros', 'fincas', 'tipos', 'estados', 'categoria', 'titulo', 'descripcion'
        ));
    }

    public function preventivo()
    {
        return $this->listadoPorCategoria(
            'preventivo',
            'Preventivo',
            'Vacunaciones, vitaminización, desparasitación y bioseguridad.'
        );
    }

    public function clinico()
    {
        return $this->listadoPorCategoria(
            'clinico',
            'Clínico',
            'Enfermedades, tratamientos, diagnósticos y cirugías.'
        );
    }

    public function reproductivo()
    {
        return $this->listadoPorCategoria(
            'reproductivo',
            'Reproductivo Sanitario',
            'Sincronización, hormonas, protocolos y preparación IATF.'
        );
    }

    public function seguimiento()
    {
        return $this->listadoPorCategoria(
            'seguimiento',
            'Seguimiento',
            'Alertas, próximas aplicaciones, carencias y controles.'
        );
    }

    // ─── create ────────────────────────────────────────────────────────────────

    public function create(Request $request)
    {
        $fincas   = $this->farms()->orderBy('nombre')->get();
        $animales = $this->animals()
                        ->where('estado', 'activo')
                        ->with('finca')
                        ->orderBy('nombre')
                        ->get();

        $tipos    = Salud::getTipos();
        $estados  = Salud::getEstados();
        $vias     = Salud::getViasAplicacion();
        $unidades = Salud::getUnidadesDosis();
        $codigo   = Salud::generarCodigo();

        $animalPresel = $request->filled('animal_id')
            ? $this->animals()->find($request->animal_id)
            : null;

        return view('salud.create', compact(
            'fincas', 'animales', 'tipos', 'estados', 'vias', 'unidades', 'codigo', 'animalPresel'
        ));
    }

    // ─── store ─────────────────────────────────────────────────────────────────

    public function store(Request $request, \App\Services\WorkspaceRecords $records)
    {
        $record = $records->write($request->user(), 'salud', 'create', $request->all());
        return redirect()->route('salud.index')->with('success', 'Registro de salud '.$record->codigo.' creado exitosamente.');
    }

    // ─── show ──────────────────────────────────────────────────────────────────

    public function show(int $id)
    {
        $registro = $this->authorized()->with(['animal.finca', 'finca'])
            ->findOrFail($id);

        app(\App\Services\FarmReadProjection::class)->animals(collect([$registro]), Auth::user());
        $historialAnimal = $this->authorized()->where('animal_id', $registro->animal_id)
            ->where('id', '!=', $id)
            ->orderBy('fecha_aplicacion', 'desc')
            ->limit(10)
            ->get();

        return view('salud.show', compact('registro', 'historialAnimal'));
    }

    // ─── edit ──────────────────────────────────────────────────────────────────

    public function edit(int $id)
    {
        $registro = $this->authorized()->with(['animal', 'finca'])->findOrFail($id);
        app(\App\Services\FarmReadProjection::class)->animals(collect([$registro]), Auth::user());
        $fincas   = $this->farms()->where('user_id', $registro->user_id)->orderBy('nombre')->get();
        $animales = $this->animals()
                        ->where(fn($q) => $q->where('estado', 'activo')->orWhere('id', $registro->animal_id))
                        ->with('finca')
                        ->orderBy('nombre')
                        ->get();
        if (! $animales->contains('id', $registro->animal_id) && $registro->animal?->historical_reference) {
            $reference = clone $registro->animal;
            $reference->finca_id = $registro->finca_id;
            $reference->setRelation('finca', $registro->finca);
            $animales->push($reference);
        }
        $tipos    = Salud::getTipos();
        $estados  = Salud::getEstados();
        $vias     = Salud::getViasAplicacion();
        $unidades = Salud::getUnidadesDosis();

        return view('salud.edit', compact(
            'registro', 'fincas', 'animales', 'tipos', 'estados', 'vias', 'unidades'
        ));
    }

    // ─── update ────────────────────────────────────────────────────────────────

    public function update(Request $request, int $id, \App\Services\WorkspaceRecords $records)
    {
        $record = $records->find($request->user(), 'salud', $id);
        $records->write($request->user(), 'salud', 'update', $request->all(), $record);
        return redirect()->route('salud.show', $record)->with('success', 'Registro de salud actualizado exitosamente.');
    }

    // ─── destroy ───────────────────────────────────────────────────────────────

    public function destroy(Request $request, int $id, \App\Services\WorkspaceRecords $records)
    {
        $record = $records->find($request->user(), 'salud', $id);
        $records->write($request->user(), 'salud', 'delete', $request->all(), $record);
        return redirect()->route('salud.index')->with('success', 'Registro eliminado exitosamente.');
    }

    // ─── porAnimal ─────────────────────────────────────────────────────────────

    public function porAnimal(int $animalId)
    {
        $animal = $this->animals()->findOrFail($animalId);

        $registros = $this->authorized()->where('animal_id', $animalId)
            ->orderBy('fecha_aplicacion', 'desc')
            ->paginate(15);

        return view('salud.por_animal', compact('animal', 'registros'));
    }
}
