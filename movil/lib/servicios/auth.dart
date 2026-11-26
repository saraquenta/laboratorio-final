import 'dart:convert';

import 'package:google_sign_in/google_sign_in.dart';

import '../config.dart';
import 'api.dart';

/// Login EXCLUSIVO con Google: ID token → POST /api/v1/auth/google → token Bearer de Sanctum.
/// Si la cuenta no está en la lista blanca el backend responde 403 ("Acceso denegado").
class AuthServicio {
  AuthServicio._();
  static final AuthServicio instancia = AuthServicio._();

  bool _inicializado = false;

  Future<void> _inicializar() async {
    if (_inicializado) return;
    await GoogleSignIn.instance.initialize(
      serverClientId: Config.googleServerClientId.isEmpty ? null : Config.googleServerClientId,
    );
    _inicializado = true;
  }

  Map<String, dynamic>? get usuario {
    final j = Config.usuarioJson;
    return j == null ? null : jsonDecode(j) as Map<String, dynamic>;
  }

  bool get autenticado => Config.token != null;

  Future<Map<String, dynamic>> iniciarSesion() async {
    await _inicializar();
    if (!GoogleSignIn.instance.supportsAuthenticate()) {
      throw ApiExcepcion('Este dispositivo no soporta el inicio de sesión con Google.');
    }
    // Cierra una sesión previa para permitir elegir otra cuenta (útil para demostrar el 403)
    await GoogleSignIn.instance.signOut();
    final cuenta = await GoogleSignIn.instance.authenticate();
    final idToken = cuenta.authentication.idToken;
    if (idToken == null) {
      throw ApiExcepcion('Google no devolvió un ID token. Verifique GOOGLE_SERVER_CLIENT_ID (Client ID web).');
    }
    try {
      final r = await Api.instancia.postJson('/auth/google', {'id_token': idToken, 'dispositivo': 'app-android'});
      await Config.fijarToken(r['token'] as String);
      await Config.fijarUsuarioJson(jsonEncode(r['usuario']));
      return r['usuario'] as Map<String, dynamic>;
    } on ApiExcepcion {
      await GoogleSignIn.instance.signOut();
      rethrow;
    }
  }

  Future<void> cerrarSesion() async {
    try {
      await Api.instancia.postJson('/auth/logout', {});
    } catch (_) {
      // el token puede estar ya revocado
    }
    await Config.fijarToken(null);
    await Config.fijarUsuarioJson(null);
    try {
      await _inicializar();
      await GoogleSignIn.instance.signOut();
    } catch (_) {}
  }
}
