@extends('layouts.dashboard')
@section('title',$registro?'Editar evento reproductivo':'Registrar evento reproductivo')
@section('content')
<section class="calendar-form-panel"><h1>{{ $registro?'Editar evento reproductivo':'Registrar evento reproductivo' }}</h1><p>Las fechas probables son estimaciones. Un diagnóstico requiere valoración veterinaria.</p>
<form data-reproduction-form method="POST" action="{{ $registro?route('reproduccion.update',$registro->id):route('reproduccion.store') }}">@csrf @if($registro)@method('PATCH')<input type="hidden" name="base_version" value="{{ $registro->version }}">@endif
<div class="calendar-filters">
<label>Finca<select name="finca_id" required>@foreach($fincas as $f)<option value="{{ $f->id }}" @selected(old('finca_id',$registro?->finca_id)==$f->id)>{{ $f->nombre }}</option>@endforeach</select></label>
<label>Hembra reproductora<select name="animal_id" required><option value="">Selecciona vaca o novilla</option>@foreach($animales->where('sexo','hembra')->whereIn('tipo',['vaca','novilla']) as $a)<option value="{{ $a->id }}" @selected(old('animal_id',$registro?->animal_id)==$a->id)>{{ $a->nombre?:$a->codigo }}</option>@endforeach</select></label>
<label>Evento<select name="tipo" required>@foreach($tipos as $key=>$label)<option value="{{ $key }}" @selected(old('tipo',$registro?->tipo)===$key)>{{ $label }}</option>@endforeach</select></label>
<label>Fecha<input type="date" name="fecha" required max="{{ today()->toDateString() }}" value="{{ old('fecha',$registro?->fecha?->format('Y-m-d')??today()->toDateString()) }}"></label>
<label>Resultado del diagnóstico<select name="resultado"><option value="">No corresponde</option><option value="positivo" @selected(old('resultado',$registro?->resultado)==='positivo')>Preñez confirmada</option><option value="negativo" @selected(old('resultado',$registro?->resultado)==='negativo')>Preñez descartada</option></select></label>
<label>Padre conocido<select name="padre_id"><option value="">Desconocido / semen externo</option>@foreach($animales->where('sexo','macho') as $a)<option value="{{ $a->id }}" @selected(old('padre_id',$registro?->padre_id)==$a->id)>{{ $a->nombre?:$a->codigo }}</option>@endforeach</select></label>
<label>Duración estimada de gestación (días)<input type="number" min="240" max="310" name="dias_gestacion" required value="{{ old('dias_gestacion',$registro?->dias_gestacion??283) }}"></label>
<label>Próximo control programado<input type="date" name="fecha_control" value="{{ old('fecha_control',$registro?->fecha_control?->format('Y-m-d')) }}"></label>
<label class="calendar-wide">Observaciones y complicaciones<textarea name="observaciones" rows="3" maxlength="20000">{{ old('observaciones',$registro?->observaciones) }}</textarea></label>
</div>
@unless($registro)<section data-reproduction-birth hidden><label class="flex items-center gap-3 py-4"><input type="checkbox" data-create-calves> Crear las fichas de las crías de este parto</label><fieldset data-calves disabled hidden><div data-calves-rows></div><button type="button" data-add-calf class="calendar-primary my-3">Agregar cría</button><p class="text-sm">Cada cría tendrá su propia ficha y conservará el vínculo con la madre y el padre conocido. La finca será la del parto.</p></fieldset></section>@endunless
<div class="calendar-form-actions mt-6"><button type="submit" class="calendar-primary">Guardar evento</button><a href="{{ route('reproduccion.index') }}">Cancelar</a></div>
</form>
<template data-calf-template><div data-calf class="calendar-filters border my-4"><input type="hidden" data-calf-field="record_uuid"><label>Identificador<input data-calf-field="numero" maxlength="100"></label><label>Nombre<input data-calf-field="nombre" maxlength="255"></label><label>Sexo<select data-calf-field="sexo"><option value="hembra">Hembra</option><option value="macho">Macho</option></select></label><label>Raza<input data-calf-field="raza" maxlength="100"></label><label>Peso al nacimiento (kg)<input type="number" step="0.01" min="0" max="9999.99" data-calf-field="peso_actual"></label><label>Potrero<select data-calf-field="potrero_uuid"><option value="">Sin potrero</option></select></label><button type="button" data-remove-calf class="text-red-800 underline py-3">Quitar esta cría</button></div></template>
</section>
@if($model)<script type="application/json" data-reproduction-initial>{!! json_encode($model,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) !!}</script>@endif
@endsection
