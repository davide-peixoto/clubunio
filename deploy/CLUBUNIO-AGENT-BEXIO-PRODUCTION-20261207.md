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
PROD-Bindung und Assistentenbenchmark; danach sieben PROD-Schutztests/23 Assertions.
DE/EN 3092 Schluessel geprueft. Stage-Korrektur mit 54 nativen Rollbackchecks,
persistenten Fixtures 0 und HTTPS 200 ausgeliefert; PROD dabei unveraendert.
Die bewusst persistenten synthetischen Annahmebelege sind davon getrennt.

Nachvollziehbarer Operator: `tools/agent-bexio-stage-acceptance.php` (nur Stage,
eigene Runtime-Rolle, fester synthetischer Marker). Dauerhaftes privates Journal
vor Kontakt-POST, keine automatische Wiederanlage bei unklarem Ausgang;
Rechnungs-POST nutzt den normalen dauerhaften Assistant-Claim. Geheimnisse werden
nicht ausgegeben. Testkontakt-Schreibfreigabe gilt nur im betreffenden CLI-Prozess.

## Geplante PROD-Grenze und Rueckweg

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

Code-only plus zwei ausdrueckliche Aktivierungswerte in privater ENV und Cache;
keine DB-Migration oder Bestandsdatenpromotion. Vollstaendiger SVS-Release-Gate
mit frischer PROD-Kopie, exaktem Schema-/Runtimevergleich, Delta-Wiederholung
und Fachdatenerhaltung ist vor jeder PROD-Anwendung verbindlich. Owner-Adapter
verlangt ein frisches Wrapper-Ticket, erhaelt ACLs und prueft die tatsaechliche
Runtime-Rolle, DE/EN, die unveraenderte Versandsperre und HTTPS.

Ruecknahme nur aus den jeweiligen eigenen Vorherbildern und mit neuem Gate:
erst Aktivierungswerte/Cache sperren, dann eigene Quelldateien in umgekehrter
Reihenfolge. Keine Datenbank zurueckspielen. Ledger/Remote-IDs/Claims bleiben
erhalten und muessen weiterhin gegen Doppelanlagen geschuetzt sein. Nach neuem
OAuth-Consent Pins nicht automatisch aus Live nachziehen; separat pruefen.

PROD-Anwendung und abschliessende Belege stehen zum Zeitpunkt dieses vorbereiteten
Pakets noch aus. Der vollstaendige isolierte Testlauf und der exakte GitHub-Status
bleiben vor/nach jedem Push zusaetzlich verbindlich.
