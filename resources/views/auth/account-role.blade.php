<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Tipo de cuenta — BoviSoft</title>
    @include('components.pwa-head')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="/vendor/inter/inter.css">
</head>
<body class="bovi-auth min-h-screen bg-gray-950 text-white" style="font-family: 'Inter', sans-serif">
    <main class="min-h-screen flex items-center justify-center p-4">
        <section class="w-full max-w-md rounded-2xl border border-white/20 bg-black p-6 sm:p-8" aria-labelledby="account-role-title">
            <div class="flex items-center gap-3 mb-6"><img src="/images/logored.png" width="48" height="48" alt=""><span class="text-2xl font-bold">BoviSoft</span></div>
            <h1 id="account-role-title" class="text-2xl font-bold mb-3">¿Cómo usarás BoviSoft?</h1>
            <p class="text-white/80 mb-6">Tu cuenta de Google está verificada. Elige tu tipo de cuenta para continuar. Esta elección se realiza una sola vez.</p>
            @if($errors->any())<div role="alert" class="text-red-200 mb-4">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
            <form method="POST" action="{{ route('account.role.store') }}" class="space-y-6">
                @csrf
                @include('components.account-role-options')
                <button type="submit" class="w-full py-3 px-4 rounded-xl bg-red-700 hover:bg-red-800 font-bold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white">Confirmar tipo de cuenta</button>
            </form>
            <form method="POST" action="{{ route('logout') }}" class="mt-4">@csrf<button type="submit" class="py-3 underline underline-offset-4 text-white/80">Cerrar sesión</button></form>
        </section>
    </main>
</body>
</html>
