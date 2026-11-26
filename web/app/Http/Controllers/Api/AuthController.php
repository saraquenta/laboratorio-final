<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * POST /api/v1/auth/google  { "id_token": "..." }
 * Verifica el ID token de Google (tokeninfo), valida la lista blanca y emite un token Bearer de Sanctum.
 */
class AuthController extends Controller
{
    public function google(Request $request): JsonResponse
    {
        $datos = $request->validate(['id_token' => ['required', 'string', 'max:5000'], 'dispositivo' => ['nullable', 'string', 'max:80']]);
        try {
            $resp = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $datos['id_token']]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'No se pudo verificar el token con Google.'], 503);
        }
        if (! $resp->successful()) {
            return response()->json(['message' => 'Token de Google inválido o expirado.'], 401);
        }
        $info = $resp->json();
        $audiencias = config('peaje.google_client_ids', []);
        $issValido = in_array($info['iss'] ?? '', ['accounts.google.com', 'https://accounts.google.com'], true);
        $verificado = filter_var($info['email_verified'] ?? false, FILTER_VALIDATE_BOOL);
        if (! $issValido || ! $verificado || ($audiencias && ! in_array($info['aud'] ?? '', $audiencias, true))) {
            return response()->json(['message' => 'Token de Google no emitido para esta aplicación.'], 401);
        }

        $email = mb_strtolower((string) ($info['email'] ?? ''));
        $usuario = Usuario::query()->where('email', $email)->first();
        if (! $usuario || ! $usuario->activo) {
            Log::notice("API: acceso denegado para {$email}");

            return response()->json(['message' => 'Acceso denegado: cuenta no autorizada', 'email' => $email], 403);
        }
        $usuario->forceFill([
            'google_id' => $info['sub'] ?? $usuario->google_id,
            'avatar' => $info['picture'] ?? $usuario->avatar,
            'nombre' => $usuario->nombre ?: ($info['name'] ?? null),
            'ultimo_acceso_at' => now(),
        ])->save();
        $token = $usuario->createToken($datos['dispositivo'] ?? 'app-movil', [$usuario->rol])->plainTextToken;

        return response()->json(['token' => $token, 'tipo' => 'Bearer', 'usuario' => $usuario->resumen()]);
    }

    public function yo(Request $request): JsonResponse
    {
        return response()->json(['usuario' => $request->user()->resumen()]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }
}
