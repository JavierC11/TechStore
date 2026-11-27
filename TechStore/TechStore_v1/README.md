# 🚀 Tech Store Guatemala — E-commerce & Observabilidad PromQL/Grafana (Grupo #3)

**Curso:** Introducción a la Telemática  
**Grupo:** Grupo #3  
**Etapa del Ciclo de Negocio:** Gestión u Operación  
**Proceso Monitoreado:** Gestión operativa end-to-end de pedidos E-commerce (`Cliente / Tienda Web` &rarr; `Sistema / Contact Center` &rarr; `Bodega / Logística`) con métricas reales en MariaDB (`telemetria_eventos` + `pedidos`) exportadas a **Prometheus** y visualizadas en **Grafana**.

---

## 🏗️ Arquitectura General (100% Datos Reales en MySQL)

1. **Tienda & Portal Operativo (`portal/` — PHP 8.2 + Apache + MariaDB 10.11):**
   - Registra eventos reales del flujo de compra en la tabla `telemetria_eventos` (`checkout_iniciado`, `checkout_abandono`, `solicitud_recibida`, `validacion_ok`, `validacion_error`, `stock_ok`, `stock_fallo`, `pedido_creado`, `liquidacion`, `empaque`, `despacho`) y transacciona catálogo, inventario, clientes, pedidos y rutas en MySQL.
   - Expone métricas en tiempo real en `/api.php?action=prometheus` y cálculo de KPIs K01–K10 en `/api.php?action=kpis_reales`.
2. **Exportador K01–K10 (`exporter/exporter.py` — Puerto `9101`):**
   - Opera por defecto en modo **`mysql_en_vivo`**: consulta `/api.php?action=kpis_reales` y `/api.php?action=prometheus` y publica los 10 KPIs + puntos de medición `P1–P7` + estado de enlace MySQL para Prometheus.
   - Incluye un selector manual de escenarios de falla únicamente para demostración de alertas (`K01`–`K10` en Rojo/Amarillo) y botón para regresar a datos reales de MySQL.
3. **Prometheus (`prometheus.yml` + `rules/ecommerce_rules.yml` — Puerto `9090`):**
   - Raspa 9 jobs (`prometheus`, `node`, `ecommerce-pedidos`, `portal-pulso-mysql`, `grafana`, `blackbox-http`, `pushgateway`, `mysqld`, `alertmanager`) y evalúa reglas PromQL y alertas para `K01`–`K10`, `PortalWeb_Caido`, `MySQL_Caido`, `Exporter_Caido` y el grupo `monitoreo_5_tipos` con envío a Alertmanager.
4. **Grafana (`grafana/` — Puerto `3000`):**
   - 4 dashboards preaprovisionados:
     - `Observabilidad de la Gestión de Pedidos E-commerce — Grupo #3 (K01–K10)` (`ecommerce-grupo3-k01-k07`) — *Home Dashboard*
     - `Tech Store — Observabilidad E-commerce de Cómputo` (`portal-computo-mysql-g3`)
     - `Manual Técnico Prometheus, Node Exporter y Benchmarking Avalanche` (`prometheus-manual-tecnico-g3`)
     - `Monitoreo 5 Tipos — Endpoint, POST, Cron, Sintético y Webhook (Grupo #3)` (`monitoreo-5-tipos-g3`)

---

## 👥 Credenciales Oficiales (Portal Web y Grafana Unificados)

Las contraseñas NO están en el repositorio. Al ejecutar `./iniciar.sh` (o `INICIAR_PROYECTO.bat`) por primera vez se genera `TechStore_v1/.env` con claves aleatorias; consúltalas ahí. Con `DEMO_MODE=1` el login muestra botones de acceso rápido.

| Usuario / Rol | Portal Web (`:8085/login`) | Grafana (`:3000`) | Contraseña | Permisos |
| :--- | :---: | :---: | :---: | :--- |
| **Administrador General** | `admin` | `admin` | `PORTAL_ADMIN_PASS` *(Portal)* / `GF_SECURITY_ADMIN_PASSWORD` *(Grafana)* | Control total Portal & Grafana |
| **Carlos Daniel López** (`096-19-5203`) | `carlos.lopez` | `carlos.lopez` | `PORTAL_GRUPO3_PASS` *(Portal)* / `GRAFANA_GRUPO3_PASS` *(Grafana)* | Portal: Administrador · Grafana: **Admin** |
| **Victor Javier Castillo** (`092-19-7011`) | `victor.castillo` | `victor.castillo` | `PORTAL_GRUPO3_PASS` *(Portal)* / `GRAFANA_GRUPO3_PASS` *(Grafana)* | Portal: Comercial · Grafana: **Admin** |
| **Oscar Geovany Ortíz** (`092-17-6969`) | `oscar.ortiz` | `oscar.ortiz` | `PORTAL_GRUPO3_PASS` *(Portal)* / `GRAFANA_GRUPO3_PASS` *(Grafana)* | Portal: Logística · Grafana: **Editor** |
| **Emmanuel Ajsivinac** (`092-20-7654`) | `emmanuel.ajsivinac` | `emmanuel.ajsivinac` | `PORTAL_GRUPO3_PASS` *(Portal)* / `GRAFANA_GRUPO3_PASS` *(Grafana)* | Portal: Bodega · Grafana: **Editor** |
| **Cliente Demo Tienda** (`:8085/t-cuenta`) | `cliente@demo.com` | — | `TIENDA_DEMO_PASS` | Cuenta cliente de prueba en Tienda Web |

---

## 🔐 Seguridad de Secretos

- **Archivo `.env` protegido:** El archivo `TechStore_v1/.env` está estrictamente excluido del control de versiones (`.gitignore`).
- **Guardia antisecretos (`.githooks/pre-commit`):** Se activa automáticamente al ejecutar `./iniciar.sh` (o `INICIAR_PROYECTO.bat`). Bloquea cualquier intento de commit con archivos `.env`, credenciales, respaldos (`*.sql.gz`, `*.dump`) o cualquier valor literal del `.env` local.
- **Regeneración de credenciales:** Si se borra `TechStore_v1/.env`, el script de inicio generará claves nuevas seguras automáticamente y los volúmenes de MariaDB y Grafana se reinicializarán para aplicar los nuevos secretos.

---

## 🌐 Servicios Desplegados y Puertos

| Servicio | Contenedor | URL Local | Descripción |
| :--- | :---: | :--- | :--- |
| **Tienda en Línea Tech Store** | `techstore-web` | [http://localhost:8085/tienda](http://localhost:8085/tienda) | Catálogo público, carrito, checkout y rastreo |
| **Portal Operativo & Admin** | `techstore-web` | [http://localhost:8085/login](http://localhost:8085/login) | Aprobaciones, Bodega, Logística, Comercial y Admin |
| **Alertas en portal** | `techstore-web` | [http://localhost:8085/adm-alertas](http://localhost:8085/adm-alertas) | Historial de alertas recibidas vía webhook Alertmanager |
| **Métricas RAW PHP + MySQL** | `techstore-web` | [http://localhost:8085/api.php?action=prometheus](http://localhost:8085/api.php?action=prometheus) | Endpoint crudo raspado por Prometheus |
| **Grafana (Home K01–K10)** | `techstore-grafana` | [http://localhost:3000/d/ecommerce-grupo3-k01-k07](http://localhost:3000/d/ecommerce-grupo3-k01-k07) | Dashboards ejecutivos K01–K10 y MySQL |
| **Grafana (Tech Store MySQL)** | `techstore-grafana` | [http://localhost:3000/d/portal-computo-mysql-g3](http://localhost:3000/d/portal-computo-mysql-g3) | Ventas en Quetzales, catálogo, stock y rutas |
| **Grafana Monitoreo 5 Tipos** | `techstore-grafana` | [http://localhost:3000/d/monitoreo-5-tipos-g3](http://localhost:3000/d/monitoreo-5-tipos-g3) | Dashboard de 5 tipos de monitoreo (Grupo #3) |
| **Prometheus (Targets & Alertas)** | `techstore-prometheus` | [http://localhost:9090/targets](http://localhost:9090/targets) | Targets (todos UP), alertas PromQL y TSDB |
| **Exportador MySQL K01–K10** | `techstore-ecommerce-exporter` | [http://localhost:9101](http://localhost:9101) | Panel de telemetría real + simulador de alertas |
| **Blackbox Exporter** | `techstore-blackbox-exporter` | [http://localhost:9115](http://localhost:9115) | Sonda sintética HTTP (/tienda, /login, /checkout, API) |
| **Pushgateway** | `techstore-pushgateway` | [http://localhost:9091](http://localhost:9091) | Receptor de métricas efímeras para backups cron |
| **mysqld-exporter** | `techstore-mysqld-exporter` | [http://localhost:9104/metrics](http://localhost:9104/metrics) | Métricas internas de MariaDB/MySQL (hilos, QPS, slow queries) |
| **Alertmanager** | `techstore-alertmanager` | [http://localhost:9093](http://localhost:9093) | Enrutador y despachador de alertas a webhook del portal |
| **Respaldo cron** | `techstore-mysql-backup` | — | Respaldo periódico (*/5 min) mysqldump en `TechStore_v1/backups/` |
| **phpMyAdmin (MariaDB 10.11)** | `techstore-phpmyadmin` | [http://localhost:8086](http://localhost:8086) | Usuario `pulso_user`, clave `DB_PASS` del .env, host `portal-db` |

---

## 📡 Los 5 tipos de monitoreo

> Explicación completa del requerimiento, arquitectura y guion de demostración: [MONITOREO_5_TIPOS.md](MONITOREO_5_TIPOS.md). Registro de todo lo que cambió: [CAMBIOS_REQUERIMIENTO_5_MONITOREOS.md](CAMBIOS_REQUERIMIENTO_5_MONITOREOS.md).

| Tipo | Qué es | Implementación | Cómo demostrarlo |
| :--- | :--- | :--- | :--- |
| **1. Endpoint (pull/scrape)** | Prometheus consulta periódicamente una URL `/metrics` | `mysqld_exporter` (`:9104`) con conexiones, QPS y consultas lentas de MariaDB | `curl localhost:9104/metrics \| grep mysql_up`; alerta `MySQL_ExporterSinConexion` al pausar el portal. |
| **2. POST (push desde la app)** | La aplicación envía eventos por HTTP POST | El navegador reporta errores JS / checkout fallido a `api.php?action=track_error` &rarr; métricas `techstore_errores_frontend_*` | `curl -X POST "localhost:8085/api.php?action=track_error" -H "Content-Type: application/json" -d '{"tipo":"js_error","pagina":"demo","mensaje":"prueba"}'` (6 veces &rarr; alerta `Frontend_ErroresAltos`). |
| **3. Cron / heartbeat** | Tarea programada que reporta su último éxito; si deja de reportar, alerta | Contenedor `techstore-mysql-backup` con `crond` (`*/5 min`) &rarr; `mysqldump` &rarr; Pushgateway | `docker stop techstore-mysql-backup` &rarr; a los 11 min `Cron_RespaldoAtrasado`; ver `backups/`. |
| **4. Sintético (blackbox)** | Un robot prueba desde afuera como un cliente | Blackbox Exporter sondea `/tienda`, `/login`, `/checkout` y la API cada 15 s | `./pausar_portal.sh` &rarr; `Sintetico_PaginaCaida`. |
| **5. Webhook de alertas** | El sistema de alertas notifica por POST a otro sistema | Alertmanager (`:9093`) &rarr; `api.php?action=alert_webhook` (Bearer token del `.env`) &rarr; tabla `alertas_recibidas`, bitácora y página Admin &rarr; Alertas | Tras la caída del punto 4, la alerta aparece en [http://localhost:8085/adm-alertas](http://localhost:8085/adm-alertas). |

---

## 🛠️ Despliegue Rápido (macOS / Linux / Windows)

### macOS / Linux
```bash
chmod +x *.sh
./iniciar.sh
```
Detener todo: `./pausar.sh`  
Simular caída/recuperación solo del portal web + MySQL: `./pausar_portal.sh` y `./iniciar_portal.sh`.

### Windows
- Iniciar proyecto completo: `INICIAR_PROYECTO.bat`
- Pausar proyecto completo: `PAUSAR_PROYECTO.bat`
- Simular caída / reanudación del portal: `PAUSAR_PORTAL.bat` / `INICIAR_PORTAL.bat`

### Validación técnica y Benchmark (Avalanche ~10,000 series)
```bash
# Validar configuración y reglas PromQL
docker exec techstore-prometheus promtool check config /etc/prometheus/prometheus.yml
docker exec techstore-prometheus promtool check rules /etc/prometheus/rules/ecommerce_rules.yml
docker exec techstore-alertmanager amtool check-config /etc/alertmanager/alertmanager.yml

# Iniciar carga sintética Avalanche
docker compose -f docker-compose.yml -f docker-compose.benchmark.yml up -d avalanche

# Detener y eliminar Avalanche sin afectar la observabilidad
docker compose -f docker-compose.yml -f docker-compose.benchmark.yml rm -sf avalanche
```
