@echo off
chcp 65001 >nul
title Grupo #3 Telemática - Pausar SOLO el Portal E-commerce
echo ============================================================================
echo   SIMULACIÓN DE CAÍDA / DETENCIÓN DE TECH STORE (E-COMMERCE)
echo ============================================================================
echo Deteniendo únicamente el proyecto [digyfenix-pulso] (Tech Store) en Docker...
cd /d "%~dp0"
docker compose -f portal\docker-compose.yml stop
echo.
echo ============================================================================
echo El Portal E-commerce (portal-web, portal-db, portal-phpmyadmin) está DETENIDO.
echo Prometheus y Grafana SIGUEN ACTIVOS en segundo plano.
echo.
echo Observa en Grafana (http://localhost:3000/d/portal-computo-mysql-g3):
echo   • La métrica pulso_mysql_up cambiará a 0
echo   • Se activará la alerta: PORTAL DESCONECTADO / DOCKER PAUSADO
echo.
echo Para reactivarlo, usa INICIAR_PORTAL.bat o dale Play en Docker Desktop.
echo ============================================================================
pause

