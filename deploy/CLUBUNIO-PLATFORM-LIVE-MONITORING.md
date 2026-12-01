# Plattform: Infrastruktur-Livemonitoring und Owner-Alarme

Stand 01.12.2026. Implementierung und isolierte lokale Prüfung. Installation,
Instanzkonfiguration, Linux-/Providerprüfung und Timerfreigabe erfolgen getrennt
im Root-Release; diese Dokumentation behauptet keine bereits laufenden Sammler.
Keine Fakturierung, Zahlung oder Mahnläufe und kein E-Mail-Versand.

## Messungen

`PlatformTelemetryCollector` liest unter Linux ausschliesslich feste lokale
Quellen, ohne Shellbefehle oder vom Benutzer bestimmte Pfade:

- CPU-Prozent: Differenz zweier `/proc/stat`-Zähler mit 120 ms Abstand. Idle und
  I/O-Wartezeit zählen als idle; Guestzeit ist nicht doppelt enthalten.
- Load 1 Minute und logische CPU-Kerne sind getrennte Werte, keine CPU-Prozent.
- RAM: `(MemTotal - MemAvailable) / MemTotal` aus `/proc/meminfo`.
- Datenträgerbelegung: PHP `disk_total_space`/`disk_free_space` am festen
  Anwendungspfad. Host-Laufzeit: `/proc/uptime`, ausdrücklich keine Website-Uptime.
- FPM: nur ein operatorseitig konfigurierter lokaler JSON-Statusendpunkt auf
  `http://127.0.0.1[:port]/<festem-pfad>?json`, ohne Redirects. Erreichbarkeit,
  aktive Prozesse und Listen-Queue. Ohne Konfiguration bleiben Werte unbekannt.
- DB: tatsächlicher `SELECT 1`, Dauer per monotonic clock und Verbindungszahl
  der aktuellen Datenbank aus `pg_stat_activity`.
- Warteschlangen: Anzahl `support_jobs` und `pending`-Einträge der mobilen
  Push-Outbox. Keine Payloads, Mitgliederdaten oder Tokens werden gelesen.

Nicht verfügbare Quellen werden als `null`/`unknown` gespeichert, niemals als
gesunde Null oder erfundene CPU-Werte. Datenbankausfall kann naturgemäss keine
Probe in dieselbe ausgefallene Datenbank schreiben; ein ausbleibender lokaler
Sammler wird nach Wiedererreichbarkeit als fehlend erkannt. Die unabhängige
öffentliche Prüfung puffert ihre Beobachtungen auf dem VPS.

## Unabhängige öffentliche HTTPS-Prüfung

`deploy/platform-monitor-external.php` läuft ohne Laravel auf einem anderen
Rechner, vorgesehen ist der bestehende VPS gegenüber dem DEV-Pi. Der Sammler
hat eine feste Target-/Ingest-Allowlist je `dev-public`, `stage-public` und
`prod-public`; kein Request kann URLs verändern. In diesem Release nur DEV
konfigurieren. Prüft HTTPS-Zertifikat/Hostname, erwartet HTTP 200 von `/health`,
folgt keinen Redirects, löst nur öffentliche A-/AAAA-Adressen auf und pinnt die
geprüfte IP für den tatsächlichen cURL-Aufruf. DNS- oder TLS-Ausfall zählt als
fehlgeschlagene öffentliche Probe, die Antwortzeit bleibt dann unbekannt.

Private JSON-Konfiguration, Modus 0600, beispielsweise ausserhalb des Repos:

```json
{
  "collector": "dev-public",
  "secret": "<privates-zufaelliges-geheimnis-mindestens-32-bytes>",
  "spool_dir": "/var/lib/clubunio-monitor-dev"
}
```

Spoolverzeichnis Modus 0700, gleicher dedizierter OS-Benutzer. Proben werden vor
Zustellung privat gespeichert; ein nicht erreichbarer Ingest verliert dadurch
keine Ausfallproben. Ein nichtblockierender Dateilock verhindert Parallelstarts.
Maximal 30 gespeicherte Proben je Aufruf nachliefern, maximal sieben Tage
aufbewahren, keine Zugangsdaten oder Antwortinhalte auf stdout. Bei Nachlieferung
ist die Signatur frisch, die ursprüngliche Beobachtungszeit bleibt erhalten.
Abgelaufene oder nicht mehr zulässige Proben werden nicht als aktuelle Messung
ausgegeben. Das Skript selbst öffnet keine Bank-/Mail-/Fachdatenzugänge.

Signierter Ingest: `POST /api/platform-monitoring/ingest`, API-Stack ausserhalb
des normalen `/v1`-Tokenbereichs. Nur zentrale Hosts, HTTPS, Body maximal 8192
Bytes. Header `X-ClubUnio-Collector`, `X-ClubUnio-Timestamp` und
`X-ClubUnio-Signature`. Signatur `HMAC-SHA256(timestamp + "\n" + rawbody, secret)`.
Signaturzeit höchstens 120 Sekunden abweichend; Beobachtung maximal sieben Tage
alt beziehungsweise 30 Sekunden in der Zukunft. Proben-ID UUID ist eindeutig;
Wiederholung gleicher Daten ist idempotent, abweichender Inhalt derselben ID
wird mit Konflikt abgewiesen. Externe Sammler dürfen ausschliesslich
`https_available` und `https_latency_ms` melden und keine lokalen Metriken.

## Zeitreihen, Abdeckung und Alarme

Proben werden 30 Tage aufbewahrt, Incident-/Bestätigungsjournal bleibt erhalten.
Owner-JSON erlaubt 1/6/24/48 Stunden und begrenzt die Zeitreihengrösse auf etwa
240 Zeitfenster je Metrik/Sammler. `resolution_seconds` und `aggregation` stehen
an jeder Reihe: Maximalwert bei Ressourcen-/Latenzproben, Minimalwert bei
Erreichbarkeit. Dadurch verschwinden kurze Spitzen oder Ausfälle nicht hinter
einer Mittelung; aktuelle Karten bleiben letzte echte Einzelproben.
Öffentliche Verfügbarkeit ist der Anteil erfolgreicher *beobachteter* Zeitfenster.
Zusätzlich werden erwartete, beobachtete und fehlgeschlagene Fenster sowie
Messabdeckung ausgewiesen. Ohne Probe bleibt der Verfügbarkeitswert `null`;
fehlende Zeitfenster gelten weder als Erfolg noch als gemessener Ausfall.
Host-Laufzeit und beobachteter Website-Erfolgsanteil sind getrennt beschriftet.

Schwellen liegen in `config/clubunio-monitoring.php`: CPU/RAM/Disk 90 %, DB-Probe
500 ms, Supportqueue 100, Pushqueue 500, FPM-Listenqueue 5. Verbindungsproben
schlagen bei Wert 0 fehl. Drei aufeinanderfolgende schlechte Proben öffnen genau
einen Incident, zwei gesunde Proben erzeugen genau eine Entwarnung. Veraltete
historische Proben verändern neuere aktuelle Zustände nicht. Nach mehr als
180 Sekunden ohne Sammlerdaten wird separat `source_stale` gemeldet. Ein neu
registrierter, noch nie gesehener Sammler erhält zunächst 180 Sekunden Schonzeit.
Das ist ein Sammleralarm und wird nicht in Website-Ausfälle umgerechnet.

Persistente Benachrichtigungen `opened`/`resolved` bilden den Owner-Eingang.
Bestätigung erfordert aktuelle persönliche Plattformrechte, POST/CSRF und
protokolliert den Bearbeiter. Kein E-Mail-Kanal wird automatisch aktiviert;
damit gibt es keinen Versand an ungeprüfte Empfänger.

## Owner-API und React-Vertrag

- `GET /platform/monitoring`: lokalisierte Ansicht mit vollständigem HTML-Fallback.
- `GET /platform/monitoring/data?environment=dev&hours=24`: authentifiziertes JSON,
  private/no-store, maximal 60 Aufrufe pro Minute.
- `POST /platform/monitoring/alerts/{id}/ack`: persönliche Bestätigung.

Viewwurzel `data-platform-monitoring`, `data-props` mit `snapshot`, vollständigen
DE/EN-`labels`, `endpoints.data`, `endpoints.ack` (Platzhalter `{id}`), CSRF-Token
und `poll_seconds: 30`. Snapshot enthält `as_of`, `environment`, `window_hours`,
`latest`, `series`, `availability`, `alerts`, `thresholds` und metadatenarme
`sources`. Keine Sammlergeheimnisse, Hosts, Pfade oder Providerantworten im JSON.
Root-React übernimmt Diagramme und Polling; HTML bleibt ohne JavaScript nutzbar.

## DEV-Konfiguration und Timervertrag

Standard ist deaktiviert. Nur DEV nach geprüfter Migration aktivieren:

```text
CLUBUNIO_MONITORING_ENABLED=true
CLUBUNIO_MONITORING_ENVIRONMENT=dev
CLUBUNIO_MONITORING_LOCAL_SOURCE=dev-local
CLUBUNIO_MONITORING_DATABASE=clubunio_dev
CLUBUNIO_MONITORING_DEV_EXTERNAL_ENABLED=true
CLUBUNIO_MONITORING_DEV_EXTERNAL_SECRET=<privates-geheimnis>
CLUBUNIO_MONITORING_FPM_STATUS_URL=http://127.0.0.1/<freigegebener-statuspfad>?json
```

Bestehende FPM-Konfiguration nicht pauschal umstellen. Nur falls ein passender
Statuspfad bereits existiert beziehungsweise separat begrenzt eingerichtet
wurde, den lokalen Endpunkt aktivieren. Kein öffentliches `full`-Statuslisting.
Die genaue Secret-/Env-Ablage bleibt ausserhalb des Repositorys.

Laravel entdeckt `CollectPlatformMonitoring` über das vorhandene Commands-
Verzeichnis. Root lädt `routes/clubunio-platform-monitoring.php` im Webstack und
`routes/clubunio-platform-monitoring-ingest.php` im APIstack. Keine globale
Scheduler-/Queuefreigabe notwendig; dedizierte systemd-Oneshotdienste:

```text
# Pi, alle 60 Sekunden, als vorhandener DEV-Instanzbenutzer:
/usr/bin/php <aktueller-dev-release>/artisan clubunio:platform-monitor collect --environment=dev
# Pi, tägliche Probenbereinigung, gleicher Benutzer:
/usr/bin/php <aktueller-dev-release>/artisan clubunio:platform-monitor prune --environment=dev
# unabhängiger VPS, alle 60 Sekunden, dedizierter Benutzer:
/usr/bin/php <installierter-scriptpfad>/platform-monitor-external.php <private-json-config>
```

Timer etwa `OnBootSec=60s`, `OnUnitActiveSec=60s`, `RandomizedDelaySec=3s`,
`Persistent=true`, Timeout je Dienst 45 Sekunden. Feste Arbeits-/Releasepfade,
`NoNewPrivileges=true`, `PrivateTmp=true`; VPS nur Spoolverzeichnis beschreibbar.
Runtime-Jobs niemals als Datenbankowner ausführen. Bei Stopp beide Timer stoppen,
Flag deaktivieren und vorheriges Quellpaket wiederherstellen; Daten bleiben.

## Migration, Rechte und Prüfung

Gezielte Owner-DDL `2026_12_01_040010_platform_monitoring.php`, SQL über `sql()`:
`platform_monitor_batches`, `samples`, `states`, `alerts`, `notifications` im
Schema `clubora`; Root passt die bestehende DEV-physische Schemavariante gezielt
an. Keine ungezielte Gesamtmigration und keine Vereinsdatenübernahme.
Vorher verschlüsselte Sicherung mit Wiederherstellungsprüfung. `down()` gesperrt.

Runtime minimal:

- batches/samples: SELECT, INSERT, DELETE (DELETE nur für dedizierten Prunelauf).
- states/alerts: SELECT, INSERT, UPDATE.
- notifications: SELECT, INSERT.
- USAGE/SELECT nur auf den drei neu erzeugten ID-Sequenzen.
- Bestehende SELECT-Rechte auf support_jobs/mobile_push_outbox; keine Payloads
  ausgeben und keine neuen fachlichen Schreibrechte vergeben.
- Bestehende Plattformjournalrechte für persönliche Alarmbestätigung erhalten.

`php artisan test --compact tests/Feature/PlatformMonitoringTest.php`:
12 Tests/76 Assertions bestanden. Prüft CPU-Zähler, fehlende Messungen,
Metrikgrenzen, Alarm-/Entwarnungsentprellung, Idempotenz, Stale-Trennung,
HMAC/Fälschung/Signaturalter, öffentliche historische Ausfallproben,
Owner-Rechte/Widerruf/Bestätigung, Zeitordnung, Sammler-Schonzeit, Aufbewahrung,
echte DB-/Queue-Proben und freigegebene FPM-JSON-Auswertung, spitzen-/ausfallerhaltende
Diagrammverdichtung sowie DE/EN-Viewvertrag.
Keine externe HTTP-/SMTP-Verbindung in den Tests. Linux-/FPM-/VPS-Proben,
physische PostgreSQL-DDL und angemeldete React-Abnahme bleiben Releasegates.
