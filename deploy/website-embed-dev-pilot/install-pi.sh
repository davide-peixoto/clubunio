#!/usr/bin/env bash
set -Eeuo pipefail
umask 027

[[ $(hostname -s) == svs-pi-server && $EUID == 0 && $# == 2 ]]
source_archive=$(realpath "$1")
pilot_archive=$(realpath "$2")
base=/var/www/clubunio-website-pilot
secrets=/etc/clubunio-website-pilot
vhost=/etc/nginx/sites-available/svs-laravel
container=clubunio-website-pilot-db
database=clubunio_website_pilot
image=postgres@sha256:57c72fd2a128e416c7fcc499958864df5301e940bca0a56f58fddf30ffc07777
vendor=$(readlink -f /var/www/svs-laravel/current)/vendor

test -f "$vendor/autoload.php"
test ! -e "$base"
test ! -e "$secrets"
test -z "$(docker ps -aq --filter "name=^/${container}$")"
test -z "$(docker volume ls -q --filter "name=^${container}$")"
test -z "$(ss -lnt '( sport = :15492 )' | tail -n +2)"
test "$(grep -Fc '    root /var/www/svs-laravel/current/public;' "$vhost")" -eq 1
nginx -t

install -d -m 0750 -o root -g www-data "$base" "$secrets"
tar --no-same-owner -xf "$source_archive" -C "$base"
tar --no-same-owner -xf "$pilot_archive" -C "$base"
chgrp -R www-data "$base"
chmod -R g+rX "$base"
ln -s "$vendor" "$base/vendor"
install -d -m 0770 -o root -g www-data "$base/bootstrap/cache" "$base/storage/framework/views" \
    "$base/storage/logs" "$base/storage/framework/cache/data"
pilot="$base/deploy/website-embed-dev-pilot"

openssl rand -hex 32 > "$secrets/postgres-password"
postgres_group=$(docker run --rm --pull never --network none --entrypoint id "$image" -g postgres)
chown "root:$postgres_group" "$secrets/postgres-password"
chmod 0640 "$secrets/postgres-password"
reader_password=$(openssl rand -hex 32)
app_key=$(openssl rand -base64 32)
printf '{"app_key":"base64:%s","reader_password":"%s"}\n' "$app_key" "$reader_password" > "$secrets/runtime.json"
chown root:www-data "$secrets/runtime.json"
chmod 0640 "$secrets/runtime.json"

docker run -d --pull never --name "$container" --restart unless-stopped --memory 256m \
    -p 127.0.0.1:15492:5432 --mount "type=volume,src=$container,dst=/var/lib/postgresql/data" \
    --mount "type=bind,src=$secrets/postgres-password,dst=/run/secrets/postgres-password,readonly" \
    -e POSTGRES_DB="$database" -e POSTGRES_PASSWORD_FILE=/run/secrets/postgres-password "$image" >/dev/null
for attempt in {1..45}; do
    if docker exec "$container" pg_isready -h 127.0.0.1 -U postgres -d "$database" >/dev/null 2>&1; then
        break
    fi
    sleep 1
done
docker exec "$container" pg_isready -h 127.0.0.1 -U postgres -d "$database" >/dev/null

mapfile -t encrypted < <(printf '%s' "$app_key" | php -r '
    require $argv[1];
    $key = base64_decode(stream_get_contents(STDIN), true);
    $encrypter = new Illuminate\Encryption\Encrypter($key, "AES-256-CBC");
    foreach (["2", "7"] as $value) { echo $encrypter->encryptString($value), PHP_EOL; }
' "$base/vendor/autoload.php")
test "${#encrypted[@]}" -eq 2
{
    printf "CREATE ROLE clubunio_website_reader LOGIN PASSWORD '%s';\n" "$reader_password"
    printf "ALTER ROLE clubunio_website_reader SET default_transaction_read_only = on;\n"
    printf "\\set season_setting %s\n\\set period_setting %s\n" "${encrypted[0]}" "${encrypted[1]}"
    cat "$pilot/schema.sql"
} | docker exec -i "$container" psql -q -X -v ON_ERROR_STOP=1 -U postgres -d "$database"
unset reader_password app_key encrypted

backup="$secrets/svs-laravel.nginx.before"
cp --preserve=mode,ownership "$vhost" "$backup"
candidate=$(mktemp /etc/nginx/sites-available/.clubunio-website-pilot.XXXXXXXX)
trap 'if [[ -n ${candidate:-} && -f $candidate ]]; then rm -- "$candidate"; fi' EXIT
sed '/^    root \/var\/www\/svs-laravel\/current\/public;$/a\    include /var/www/clubunio-website-pilot/deploy/website-embed-dev-pilot/endpoint.nginx;' "$vhost" > "$candidate"
chmod --reference="$vhost" "$candidate"
cmp -s "$vhost" "$backup"
mv -T "$candidate" "$vhost"
if ! nginx -t || ! systemctl reload nginx; then
    cp --preserve=mode,ownership "$backup" "$vhost"
    nginx -t
    systemctl reload nginx
    exit 1
fi

test_url=/api/v1/website-embeds/431ece0f0691463a91485691cd2e2735/de
for attempt in {1..8}; do
    if body=$(curl --fail --silent --max-time 5 -H 'Host: dev.clubunio.ch' "http://127.0.0.1:8092$test_url") \
        && [[ $body == *'FC Musterstadt'* ]]; then
        echo 'DEV website embed pilot ready.'
        exit 0
    fi
    sleep 1
done
cp --preserve=mode,ownership "$backup" "$vhost"
nginx -t
systemctl reload nginx
exit 1
