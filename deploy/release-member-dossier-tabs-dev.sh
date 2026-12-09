#!/usr/bin/env bash
set -euo pipefail
umask 077
[[ "${1:-}" == dev && "$EUID" == 0 ]]
root=/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1
candidate=/home/admin/member-dossier-tabs-20261202
test "$(readlink -f /var/www/svs-laravel/current)" = "$root"
test ! -e "$root/storage/framework/down"
exec 9>/var/lock/clubunio-dossier-tabs-dev.lock
flock -n 9
backup="/root/member-dossier-tabs-dev-20261202-$(date +%s)"
mkdir "$backup"
paths=(public/css/svs.css app/ClubUnio/Resources/MemberResource/Pages/ViewMember.php app/Providers/Filament/ClubUnioPanelProvider.php)
before=(7591f15a959ddd326d095a1e1db21f38b724a6d9b9fd3eb18115717ab0c390bc 75e8ab494228a11fbefc71db9b574257df767d411b2988d11b8034920ffe6fe9 18c873a69799f5cd2ab4c81f6c1e0e446569cbc0a3246abcab2d1a7f58804480)
after=(96e002a5aa30f1641400adef48f33ce8a3277a2cf9bd8ca16012c486c34642c2 5a877a4dc4d5c16995084540981d543a641de19f17fef3aaf16db8e72edead1e e6d0f5f43b10196102767c72515d1a71de8047570a35b24f1902a44136d8102e)
cd "$root"
pins() { sha256sum .env bootstrap/cache/config.php composer.lock; }
pins > "$backup/pins.before"
for i in "${!paths[@]}"; do
    path="${paths[$i]}"
    test "$(sha256sum "$path" | cut -d' ' -f1)" = "${before[$i]}"
    test "$(sha256sum "$candidate/$(basename "$path")" | cut -d' ' -f1)" = "${after[$i]}"
    mkdir -p "$backup/$(dirname "$path")"
    cp -p "$path" "$backup/$path"
    if [[ "$path" == *.php ]]; then php -l "$candidate/$(basename "$path")"; fi
done
installed=()
rollback() {
    status=$?
    if [[ "$status" != 0 ]]; then
        for i in "${installed[@]}"; do
            path="${paths[$i]}"
            if [[ "$(sha256sum "$path" | cut -d' ' -f1)" = "${after[$i]}" ]]; then
                cp -p "$backup/$path" "$path"
            fi
        done
    fi
    exit "$status"
}
trap rollback EXIT
for i in "${!paths[@]}"; do
    path="${paths[$i]}"
    test "$(sha256sum "$path" | cut -d' ' -f1)" = "${before[$i]}"
    install -o www-data -g www-data -m 0644 "$candidate/$(basename "$path")" "$path.dossier-next"
    mv -T "$path.dossier-next" "$path"
    installed+=("$i")
done
pins > "$backup/pins.after"
cmp "$backup/pins.before" "$backup/pins.after"
sha256sum "${paths[@]}" | tee "$backup/installed.sha256"
printf 'DEV-only dossier tabs installed; backup=%s; no cache/pool/config/DB changes\n' "$backup"
