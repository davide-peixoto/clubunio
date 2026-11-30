#!/usr/bin/env bash
set -euo pipefail
umask 027
test "$(hostname -s)" = svs-pi-server
base=/var/www/svs-laravel
old="$base/releases/20261126-clubunio-alignment-v1"
next="$base/releases/20261128-clubunio-bexio-members-v1"
test "$(readlink -f "$base/current")" = "$old"
cd "$next"
sudo -u www-data php deploy/verify-pi-dev-vps-database.php
sudo -u www-data php "$base/shared/check-dev-bexio-member-invoices.php" "$next"
sudo -u www-data php artisan view:cache
sudo -u www-data php artisan route:cache
rollback() {
    if test "$(readlink -f "$base/current")" = "$next"; then
        sudo ln -s "$old" "$base/bexio-member-rollback"
        sudo mv -Tf "$base/bexio-member-rollback" "$base/current"
        sudo systemctl reload php8.3-fpm
    fi
}
trap rollback ERR
test "$(readlink -f "$base/current")" = "$old"
sudo ln -s "$next" "$base/bexio-member-next"
sudo mv -Tf "$base/bexio-member-next" "$base/current"
sudo systemctl reload php8.3-fpm
test "$(curl --max-time 30 --silent --output /dev/null --write-out '%{http_code}' https://dev.clubunio.ch/up)" = 200
test "$(curl --max-time 30 --silent --output /dev/null --write-out '%{http_code}' https://dev.clubunio.ch/login)" = 302
trap - ERR
printf '%s\n' 'DEV release activated; health and protected login verified.'
