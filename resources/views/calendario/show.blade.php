@extends('layouts.dashboard')
@section('title','Actividad ganadera')
@section('content')
<section class="calendar-form-panel"><h1 data-offline-field="titulo">{{ $actividad->titulo }}</h1>
<p class="mt-3">Fecha consultada: <strong data-calendar-selected-date>{{ $ocurrencia }}</strong> · <span data-calendar-selected-state>{{ $actividad->estado==='cancelada'?'cancelada':($actividad->excepciones[$ocurrencia]??$actividad->estado) }}</span></p>
<dl class="calendar-filters"><div><dt>Fecha de la actividad</dt><dd data-offline-field="fecha">{{ $actividad->fecha->format('Y-m-d') }}</dd></div><div><dt>Hora</dt><dd data-offline-field="hora">{{ $actividad->hora??'Todo el día' }}</dd></div><div><dt>Estado de la serie</dt><dd data-offline-field="estado">{{ $actividad->estado }}</dd></div><div><dt>Repetición</dt><dd data-offline-field="repeticion">{{ $actividad->repeticion }}</dd></div><div><dt>Zona horaria</dt><dd data-offline-field="zona_horaria">{{ $actividad->zona_horaria }}</dd></div><div><dt>Observaciones</dt><dd data-offline-field="observaciones">{{ $actividad->observaciones??'Sin observaciones' }}</dd></div></dl>
<div class="calendar-form-actions"><a class="calendar-primary" href="{{ route('calendario.edit',$actividad->id) }}">Editar actividad o serie</a><a data-calendar-occurrence-link href="{{ route('calendario.edit',[$actividad->id,'ocurrencia'=>$ocurrencia]) }}">Completar o cancelar esta fecha</a><a href="{{ route('calendario.index') }}">Volver al calendario</a></div>
<form method="POST" action="{{ route('calendario.destroy',$actividad->id) }}" class="mt-6">@csrf @method('DELETE')<input type="hidden" name="base_version" value="{{ $actividad->version }}"><button type="submit" class="text-red-800 underline py-3">Eliminar actividad personalizada</button></form>
</section>
@endsection
