<?php

namespace App\Services;

use App\Exceptions\InferenciaNoDisponible;
use App\Models\Alerta;
use App\Models\Caseta;
use App\Models\Paso;
use App\Models\Tarifa;
use App\Models\Usuario;
use App\Models\Vehiculo;
use Illuminate\Support\Str;

/**
 * Asistente guía ESTRICTO del Sistema Inteligente de Control de Peaje.
 *
 * Orden de decisión (todo lo que toca datos es determinista: jamás inventa registros):
 *  1. Imagen → M1 en RunPod → placa (si no es legible, pide otra foto).
 *  2. Placa en el texto → búsqueda exacta + similitud OCR → 4 estados + referencias clickeables.
 *  3. Petición de navegación ("llévame a M1") → acción {"tipo":"navegar","url":...}.
 *  4. Consultas estructuradas (tarifas, alertas, resumen de hoy, casetas, vehículos, estado del sistema).
 *  5. Filtro de dominio: lo ajeno al peaje se rechaza con firmeza (sin llamar al LLM).
 *  6. Preguntas del dominio sin intención estructurada → Ollama (qwen2.5:7b en RunPod) con system prompt estricto.
 *     Si Ollama no responde, respaldo determinista (nunca error 500).
 */
class AgentePeajeService
{
    /** Destinos navegables: clave => [url, etiqueta, patrones, soloAdmin] */
    public const DESTINOS = [
        'm1' => ['/modelos/m1', 'M1 · Reconocimiento de placas (OCR Bolivia)', '/\bm-?1\b|reconocimiento de placas?|\bocr\b|lectores? de placas?|detecci[oó]n de placas?|laboratorio de placas?/u', false],
        'm2' => ['/modelos/m2', 'M2 · Segmentación de vehículos', '/\bm-?2\b|segmentaci[oó]n( de veh[ií]culos)?|categor[ií]a del? veh[ií]culo|tipos? de veh[ií]culos?|clasificaci[oó]n de veh[ií]culos?/u', false],
        'm3' => ['/modelos/m3', 'M3 · Detección de ejes / llantas (keypoints)', '/\bm-?3\b|\bejes\b|reconocimiento de ejes|llantas|ruedas|keypoints?|puntos clave/u', false],
        'm4' => ['/modelos/m4', 'M4 · Conteo de pasajeros', '/\bm-?4\b|pasajeros|ocupantes|personas dentro/u', false],
        'panel' => ['/panel', 'Panel General (tiempo real)', '/panel|general|dashboard|tablero|inicio|tiempo real|pipeline completo/u', false],
        'alertas' => ['/alertas', 'Alertas', '/alertas?/u', false],
        'vehiculos' => ['/vehiculos', 'Vehículos registrados', '/veh[ií]culos|flota|padr[oó]n/u', false],
        'tarifas' => ['/tarifas', 'Tarifas', '/tarifas?/u', false],
        'casetas' => ['/casetas', 'Casetas', '/casetas?/u', false],
        'usuarios' => ['/usuarios', 'Usuarios (lista blanca Google)', '/usuarios|lista blanca/u', true],
        'pasos' => ['/pasos', 'Historial de pasos', '/historial|pasos|registros de paso/u', false],
        'estado' => ['/estado', 'Estado del sistema (RunPod + Ollama)', '/estado del sistema|\bestado\b|salud|runpod|servidor de inferencia|configuraci[oó]n|ollama/u', false],
        'chat' => ['/chat', 'Asistente IA (vista completa)', '/\bchat\b|asistente/u', false],
    ];

    private const VERBOS_NAVEGACION = '/\b(ll[eé]vame|ll[eé]vanos|lleva(me)?|abre|abrir|[aá]breme|ir a|ir al|ve a|vamos a|v[aá]monos a|navega|navegar|entra(r)? a|mu[eé]strame la (pesta[ñn]a|secci[oó]n|p[aá]gina|vista)|quiero (ver|ir|abrir)|ens[eé][ñn]ame la|redirige|dirige(me)?|cambia a|pasa a|ll[eé]vame al)\b/u';

    private const DOMINIO = '/peaje|placa|veh[ií]cul|auto|minib[uú]s|cami[oó]n|\bbus\b|moto|tarifa|caseta|\beje|llanta|rueda|pasajer|alerta|\bpaso|saldo|evasi[oó]n|cobro|cobra|recaud|\bbs\b|bolivian|modelo|\bm[1-4]\b|inferencia|runpod|colab|ollama|arduino|sistema|panel|c[aá]mara|foto|operador|administrador|ocr|segmentaci|keypoint|yolo|roboflow|registr|historial|categor|matr[ií]cula|conductor|carretera|ruta|hardware|led|buzzer|entorno|conda|mamba|venv|pusher|render|google|lista blanca|privacidad|resumen|bhoyb|estad[ií]stic|ayuda|qu[eé] puedes|opciones|men[uú]/u';

    private const FUERA_DE_DOMINIO = '/chiste|broma|receta|cocin|f[uú]tbol|deporte|pol[ií]tic|president|elecci|partido pol|religi|hor[oó]scopo|clima|pron[oó]stico|pel[ií]cula|serie de tv|canci[oó]n|m[uú]sica|poema|poes[ií]a|cuento|novela|capital de|qui[eé]n (es|fue|gan[oó])|historia universal|traduce|traducci[oó]n|programa(r)? en|c[oó]digo (en|de) (python|java|php)|javascript|ecuaci[oó]n|matem[aá]tica|integral|derivada|tarea de|ensayo|bitcoin|criptomoneda|apuesta|medicina|s[ií]ntoma|dieta|amor|novia|novio/u';

    public function __construct(
        private PlacaService $placas,
        private TarifaService $tarifas,
        private InferenciaService $inferencia,
    ) {
    }

    /**
     * @param  array<int, array{role:string, content:string}>  $historial  últimos mensajes (opcional)
     */
    public function responder(string $mensaje, ?string $imagenBytes, ?Usuario $usuario, array $historial = []): array
    {
        $mensaje = trim(mb_substr($mensaje, 0, 1000));
        $texto = mb_strtolower($mensaje);

        // 1) Imagen de placa → M1 en RunPod
        if ($imagenBytes !== null) {
            return $this->consultarImagen($imagenBytes);
        }
        if ($mensaje === '') {
            return $this->ayuda('Escribe una consulta o envía una foto de la placa.');
        }

        // 2) Placa escrita en el mensaje (prioridad sobre la navegación: "muéstrame el historial de 57O5KUE")
        $candidatas = PlacaService::extraerCandidatas($mensaje);
        if ($candidatas) {
            return $this->consultarPlaca($candidatas[0], null, count($candidatas) > 1 ? array_slice($candidatas, 1) : []);
        }

        // 3) Navegación
        if ($nav = $this->detectarNavegacion($texto, $usuario)) {
            return $nav;
        }

        // 4) Fuera de dominio explícito (antes que cualquier otra cosa)
        $esDominio = (bool) preg_match(self::DOMINIO, $texto);
        if (preg_match(self::FUERA_DE_DOMINIO, $texto) || (! $esDominio && ! $this->esSaludo($texto))) {
            return $this->fueraDeDominio();
        }
        if ($this->esSaludo($texto) && ! $esDominio) {
            return $this->ayuda('¡Hola! Soy el asistente del Sistema Inteligente de Control de Peaje.');
        }

        // 5) Consultas estructuradas sobre la BD
        if ($r = $this->consultaEstructurada($texto)) {
            return $r;
        }

        // 6) Pregunta del dominio → LLM open-source (Ollama en RunPod) con respaldo determinista
        return $this->preguntarLlm($mensaje, $historial, $usuario);
    }

    // =====================================================================================
    //  Placas
    // =====================================================================================

    public function consultarImagen(string $bytes): array
    {
        try {
            $r = $this->inferencia->inferir('m1', $bytes, ['lector' => 'fastocr']);
        } catch (InferenciaNoDisponible $e) {
            return $this->respuesta('No pude analizar la foto porque el servidor de inferencia (RunPod) no está disponible en este momento. '
                .'Puedes escribir la placa directamente (por ejemplo: «¿pasó la 2481KLM?»).', 'error', referencias: [
                    ['titulo' => 'Estado del sistema', 'url' => '/estado'],
                ], extra: ['detalle' => $e->getMessage()]);
        }
        $p = $r['placa'] ?? null;
        if (! $p || empty($p['texto'])) {
            return $this->respuesta('No encontré una placa legible en la foto. Por favor envía otra foto más cercana, de frente y con buena luz.',
                'placa', referencias: [['titulo' => 'Probar en M1 · Reconocimiento de placas', 'url' => '/modelos/m1']]);
        }
        [$placa, $valida] = PlacaService::normalizar($p['texto']);
        if (! $valida) {
            return $this->respuesta("La lectura de la foto fue «{$placa}», que no cumple el formato boliviano (3-4 dígitos + 3 letras). "
                .'Por favor envía otra foto más nítida de la placa.', 'placa',
                referencias: [['titulo' => 'Probar en M1 · Reconocimiento de placas', 'url' => '/modelos/m1']],
                extra: ['lectura' => $p]);
        }
        $conf = isset($p['confianza']) ? ' (confianza '.number_format((float) $p['confianza'] * 100, 0).' %)' : '';

        return $this->consultarPlaca($placa, "📷 Leí la placa **{$placa}** en la foto{$conf}.");
    }

    public function consultarPlaca(string $entrada, ?string $prefijo = null, array $otras = []): array
    {
        $limpia = PlacaService::limpiar($entrada);
        [$placa, $valida] = PlacaService::normalizar($limpia);
        $intro = $prefijo ? $prefijo."\n\n" : '';
        $corregida = $placa !== $limpia;

        $vehiculo = Vehiculo::query()->where('placa', $placa)->first();
        $pasos = Paso::query()->with('caseta')->where('placa', $placa)->orderByDesc('detectado_at');
        $totalPasos = (clone $pasos)->count();
        $ultimo = $pasos->first();
        $refs = [];

        if (! $vehiculo && $totalPasos === 0) {
            // Estado 4: no existe → sugerencias por similitud OCR
            $similares = $this->placas->similares($limpia);
            if ($corregida && $limpia !== $placa) {
                $similares = array_merge($this->placas->similares($placa), $similares);
            }
            $similares = collect($similares)->unique('placa')->sortBy('distancia')->values()->all();
            $txt = $intro."🔴 **Estado 4 · No existe**: no se encontró ningún registro en el sistema para la placa **{$limpia}**";
            $txt .= $valida ? '.' : ' (además no cumple el formato boliviano de 3-4 dígitos + 3 letras).';
            $sugerencia = null;
            if ($similares) {
                $sugerencia = $similares[0]['placa'];
                $txt .= "\n\n¿Quisiste decir **{$sugerencia}**? ({$similares[0]['motivo']})";
                if (count($similares) > 1) {
                    $txt .= "\nOtras placas parecidas: ".collect($similares)->skip(1)->pluck('placa')->implode(', ').'.';
                }
                foreach (array_slice($similares, 0, 3) as $s) {
                    $refs[] = ['titulo' => "Historial de {$s['placa']}", 'url' => '/pasos?placa='.$s['placa']];
                }
            }
            $refs[] = ['titulo' => 'Buscar en vehículos registrados', 'url' => '/vehiculos?buscar='.$limpia];

            return $this->respuesta($txt, 'placa', referencias: $refs, extra: [
                'placa' => $limpia, 'estado_placa' => ['codigo' => 4, 'nombre' => 'No existe'],
                'sugerencias' => array_column($similares, 'placa'), 'quisiste_decir' => $sugerencia,
            ]);
        }

        $nota = $corregida ? "¿Quisiste decir **{$placa}**? Interpreté «{$limpia}» como **{$placa}** (corrección de confusiones OCR O↔0, I↔1, B↔8, S↔5, 3↔8).\n\n" : '';
        $refs[] = ['titulo' => "Historial de pasos de {$placa}", 'url' => '/pasos?placa='.$placa];

        if ($vehiculo) {
            $refs[] = ['titulo' => "Ficha del vehículo {$placa}", 'url' => '/vehiculos?buscar='.$placa];
            $desc = Tarifa::ETIQUETAS[$vehiculo->categoria] ?? $vehiculo->categoria;
            $desc .= ", {$vehiculo->ejes} ejes".($vehiculo->marca ? ", {$vehiculo->marca} {$vehiculo->modelo}" : '');
            $saldo = 'Bs '.number_format((float) $vehiculo->saldo_bs, 2);
            if ($totalPasos > 0) {
                $txt = $intro.$nota."🟢 **Estado 1 · Registrada y con paso**: la placa **{$placa}** está registrada ({$desc}; saldo actual {$saldo}) "
                    ."y tiene **{$totalPasos}** paso(s).\n\nÚltimo paso: ".$this->describirPaso($ultimo);
                $codigo = [1, 'Registrada y con paso'];
            } else {
                $txt = $intro.$nota."🟡 **Estado 2 · Registrada sin paso**: la placa **{$placa}** está registrada ({$desc}; saldo {$saldo}), "
                    .'pero no tiene ningún paso por las casetas.';
                $codigo = [2, 'Registrada sin paso'];
            }
            if (! $vehiculo->activo) {
                $txt .= "\n⚠️ El vehículo está marcado como **inactivo**.";
            }
            if ((float) $vehiculo->saldo_bs <= 0) {
                $txt .= "\n⚠️ El vehículo **no tiene saldo**: su próximo paso generará una alerta.";
            }
        } else {
            $txt = $intro.$nota."🟠 **Estado 3 · Identificada no registrada**: la placa **{$placa}** fue detectada **{$totalPasos}** vez/veces por el sistema, "
                ."pero **no está registrada**: posible **evasión**.\n\nÚltima detección: ".$this->describirPaso($ultimo);
            $codigo = [3, 'Identificada no registrada (posible evasión)'];
        }
        $alertas = Alerta::query()->where('placa', $placa)->where('atendida', false)->count();
        if ($alertas > 0) {
            $txt .= "\n🚨 Tiene **{$alertas}** alerta(s) sin atender.";
            $refs[] = ['titulo' => "Alertas de {$placa}", 'url' => '/alertas?placa='.$placa];
        }
        if ($ultimo?->imagen_evidencia_path) {
            $refs[] = ['titulo' => 'Evidencia del último paso', 'url' => '/'.$ultimo->imagen_evidencia_path];
        }
        if ($otras) {
            $txt .= "\n\nTambién mencionaste: ".implode(', ', $otras).'. Consúltalas por separado.';
        }

        return $this->respuesta($txt, 'placa', referencias: $refs, extra: [
            'placa' => $placa, 'estado_placa' => ['codigo' => $codigo[0], 'nombre' => $codigo[1]],
            'ultimo_paso' => $ultimo?->resumen(), 'quisiste_decir' => $corregida ? $placa : null,
        ]);
    }

    private function describirPaso(?Paso $p): string
    {
        if (! $p) {
            return '—';
        }
        $fecha = $p->detectado_at?->timezone(config('app.timezone'))->format('d/m/Y H:i');
        $cat = Tarifa::ETIQUETAS[$p->categoria_cobrada ?? $p->categoria_detectada ?? ''] ?? ($p->categoria_detectada ?? 'sin categoría');

        return "{$fecha} en **".($p->caseta?->nombre ?? 'caseta no indicada')."** · {$cat} · "
            .($p->ejes_cobrados ? "{$p->ejes_cobrados} ejes" : 'ejes N/D')
            .' · Bs '.number_format((float) $p->monto_bs, 2).' · estado: **'.$p->estado_etiqueta.'**'
            .($p->pasajeros !== null ? " · {$p->pasajeros} pasajero(s)" : '').'.';
    }

    // =====================================================================================
    //  Navegación
    // =====================================================================================

    public function detectarNavegacion(string $texto, ?Usuario $usuario): ?array
    {
        $tieneVerbo = (bool) preg_match(self::VERBOS_NAVEGACION, $texto);
        $corto = mb_strlen($texto) <= 18;   // "M1", "alertas", "panel general"
        if (! $tieneVerbo && ! $corto) {
            return null;
        }
        foreach (self::DESTINOS as $clave => [$url, $etiqueta, $patron, $soloAdmin]) {
            if (! preg_match($patron, $texto)) {
                continue;
            }
            if (! $tieneVerbo && ! preg_match('/^\W*(m-?[1-4]|panel( general)?|alertas|veh[ií]culos|tarifas|casetas|usuarios|historial|pasos|estado|chat)\W*$/u', $texto)) {
                return null;
            }
            if ($soloAdmin && ! $usuario?->esAdmin()) {
                return $this->respuesta("El apartado **{$etiqueta}** solo está disponible para el rol administrador.", 'navegacion');
            }

            return $this->respuesta("Te llevo a **{$etiqueta}**…", 'navegacion',
                accion: ['tipo' => 'navegar', 'url' => $url, 'etiqueta' => $etiqueta],
                referencias: [['titulo' => $etiqueta, 'url' => $url]]);
        }

        return null;
    }

    // =====================================================================================
    //  Consultas estructuradas
    // =====================================================================================

    private function consultaEstructurada(string $t): ?array
    {
        if (preg_match('/qu[eé] puedes hacer|ayuda|c[oó]mo (te uso|funcionas)|opciones|men[uú]/u', $t)) {
            return $this->ayuda();
        }
        if (preg_match('/tarifa|cu[aá]nto (paga|pagan|cuesta|cobra|se cobra)|precio|costo/u', $t)) {
            return $this->consultarTarifas($t);
        }
        if (preg_match('/alerta/u', $t)) {
            $activas = Alerta::query()->with('caseta')->where('atendida', false)->latest()->take(5)->get();
            $total = Alerta::query()->where('atendida', false)->count();
            $txt = $total === 0 ? 'No hay alertas activas en este momento. ✅'
                : "Hay **{$total}** alerta(s) activa(s). Las más recientes:\n".$activas->map(fn ($a) => '• '.(Alerta::TIPOS[$a->tipo] ?? $a->tipo).': '.$a->mensaje)->implode("\n");

            return $this->respuesta($txt, 'consulta', referencias: [['titulo' => 'Ver alertas', 'url' => '/alertas']]);
        }
        if (preg_match('/hoy|resumen|recaud|estad[ií]stic|cu[aá]ntos pasos|cu[aá]ntos veh[ií]culos (pasaron|han pasado)/u', $t)) {
            $c = TiempoReal::contadores();
            $txt = "Resumen de hoy:\n• Pasos registrados: **{$c['pasos_hoy']}**\n• Recaudación: **Bs ".number_format($c['recaudacion_hoy_bs'], 2)."**\n"
                ."• Alertas activas: **{$c['alertas_activas']}**\n• Pasajeros detectados: **{$c['pasajeros_hoy']}**";

            return $this->respuesta($txt, 'consulta', referencias: [['titulo' => 'Panel General', 'url' => '/panel'], ['titulo' => 'Historial de pasos', 'url' => '/pasos']]);
        }
        if (preg_match('/caseta/u', $t)) {
            $casetas = Caseta::query()->withCount(['pasos as pasos_hoy' => fn ($q) => $q->where('detectado_at', '>=', now()->startOfDay())])->get();
            $txt = 'Casetas registradas:'."\n".$casetas->map(fn ($c) => "• **{$c->nombre}** ({$c->codigo}) · {$c->ubicacion} · ".($c->activa ? 'activa' : 'inactiva')." · {$c->pasos_hoy} paso(s) hoy")->implode("\n");

            return $this->respuesta($txt, 'consulta', referencias: [['titulo' => 'Casetas', 'url' => '/casetas']]);
        }
        if (preg_match('/cu[aá]ntos veh[ií]culos|veh[ií]culos registrados|sin saldo/u', $t)) {
            $total = Vehiculo::query()->count();
            $sinSaldo = Vehiculo::query()->where('saldo_bs', '<=', 0)->pluck('placa');
            $porCat = Vehiculo::query()->selectRaw('categoria, count(*) as n')->groupBy('categoria')->pluck('n', 'categoria');
            $txt = "Hay **{$total}** vehículos registrados (".$porCat->map(fn ($n, $c) => (Tarifa::ETIQUETAS[$c] ?? $c).": {$n}")->implode(', ').').'
                ."\nSin saldo: ".($sinSaldo->isEmpty() ? 'ninguno' : $sinSaldo->implode(', ')).'.';

            return $this->respuesta($txt, 'consulta', referencias: [['titulo' => 'Vehículos', 'url' => '/vehiculos']]);
        }
        if (preg_match('/estado del sistema|runpod|ollama|servidor|gpu|en l[ií]nea|funciona el sistema/u', $t)) {
            $h = $this->inferencia->health(6);
            if (! $h['ok']) {
                return $this->respuesta('⚠️ El servidor de inferencia no responde: '.$h['error'].'. El asistente sigue funcionando con su respaldo determinista.', 'consulta',
                    referencias: [['titulo' => 'Estado del sistema', 'url' => '/estado']]);
            }
            $d = $h['datos'];
            $m = $d['modelos_cargados'] ?? [];
            $txt = "✅ Servidor de inferencia en línea ({$h['latencia_red_ms']} ms de red).\n• GPU: ".($d['versiones']['gpu'] ?? 'no detectada')
                ."\n• Modelos: M1 ".($m['m1'] ?? '?').' · M2 '.($m['m2'] ?? '?').' · M3 '.($m['m3'] ?? '?').' · M4 '.($m['m4'] ?? '?')
                ."\n• Ollama: ".(! empty($d['ollama_disponible']) ? 'disponible ('.($d['ollama_modelo'] ?? '').')' : 'no disponible');

            return $this->respuesta($txt, 'consulta', referencias: [['titulo' => 'Estado del sistema', 'url' => '/estado']]);
        }

        return null;
    }

    private function consultarTarifas(string $t): array
    {
        $categoria = null;
        foreach (['moto' => '/moto/u', 'minibus' => '/minib[uú]s|\bvan\b/u', 'camion' => '/cami[oó]n/u', 'bus' => '/\bbus/u', 'auto' => '/\bauto|vagoneta|particular|carro/u'] as $c => $re) {
            if (preg_match($re, $t)) {
                $categoria = $c;
                break;
            }
        }
        preg_match('/(\d)\s*ejes?/u', $t, $m);
        $ejes = isset($m[1]) ? (int) $m[1] : null;
        if ($categoria) {
            $calc = $this->tarifas->calcular($categoria, $ejes ?? 2);
            $txt = 'La tarifa para **'.Tarifa::ETIQUETAS[$categoria].'** con **'.$calc['ejes'].' ejes** es **Bs '.number_format($calc['monto_bs'], 2).'** ('.$calc['detalle'].').';
        } else {
            $filas = Tarifa::query()->where('activa', true)->orderBy('categoria')->orderBy('ejes')->get()->groupBy('categoria');
            $txt = "Tarifas vigentes (Bs):\n".$filas->map(fn ($g, $c) => '• **'.(Tarifa::ETIQUETAS[$c] ?? $c).'**: '.$g->map(fn ($f) => "{$f->etiqueta_ejes} ejes Bs ".number_format((float) $f->monto_bs, 2))->implode(' · '))->implode("\n");
        }

        return $this->respuesta($txt, 'consulta', referencias: [['titulo' => 'Tarifas', 'url' => '/tarifas'], ['titulo' => 'M3 · cálculo de ejes y tarifa', 'url' => '/modelos/m3']]);
    }

    // =====================================================================================
    //  LLM (Ollama en RunPod) con respaldo determinista
    // =====================================================================================

    private function preguntarLlm(string $mensaje, array $historial, ?Usuario $usuario): array
    {
        $c = TiempoReal::contadores();
        $secciones = collect(self::DESTINOS)->map(fn ($d) => "{$d[1]}: {$d[0]}")->implode("\n");
        $sistema = <<<TXT
Eres el ASISTENTE GUÍA del "Sistema Inteligente de Control de Peaje" (Bolivia). Respondes SOLO en español, breve y claro (máximo 120 palabras).
El sistema: M1 detecta placas bolivianas (YOLOv9-t ONNX + OCR fast-plate-ocr/Tesseract/EasyOCR; formato 3-4 dígitos + 3 letras),
M2 segmenta el vehículo y obtiene su categoría (auto, minibús, bus, camión, moto) que define la tarifa,
M3 detecta keypoints de llantas (centro, contacto, superior, izquierda, derecha) y cuenta ejes (más ejes, más paga; en vista frontal/posterior no se pueden contar),
M4 cuenta pasajeros con segmentación sin reconocimiento facial (rostros difuminados).
La inferencia corre en RunPod (GPU), la web en Render, el tiempo real con Pusher, la app móvil Flutter y un Arduino Uno con LEDs (azul inferencia, verde autorizado, rojo alerta) por Web Serial.
Datos de hoy: {$c['pasos_hoy']} pasos, Bs {$c['recaudacion_hoy_bs']} recaudados, {$c['alertas_activas']} alertas activas, {$c['pasajeros_hoy']} pasajeros.
Secciones disponibles:
{$secciones}
REGLAS ESTRICTAS:
1. Si la pregunta NO trata del sistema de peaje, responde con fuera_de_dominio=true.
2. NUNCA inventes placas, montos, fechas ni registros: para datos concretos indica que el usuario escriba la placa o revise la sección correspondiente.
3. Si conviene, sugiere UNA sección en "navegar" usando exactamente una de las rutas listadas, o null.
Responde SOLO con JSON: {"respuesta": "...", "fuera_de_dominio": false, "navegar": null}
TXT;
        $mensajes = [['role' => 'system', 'content' => $sistema]];
        foreach (array_slice($historial, -6) as $h) {
            if (in_array($h['role'] ?? '', ['user', 'assistant'], true) && is_string($h['content'] ?? null)) {
                $mensajes[] = ['role' => $h['role'], 'content' => mb_substr($h['content'], 0, 600)];
            }
        }
        $mensajes[] = ['role' => 'user', 'content' => $mensaje];

        try {
            $crudo = $this->inferencia->chat($mensajes, 'json');
            $json = json_decode($crudo, true);
            if (! is_array($json)) {
                $json = ['respuesta' => trim($crudo), 'fuera_de_dominio' => false, 'navegar' => null];
            }
        } catch (\Throwable) {
            return $this->ayuda('No tengo una respuesta exacta para eso en este momento (el modelo de lenguaje en RunPod no está disponible).', 'determinista');
        }

        if (! empty($json['fuera_de_dominio']) || str_contains((string) ($json['respuesta'] ?? ''), 'FUERA_DE_DOMINIO')) {
            return $this->fueraDeDominio();
        }
        $refs = [];
        $accion = null;
        $rutas = collect(self::DESTINOS)->mapWithKeys(fn ($d) => [$d[0] => $d[1]]);
        if (is_string($json['navegar'] ?? null) && $rutas->has($json['navegar'])) {
            $refs[] = ['titulo' => $rutas[$json['navegar']], 'url' => $json['navegar']];
        }
        $texto = trim((string) ($json['respuesta'] ?? ''));
        if ($texto === '') {
            return $this->ayuda();
        }

        return $this->respuesta(Str::limit($texto, 1200), 'llm', accion: $accion, referencias: $refs, fuente: 'ollama');
    }

    // =====================================================================================
    //  Respuestas fijas
    // =====================================================================================

    private function esSaludo(string $t): bool
    {
        return (bool) preg_match('/^\W*(hola|buen[oa]s( d[ií]as| tardes| noches)?|hey|saludos|gracias|ok|okay|vale)\W*$/u', $t);
    }

    public function capacidades(): string
    {
        return "Puedo ayudarte con:\n• Guiarte a las pestañas **General, M1, M2, M3, M4** y a Vehículos, Tarifas, Casetas, Pasos, Alertas o Estado (ej. «llévame a M3»).\n"
            ."• Buscar una **placa** con referencia exacta y corrección OCR (ej. «¿pasó la 57O5KUE?») o desde una **foto**.\n"
            ."• Consultar **tarifas**, **alertas**, el **resumen de hoy** y el **historial** de pasos.";
    }

    private function ayuda(string $intro = '', string $fuente = 'determinista'): array
    {
        return $this->respuesta(trim($intro."\n\n".$this->capacidades()), 'ayuda', referencias: [
            ['titulo' => 'Panel General', 'url' => '/panel'], ['titulo' => 'M1 · Placas', 'url' => '/modelos/m1'],
        ], fuente: $fuente);
    }

    private function fueraDeDominio(): array
    {
        return $this->respuesta('⛔ Esa consulta no pertenece al Sistema de Control de Peaje, así que no puedo responderla.'."\n\n".$this->capacidades(), 'fuera_de_dominio');
    }

    private function respuesta(string $texto, string $tipo, ?array $accion = null, array $referencias = [], string $fuente = 'determinista', array $extra = []): array
    {
        return array_merge([
            'respuesta' => $texto,
            'tipo' => $tipo,
            'accion' => $accion,
            'referencias' => array_values(collect($referencias)->unique('url')->all()),
            'fuente' => $fuente,
            'placa' => null,
            'estado_placa' => null,
            'sugerencias' => [],
        ], $extra);
    }
}
