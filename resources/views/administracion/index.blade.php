@extends('layouts.dashboard')
@section('title','Panel administrativo')
@section('content')
<section class="space-y-6">
    @if(session('success'))<p role="status" class="calendar-form-panel text-green-800">{{ session('success') }}</p>@endif
    <div class="calendar-heading"><div><h1>Panel administrativo</h1><p>Gestiona los accesos a tus fincas. Estas acciones requieren Internet.</p></div><a href="{{ route('audit.index') }}" class="calendar-primary">Historial de actividad</a></div>
    <form method="GET" class="calendar-filters" action="{{ route('collaboration.index') }}">
        <label>Finca<select name="finca_id"><option value="">Todas mis fincas</option>@foreach($farms as $farm)<option value="{{ $farm->id }}" @selected(request('finca_id')==$farm->id)>{{ $farm->nombre }}</option>@endforeach</select></label>
        <label>Colaborador conocido<input type="search" name="q" value="{{ request('q') }}" placeholder="Buscar por nombre" maxlength="100"></label>
        <button class="calendar-primary" type="submit">Filtrar</button>
    </form>
    <dl class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach(['Fincas propias'=>request('finca_id')?1:$farms->count(),'Veterinarios activos'=>$members->where('status','active')->unique('user_id')->count(),'Invitaciones pendientes'=>$pending,'Registros en papelera'=>$trash] as $label=>$value)
        <div class="calendar-form-panel"><dt class="text-sm text-gray-600">{{ $label }}</dt><dd class="text-2xl font-bold text-red-800 mt-2">{{ $value }}</dd></div>
        @endforeach
    </dl>
    <a class="calendar-primary" href="{{ route('trash.index') }}">Revisar papelera</a>
    <section class="calendar-form-panel"><h2 class="text-xl font-bold mb-4">Invitar veterinario</h2>
        <p class="text-sm text-gray-600 mb-4">El acceso se concede cuando el destinatario acepta con su correo verificado. No se publica un directorio de usuarios.</p>
        <form method="POST" action="{{ route('collaboration.invite') }}" class="space-y-4">@csrf
            <label class="block font-semibold">Correo del destinatario<input class="block w-full rounded-lg mt-2" type="email" name="email" required maxlength="255" value="{{ old('email') }}"></label>
            <fieldset><legend class="font-semibold">Fincas que podrá gestionar</legend><div class="grid sm:grid-cols-2 gap-2 mt-2">@foreach($farms as $farm)<label class="flex items-center gap-3 min-h-11"><input type="checkbox" name="farm_ids[]" value="{{ $farm->id }}">{{ $farm->nombre }}</label>@endforeach</div></fieldset>
            <button type="submit" class="calendar-primary" @disabled($farms->isEmpty())>Enviar invitación</button>
        </form>
    </section>
    <section class="calendar-form-panel"><h2 class="text-xl font-bold mb-4">Veterinarios y asignaciones</h2>
        @forelse($members as $member)
        <article class="border-b py-4 flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0"><p class="font-semibold break-words">{{ $member->user->name }}</p><p class="text-sm break-all">{{ $member->user->email }}</p><p class="text-sm">{{ $member->finca->nombre }} · {{ ['active'=>'Activo','suspended'=>'Suspendido','revoked'=>'Revocado'][$member->status] }}</p></div>
            @if($member->user->profile_photo_path&&$member->status!=='revoked')<img class="w-11 h-11 rounded-full object-cover" loading="lazy" src="{{ route('collaboration.photo',$member->user_id) }}" alt="Foto de {{ $member->user->name }}">@endif
            <div class="flex flex-wrap gap-3">@foreach($member->status==='active'?['suspend'=>'Suspender','revoke'=>'Revocar']:($member->status==='suspended'?['assign'=>'Reactivar','revoke'=>'Revocar']:['assign'=>'Asignar nuevamente']) as $action=>$label)
                <form method="POST" action="{{ route('collaboration.membership') }}">@csrf<input type="hidden" name="finca_id" value="{{ $member->finca_id }}"><input type="hidden" name="veterinario_id" value="{{ $member->user_id }}"><input type="hidden" name="version" value="{{ $member->version }}"><input type="hidden" name="action" value="{{ $action }}"><button type="submit" class="underline font-semibold min-h-11 text-red-800">{{ $label }}</button></form>
            @endforeach</div>
        </article>
        @empty<p>No hay colaboradores para estos filtros. Invita a un veterinario para comenzar.</p>@endforelse
        @if($known->isNotEmpty()&&$farms->isNotEmpty())
        <form method="POST" action="{{ route('collaboration.membership') }}" class="calendar-filters mt-5">@csrf<input type="hidden" name="action" value="assign">
            <label>Veterinario que ya aceptó<select name="veterinario_id" required>@foreach($known as $vet)<option value="{{ $vet->id }}">{{ $vet->name }}</option>@endforeach</select></label>
            <label>Nueva asignación<select name="finca_id" required>@foreach($farms as $farm)<option value="{{ $farm->id }}">{{ $farm->nombre }}</option>@endforeach</select></label><button type="submit" class="calendar-primary">Asignar finca</button>
        </form>@endif
    </section>
    <section class="calendar-form-panel"><h2 class="text-xl font-bold mb-4">Invitaciones enviadas</h2>
        @forelse($invitations as $invite)<article class="border-b py-4"><p class="font-semibold break-all">{{ $invite->email_identity }}</p><p class="text-sm">{{ ['pending'=>'Pendiente','accepted'=>'Aceptada','declined'=>'Rechazada','cancelled'=>'Cancelada'][$invite->status] }}{{ $invite->status==='pending'&&$invite->expires_at->isPast()?' · Vencida':'' }} · Vence {{ $invite->expires_at->format('d/m/Y') }}</p>
            <p class="text-sm">{{ ['pending'=>'Correo pendiente de envío','sent'=>'Correo aceptado por el transporte de envío','failed'=>'No se pudo enviar el correo. Puedes reenviarlo.'][$invite->mail_status] }}</p>
            @if($invite->status==='pending')<div class="flex flex-wrap gap-5 mt-2">
                <form method="POST" action="{{ route('collaboration.resend',$invite->id) }}">@csrf<input type="hidden" name="version" value="{{ $invite->version }}"><button class="underline font-semibold min-h-11" type="submit">Reenviar</button></form>
                <form method="POST" action="{{ route('collaboration.cancel',$invite->id) }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $invite->version }}"><button class="underline text-red-800 font-semibold min-h-11" type="submit">Cancelar invitación</button></form>
            </div>@endif</article>@empty<p>No has enviado invitaciones.</p>@endforelse
        {{ $invitations->links() }}
    </section>
    <section class="calendar-form-panel"><h2 class="text-xl font-bold mb-3">Movimientos recientes</h2><ul class="space-y-2">@forelse($recent as $event)<li>{{ ucfirst($event->module) }} · {{ \Carbon\Carbon::parse($event->created_at)->format('d/m/Y H:i') }}</li>@empty<li>No hay movimientos para mostrar.</li>@endforelse</ul></section>
</section>
@endsection
