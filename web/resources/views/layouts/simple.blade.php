<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('titulo') · Control de Peaje IA</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
<div class="login-fondo d-flex align-items-center justify-content-center p-3">
    <div class="card shadow-lg border-0" style="max-width: 440px; width: 100%;">
        <div class="card-body p-4 p-md-5 text-center">
            <div class="mb-3"><i class="bi bi-sign-turn-right-fill" style="font-size: 3rem; color: #f2b705"></i></div>
            @yield('contenido')
        </div>
        <div class="card-footer text-center small text-secondary bg-white">Sistema Inteligente de Control de Peaje · IAM-811</div>
    </div>
</div>
</body>
</html>
