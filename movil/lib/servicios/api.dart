import 'dart:async';
import 'dart:convert';
import 'dart:typed_data';

import 'package:http/http.dart' as http;

import '../config.dart';

/// Error de la API con el código HTTP (403 = acceso denegado por lista blanca).
class ApiExcepcion implements Exception {
  ApiExcepcion(this.mensaje, {this.estado});

  final String mensaje;
  final int? estado;

  bool get accesoDenegado => estado == 403;
  bool get noAutenticado => estado == 401;

  @override
  String toString() => mensaje;
}

/// Cliente HTTP de la API REST /api/v1 (Laravel en Render, token Bearer de Sanctum).
class Api {
  Api._();
  static final Api instancia = Api._();

  final http.Client _cliente = http.Client();

  Uri _uri(String ruta) => Uri.parse('${Config.apiBaseUrl}/api/v1$ruta');

  Map<String, String> get _cabeceras => {
        'Accept': 'application/json',
        if (Config.token != null) 'Authorization': 'Bearer ${Config.token}',
      };

  Map<String, dynamic> _procesar(http.Response r) {
    Map<String, dynamic> datos = {};
    try {
      final decodificado = jsonDecode(utf8.decode(r.bodyBytes));
      if (decodificado is Map<String, dynamic>) datos = decodificado;
    } catch (_) {
      // respuesta no JSON (p. ej. página de error del proxy)
    }
    if (r.statusCode >= 200 && r.statusCode < 300) return datos;
    final mensaje = (datos['message'] as String?) ??
        (r.statusCode == 403 ? 'Acceso denegado: cuenta no autorizada' : 'Error HTTP ${r.statusCode}');
    throw ApiExcepcion(mensaje, estado: r.statusCode);
  }

  Future<Map<String, dynamic>> get(String ruta, {Duration timeout = const Duration(seconds: 30)}) async {
    final r = await _cliente.get(_uri(ruta), headers: _cabeceras).timeout(timeout);
    return _procesar(r);
  }

  Future<Map<String, dynamic>> postJson(String ruta, Map<String, dynamic> cuerpo,
      {Duration timeout = const Duration(seconds: 60)}) async {
    final r = await _cliente
        .post(_uri(ruta), headers: {..._cabeceras, 'Content-Type': 'application/json'}, body: jsonEncode(cuerpo))
        .timeout(timeout);
    return _procesar(r);
  }

  Future<Map<String, dynamic>> postMultipart(String ruta,
      {Map<String, String> campos = const {}, Uint8List? imagen, Duration timeout = const Duration(seconds: 90)}) async {
    final req = http.MultipartRequest('POST', _uri(ruta))
      ..headers.addAll(_cabeceras)
      ..fields.addAll(campos);
    if (imagen != null) {
      req.files.add(http.MultipartFile.fromBytes('imagen', imagen, filename: 'frame.jpg'));
    }
    final enviado = await _cliente.send(req).timeout(timeout);
    return _procesar(await http.Response.fromStream(enviado));
  }

  /// Comprueba que la URL de Render responde (GET /up de Laravel).
  Future<bool> probarServidor(String baseUrl) async {
    try {
      final limpio = baseUrl.endsWith('/') ? baseUrl.substring(0, baseUrl.length - 1) : baseUrl;
      final r = await _cliente.get(Uri.parse('$limpio/up')).timeout(const Duration(seconds: 60));
      return r.statusCode == 200;
    } catch (_) {
      return false;
    }
  }
}
