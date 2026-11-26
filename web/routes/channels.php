<?php

use Illuminate\Support\Facades\Broadcast;

// Canal privado del panel: solo usuarios de la lista blanca con sesión activa
Broadcast::channel('peaje', fn ($usuario) => (bool) $usuario?->activo);
