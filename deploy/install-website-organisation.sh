#!/bin/bash
set -euo pipefail
mode=${1:?}
if [ "$mode" = dev ]; then
  root=/var/www/svs-laravel/current
  runtime=www-data
  php=php
elif [ "$mode" = stage ]; then
  root=/home/runcloud/webapps/ClubUnioStage
  runtime=clubunio-stage
  php=/RunCloud/Packages/php83rc/bin/php
else exit 1; fi
test "$(id -u)" = 0
backup=/root/clubunio-releases/organisation-$mode-$(date +%Y%m%d-%H%M%S)
mkdir -m 700 "$backup"
cd "$root"
files=(app/ClubUnio/Api/ApiDocumentation.php app/ClubUnio/Api/ApiTokenService.php app/ClubUnio/Http/WebsiteApiController.php routes/api.php lang/de.json lang/en.json)
service=app/ClubUnio/Services/WebsiteOrganisationData.php
test ! -e "$service"
test ! -e storage/framework/down
git apply --check /tmp/website-organisation-runtime.patch
for f in "${files[@]}"; do mkdir -p "$backup/$(dirname "$f")"; cp -a "$f" "$backup/$f"; done
if [ "$mode" = stage ]; then getfacl --access app/ClubUnio/Http/WebsiteApiController.php > "$backup/code.acl"; fi
rollback() {
  for f in "${files[@]}"; do cp -a "$backup/$f" "$f"; done
  if [ -e "$service" ]; then rm -- "$service"; fi
  sudo -u "$runtime" "$php" artisan route:cache
  sudo -u "$runtime" "$php" artisan up
}
trap rollback ERR
sudo -u "$runtime" "$php" artisan down
git apply /tmp/website-organisation-runtime.patch
install -m 640 /tmp/WebsiteOrganisationData.php "$service"
if [ "$mode" = stage ]; then setfacl --set-file="$backup/code.acl" "$service"; else
  chown --reference=app/ClubUnio/Http/WebsiteApiController.php "$service"
  chmod --reference=app/ClubUnio/Http/WebsiteApiController.php "$service"
fi
for f in "${files[@]}" "$service"; do if [[ "$f" = *.php ]]; then sudo -u "$runtime" "$php" -l "$f"; fi; done
sudo -u "$runtime" "$php" artisan route:cache
sudo -u "$runtime" "$php" artisan up
trap - ERR
echo "Verified source install; backup=$backup"
