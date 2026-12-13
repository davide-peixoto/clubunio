# Isolierter Website-Embed-Pilot für ClubUnio DEV

Auf dem Pi bedient eine auf `dev.clubunio.ch` beschränkte Nginx-Location
`/api/v1/website-embeds/`. Sie ruft einen separaten Frontcontroller mit dem
regulären ClubUnio-Website-Controller, seinen Modellen und den Blade-Ansichten
auf. Sein PostgreSQL-Konto kann nur in der separaten synthetischen Datenbank
lesen. Nginx behält die bestehenden Zugriffsgrenzen und Frame-Header für die
übrigen DEV-Pfade bei. Die Quellen, Cachepfade und Datenbankverbindungen
des Pilots liegen getrennt von der aktiven ClubUnio-Auslieferung.

## Frische Einrichtung

Das Paket erwartet den Pi `svs-pi-server`, den vorhandenen DEV-Nginx-Host,
den PHP-8.3-FPM-Socket, die PHP-Abhängigkeiten der DEV-Auslieferung und das
in `install-pi.sh` nach Digest festgelegte PostgreSQL-Image. Aus dem
geprüften Repository-Stand werden zwei TAR-Dateien gebaut. Das Quellarchiv
enthält `app`, `lang`, `resources/views/clubunio/website-embed` und
`routes/clubunio-website-embeds.php`. Das Pilotarchiv enthält
`deploy/website-embed-dev-pilot`. Der Installer erhält beide lokalen Pfade
auf dem Pi und prüft freie Pilotpfade, den Port und den Nginx-Stand.

```bash
sudo bash deploy/website-embed-dev-pilot/install-pi.sh /path/to/source.tar /path/to/pilot.tar
```

Der PostgreSQL-Container ist nur auf Loopback erreichbar. Zugangsdaten
werden ausserhalb der bedienten Dateien unter `/etc/clubunio-website-pilot`
mit eingeschränkten Rechten erzeugt. Der Pilot bindet den geprüften
`vendor`-Pfad der bisherigen DEV-Auslieferung fest. Ein eigener Composer-
Loader nimmt Applikationsklassen aus dem Pilotarchiv. Das ursprüngliche
Nginx-Serverfragment liegt als `svs-laravel.nginx.before` im privaten
Pilotverzeichnis. Nach Änderungen dort den Nginx-Stand vor einem Reload
erneut prüfen.

## Rückweg

Aus `/etc/nginx/sites-available/svs-laravel` ausschliesslich die Zeile
`include /var/www/clubunio-website-pilot/deploy/website-embed-dev-pilot/endpoint.nginx;`
entfernen. Neuere Änderungen am DEV-Serverfragment dabei erhalten. Mit
`sudo nginx -t` und `sudo systemctl reload nginx` den Stand aktivieren.
Öffentlich `/up` sowie die Rücknahme der synthetischen Widget-URL prüfen.
Danach kann `clubunio-website-pilot-db` gestoppt werden. Ein Neustart des
Pilot-Containers behält das dedizierte Datenbank-Volume.
