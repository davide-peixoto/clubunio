# Android28 intern bereitgestellt

04.12.2026: ausdruecklich beauftragter Neubau und Upload ausschliesslich als
interner Google-Play-Test. ClubUnio Core com.my.clubunio.core, Android0.1.0(28).
Aktuelle kompakte Anhangsaktionen und Signatur unter der Navigation enthalten.
20 Fluttertests, Markenrenderer und2575 Texte/fuenf Kataloge erfolgreich.
Signatur, bundletool, Manifest und12 ELF64-Bibliotheken/16KiB validiert.
SHA256 e2ed4ea7eb2a4d8a179a7997f43b160a7f42e8e1875abfb24a7aabcc530e1174.

Bestehender interner Track4701496297557430217, Release4: nur Build28 enthalten.
Am04.12.2026 um01:26 Europe/Zurich Active/Available to internal testers,
1 version code/Not reviewed bestaetigt. DE/EN-Releasehinweise gespeichert.
Bestehende ausgewaehlte Testergruppe ClubUnio Internal · Davide, ein Konto,
unveraendert. Kein neuer Tester, kein oeffentlicher Livegang oder iOS-Upload.
[Interner Testlink](https://play.google.com/apps/internaltest/4701496297557430217).
[Release4](https://play.google.com/console/u/0/developers/5200958762658088683/app/4976300878625046080/tracks/4701496297557430217/releases/4/details).

## Katalog und Migrationsstand

DEV/Stage: ausschliesslich Android-Core-Zeile von27 auf28 angehoben. Env und
vorhandener Configcache zusammen mit Vorherhash-/Konkurrenzschutz geaendert,
Owner/ACL und fremde Cachewerte erhalten. Native Appbenutzer-Bootstraps sowie
reale HTTPS-Public-Bootstraps liefern jeweils den geprueften Build28-Eintrag.
Erste Probe wegen falscher Annahme ueber JSON-Envelope zurueckgerollt, danach
mit data.appReleases erfolgreich wiederholt. Keine Datenmigration.
PROD-Katalog bleibt leer; kein PROD-Release oder neues Live-Update annonciert.

Sicherungen unter /root/clubunio-releases:
android28-catalog-dev-1796344068775558853 und
android28-catalog-stage-1796344072269854047.
Rueckweg nur nach aktuellem Hashabgleich mit eigenen Vorherbildern von Env und
Configcache, Owner/ACL erhalten, FPM kontrolliert neu laden. Fremde parallele
Konfigurationsaenderungen vorher separat vereinigen, niemals pauschal ersetzen.
Storeverteilung kann laut Google verzoegert erscheinen; kein physischer
Android-Download/Geraetetest behauptet. Details im separaten Mobile-Repository:
store/ANDROID28-INTERNAL-20261204.md, Mobile-Commit1b7aa37.

Backend-Nachzug getrennt abgeschlossen:
[DEV/Stage-Vertreter und historische Anhaenge](CLUBUNIO-DEV-STAGE-REPAIRS-20261204.md).
