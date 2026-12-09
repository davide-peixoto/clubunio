# Aufnahme- und Datenschutzrelease vom 03.12.2026

Benutzerfreigabe: vorbereitete Funktionen umsetzen und auch Stage/PROD ausliefern.
Aufnahme war zuerst nur auf DEV installiert, Datenschutz noch auf keiner Instanz.

## Geprueftes Paket

- Aufnahmebasis89849bbb, Datenschutzde5b8150 und gezielte Portal-/Layoutkorrekturen
  ausbe7da36b. Keine Store-Review-Ausnahme ausserhalb des vorhandenen DEV-Demos.
- DEV erhaelt nur Datenschutz; vorhandene parallele Aufnahmeverbesserungen bleiben.
  Stage/PROD erhalten featurebezogene Dreiwege-Deltas mit exakten Vorherhashes.
  Native Foto-/Push-/Kontokonsolenfunktionen bleiben in MobileAccountController.
- Additiv: DEV eine Migration/zwei Tabellen; Stage/PROD vier Migrationen/elf Tabellen.
  SV-Sissach-Aufnahmepolicy mit DE/EN-Lookups und neuen Nachrichtenvorlagen.
  Keine automatische Altdatenuebernahme, Zustimmung, Mitgliedsanlage oder Sendung.
- Datenbankhelfer prueft verschluesselte Vollsicherung, Entschluesselungsdigest,
  kompletten Restore, sieben Fachdatenfingerprints und Live-DDL mit Rollback.
  DEV/Stage-Vorbereitung erfolgreich; echte Migrationen separat nachgewiesen.
- Sourcehelfer erhaelt ACLs und geschuetzte Konfiguration, prueft PHP, baut Route/
  View-Caches als Appbenutzer und verlangt26 Aufnahme-/19 Datenschutzchecks mit
  synthetischen Daten, Rollback und ohne Providerzugriff. Fehler setzt Code zurueck.
- PROD ausschliesslich durch den verbindlichen SVS-Releasegate. Dynamisch zitierter
  bestehender Approllenname in DDL verhindert eine falsche Umbenennung der Rolle
  beim exakten Datenbanknamensaustausch fuer die Rehearsal-Kopie.

## Grenzen und laufende Abnahme

Die abgeschlossene Trainer-Browserteilabnahme steht im Aufnahmedokument. Chrome
meldet danach DEV-NXDOMAIN, obwohl CLI-HTTPS funktioniert. Vollstaendige visuelle
BO/TL-Abnahme und native Geraeteabnahme bleiben getrennt offen. Interner Android-
Build25 entstand vor den neuen Oberflaechen; Backendrelease allein aktualisiert
keine installierte App und ist keine Storeveroeffentlichung.

Zusaetzliche PostgreSQL-Tests laufen auf eigenem localhost16483-Cluster mit Schema
und synthetischen Daten, ohne Mitgliederkopie. Die1295 bisher uebersprungenen Tests
werden nicht pauschal als bestanden ausgewiesen. Laufende Ergebnisse separat
nachfuehren; Fixtures explizit korrigieren, keine produktiven Guards abschwaechen.

## Ausgeliefert und verifiziert

DEV186, Stage187, PROD188 Migrationen. Je26 Aufnahme- und19 Datenschutzchecks
bestanden, alle synthetischen Schreibvorgaenge zurueckgerollt, Providerzugriff0.
Healthcheck und oeffentliche DE/EN-Datenschutzseiten auf allen drei Instanzen200.
63 gezielte lokale Tests/404 Assertions erfolgreich,3079 DE/EN-Schluessel sowie
15 Schutztests des Releasegates erfolgreich.

PROD-Release316f3a20a4504400994738e4b8d2822b, Quellea56ee041.
Prospektiver und tatsaechlicher Schemahash:
`cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc`.
Bestehende Schemaelemente vollstaendig erhalten:120 neue Spalten in elf neuen
Tabellen, vier Migrationen,88 Constraints,30 Indizes sowie ein Unveraenderlichkeits-
trigger mit Funktion. Frische PROD-Kopie, Restore, Delta3 Inserts/98 Updates nur
auf Kopie,0 Konflikte, Wiederholung0Writes,268 Erhaltungschecks. Kein Live-Import.
Tatsaechliche Runtime ohne Ausgangsabweichung geprueft, Importvertrag erst nach
exaktem Deployabgleich aktiviert; vorhandene Verbandskorrekturen erhalten.

Bei der ersten DEV-Probe wurde der Code automatisch zurueckgesetzt, weil die
synthetische HTTP-Anfrage localhost statt des konfigurierten zentralen Hosts
verwendete. Fixture korrigiert, erneute19 Checks gruen. Stage-Nachlauf erkannte
eine fehlende oeffentliche Route durch falsche Feature-Commitreihenfolge.
Chronologische Paketkomposition und verbindliche native Routenpruefung ergaenzt;
gezielte Stage-Korrektur mit45 Checks und DE/EN-HTTPS nachgewiesen. PROD erhielt
ausschliesslich das korrigierte Paket.

Private Sicherungen: `/root/clubunio-releases/admission-privacy-ENV-20261203/`
(verschluesselte Vollsicherung und Restorebeleg), Quellvorherbilder separat unter
`admission-privacy-source-ENV-ZEIT/`. PROD-Nachweis im release-checks-Verzeichnis
des genannten Releases. Kein pauschaler Datenrestore/Droppen neuer Tabellen als
Rueckweg; Antraege, Einwilligungen und lokale Fachentscheidungen erhalten.

[Sanitisierter Releasebeleg](evidence/admission-privacy-release-20261203.json).

## Abschliessende Nachkorrekturen auf allen Instanzen

Die vier Runtime-Dateien des Dialog-/Listenfolgepakets 61126e6a wurden nach DEV
auch auf Stage und PROD installiert. Opaque Dialogdarstellung, begrenzter
Lesekontext und neu geladene Listen-/Tabzaehler; keine weitere DDL oder
Altantragskonvertierung. Die PostgreSQL-Korrekturen fuer Nachrichtenvorlagen und
archivierte Rechnungen sind ebenfalls auf allen drei Instanzen installiert.
Final DEV186 / Stage187 / PROD188 Migrationen und je53 erfolgreiche native
Rollbackchecks (26 Aufnahme,19 Kontodatenschutz,8 Regressionen), kein Versand.
Health und Datenschutz DE/EN auf allen Instanzen HTTPS200.
PROD-Abschlussgate 7e49ae0edfcf475785f99c8455ddf0dd:268 Erhaltungschecks,
Wiederholung0 Writes und exakter Runtime-Abgleich erfolgreich.

Android0.1.0(26) ist lokal signiert und validiert,12 native64-Bit-Bibliotheken
16KiB-konform; kein Store-Upload und keine Katalogaenderung. Chrome-Endabnahme
wegen DNS-Fehler, native Geraete-/iOS-Abnahme und vier ausdrueckliche historische
Live-Providerchecks bleiben offen. Altantraege werden weiterhin bewusst manuell
geprueft, keine automatische Gesamtuebernahme.
[Abschlussbeleg](evidence/final-acceptance-release-20261203.json),
[Regressionen und Tests](CLUBUNIO-POSTGRES-REGRESSIONS-20261203.md).
