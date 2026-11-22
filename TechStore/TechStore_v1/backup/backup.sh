#!/bin/sh
set -e

[ -f /etc/backup.env ] && . /etc/backup.env

INICIO=$(date +%s)
BACKUP_KEEP=${BACKUP_KEEP:-12}
PUSHGATEWAY_URL=${PUSHGATEWAY_URL:-http://pushgateway:9091}
DB_HOST=${DB_HOST:-portal-db}
DB_NAME=${DB_NAME:-digyfenix_pulso}
DB_USER=${DB_USER:-pulso_user}

mkdir -p /backups
ARCH="/backups/techstore_$(date +%Y%m%d_%H%M%S).sql.gz"
TMP_SQL="${ARCH}.tmp"

if mysqldump -h "$DB_HOST" -u "$DB_USER" -p"$DB_PASS" --single-transaction --no-tablespaces --skip-ssl "$DB_NAME" > "$TMP_SQL" 2>/dev/null; then
    gzip -c "$TMP_SQL" > "$ARCH"
    rm -f "$TMP_SQL"
    ESTADO=1
    TAM=$(wc -c < "$ARCH" | tr -d ' ')
else
    rm -f "$TMP_SQL" "$ARCH"
    ESTADO=0
    TAM=0
fi

DUR=$(( $(date +%s) - INICIO ))
AHORA=$(date +%s)

# Retención: conserva solo los $BACKUP_KEEP más recientes
ls -1t /backups/techstore_*.sql.gz 2>/dev/null | tail -n +$((BACKUP_KEEP+1)) | xargs -r rm -f 2>/dev/null || true

# Enviar métricas a Pushgateway usando POST siempre
METRICAS="# HELP techstore_backup_estado Estado del ultimo respaldo (1 ok, 0 falla)
# TYPE techstore_backup_estado gauge
techstore_backup_estado $ESTADO
# HELP techstore_backup_tamano_bytes Tamano del archivo de respaldo en bytes
# TYPE techstore_backup_tamano_bytes gauge
techstore_backup_tamano_bytes $TAM
# HELP techstore_backup_duracion_segundos Duracion de la ejecucion del respaldo en segundos
# TYPE techstore_backup_duracion_segundos gauge
techstore_backup_duracion_segundos $DUR
# HELP techstore_backup_ultima_ejecucion_timestamp_seconds Timestamp de la ultima ejecucion del respaldo
# TYPE techstore_backup_ultima_ejecucion_timestamp_seconds gauge
techstore_backup_ultima_ejecucion_timestamp_seconds $AHORA"

if [ "$ESTADO" -eq 1 ]; then
    METRICAS="$METRICAS
# HELP techstore_backup_ultimo_exito_timestamp_seconds Timestamp del ultimo respaldo completado con exito
# TYPE techstore_backup_ultimo_exito_timestamp_seconds gauge
techstore_backup_ultimo_exito_timestamp_seconds $AHORA"
fi

printf '%s\n' "$METRICAS" | curl -s --data-binary @- "$PUSHGATEWAY_URL/metrics/job/mysql_backup/instance/techstore" >/dev/null 2>&1 || true

echo "[backup] estado=$ESTADO tam=$TAM dur=${DUR}s"
