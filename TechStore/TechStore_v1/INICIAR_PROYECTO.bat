@echo off
chcp 65001 >nul
title Grupo #3 Telemática - Tech Store + Prometheus + Grafana
echo ============================================================================
echo   PROYECTO: Tech Store Guatemala E-commerce (PHP + MySQL) + Observabilidad
echo   Curso: Introducción a la Telemática — Grupo #3
echo ============================================================================
cd /d "%~dp0"

docker info >nul 2>&1
if errorlevel 1 (
    echo [ERROR] Docker Desktop no esta en ejecucion. Abrelo primero y vuelve a intentar.
    pause
    exit /b 1
)

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0generar_env.ps1"
if errorlevel 1 (
    echo [ERROR] No se pudo generar .env
    pause
    exit /b 1
)
if exist ".env.nuevo" (
    echo [AVISO] Claves nuevas: se reinician los volumenes de MySQL y Grafana ^(datos demo se vuelven a sembrar^)...
    docker compose --env-file .env -f portal\docker-compose.yml down -v >nul 2>&1
    docker compose --env-file .env -f docker-compose.yml down -v >nul 2>&1
    del ".env.nuevo"
)
git config core.hooksPath .githooks >nul 2>&1

if not exist "portal\uploads\productos" mkdir "portal\uploads\productos"
if not exist "backups" mkdir "backups"

echo [1/2] Iniciando Observabilidad (Prometheus + Grafana + Exporters)...
docker compose --env-file .env -f docker-compose.yml up -d --force-recreate

echo [2/2] Iniciando Portal E-commerce Tech Store (Web + MariaDB MySQL + phpMyAdmin)...
docker compose --env-file .env -f portal\docker-compose.yml up -d --build --force-recreate

echo Esperando a que Portal Web, MySQL y Grafana respondan...
timeout /t 4 /nobreak >nul

echo.
echo ============================================================================
echo   CONTENEDORES ACTIVOS (TECHSTORE-*):
echo ============================================================================
docker ps --filter "name=techstore-" --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"
echo.
echo ============================================================================
echo   ACCESOS DIRECTOS DEL PROYECTO:
echo ============================================================================
echo   Tienda en Línea Tech Store:      http://localhost:8085/tienda
echo   Portal Login & Admin:            http://localhost:8085/login   (credenciales en .env)
echo   Grafana KPIs Reales (K01-K10):   http://localhost:3000/d/ecommerce-grupo3-k01-k07
echo   Grafana Tech Store MySQL:        http://localhost:3000/d/portal-computo-mysql-g3
echo   Exportador MySQL / Simulador:    http://localhost:9101
echo   Consola Prometheus (Targets):    http://localhost:9090/targets
echo   phpMyAdmin (MySQL 3307):         http://localhost:8086   (credenciales en .env)
echo   Blackbox Exporter:               http://localhost:9115
echo   Pushgateway:                     http://localhost:9091
echo   mysqld-exporter:                 http://localhost:9104
echo   Alertmanager:                    http://localhost:9093
echo ============================================================================
pause
