@echo off
chcp 65001 >nul
title Grupo #3 Telemática - Detener todos los contenedores
echo ============================================================================
echo   Deteniendo todos los contenedores de Docker...
echo ============================================================================
cd /d "%~dp0"

echo Deteniendo Portal E-commerce Tech Store...
docker compose -f portal\docker-compose.yml stop

echo Deteniendo Observabilidad (Prometheus + Grafana)...
docker compose -f docker-compose.yml stop

echo.
echo Estado actual de Docker Compose:
docker compose ls
echo.
echo Todos los servicios han sido detenidos. Puedes reanudarlos con INICIAR_PROYECTO.bat
pause
