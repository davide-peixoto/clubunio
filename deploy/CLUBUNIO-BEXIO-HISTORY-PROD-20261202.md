# Historische Bexio-Rechnungen auf PROD

Am 02.12.2026 hat der Betreiber die eigene PROD-OAuth-Verbindung hergestellt.
Die API bestaetigte die Firma **Sportverein Sissach**. Der einmalige historische
Abgleich ist auf PROD ausgefuehrt und im echten Web-Backend kontrolliert.

## Ergebnis

- 3'361 Bexio-Rechnungen vom 13.01.2020 bis 05.11.2026 erfasst.
- 2'937 Rechnungen mit eindeutiger Mitgliederzuordnung neu als schreibgeschuetzte
  Bexio-Spiegel ergaenzt, inklusive Originalpositionen, Status und Zahlungssaldo.
- 424 Prueffaelle:416 bestehende Rechnungen ohne bestaetigte Bindung an die neue
  Verbindung,6 ohne passendes Mitglied und2 mit nicht mehr abrufbarem Kontakt.
  Bestehende lokale Belege wurden weder ersetzt noch automatisch neu gebunden.
- 13 der430 bisherigen Bexio-Verweise wurden im aktuellen Bexio-Bestand nicht
  gefunden; diese lokalen Rechnungen bleiben erhalten.
- Insgesamt jetzt9'738 native Rechnungen fuer SV Sissach, zuvor6'801.

Die 424 Faelle sind im Importjournal als `attention` erfasst. Die416 bestehenden
Bindungen brauchen eine gesonderte fachliche Pruefung; keine kuenstlichen
Dispatchnachweise, erfundenen Kontakte oder Zuordnungen ueber Namensaehnlichkeit.

## Pruefung und Freigabe

Alle Providerabrufe waren GET.4'494 Detail-/Kontakt-/Waehrungsantworten wurden
root-privat verschluesselt erfasst; echte404 bleiben als solche erhalten.
Import und komplette Wiederholung liefen zuerst auf einer vollstaendigen
PROD-Kopie mit nativen Diensten und aufgezeichneten Antworten ohne Netzwerk.
Keine weiteren Rechnungen im zweiten Lauf, alle bestehenden Rechnungen und
Positionen sowie331 weitere Tabellen unveraendert; keine Mail oder Queue-Mail.

Fehlende historische Kontakte stoppen jetzt keinen gesamten Stapel: Der
betroffene Beleg wird einzeln markiert. Wieder erreichbare Kontakte koennen
den Spiegel ohne unnoetige Revisionserhoehung wiederherstellen.33 Tests mit608
Assertions, DE/EN-Kataloge geprueft und nativer Verlust-/Wiederherstellungsfall
auf der Kopie mit anschliessendem Rollback bestaetigt.

Die erste SQL-Paketaufbereitung erreichte das256-MB-CLI-Speicherlimit nach
erfolgreicher Import-/Wiederholungspruefung. Anschliessend Originaldump erneut
restauriert, alle Bestandszeilen verglichen und das Paket gestreamt erstellt.
Nur der private Operatorprozess verwendete1024MB; FPM-Konfiguration unveraendert.

PROD-Uebernahme ueber Release-Gate am02.12.2026 um17:46CET:
`/root/clubunio-svs-production/release-checks/0f2e9c6d04ad4732bea7eb2341b1b8f8/apply-bb3bc393170f49dcb876b4590cc510df/proof.json`.
Schema unveraendert,257 native Erhaltungspruefungen, PHPMaker-Kopiemerge0/0,
Wiederholung0Writes, keine Runtimeabweichung und kein Live-PHPMaker-Delta.
Die SQL-Uebernahme bindet exakte Vorher-/Nachherhashes und laeuft atomar.

Private Belege und Sicherungen:
`/root/clubunio-releases/bexio-history-20261202/`.
PROD-Dump des Release-Gates SHA256:
`6a7db66732da08ddd5730db03cea0dd4605bcd5535435f1714ddd2264765bb71`.
Operatorcode und gepruefte Basis: `8c29620e`.

Livepruefung:100 Stichproben mit nativer Sichtbarkeit und Quellenmetadaten,
echte Rechnungsseite mit Status und Saldo sowie Originalpositionen-Dialog.
Die native UI enthaelt bei einzelnen bereits vorhandenen Dialoglabels noch
Zeichenkodierungsfehler; Quellfreitexte und Originalwerte wurden nicht ersetzt.

## Betriebsgrenzen und Rueckweg

Keine Bexio-Schreibaktion, Rechnungssendung, Mahnung oder Bankzahlung.
`BEXIO_INVOICE_IMPORT_AUTOMATIC` und die allgemeine Abruffreigabe bleiben false.
Die bestehende unabhaengige OAuth-Verbindung bleibt fuer normale autorisierte
Einzelaktionen erhalten; kein zusaetzlicher regelmaessiger Bexio-Job.

Rueckweg ausschliesslich anhand der privaten Vorherbilder und nach Pruefung,
ob inzwischen native Aenderungen vorliegen; kein pauschaler PROD-Restore.
Neu hinzugefuegte Belege, Metadaten und Salden sind ueber die versiegelten
INSERTs exakt identifizierbar. Code-Originale der drei geaenderten Dateien sind
verschluesselt gesichert. Jede erneute Promotion folgt dem Release-Gate.
