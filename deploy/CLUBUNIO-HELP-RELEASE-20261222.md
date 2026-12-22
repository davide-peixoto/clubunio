# Hilfebibliothek auf Stage und PROD, 22.12.2026

Auf Benutzerauftrag sind Stage und PROD mit dem vollständigen Hilfe-Stand aus
Commit f7886d7b aktualisiert. 46 App-/82 Web-Anleitungen jeweils DE/EN.
Auch die zuvor vorbereiteten Ergänzungen vom 11.12. sind enthalten.
DEV war kein Ziel. Kein neuer App-Build für die Inhaltsauslieferung erforderlich.

## Paket, Prüfung und Migrationsabschluss

266 Dateien: zehn Hilfekataloge und 256 PNG-Schrittübersichten. Bestehende
Screenshots bleiben erhalten; Videos weiterhin pausiert. Jeder native Katalog
wurde vorab inhaltlich gegen seine Repositoryhistorie geprüft; unbekannte
Textänderungen hätten den Paketbau gestoppt. Dateihashes und native
Vorherstände stehen im privaten Manifest. Besitzer, Modi und ACL wurden erhalten.
Konfiguration und Routecache sind unverändert. PHP-FPM wurde schonend geladen.

Stage zuerst installiert: 1’038 native Katalog-, Sprach-, Such-, Bild- und
Renderprüfungen erfolgreich. Anschliessend 269 HTTPS-Prüfungen für DE/EN,
App-/Web-JSON, HTML, Suche, Health und sämtliche 256 PNG-Hashes bestanden.
Keine Kontenanmeldung oder Änderung einer persönlichen Kontosprache nötig.

PROD über den aktuellen ClubUnio-Wrapper, Release
`56b9579b6c61437ab14d2f770f5df8cd`: inspect, check und apply jeweils mit frischer
PROD-Kopie. Live-, Restore- und Kandidatenschema exakt identisch; Schemahash
`b1bb19dbc02b9b22e0d4d4c813d6f98bfc685a80e325840b705a3d7e5bc311af`.
370 Bestandsprüfungen, keine geänderten Tabellen, keine Runtimeabweichung.
Keine DDL oder fachliche Datenänderung. Der Wrapper installierte das
versiegelte Paket ticketgebunden und bestätigte erst danach die Baseline.
Cleanup vollständig, kein Altsystemexport/-import oder Providerauftrag.

Auch PROD bestand 1’038 native und 269 HTTPS-Prüfungen. Stage nach dem
PROD-Release nochmals mit 269 HTTPS-Prüfungen bestätigt. Native App-Geräte-
abnahme ist hiervon getrennt; dieser Release betrifft Serverinhalte.
[Bereinigter Beleg](evidence/help-library-release-20261222.json).

## Reproduktion und Rückweg

Inventar: CLUBUNIO-HELP-RELEASE-20261222-MANIFEST.json. Quellen für das
Verfahren: deploy-help-library-20261222.py, verify-help-library-20261222.php
und tools/check-help-library-http-20261222.py. Der Inhaltscommit bestand
3’041 Offline-Tests/160’351 Assertions und drei erfolgreiche GitHub-Läufe.
Der abschliessende Verfahrens-/Dokumentationscommit durchläuft vor Push
erneut die vollständige isolierte Suite und danach die GitHub-Prüfung.

Private Releaseakte: `/root/clubunio-releases/help-library-20261222/`.
Die Installer sichern ersetzte Dateien getrennt unter before-stage-/before-prod-
Verzeichnissen mit eindeutiger Kennung. Vor Rücknahme aktuelle Dateihashes
gegen das Manifest prüfen; nur diese Kataloge und Bilder zurückspielen.
Neue PNGs ausschliesslich anhand Manifest entfernen, Screenshots erhalten.
Keine Fachdaten oder private Konfiguration zurücksetzen. FPM schonend laden
und die Abnahme passend zur wiederhergestellten Katalogversion wiederholen.
PROD-Rückweg ebenfalls über einen neu geprüften Plan und den Wrapper ausführen.
