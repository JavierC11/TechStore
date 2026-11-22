#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

ENV_ARGS=()
if [ -f .env ]; then
  ENV_ARGS=(--env-file .env)
fi

echo "Deteniendo Portal E-commerce Tech Store..."
docker compose ${ENV_ARGS[@]+"${ENV_ARGS[@]}"} -f portal/docker-compose.yml stop

echo "Deteniendo Observabilidad (Prometheus + Grafana + Exporters)..."
docker compose ${ENV_ARGS[@]+"${ENV_ARGS[@]}"} -f docker-compose.yml stop

echo "Servicios de Tech Store detenidos correctamente."
