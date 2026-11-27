# TechStore

Sistema de E-commerce con observabilidad (Prometheus + Grafana + semáforos de endpoints) — Proyecto Final, Introducción a la Telemática, Grupo #3.

**Esta rama (`main`) es la versión principal del equipo**, con el tablero de **semáforos de endpoints**, el **benchmark en vivo**, los dashboards de Grafana y las alertas de Prometheus. Su código está en [`TechStore/TechStore_v1`](TechStore/TechStore_v1).

## Cómo levantarlo (Windows)

1. Abrir Docker Desktop.
2. Ejecutar `TechStore/TechStore_v1/INICIAR_PROYECTO.bat` (guía completa en `LEEME_INSTRUCCIONES.txt`).
3. Accesos: tienda `http://localhost:8085/tienda`, portal `http://localhost:8085/login`, Grafana `http://localhost:3000`, Prometheus `http://localhost:9090`.

Las contraseñas **no** se publican en el repositorio: pídelas al equipo.

## Otras ramas

- **`seguridad-5-monitoreos`**: variante con las contraseñas movidas a un `.env` local generado al iniciar, hook anti-secretos, y 5 mecanismos de monitoreo adicionales (mysqld-exporter, errores del navegador por POST, respaldo con Pushgateway, Blackbox y Alertmanager con webhook). Su documentación está en `TechStore_v1/MONITOREO_5_TIPOS.md` y `CAMBIOS_REQUERIMIENTO_5_MONITOREOS.md` de esa rama.
- La carpeta `TechStore/Helpers/` documenta la variante con `.env` de esa rama.
