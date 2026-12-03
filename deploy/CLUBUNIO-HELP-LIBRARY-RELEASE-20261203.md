# Hilfebibliothek App/Web – Stage und PROD, 03.12.2026

## Paket und Grenzen

Benutzerauftrag: die erweiterte Hilfe zuerst auf Stage und PROD ausliefern.
94 Themen je Sprache (34 App, 60 Web), vollständig DE/EN. Gezieltes Paket aus
sechs PHP-Katalogen und 56 neuen/geänderten PNG-Übersichten, insgesamt 62 Dateien.
Keine DDL, fachliche Datenänderung, Freigabe neuer Module oder Provideraktion.
DEV ist nicht Ziel dieses Auftrags. Videos bleiben pausiert.

Private Artefakte und Sicherungen:
`/root/clubunio-releases/help-library-20261203/` auf dem VPS. Manifest enthält
exakte Stage-/PROD-Ausgangshashes und Payloadhashes. Die sechs Ausgangskataloge
wurden gegen den vorigen Repositoryinhalt geprüft; zwei App-Extra-Kataloge
hatten nur abweichende CR-Zeilenumbrüche. Bestehende Bildhashes entsprachen dem
bisherigen Wiki-Inventar. Keine fremden Änderungen übernommen.

## Stage

62 Dateien installiert; bestehende Besitzer, Dateimodi und ACL erhalten. Neue
PNG übernehmen die lesbaren ACL des vorhandenen Chatbilds derselben Sprache und
Oberfläche. `.env`, Konfigurationscache und Routecache hashgleich erhalten.
PHP-FPM schonend neu geladen. Kein Datenbankwrite durch den Installer.

766 native Katalog-/Renderprüfungen als `clubunio-stage` erfolgreich: Zählung,
DE/EN-Parität, Schritte/Hinweise, Bilder, Schrittsuche und keine Videolinks.
69 HTTPS-Prüfungen erfolgreich: anonyme Sprachwahl über CSRF-geschützte Sitzung,
JSON-/HTML-Hilfe und Suche für App/Web in DE/EN, sämtliche 56 Bildhashes und /up.
Keine Benutzeranmeldung oder Änderung einer Kontosprache für die Abnahme.

Erster Installationsversuch wurde automatisch zurückgenommen, weil PHP die
Dateiangabe `/dev/stdin` unter dem Runtime-Benutzer nicht öffnen konnte.
Prüfskript danach über PHP-STDIN ausgewertet; erneute Installation und vollständige
Abnahme erfolgreich. Getrennte Sicherungen je Versuch bleiben privat erhalten.

## PROD

PROD erfolgreich über den verbindlichen `prod-release-svs-gate.py` ausgeliefert.
Release-ID `ecf584e7f44641e59b523525602b3f25`, geplanter Quellcommit
`206e5eb159d1a5933e386497d341160e099b67c7`. Die zuvor laufende Website-Prüfung/
Auslieferung hielt dieselbe Sperre; Help wartete und wurde erst danach gestartet.

`inspect`: neue PROD-Sicherung und vollständiger Restore, Live-/Restore-/
Kandidatenschema exakt identisch, 184 Migrationen. Geprüfter Schemahash:
`a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`.
Vollständige Import-Runtime stimmt mit dem zuvor freigegebenen Pin überein;
keine Runtimeabweichung nachgezogen. Kein DDL erforderlich.

`apply` wiederholte den vollständigen Kopietest vor der Liveaktion:
257 Erhaltungsprüfungen, nur auf der Kopie 0 Inserts/98 Updates/0 Konflikte;
Wiederholung 0 Writes, Integrationstests erfolgreich. Keine Delta-Datenpromotion
auf PROD. Danach ticketgebundener Installer: 62 Dateien, 766 native Prüfungen,
Konfiguration/Routen unverändert. Schema und Runtime nach dem tatsächlichen
Deployment erneut abgeglichen und Importvertrag durch den Wrapper gebunden.
Temporäre Kopie-Datenbanken entfernt, keine offenen Cleanup-Reste.

69 HTTPS-Prüfungen auch auf PROD erfolgreich, einschliesslich aller 56 Bildhashes,
beider Sprachen, App-/Webkatalog, HTML, Suche und Health. Stage danach erneut mit
69 HTTPS-Prüfungen bestätigt. Die Help-Prüfungen erfolgten ohne Kontologin.

Privater Gate-Beleg:
`/root/clubunio-svs-production/release-checks/ecf584e7f44641e59b523525602b3f25/apply-e6e9c5c53a9a4b7f88f815f6107ef8f5/proof.json`.
[Sanitisierter Releasebeleg](evidence/help-library-release-20261203.json).

## Reproduktion und Rückweg

Quellen: `deploy/deploy-help-library-20261203.py`,
`deploy/verify-help-library-20261203.php`,
`tools/check-help-library-http-20261203.py` und das Ergänzungs-Bildinventar.
Lokale Prüfung: sechs bestehende Hilfetests/4678 Assertions, DE/EN-Übersetzungen
3078 Schlüssel und 15 Release-Gate-Schutztests erfolgreich.

Rückweg nur gezielt: aktuelle Hashes gegen das Release-Manifest prüfen, die
ersetzten sechs Kataloge und vorhandenen Bilder aus dem zugehörigen
`before-{stage|prod}-…`-Verzeichnis wiederherstellen; neue Bilder ausschliesslich
anhand Manifest entfernen. PHP-FPM neu laden und Abnahme wiederholen. Keine
Konfiguration, Fachdatensicherung oder historische Screenshots zurücksetzen.
Nach einem PROD-Rückweg erneut Gate/Kopie/Runtime prüfen, damit der gebundene
Importvertrag dem tatsächlichen Stand entspricht.

Die bestehende strukturierte Hilfe wird serverseitig aktualisiert. Kein neuer
App-Build für diese Text-/Bildauslieferung; bereits kompatible installierte App
bleibt Voraussetzung. Physische Geräteabnahme ist getrennt vom HTTP-/Rendernachweis.
