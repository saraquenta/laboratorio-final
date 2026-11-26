# App móvil · Control de Peaje IA (Flutter, Android)

- **Login exclusivo con Google** (`google_sign_in` 7 / Credential Manager) → `POST /api/v1/auth/google`. Si la cuenta no está en la lista blanca se muestra **«Acceso denegado: cuenta no autorizada»** (HTTP 403).
- **Modo Caseta:** selector de caseta + cámara en vivo, envío continuo a 2-5 fps con throttling y bloqueo de concurrencia (nunca dos peticiones en vuelo) + captura manual. Muestra placa, categoría, ejes, pasajeros, tarifa (Bs), estado y alerta visual/sonora.
- **Modo Consulta:** chat con el asistente (`POST /api/v1/agente/chat`), texto o foto de placa, con referencias clickeables.
- **Ajustes rápidos:** URL HTTPS de Render editable sin recompilar.

## Compilar

```powershell
flutter pub get
flutter build apk --release --dart-define=API_BASE_URL=https://<su-app>.onrender.com --dart-define=GOOGLE_SERVER_CLIENT_ID=<CLIENT_ID_WEB>.apps.googleusercontent.com
```

El APK queda en `build\app\outputs\flutter-apk\app-release.apk`. Requisitos de Google Cloud (Client ID web + Client ID Android con el SHA-1) en la guía del repositorio.

## Calidad

```powershell
flutter analyze   # sin observaciones
flutter test
```
