<div class="profile-block">
    <h3 class="font-bold text-gray-900 mb-3">{{ $user->isVeterinarian()?'Fincas asignadas':'Mis fincas y colaboradores' }}</h3>
    <p data-profile-bindings-note class="text-sm text-gray-700 mb-4">{{ $user->isVeterinarian()?'Solo se muestran asignaciones aceptadas y activas. Las invitaciones se gestionan con conexión.':'Conservas el control de tus fincas y de los accesos concedidos.' }}</p>
    <div data-profile-bindings>
    @isset($bindings)
        <p class="font-semibold mb-3">{{ $bindings->total() }} finca(s) {{ $user->isOwner()?'· '.$collaborators.' veterinario(s) con acceso activo':'' }}</p>
        <ul class="divide-y divide-red-100">@forelse($bindings as $farm)<li class="py-3"><a class="text-red-800 underline font-bold min-h-11 inline-flex items-center" href="{{ route('fincas.show',$farm) }}">{{ $farm->nombre }}</a>@if($user->isVeterinarian())<p class="text-sm text-gray-700">Propietario: {{ $farm->user->name }}</p>@endif</li>@empty<li class="py-3">{{ $user->isVeterinarian()?'Aún no tienes fincas asignadas. Recibe y acepta la invitación de un propietario para empezar.':'Todavía no has registrado fincas.' }}</li>@endforelse</ul>
        {{ $bindings->withQueryString()->links() }}
    @else<p>El resumen se obtiene de los datos disponibles en este dispositivo.</p>@endisset
    </div>
    <div data-online-sensitive class="mt-4">@if($user->isOwner())<a href="{{ route('collaboration.index') }}" class="text-red-800 underline font-bold min-h-11 inline-flex items-center">Administrar colaboradores e invitaciones</a>@else<a href="{{ url('/invitaciones') }}" class="text-red-800 underline font-bold min-h-11 inline-flex items-center">Revisar mis invitaciones</a>@endif</div>
</div>
