#!/usr/bin/env bash
# Publica cambios del módulo SmartOLT: frontend + backend.
# Por defecto NO borra la caché de listas (evita panel en ceros si SmartOLT tarda).
# Use --clear-cache solo cuando el formato de datos cambió y hace falta invalidar.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

CLEAR_CACHE=0
for arg in "$@"; do
  case "$arg" in
    --clear-cache) CLEAR_CACHE=1 ;;
    -h|--help)
      echo "Uso: $0 [--clear-cache]"
      exit 0
      ;;
  esac
done

if [[ ! -f .env.prod ]]; then
  echo "Error: falta .env.prod" >&2
  exit 1
fi

COMPOSE=(docker compose -f docker-compose.prod.yml --env-file .env.prod)

echo "[release-smartolt] 1/3 Frontend..."
bash "$ROOT/scripts/build-frontend.sh"

echo "[release-smartolt] 2/3 Backend (imagen Docker)..."
"${COMPOSE[@]}" up -d --build backend

echo "[release-smartolt] Recargando nginx..."
"${COMPOSE[@]}" restart nginx tunnel-bridge 2>/dev/null || "${COMPOSE[@]}" restart nginx

if [[ "$CLEAR_CACHE" -eq 1 ]]; then
  echo "[release-smartolt] 3/3 Limpiando caché de listas SmartOLT (--clear-cache)..."
  "${COMPOSE[@]}" exec -T backend php artisan smartolt:clear-cache
  echo "[release-smartolt] Caché limpiada. La primera carga puede tardar 1–3 min (consulta a SmartOLT)."
else
  echo "[release-smartolt] 3/3 Caché de listas conservada (use --clear-cache si hace falta)."
fi

echo ""
echo "[OK] SmartOLT publicado."
echo "     Recarga forzada en el navegador (Ctrl+Shift+R) si aún ves UI vieja (PWA)."
