"""One-shot Stage-only backup. Store ciphertext and key on separate hosts."""
from pathlib import Path
import subprocess as sp
import uuid

PI = "admin@svs-pi-server"
VPS = "root@vps.clubunio.com"
DEST = Path(r"C:\SynologyDrive\ClubUnio-Secrets\erpnext")
BUILD = r"""
set -euo pipefail
umask 077
cd "$work"
test "$(stat -fc %T .)" = tmpfs
test "$(wc -l </proc/swaps)" = 1
src=clubunio-erp-stage-$tenant
vol=/var/lib/docker/volumes/${src}_sites/_data
test "$(docker volume inspect -f '{{.Mountpoint}}' "${src}_sites")" = "$vol"
case "$tenant" in
253) site=sv-sissach-erp-pilot.stage.clubunio.com; code=package/frappe-app ;;
264) site=$(basename "$vol"/*.erp-stage.internal); code=public-app ;;
*) exit 1 ;;
esac
db=$(python3 - "$vol/$site/site_config.json" "$tenant" <<'PY'
import sys,json,re
cfg=json.load(open(sys.argv[1]))
assert str(cfg['clubunio_stage_tenant'])==sys.argv[2]
assert re.fullmatch('[a-zA-Z0-9_]+',cfg['db_name'])
print(cfg['db_name'])
PY
)
tar --exclude="$site/logs" --exclude="$site/private/backups" --exclude="$site/locks" -C "$vol" -cf files.tar "$site" apps.txt apps.json assets common_site_config.json
tar -cf code.tar -C /opt/$src "$code"
docker exec "$src-db-1" sh -ec 'export MYSQL_PWD="$(cat /run/secrets/database-password)"; exec mariadb-dump --single-transaction --quick --skip-lock-tables --hex-blob --routines --events --triggers --skip-comments "$1"' sh "$db" | zstd -q > backup.sql.zst
tar -C "$vol" -df files.tar
tar -C /opt/$src -df code.tar
zstd -qt backup.sql.zst
for app in web redis db; do docker inspect -f '{{.Image}}' "$src-$app-1" > "$app.image"; done
sha256sum *.tar backup.sql.zst *.image > manifest
mkdir gpg
tar -cf - files.tar code.tar backup.sql.zst *.image manifest | gpg --homedir "$work/gpg" --batch --pinentry-mode loopback --passphrase-file key --symmetric --cipher-algo AES256 -o archive.gpg
"""


def remote(host, command, data=None):
    return sp.check_output(["ssh", "-o", "BatchMode=yes", host, command], input=data)


def backup(tenant):
    if tenant not in (253, 264) or not DEST.is_dir():
        raise RuntimeError("Wrong Stage target")
    name = f"cu-stage-{tenant}-{uuid.uuid4().hex}"
    work = "/dev/shm/" + name
    key = "/var/lib/cu-stage-" + str(tenant) + "/" + name + ".key"
    out = DEST / (name + ".tar.gpg")
    remote(PI, f"sudo mkdir -m 700 {work}")
    try:
        secret = remote(VPS, f"set -Ce; umask 077; test -d /home/runcloud/webapps/ClubUnioStage; openssl rand -hex 48 > {key}; cat {key}")
        if len(secret.strip()) != 96:
            raise RuntimeError("Missing key")
        remote(PI, f"sudo sh -c 'umask 077; cat > {work}/key'", secret)
        remote(PI, f"sudo env tenant={tenant} work={work} bash -se", BUILD.encode())
        with out.open("xb") as stream:
            sp.run(["ssh", "-o", "BatchMode=yes", PI, "sudo cat " + work + "/archive.gpg"], stdout=stream, check=True)
        verify = f"""sudo bash -c 'set -euo pipefail; cd {work}; mkdir check; cd check
gpg --homedir {work}/gpg --batch --pinentry-mode loopback --passphrase-file ../key --decrypt | tar -xf -
cmp ../manifest manifest
sha256sum -c manifest
zstd -qt backup.sql.zst'"""
        with out.open("rb") as stream:
            sp.run(["ssh", "-o", "BatchMode=yes", PI, verify], stdin=stream, check=True)
        print("Verified Stage", tenant, out.stat().st_size, "bytes")
    finally:
        remote(PI, f"sudo sh -c 'test $(stat -fc %T {work}) = tmpfs && test $(readlink -f {work}) = {work} && rm -rf -- {work}'")


if __name__ == "__main__":
    for number in (253, 264):
        backup(number)
