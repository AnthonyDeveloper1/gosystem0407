#!/usr/bin/env bash
# Importa la BD del Postgres nativo (127.0.0.1:5432) al contenedor go_postgres_prod.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

if [[ ! -f .env.prod ]]; then
  echo "Error: falta .env.prod" >&2
  exit 1
fi

set -a
# shellcheck disable=SC1091
source .env.prod
set +a

SRC_HOST="${SRC_DB_HOST:-127.0.0.1}"
SRC_PORT="${SRC_DB_PORT:-5432}"
SRC_DB="${SRC_DB_NAME:-gosystems}"
SRC_USER="${SRC_DB_USER:-gouser}"
DUMP="/tmp/gosystems-migrate-$(date +%Y%m%d%H%M%S).sql"

echo "[..] Volcando $SRC_DB desde $SRC_HOST:$SRC_PORT (SQL plano)..."
PGPASSWORD="${SRC_DB_PASSWORD:-}" pg_dump -h "$SRC_HOST" -p "$SRC_PORT" -U "$SRC_USER" -d "$SRC_DB" \
  --no-owner --no-acl --clean --if-exists -f "$DUMP"

echo "[..] Levantando postgres Docker..."
docker compose -f docker-compose.prod.yml --env-file .env.prod up -d postgres

echo "[..] Esperando postgres..."
until docker compose -f docker-compose.prod.yml --env-file .env.prod exec -T postgres \
  pg_isready -U "${POSTGRES_USER:-gosystems}" -d "${POSTGRES_DB:-gosystems}" > /dev/null 2>&1; do
  sleep 2
done

echo "[..] Restaurando en contenedor..."
docker compose -f docker-compose.prod.yml --env-file .env.prod exec -T postgres \
  psql -U "${POSTGRES_USER:-gosystems}" -d "${POSTGRES_DB:-gosystems}" -v ON_ERROR_STOP=0 < "$DUMP"

rm -f "$DUMP"
echo "[OK] Migración completada."
