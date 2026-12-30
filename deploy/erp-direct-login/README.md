# Direkte Keycloak-Anmeldung auf erp.clubunio.com

Nur die HTTPS-Konfiguration der zentralen ERP-Site ändert sich. GET und HEAD
auf / und /login verwenden intern die native Frappe-Anmeldung. Für Gäste
prüft nginx den Provider, Client, Callback, Scope, MFA und Einmalwert.
Bei ungültiger Providerantwort stoppt der Einstieg mit 503. Aktive Sitzungen
gehen direkt zum lokalen Desk. Standardziel ist /desk/setup/home. Die
Plattform erhält für den bestehenden serverseitigen Owner-Abruf vom VPS
einen einzelnen geprüften Link. Nach Wechsel der ausgehenden VPS-Adresse
diese Zuordnung erneut prüfen und über das Gate aktualisieren.

Der öffentliche Standard-Endpunkt /api/method/login und seine versionierten
Varianten sind am Proxy gesperrt. Der technische Notfallzugang bleibt auf
dem VPS über das an Loopback gebundene ERP-Frontend mit dem richtigen
Host-Header verfügbar. Für die technische Abnahme nur die geschützte
Konfiguration auf dem VPS verwenden. Keine Freigabe über URL-Parameter.
Kein globales Abschalten der Frappe-Passwortfunktion. Keine Änderungen an
Keycloak, Konten, Datenbankschema, Vereins-Sites oder API-Schlüsseln.

## Migrationsplan

1. entry.conf, verify.py und release.py aus dem geprüften Commit bytegleich
   in einen neuen privaten Ordner unter /root/clubunio-releases/ übertragen.
   Installierte Gate- und VHost-Prüfsummen vorab prüfen.
2. Dort mit python3 -B release.py prepare COMMIT die isolierte nginx-Probe
   ausführen, die bisherige und nächste Konfiguration sichern und den
   Plan erstellen. Keine Installer-Aufrufe ausserhalb des Wrappers.
3. Gemäss [Releaseprüfung](../CLUBUNIO-PROD-RELEASE-GATE.md) inspect ausführen.
   Keine Datenänderungen oder Runtime-Abweichungen zulassen. Schemahash
   gegen die Baseline prüfen und für check und apply in plan.json eintragen.
4. Der Installer prüft nginx, lädt neu und prüft HTTPS, zwei unabhängige
   Owner-Starts, den lokalen Notfallzugang und die Sitzung bis zum Logout.
   Die öffentliche Weiterleitung von extern bis zu Keycloak separat prüfen.

Bei fehlgeschlagener Abnahme stellt der Installer die gesicherte Datei
wieder her, sofern sie noch exakt dem Kandidaten entspricht. Für spätere
Rücknahme einen neuen versiegelten Plan mit den geprüften Artefakten
vhost.after und vhost.before erstellen, Ist-Hash vor Austausch vergleichen,
nginx-rc -t ausführen, nginx-rc neu laden und Anmeldung sowie Owner prüfen.
Keine Datenbankrücksicherung.

## PROD-Abnahme am 30.12.2026

- Release `312bb64fc389425e8f152f392ebd146e`, Quellcommit
  `16eabae66a09b9426aa019790256f0cb9779fd57`.
- SHA-256 des Plans `23fa378d59064a3bb79cc5e985d8a8794d97c23ab0b88c8593b7ccdcf119327a`.
  Aktivierungsbeleg für proof.json
  `305adbec2abf1ae92ae233270b24ede20da2315d85e17b8b222a38581ad27bdf`.
- Inspect, check und apply jeweils 377 Prüfungen auf frischer Kopie.
  Keine geänderten Tabellen, keine Schema- oder Runtime-Abweichung.
  Aktive VHost-Datei bytegleich mit vhost.after.
- Zwei frühere Versuche wurden automatisch zurückgenommen. Der Installer
  wartet nun auf die lokale TLS-Antwort nach dem Reload. Die interne
  Abfrage läuft ohne Proxy-Pufferung, damit die vollständige Antwort bei
  Lua ankommt. HTTPS isoliert und auf PROD geprüft, Reload auf PROD bestätigt.
- Externe GETs auf /, /login und /login mit Desk-Ziel führten mit HTTP 302
  und getrennten Einmalwerten direkt zu Keycloak, Anmeldeseite HTTP 200.
  Zwei native Owner-Starts, technischer Loopback-Login, Sitzungsweiterleitung,
  Desk und Logout erfolgreich. Keine persönliche MFA-Eingabe getestet.
