# TechStore

Sistema integral de E-commerce y plataforma de observabilidad con Prometheus y Grafana (Grupo #3 - Curso de Introducción a la Telemática), enfocado en la supervisión operativa del ciclo de vida de pedidos en tiempo real.

Para consultar la arquitectura del sistema, credenciales, endpoints de métricas y la guía completa de despliegue, consulta la [documentación principal en TechStore/TechStore_v1/README.md](TechStore/TechStore_v1/README.md).

El requerimiento de **5 tipos de monitoreo** (endpoint, POST, cron, sintético y webhook) está explicado en [TechStore/TechStore_v1/MONITOREO_5_TIPOS.md](TechStore/TechStore_v1/MONITOREO_5_TIPOS.md).

> **Nota de seguridad:** Las credenciales y secretos no se almacenan en el repositorio. Al ejecutar `./iniciar.sh` (o `INICIAR_PROYECTO.bat`) por primera vez se genera localmente `TechStore/TechStore_v1/.env` con contraseñas seguras y aleatorias.
