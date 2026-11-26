<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Inicio de sesión EXCLUSIVO con Google + lista blanca (tabla usuarios, activo = true).
 */
class GoogleController extends Controller
{
    public function login()
    {
        if (Auth::check()) {
            return redirect()->route('panel');
        }

        return view('auth.login', ['googleConfigurado' => (bool) config('services.google.client_id')]);
    }

    public function redirigir(): RedirectResponse|Response
    {
        if (! config('services.google.client_id')) {
            return redirect()->route('login')->with('error', 'Google OAuth no está configurado (GOOGLE_CLIENT_ID).');
        }

        return Socialite::driver('google')->with(['prompt' => 'select_account'])->redirect();
    }

    public function callback(Request $request)
    {
        try {
            $google = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            Log::warning('Fallo en el callback de Google: '.$e->getMessage());

            return redirect()->route('login')->with('error', 'No se pudo completar el inicio de sesión con Google. Intente nuevamente.');
        }

        $email = mb_strtolower((string) $google->getEmail());
        $usuario = Usuario::query()->where('email', $email)->first();
        if (! $usuario || ! $usuario->activo) {
            Log::notice("Acceso denegado (no está en la lista blanca o inactivo): {$email}");

            return response()->view('auth.acceso-denegado', ['email' => $email], 403);
        }

        $usuario->forceFill([
            'google_id' => $google->getId(),
            'avatar' => $google->getAvatar(),
            'nombre' => $usuario->nombre ?: $google->getName(),
            'ultimo_acceso_at' => now(),
        ])->save();
        Auth::login($usuario, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(route('panel'));
    }

    public function accesoDenegado()
    {
        return response()->view('auth.acceso-denegado', ['email' => null], 403);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
