#!/usr/bin/env bash
set -euo pipefail
umask 077
test "$(hostname -f)" = vps.clubunio.com
test "$(id -u)" = 0
key=/root/clubunio-backups/master.key
test -s "$key"
test ! -L "$key"
backup=/root/clubunio-releases/bexio-member-dev-20261128
test ! -e "$backup"
install -d -m 700 "$backup"
sudo -u postgres psql -X -At -v ON_ERROR_STOP=1 -d clubunio_dev -c "SELECT current_database()='clubunio_dev' AND current_user='postgres'" | grep -qx t
sudo -u postgres pg_dump -Fc --lock-wait-timeout=10s clubunio_dev |
  openssl enc -aes-256-cbc -salt -pbkdf2 -iter 200000 -pass "file:$key" -out "$backup/clubunio_dev.dump.enc"
openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass "file:$key" -in "$backup/clubunio_dev.dump.enc" |
  pg_restore --file=/dev/null
sha256sum "$backup/clubunio_dev.dump.enc" > "$backup/backup.sha256"
sudo -u postgres psql -X -At -d clubunio_dev -v ON_ERROR_STOP=1 -c "SELECT migration FROM clubunio.migrations ORDER BY migration" > "$backup/migrations-before.txt"
printf '%s\n' 'Encrypted DEV backup and complete dump decode verified.'
