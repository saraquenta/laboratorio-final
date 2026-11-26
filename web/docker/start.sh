#!/usr/bin/env bash
# =============================================================================
#  Arranque del contenedor en Render:
#  APP_KEY válido → migraciones --force → seeder idempotente → cachés → Apache en $PORT
# =============================================================================
set -e
cd /var/www/html
PORT="${PORT:-10000}"
export PORT

# APP_KEY: Render "Generate value" produce una cadena aleatoria sin el prefijo base64:.
# Se deriva de ella (de forma determinista) una clave AES-256 válida de 32 bytes.
if [ -z "${APP_KEY:-}" ]; then
  echo "ERROR: falta APP_KEY (genere una con: php artisan key:generate --show)" >&2
  exit 1
fi
if [[ "$APP_KEY" != base64:* ]]; then
  APP_KEY="base64:$(php -r 'echo base64_encode(hash("sha256", getenv("APP_KEY"), true));')"
  export APP_KEY
  echo "APP_KEY derivada al formato base64: de 32 bytes."
fi

# Apache escucha el puerto que asigna Render
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf

echo "== Esperando la base de datos y ejecutando migraciones =="
for i in $(seq 1 30); do
  if php artisan migrate --force --no-interaction; then
    break
  fi
  echo "BD aún no disponible (intento $i/30), reintentando en 3 s..."
  sleep 3
done

echo "== Seeder idempotente (docente administrador, casetas, tarifas, 19 placas bolivianas) =="
php artisan db:seed --force --no-interaction

echo "== Cachés de configuración, rutas y vistas =="
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan tinker --execute 'echo "Usuarios en lista blanca: ".App\Models\Usuario::query()->get(["email","rol","activo"])->toJson().PHP_EOL;' || true

chown -R www-data:www-data storage bootstrap/cache
echo "== Iniciando Apache en el puerto ${PORT} =="
exec apache2-foreground
