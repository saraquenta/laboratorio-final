<?php

/*
| Tiempo real con Pusher. Si faltan las credenciales (p. ej. en pruebas o en el primer despliegue)
| se usa el driver "log" para que la aplicación NUNCA falle al arrancar por falta de Pusher.
*/

$hayPusher = (string) env('PUSHER_APP_KEY', '') !== '' && (string) env('PUSHER_APP_SECRET', '') !== '';
$porDefecto = env('BROADCAST_CONNECTION', 'log');
if ($porDefecto === 'pusher' && ! $hayPusher) {
    $porDefecto = 'log';
}

return [

    'default' => $porDefecto,

    'connections' => [

        'pusher' => [
            'driver' => 'pusher',
            'key' => (string) env('PUSHER_APP_KEY', ''),
            'secret' => (string) env('PUSHER_APP_SECRET', ''),
            'app_id' => (string) env('PUSHER_APP_ID', ''),
            'options' => [
                'cluster' => env('PUSHER_APP_CLUSTER', 'sa1'),
                'host' => env('PUSHER_HOST') ?: 'api-'.env('PUSHER_APP_CLUSTER', 'sa1').'.pusher.com',
                'port' => env('PUSHER_PORT', 443),
                'scheme' => env('PUSHER_SCHEME', 'https'),
                'encrypted' => true,
                'useTLS' => env('PUSHER_SCHEME', 'https') === 'https',
            ],
            'client_options' => [
                'timeout' => 5,
            ],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
