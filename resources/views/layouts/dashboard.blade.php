<!DOCTYPE html>
<html lang="es">
<head>
    <link rel="icon" href="/favicon.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('components.pwa-head')
    @unless($offlineShell ?? false)
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @endunless
    <title>@yield('title', 'Dashboard') - Bovisoft</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/vendor/inter/inter.css">
    @if(request()->is('fincas/*') && !($offlineShell ?? false))
    <link rel="stylesheet" href="/vendor/leaflet/leaflet.css" />
    <script src="/vendor/leaflet/leaflet.js"></script>
    @endif
    @if(request()->is('produccion', 'finanzas') && !($offlineShell ?? false))
    <script src="/vendor/chart/chart.js"></script>
    @endif
    
    <style>
        
        body {
            font-family: 'Inter', sans-serif;
        }
        
        /* Degradado ROJO CON NEGRO igual al welcome */
        .bg-gradient-main {
            background: linear-gradient(135deg, #7c2d12 0%, #991b1b 25%, #dc2626 50%, #b91c1c 75%, #450a0a 100%);
        }
        
        .bg-gradient-sidebar {
            background: linear-gradient(180deg, #450a0a 0%, #7c2d12 50%, #000000 100%);
        }
        
        .section-divider {
            height: 2px;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3) 50%, transparent);
        }
        
        .card-hover {
            transition: all 0.3s ease;
        }
        
        .card-hover:hover {
            transform: translateY(-8px);
            box-shadow: 0 20px 40px rgba(220, 38, 38, 0.3);
        }
        
        .stat-card {
            background: linear-gradient(135deg, rgba(255,255,255,0.95) 0%, rgba(255,255,255,0.98) 100%);
            backdrop-filter: blur(10px);
        }
        
        .sidebar-link {
            position: relative;
            overflow: hidden;
        }
        
        .sidebar-link::before {
            content: '';
            position: absolute;
            left: 0;
            top: 0;
            height: 100%;
            width: 4px;
            background: #dc2626;
            transform: scaleY(0);
            transition: transform 0.2s ease;
        }
        
        .sidebar-link:hover::before,
        .sidebar-link.active::before {
            transform: scaleY(1);
        }
        
        .glass-effect {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.2);
        }
        
        #map {
            height: 400px;
            border-radius: 1rem;
        }
        
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        
        ::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.1);
        }
        
        ::-webkit-scrollbar-thumb {
            background: #dc2626;
            border-radius: 4px;
        }
        
        ::-webkit-scrollbar-thumb:hover {
            background: #991b1b;
        }
        
        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .animate-slide-up {
            animation: slideUp 0.6s ease-out;
        }
        
        @keyframes pulse-glow {
            0%, 100% {
                box-shadow: 0 0 20px rgba(220, 38, 38, 0.5);
            }
            50% {
                box-shadow: 0 0 30px rgba(220, 38, 38, 0.8);
            }
        }
        
        .pulse-glow {
            animation: pulse-glow 2s infinite;
        }
    </style>
    
    <script>
        if (window.tailwind) window.tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        primary: {
                            50: '#fef2f2',
                            100: '#fee2e2',
                            200: '#fecaca',
                            300: '#fca5a5',
                            400: '#f87171',
                            500: '#ef4444',
                            600: '#dc2626',
                            700: '#b91c1c',
                            800: '#991b1b',
                            900: '#7c2d12',
                        }
                    }
                }
            }
        }
    </script>
</head>

<body class="bovi-dashboard bg-gradient-main min-h-screen" data-workspace-shell="{{ ($workspaceShell ?? false) ? 'true' : 'false' }}" data-bovi-private="{{ ($offlineShell ?? false) ? 'false' : 'true' }}" data-bovi-account="{{ ($offlineShell ?? false) ? '' : auth()->id() }}">

    <!-- SIDEBAR -->
    <aside id="sidebar" aria-label="Navegación principal" class="group fixed left-0 top-0 h-screen bg-gradient-sidebar shadow-2xl transition-all duration-300 ease-in-out w-20 hover:w-64 z-40 overflow-hidden border-r-4 border-red-700/50">
        
        <!-- Logo / Brand -->
        <div class="p-4 flex items-center space-x-3 border-b border-red-900/50">
            <div class="w-12 h-12 bg-white rounded-xl flex items-center justify-center flex-shrink-0 shadow-lg p-1">
                <img src="{{ asset('images/logored.png') }}" alt="Bovisoft Logo" class="w-full h-full object-contain">
            </div>
            <span class="text-white font-bold text-xl opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap">Bovisoft</span>
            <button id="nav-close" type="button" class="bovi-mobile-only ml-auto text-white rounded-xl" aria-label="Cerrar menú"><i class="fa-solid fa-xmark text-xl" aria-hidden="true"></i></button>
        </div>

        <!-- Navigation Menu -->
        <nav class="mt-6 px-3 space-y-2">
            @if(auth()->user()?->isOwner())
            <a href="{{ route('collaboration.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200"><i class="fa-solid fa-user-shield w-5" aria-hidden="true"></i><span class="ml-3 opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap">Panel administrativo</span></a>
            @elseif(auth()->user()?->isVeterinarian())
            <a href="{{ route('invitations.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200"><i class="fa-solid fa-envelope w-5" aria-hidden="true"></i><span class="ml-3 opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap">Invitaciones</span></a>
            @endif
            <a href="{{ route('dashboard') }}" class="sidebar-link flex items-center px-4 py-3 text-white rounded-xl hover:bg-red-700/30 transition-all duration-200 {{ request()->routeIs('dashboard') ? 'bg-red-700/30 active' : '' }}">
                <i class="fa-solid fa-gauge-high text-xl w-6 flex-shrink-0"></i>
                <span class="ml-4 opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap font-medium">Inicio</span>
            </a>

            <a href="{{ route('animales.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200">
                <i class="fa-solid fa-cow text-xl w-6 flex-shrink-0"></i>
                <span class="ml-4 opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap font-medium">Ganado</span>
            </a>

            <a href="{{ route('fincas.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200">
                <i class="fa-solid fa-map-location-dot text-xl w-6 flex-shrink-0"></i>
                <span class="ml-4 opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap font-medium">Fincas</span>
            </a>

            <a href="{{ route('calendario.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200"><i class="fa-solid fa-calendar-days w-5" aria-hidden="true"></i><span class="ml-3 opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap">Calendario</span></a>
            <a href="{{ route('reproduccion.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200"><i class="fa-solid fa-dna w-5" aria-hidden="true"></i><span class="ml-3 opacity-0 group-hover:opacity-100 transition-opacity duration-200 whitespace-nowrap">Reproducción</span></a>
            <a href="{{ route('salud.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200">
                <i class="fa-solid fa-heart-pulse text-xl w-6 flex-shrink-0"></i>
                <span class="ml-4 opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap font-medium">Salud</span>

            </a>  
            

            <a href="{{ route('produccion.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200">
                <i class="fa-solid fa-chart-line text-xl w-6 flex-shrink-0"></i>
                <span class="ml-4 opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap font-medium">Producción</span>
            </a>

            <a href="{{ route('finanzas.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200">
                <i class="fa-solid fa-money-bill-trend-up text-xl w-6 flex-shrink-0"></i>
                <span class="ml-4 opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap font-medium">Finanzas</span>
            </a>

            <a href="{{ route('alertas.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200">
                <i class="fa-solid fa-bell text-xl w-6 flex-shrink-0"></i>
                <span class="ml-4 opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap font-medium">Alertas</span>
            </a>

            <a href="{{ route('reportes.index') }}" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200">
                <i class="fa-solid fa-file-alt text-xl w-6 flex-shrink-0"></i>
                <span class="ml-4 opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap font-medium">Reportes</span>
            </a>
        </nav>

        <!-- Settings at Bottom -->
         <!-- <div class="absolute bottom-0 left-0 right-0 p-3 border-t border-red-900/50 space-y-2">
            <a href="#" class="sidebar-link flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200">
                <i class="fa-solid fa-gear text-xl w-6 flex-shrink-0"></i>
                <span class="ml-4 opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap font-medium">Configuración</span>
            </a>-->
            <!--
            <form method="POST" action="{{ route('logout') }}" id="logout-form">
                @unless($offlineShell ?? false)
                @csrf
                @endunless
                <button type="submit" class="sidebar-link w-full flex items-center px-4 py-3 text-white/70 rounded-xl hover:bg-red-700/30 hover:text-white transition-all duration-200">
                    <i class="fa-solid fa-right-from-bracket text-xl w-6 flex-shrink-0"></i>
                    <span class="ml-4 opacity-0 group-hover:opacity-100 transition-opacity duration-300 whitespace-nowrap font-medium">Cerrar Sesión</span>
                </button>
            </form>
            </a-->
    </aside>
    <button id="nav-backdrop" type="button" aria-label="Cerrar menú" hidden></button>

    <!-- MAIN CONTENT -->
    <div id="app-content" class="app-content ml-20 min-h-screen transition-all duration-300">
        
        <!-- TOP HEADER -->
        <header class="app-header glass-effect sticky top-0 z-30 shadow-xl">
            <div class="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-6 py-4">
                <button id="nav-toggle" type="button" class="bovi-mobile-only text-red-800 rounded-xl" aria-label="Abrir menú" aria-controls="sidebar" aria-expanded="false"><i class="fa-solid fa-bars text-xl" aria-hidden="true"></i></button>
                @include('components.global-search')

                <!-- Right Side Icons -->
                <div class="app-header-actions flex flex-wrap items-center gap-2 sm:gap-4 min-w-0">
                    <!-- Notifications -->
                    <!-- REEMPLAZAR el botón de notificaciones -->
<div class="relative" id="campanita-container">
    <button onclick="toggleCampanita()" id="btn-campanita" aria-label="Notificaciones" aria-controls="dropdown-campanita"
        class="relative p-3 text-red-700 hover:text-red-600 hover:bg-red-50 rounded-xl transition-all focus:outline-none">
        <i class="fa-solid fa-bell text-xl"></i>
        <span id="badge-campanita" class="hidden absolute top-2 right-2 w-5 h-5 bg-red-500 rounded-full text-white text-xs font-bold flex items-center justify-center pulse-glow"></span>
    </button>

    <!-- Dropdown campanita -->
    <div id="dropdown-campanita"
        class="hidden absolute right-0 top-full mt-2 w-80 bg-white rounded-2xl shadow-2xl border-2 border-yellow-100 overflow-hidden z-50">
        <div class="bg-gradient-to-r from-yellow-500 to-orange-600 px-4 py-3 flex items-center justify-between">
            <h3 class="text-white font-bold text-sm flex items-center space-x-2">
                <i class="fa-solid fa-bell"></i>
                <span>Alertas del sistema</span>
            </h3>
            <span id="badge-dropdown" class="bg-white/20 text-white text-xs font-bold px-2 py-0.5 rounded-full"></span>
        </div>

        <div id="lista-alertas-campanita" class="max-h-80 overflow-y-auto">
            <div class="flex items-center justify-center py-8 text-gray-400">
                <i class="fa-solid fa-spinner fa-spin mr-2"></i>
                <span class="text-sm">Cargando...</span>
            </div>
        </div>

        <div class="p-3 border-t border-gray-100 bg-gray-50">
            <a href="{{ route('alertas.index') }}"
               class="flex items-center justify-center w-full py-2 bg-gradient-to-r from-yellow-500 to-orange-600 text-white text-xs font-bold rounded-xl hover:from-yellow-600 hover:to-orange-700 transition-all">
                Ver todas las alertas
                <i class="fa-solid fa-arrow-right ml-2"></i>
            </a>
        </div>
    </div>
</div>
                    <span id="offline-indicator" role="status" aria-live="polite" class="text-red-800 font-semibold text-sm" hidden>
                        <i id="offline-indicator-icon" class="fa-solid fa-cloud-arrow-down mr-1" aria-hidden="true"></i><span id="offline-indicator-text">Estás usando BoviSoft sin conexión</span>
                    </span>

                <!-- User Profile con Dropdown -->
<div class="relative flex items-center space-x-3 pl-4 border-l-2 border-red-200">
    <button type="button" onclick="toggleUserMenu()" id="user-menu-btn" aria-label="Menú de mi cuenta" aria-controls="user-dropdown"
        class="flex items-center space-x-3 rounded-xl px-2 py-1.5 hover:bg-red-50 transition-all focus:outline-none">
        <div class="bovi-account-summary text-right">
            <p data-account-field="name" class="text-sm font-semibold text-gray-700">{{ ($offlineShell ?? false) ? '' : (auth()->user()->name ?? 'Usuario') }}</p>
            <p data-account-role class="text-xs text-gray-700">{{ ($offlineShell ?? false)?'Cuenta':(auth()->user()?->isVeterinarian()?'Veterinario':'Propietario') }}</p>
        </div>
        <div data-account-avatar class="w-12 h-12 bg-gradient-to-br from-red-600 to-red-900 rounded-xl flex items-center justify-center shadow-md overflow-hidden flex-shrink-0">
            @if(!($offlineShell ?? false) && auth()->user()?->foto_url)
            <img src="{{ auth()->user()->foto_url }}" alt="Foto" class="w-full h-full object-cover">
            @else
            <i class="fa-solid fa-user text-white text-lg"></i>
            @endif
        </div>
        <i class="fa-solid fa-chevron-down text-gray-500 text-xs hidden sm:block transition-transform duration-200" id="chevron-icon"></i>
    </button>

    <!-- Dropdown Menu -->
    <div id="user-dropdown"
        class="hidden absolute right-0 top-full mt-2 w-52 bg-white rounded-2xl shadow-2xl border-2 border-red-100 overflow-hidden z-50">
        <!-- Cabecera del dropdown -->
        <div class="bg-gradient-to-r from-red-600 to-red-800 px-4 py-3">
            <p data-account-field="name" class="text-white font-bold text-sm truncate">{{ ($offlineShell ?? false) ? '' : (auth()->user()->name ?? 'Usuario') }}</p>
            <p data-account-field="email" class="text-red-200 text-xs truncate">{{ ($offlineShell ?? false) ? '' : (auth()->user()->email ?? '') }}</p>
        </div>
        <!-- Opciones -->
        <div class="py-2">
            <x-pwa-install />
            <a href="{{ route('profile.edit') }}"
                class="flex items-center space-x-3 px-4 py-3 text-gray-700 hover:bg-red-50 hover:text-red-700 transition-all">
                <div class="w-8 h-8 bg-red-100 rounded-lg flex items-center justify-center flex-shrink-0">
                    <i class="fa-solid fa-user-pen text-red-600 text-sm"></i>
                </div>
                <span class="font-medium text-sm">Mi Perfil</span>
            </a>
            <div class="mx-4 my-1 h-px bg-gray-100"></div>
            <form method="POST" action="{{ route('logout') }}">
                @unless($offlineShell ?? false)
                @csrf
                @endunless
                <button type="submit"
                    class="w-full flex items-center space-x-3 px-4 py-3 text-gray-700 hover:bg-red-50 hover:text-red-700 transition-all">
                    <div class="w-8 h-8 bg-red-100 rounded-lg flex items-center justify-center flex-shrink-0">
                        <i class="fa-solid fa-right-from-bracket text-red-600 text-sm"></i>
                    </div>
                    <span class="font-medium text-sm">Cerrar Sesión</span>
                </button>
            </form>
        </div>
    </div>
</div>

                </div>
            </div>
        </header>

        @include('offline.feedback')

        <!-- PAGE CONTENT -->
        @php
            $offlineModule = request()->routeIs('calendario.*')?'actividades':(collect(['fincas','animales','potreros','produccion','salud','reproduccion'])->first(fn ($module) => request()->routeIs($module.'.*')) ?? '');
            $offlineEntity = request()->routeIs('*.show','*.edit') ? match($offlineModule) {
                'fincas' => $finca ?? null, 'animales' => $animal ?? null, 'potreros' => $potrero ?? null,
                'produccion', 'salud', 'reproduccion' => $registro ?? null, 'actividades'=>$actividad??null, default => null,
            } : null;
        @endphp
        <main class="app-main p-6" data-search-record="{{ ($offlineEntity ?? $ingreso ?? $egreso ?? null)?->client_uuid }}" data-offline-module="{{ $offlineModule }}" data-offline-record="{{ $offlineEntity?->client_uuid }}" data-offline-version="{{ $offlineEntity?->version }}">
            @unless($offlineShell ?? false)
                @if($errors->any())
                <div role="alert" class="mb-5 p-5 bg-white rounded-xl text-red-800 shadow-xl">
                    <p class="font-bold">Revisa los cambios antes de continuar</p>
                    <ul class="list-disc pl-5 mt-2">
                        @foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach
                    </ul>
                    @if($errors->has('base_version'))
                    <p class="mt-2">Las correcciones enviadas siguen en el formulario. Reabre la edición para consultar la versión actual antes de reenviarlas.</p>
                    @endif
                </div>
                @endif
            @endunless
@if($offlineEntity?->exists && in_array($offlineModule, ['potreros','produccion','salud','actividades','reproduccion']))
                <script id="offline-record-data" type="application/json">{!! json_encode([['module' => $offlineModule, 'record' => \App\Services\WorkspaceJournal::serialize($offlineEntity)]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
            @endif
            @yield('content')
            @unless($offlineShell ?? false)
                @if(request()->routeIs('animales.show', 'animales.edit'))
                    @php($offlineBootstrap = [['module' => 'fincas', 'record' => \App\Services\WorkspaceJournal::serialize($animal->finca)], ['module' => 'animales', 'record' => \App\Services\WorkspaceJournal::serialize($animal)]])
                    <script id="offline-record-data" type="application/json">{!! json_encode($offlineBootstrap, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
                @elseif(request()->routeIs('fincas.show', 'fincas.edit'))
                    <script id="offline-record-data" type="application/json">{!! json_encode([['module' => 'fincas', 'record' => \App\Services\WorkspaceJournal::serialize($finca)]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
                @endif
            @endunless
        </main>
        
        <!-- FOOTER -->
        <footer class="glass-effect mt-8 py-6 text-center border-t-2 border-red-300">
            <div class="flex items-center justify-center gap-1 mb-2">
                <img src="{{ asset('images/logoblackred.png') }}" alt="Bovisoft Logo" class="w-8 h-8 object-contain">
                <span class="font-bold text-lg text-gray-800">BoviSoft</span>
            </div>
            <p class="text-gray-600 text-sm">© 2025 BoviSoft - Gestión Ganadera Inteligente</p>
            <p class="text-xs text-gray-500 mt-1">Desarrollado para ganaderos colombianos</p>
        </footer>
    </div>

<script>
    function toggleUserMenu() {
        const dropdown = document.getElementById('user-dropdown');
        const chevron  = document.getElementById('chevron-icon');
        const isHidden = dropdown.classList.contains('hidden');
        dropdown.classList.toggle('hidden', !isHidden);
        chevron.style.transform = isHidden ? 'rotate(180deg)' : 'rotate(0deg)';
    }

    // Cerrar al hacer clic fuera
    document.addEventListener('click', function(event) {
        const btn      = document.getElementById('user-menu-btn');
        const dropdown = document.getElementById('user-dropdown');
        const chevron  = document.getElementById('chevron-icon');
        if (btn && dropdown && !btn.contains(event.target) && !dropdown.contains(event.target)) {
            dropdown.classList.add('hidden');
            chevron.style.transform = 'rotate(0deg)';
        }
    });
</script>


@unless($offlineShell ?? false)
<script>
    // ---- CAMPANITA ----
    function alertText(value) { var node=document.createElement('span');node.textContent=String(value ?? '');return node.innerHTML; }
    var alertasCargadas = false;

    function toggleCampanita() {
        var dropdown = document.getElementById('dropdown-campanita');
        var isHidden = dropdown.classList.contains('hidden');
        dropdown.classList.toggle('hidden', !isHidden);

        // Cerrar user menu si estaba abierto
        var userDropdown = document.getElementById('user-dropdown');
        var chevron = document.getElementById('chevron-icon');
        if (userDropdown) { userDropdown.classList.add('hidden'); }
        if (chevron) { chevron.style.transform = 'rotate(0deg)'; }

        if (isHidden && !alertasCargadas) {
            cargarAlertas();
        }
    }

    function cargarAlertas() {
        fetch('{{ route("api.alertas.recientes") }}', {
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
            }
        })
        .then(function(r) { return r.json(); })
        .then(function(alertas) {
            alertasCargadas = true;
            var lista = document.getElementById('lista-alertas-campanita');
            var badge = document.getElementById('badge-dropdown');

            badge.textContent = alertas.length + ' alerta' + (alertas.length !== 1 ? 's' : '');

            if (alertas.length === 0) {
                lista.innerHTML = '<div class="flex flex-col items-center justify-center py-8 text-gray-400"><i class="fa-solid fa-check-circle text-green-400 text-3xl mb-2"></i><p class="text-sm font-medium text-gray-500">Sin alertas activas</p></div>';
                return;
            }

            var iconos = {
                'red':    {bg: 'bg-red-100',    icon: 'text-red-600'},
                'orange': {bg: 'bg-orange-100', icon: 'text-orange-600'},
                'yellow': {bg: 'bg-yellow-100', icon: 'text-yellow-600'},
                'blue':   {bg: 'bg-blue-100',   icon: 'text-blue-600'},
                'purple': {bg: 'bg-purple-100', icon: 'text-purple-600'},
                'teal':   {bg: 'bg-teal-100',   icon: 'text-teal-600'},
            };

            var html = '';
            alertas.forEach(function(a) {
                var c = iconos[a.color] || iconos['blue'];
                html += '<a href="' + (a.url || '/salud/' + a.salud_id) + '" class="flex items-center gap-3 px-4 py-3 hover:bg-gray-50 border-b border-gray-100 transition-all">' +
                    '<div class="w-9 h-9 ' + c.bg + ' rounded-xl flex items-center justify-center flex-shrink-0">' +
                        '<i class="fa-solid ' + a.icono + ' ' + c.icon + ' text-sm"></i>' +
                    '</div>' +
                    '<div class="flex-1 min-w-0">' +
                        '<p class="text-xs font-bold text-gray-800 truncate">' + alertText(a.titulo) + '</p>' +
                        '<p class="text-xs text-gray-500 truncate">' + alertText(a.animal) + ' · ' + alertText(a.finca) + '</p>' +
                    '</div>' +
                    '<span class="text-xs text-gray-400 flex-shrink-0">' + a.fecha + '</span>' +
                '</a>';
            });
            lista.innerHTML = html;

            // Actualizar badge externo
            var urgentes = alertas.filter(function(a) { return a.nivel === 'critico' || a.nivel === 'urgente'; });
            var badgeExt = document.getElementById('badge-campanita');
            if (urgentes.length > 0) {
                badgeExt.textContent = urgentes.length > 9 ? '9+' : urgentes.length;
                badgeExt.classList.remove('hidden');
            }
        })
        .catch(function() {
            document.getElementById('lista-alertas-campanita').innerHTML =
                '<div class="p-4 text-center text-sm text-gray-500">No se pudo cargar las alertas.</div>';
        });
    }

    window.addEventListener('bovi:alerts-ready',function(){alertasCargadas=true;});
    // The authorized Workspace projection supplies the badge and dropdown.
    // Retain the ordinary online fallback when automatic offline is disabled.
    @if(!config('offline.workspace.enabled'))
    document.addEventListener('DOMContentLoaded', function() {
        fetch('{{ route("api.alertas.recientes") }}', {
            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content }
        })
        .then(function(r) { return r.json(); })
        .then(function(alertas) {
            var urgentes = alertas.filter(function(a) { return a.nivel === 'critico' || a.nivel === 'urgente'; });
            var badge = document.getElementById('badge-campanita');
            if (urgentes.length > 0) {
                badge.textContent = urgentes.length > 9 ? '9+' : urgentes.length;
                badge.classList.remove('hidden');
                badge.classList.add('flex');
            }
        });
    });
    @endif

    // Cerrar campanita al hacer clic fuera
    document.addEventListener('click', function(event) {
        var container = document.getElementById('campanita-container');
        var dropdown  = document.getElementById('dropdown-campanita');
        if (container && dropdown && !container.contains(event.target)) {
            dropdown.classList.add('hidden');
        }
    });
</script>
@endunless

</body>
</html>
