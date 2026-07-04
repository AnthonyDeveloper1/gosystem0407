#!/usr/bin/env bash
# Arranque en boot — sin rebuild (rápido y estable)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

if [[ ! -f .env.prod ]]; then
  echo "Error: falta .env.prod" >&2
  exit 1
fi

echo "[boot] Esperando Docker..."
for _ in $(seq 1 60); do
  docker info >/dev/null 2>&1 && break
  sleep 2
done
docker info >/dev/null 2>&1 || { echo "Docker no disponible"; exit 1; }

if [[ ! -f deploy/nginx/ssl.conf ]]; then
  cp deploy/nginx/ssl.conf.stub deploy/nginx/ssl.conf
fi
mkdir -p deploy/nginx/certs

# Boot debe levantar rápido; solo compila si falta dist.
# Tras cambios de código use: scripts/deploy-prod.sh o scripts/release-smartolt.sh
if [[ ! -f frontend/dist/index.html ]]; then
  echo "[boot] dist/ ausente — build frontend..."
  bash "$ROOT/scripts/build-frontend.sh"
fi

echo "[boot] Levantando stack GO Systems..."
docker compose -f docker-compose.prod.yml --env-file .env.prod up -d --remove-orphans

echo "[boot] Reiniciando nginx (evita 502 tras recrear backend)..."
docker compose -f docker-compose.prod.yml --env-file .env.prod restart nginx tunnel-bridge

echo "[boot] Esperando health..."
for _ in $(seq 1 90); do
  curl -fsS http://127.0.0.1:5000/health >/dev/null 2>&1 && \
  curl -fsS http://127.0.0.1:3000/health >/dev/null 2>&1 && break
  sleep 3
done
curl -fsS http://127.0.0.1:5000/health >/dev/null
curl -fsS http://127.0.0.1:3000/health >/dev/null
echo "[boot] GO Systems listo (:5000 + puente :3000)"
