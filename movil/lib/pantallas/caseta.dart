import 'dart:async';

import 'package:camera/camera.dart';
import 'package:flutter/services.dart';
import 'package:material_ui/material_ui.dart';

import '../config.dart';
import '../servicios/api.dart';
import '../widgets/resultado_paso.dart';

/// Modo Caseta: cámara en vivo → frames a POST /api/v1/pasos/frame (2-5 fps)
/// con throttling y bloqueo de concurrencia (nunca hay dos peticiones en vuelo).
class CasetaPantalla extends StatefulWidget {
  const CasetaPantalla({super.key, required this.alSesionInvalida});

  final void Function(String mensaje) alSesionInvalida;

  @override
  State<CasetaPantalla> createState() => _CasetaPantallaState();
}

class _CasetaPantallaState extends State<CasetaPantalla> with WidgetsBindingObserver {
  CameraController? _camara;
  List<Map<String, dynamic>> _casetas = [];
  int? _casetaId;
  double _fps = 3;
  bool _enviando = false;          // modo continuo activo
  bool _enVuelo = false;           // hay una petición en curso (bloqueo de concurrencia)
  Timer? _temporizador;
  Map<String, dynamic>? _ultimo;
  String? _error;
  int _framesEnviados = 0;
  int _framesOmitidos = 0;
  int? _latenciaMs;
  bool _flashAlerta = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _cargarCasetas();
    _iniciarCamara();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _temporizador?.cancel();
    _camara?.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    final c = _camara;
    if (c == null || !c.value.isInitialized) return;
    if (state == AppLifecycleState.inactive || state == AppLifecycleState.paused) {
      _detener();
      c.dispose();
      _camara = null;
    } else if (state == AppLifecycleState.resumed) {
      _iniciarCamara();
    }
  }

  Future<void> _cargarCasetas() async {
    try {
      final r = await Api.instancia.get('/casetas');
      final lista = (r['casetas'] as List).cast<Map<String, dynamic>>();
      setState(() {
        _casetas = lista;
        final guardada = Config.casetaId;
        _casetaId = lista.any((c) => c['id'] == guardada) ? guardada : (lista.isNotEmpty ? lista.first['id'] as int : null);
      });
    } on ApiExcepcion catch (e) {
      if (e.accesoDenegado || e.noAutenticado) return widget.alSesionInvalida(e.mensaje);
      setState(() => _error = e.mensaje);
    } catch (e) {
      setState(() => _error = 'No se pudo conectar con ${Config.apiBaseUrl}: $e');
    }
  }

  Future<void> _iniciarCamara() async {
    try {
      final camaras = await availableCameras();
      if (camaras.isEmpty) {
        setState(() => _error = 'No se encontró ninguna cámara.');
        return;
      }
      final trasera = camaras.firstWhere((c) => c.lensDirection == CameraLensDirection.back, orElse: () => camaras.first);
      final controlador = CameraController(trasera, ResolutionPreset.high,
          enableAudio: false, imageFormatGroup: ImageFormatGroup.jpeg);
      await controlador.initialize();
      await controlador.setFlashMode(FlashMode.off);
      if (!mounted) return;
      setState(() => _camara = controlador);
    } on CameraException catch (e) {
      setState(() => _error = 'Cámara: ${e.description ?? e.code}');
    }
  }

  void _alternar() => _enviando ? _detener() : _iniciar();

  void _iniciar() {
    if (_camara == null || _casetaId == null) return;
    setState(() => _enviando = true);
    _programar();
  }

  void _programar() {
    _temporizador?.cancel();
    _temporizador = Timer.periodic(Duration(milliseconds: (1000 / _fps).round()), (_) {
      if (_enVuelo) {
        _framesOmitidos++;      // throttling: no se apilan peticiones
        return;
      }
      _capturarYEnviar('continuo');
    });
  }

  void _detener() {
    _temporizador?.cancel();
    if (mounted) setState(() => _enviando = false);
  }

  Future<void> _capturarYEnviar(String modo) async {
    final c = _camara;
    if (c == null || !c.value.isInitialized || _enVuelo || c.value.isTakingPicture) return;
    _enVuelo = true;
    final t0 = DateTime.now();
    try {
      final foto = await c.takePicture();
      final bytes = await foto.readAsBytes();
      final r = await Api.instancia.postMultipart('/pasos/frame',
          campos: {'caseta_id': '$_casetaId', 'modo': modo}, imagen: bytes);
      if (!mounted) return;
      setState(() {
        _framesEnviados++;
        _latenciaMs = DateTime.now().difference(t0).inMilliseconds;
        _error = null;
        if (r['registrado'] == true || modo == 'manual' || _ultimo == null || r['duplicado'] == true) {
          _ultimo = r;
        } else {
          _ultimo = {..._ultimo!, 'motivo_ultimo_frame': r['motivo']};
        }
      });
      if (r['registrado'] == true) _alertar(r);
    } on ApiExcepcion catch (e) {
      if (e.accesoDenegado || e.noAutenticado) {
        _detener();
        return widget.alSesionInvalida(e.mensaje);
      }
      if (mounted) setState(() => _error = e.mensaje);
    } catch (e) {
      if (mounted) setState(() => _error = 'Error de red: $e');
    } finally {
      _enVuelo = false;
    }
  }

  void _alertar(Map<String, dynamic> r) {
    final estado = (r['paso'] as Map?)?['estado_paso'];
    if (estado == 'autorizado') {
      HapticFeedback.lightImpact();
      SystemSound.play(SystemSoundType.click);
      return;
    }
    // Alerta visual y sonora: evasión, sin saldo o placa ilegible
    HapticFeedback.heavyImpact();
    SystemSound.play(SystemSoundType.alert);
    setState(() => _flashAlerta = true);
    Future.delayed(const Duration(milliseconds: 1500), () {
      if (mounted) setState(() => _flashAlerta = false);
    });
  }

  @override
  Widget build(BuildContext context) {
    final c = _camara;
    return Column(children: [
      Padding(
        padding: const EdgeInsets.fromLTRB(12, 8, 12, 0),
        child: Row(children: [
          const Icon(Icons.location_on, size: 20),
          const SizedBox(width: 6),
          Expanded(
            child: DropdownButton<int>(
              isExpanded: true,
              value: _casetaId,
              hint: const Text('Seleccione la caseta'),
              items: _casetas
                  .map((cs) => DropdownMenuItem<int>(value: cs['id'] as int, child: Text('${cs['codigo']} · ${cs['nombre']}', overflow: TextOverflow.ellipsis)))
                  .toList(),
              onChanged: _enviando
                  ? null
                  : (v) {
                      if (v == null) return;
                      setState(() => _casetaId = v);
                      Config.fijarCasetaId(v);
                    },
            ),
          ),
        ]),
      ),
      Expanded(
        child: Stack(fit: StackFit.expand, children: [
          Container(
            color: Colors.black,
            child: c != null && c.value.isInitialized
                ? Center(child: CameraPreview(c))
                : const Center(child: CircularProgressIndicator(color: Colors.white)),
          ),
          if (_flashAlerta) Container(color: Colors.red.withValues(alpha: 0.35)),
          Positioned(
            top: 8,
            left: 8,
            child: Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
              decoration: BoxDecoration(color: Colors.black54, borderRadius: BorderRadius.circular(20)),
              child: Row(children: [
                Icon(Icons.circle, size: 10, color: _enviando ? Colors.redAccent : Colors.grey),
                const SizedBox(width: 6),
                Text(
                  _enviando ? 'EN VIVO · ${_fps.toStringAsFixed(0)} fps' : 'Detenido',
                  style: const TextStyle(color: Colors.white, fontSize: 12),
                ),
                if (_enVuelo) const Padding(padding: EdgeInsets.only(left: 6), child: SizedBox(width: 10, height: 10, child: CircularProgressIndicator(strokeWidth: 1.5, color: Colors.white))),
              ]),
            ),
          ),
          if (_ultimo != null) Positioned(left: 8, right: 8, bottom: 8, child: ResultadoPaso(datos: _ultimo!)),
        ]),
      ),
      if (_error != null)
        Container(
          width: double.infinity,
          color: Colors.orange.shade100,
          padding: const EdgeInsets.all(8),
          child: Text(_error!, style: const TextStyle(fontSize: 12)),
        ),
      Padding(
        padding: const EdgeInsets.fromLTRB(12, 4, 12, 8),
        child: Column(children: [
          Row(children: [
            const Text('Frecuencia'),
            Expanded(
              child: Slider(
                value: _fps,
                min: 2,
                max: 5,
                divisions: 3,
                label: '${_fps.toStringAsFixed(0)} fps',
                onChanged: (v) {
                  setState(() => _fps = v);
                  if (_enviando) _programar();
                },
              ),
            ),
            Text('${_fps.toStringAsFixed(0)} fps'),
          ]),
          Row(children: [
            Expanded(
              child: FilledButton.icon(
                style: FilledButton.styleFrom(backgroundColor: _enviando ? Colors.red : Colors.green, minimumSize: const Size(0, 48)),
                onPressed: (c == null || _casetaId == null) ? null : _alternar,
                icon: Icon(_enviando ? Icons.stop : Icons.play_arrow),
                label: Text(_enviando ? 'Detener' : 'Iniciar envío continuo'),
              ),
            ),
            const SizedBox(width: 8),
            OutlinedButton.icon(
              style: OutlinedButton.styleFrom(minimumSize: const Size(0, 48)),
              onPressed: (c == null || _casetaId == null || _enVuelo) ? null : () => _capturarYEnviar('manual'),
              icon: const Icon(Icons.camera),
              label: const Text('Captura'),
            ),
          ]),
          const SizedBox(height: 4),
          Text('Frames enviados: $_framesEnviados · omitidos por throttling: $_framesOmitidos · latencia: ${_latenciaMs ?? '-'} ms',
              style: const TextStyle(fontSize: 11, color: Colors.grey)),
        ]),
      ),
    ]);
  }
}
