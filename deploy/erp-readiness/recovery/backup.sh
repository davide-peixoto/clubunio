#!/bin/bash
# Run as root on Stage Pi. Scratch backup and two transient private restores.
set -euo pipefail
umask 077
cd /opt/clubunio-erp-stage-264
source_prefix=clubunio-erp-stage-264
work=/dev/shm/cu-stage-recovery-264
test "$(stat -fc %T /dev/shm)" = tmpfs
test "$(cat /proc/swaps | wc -l)" = 1
mkdir "$work"
cd "$work"
vol=$(docker volume inspect -f '{{.Mountpoint}}' "${source_prefix}_sites")
test "$vol" = /var/lib/docker/volumes/clubunio-erp-stage-264_sites/_data
site=$(basename "$vol"/*.erp-stage.internal)
db=$(python3 - "$vol/$site/site_config.json" <<'PY'
import sys,json,re
cfg=json.load(open(sys.argv[1]))
assert str(cfg['clubunio_stage_tenant'])=='264'
assert re.fullmatch('[a-zA-Z0-9_]+',cfg['db_name'])
print(cfg['db_name'])
PY
)
start=$(date +%s)
tar --exclude="$site/logs" --exclude="$site/private/backups" --exclude="$site/locks" -C "$vol" -cf files.tar "$site" apps.txt apps.json assets common_site_config.json
tar -cf code.tar -C /opt/clubunio-erp-stage-264 public-app
docker exec "$source_prefix-db-1" sh -ec 'export MYSQL_PWD="$(cat /run/secrets/database-password)"; exec mariadb-dump --single-transaction --quick --skip-lock-tables --hex-blob --routines --events --triggers --skip-comments "$1"' sh "$db" | zstd -q > backup.sql.zst
tar -C "$vol" -df files.tar
sha256sum *.tar backup.sql.zst > manifest
for app in web redis db; do docker inspect -f '{{.Image}}' "$source_prefix-$app-1" > "$app.image"; done
echo "backup seconds $(($(date +%s)-start))"
wc -c files.tar code.tar backup.sql.zst
