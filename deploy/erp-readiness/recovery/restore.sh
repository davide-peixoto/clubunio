#!/bin/bash
set -euo pipefail
umask 077
cd /dev/shm/cu-stage-recovery-264
sha256sum -c manifest
restore() {
  local name=qa264-$1 target="$PWD/$1" start=$(date +%s)
  mkdir "$target" "$target/sites"
  tar -xf files.tar -C "$target/sites"
  tar -xf code.tar -C "$target"
  tar -df files.tar -C "$target/sites"
  tar -df code.tar -C "$target"
  openssl rand -hex 32 > "$target/root"
  openssl rand -hex 32 > "$target/pass"
  chmod 444 "$target/root" "$target/pass"
  python3 - "$target" <<'PY'
import sys,json,pathlib
d=pathlib.Path(sys.argv[1])
site,=(d/'sites').glob('*.erp-stage.internal')
f=site/'site_config.json'
cfg=json.loads(f.read_text())
assert str(cfg['clubunio_stage_tenant'])=='264'
cfg.update(db_name='restore264', db_user='restore264',db_password=(d/'pass').read_text().strip(),db_host='127.0.0.1',pause_scheduler=1,mute_emails=1,host_name='http://localhost')
f.write_text(json.dumps(cfg))
f=d/'sites/common_site_config.json'
cfg=json.loads(f.read_text())
cfg.update(db_host='127.0.0.1',redis_cache='redis://127.0.0.1:6379/0',redis_queue='redis://127.0.0.1:6379/1',redis_socketio='redis://127.0.0.1:6379/2',pause_scheduler=1,mute_emails=1)
f.write_text(json.dumps(cfg))
for child in ('logs','locks','private/backups'): (site/child).mkdir(exist_ok=True,parents=True)
PY
  chown -R 1000:1000 "$target/sites"
  docker run --rm -d --network none --name "$name-db" --tmpfs /var/lib/mysql:rw,size=1100m --log-driver=none --memory=1300m -v "$target/root:/run/db-root:ro" -v "$target/pass:/run/db-pass:ro" -e MARIADB_ROOT_PASSWORD_FILE=/run/db-root -e MARIADB_DATABASE=restore264 -e MARIADB_USER=restore264 -e MARIADB_PASSWORD_FILE=/run/db-pass "$(cat db.image)" --bind-address=127.0.0.1 --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci --event-scheduler=OFF --skip-log-bin >/dev/null
  docker run --rm -d --network "container:$name-db" --name "$name-redis" --log-driver=none --memory=190m --tmpfs /data "$(cat redis.image)" redis-server --bind 127.0.0.1 --save '' --appendonly no >/dev/null
  for i in {1..60}; do
    if docker exec "$name-db" sh -c 'MYSQL_PWD=$(cat /run/db-pass) mariadb -h127.0.0.1 -urestore264 restore264 -e "SELECT 1"' >/dev/null 2>&1;then break;fi;sleep 1
  done
  zstdcat backup.sql.zst | docker exec -i "$name-db" sh -ec 'MYSQL_PWD=$(cat /run/db-root) mariadb restore264'
  docker exec "$name-db" sh -ec 'export MYSQL_PWD=$(cat /run/db-root);mariadb-check restore264 --quick | grep -c "OK$";mariadb-dump --single-transaction --quick --skip-lock-tables --hex-blob --routines --events --triggers --skip-comments restore264' > "$target/proof"
  head -1 "$target/proof"
  tail -n +2 "$target/proof" | cmp - <(zstdcat backup.sql.zst)
  docker run --rm -d --network "container:$name-db" --name "$name" --memory=900m --log-driver=none --tmpfs /home/frappe/frappe-bench/logs:uid=1000,gid=1000 --tmpfs /tmp --read-only -v "$target/sites:/home/frappe/frappe-bench/sites" -v "$target/public-app:/opt/clubunio/frappe-app:ro" -e PYTHONPATH=/opt/clubunio/frappe-app -e PYTHONDONTWRITEBYTECODE=1 "$(cat web.image)" sleep 10800 >/dev/null
  docker exec -i "$name" env/bin/python - <<'PY'
import frappe,glob,os,socket
assert [n for _,n in socket.if_nameindex()]==['lo']
os.chdir('sites')
frappe.init(site=glob.glob('*.erp-stage.internal')[0],sites_path='.')
assert frappe.conf.mute_emails and frappe.conf.pause_scheduler
frappe.connect()
assert frappe.db.count('Company')==1
print(frappe.get_installed_apps())
frappe.destroy()
PY
  echo "$name verified seconds $(($(date +%s)-start))"
}
restore booking &
first=$!
restore modules
wait "$first"
