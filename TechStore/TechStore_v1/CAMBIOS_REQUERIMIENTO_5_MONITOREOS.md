# 📝 Registro de cambios: requerimiento de 5 tipos de monitoreo

> Proyecto Final Telemática · Grupo #3 · Fecha: 2026-11-22
> Commit en GitHub: `a056c2e` (rama `main`) · 43 archivos · +2 710 / −232 líneas
> Explicación técnica de cada monitoreo: ver [MONITOREO_5_TIPOS.md](MONITOREO_5_TIPOS.md).

---

## 1. Qué pidió la ingeniera y qué se hizo

**Pedido (rúbrica del curso):** entregable 8, "Monitoreo funcional de un mínimo de **5 componentes tecnológicos** de la solución", y demostrarlo en vivo con sus métricas y estados.

> **Aclaración:** el grupo interpretó además que convenía usar formas distintas de monitorear (POST, endpoint, cron…). Este documento describe esa implementación: **5 mecanismos distintos**, que a la vez vigilan más de 5 componentes (portal, MySQL, respaldo, exporter, Prometheus, Grafana, Alertmanager…). Cubre el requisito de la rúbrica; los "5 mecanismos" no son un requisito literal de ella.

**Respuesta del grupo:** se agregó un tipo de monitoreo de cada clase, todos integrados con Prometheus, Alertmanager y Grafana:

| # | Tipo | Qué se agregó |
| :-: | :--- | :--- |
| 1 | **Endpoint / pull** | `mysqld-exporter`: Prometheus consulta el estado interno de MariaDB |
| 2 | **POST / push** | El navegador envía sus errores a `api.php?action=track_error` |
| 3 | **Cron / heartbeat** | Respaldo `mysqldump` cada 5 min que reporta su resultado al Pushgateway |
| 4 | **Sintético / blackbox** | Blackbox Exporter prueba `/tienda`, `/login`, `/checkout` y `/status` como un usuario |
| 5 | **Webhook** | Alertmanager envía cada alerta por POST al portal → página **Admin → Alertas** |

Antes de montar los monitoreos se hizo una **limpieza de seguridad**. El repositorio es público y tenía contraseñas escritas en el código, y los servicios nuevos necesitaban credenciales y un token: no podían quedar expuestos.

---

## 2. Antes y después

| Aspecto | Antes | Después |
| :--- | :--- | :--- |
| Tipos de monitoreo | 1 (scrape de métricas de negocio) | **5 tipos** |
| Contenedores | 7 | **12** |
| Targets en Prometheus | 5 | **12** (todos UP) |
| Alertas | 31 reglas | **39 reglas** (+8 del grupo `monitoreo_5_tipos`) |
| Notificación de alertas | Solo visibles en Prometheus | Alertmanager → webhook → panel del portal |
| Respaldos de la base | Ninguno | Automático cada 5 min (se conservan 12) |
| Errores del navegador | Invisibles para el servidor | Registrados, medidos y con alerta |
| Dashboards Grafana | 3 | **4** (+ "Monitoreo 5 Tipos", 23 paneles) |
| Contraseñas | Escritas en código, README y `credenciales.txt` | Solo en `.env` local, aleatorias y fuera de Git |
| Hashes de contraseñas | Se enviaban al navegador de cualquier visitante | Ya no se envían; login validado en el servidor |

---

## 3. Cambios de seguridad (Fase A)

### 3.1 Secretos fuera del repositorio
| Archivo | Cambio |
| :--- | :--- |
| `.env.example` | Plantilla con `CAMBIAR_ME` en las 9 claves y las variables nuevas (`PORTAL_*_PASS`, `TIENDA_DEMO_PASS`, `GRAFANA_GRUPO3_PASS`, `ALERT_WEBHOOK_TOKEN`, `DEMO_MODE` y los puertos de los servicios nuevos) |
| `iniciar.sh` | Si no existe `.env`, lo **genera con claves aleatorias** (`openssl rand`) y permisos 600, reinicia los volúmenes viejos, crea `secrets/webhook_token` y activa el hook de Git |
| `generar_env.ps1` (nuevo) | Lo mismo para Windows, en PowerShell |
| `INICIAR_PROYECTO.bat` | Llama a `generar_env.ps1`; ya no muestra contraseñas en pantalla |
| `pausar.sh`, `pausar_portal.sh`, `iniciar_portal.sh` y los `.bat` | Usan `--env-file .env` |
| `docker-compose.yml` (ambos) | Sin contraseñas por defecto: si falta una variable, Docker se detiene con el mensaje "Falta VAR en .env" |
| `TechStore/Helpers/credenciales.txt` | **Eliminado del repositorio** (la copia local se conserva) |
| README, `LEEME_PRIMERO.txt`, `MANUAL_PASO_A_PASO.md`, `RESUMEN_...md`, `setup_computo.php` | Las contraseñas se reemplazaron por "ver `.env`" |

### 3.2 Aplicación
| Archivo | Cambio |
| :--- | :--- |
| `portal/config/db.php` | Los usuarios base y la cuenta demo toman su contraseña del `.env`. Si el `.env` cambia, las claves se vuelven a aplicar solas (mediante una "huella"). El snapshot que recibe el navegador **ya no incluye hashes** |
| `portal/api.php` | Nueva acción `login_tienda`: el login de la tienda se valida en el servidor. La sincronización ya no borra contraseñas de usuarios creados desde el panel |
| `portal/js/session.js` y `portal/js/tienda.js` | Sin hashes escritos en el código; el login de la tienda usa el servidor |
| `portal/login.php` y `portal/t-cuenta.php` | Los botones de acceso rápido solo aparecen con `DEMO_MODE=1` y leen la contraseña del `.env` |
| `portal/adm-usuarios.php` | Se quitó la contraseña sugerida por defecto |
| `exporter/exporter.py` | Ya no muestra contraseñas en su panel HTML |
| `grafana/init/setup_users.py` | Contraseñas de Grafana tomadas del `.env` |

### 3.3 Protección contra futuros errores
| Archivo | Cambio |
| :--- | :--- |
| `.gitignore` | Ignora `.env*` (excepto `.env.example`), `credenciales*.txt`, `secrets/`, `backups/`, `*.sql.gz`, `*.dump`, `*.pem` y `*.key` |
| `.githooks/pre-commit` (nuevo) | **Bloquea cualquier commit** que incluya `.env`, `secrets/`, respaldos, llaves o un valor de contraseña del `.env` local |
| `.gitattributes` | Saltos de línea LF para el hook y el crontab |

---

## 4. Cambios de monitoreo (Fase B)

### 4.1 Archivos nuevos
| Archivo | Para qué |
| :--- | :--- |
| `blackbox/blackbox.yml` | Módulo `http_2xx` para los sondeos sintéticos (tipo 4) |
| `backup/backup.sh` | `mysqldump` → `.sql.gz` → envía las métricas al Pushgateway (tipo 3) |
| `backup/crontab` | Programa el respaldo cada 5 minutos |
| `alertmanager/alertmanager.yml` | Receptor webhook hacia el portal con token Bearer (tipo 5) |
| `portal/adm-alertas.php` | Página **Admin → Alertas**: últimas 50 alertas recibidas, se actualiza cada 15 s |
| `grafana/dashboards/monitoreo_5_tipos.json` | Dashboard con una fila por tipo de monitoreo |
| `MONITOREO_5_TIPOS.md` | Documento explicativo del requerimiento con guion de demo |

### 4.2 Archivos modificados
| Archivo | Cambio |
| :--- | :--- |
| `docker-compose.yml` | 5 servicios nuevos: `blackbox-exporter` (:9115), `pushgateway` (:9091), `mysqld-exporter` (:9104), `alertmanager` (:9093) y `mysql-backup` |
| `prometheus.yml` | Bloque `alerting` hacia Alertmanager y 4 jobs nuevos: `blackbox-http`, `pushgateway`, `mysqld` y `alertmanager` |
| `rules/ecommerce_rules.yml` | Grupo `monitoreo_5_tipos` con 8 alertas (detalle en la sección 4.3) |
| `portal/api.php` | 3 acciones nuevas (sección 4.4) y métricas nuevas de errores del frontend y de alertas recibidas |
| `portal/config/telemetry.php` | Tablas `errores_frontend` y `alertas_recibidas`, y la función `promLabel()` para escapar etiquetas |
| `portal/js/session.js` | Captura de `error` y `unhandledrejection` y envío por `sendBeacon` |
| `portal/js/tienda.js` | Reporta cada checkout fallido |
| `portal/.htaccess` | Deja pasar el encabezado `Authorization`, bloquea `secrets/` y `.env`, y agrega la ruta `/alertas` |
| `portal/admin.php` | Enlace a la página de alertas |
| `README.md` | Sección "Los 5 tipos de monitoreo", servicios y puertos nuevos |

### 4.3 Alertas nuevas
| Alerta | Tipo | Se dispara cuando… |
| :--- | :--- | :--- |
| `MySQL_ExporterSinConexion` | Endpoint | el exporter no puede conectarse a MariaDB (30 s) |
| `MySQL_ConexionesAltas` | Endpoint | se usa más del 80 % de las conexiones permitidas |
| `MySQL_ConsultasLentas` | Endpoint | aparecen consultas lentas |
| `Frontend_ErroresAltos` | POST | hay más de 5 errores del navegador en 15 min |
| `Cron_RespaldoFallido` | Cron | el último respaldo falló |
| `Cron_RespaldoAtrasado` | Cron | pasan más de 11 min sin un respaldo exitoso |
| `Sintetico_PaginaCaida` | Sintético | una página no responde 2xx (30 s) |
| `Sintetico_LatenciaAlta` | Sintético | una página tarda más de 2 s (1 min) |

### 4.4 Endpoints nuevos en `api.php`
| Acción | Método | Protección |
| :--- | :--- | :--- |
| `track_error` | POST | Lista fija de tipos, textos recortados, máximo 30 por minuto por IP |
| `alert_webhook` | POST | Token Bearer comparado con `hash_equals`; responde 401 si el token falta o es incorrecto |
| `alertas_recientes` | GET | Solo con sesión de Administrador |
| `login_tienda` | POST | Valida la contraseña en el servidor |

---

## 5. Correcciones hechas durante las pruebas

1. **El primer respaldo fallaba al arrancar** porque se ejecutaba antes de que MySQL estuviera listo. Ahora el contenedor espera a que la base responda.
2. **La página pública mostraba la huella de credenciales** dentro de la configuración del sitio. Ahora se filtra.
3. **La sincronización de usuarios** dejaba sin contraseña a los usuarios creados desde el panel. Se corrigió.
4. **Los scripts de pausa** fallaban en macOS (bash 3.2) cuando no existía `.env`. Se corrigió.
5. **El `.bat` de Windows** perdía las variables de PowerShell. La generación del `.env` se movió a `generar_env.ps1`.

---

## 6. Verificación (2026-11-22, Docker local)

| Prueba | Resultado |
| :--- | :--- |
| Sintaxis PHP de todo el proyecto | ✅ sin errores |
| `promtool` (config y 39 reglas) y `amtool` | ✅ válidos |
| Targets de Prometheus | ✅ 12/12 UP |
| Los 5 tipos de monitoreo | ✅ todos probados con alertas reales |
| Login con las claves nuevas (portal, tienda, Grafana) | ✅ funciona |
| Login con las claves viejas | ✅ rechazado |
| Contraseñas viejas en el repositorio | ✅ 0 coincidencias |
| `.env`, `secrets/` y `backups/` en Git | ✅ no versionados |

---

## 7. Cómo presentarlo a la ingeniera

### 7.1 Cómo llamarlo correctamente

En observabilidad, lo que pidió la ingeniera se conoce como **mecanismos (o estrategias) de monitoreo**: las distintas formas en que el sistema de monitoreo **obtiene** la información o **avisa** de un problema. El nombre técnico de cada uno es:

| Lo que nosotros decimos | Nombre técnico | Idea clave para explicarlo |
| :--- | :--- | :--- |
| Endpoint | **Monitoreo por *scraping* (modelo pull)** | Prometheus **pregunta** cada 15 s a un endpoint `/metrics` |
| POST | **Monitoreo por *push* / instrumentación del cliente (RUM)** | La aplicación **envía** el dato por su cuenta; el servidor no podría verlo solo |
| Cron | **Monitoreo de tareas programadas (*heartbeat* / *dead man's switch*)** | La alerta salta por **ausencia** de señal: si el latido no llega, algo falló |
| Sintético | **Monitoreo sintético (caja negra)** | Un robot visita las páginas **como un usuario** y mide disponibilidad y latencia |
| Webhook | **Notificación de alertas por webhook** | Cuando una alerta cambia de estado, Alertmanager **llama por HTTP POST** a otro sistema |

> Matiz para no equivocarse: los tipos 1 a 4 son formas de **recolectar** información; el webhook (5) es la forma de **notificar** a las personas. Juntos cubren el ciclo completo: **detectar → evaluar → avisar**.

**Frase sugerida para abrir la presentación:**

> "Ingeniera, implementamos los 5 mecanismos de monitoreo que pidió, uno de cada tipo: **scraping por endpoint** con mysqld-exporter, **push por POST** desde el navegador, **heartbeat de un cron** de respaldos, **monitoreo sintético** con Blackbox y **notificación por webhook** desde Alertmanager hacia nuestro portal. Todos alimentan Prometheus, tienen alertas propias y se ven en un solo dashboard de Grafana. Se lo mostramos funcionando."

### 7.2 Preparación (antes de la clase, unos 5 min)

1. Abrir Docker Desktop y ejecutar `./iniciar.sh` (o `INICIAR_PROYECTO.bat`). Esperar unos 2 minutos.
2. Tener una **terminal abierta en `TechStore/TechStore_v1`**.
3. Dejar abiertas estas pestañas del navegador:
   - Prometheus Targets: `http://localhost:9090/targets`
   - Grafana, dashboard "Monitoreo 5 Tipos": `http://localhost:3000/d/monitoreo-5-tipos-g3` (credenciales en `.env`)
   - Alertmanager: `http://localhost:9093`
   - Portal → Alertas: `http://localhost:8085/alertas`, con sesión de **admin** iniciada (contraseña en `.env`)
4. Revisar que en Targets todo esté **UP (12/12)**.

### 7.3 Guion de la demo (≈ 10 minutos)

El orden importa: el sintético va **al final** porque apaga el portal.

| Paso | Qué decir | Qué hacer / mostrar | Qué se debe ver |
| :-: | :--- | :--- | :--- |
| **0** | La frase de apertura (7.1) | Pestaña **Prometheus Targets** | 12 targets **UP**, entre ellos `mysqld`, `pushgateway`, `alertmanager` y los 4 de `blackbox-http` |
| **1** | "Todo se ve en un dashboard: una fila por cada tipo." | Pestaña **Grafana**, recorrer las 5 filas | Paneles con datos en cada fila |
| **2. Endpoint** | "Prometheus **pregunta** cada 15 s al exporter, que lee el estado interno de MariaDB." | `curl -s localhost:9104/metrics \| grep -E '^mysql_up\|threads_connected'` | `mysql_up 1` y el número de conexiones |
| **3. Cron** | "Cada 5 min un cron hace el respaldo de la base y **empuja** el resultado al Pushgateway. Si deja de reportar 11 min, salta la alerta: es un *heartbeat*." | `ls -la backups/` y luego `curl -s localhost:9091/metrics \| grep techstore_backup` | Archivos `.sql.gz` y `techstore_backup_estado 1` |
| **4. POST** | "El navegador **envía** sus errores por POST; sin esto el servidor nunca se enteraría de que un cliente no pudo pagar. Simulamos 6 checkouts fallidos." | El bucle de abajo ⬇️ | `techstore_errores_frontend_15m` ≥ 6 |
| **5. Webhook** | "Pasaron el umbral de 5 errores, Prometheus disparó la alerta, Alertmanager la agrupó y **nos la envió por webhook** al portal, con token de seguridad." | Esperar ~1 min. Pestaña **Alertmanager** y luego **Portal → Alertas** (refrescar) | `Frontend_ErroresAltos` en ambas, en el portal con estado `firing` |
| **6. Sintético** | "Por último, el robot de Blackbox visita la tienda, el login, el checkout y la API como un cliente. Vamos a **tumbar el portal**." | `./pausar_portal.sh`; esperar ~45 s; Prometheus → **Alerts** | `Sintetico_PaginaCaida` en *firing* para las 4 páginas (también salta `MySQL_ExporterSinConexion`, porque se apagó la base) |
| **7** | "Lo levantamos y las alertas se resuelven solas; el portal registra el *resolved*." | `./iniciar_portal.sh`; esperar ~1 min; volver a iniciar sesión y abrir **Portal → Alertas** | Las alertas aparecen como `resolved` |

**Comando del paso 4 (POST):**
```bash
for i in 1 2 3 4 5 6; do
  curl -s -X POST "localhost:8085/api.php?action=track_error" \
    -H "Content-Type: application/json" \
    -d '{"tipo":"checkout_fallido","pagina":"/checkout","mensaje":"demo para la ingeniera"}'
done
curl -s "localhost:8085/api.php?action=prometheus" | grep techstore_errores_frontend
```

**Frase de cierre sugerida:**

> "Con esto cubrimos los 5 mecanismos: **pull, push, heartbeat, sintético y webhook**. Detectamos problemas por dentro (MySQL), en el cliente (navegador), en tareas de fondo (respaldos) y desde fuera (como un usuario), y el equipo recibe la notificación en el panel. Además, ninguna contraseña ni token está en el repositorio: todo vive en un `.env` local."

### 7.4 Preguntas que podría hacer y cómo responderlas

| Pregunta | Respuesta corta |
| :--- | :--- |
| ¿Cuál es la diferencia entre pull y push? | En **pull**, Prometheus va a buscar las métricas (si el servicio cae, se nota porque no responde). En **push**, el emisor las envía; sirve para quien no puede ser consultado, como un navegador o un proceso que dura segundos. |
| ¿Para qué el Pushgateway? | El cron vive solo unos segundos; Prometheus no alcanzaría a consultarlo. El Pushgateway **guarda** el último resultado para que Prometheus lo lea. |
| ¿Por qué el heartbeat alerta por ausencia? | Si el contenedor del cron muere, no envía nada, ni siquiera "fallé". Por eso medimos **cuánto tiempo pasó desde el último éxito** (> 11 min = alerta). |
| ¿Qué diferencia hay entre el sintético y el endpoint? | El endpoint es **caja blanca** (métricas internas). El sintético es **caja negra**: no sabe nada del código y mide lo que vive el usuario (si la página carga y cuánto tarda). |
| ¿Cualquiera puede mandar alertas falsas al webhook? | No: exige un token Bearer aleatorio guardado fuera del repositorio. Sin token o con uno incorrecto responde **401**. |
| ¿Y si alguien abusa del POST de errores? | Solo acepta tipos permitidos, recorta los textos y limita a **30 eventos por minuto por IP**. |

### 7.5 Si algo falla durante la demo

- **Un target está DOWN:** esperar 1 minuto más tras el arranque; si sigue, `docker ps` y reiniciar con `./iniciar.sh`.
- **La alerta de errores no aparece:** el umbral es **más de 5 errores en 15 min**; ejecutar el bucle otra vez y esperar ~1 min (Prometheus evalúa cada 15 s y Alertmanager agrupa 10 s).
- **El portal pide iniciar sesión después del paso 7:** es normal, el contenedor se recreó; entrar de nuevo con la contraseña del `.env`.
- **Repetir la demo:** las alertas de errores se apagan solas cuando pasan 15 min sin errores nuevos.

---

## 8. Qué debe hacer cada integrante después de `git pull`

1. Abrir Docker Desktop.
2. Ejecutar `./iniciar.sh` (macOS/Linux) o `INICIAR_PROYECTO.bat` (Windows).
3. Se genera **su propio** `TechStore_v1/.env` con claves nuevas. Ahí están todas sus credenciales.
4. ⚠️ La primera vez **se reinician los datos locales de MySQL y Grafana**, porque guardan las claves viejas. Los datos de demo se vuelven a cargar solos.
5. **Nunca** subir el `.env` a Git. El hook pre-commit lo impide, pero conviene no intentarlo.

---

## 9. Pendientes (fuera de este requerimiento)

- Validar la sesión en el servidor para las acciones `sync`, `audit` y `track_event`.
- Migrar el hash de contraseñas de SHA-256 a `password_hash` (bcrypt).
- Quitar la sincronización destructiva de rutas y vehículos.
- Dejar de exponer datos personales de clientes en el snapshot público.
