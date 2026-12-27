set -euo pipefail
umask 077
src=clubunio-erp-stage-253
n=cu-qa-book253
site=sv-sissach-erp-pilot.stage.clubunio.com
bench=/home/frappe/frappe-bench
d=/run/$n
mkdir -m 700 "$d"
cd "$d"
openssl rand -hex 24 > dbpw
chmod 444 dbpw
docker run --name "$n-db" --network none --tmpfs /var/lib/mysql:size=1g -v "$d/dbpw":/run/secrets/pw:ro -e MARIADB_ROOT_PASSWORD_FILE=/run/secrets/pw -e MARIADB_DATABASE=qa -d "$(docker inspect "$src-db-1" --format '{{.Image}}')" --bind-address=127.0.0.1 >/dev/null
docker run --name "$n-redis" --network container:$n-db -d "$(docker inspect "$src-redis-1" --format '{{.Image}}')" redis-server --save '' --bind 127.0.0.1 >/dev/null
docker run --name "$n-web" --network container:$n-db -d --entrypoint sleep --tmpfs "$bench/sites:uid=1000,gid=1000" -e PYTHONPATH=/opt/clubunio/frappe-app -v /opt/$src/package/frappe-app:/opt/clubunio/frappe-app:ro "$(docker inspect "$src-web-1" --format '{{.Image}}')" infinity >/dev/null
docker exec "$n-web" mkdir -p sites/$site/{public,private,logs}
docker exec "$src-web-1" cat sites/apps.txt | docker exec -i "$n-web" sh -c 'cat >sites/apps.txt'
docker exec "$src-web-1" cat sites/$site/site_config.json | python3 -c 'import json,sys;d=json.load(sys.stdin);d.update(db_name="qa",db_user="root",db_password=open("dbpw").read().strip(),db_host="127.0.0.1",mute_emails=1,pause_scheduler=1,redis_cache="redis://127.0.0.1:6379/0",redis_queue="redis://127.0.0.1:6379/1",redis_socketio="redis://127.0.0.1:6379/2");d.pop("flow_server_secret",None);print(json.dumps(d))' | docker exec -i "$n-web" sh -c "cat >sites/$site/site_config.json"
for i in {1..60};do if docker exec "$n-db" sh -c 'MYSQL_PWD="$(cat /run/secrets/pw)" mariadb -h127.0.0.1 qa -e "SELECT 1"' 2>/dev/null;then break;fi;sleep 1;done
db=$(docker exec "$src-web-1" env/bin/python -c 'import glob,json;print(json.load(open(glob.glob("sites/*/site_config.json")[0]))["db_name"])')
[[ "$db" =~ ^_[a-z0-9]+$ ]]
docker exec "$src-db-1" sh -c 'MYSQL_PWD="$(cat /run/secrets/database-password)" mariadb-dump --single-transaction --quick --skip-lock-tables --skip-triggers "$1"' _ "$db" | docker exec -i "$n-db" sh -c 'MYSQL_PWD="$(cat /run/secrets/pw)" mariadb qa'
echo restored
