#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "$0")" && pwd)"
ENV_FILE="$ROOT/tunnel.env"
CLOUDFLARED="${CLOUDFLARED:-$HOME/.local/bin/cloudflared}"

if [[ ! -x "$CLOUDFLARED" ]]; then
  echo "No se encontró cloudflared. Instálalo en ~/.local/bin/cloudflared"
  exit 1
fi

if [[ -f "$ENV_FILE" ]]; then
  # shellcheck disable=SC1090
  source "$ENV_FILE"
fi

TOKEN="${TUNNEL_TOKEN:-${CLOUDFLARE_TUNNEL_TOKEN:-}}"

if [[ -n "$TOKEN" ]]; then
  echo "Iniciando túnel Cloudflare GO Systems..."
  exec "$CLOUDFLARED" tunnel run --token "$TOKEN"
fi

if [[ -f "$HOME/.cloudflared/go-systems.json" ]]; then
  echo "Iniciando túnel Cloudflare (config.yml)..."
  exec "$CLOUDFLARED" tunnel --config "$ROOT/config.yml" run
fi

echo "Falta TUNNEL_TOKEN en $ENV_FILE" >&2
exit 1
