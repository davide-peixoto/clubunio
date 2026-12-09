# Bexio: echte Stage-Abnahme und begrenzte PROD-Freigabe

Auftrag 07.12.2026: eigene Stage-Testverbindung einrichten, echten Transfer mit
vollstaendigem Abgleich durchfuehren; erst bei erfolgreicher Abnahme auf PROD
freigeben. Keine echten Bankzahlungen oder Rechnungsnachrichten.

## Echte Stage-Abnahme

Bestehende Bexio-App um den Stage-Callback ergaenzt, alle DEV-Callbacks erhalten.
Clientkonfiguration auf Stage separat verschluesselt/auditiert, eigene OAuth-
Anmeldung durch Administrator 20. Keine DEV-/PROD-Tokens kopiert. Testfirma
`SVS Api Test` vor den Schreibzugriffen live geprueft. Fachparameter aus deren
wirklichen Katalogen; automatische Kontakt-/Rechnungssynchronisation unveraendert.

Synthetisches Mitglied 5325, Kontakt 9 und lokale Rechnung 13602. Zwei Positionen:
CHF 12.34 minus CHF 0.20 Rabatt sowie CHF 7.88; Summe CHF 20.02, CHF-Rundung
minus 0.02, Endbetrag CHF 20.00, steuerbefreit. Intern ueber den regulaeren
Rechnungsworkflow erstellt und freigegeben. Ein echter Anlageversuch erzeugte
Bexio-Rechnung 20 in der Testfirma; keine Ausgabe/Freigabe dort, Mail oder Zahlung.

Erster Vollabgleich stoppte korrekt: Die echte v2-Antwort lieferte
`discount_in_percent=null` sowie eine bereits in `total_net` enthaltene Rundung
bei `total_rounding_difference=0`. Nach gezielter Korrektur ausschliesslich den
bestehenden Beleg lesend erneut abgeglichen: `full_transfer_verified=true`,
keine Abweichungen, lokale Verknuepfung mit Bexio 20. Kein zweiter Rechnungs-POST.

Nullrabatt ist nur bei vorhandenem Feld als null oder exakter numerischer Null
zulaessig; fehlende/andere Werte bleiben Fehler. Implizite Rundung erfordert
zusaetzlich die exakte ungerundete externe Bruttosumme. Positionswerte,
Empfaenger, Steuer und Endbetrag bleiben vollstaendig geprueft. Diese Behandlung
entspricht dem bestehenden InvoiceTaxService-Abgleich und dem echten API-Befund.
[Offizielle Rechnungs-API](https://docs.bexio.com/#operation/v2ShowKbInvoice).

40 fokussierte Tests/112 Assertions nach der v2-Korrektur, 51/354 einschliesslich
PROD-Bindung und Assistentenbenchmark; danach sieben PROD-Schutztests/26 Assertions.
DE/EN 3092 Schluessel geprueft. Stage-Korrektur mit 54 nativen Rollbackchecks,
persistenten Fixtures 0 und HTTPS 200 ausgeliefert; PROD dabei unveraendert.
Die bewusst persistenten synthetischen Annahmebelege sind davon getrennt.

Nachvollziehbarer Operator: `tools/agent-bexio-stage-acceptance.php` (nur Stage,
eigene Runtime-Rolle, fester synthetischer Marker). Dauerhaftes privates Journal
vor Kontakt-POST, keine automatische Wiederanlage bei unklarem Ausgang;
Rechnungs-POST nutzt den normalen dauerhaften Assistant-Claim. Geheimnisse werden
nicht ausgegeben. Testkontakt-Schreibfreigabe gilt nur im betreffenden CLI-Prozess.

## PROD-Freigabe und Rueckweg

PROD-Verbindung von SV Sissach, Mandant 12, live lesend der Firma
`Sportverein Sissach` zugeordnet. Freigabe standardmaessig aus. Separater Schalter,
Mandantenliste, Bindung an die eigene Verbindung und SHA256 des gesamten
kanonisch sortierten Firmenprofils. Neue OAuth-Autorisierung oder geaendertes
Firmenprofil stoppt bis zur erneuten geprueften Bindung. Tokenrotation erhaelt
diese Bindung. DEV/Stage bleiben ausschliesslich an die feste Testfirma gebunden.

Nur bestaetigte Einzelanlage bereits intern freigegebener eigener Rechnungen als
Bexio-Entwurf. Keine externe Ausgabe, E-Mail, Zahlung oder automatische Wiederholung.
Sandbox-Kontakt-/Artikelanlage, Spesen und Uploads sind beim PROD-Client verboten.
Bestehende Rechte, Empfaenger-/Kontaktzuordnung, Aenderungserkennung und Audit
bleiben Voraussetzung. Bestehende ungeklare Claims niemals zuruecksetzen/loeschen.

Zwei ausdrueckliche Aktivierungswerte in privater ENV und Cache; kein Schemawechsel.
Drei bisher leere Rechnungsparameter werden gezielt gesetzt: Deutsch (1), BLKB (1)
und 30 Tage ab Rechnungsdatum. Die Frist wurde vom Benutzer ausdruecklich gewaehlt;
die bisherigen Bexio-Beispiele hatten 29 Tage Differenz. Keine Bankkontodaten
werden geaendert und keine Zahlung veranlasst. Verschluesselte Zielwerte, genaue
Vorherbedingungen und kompensierende Audit-/Rueckweg-SQL werden gemeinsam
versiegelt und zuerst nur auf der PROD-Kopie ausgefuehrt. Alle anderen Parameter
und Fachdaten bleiben erhalten. Vollstaendiger SVS-Release-Gate
mit frischer PROD-Kopie, exaktem Schema-/Runtimevergleich, Delta-Wiederholung
und Fachdatenerhaltung ist vor jeder PROD-Anwendung verbindlich. Owner-Adapter
verlangt ein frisches Wrapper-Ticket, erhaelt ACLs und prueft die tatsaechliche
Runtime-Rolle, DE/EN, die unveraenderte Versandsperre und HTTPS.

Ruecknahme nur aus den jeweiligen eigenen Vorherbildern und mit neuem Gate:
erst Aktivierungswerte/Cache sperren, dann eigene Quelldateien in umgekehrter
Reihenfolge. Keine Datenbank zurueckspielen. Ledger/Remote-IDs/Claims bleiben
erhalten und muessen weiterhin gegen Doppelanlagen geschuetzt sein. Nach neuem
OAuth-Consent Pins nicht automatisch aus Live nachziehen; separat pruefen.
Ein Parameter-Rueckweg darf ausschliesslich die drei eigenen unveraenderten
Zielwerte kompensieren, keine spaeteren Benutzerbearbeitungen ueberschreiben;
Auditzeilen bleiben erhalten. Der Owner prueft diese Bedingungen ebenfalls.

## Abgeschlossenes Live-Release

Release f4fc06a1579d4d1ba8d3b24b80c35b08 ueber inspect, Seal, eigenstaendige
Kopiepruefung und erneut pruefendes apply aktiviert. 273 Erhaltungschecks,
keine Konflikte, Wiederholung 0 Writes. Der Kopiemerge mit 6 Inserts/144 Updates
blieb ausschliesslich auf den Testkopien; kein Live-Deltaimport. Alle Kopien
entfernt. Schema unveraendert bei 192 Migrationen und SHA256
2c27ea69429a43833bbc55b8cbdf1f4f7aa6a91d3efdc58630016c7c183865f1.

Zehn gepinnte Runtime-Dateien samt erhaltenen Varianten/ACLs installiert,
zwei private Aktivierungswerte in ENV/Cache und genau drei bisher leere
Rechnungsparameter gesetzt/auditiert. Deutsch, BLKB und 30 Tage. Keine anderen
Konfigurationswerte, Rollen oder Bankstammdaten geaendert. Quellenstand acb02dbd;
seine zehn ausgelieferten Runtime-Dateien sind gegen den vollstaendig getesteten
Commit ec70d028 unveraendert (nur Owner-/Paketierungswerkzeuge danach ergaenzt).

Vollstaendige isolierte Offline-Suite fuer ec70d028: 2674 Tests/151890 Assertions
bestanden, 1296 ausdrueckliche native Opt-ins uebersprungen, DE/EN 3092 Schluessel.
Der zugehoerige Push scheiterte lediglich an einem parallel veraenderten Remote-
Ref; kein Testfehler und kein erzwungener Push. Der abschliessende Doku-/Beleg-
Commit wird nochmals vollstaendig geprueft und anschliessend auf GitHub kontrolliert.

PROD: 55 native DE/EN-Rollbackchecks mit persistenten Fixtures 0, fuenf echte
lesende Pruefungen von Umgebung, Runtime-Rolle, Mandant, eigener Verbindung und
Firmenbindung; 22 Read-only-Pruefungen der erhaltenen Versandsperre, HTTPS 200.
Bestehende Rechnungsschreibberechtigung auch im ausgegebenen Token vorhanden;
vorhandene CHF-/Steuer-/Einheit-/Zahlungsartreferenzen live bestaetigt. Kein
produktiver Rechnungs-POST, keine Nachricht oder Zahlung zur Abnahme ausgefuehrt.

Vorherbilder: PROD `/root/clubunio-releases/agent-bexio-invoice-prod-1796636551116829230`,
Stage `/root/clubunio-releases/agent-bexio-invoice-stage-1796634097162649855`.
Ein direkter Owner-Aufruf ohne Wrapper-Ticket wurde vor jeder Aenderung abgewiesen.
Der Importvertrag ist wieder an den exakten freigegebenen Stand gebunden.

[Echter Stage-Test DE/EN](evidence/agent-bexio-production-20261207/stage-real-transfer.json),
[Stage-Runtime](evidence/agent-bexio-production-20261207/stage-deploy.json),
[PROD-Abnahme](evidence/agent-bexio-production-20261207/prod-live.json),
[Kopiepruefung](evidence/agent-bexio-production-20261207/copy-check-summary.json),
[Aktivierung](evidence/agent-bexio-production-20261207/prod-apply.json),
[Offline-Lauf](evidence/agent-bexio-production-20261207/offline-ec70d028.json),
[Ticket-Sperre](evidence/agent-bexio-production-20261207/owner-no-ticket.json).
