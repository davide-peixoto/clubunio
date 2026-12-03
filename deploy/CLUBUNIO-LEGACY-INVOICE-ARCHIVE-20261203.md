# Alte Backend-Rechnungen als Ansichtsarchiv

Betreiberfreigabe03.12.2026: grundsaetzlich alte migrierte Backend-Rechnungen
archivieren, da sie historisch nicht verlaesslich verwendet wurden. Keine
Loeschung. Der erste Vorschlag nur fuer Nullbetraege wurde damit erweitert:
6'310 Altbelege haben fehlende Nettowerte trotz urspruenglicher Bruttobetraege,
50 weitere keine aktiven Positionen. Diese Herkunftsdaten bleiben unveraendert.

## Regel und Bedienung

`LegacyInvoiceArchive` klassifiziert eine Rechnung ausschliesslich dann als
Archiv, wenn sie eine positive Migrations-ID und eine zum selben Mandanten
gehoerende Saison mit Ende vor dem heutigen Tag in Europe/Zurich hat. Keine
Bexio-ID und keine Bexio-Importprovenienz duerfen vorhanden sein. Betrag,
Zahlungsstatus und offener Saldo sind keine Archivkriterien.

Aktuelle/zukuenftige Saisons, fehlende Saisonenddaten, native ClubUnio-Rechnungen
und Bexio-Rechnungen bleiben sichtbar. Eine bezahlte Bexio-Rechnung mit offenem
Saldo0 wird dadurch nicht ausgeblendet. Fremde Saison-/Bexio-Zuordnungen werden
nicht zur Klassifizierung eines anderen Mandanten herangezogen.

- Backend: Rechnungslisten und Mitglieder-/Saison-/Mannschaftsdossiers erhalten
  den Filter **Archivierte anzeigen**. Er ergaenzt die berechtigte Liste um das
  Altarchiv; vorhandene Aktiv-, Saison-, Status- und Suchfilter gelten weiter.
- Webportal: gleichnamige Checkbox mit Erklaerung, GET-Parameter
  `include_archived=1`; bisherige Personen-/Mandantenrechte bleiben erhalten.
- App: Standardansicht ohne diese Altbelege, vorhandene **Historie**-Ansicht
  (`history=true`) schliesst sie ein. Kein App-Neubau erforderlich.
- Finanz-Dashboard und Standardliste offener Rechnungen schliessen das Altarchiv
  aus. Die Backendliste offener Rechnungen kann es ueber denselben Filter wieder
  einblenden; CSV nutzt weiterhin die ausgewaehlte, berechtigte Tabellenquery.

Keine globale Model-Scope: direkte berechtigte Detailaufrufe bleiben moeglich.
Keine Aenderung an `active`, Revisionen, Positionen, Empfaengern, Baselines,
Verknuepfungen oder Buchhaltungs-/Provideraktionen. Historische Delta-Inserts
erfuellen dieselbe Ansichtsregel automatisch; der Importer muss nichts loeschen
oder archivieren und kann keine Archivflags ueberschreiben.

## Pruefung auf frischer PROD-Kopie

58 lokale Tests/851 Assertions erfolgreich, DE/EN3078 JSON-Schluessel und
PHP-Gruppen geprueft. Archivgrenzen, Saisonabschluss nach Schweizer Datum,
native/Bexio-Ausnahmen, fremde Mandantenzuordnungen, direkter Zugriff,
unveraenderte Datensaetze und echter Filament-Filtercallback mit Standard-,
Aus- und Ein-Zustand getestet. Bestehende Bexio-Import-/UI-Tests erfolgreich.

Native PROD-Kopie vollstaendig aus frischem Dump restauriert und nur lesend
geprueft. Transaktion explizit READ ONLY, anschliessend Rollback. Ergebnisse:

| Aktive Rechnungen SV Sissach | Anzahl |
| --- | ---: |
| Vorhanden / mit Archivfilter | 9'735 |
| Standardmaessig ausgeblendet | 6'360 |
| Standardmaessig sichtbar | 3'375 |
| Sichtbare Bexio-verknuepfte Rechnungen | 3'365 |
| Offene Rechnungen, Standard und mit Archiv | jeweils131 |

Native App-Query mit/ohne Historie, echte Dossier-Filterkonfiguration und
Uebereinstimmung von Offene-Liste/Finanzzusammenfassung geprueft. Vorher-/Nachher-
Hashes aller Rechnungen und Positionen identisch. Eigene temporaere Kopie nach
der Probe entfernt, Dump und Belege root-privat behalten.

## Release und Rueckweg

Code-only-Payload: sechs bestehende native Dateien mit engen, eindeutig
passenden Aenderungen versehen; bestehende native Schema-/Auth-Anpassungen
erhalten. Dazu ein neuer Archivdienst und zwei Sprachkataloge. Kein DDL/DML,
keine Env-/Konfigurations-/Routecacheaenderung. Gepruefter Quellcommit
`e011c9bc39dd2a7773215af4016bea0cefa53da5`.

Private Paket-/Kopie-/Sicherungsakte:
`/root/clubunio-releases/legacy-invoice-archive-20261203`.
Code-Promotion ueber inspect/apply abgeschlossen um08:46 Uhr Europe/Zurich.
257 native Erhaltungspruefungen, Kopiedelta0 Inserts/98 Updates/0 Konflikte,
Wiederholung0 Writes; kein Delta-Livemerge. Schema unveraendert:
`a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`.
Nachweis:
`/root/clubunio-svs-production/release-checks/a50e5567ff694e6398a67c7acfc47501/apply-c9ebb747b5fd4b1f82a5e5342f923da8/proof.json`.
Gate-Sicherungs-SHA256:
`5e0ca1e5175c548ceddf33130801d1d6af9d11531ac8f01a8bbd8aae5c18ec2c`.
Anschliessende native READ-ONLY-Liveprobe bestaetigt saemtliche obigen Zaehler.

Die HTTP-Nachpruefung fand danach500: Der erste Installer hatte beim atomaren
Dateiaustausch die benannten POSIX-Leserechte fuer `clubunio-prod` verloren.
Mode/UID/GID waren korrekt, reichten bei root:root0640 aber nicht aus.
Die vorherige root-CLI-Kopieprobe hatte diese fehlenden Runtime-Rechte nicht
erkannt. Die sechs Original-ACLs sind in den `before-prod`-Bildern erhalten.

Installer gehaertet (Commit `9acd1ec7`): `copy2` samt erweiterten Attributen,
expliziter ACL-Vergleich, Bootstrap als App-Benutzer und echter HTTPS-Healthcheck
mit Ruecknahme bei Fehler. Reparatur stellt ausschliesslich die exakt belegten
Original-ACLs der sechs unveraenderten Dateiinhalte wieder her; keine erweiterten
Rollen oder pauschalen Rechte. Vorab sechs echte ACL-Kopierproben mit Lesetest
als `clubunio-prod` bestanden. Eigene Scratchdateien entfernt.
Private Reparaturakte:
`/root/clubunio-releases/legacy-invoice-archive-acl-20261203`.
Auch diese Wiederherstellung lief ueber einen eigenen inspect/apply-Gate:
abgeschlossen08:55 Uhr Europe/Zurich, erneut257 Erhaltungspruefungen,
Kopiedelta0/98/0 Konflikte und Wiederholung0 Writes. Kein Live-Delta oder DML.
Reparaturnachweis:
`/root/clubunio-svs-production/release-checks/e48a049109e7472da291354255f4f4e2/apply-0abffce7e63640acbf0519b0e1dab3e3/proof.json`.
Gate-Sicherungs-SHA256:
`7e1f958fc80ba7c00ac36104295bfa27ed3cf80b63bc94b25dc9000d37dfdd5c`.
Alle sechs Original-ACLs exakt restauriert; Dateiinhalte unveraendert,
Lesetest/Artisan-Bootstrap als `clubunio-prod` und HTTPS-Health200 erfolgreich.
Nochmals gesamte native READ-ONLY-Fachabnahme erfolgreich, Zaehler unveraendert.
Der voruebergehende HTTP500 zwischen Auslieferung und ACL-Wiederherstellung
ist damit behoben; der Deploy-Helfer und der allgemeine Releaseablauf sind um
die fehlende Rechte-/Runtime-Pruefung ergaenzt.

Echter angemeldeter PROD-Browser: Rechnungsseite mit3'375 Ergebnissen,
Filter **Archivierte anzeigen** sichtbar mit erklaerendem Text. Einschalten
zeigt9'735, Ausschalten wieder3'375. Standardansicht abschliessend
wiederhergestellt und eigener temporaerer Prueftab geschlossen. Keine
Rechnungsbearbeitung, Provideraktion, Einladung oder Sendung ausgeloest.

Rueckweg ausschliesslich nach aktuellem Hashvergleich: sechs gesicherte native
Dateien aus `before-prod` gezielt zuruecknehmen, drei neue Payload-Dateien nur
entfernen, wenn sie noch exakt dem versiegelten Stand entsprechen. PHP-FPM
schonend neu laden. Keine DB-Wiederherstellung, keine Rechnungs-/Baseline-
Ruecksetzung und kein Eingriff in den12-Stunden-Delta-Agenten erforderlich.
