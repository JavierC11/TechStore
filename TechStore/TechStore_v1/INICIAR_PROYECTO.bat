@echo off
chcp 65001 >nul
title Grupo #3 Telemática - Tech Store + Prometheus + Grafana
echo ============================================================================
echo   PROYECTO: Tech Store Guatemala E-commerce (PHP + MySQL) + Observabilidad
echo   Curso: Introducción a la Telemática — Grupo #3
echo ============================================================================
cd /d "%~dp0"

echo [0/3] Verificando que Docker Desktop esté encendido...
docker info >nul 2>&1
if %errorlevel% neq 0 (
    echo.
    echo [ERROR] Docker Desktop no está en ejecución en esta computadora.
    echo Por favor abre "Docker Desktop", espera a que diga "Engine running"
    echo y vuelve a hacer doble clic en INICIAR_PROYECTO.bat.
    echo.
    pause
    exit /b 1
)

echo [1/2] Levantando Docker #2: Prometheus + Grafana + Exporter K01-K10 + Node Exporter (crea la red compartida)...
docker rm -f prometheus grafana node-exporter ecommerce-exporter 2>nul
docker compose -f docker-compose.yml up -d --force-recreate

echo [2/2] Levantando Docker #1: Tienda Tech Store + MariaDB MySQL + phpMyAdmin...
docker rm -f portal-web portal-db portal-phpmyadmin 2>nul
docker compose -f portal\docker-compose.yml up -d --build

echo.
echo ============================================================================
echo   CONTENEDORES ACTIVOS EN DOCKER DESKTOP (7/7):
echo ============================================================================
docker compose ls
echo.
echo ============================================================================
echo   ENLACES DE ACCESO EN EL NAVEGADOR:
echo ============================================================================
echo   Tienda en Línea Tech Store:       http://localhost:8085/tienda
echo   Login del Sistema (10 usuarios):  http://localhost:8085/login
echo   Admin (Semáforos + Benchmark):    http://localhost:8085/admin
echo   Grafana - Semáforos Endpoints:    http://localhost:3000/d/techstore-endpoints-semaforos
echo   Grafana - Tech Store y MySQL:     http://localhost:3000/d/portal-computo-mysql-g3
echo   Grafana - Matriz 10 KPIs K01-K10: http://localhost:3000/d/ecommerce-grupo3-k01-k07
echo   Simulador Escenarios K01-K10:     http://localhost:9101
echo   Consola Prometheus (Targets UP):  http://localhost:9090/targets
echo   phpMyAdmin (MySQL 3307):          http://localhost:8086
echo ============================================================================
echo.
echo Abriendo vistas principales en el navegador...
timeout /t 4 >nul
start http://localhost:8085/tienda
start http://localhost:8085/login
start http://localhost:3000/d/techstore-endpoints-semaforos
start http://localhost:3000/d/ecommerce-grupo3-k01-k07
echo.
echo Proyecto levantado exitosamente.
pause
