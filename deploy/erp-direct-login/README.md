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
