@extends('layouts.dashboard')
@section('title','Papelera de reciclaje')
@section('content')
<div class="calendar-heading"><div><h1>Papelera de reciclaje</h1><p>Los registros eliminados se conservan para revisión. No se borran automáticamente.</p></div><a class="calendar-primary" href="{{ route('collaboration.index') }}">Panel administrativo</a></div>
@if(session('success'))<p role="status" class="calendar-form-panel mb-5">{{ session('success') }}</p>@endif
<form method="GET" action="{{ route('trash.index') }}" class="calendar-filters"><label>Tipo de registro<select name="module">@foreach($counts as $key=>$count)<option value="{{ $key }}" @selected($key===$module)>{{ ucfirst($key) }} ({{ $count }})</option>@endforeach</select></label>
<label>Finca<select name="finca_id"><option value="">Todas</option>@foreach($farms as $farm)<option value="{{ $farm->id }}" @selected(request('finca_id')==$farm->id)>{{ $farm->nombre }}</option>@endforeach</select></label><button type="submit" class="calendar-primary">Filtrar</button></form>
<section class="calendar-form-panel"><h2 class="text-xl font-bold mb-4">Registros conservados</h2>
@forelse($records as $record)@php($event=$events[$record->client_uuid]??null)<article class="border-b py-4 space-y-2">
    <a class="underline font-bold text-red-800 min-h-11 inline-flex items-center" href="{{ route('trash.show',[$module,$record->client_uuid]) }}">{{ $record->codigo }} · {{ $record->nombre??$record->titulo??'Registro conservado' }}</a>
    <p>{{ $module==='fincas'?$record->nombre:($farms->firstWhere('id',$record->finca_id)?->nombre??'Finca no disponible') }}</p>
    <p class="text-sm">Eliminado por {{ $event?->actor_name??'Responsable no registrado antes de la auditoría' }} · {{ $record->deleted_at->format('d/m/Y H:i T') }}</p>
    <p class="text-sm">{{ (int)($reviews[$record->client_uuid]??0)===(int)$record->version?'Revisado; se conserva en papelera':'Pendiente de revisión' }}. Motivo de eliminación: no registrado.</p>
</article>@empty<p>No hay registros eliminados para estos filtros.</p>@endforelse
{{ $records->links() }}</section>
@endsection
