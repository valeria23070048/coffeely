<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Error @yield('code') - Coffeely</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-stone-100 flex items-center justify-center p-4">
    <div class="max-w-md w-full bg-white rounded-2xl shadow-md border border-stone-200 p-8 text-center">
        <span class="inline-block px-3 py-1 rounded-full bg-red-100 text-red-700 text-xs font-extrabold mb-3">
            Error del Sistema · @yield('code')
        </span>
        <h1 class="text-2xl font-extrabold text-stone-900 mb-2">@yield('title')</h1>
        <p class="text-sm text-stone-600 mb-6">@yield('message')</p>
        <a href="{{ url('/') }}" class="inline-block px-5 py-2.5 rounded-xl bg-amber-800 text-white text-xs font-bold hover:bg-amber-900">
            Volver al inicio de Coffeely
        </a>
    </div>
</body>
</html>
