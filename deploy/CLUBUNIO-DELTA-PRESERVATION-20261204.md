# PROD-Delta: lokale Daten und Vertreter erhalten

Betreiberauftrag04.12.2026: die zahlreichen lokalen PROD-Aenderungen duerfen
nicht durch weitere PHPMaker-Deltas ueberschrieben werden. Einbahnstrasse und
12-Stunden-Takt bleiben bestehen; keine Quellschreibzugriffe oder neuen Jobs.

## Gepruefte Regeln

Der bestehende HMAC-Feldvergleich bleibt erhalten: unveraenderte Quellfelder
lassen lokale Werte stehen; unabhaengige Felder koennen weiter aktualisiert
werden. Widerspruechliche Aenderungen rollen den gesamten Lauf einschliesslich
Feldbaseline und Laufledger zurueck. Quellloeschungen bleiben Reviewfaelle.

Neu prueft der Importer innerhalb derselben Transaktion alle nativen Tabellen,
lokalen Zeilen ohne Importidentitaet und nicht gemappten Zusatzfelder bestehender
Importzeilen. Dazu gehoeren aktuelle Vertreter/Kontakte, Rechnungsempfaengerwahl,
Vertreter-Migrationsentscheidungen, Portalverknuepfungen, Vorlagen, Teilflaechen,
Trainingsausnahmen, Providerkonfiguration und die neuen Aufnahme-/Datenschutz-
tabellen. Ein unerwarteter Seiteneffekt stoppt vor dem Commit. Nur Fingerprints
werden verglichen; keine entschluesselten Werte in Berichten.

Eine konsistente REPEATABLE-READ-Transaktion verhindert, dass unabhaengige native
Parallelaktivitaet als Importseiteneffekt gilt. Die regulaere Vereinszeilensperre
schuetzt parallele Vertreter-/Rechnungsaenderungen; konkurrierende Aenderungen an
betroffenen Zeilen muessen weiterhin erfolgreich serialisieren oder abbrechen.

Bei bestehenden Mitgliedern mit kanonischer Rechnungsauswahl, Vertreterzeile
oder Vertreter-Migrationsentscheidung werden neue abweichende Quellaenderungen
an mother/father_name/email/mobile und billing_recipient_id als Konflikt
behandelt, auch wenn das alte Feld selbst noch nicht lokal editiert wurde.
Keine automatische Rueckuebertragung in kanonische Kontakte oder erneute
Eltern-/Rechnungsmigration. Unveraenderte Altwerte bleiben erhalten. Neue
Mitglieder starten weiter mit legacy-Vorgabe, ohne neue Vertreterrechte/Logins.
Kanonische Aufnahme-Payloads bleiben ueber den bestehenden verschluesselten
Feldvergleich gegen alte Quell-Payloads geschuetzt.

Mapping-, Projektions-, Identitaets- und Feldbaselineversion bleiben unveraendert.
Die beiden freigegebenen Mitgliedermerges behalten ihre gezielten target_pk-
Umleitungen. Keine erneute Dublettenbildung oder pauschale Baseline-Adoption.

## Importerrelease

Der Releasewrapper erlaubt jetzt explizit versiegelte Kandidaten nur fuer
SvsDeltaImporter.php und den nativen schema-extension-Test. Mapping, Projektion,
Produktionspermit und Zyklus-Lock bleiben von dieser Allowlist ausgeschlossen.
Kandidaten werden vorab in die isolierte Laborruntime kopiert und mit frischer
PROD-Kopie, Delta, Wiederholung, Fach-/Negativtests geprueft. Nach normaler
Owner-Ticketpruefung und unveraendertem Ausgangsledger installiert der Wrapper
genau diese Dateien selbst; alte Dateien werden privat gesichert. Erst danach
werden Releasehashes und abschliessend die Importfreigabe atomar erneuert.
Es gibt kein automatisches Uebernehmen unbekannter Live-Dateihashes.

Der neue Wrapper selbst wird zuerst als gesonderter Code-only-Release ueber
den bisherigen installierten Wrapper geprueft/installiert. Keine App-Dateien,
ENV, Rollen oder Konfigurationswerte werden dabei ersetzt.

## Abnahme und Rueckweg

Lokale16 Wrappertests einschliesslich falscher Kandidaten, unerlaubter Pfade,
ungepruefter Ausgangsdateien, exakter Aktivierung und Vorherbild bestanden.
128 Vertreter-/Rechnungsmigrations-/Formulartests mit1034 Assertions bestanden.
DE/EN3079 Schluessel erfolgreich; keine neuen sichtbaren UI-Texte.

Zwei fruehe Kopiepruefungen stoppten sicher vor jeder PROD-Aktion: zuerst war
die neue Bezeichnerpruefung fuer bestehende Spalten mit Ziffernsuffix zu eng;
danach ueberschritt ein neuer Test beim PHP-Vollauslesen der Feldbaseline das
256-MiB-Limit. Bezeichner bleiben streng validiert, erlauben jetzt Ziffern nach
dem ersten Zeichen; die Rollbackprobe nutzt einen Datenbank-Fingerprint statt
einer personenbezogenen Vollkopie im PHP-Speicher. Keine Guards abgeschaltet.

Private Akte: /root/clubunio-releases/delta-preservation-20261204.
Frische Quelllesekopie1f973d2dfe3a438a84cc52e1561b941e, keine Quell-DML/DDL.

Vorabcheck c87a3f36a00b45309ceabf855b68ade9/check-0e586d512b2741febd3ba6e8c5d6cdd5:
3 Inserts/148 Updates/0 Konflikte, Wiederholung0Writes. Mitglieder0/0/2456,
keine fehlenden Quellidentitaeten.348 interne native Erhaltungspruefungen;
95 bestehende Integrationstabellen und neue Negativtests erfolgreich.
Abweichende alte Mutter-E-Mail bei kanonischem Mitglied stoppt den ganzen
Merge ohne Daten-/Baseline-/Ledgeraenderung. Simulierter SQL-Trigger schreibt
auf einen kanonischen Kontakt: intern vor Commit erkannt und zurueckgerollt.
Unabhaengiger Feldmerge und regulaerer Konfliktrollback weiterhin erfolgreich.
Zusaetzliche Live-Lesbarkeitsprobe ueber echte Importverbindung:348 Tabellen,
READ ONLY,0 Writes. Schema188 unveraendert, Hash cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc.

Wrapper-Bootstrap fdcc5cef9efc4c5abb71b3c49154b625/
apply-af1badcf485b4879b864b6fd4bcf1589 erfolgreich ueber den alten Wrapper
ausgefuehrt. Kein Live-Delta, keine Fach-/App-Dateiaenderung.

Importer-Aktivierung c87a3f36a00b45309ceabf855b68ade9/
apply-1b345cd931f644218f04bce290ea452d erfolgreich durch den installierten
Wrapper: nochmals frische PROD-Kopie, Delta/Wiederholung und alle neuen
Negativtests erfolgreich. Beide Kandidatendateien exakt installiert und deren
Releasehashes gepinnt; Importfreigabe aktiv.348 interne Tabellenpruefungen,
268 zusaetzliche Release-Erhaltungschecks und95 Integrationstabellen bestanden.
Alle eigenen temporaeren Kopien entfernt, Sicherungen und Belege privat behalten.

Live-Nachkontrolle: zehn Tabellen einschliesslich Kontakte, Vertreter,
Vertreter-Migrationsentscheidungen/-Typen, Portalverknuepfungen, datierte
Trainingsausnahmen, Teilflaechen, Vorlagen, Vereinssettings und SMTP exakt
unveraendert. Feldbaseline und Laufledger exakt unveraendert, APP-ENV und
Konfigurations-/Routencache unveraendert. Ganze Frozen-Runtime gegen Manifest
geprueft; beide installierten Kandidaten exakt, History-Runtime unveraendert.
HTTPS /up200. Kein Live-Delta bei dieser Aenderung gestartet; der unveraenderte
12-Stunden-Agent verwendet beim naechsten regulaeren Lauf den neuen Schutz.
[Sanitisierter Nachweis](evidence/delta-preservation-20261204.json).

Rueckweg nur als erneut gepruefter Importerrelease mit denselben Sicherungen
und unveraenderten Feldbaselines. Bei Teilfehler bleibt die Importfreigabe
gesperrt. Keine pauschale PROD-Ruecksetzung oder Freigabe unbekannter Konflikte.
