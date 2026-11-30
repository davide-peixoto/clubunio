#!/bin/bash
set -euo pipefail
root=/home/runcloud/webapps/ClubUnioStage
backup=/root/clubunio-releases/website-team-data-20261130
controller=app/ClubUnio/Http/WebsiteApiController.php
service=app/ClubUnio/Services/WebsiteTeamData.php
test "$(id -u)" = 0
test "$(sha256sum "$root/$controller" | cut -d' ' -f1)" = 447f1e7b83123b7598ab18decd12311178d97c1e99c10714833b4b15417f2061
test ! -e "$root/$service"
mkdir "$backup"
chmod 700 "$backup"
cp -a "$root/$controller" "$backup/WebsiteApiController.before.php"
getfacl --access "$root/$controller" > "$backup/code.acl"
php -l /tmp/WebsiteTeamData.php
php -l /tmp/WebsiteApiController.php
install -o root -g root -m 640 /tmp/WebsiteTeamData.php "$root/$service"
setfacl --set-file="$backup/code.acl" "$root/$service"
install -o root -g root -m 640 /tmp/WebsiteApiController.php "$root/$controller.next"
setfacl --set-file="$backup/code.acl" "$root/$controller.next"
mv "$root/$controller.next" "$root/$controller"
sudo -u clubunio-stage php -l "$root/$controller"
sudo -u clubunio-stage php -l "$root/$service"
echo 'Two reviewed Stage files deployed; original controller and ACL backed up.'
