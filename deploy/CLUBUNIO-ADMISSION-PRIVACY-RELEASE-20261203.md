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
