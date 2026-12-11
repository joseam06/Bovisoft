@extends('layouts.dashboard')
@section('title','Invitaciones a fincas')
@section('content')
@if(session('success'))<p role="status" class="calendar-form-panel mb-5 text-green-800">{{ session('success') }}</p>@endif
<section class="space-y-5"><div class="calendar-heading"><div><h1>Invitaciones a fincas</h1><p>Revisa los accesos antes de aceptar. Tu cuenta y tus registros mantienen su identidad.</p></div></div>
@forelse($invitations as $invite)<article class="calendar-form-panel"><h2 class="text-xl font-bold">{{ $invite->owner_name }} te invita a colaborar</h2><p class="mt-2">{{ implode(' · ',$invite->farm_names) }} · Vence {{ $invite->expires_at->format('d/m/Y') }}</p>
    <p class="text-sm text-gray-600 mt-2">Podrás gestionar las operaciones ganaderas. La administración de accesos y las eliminaciones definitivas quedan a cargo del propietario.</p>
    <form class="flex flex-wrap gap-4 mt-5" method="POST" action="{{ route('invitations.resolve',$invite->id) }}">@csrf<button class="calendar-primary" type="submit" name="decision" value="accept">Aceptar invitación</button><button class="underline font-semibold min-h-11" type="submit" name="decision" value="decline">Rechazar</button></form>
</article>@empty<div class="calendar-form-panel"><h2 class="font-bold">No tienes invitaciones pendientes</h2><p class="mt-2">Pide al propietario que te invite al correo verificado de tu cuenta.</p></div>@endforelse
{{ $invitations->links() }}</section>
@endsection
