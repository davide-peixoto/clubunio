set -euo pipefail
umask 077
src=clubunio-erp-stage-253
n=cu-qa-book253
site=sv-sissach-erp-pilot.stage.clubunio.com
bench=/home/frappe/frappe-bench
d=/run/$n
for kind in web redis db; do
  docker rm -fv "$n-$kind"
done
rm -f "$d/dbpw"
rmdir "$d"
