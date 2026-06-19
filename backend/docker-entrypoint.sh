#!/bin/sh
set -e

cd /var/www/html

mkdir -p storage/app/public \
  storage/framework/cache/data \
  storage/framework/sessions \
  storage/framework/views \
  storage/logs \
  bootstrap/cache

echo "[Entrypoint] Esperando base de datos..."
until php artisan db:show > /dev/null 2>&1; do
  sleep 2
done

echo "[Entrypoint] Aplicando migraciones..."
php artisan migrate --force

echo "[Entrypoint] Enlace storage..."
if [ ! -e public/storage ]; then
  ln -sfn ../storage/app/public public/storage
fi
chown -R www-data:www-data storage bootstrap/cache public/storage 2>/dev/null || true

case "${1:-serve}" in
  serve)
    echo "[Entrypoint] Iniciando API (artisan serve)..."
    exec su -s /bin/sh www-data -c 'php artisan serve --host=0.0.0.0 --port=8000'
    ;;
  scheduler)
    echo "[Entrypoint] Iniciando scheduler..."
    exec su -s /bin/sh www-data -c 'while true; do php artisan schedule:run --verbose --no-interaction; sleep 60; done'
    ;;
  *)
    exec "$@"
    ;;
esac
