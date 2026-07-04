#!/usr/bin/env bash
# Compila el frontend de producción (siempre, sin condiciones).
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT/frontend"

export VITE_BUILD_TIME="${VITE_BUILD_TIME:-$(date -u +%Y-%m-%dT%H:%M:%SZ)}"

if [[ ! -d node_modules ]]; then
  echo "[build-frontend] Instalando dependencias..."
  npm ci
fi

echo "[build-frontend] Compilando (build ${VITE_BUILD_TIME})..."
npm run build

if [[ ! -f dist/index.html ]]; then
  echo "[build-frontend] Error: no se generó frontend/dist/index.html" >&2
  exit 1
fi

echo "[build-frontend] OK → frontend/dist (build ${VITE_BUILD_TIME})"
