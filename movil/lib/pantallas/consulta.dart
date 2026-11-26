import 'dart:convert';
import 'dart:typed_data';

import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../config.dart';
import '../servicios/api.dart';

class _Mensaje {
  _Mensaje({required this.deUsuario, required this.texto, this.imagen, this.datos});

  final bool deUsuario;
  final String texto;
  final Uint8List? imagen;
  final Map<String, dynamic>? datos;
}

/// Modo Consulta: chat con el asistente guía (POST /api/v1/agente/chat), texto o foto de placa.
class ConsultaPantalla extends StatefulWidget {
  const ConsultaPantalla({super.key, required this.alSesionInvalida});

  final void Function(String mensaje) alSesionInvalida;

  @override
  State<ConsultaPantalla> createState() => _ConsultaPantallaState();
}

class _ConsultaPantallaState extends State<ConsultaPantalla> {
  final _texto = TextEditingController();
  final _scroll = ScrollController();
  final List<_Mensaje> _mensajes = [
    _Mensaje(
      deUsuario: false,
      texto: '¡Hola! Soy el asistente del Sistema de Control de Peaje.\n'
          'Escribe una placa (ej. «¿pasó la 57O5KUE?») o envía una foto de la placa. '
          'También puedo informarte tarifas, alertas y el resumen de hoy.',
    ),
  ];
  bool _enviando = false;

  @override
  void dispose() {
    _texto.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _enviar({Uint8List? imagen}) async {
    final texto = _texto.text.trim();
    if (texto.isEmpty && imagen == null) return;
    final historial = _mensajes
        .where((m) => m.texto.isNotEmpty)
        .toList()
        .reversed
        .take(6)
        .toList()
        .reversed
        .map((m) => {'role': m.deUsuario ? 'user' : 'assistant', 'content': m.texto})
        .toList();
    setState(() {
      _mensajes.add(_Mensaje(deUsuario: true, texto: texto.isEmpty ? '(foto de placa)' : texto, imagen: imagen));
      _enviando = true;
      _texto.clear();
    });
    _bajar();
    try {
      final r = await Api.instancia.postMultipart('/agente/chat',
          campos: {'mensaje': texto, 'historial': jsonEncode(historial)}, imagen: imagen, timeout: const Duration(seconds: 120));
      setState(() => _mensajes.add(_Mensaje(deUsuario: false, texto: (r['respuesta'] ?? '').toString(), datos: r)));
    } on ApiExcepcion catch (e) {
      if (e.accesoDenegado || e.noAutenticado) return widget.alSesionInvalida(e.mensaje);
      setState(() => _mensajes.add(_Mensaje(deUsuario: false, texto: 'No pude responder: ${e.mensaje}')));
    } catch (e) {
      setState(() => _mensajes.add(_Mensaje(deUsuario: false, texto: 'Error de red: $e')));
    } finally {
      if (mounted) setState(() => _enviando = false);
      _bajar();
    }
  }

  void _bajar() => WidgetsBinding.instance.addPostFrameCallback((_) {
        if (_scroll.hasClients) _scroll.animateTo(_scroll.position.maxScrollExtent, duration: const Duration(milliseconds: 250), curve: Curves.easeOut);
      });

  Future<void> _foto(ImageSource origen) async {
    final archivo = await ImagePicker().pickImage(source: origen, maxWidth: 1600, imageQuality: 85);
    if (archivo == null) return;
    await _enviar(imagen: await archivo.readAsBytes());
  }

  Future<void> _abrir(String url) async {
    final absoluta = url.startsWith('http') ? url : '${Config.apiBaseUrl}$url';
    await launchUrl(Uri.parse(absoluta), mode: LaunchMode.externalApplication);
  }

  /// **negrita** del agente → TextSpan en negrita.
  List<TextSpan> _formatear(String texto, Color color) {
    final spans = <TextSpan>[];
    final partes = texto.split('**');
    for (var i = 0; i < partes.length; i++) {
      spans.add(TextSpan(text: partes[i], style: TextStyle(color: color, fontWeight: i.isOdd ? FontWeight.bold : FontWeight.normal)));
    }
    return spans;
  }

  Widget _burbuja(_Mensaje m) {
    final datos = m.datos ?? {};
    final refs = ((datos['referencias'] as List?) ?? []).cast<Map<String, dynamic>>();
    final sugerencias = ((datos['sugerencias'] as List?) ?? []).cast<String>();
    final fuera = datos['tipo'] == 'fuera_de_dominio';
    final color = m.deUsuario ? Colors.white : Colors.black87;
    return Align(
      alignment: m.deUsuario ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * 0.85),
        margin: const EdgeInsets.symmetric(vertical: 4),
        padding: const EdgeInsets.all(10),
        decoration: BoxDecoration(
          color: m.deUsuario ? const Color(0xFF163D68) : (fuera ? Colors.red.shade50 : Colors.white),
          border: m.deUsuario ? null : Border.all(color: fuera ? Colors.red.shade200 : Colors.grey.shade300),
          borderRadius: BorderRadius.circular(14),
        ),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          if (m.imagen != null)
            Padding(padding: const EdgeInsets.only(bottom: 6), child: ClipRRect(borderRadius: BorderRadius.circular(8), child: Image.memory(m.imagen!, height: 120))),
          RichText(text: TextSpan(children: _formatear(m.texto, color))),
          if (sugerencias.isNotEmpty || refs.isNotEmpty)
            Padding(
              padding: const EdgeInsets.only(top: 6),
              child: Wrap(spacing: 6, runSpacing: 4, children: [
                ...sugerencias.take(3).map((p) => ActionChip(
                      avatar: const Icon(Icons.help_outline, size: 16),
                      label: Text('¿$p?'),
                      onPressed: () {
                        _texto.text = '¿Pasó la $p?';
                        _enviar();
                      },
                    )),
                ...refs.map((r) => ActionChip(
                      avatar: const Icon(Icons.link, size: 16),
                      label: Text(r['titulo']?.toString() ?? '', style: const TextStyle(fontSize: 12)),
                      onPressed: () => _abrir((r['url_absoluta'] ?? r['url']).toString()),
                    )),
              ]),
            ),
          if (!m.deUsuario && datos['fuente'] != null)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(datos['fuente'] == 'ollama' ? 'LLM open-source (Ollama · RunPod)' : 'Datos del sistema',
                  style: const TextStyle(fontSize: 10, color: Colors.grey)),
            ),
        ]),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Column(children: [
      Expanded(
        child: Container(
          color: const Color(0xFFF3F5F9),
          child: ListView.builder(
            controller: _scroll,
            padding: const EdgeInsets.all(12),
            itemCount: _mensajes.length + (_enviando ? 1 : 0),
            itemBuilder: (_, i) => i < _mensajes.length
                ? _burbuja(_mensajes[i])
                : const Align(alignment: Alignment.centerLeft, child: Padding(padding: EdgeInsets.all(8), child: CircularProgressIndicator())),
          ),
        ),
      ),
      SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.all(8),
          child: Row(children: [
            IconButton(tooltip: 'Tomar foto de la placa', onPressed: _enviando ? null : () => _foto(ImageSource.camera), icon: const Icon(Icons.photo_camera)),
            IconButton(tooltip: 'Elegir de la galería', onPressed: _enviando ? null : () => _foto(ImageSource.gallery), icon: const Icon(Icons.photo_library)),
            Expanded(
              child: TextField(
                controller: _texto,
                textInputAction: TextInputAction.send,
                onSubmitted: (_) => _enviar(),
                decoration: const InputDecoration(hintText: 'Ej.: ¿pasó la 2481KLM?', border: OutlineInputBorder(), isDense: true),
              ),
            ),
            IconButton.filled(onPressed: _enviando ? null : () => _enviar(), icon: const Icon(Icons.send)),
          ]),
        ),
      ),
    ]);
  }
}
