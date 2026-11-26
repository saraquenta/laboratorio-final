<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uso: ->middleware('rol:administrador') */
class VerificarRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! $request->user() || ! in_array($request->user()->rol, $roles, true)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['message' => 'Esta acción requiere el rol: '.implode(' o ', $roles)], 403);
            }
            abort(403, 'Esta sección requiere el rol: '.implode(' o ', $roles));
        }

        return $next($request);
    }
}
