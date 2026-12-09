# DEV: Datenbank-Rundlaeufe und Verbindungswiederverwendung

## Stand 30.11.2026

Nur ClubUnio DEV auf dem Pi angepasst. Stage/PROD weder ausgerollt noch
umkonfiguriert; keine Datenauffrischung, Schema-/Datenmigration, Berechtigungs-
oder Rollenveraenderung. Aktive Basis bleibt
`/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1`.
Vorhandene DEV-Fachpakete, Vertreter-Freigaben und private Konfiguration erhalten.

Die Messung lokalisiert den Unterschied vor allem zwischen Pi und VPS-Datenbank:
ein SQL-Rundlauf auf DEV etwa 23-60 ms, auf VPS-nahen Instanzen zuvor etwa
0.1 ms. Der Pi hatte freie CPU und etwa 11 GB verfuegbaren RAM. Mehr RAM beseitigt
diese Netzwerkstrecke nicht. DEV bleibt ausdruecklich auf dem Pi.

## Aenderung

- Separater `DevPostgresConnector`, ohne Vendor-Aenderung. Default aus;
  Opt-in `CLUBUNIO_DEV_DATABASE_REUSE=true` nur in der privaten DEV-Umgebung.
- Exakte Bindung an URL `https://dev.clubunio.ch`, Verbindung `clubunio`,
  Datenbank `clubunio_dev`, Rolle `clubunio_dev_app`, Schema `clubunio`,
  lokalen Port 15432 und vorhandenen privaten Host/hostaddr-Tunnel.
  TLS `verify-full` und CA bleiben Pflicht. Andere Verbindungen verwenden Laravel.
- PDO-Wiederverwendung nur in PHP-FPM, nicht in Artisan/Queue/Import-Aliasen.
  Jeder FPM-Prozess hat seine eigene Verbindung, kein benutzerbezogener Pool.
- Bei jeder Uebernahme offene Transaktion zurueckrollen, dann `DISCARD ALL`.
  Dadurch keine geerbten GUCs, Rollen, Temporaertabellen, Advisory-Locks oder
  vorbereiteten Statements. Fehler beim Reset geben keine unreine Verbindung frei.
- Schema als PostgreSQL-Startup-Option statt separatem `SET search_path`.
  Das spart einen Setup-Rundlauf und bleibt auch nach dem Reset korrekt.
- Native Parameterbindung und vorhandenes `PGSQL_ATTR_DISABLE_PREPARES` bleiben
  unveraendert. Keine SQL-Interpolation und kein neuer Daten-/Berechtigungscache.
- Verbindungsverlust waehrend Checkout: einmal neu beziehen und erneut reinigen;
  erfolgreiche Wiederherstellung ohne Secrets als Warnung protokollieren.
  Keine Wiederholung fachlicher Schreiboperationen durch diesen Connector.

Die vorhandenen frischen Rechtepruefungen, kurzlebigen Read-Kontexte,
Livewire-Mutationspruefungen und tenantbezogenen SQL-Scopes wurden nicht geaendert.

## Abnahme auf dem echten FPM-Pool

Privater Unix-Socket `/run/php/svs-laravel.sock`, kein Diagnose-HTTP-Endpunkt.
`tools/clubunio-dev-database-check.php` kann nur als interner FPM-Aufruf laufen.
HTTP/Mail/Queue/Notifications isoliert; Fachabfragen in READ-ONLY-Transaktion.
Temporaere Testtabellen und Sessioneinstellungen pruefen nur den Verbindungsreset,
keine persistierten Testmitglieder, Belege oder Nachrichten.

Mehr als 30 sequenzielle Requests; vier beobachtete Worker behielten jeweils
ihre eigene PostgreSQL-Backend-PID. Warm meist 30-66 ms einschliesslich Reset,
im abschliessenden Lauf 30-72 ms. Vergleich ohne Wiederverwendung 229-418 ms,
abschliessender Baseline-Request 319 ms. Erster Request eines neuen Workers muss
weiterhin eine neue Verbindung aufbauen (gemessen etwa 234-428 ms).
Dies sind Verbindungszeiten, keine vollstaendigen Browser-Ladezeiten.

Dashboard-Aggregate ergaben in beiden Modi denselben SHA-256; Anzahl fachlicher
SQL-Abfragen unveraendert. Netzwerkzeit pro Fachabfrage bleibt bestehen, deshalb
keine pauschale Beschleunigung saemtlicher Seiten behauptet.

Geprueft: Schema und DB-Rolle, TEMP-/Sessionreset auch zwischen Requests,
Rollback einer absichtlich offen gelassenen Transaktion vor erneutem Checkout,
unveraenderte Bindung eines Werts mit Quotes/Backslash/SQL-Zeichen sowie 403 fuer
nicht vorhandenes Konto und fremden Mandanten. Wiederverbindung bei verlorenem
Checkout und Fehlerweitergabe zusaetzlich mit isolierten Unit-Tests.
Kein echter Tunnel-/Serverausfall oder Datenbankneustart ausgeloest.

Sieben lokale Connector-Tests mit 39 Assertions bestanden; DE/EN-Katalogpruefung
mit 3075 Schluesseln erfolgreich. DEV-Health HTTP 200, Login HTTP 302 zur
bestehenden Anmeldung. CLI-Lesediagnose nach Aktivierung erfolgreich und ohne
persistente CLI-Verbindung. Kein persoenlicher Browser-Login neu durchgefuehrt.

Dedizierter DEV-Pool: `pm.max_children=8`, `pm.max_requests=500`, unveraendert.
Datenbankbudget: max_connections 100, waehrend Abnahme insgesamt 11-15 Sessions.
Keine Anpassung gemeinsamer PostgreSQL-/SSH-/PHP-Dienste. Der bestehende
`clubunio-dev-db-tunnel.service` bleibt aktiv; keine zusaetzlichen SSH-Tunnel.

## Deployment und Migration

1. Immer aktive Pi-Quelle als Basis; neue Klassen, Config und Provider gezielt
   ergaenzen. Aktive Schema-Abbildung `clubora` nach `clubunio` erhalten.
2. Vorher private Sicherung von `bootstrap/providers.php`, Konfigurationscache
   und Provider-Manifest. Bei bereits gecachter Konfiguration muss die neue
   Providerklasse auch in `app.providers` des Caches enthalten sein; nur das
   Bootstrap-Array zu aendern reicht dort nicht. Kein globales `cache:clear`.
3. Config-Key `clubunio-dev-database.enabled` laden. Frischen Release korrekt
   mit der nativen DEV-Konfiguration cachen, nicht mit lokalen Zugangsdaten.
4. `sudo php deploy/set-dev-database-reuse.php` liest nur und liefert einen
   Preflight-Hash. Aktivieren mit `--enable=<hash>` nach erfolgreicher Socket-QA.
   Das Werkzeug sichert private Dateien unter `shared/dev-database-reuse-*`,
   aendert nur diesen Env-/Cache-Schalter atomar unter Erhalt der Dateirechte
   und lehnt zwischenzeitliche Aenderungen ab. Env-Flag fuer Folgereleases erhalten.
5. `sudo -u www-data python3 tools/clubunio-dev-database-fcgi.py baseline live live`
   direkt auf dem Pi ausfuehren. `reuse` testet Opt-in nur fuer den Probe-Request;
   `reuse-dirty` hinterlaesst bewusst Sessionzustand fuer den naechsten Resettest.
   Zum Abschluss normale `live`-Durchlaeufe verwenden.
6. HTTPS-Login/Health und CLI-Lesezugriff pruefen. Kein Versand, keine Jobs
   zum Benchmark dispatchen. SSH direkt von Windows; danach sauber beenden.

Initiale private Sicherung: `shared/dev-database-before-20261130`.
Aktivierung: `shared/dev-database-reuse-20261130-215607-e4a57e`.
Keine SQL-Migration erforderlich; keine Snapshot-Schemas betroffen.

## Rueckweg

Frischen Preflight lesen und `--disable=<hash>` auf dem DEV-Pi ausfuehren.
Neue Requests nutzen sofort die bisherige nicht persistente Laravel-Verbindung;
alte ungenutzte Pool-Verbindungen enden beim normalen Worker-Recycling.
Keine gemeinsamen Dienste neu starten. Fuer vollstaendigen Source-Rueckweg
gesicherte Provider-/Cachedateien nur nach Abgleich spaeterer Releases verwenden;
keinen alten Gesamtkonfigurationscache ueber zwischenzeitliche Fachreleases legen.
Kein Datenrestore, keine Rollen-/Mandantenmigration.

Grundlagen: [PHP-Persistenz und Sitzungsrisiken](https://www.php.net/manual/en/features.persistent-connections.php),
[PostgreSQL 16 DISCARD](https://www.postgresql.org/docs/16/sql-discard.html).
