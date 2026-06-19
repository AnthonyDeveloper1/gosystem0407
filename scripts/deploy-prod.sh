#!/usr/bin/env bash
# Despliegue producción GO Systems con Docker Compose
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

if [[ ! -f .env.prod ]]; then
  echo "Error: falta .env.prod — copia .env.prod.example y completa los valores." >&2
  exit 1
fi

if [[ ! -f deploy/nginx/ssl.conf ]]; then
  echo "[..] ssl.conf no encontrado — usando stub HTTP"
  cp deploy/nginx/ssl.conf.stub deploy/nginx/ssl.conf
fi

mkdir -p deploy/nginx/certs

if [[ ! -d frontend/dist ]] || [[ -z "$(ls -A frontend/dist 2>/dev/null)" ]]; then
  echo "[..] Construyendo frontend..."
  (cd frontend && npm ci && npm run build)
fi

echo "[..] Construyendo e iniciando servicios..."
docker compose -f docker-compose.prod.yml --env-file .env.prod up -d --build

echo ""
echo "[OK] GO Systems desplegado en http://127.0.0.1:${HTTP_PORT:-5000}"
echo "     Health: http://127.0.0.1:${HTTP_PORT:-5000}/health"
echo "     Tras validar, apunta Cloudflare Tunnel de :3000 a :${HTTP_PORT:-5000}"
