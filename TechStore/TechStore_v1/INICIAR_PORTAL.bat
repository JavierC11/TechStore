@echo off
chcp 65001 >nul
title Grupo #3 Telemática - Iniciar SOLO el Portal E-commerce
echo ============================================================================
echo   REANUDACIÓN DE TECH STORE (E-COMMERCE)
echo ============================================================================
echo Iniciando el proyecto [digyfenix-pulso] (Tech Store) en Docker Desktop...
cd /d "%~dp0"
docker compose -f portal\docker-compose.yml start
echo.
echo ============================================================================
echo Portal E-commerce activo.
echo Prometheus volverá a raspar métricas en unos segundos y Grafana volverá a VERDE (UP).
echo ============================================================================
echo Abriendo tienda y Grafana...
timeout /t 2 >nul
start http://localhost:8085/tienda
start http://localhost:3000/d/portal-computo-mysql-g3
pause

