@extends('layouts.dashboard')
@section('title',$actividad?'Editar actividad':'Crear actividad')
@section('content')
<section class="calendar-form-panel"><h1>{{ $actividad?'Editar actividad':'Crear actividad' }}</h1>
<p>Las actividades planifican el trabajo; no registran automáticamente tratamientos, movimientos ni pagos.</p>
<form method="POST" action="{{ $actividad?route('calendario.update',$actividad->id):route('calendario.store') }}" data-calendar-form>
@csrf
@if($actividad)@method('PATCH')<input type="hidden" name="base_version" value="{{ $actividad->version }}">@endif
<div class="calendar-filters">
    <label class="calendar-wide">Actividad<input name="titulo" maxlength="160" required value="{{ old('titulo',$actividad?->titulo) }}"></label>
    <label>Categoría<select name="categoria" required>@foreach($categorias as $key=>$label)<option value="{{ $key }}" @selected(old('categoria',$actividad?->categoria??'personalizada')===$key)>{{ $label }}</option>@endforeach</select></label>
    <label>Finca<select name="finca_id" required><option value="">Selecciona una finca</option>@foreach($fincas as $f)<option value="{{ $f->id }}" @selected(old('finca_id',$actividad?->finca_id)==$f->id)>{{ $f->nombre }}{{ $f->activa?'':' (inactiva)' }}</option>@endforeach</select></label>
    <label>Animal (opcional)<select name="animal_id"><option value="">Sin animal</option>@foreach($animales as $a)<option value="{{ $a->id }}" data-finca="{{ $a->finca_id }}" @selected(old('animal_id',$actividad?->animal_id)==$a->id)>{{ $a->codigo }} · {{ $a->nombre }}</option>@endforeach</select></label>
    <label>Potrero (opcional)<select name="potrero_id"><option value="">Sin potrero</option>@foreach($potreros as $p)<option value="{{ $p->id }}" data-finca="{{ $p->finca_id }}" @selected(old('potrero_id',$actividad?->potrero_id)==$p->id)>{{ $p->nombre }}</option>@endforeach</select></label>
    <label>Fecha<input type="date" name="fecha" required value="{{ old('fecha',$actividad?->fecha?->format('Y-m-d')??today()->toDateString()) }}"></label>
    <label>Hora (opcional)<input type="time" name="hora" value="{{ old('hora',$actividad?->hora) }}"></label>
    <label>Zona horaria<input name="zona_horaria" required list="calendar-timezones" value="{{ old('zona_horaria',$actividad?->zona_horaria??'America/Bogota') }}"><datalist id="calendar-timezones"><option>America/Bogota</option><option>America/Lima</option><option>America/Caracas</option><option>America/Mexico_City</option><option>UTC</option></datalist></label>
    <label>Estado de la actividad o serie<select name="estado">@foreach(['pendiente'=>'Pendiente','completada'=>'Completada','cancelada'=>'Cancelada'] as $key=>$label)<option value="{{ $key }}" @selected(old('estado',$actividad?->estado??'pendiente')===$key)>{{ $label }}</option>@endforeach</select></label>
    <label>Repetición<select name="repeticion">@foreach(['ninguna'=>'No repetir','diaria'=>'Cada día','semanal'=>'Cada semana','mensual'=>'Cada mes'] as $key=>$label)<option value="{{ $key }}" @selected(old('repeticion',$actividad?->repeticion??'ninguna')===$key)>{{ $label }}</option>@endforeach</select></label>
    <label>Repetir hasta<input type="date" name="hasta" value="{{ old('hasta',$actividad?->hasta?->format('Y-m-d')) }}"></label>
    <label>Anticipación del recordatorio<select name="recordatorio_minutos">@foreach([0=>'Sin recordatorio',60=>'Una hora',1440=>'Un día',10080=>'Una semana'] as $key=>$label)<option value="{{ $key }}" @selected((int)old('recordatorio_minutos',$actividad?->recordatorio_minutos??0)===$key)>{{ $label }}</option>@endforeach</select></label>
    @if($actividad)<label class="calendar-wide" data-calendar-occurrence @if(!request('ocurrencia')) hidden @endif><span>Estado solo para <span data-calendar-occurrence-date>{{ request('ocurrencia') }}</span></span><input type="hidden" name="ocurrencia_fecha" value="{{ request('ocurrencia') }}" @disabled(!request('ocurrencia'))><select name="estado_ocurrencia" @disabled(!request('ocurrencia'))>@foreach(['pendiente'=>'Pendiente','completada'=>'Completada','cancelada'=>'Cancelada'] as $key=>$label)<option value="{{ $key }}" @selected(($actividad->excepciones[request('ocurrencia')]??$actividad->estado)===$key)>{{ $label }}</option>@endforeach</select><small>Los cambios de título, fecha u horario se aplican a la serie. Este estado se aplica solo a esta ocurrencia.</small></label>@endif
    <label class="calendar-wide">Observaciones<textarea name="observaciones" maxlength="20000" rows="3">{{ old('observaciones',$actividad?->observaciones) }}</textarea></label>
</div>
<p class="calendar-source">La repetición mensual usa el último día del mes si la fecha original no existe en ese mes. Los recordatorios push requieren activar notificaciones cuando estén disponibles.</p>
<div class="calendar-form-actions"><button class="calendar-primary" type="submit">Guardar actividad</button><a href="{{ route('calendario.index') }}">Volver al calendario</a></div>
</form></section>
@endsection
