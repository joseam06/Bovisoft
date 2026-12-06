@extends('layouts.dashboard')
@section('title','Calendario ganadero')
@section('content')
<section data-calendar-root>
    <div class="calendar-heading"><div><h1>Calendario ganadero</h1><p>Planifica tu trabajo y consulta los eventos de tus registros.</p></div><a class="calendar-primary" href="{{ route('calendario.create') }}">Crear actividad</a></div>
    <form method="GET" action="{{ route('calendario.index') }}" class="calendar-filters">
        <label>Vista<select name="vista">@foreach(['mes'=>'Mes','semana'=>'Semana','dia'=>'Día','agenda'=>'Agenda'] as $key=>$label)<option value="{{ $key }}" @selected($vista===$key)>{{ $label }}</option>@endforeach</select></label>
        <label>Fecha<input type="date" name="fecha" value="{{ $fecha }}" required></label>
        <label>Finca<select name="finca_id" data-calendar-filter="fincas"><option value="">Todas mis fincas</option>@foreach($fincas as $f)<option value="{{ $f->id }}" @selected(($filtros['finca_id']??null)==$f->id)>{{ $f->nombre }}</option>@endforeach</select></label>
        <label>Animal<select name="animal_id" data-calendar-filter="animales"><option value="">Todos mis animales</option>@foreach($animales as $a)<option value="{{ $a->id }}" @selected(($filtros['animal_id']??null)==$a->id)>{{ $a->codigo }} · {{ $a->nombre }}</option>@endforeach</select></label>
        <label>Potrero<select name="potrero_id" data-calendar-filter="potreros"><option value="">Todos mis potreros</option>@foreach($potreros as $p)<option value="{{ $p->id }}" @selected(($filtros['potrero_id']??null)==$p->id)>{{ $p->nombre }}</option>@endforeach</select></label>
        <label>Categoría<select name="categoria"><option value="">Todas</option>@foreach($categorias as $key=>$label)<option value="{{ $key }}" @selected(($filtros['categoria']??null)==$key)>{{ $label }}</option>@endforeach</select></label>
        <label>Estado<select name="estado"><option value="">Todos</option>@foreach(['pendiente'=>'Pendiente','vencida'=>'Vencida','completada'=>'Completada','cancelada'=>'Cancelada'] as $key=>$label)<option value="{{ $key }}" @selected(($filtros['estado']??null)===$key)>{{ $label }}</option>@endforeach</select></label>
        <label>Desde (agenda)<input type="date" name="desde" value="{{ $desde }}"></label><label>Hasta (agenda)<input type="date" name="hasta" value="{{ $hasta }}"></label>
        <button class="calendar-primary" type="submit">Aplicar filtros</button>
    </form>
    <div class="calendar-toolbar"><a data-calendar-previous href="?fecha={{ \Carbon\CarbonImmutable::parse($fecha)->subMonthNoOverflow()->toDateString() }}">Anterior</a><h2 data-calendar-title>{{ $fecha }}</h2><a data-calendar-today href="?fecha={{ today()->toDateString() }}">Hoy</a><a data-calendar-next href="?fecha={{ \Carbon\CarbonImmutable::parse($fecha)->addMonthNoOverflow()->toDateString() }}">Siguiente</a></div>
    <p class="calendar-source" data-calendar-source>Registros autorizados de tu cuenta. Los eventos automáticos se modifican en su módulo de origen.</p>
    <div data-calendar-grid class="calendar-grid" aria-label="Eventos del calendario"></div>
    <p data-calendar-empty class="calendar-empty" hidden>No hay actividades ni eventos para estos filtros y fechas.</p>
    @php $calendarData=['eventos'=>$eventos,'fecha'=>$fecha,'vista'=>$vista,'desde'=>$desde,'hasta'=>$hasta]; @endphp
    <script type="application/json" data-calendar-initial>@json($calendarData)</script>
</section>
@endsection
