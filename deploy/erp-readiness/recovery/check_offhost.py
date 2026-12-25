"""Read an encrypted Stage archive back into a disposable, networkless DB on the Pi."""
import re
import subprocess as sp
import sys
import uuid
from offhost import DEST, PI, VPS, remote

RESTORE = r"""
set -euo pipefail
umask 077
cd "$work"
test "$(stat -fc %T .)" = tmpfs
test "$(wc -l </proc/swaps)" = 1
mkdir gpg
gpg --homedir "$work/gpg" --batch --pinentry-mode loopback --passphrase-file key --decrypt archive.gpg | tar -xf -
sha256sum -c manifest
img=$(cat db.image)
test "$img" = "$(docker inspect -f '{{.Image}}' clubunio-erp-stage-$tenant-db-1)"
openssl rand -hex 32 > pass
chmod 444 pass
docker run --name "$name" --network none --tmpfs /var/lib/mysql:size=1g -v "$work/pass":/run/secrets/pass:ro -e MARIADB_ROOT_PASSWORD_FILE=/run/secrets/pass -e MARIADB_DATABASE=qa -d "$img" --bind-address=127.0.0.1 >/dev/null
trap 'docker rm -fv "$name" >/dev/null' EXIT
sql() {
 docker exec -i "$name" sh -c 'MYSQL_PWD="$(cat /run/secrets/pass)" mariadb -h127.0.0.1 -N qa'
}
for i in {1..60}; do if echo "select 1" | sql >/dev/null 2>&1; then break; fi; sleep 1; done
zstd -dc backup.sql.zst | sql
docker exec "$name" sh -c 'MYSQL_PWD="$(cat /run/secrets/pass)" mariadb-check -h127.0.0.1 qa' > result
grep -c 'OK$' result
test "$(echo 'select count(*) from `tabCompany`' | sql)" = 1
if [ "$tenant" = 253 ]; then abbr=SVSP; else abbr=FCA; fi
test "$(echo 'select abbr from `tabCompany`' | sql)" = "$abbr"
test "$(echo 'select count(*) from `tabCompany` c join `tabAccount` a on c.stock_received_but_not_billed=a.name where a.disabled=0' | sql)" = 1
echo 'select count(*) from `tabGL Entry`' | sql
echo "PASS recovered $tenant"
"""


def restore(name):
    match = re.fullmatch(r"cu-stage-(253|264)-[a-f0-9]{32}", name)
    if not match:
        raise ValueError("Expected archive name without .tar.gpg")
    tenant = match[1]
    key = f"/var/lib/cu-stage-{tenant}/{name}.key"
    temp = "cu-restore-" + uuid.uuid4().hex
    work = "/dev/shm/" + temp
    remote(PI, f"sudo mkdir -m 700 {work}")
    try:
        remote(PI, f"sudo sh -c 'umask 077; cat > {work}/key'", remote(VPS, "cat " + key))
        with (DEST / (name + ".tar.gpg")).open("rb") as stream:
            sp.run(["ssh", "-o", "BatchMode=yes", PI, f"sudo sh -c 'cat > {work}/archive.gpg'"], stdin=stream, check=True)
        print(remote(PI, f"sudo env tenant={tenant} name={temp} work={work} bash -se", RESTORE.encode()).decode())
    finally:
        remote(PI, f"sudo sh -c 'test $(stat -fc %T {work}) = tmpfs && test $(readlink -f {work}) = {work} && rm -rf -- {work}'")


if __name__ == "__main__":
    restore(sys.argv[1])
