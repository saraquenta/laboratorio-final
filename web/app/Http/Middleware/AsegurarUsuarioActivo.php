<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Si un usuario fue desactivado (o retirado de la lista blanca) mientras tenía la sesión abierta,
 * se le cierra la sesión y recibe 403 "Acceso denegado: cuenta no autorizada".
 */
class AsegurarUsuarioActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();
        if ($usuario && ! $usuario->activo) {
            if ($request->expectsJson() || $request->is('api/*')) {
                $usuario->currentAccessToken()?->delete();

                return response()->json(['message' => 'Acceso denegado: cuenta no autorizada'], 403);
            }
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return response()->view('auth.acceso-denegado', ['email' => $usuario->email], 403);
        }

        return $next($request);
    }
}
