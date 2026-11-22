#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

echo "============================================================================"
echo "  PROYECTO: Tech Store Guatemala E-commerce (PHP + MySQL) + Observabilidad"
echo "  Curso: Introducción a la Telemática — Grupo #3"
echo "============================================================================"

if ! docker info >/dev/null 2>&1; then
  echo "[ERROR] Docker Desktop no está en ejecución. Ábrelo primero y vuelve a intentar."
  exit 1
fi

if [ ! -f .env ]; then
  tmp_env="$(mktemp)"
  while IFS= read -r line || [ -n "$line" ]; do
    if [[ "$line" =~ ^([A-Za-z0-9_]+)=CAMBIAR_ME$ ]]; then
      var_name="${BASH_REMATCH[1]}"
      if [ "$var_name" = "ALERT_WEBHOOK_TOKEN" ]; then
        val="$(openssl rand -hex 32)"
      else
        val="$(openssl rand -hex 12)Aa1!"
      fi
      echo "${var_name}=${val}" >> "$tmp_env"
    else
      echo "$line" >> "$tmp_env"
    fi
  done < .env.example
  mv "$tmp_env" .env
  chmod 600 .env
  echo "[OK] Se generó .env con claves nuevas. Consulta tus credenciales en TechStore_v1/.env"
  # Los volúmenes existentes conservan las claves antiguas de MySQL/Grafana: se reinician (los datos demo se vuelven a sembrar)
  echo "[AVISO] Claves nuevas: reiniciando volúmenes de MySQL y Grafana..."
  docker compose --env-file .env -f portal/docker-compose.yml down -v >/dev/null 2>&1 || true
  docker compose --env-file .env -f docker-compose.yml down -v >/dev/null 2>&1 || true
fi

REPO_ROOT="$(git -C "$SCRIPT_DIR" rev-parse --show-toplevel 2>/dev/null || true)"
if [ -n "$REPO_ROOT" ]; then
  git -C "$REPO_ROOT" config core.hooksPath .githooks 2>/dev/null || true
fi

mkdir -p secrets
webhook_token="$(grep '^ALERT_WEBHOOK_TOKEN=' .env | head -n1 | cut -d= -f2-)"
if [ -n "$webhook_token" ]; then
  printf '%s' "$webhook_token" > secrets/webhook_token
  chmod 600 secrets/webhook_token
fi

mkdir -p portal/uploads/productos backups

echo "[1/2] Iniciando Observabilidad (Prometheus + Grafana + Node & E-commerce Exporters)..."
docker compose --env-file .env -f docker-compose.yml up -d --force-recreate

echo "[2/2] Iniciando Portal E-commerce Tech Store (Web PHP + MariaDB + phpMyAdmin)..."
docker compose --env-file .env -f portal/docker-compose.yml up -d --build --force-recreate

echo ""
echo "Esperando a que Portal Web, MySQL y Grafana respondan..."
sleep 4
docker ps --filter "name=techstore-" --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"

echo ""
echo "============================================================================"
echo "  ACCESOS DIRECTOS DEL PROYECTO:"
echo "============================================================================"
echo "  Tienda Tech Store (Cliente):      http://localhost:8085/tienda"
echo "  Portal Login & Admin:             http://localhost:8085/login  (credenciales en .env)"
echo "  Métricas RAW PHP/MySQL:           http://localhost:8085/api.php?action=prometheus"
echo "  Grafana KPIs Reales (K01-K10):    http://localhost:3000/d/ecommerce-grupo3-k01-k07"
echo "  Grafana Tech Store MySQL:         http://localhost:3000/d/portal-computo-mysql-g3"
echo "  Prometheus Targets & Alertas:     http://localhost:9090/targets"
echo "  Exportador MySQL / Simulador:     http://localhost:9101"
echo "  phpMyAdmin (MySQL 3307):          http://localhost:8086  (credenciales en .env)"
echo "  Blackbox Exporter:                http://localhost:9115"
echo "  Pushgateway:                      http://localhost:9091"
echo "  mysqld-exporter:                  http://localhost:9104"
echo "  Alertmanager:                     http://localhost:9093"
echo "============================================================================"
