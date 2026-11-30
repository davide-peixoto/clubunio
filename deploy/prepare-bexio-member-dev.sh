#!/usr/bin/env bash
set -euo pipefail
umask 027
test "$(hostname -s)" = svs-pi-server
base=/var/www/svs-laravel
old=$(readlink -f "$base/current")
next="$base/releases/20261128-clubunio-bexio-members-v1"
[[ "$old" == "$base/releases/"* ]]
test ! -e "$next"
test ! -e "$base/shared/bexio-member-dev-20261128"
sudo install -d -o admin -g www-data -m 2750 "$next"
cp -a "$old/." "$next/"
install -d -m 2750 "$base/shared/bexio-member-dev-20261128"
tar --no-same-owner --no-same-permissions -xzf "$base/shared/bexio-member-dev-20261128.tar.gz" -C "$base/shared/bexio-member-dev-20261128"
php "$base/shared/prepare-bexio-member-dev.php"
cmp --silent "$next/.env" "$old/.env"
cmp --silent "$next/composer.lock" "$old/composer.lock"
test "$(readlink -f "$next/storage")" = "$base/shared/storage"
sudo chgrp -R www-data "$next/app" "$next/config" "$next/database" "$next/resources" "$next/lang" "$next/routes" "$next/bootstrap/cache"
cd "$next"
sudo -u www-data php deploy/verify-pi-dev-vps-database.php
sudo -u www-data php artisan view:cache
printf '%s\n' 'Inactive DEV release prepared; current unchanged.'
