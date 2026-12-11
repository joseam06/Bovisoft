@extends('layouts.dashboard')
@section('title','Historial de actividad')
@section('content')
<div class="calendar-heading"><div><h1>Historial de actividad</h1><p>Operaciones confirmadas desde la incorporación de la auditoría. El historial anterior no se reconstruye ni se atribuye a personas sin evidencia.</p></div><a class="calendar-primary" href="{{ route('collaboration.index') }}">Panel administrativo</a></div>
@if(session('success'))<p role="status" class="calendar-form-panel mb-5">{{ session('success') }}</p>@endif
<form class="calendar-filters" method="GET" action="{{ route('audit.index') }}">
    <label>Finca<select name="finca_id"><option value="">Todas</option>@foreach($farms as $farm)<option value="{{ $farm->id }}" @selected(request('finca_id')==$farm->id)>{{ $farm->nombre }}</option>@endforeach</select></label>
    <label>Responsable<select name="actor_id"><option value="">Todos</option>@foreach($actors as $actor)<option value="{{ $actor->actor_id }}" @selected(request('actor_id')==$actor->actor_id)>{{ $actor->actor_name }}</option>@endforeach</select></label>
    <label>Módulo<select name="module"><option value="">Todos</option>@foreach(array_merge(array_keys(\App\Services\WorkspaceModules::MODELS),['invitaciones','accesos']) as $module)<option @selected(request('module')===$module)>{{ $module }}</option>@endforeach</select></label>
    <label>Operación<select name="action"><option value="">Todas</option>@foreach(['create'=>'Creación','update'=>'Edición','delete'=>'Eliminación recuperable','restore'=>'Restauración','purge'=>'Eliminación definitiva','review'=>'Revisión de papelera','revert'=>'Reversión','assign'=>'Asignación','revoke'=>'Revocación','suspend'=>'Suspensión','invite'=>'Invitación','resend'=>'Reenvío','accept'=>'Aceptación','decline'=>'Rechazo','cancel'=>'Cancelación'] as $key=>$label)<option value="{{ $key }}" @selected(request('action')===$key)>{{ $label }}</option>@endforeach</select></label>
    <label>Desde<input type="date" name="desde" value="{{ request('desde') }}"></label><label>Hasta<input type="date" name="hasta" value="{{ request('hasta') }}"></label>
    <label>Código o UUID del registro<input type="search" name="q" maxlength="100" value="{{ request('q') }}"></label><button class="calendar-primary" type="submit">Filtrar</button>
</form>
<section class="calendar-form-panel"><h2 class="text-xl font-bold mb-4">Operaciones registradas</h2>
@forelse($events as $event)<article class="py-4 border-b"><a class="underline font-bold text-red-800 min-h-11 inline-flex items-center" href="{{ route('audit.show',$event->id) }}">{{ $event->actor_name }} · {{ $event->module }} · {{ $event->after_values['codigo']??$event->record_uuid }}</a><p class="text-sm">{{ ['create'=>'Creación','update'=>'Edición','delete'=>'Eliminación recuperable','restore'=>'Restauración','purge'=>'Eliminación definitiva','review'=>'Revisión de papelera','revert'=>'Reversión','assign'=>'Asignación','revoke'=>'Revocación','suspend'=>'Suspensión','invite'=>'Invitación','resend'=>'Reenvío','accept'=>'Aceptación','decline'=>'Rechazo','cancel'=>'Cancelación'][$event->action]??$event->action }} · {{ $event->confirmed_at->format('d/m/Y H:i:s T') }} · {{ $event->actor_role }} · {{ count($event->changed_fields) }} campo(s)</p></article>@empty<p>Todavía no hay operaciones para estos filtros.</p>@endforelse
{{ $events->links() }}</section>
@endsection
