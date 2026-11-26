import 'package:shared_preferences/shared_preferences.dart';

/// Configuración de la app.
///
/// - API_BASE_URL: URL HTTPS de la web en Render (se fija al compilar con
///   `--dart-define=API_BASE_URL=https://<app>.onrender.com` y se puede editar en Ajustes).
/// - GOOGLE_SERVER_CLIENT_ID: Client ID **Web** de Google Cloud; el ID token emitido
///   para ese "aud" es el que valida el backend en POST /api/v1/auth/google.
class Config {
  static const String apiBaseUrlCompilada = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://peaje-ia-web.onrender.com',
  );
  static const String googleServerClientId = String.fromEnvironment('GOOGLE_SERVER_CLIENT_ID');

  static const _claveUrl = 'api_base_url';
  static const _claveToken = 'api_token';
  static const _claveUsuario = 'usuario_json';
  static const _claveCaseta = 'caseta_id';

  static late SharedPreferences _prefs;

  static Future<void> cargar() async {
    _prefs = await SharedPreferences.getInstance();
  }

  static String get apiBaseUrl {
    final guardada = _prefs.getString(_claveUrl);
    final url = (guardada == null || guardada.isEmpty) ? apiBaseUrlCompilada : guardada;
    return url.endsWith('/') ? url.substring(0, url.length - 1) : url;
  }

  static Future<void> fijarApiBaseUrl(String? url) async {
    if (url == null || url.trim().isEmpty) {
      await _prefs.remove(_claveUrl);
    } else {
      await _prefs.setString(_claveUrl, url.trim());
    }
  }

  static String? get token => _prefs.getString(_claveToken);
  static Future<void> fijarToken(String? t) async =>
      t == null ? _prefs.remove(_claveToken) : _prefs.setString(_claveToken, t);

  static String? get usuarioJson => _prefs.getString(_claveUsuario);
  static Future<void> fijarUsuarioJson(String? u) async =>
      u == null ? _prefs.remove(_claveUsuario) : _prefs.setString(_claveUsuario, u);

  static int? get casetaId => _prefs.getInt(_claveCaseta);
  static Future<void> fijarCasetaId(int id) async => _prefs.setInt(_claveCaseta, id);
}
