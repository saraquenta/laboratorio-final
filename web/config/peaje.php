<?php

return [
    'force_https' => filter_var(env('FORCE_HTTPS', false), FILTER_VALIDATE_BOOL),

    // Servidor de inferencia (RunPod / Colab). Editable en caliente desde Panel > Estado.
    'inference_url' => env('INFERENCE_URL', ''),
    'inference_token' => env('INFERENCE_TOKEN', ''),
    'inference_timeout' => (int) env('INFERENCE_TIMEOUT', 90),
    'ollama_model' => env('OLLAMA_MODEL', 'qwen2.5:7b'),

    // Lista blanca inicial
    'docente_email' => 'doc.alvaro.pinto.ma@unifranz.edu.bo',
    'admin_email' => env('ADMIN_EMAIL', ''),
    'operador_emails' => array_values(array_filter(array_map('trim', explode(',', (string) env('OPERADOR_EMAILS', ''))))),

    // Google: Client IDs aceptados como "aud" del ID token (web + Android)
    'google_client_ids' => array_values(array_filter(array_merge(
        [env('GOOGLE_CLIENT_ID')],
        array_map('trim', explode(',', (string) env('GOOGLE_ANDROID_CLIENT_IDS', '')))
    ))),

    // Registro de pasos
    'ventana_duplicado_segundos' => (int) env('VENTANA_DUPLICADO_SEGUNDOS', 60),
];
