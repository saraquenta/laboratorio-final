// Tiempo real con Pusher (Laravel Echo). Las claves públicas llegan en window.PEAJE desde el layout,
// así el build de Vite no depende de variables de entorno (funciona igual en Render).
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
import { csrf } from './util';

export function iniciarTiempoReal() {
    const cfg = window.PEAJE ?? {};
    const indicador = document.getElementById('indicador-tiempo-real');
    if (!cfg.pusherKey) {
        if (indicador) indicador.innerHTML = '<i class="bi bi-broadcast"></i> Tiempo real: no configurado';
        return null;
    }
    window.Pusher = Pusher;
    const echo = new Echo({
        broadcaster: 'pusher',
        key: cfg.pusherKey,
        cluster: cfg.pusherCluster,
        forceTLS: true,
        authEndpoint: '/broadcasting/auth',
        auth: { headers: { 'X-CSRF-TOKEN': csrf() } },
    });
    window.Echo = echo;
    const conexion = echo.connector.pusher.connection;
    const pintar = () => {
        if (!indicador) return;
        const ok = conexion.state === 'connected';
        indicador.innerHTML = `<i class="bi bi-broadcast ${ok ? 'text-success' : 'text-warning'}"></i> Pusher: ${ok ? 'en vivo' : conexion.state}`;
    };
    conexion.bind('state_change', pintar);
    pintar();

    const emitir = (nombre, detalle) => window.dispatchEvent(new CustomEvent(nombre, { detail: detalle }));
    echo.private('peaje')
        .listen('.paso.registrado', (e) => emitir('peaje:paso', e))
        .listen('.alerta.creada', (e) => emitir('peaje:alerta', e))
        .listen('.alerta.atendida', (e) => emitir('peaje:alerta-atendida', e))
        .listen('.inferencia.iniciada', (e) => emitir('peaje:inferencia', e));
    return echo;
}
