
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />

    <!-- Favicons -->
    <link rel="icon" href="/favicon.ico" sizes="16x16 32x32 48x48 96x96">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="48x48" href="/favicon-48x48.png">
    <link rel="icon" type="image/png" sizes="96x96" href="/favicon-96x96.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">

    <!-- SEO principal -->
    <title>BoviSoft | Software de Gestión Ganadera</title>
    <meta name="description" content="Gestiona tus fincas, animales, potreros, salud, producción y finanzas con BoviSoft. Software ganadero que funciona con y sin conexión a Internet.">
    <meta name="robots" content="index, follow">
    <meta name="author" content="BoviSoft">
    <link rel="canonical" href="https://bovisoft.site/">

    <!-- Open Graph -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="BoviSoft">
    <meta property="og:locale" content="es_CO">
    <meta property="og:title" content="BoviSoft | Software de Gestión Ganadera">
    <meta property="og:description" content="Gestiona tus fincas, animales, potreros, salud, producción y finanzas con BoviSoft. Software ganadero que funciona con y sin conexión a Internet.">
    <meta property="og:url" content="https://bovisoft.site/">
    <meta property="og:image" content="https://bovisoft.site/images/og-bovisoft.png">
    <meta property="og:image:type" content="image/png">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="BoviSoft - Software de Gestión Ganadera con y sin conexión a Internet">

    <!-- Twitter / X -->
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="BoviSoft | Software de Gestión Ganadera">
    <meta name="twitter:description" content="Gestiona tus fincas, animales, potreros, salud, producción y finanzas con BoviSoft. Software ganadero que funciona con y sin conexión a Internet.">
    <meta name="twitter:image" content="https://bovisoft.site/images/og-bovisoft.png">
    <meta name="twitter:image:alt" content="BoviSoft - Software de Gestión Ganadera">


    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="/vendor/inter/inter.css">
    <style>
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #7c2d12 0%, #991b1b 25%, #dc2626 50%, #b91c1c 75%, #450a0a 100%);
            background-attachment: fixed;
        }
        
        /* Navbar flotante */
        .navbar-scrolled {
            background: rgba(255, 255, 255, 0.98) !important;
            backdrop-filter: blur(20px);
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            padding: 0.75rem 0;
        }
        
        .section-divider {
            height: 2px;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.3) 50%, transparent);
        }
        
        .card-hover {
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }
        
        .card-hover:hover {
            transform: translateY(-8px);
            box-shadow: 0 25px 50px rgba(0,0,0,0.2);
        }
        
        .feature-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 3.5rem;
            height: 3.5rem;
            background: linear-gradient(135deg, #dc2626 0%, #991b1b 100%);
            border-radius: 14px;
            color: white;
            font-size: 1.75rem;
            box-shadow: 0 8px 16px rgba(220, 38, 38, 0.3);
        }
        
        .stat-number {
            background: linear-gradient(135deg, #ffffff 0%, #fee2e2 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        /* Animación de scroll suave */
        html {
            scroll-behavior: smooth;
        }
        
        /* Gradiente animado */
        @keyframes gradient-shift {
            0% { background-position: 0% 50%; }
            50% { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }
        
        .animated-gradient {
            background: linear-gradient(270deg, #dc2626, #991b1b, #7c2d12, #450a0a);
            background-size: 400% 400%;
            animation: gradient-shift 15s ease infinite;
        }
    </style>


    @include('landing.styles')

    <!-- Datos estructurados SEO -->
    @verbatim
    <script type="application/ld+json">
    {
        "@context": "https://schema.org",
        "@graph": [
            {
                "@type": "WebSite",
                "@id": "https://bovisoft.site/#website",
                "name": "BoviSoft",
                "url": "https://bovisoft.site/",
                "inLanguage": "es"
            },
            {
                "@type": "WebApplication",
                "@id": "https://bovisoft.site/#software",
                "name": "BoviSoft",
                "url": "https://bovisoft.site/",
                "description": "Gestiona tus fincas, animales, potreros, salud, producción y finanzas con BoviSoft. Software ganadero que funciona con y sin conexión a Internet.",
                "applicationCategory": "BusinessApplication",
                "operatingSystem": "Any",
                "inLanguage": "es",
                "image": "https://bovisoft.site/images/og-bovisoft.png",
                "featureList": [
                    "Gestión de fincas ganaderas",
                    "Gestión de animales bovinos",
                    "Administración de potreros",
                    "Control sanitario",
                    "Registro de producción ganadera",
                    "Gestión de ingresos y egresos",
                    "Alertas y notificaciones",
                    "Generación de reportes",
                    "Funcionamiento sin conexión a Internet",
                    "Sincronización automática de datos"
                ]
            }
        ]
    }
    </script>
    @endverbatim

</head>
<body class="bovi-public text-gray-800">

    <!-- HEADER / NAV (con efecto flotante) -->
    <header id="mainNav" class="fixed w-full top-0 left-0 bg-white/95 backdrop-blur-md shadow-md z-50 border-b border-red-100 transition-all duration-300">
    <div class="max-w-7xl mx-auto flex items-center justify-between px-6 py-4">
        
        <div class="flex items-center gap-3">
            <img src="/images/logored.png" alt="Logo Bovisoft" class="w-12 h-12 object-contain" />
                <div>
<p class="text-2xl font-extrabold bg-gradient-to-r from-red-800 to-red-600 bg-clip-text text-transparent">BoviSoft</p>
                    <p class="text-xs text-gray-500 font-medium">Gestión Ganadera</p>
                </div>
            </div>
            <button id="public-nav-toggle" type="button" class="bovi-mobile-only text-red-800 rounded-xl" aria-label="Abrir navegación" aria-controls="public-nav" aria-expanded="false"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
            <nav id="public-nav" aria-label="Navegación principal" class="hidden md:flex gap-8 text-gray-700 font-semibold">
                <a href="#inicio" class="hover:text-red-600 transition-colors relative group">
                    Inicio
                    <span class="absolute bottom-0 left-0 w-0 h-0.5 bg-red-600 group-hover:w-full transition-all"></span>
                </a>
                <a href="#beneficios" class="hover:text-red-600 transition-colors relative group">
                    Beneficios
                    <span class="absolute bottom-0 left-0 w-0 h-0.5 bg-red-600 group-hover:w-full transition-all"></span>
                </a>
                <a href="#caracteristicas" class="hover:text-red-600 transition-colors relative group">
                    Características
                    <span class="absolute bottom-0 left-0 w-0 h-0.5 bg-red-600 group-hover:w-full transition-all"></span>
                </a>
                <a href="#sin-conexion" class="hover:text-red-600 transition-colors relative group">
                    Sin conexión
                    <span class="absolute bottom-0 left-0 w-0 h-0.5 bg-red-600 group-hover:w-full transition-all"></span>
                </a>
                <a href="#contacto" class="hover:text-red-600 transition-colors relative group">
                    Contacto
                    <span class="absolute bottom-0 left-0 w-0 h-0.5 bg-red-600 group-hover:w-full transition-all"></span>
                </a>
            </nav>
            <button type="button" data-open="login"
                class="px-6 py-2.5 bg-gradient-to-r from-red-700 to-red-800 text-white font-bold rounded-xl shadow-lg hover:shadow-xl hover:from-red-800 hover:to-red-900 transition-all transform hover:scale-105">
                <i class="fas fa-sign-in-alt mr-2"></i>Iniciar sesión
            </button>
        </div>
    </header>

   
    @include('landing.content')

    <!-- OVERLAY AUTH MEJORADO -->
    <div id="authOverlay" role="dialog" aria-modal="true" aria-label="Acceso a BoviSoft" class="fixed inset-0 z-[999] hidden" aria-hidden="true">
        <!-- Fondo -->
        <div id="authBackdrop" class="absolute inset-0 bg-black/80 backdrop-blur-md opacity-0 transition-opacity duration-300"></div>

        <!-- Contenido centrado -->
        <div class="relative min-h-screen flex items-center justify-center p-4">
            <div id="authPanel"
                 class="w-full max-w-md rounded-3xl border-2 border-white/20
                        bg-gradient-to-br from-red-800/40 via-black/60 to-gray-900/40
                        backdrop-blur-2xl shadow-2xl
                        transform scale-95 translate-y-4 opacity-0
                        transition-all duration-300">

                <div class="p-8">
                    <!-- Header -->
                    <div class="flex items-start justify-between gap-4 mb-6">
                        <div class="flex items-center gap-4">
                            <div class="flex items-center gap-3">
                 <img src="/images/logored.png" alt="Logo Bovisoft" class="w-12 h-12 object-contain" />
                 <div class="flex flex-col">
                <p class="text-2xl font-bold bg-gradient-to-r from-red-800 to-red-600 bg-clip-text text-transparent">BoviSoft</p>
                <p class="text-xs text-gray-400 font-medium">Gestión Ganadera</p>
                </div>
             <div>      </div>
             <div>      </div>
                <h5 id="authSubtitle" class="text-white/80 text-sm font-medium">Accede a tu cuenta</h5>
          
            </div>
            
                        </div>
                        <button id="authClose" class="text-white/70 hover:text-white text-3xl leading-none transition-colors">&times;</button>
                    </div>

                    <!-- Tabs MEJORADOS -->
                    <div class="flex gap-3 mb-8 bg-white/5 p-1.5 rounded-xl">
                        <button id="tabLogin"
                                class="flex-1 px-4 py-3 rounded-lg text-sm font-bold transition-all
                                       bg-gradient-to-r from-red-600 to-red-700 text-white shadow-lg">
                            <i class="fas fa-sign-in-alt mr-2"></i>Login
                        </button>
                        <button id="tabRegister"
                                class="flex-1 px-4 py-3 rounded-lg text-sm font-bold
                                       bg-transparent text-white/70 hover:text-white transition-all">
                                <i class="fas fa-user-plus mr-2"></i>Registro
                        </button>
                    </div>

                    <!-- Mensajes de error (NO se cierra el overlay) -->
                    <div class="mb-6">
                        @if ($errors->any())
                        <div class="bg-red-500/20 border-2 border-red-500/50 rounded-xl p-4 backdrop-blur-sm">
                            <div class="flex items-center gap-3 text-white">
                                <i class="fas fa-exclamation-triangle text-2xl"></i>
                                <div class="flex-1">
                                    <p class="font-bold mb-1">Credenciales incorrectas</p>
                                    @foreach ($errors->all() as $error)
                                    <p class="text-sm text-red-100">{{ $error }}</p>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                        @endif
                    </div>

                    <!-- Contenido de formularios -->
                    <div id="panelLogin" class="block">
                        @include('auth.partials.login-form')

                         <!-- Separador -->
    <div class="flex items-center gap-3 my-5">
        <div class="flex-1 h-px bg-white/20"></div>
        <span class="text-white/50 text-xs font-medium uppercase tracking-widest">O</span>
        <div class="flex-1 h-px bg-white/20"></div>
    </div>

    <!-- Botón Google -->
    <a href="{{ route('auth.google') }}"
       class="flex items-center justify-center gap-3 w-full py-3 px-4
              bg-white hover:bg-gray-50 text-gray-800 font-semibold
              rounded-xl shadow-md hover:shadow-lg
              transition-all duration-200 hover:scale-[1.02]">
        <svg class="w-5 h-5" viewBox="0 0 48 48">
            <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
            <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
            <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
            <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
            <path fill="none" d="M0 0h48v48H0z"/>
        </svg>
        Continúa con Google
    </a>
                    </div>

<div id="panelRegister" class="hidden">
    @include('auth.partials.register-form')

    <div class="flex items-center gap-3 my-5">
        <div class="flex-1 h-px bg-white/20"></div>
        <span class="text-white/50 text-xs font-medium uppercase tracking-widest">O</span>
        <div class="flex-1 h-px bg-white/20"></div>
    </div>

    <a href="{{ route('auth.google') }}"
       class="flex items-center justify-center gap-3 w-full py-3 px-4
              bg-white hover:bg-gray-50 text-gray-800 font-semibold
              rounded-xl shadow-md hover:shadow-lg
              transition-all duration-200 hover:scale-[1.02]">
        <svg class="w-5 h-5" viewBox="0 0 48 48">
            <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
            <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
            <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
            <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
            <path fill="none" d="M0 0h48v48H0z"/>
        </svg>
        Continúa con Google
    </a>
</div>
                    
                    <div id="panelForgot" class="hidden">
                        @include('auth.partials.forgot-password-form')
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
    // Navbar flotante 
    window.addEventListener('scroll', () => {
        const nav = document.getElementById('mainNav');
        if (window.scrollY > 80) {
            nav.classList.add('navbar-scrolled');
        } else {
            nav.classList.remove('navbar-scrolled');
        }
    });

    // Overlay mejorado con tabs activos
    (function () {
        const overlay = document.getElementById('authOverlay');
        const backdrop = document.getElementById('authBackdrop');
        const panel = document.getElementById('authPanel');
        const closeBtn = document.getElementById('authClose');

        const tabLogin = document.getElementById('tabLogin');
        const tabRegister = document.getElementById('tabRegister');
        const panelLogin = document.getElementById('panelLogin');
        const panelRegister = document.getElementById('panelRegister');
        const panelForgot   = document.getElementById('panelForgot');
        const subtitle = document.getElementById('authSubtitle');
        const tabsContainer = document.querySelector('#authPanel .flex.gap-3.mb-8');
        
        function setTab(which) {
    // Ocultar todos los paneles
    panelLogin.classList.add('hidden');
    panelRegister.classList.add('hidden');
    panelForgot.classList.add('hidden');

    // Mostrar el panel activo
    if (which === 'login')        panelLogin.classList.remove('hidden');
    else if (which === 'register') panelRegister.classList.remove('hidden');
    else if (which === 'forgot')   panelForgot.classList.remove('hidden');

    if (which === 'forgot') {
        tabsContainer.classList.add('hidden');
    } else {
        tabsContainer.classList.remove('hidden');
    }
    // Estilos de tabs (forgot no activa ningún tab, ambos quedan inactivos)
    const activeTab   = 'flex-1 px-4 py-3 rounded-lg text-sm font-bold transition-all bg-gradient-to-r from-red-600 to-red-700 text-white shadow-lg';
    const inactiveTab = 'flex-1 px-4 py-3 rounded-lg text-sm font-bold bg-transparent text-white/70 hover:text-white transition-all';

    tabLogin.className    = which === 'login'    ? activeTab : inactiveTab;
    tabRegister.className = which === 'register' ? activeTab : inactiveTab;

    // Subtítulo dinámico
    if (which === 'login')         subtitle.textContent = 'Accede a tu cuenta';
    else if (which === 'register') subtitle.textContent = 'Crea tu cuenta gratis';
    else if (which === 'forgot')   subtitle.textContent = 'Recuperar contraseña';
}

        function openOverlay(which) {
            overlay.classList.remove('hidden');
            overlay.setAttribute('aria-hidden', 'false');
            setTab(which);

            requestAnimationFrame(() => {
                backdrop.classList.remove('opacity-0');
                backdrop.classList.add('opacity-100');
                panel.classList.remove('opacity-0', 'scale-95', 'translate-y-4');
                panel.classList.add('opacity-100', 'scale-100', 'translate-y-0');
            });

            document.addEventListener('keydown', onEsc);
        }

        function closeOverlay() {
            backdrop.classList.remove('opacity-100');
            backdrop.classList.add('opacity-0');
            panel.classList.remove('opacity-100', 'scale-100', 'translate-y-0');
            panel.classList.add('opacity-0', 'scale-95', 'translate-y-4');
            document.removeEventListener('keydown', onEsc);

            setTimeout(() => {
                overlay.classList.add('hidden');
                overlay.setAttribute('aria-hidden', 'true');
            }, 300);
        }

        function onEsc(e) {
            if (e.key === 'Escape') closeOverlay();
        }

        // Abrir con data-open
        document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-open]');
    if (!btn) return;

    const which = btn.getAttribute('data-open');
    if (which === 'login' || which === 'register' || which === 'forgot') {
        e.preventDefault();
        openOverlay(which);
    }
});

        // Tabs
        tabLogin.addEventListener('click', () => setTab('login'));
        tabRegister.addEventListener('click', () => setTab('register'));

        // Cerrar
        closeBtn.addEventListener('click', closeOverlay);
        backdrop.addEventListener('click', closeOverlay);

       // Abrir overlay automáticamente si hay errores
        @if ($errors->any())
            openOverlay('login');
        @endif

        // Reabrir forgot si se procesó el envío del enlace
        @if (session('status'))
            openOverlay('forgot');
        @endif

        window.openOverlay = openOverlay;
    })();
    </script>

</body>
</html>
