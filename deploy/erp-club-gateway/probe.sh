set -euo pipefail
cd /root/clubunio-releases/erp-web-20261226
db=clubunio_erp_qa_$(openssl rand -hex 5)
pg(){ runuser -u postgres -- "$@"; }
pg createdb "$db"
trap 'pg dropdb "$db"' EXIT
pg pg_dump -s -n clubunio clubunio_prod | pg psql -Xq -v ON_ERROR_STOP=1 "$db" >/dev/null
{ sed "s/clubunio_prod'/$db'/; /^COMMIT;/d" session.sql; cat session-acl.sql; echo COMMIT\;; } | pg psql -Xq -v ON_ERROR_STOP=1 "$db"
pg psql -Xq -v ON_ERROR_STOP=1 "$db" <test.sql
echo passed
