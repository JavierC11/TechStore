# 📡 Requerimiento: 5 tipos de monitoreo — Tech Store (Grupo #3)

> Curso: Introducción a la Telemática · Proyecto Final · Actualizado: 2026-11-22
> Las credenciales **no** aparecen en este documento: se consultan en `TechStore_v1/.env`, que se genera localmente con `iniciar.sh` / `INICIAR_PROYECTO.bat`.

---

## 1. El requerimiento

La rúbrica del curso pide monitoreo funcional de **al menos 5 componentes tecnológicos** (entregable 8). El grupo lo resolvió usando **5 mecanismos distintos** de monitoreo, que a la vez vigilan más de 5 componentes. No bastaba con 5 métricas o 5 gráficas: había que usar cinco **formas** diferentes de obtener información sobre el sistema, como un endpoint, un POST, un cron, etc.

Antes de este cambio, el proyecto solo tenía **un tipo**: Prometheus leía (*scrape*) las métricas que exponían el portal y el exporter de Python. Eso deja puntos ciegos:

| Punto ciego | Ejemplo | Tipo de monitoreo que lo cubre |
| :--- | :--- | :--- |
| El motor de base de datos por dentro | MariaDB llega al límite de conexiones | **1. Endpoint / pull** |
| Lo que pasa en el navegador del cliente | Un error de JavaScript rompe el checkout y el servidor nunca se entera | **2. POST / push** |
| Tareas que corren en segundo plano | El respaldo nocturno lleva días fallando en silencio | **3. Cron / heartbeat** |
| La experiencia real del usuario desde fuera | El sitio responde 500 o tarda 8 s, aunque el proceso "está vivo" | **4. Sintético / blackbox** |
| Que alguien **se entere** de la alerta | La alerta existe en Prometheus, pero nadie la ve | **5. Webhook de alertas** |

---

## 2. Conceptos básicos

- **Pull (scrape):** el monitor **pregunta**. Prometheus visita cada cierto tiempo una URL `/metrics` y guarda lo que encuentra. Si el servicio no responde, el target se marca como `DOWN`.
- **Push:** el sistema monitoreado **envía** los datos por su cuenta, normalmente con un HTTP POST. Se usa cuando quien genera el dato no puede ser consultado: un navegador o un proceso que termina en segundos.
- **Caja blanca y caja negra:** la caja blanca mide desde dentro (contadores internos de MySQL). La caja negra mide desde fuera, como lo haría un usuario ("¿la página carga y en cuánto tiempo?").
- **Heartbeat (latido):** una tarea periódica reporta "sigo vivo y terminé bien". La alerta se dispara por la **ausencia** de reportes: si el latido no llega a tiempo, algo falló.
- **Webhook:** un sistema llama por HTTP POST a una URL de otro sistema cuando ocurre un evento, en este caso cuando una alerta se dispara o se resuelve.

### Componentes usados

| Componente | Imagen | Puerto | Función |
| :--- | :--- | :--- | :--- |
| Prometheus | `prom/prometheus` | 9090 | Recolecta métricas, evalúa las reglas de alerta |
| mysqld-exporter | `prom/mysqld-exporter:v0.16.0` | 9104 | Traduce el estado interno de MariaDB a métricas |
| Pushgateway | `prom/pushgateway:v1.10.0` | 9091 | Recibe métricas *push* de procesos de corta vida (el cron) |
| Blackbox Exporter | `prom/blackbox-exporter:v0.25.0` | 9115 | Hace las peticiones sintéticas HTTP a las páginas |
| Alertmanager | `prom/alertmanager:v0.27.0` | 9093 | Agrupa las alertas y las envía por webhook |
| mysql-backup | `alpine:3.20` + `crond` | — | Respaldo `mysqldump` cada 5 minutos |
| Grafana | `grafana/grafana` | 3000 | Dashboard "Monitoreo 5 Tipos" |

---

## 3. Arquitectura

```mermaid
flowchart LR
    subgraph Cliente
        NAV[Navegador<br/>tienda / admin]
    end

    subgraph Portal["Portal PHP (techstore-web :8085)"]
        API[api.php]
        ADM[Admin → Alertas]
    end

    DB[(MariaDB<br/>techstore-db)]
    MYX[mysqld-exporter :9104]
    CRON[mysql-backup<br/>crond */5 min]
    PGW[Pushgateway :9091]
    BBX[Blackbox :9115]
    PROM[Prometheus :9090]
    AM[Alertmanager :9093]
    GF[Grafana :3000]

    NAV -- "② POST track_error" --> API
    API --> DB
    MYX -- "① consulta estado interno" --> DB
    CRON -- "mysqldump" --> DB
    CRON -- "③ POST métricas del respaldo" --> PGW
    BBX -- "④ GET /tienda /login /checkout /status" --> API

    PROM -- scrape --> MYX
    PROM -- scrape --> PGW
    PROM -- scrape --> BBX
    PROM -- "scrape ?action=prometheus" --> API
    PROM -- "alertas" --> AM
    AM -- "⑤ POST alert_webhook (Bearer token)" --> API
    API --> ADM
    GF -- consulta --> PROM
```

### Resumen de los 5 tipos

| # | Tipo | Servicio | Métrica clave | Alertas | Configuración |
| :-: | :--- | :--- | :--- | :--- | :--- |
| 1 | **Endpoint / pull** | mysqld-exporter | `mysql_up`, `mysql_global_status_threads_connected` | `MySQL_ExporterSinConexion`, `MySQL_ConexionesAltas`, `MySQL_ConsultasLentas` | `docker-compose.yml`, `prometheus.yml` (job `mysqld`) |
| 2 | **POST / push** | `api.php?action=track_error` | `techstore_errores_frontend_total`, `techstore_errores_frontend_15m` | `Frontend_ErroresAltos` | `portal/api.php`, `portal/js/session.js`, `portal/js/tienda.js` |
| 3 | **Cron / heartbeat** | mysql-backup → Pushgateway | `techstore_backup_estado`, `techstore_backup_ultimo_exito_timestamp_seconds` | `Cron_RespaldoFallido`, `Cron_RespaldoAtrasado` | `backup/backup.sh`, `backup/crontab` |
| 4 | **Sintético / blackbox** | Blackbox Exporter | `probe_success`, `probe_duration_seconds` | `Sintetico_PaginaCaida`, `Sintetico_LatenciaAlta` | `blackbox/blackbox.yml`, `prometheus.yml` (job `blackbox-http`) |
| 5 | **Webhook** | Alertmanager → `api.php?action=alert_webhook` | `techstore_alertas_webhook_recibidas_total` | (recibe todas las anteriores) | `alertmanager/alertmanager.yml` |

Las reglas están en `rules/ecommerce_rules.yml`, grupo `monitoreo_5_tipos`. Cada alerta lleva la etiqueta `tipo_monitoreo` para identificar a qué tipo pertenece.

---

## 4. Detalle de cada tipo

### ① Endpoint / pull: `mysqld-exporter`

**Qué es:** Prometheus consulta cada 15 s el endpoint `http://mysqld-exporter:9104/metrics`. El exporter se conecta a MariaDB y traduce sus contadores internos (`SHOW GLOBAL STATUS`, `SHOW VARIABLES`) a métricas.

**Por qué:** antes solo se medían datos de negocio (pedidos, ventas). Ahora también se ve la salud del motor: conexiones, consultas por segundo y consultas lentas.

| Alerta | Condición | Duración | Severidad |
| :--- | :--- | :--- | :--- |
| `MySQL_ExporterSinConexion` | `mysql_up == 0` | 30 s | critical |
| `MySQL_ConexionesAltas` | conexiones / máximo permitido > 80 % | 1 min | warning |
| `MySQL_ConsultasLentas` | `rate(mysql_global_status_slow_queries[5m]) > 0` | 2 min | warning |

**Cómo demostrarlo:**
```bash
curl -s localhost:9104/metrics | grep -E '^mysql_up|threads_connected'
# mysql_up 1  → el exporter se conecta a la base
```

---

### ② POST / push: errores del navegador

**Qué es:** el navegador del cliente **envía** por HTTP POST los errores que ocurren en la página a `api.php?action=track_error`. El servidor nunca vería estos errores por su cuenta.

**Cómo se implementó:**
- `portal/js/session.js` registra `window.onerror` y `unhandledrejection` y envía el error con `navigator.sendBeacon`, con un máximo de 10 por página.
- `portal/js/tienda.js` reporta cada `checkout_fallido`.
- `api.php` valida la petición:
  - solo acepta POST;
  - solo acepta los tipos `js_error`, `promesa_rechazada`, `checkout_fallido` y `api_error`;
  - recorta los textos;
  - permite **30 eventos por minuto por IP**.
- Los eventos se guardan en la tabla `errores_frontend` y se publican como métricas en `?action=prometheus`.

| Alerta | Condición | Severidad |
| :--- | :--- | :--- |
| `Frontend_ErroresAltos` | más de 5 errores en 15 min | warning |

**Cómo demostrarlo:**
```bash
for i in 1 2 3 4 5 6; do
  curl -s -X POST "localhost:8085/api.php?action=track_error" \
    -H "Content-Type: application/json" \
    -d '{"tipo":"checkout_fallido","pagina":"/checkout","mensaje":"demo"}'
done
curl -s "localhost:8085/api.php?action=prometheus" | grep techstore_errores_frontend
# En ~1 min aparece Frontend_ErroresAltos en Prometheus, Alertmanager y Admin → Alertas
```

---

### ③ Cron / heartbeat: respaldo de MySQL

**Qué es:** el contenedor `techstore-mysql-backup` ejecuta `crond`. Cada 5 minutos hace `mysqldump` de la base, lo comprime en `backups/techstore_AAAAMMDD_HHMMSS.sql.gz`, conserva los últimos 12 y **empuja** el resultado al Pushgateway. Ese reporte es el latido.

**Métricas enviadas** (job `mysql_backup`):
- `techstore_backup_estado`: 1 = éxito, 0 = falla.
- `techstore_backup_tamano_bytes` y `techstore_backup_duracion_segundos`.
- `techstore_backup_ultima_ejecucion_timestamp_seconds`.
- `techstore_backup_ultimo_exito_timestamp_seconds`: solo se actualiza cuando el respaldo sale bien.

| Alerta | Condición | Severidad |
| :--- | :--- | :--- |
| `Cron_RespaldoFallido` | `techstore_backup_estado == 0` | critical |
| `Cron_RespaldoAtrasado` | más de 11 min (660 s) sin un respaldo exitoso | warning |

La segunda alerta es la que convierte esto en un *heartbeat*: aunque el contenedor muera y no reporte nada, el tiempo sigue avanzando y la alerta se dispara.

**Cómo demostrarlo:**
```bash
ls -la backups/                                    # archivos .sql.gz
curl -s localhost:9091/metrics | grep techstore_backup
docker exec techstore-mysql-backup sh /backup/backup.sh   # forzar un respaldo
docker stop techstore-mysql-backup                 # a los 11 min → Cron_RespaldoAtrasado
```

---

### ④ Sintético / blackbox: pruebas desde fuera

**Qué es:** Blackbox Exporter actúa como un **usuario robot**. Cada 15 s hace una petición HTTP a 4 páginas del portal y mide si responden con 2xx y cuánto tardan. No sabe nada del código: es una medición de caja negra.

Páginas sondeadas: `/tienda`, `/login`, `/checkout` y `/api.php?action=status`.

| Alerta | Condición | Duración | Severidad |
| :--- | :--- | :--- | :--- |
| `Sintetico_PaginaCaida` | `probe_success == 0` | 30 s | critical |
| `Sintetico_LatenciaAlta` | `probe_duration_seconds > 2` | 1 min | warning |

**Cómo demostrarlo:**
- Ver en Prometheus: `probe_success{job="blackbox-http"}` y `probe_duration_seconds`.
- Simular una caída:
  ```bash
  ./pausar_portal.sh      # en ~45 s: Sintetico_PaginaCaida (4 alertas, una por página)
  ./iniciar_portal.sh     # la alerta se resuelve sola
  ```

---

### ⑤ Webhook de alertas: Alertmanager → portal

**Qué es:** cuando una alerta se **dispara** o se **resuelve**, Prometheus se la pasa a Alertmanager. Alertmanager la agrupa y hace un **HTTP POST** (webhook) a `http://portal-web/api.php?action=alert_webhook`. Así, el equipo ve las alertas dentro del propio panel administrativo.

**Cómo se implementó:**
- `alertmanager/alertmanager.yml`:
  - receptor `portal-webhook`;
  - `send_resolved: true` y `group_wait: 10s`;
  - autenticación `Authorization: Bearer <token>`. El token se lee de `secrets/webhook_token`, que genera el script de arranque a partir de `ALERT_WEBHOOK_TOKEN` del `.env`.
- `api.php` compara el token con `hash_equals`. Sin token o con un token incorrecto responde **401**.
- Cada alerta se guarda en la tabla `alertas_recibidas` y en la bitácora.
- Página **Admin → Alertas** (`/alertas`, solo para Administrador), que se actualiza cada 15 s.
- Métrica `techstore_alertas_webhook_recibidas_total{estado}`.

**Cómo demostrarlo:** dispara la alerta del tipo ② (los 6 POST) y abre:
- `http://localhost:9093` (Alertmanager), donde aparece `Frontend_ErroresAltos`;
- `http://localhost:8085/alertas`, donde aparece la misma alerta con estado `firing`.

> **Nota:** si se apaga el portal (prueba del tipo ④), el portal no puede recibir el aviso `firing` porque es justamente el destino del webhook. Ese aviso se ve en Alertmanager (:9093), y el portal registra el `resolved` cuando vuelve. Para demostrar el webhook completo conviene usar la alerta del tipo ②.

---

## 5. Guion de demostración (≈ 8 minutos)

1. **Arranque:** ejecutar `./iniciar.sh` (o `INICIAR_PROYECTO.bat`) y esperar a que todos los contenedores estén arriba.
2. **Prometheus → Targets** (`http://localhost:9090/targets`): mostrar los 12 targets **UP**, incluidos `mysqld`, `pushgateway`, `alertmanager` y los 4 de `blackbox-http`.
3. **Grafana → "Monitoreo 5 Tipos"** (`http://localhost:3000/d/monitoreo-5-tipos-g3`): recorrer las 5 filas del dashboard, una por tipo. Las credenciales están en `.env`.
4. **① Endpoint:** ejecutar `curl localhost:9104/metrics | grep mysql_up`.
5. **③ Cron:** mostrar la carpeta `backups/` y las métricas en `http://localhost:9091`.
6. **④ Sintético:** en Prometheus, consultar `probe_duration_seconds`. Después ejecutar `./pausar_portal.sh`, mostrar en Prometheus → Alerts que `Sintetico_PaginaCaida` pasa a *firing*, y ejecutar `./iniciar_portal.sh`.
7. **② POST + ⑤ Webhook:** lanzar los 6 POST de `track_error`. Mostrar la alerta en Alertmanager (:9093) y luego en **Admin → Alertas** del portal: cierra el ciclo completo de detección y notificación.

---

## 6. Seguridad del monitoreo

- **Sin secretos en Git:** todas las contraseñas y el token viven en `.env` y `secrets/`, ambos en `.gitignore`. El hook `.githooks/pre-commit` bloquea cualquier commit que incluya esos archivos o un valor del `.env`.
- **Webhook autenticado:** token Bearer aleatorio de 64 caracteres hexadecimales, comparado en tiempo constante (`hash_equals`).
- **Endpoint público protegido** (`track_error`): solo acepta POST, una lista fija de tipos, textos recortados y un máximo de 30 eventos por minuto por IP. La IP se guarda como hash.
- **Panel de alertas** solo para el rol Administrador.
- **Imágenes con versión fija** (sin `:latest`), para que el despliegue sea reproducible.

---

## 7. Verificación realizada (2026-11-22)

| Prueba | Resultado |
| :--- | :--- |
| `promtool check config` / `check rules` | ✅ válido (39 reglas) |
| `amtool check-config` | ✅ válido |
| Targets en Prometheus | ✅ 12/12 UP |
| ① `mysql_up` | ✅ 1 |
| ② POST `track_error` | ✅ guarda el evento y sube la métrica; un GET se rechaza |
| ③ Respaldo + Pushgateway | ✅ `.sql.gz` generado, `techstore_backup_estado 1` |
| ④ Sondeos sintéticos | ✅ 4/4 páginas OK (~10 ms); al pausar el portal se dispararon las 4 alertas |
| ⑤ Webhook | ✅ 401 sin token o con token incorrecto; alerta real Prometheus → Alertmanager → tabla `alertas_recibidas` |
| Dashboard Grafana | ✅ 23 paneles cargados |
