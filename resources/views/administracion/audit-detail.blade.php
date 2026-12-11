@extends('layouts.dashboard')
@section('title',isset($preview)?'Confirmar reversión':'Detalle de actividad')
@section('content')
<section class="calendar-form-panel space-y-5"><h1 class="text-2xl font-bold">{{ isset($preview)?'Revisar reversión':'Detalle de actividad' }}</h1>
<p>{{ $event->actor_name }} · {{ $event->actor_role }} · {{ $event->confirmed_at->format('d/m/Y H:i:s T') }}</p><p>Módulo: {{ $event->module }} · Versión confirmada: {{ $event->record_version }}</p>
<p class="text-sm">Origen: {{ ['sincronizacion'=>'Protocolo de sincronización (puede incluir envíos online y pendientes)','sync_offline_declarado'=>'Sin conexión, según lo declarado por el navegador','sync_online_declarado'=>'Online, según lo declarado por el navegador'][$event->source]??$event->source }}. {{ $event->declared_at?'Momento local declarado: '.$event->declared_at->format('d/m/Y H:i:s T'):'Sin momento local declarado.' }} El reloj del dispositivo puede ser inexacto; la confirmación del servidor se muestra arriba.</p>
<p class="text-sm text-gray-600">Puedes desplazar horizontalmente la comparación para ver ambos valores.</p>
<div class="overflow-x-auto" tabindex="0" role="region" aria-label="Comparación de valores anteriores y posteriores"><table class="w-full text-left"><thead><tr><th class="p-3">Campo</th><th class="p-3">Antes{{ isset($preview)?' · valor a restaurar':'' }}</th><th class="p-3">Después</th></tr></thead><tbody>
@foreach($event->changed_fields as $field)<tr class="border-t"><th class="p-3">{{ ['descripcion'=>'Descripción','codigo'=>'Código','observaciones'=>'Observaciones','fecha_aplicacion'=>'Fecha de aplicación','finca_id'=>'Finca','animal_id'=>'Animal','potrero_id'=>'Potrero'][$field]??ucfirst(str_replace('_',' ',$field)) }}</th>@foreach([$event->before_values[$field]??null,$event->after_values[$field]??null] as $value)<td class="p-3 break-words">@include('administracion.audit-value',['value'=>$value])</td>@endforeach</tr>@endforeach
</tbody></table></div>
@if(isset($preview))<p>Se validarán nuevamente los permisos, las relaciones y la versión. Si otro usuario guardó cambios posteriores, esta reversión se rechazará.</p>
<form method="POST" action="{{ route('audit.revert',$event->id) }}" class="space-y-4">@csrf<input type="hidden" name="base_version" value="{{ $event->record_version }}"><label class="flex items-center gap-3 min-h-11"><input type="checkbox" name="confirmar" value="1" required> He revisado los valores y confirmo la reversión.</label><button class="calendar-primary" type="submit">Confirmar reversión</button></form>
@elseif(in_array($event->action,['update','revert','photo'])&&in_array($event->module,['fincas','animales','potreros','produccion','salud','actividades','reproduccion','perfil']))<a class="calendar-primary" href="{{ route('audit.preview',$event->id) }}">Revisar posible reversión</a>
@else<p>Esta operación utiliza sus acciones específicas y no admite una reversión automática.</p>@endif
<a class="underline font-semibold min-h-11 inline-flex items-center" href="{{ route('audit.index') }}">Volver al historial</a></section>
@endsection
