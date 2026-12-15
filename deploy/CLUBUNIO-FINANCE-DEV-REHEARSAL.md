# ClubUnio-Finanzpaket für DEV

## DEV-Stand vom 16.12.2026

Das Paket ergänzt vier additive PostgreSQL-Migrationen für ERPNext-Sponsorenbelege,
Teil- und Kundengutschriften, eingefrorene Steuerzuordnungen und SMTP-Zustellversuche.
Die SQL-Probe wurde auf der DEV-Datenbank zurückgerollt. Vor der Anwendung wurde
die verschlüsselte DEV-Sicherung vollständig geprüft. Bestehende Rechnungszeilen,
Rechnungszuordnungen und Sponsorenbelege bestanden den Vorher-/Nachher-Abgleich.
Das ClubUnio-Release liegt auf dem Pi unter
`20261216-clubunio-erpnext-dev-workflows`. Der getrennte DEV-Frappe-Pool führt
die ergänzten Module `finance`, `fiscal`, `invoice_print` und `sponsor`.

Für den Sponsorenlauf bestätigt die Geschäftsstelle pro ERPNext-Site einen
Dienstleistungsartikel und ein passendes Ertragskonto. Der Ablauf übernimmt eine
freigegebene Zusage samt Empfänger, Betrag und Anlass und führt genau eine
ERPNext-Bindung pro Zusage. Entwurf, Buchung, Storno und QR-PDF verwenden eigene
Sponsorenreferenzen. Die native Rückrollprobe bestätigte Buchung und Storno
ohne zusätzliche Zahlung oder doppelte Hauptbuchung. Der Assistent legt
einen freigegebenen ClubUnio-Beleg mit Firma, Betrag und Positionszahl zur
Bestätigung vor. Eine Änderung der Rechnung oder ihrer Zuordnungen macht den
Vorschlag ungültig. Der Statusabgleich liest den bestätigten ERPNext-Stand.

Für steuerfreie CHF-Rechnungen verarbeitet ERPNext eine Teil- oder Vollgutschrift.
Bei einer vollständig durch gebuchte Bargeld- oder Bankzahlungen gedeckten
Rechnung steht die Gutschrift als zuordenbares Kundenguthaben bereit. Die Probe
bestätigte CHF 19.00 Gutschrift und CHF 49.77 verbleibenden Restbetrag auf einer
offenen Rechnung. Mehrere Gutschriften je Rechnung und Rückerstattungen
benötigen einen eigenen Ablauf.

Eine nachgelagerte Probe in einem isolierten DEV-Checkout ergänzte den
Ablauf für bereits teilbezahlte steuerfreie CHF-Rechnungen. Die additive
Migration speichert die ursprüngliche Restforderung und die Prüfsumme der
gebuchten Zahlungseingänge. ERPNext legt die Gutschrift separat an und
ordnet der Rechnung höchstens ihre offene Forderung zu. Ein Überschuss bleibt
als Kundenguthaben verfügbar. Die Testfälle für kleinere, gleich hohe und
grössere Gutschriften sowie Wiederholung und eine zwischenzeitlich
ausgetauschte Zahlung bestanden.

Für eine unbezahlte, steuerfreie CHF-Eingangsrechnung kann die Geschäftsstelle
eine volle Kreditorengutschrift buchen. Die native Probe verrechnete CHF 50.25
mit dem Original und prüfte die Gegenbuchungen sowie das offene Konto. Ein
Wiederholungsaufruf bestätigte denselben Beleg. Bestehende Verrechnungen oder
Zahlungsverknüpfungen sperren die Aktion. Teilgutschriften und bereits
bezahlte Spesen sind ein eigener Fachablauf.

Die additive PostgreSQL-Auslieferung für beide Gutschriftsarten prüfte auf
DEV die unveränderten bisherigen Rechnungs- und Spesenverknüpfungen. Der
Stand ist auf dem Pi als `20261216-clubunio-erpnext-dev-credits` aktiv. Der Rückweg
führt zur vorangehenden Release-Verknüpfung
`20261216-clubunio-erpnext-dev-workflows` und zu den gesicherten
Frappe-Modulen. Die neuen Bindungsspalten bleiben erhalten.

Die Steuerprobe bestätigte CHF 310.70 brutto und CHF 10.70 gebuchte Steuer mit
drei ausdrücklich zugeordneten Vorlagen. Der produktive fachliche Abgleich der
Vereinskonten, Schweizer Kennziffern und Fünfrappenrundung bleibt ein eigener
Schritt. Der SMTP-Sink prüft die synthetische Empfängeradresse, den PDF-Anhang
und einen eindeutigen Zustellversuch, einschliesslich verlorenem SMTP-Abschlusssignal.
Die DEV-Runtime hält den SMTP-Sink standardmässig ausgeschaltet. Reale
Empfänger erfordern einen freigegebenen Versandweg.

Der Auftrag für bereits gebuchte Vorschüsse erkennt eine eindeutige
QRR-/SCOR-Zuordnung und prüft Debitor, Firma und Sammelkonto. Der Operator
startet zunächst die Vorschau und bestätigt die Anwendung. Die Wiederholung
erkennt die bestehende Zahlungsjournalbindung. Der historische Importnachweis
bleibt prüfbar. Separate Quelljournale und freigegebene Vereinsexporte
sind Voraussetzung für die echte Migrationsabnahme.
[Bexio-Archive und Änderungen](erpnext-club-finance-dev/bexio-archive.md) ·
[Vorschüsse zuordnen](erpnext-club-finance-dev/README.md)

Für den Rückweg die bisherige ClubUnio-DEV-Release-Verknüpfung
`20261215-clubunio-erpnext-dev-parity-mobile` und die gesicherten
Frappe-Module verwenden und die HTTPS-Proben erneut durchführen.
Nachweise und neue Verknüpfungen bleiben für den Abgleich erhalten.

## Bestätigte Salden

Die additive Migration `2026_12_13_010000_erpnext_confirmed_balances.php`
ergänzt bestehende ERPNext-Übertragungen um den bestätigten Stand,
Restbetrag, Fälligkeit und Abgleichzeitpunkt. Bestehende Zeilen bleiben beim
Hinzufügen der Spalten leer. Die nächste reguläre, bestätigte Antwort füllt
die Felder.

DEV kann die Funktion nach der Migration mit
`CLUBUNIO_ACCOUNTING_BALANCES_ENABLED=true` aktivieren. Der Laufzeitcheck
verlangt ausserhalb lokaler Tests die DEV-Adresse `https://dev.clubunio.ch`.
Bei Rücknahme zuerst den Schalter ausschalten. Dadurch bleiben die neu
erhobenen Daten für einen späteren Neustart der Funktion erhalten.

`AccountingBalances` lässt historische Bexio-Belege in ihrer bestätigten
Bexio-Zuordnung. Für neu bestätigte ERPNext-Übertragungen liefert sie den
Restbetrag aus dem ERPNext-Beleg. Fehlende oder unplausible Beträge bleiben
unbekannt. Bei ERPNext lässt sich aus dem Restbetrag allein nicht ableiten,
welcher Teil durch Zahlung, Aufrechnung oder Gutschrift gedeckt wurde. Diese
Beträge bleiben deshalb leer. Bexio-Fälligkeiten sind im vorhandenen
Saldenbestand nicht enthalten.

## Offline-Rehearsal für Bexio zu ERPNext

Der Befehl vergleicht getrennt erstellte, normalisierte Quell- und
Zielauszüge. Er kontrolliert den Stichtag, Quellfirma und Ziel-Site, die
Kontensalden, die Deckung der Debitoren-/Kreditoren-Sammelkonten und die
Identität offener Belege. Er verändert weder Anbieter noch Datenbanken.

```powershell
php artisan clubunio:accounting-migrate:rehearsal source.json mapping.json target.json --tenant=4 --company=source-company-id --site=site-dev-4
```

Die Eingaben sind UTF-8-JSON-Dateien. Jede Datei enthält `version: 1`,
`tenant_id` (Ganzzahl), `company` (unveränderliche ID der Bexio-Quellfirma),
`currency: "CHF"`, `cutoff` im Format `YYYY-MM-DD` sowie `counts` mit der
erwarteten Zeilenzahl jedes enthaltenen Abschnitts. Zeichenfolgen bleiben
bei führenden Nullen Zeichenfolgen. Geldwerte sind ganze Rappen.

| Auszug | Felder |
| --- | --- |
| Quelle | `provider: "bexio"`, `accounts`, `open_items` |
| Mapping | `site_id` der DEV-Ziel-Site, `accounts` mit Stringfeldern `source` und `target`, `parties` zusätzlich mit `kind` |
| Ziel | `provider: "erpnext"`, `site_id`, `accounts`, `open_items` |

| Abschnitt | Pflichtfelder je Zeile |
| --- | --- |
| Konten in Quelle und Ziel | `id`, `type` (`receivable`, `payable` oder `other`), `balance_cents` (Soll positiv, Haben negativ) |
| Offene Belege in Quelle und Ziel | `kind` (`receivable` oder `payable`), `source_id`, `account`, `party`, `document_number`, `document_date`, `due_date`, `outstanding_cents`, `total_cents`. Ursprüngliche `payment_reference` gegebenenfalls als String. Für negative Beträge unterscheidet `document_type` zwischen `credit_note` und `unapplied_cash`. Eine nicht zugeordnete Zahlung kann ohne Fälligkeit importiert werden. |
| Offene Belege nur im Ziel | Zusätzlich `target_id` als ERPNext-Dokument-ID. Mehrfachverwendung derselben ID innerhalb derselben Belegart wird abgewiesen. |

Das Ergebnis ist JSON mit den Differenzcodes, Zeilennummern und SHA-256-Hashes
der drei Dateien. Exitcode 0 bestätigt den Abgleich im beschriebenen Umfang.
Exitcode 1 weist fachliche Abweichungen aus. Exitcode 2 meldet ungültige
Eingaben. Rohdaten, personenspezifische Felder und Zugangsdaten gehören in
geschützte Arbeitsbereiche ausserhalb des Repositorys.

### Eröffnungsplan vor der Buchung

```powershell
php artisan clubunio:accounting-migrate:rehearsal source.json mapping.json target-empty.json --tenant=4 --company=source-company-id --site=site-dev-4 --plan --clearing-account="Migration clearing"
```

Für die Planvorschau enthalten Mapping und Ziel zusätzlich die gleiche
`erpnext_company`-ID. Der Zielauszug stammt aus einer unbenutzten
Eröffnungs-Site. `counts.posted_ledger_entries` ist dort 0, alle Salden sind
null Rappen und `open_items` ist leer. Das Verrechnungskonto steht im
ERPNext-Kontenplan und bleibt ausserhalb der anderen Kontenzuordnungen.

Der Plan enthält Hauptbuchzeilen für Konten ausserhalb der Debitoren- und
Kreditoren-Sammelkonten. Für jeden offenen Beleg enthält er separate
Buchungszeilen, den Quellschlüssel, das Zielkonto, den Zielpartner,
Belegdaten, die ursprüngliche Zahlungsreferenz und die offene Forderung
oder Verbindlichkeit. Die Detailbuchung erfasst nur den offenen Betrag.
Die zuvor gebuchten Zahlungen, Umsätze und Steuern werden dadurch kein
zweites Mal erfasst. Jede Buchung ist ausgeglichen und das Verrechnungskonto
steht nach allen Zeilen auf null. Das Verfahren erhält stabile Referenzen
für eine spätere Wiederholung. Bei Abweichungen werden keine Buchungszeilen
ausgegeben.

Der Plan enthält IDs und Geschäftsdaten. Der Operator legt die unveränderte
Datei im privaten Secret-Verzeichnis des isolierten DEV-Pools ab, prüft sie
und übernimmt ihren SHA-256-Wert aus diesem Prüfprozess. Die `--site` des
Plans ist die Site-UUID aus dem ClubUnio-Dossier. Der ERPNext-Hostname wird
vom Importer aus dieser UUID abgeleitet.

### Native ERPNext-Buchung auf DEV

Der Operator im isolierten DEV-Pool verwendet denselben Mandanten, dieselbe
Site-UUID und den bestätigten SHA-256 des Plans. Beim ersten Aufruf zeigt der
Importer die Anzahl vorgesehener Dokumente. Zur Buchung denselben Aufruf mit
`--apply` wiederholen.

```bash
docker compose run --rm -T operator /opt/clubunio/bexio_opening_import.py \
  --tenant "$tenant_id" --site-id "$site_uuid" \
  --plan /run/clubunio-finance-secrets/opening.json --sha256 "$reviewed_sha256"
```

Der Import verlangt den Status `awaiting_review`, eine einzelne CHF-Firma,
pausierte Hintergrundjobs, deaktivierten Mailversand, gültige ERPNext-Konten
und bereits zugeordnete Debitoren und Kreditoren. Die Buchung verwendet das
native Eröffnungsjournal und ERPNext-Eröffnungsrechnungen. Das Sammelkonto
wird je offenem Posten bebucht. Die ursprüngliche Nummer, Fälligkeit,
Zahlungsreferenz und der ursprüngliche Gesamtbetrag sind am ERPNext-Beleg
nachvollziehbar. Gültige Schweizer Referenzen werden zusätzlich im
entsprechenden Feld der Ausgangsrechnung erfasst. Negative offene Posten
benötigen einen bestätigten Belegtyp. Eine Gutschrift (`credit_note`) wird
als native Gutschrift erfasst. Bereits erfolgte, noch nicht zugeordnete Zahlungen
(`unapplied_cash`) erhalten eine eigene Eröffnungsbuchung. Kundeneingänge
bebuchen das Debitorenkonto im Haben, Lieferantenvorauszahlungen das
Kreditorenkonto im Soll. Beide verwenden das Verrechnungskonto als Gegenkonto.
Das Bankkonto wird über den Stichtagssaldo übernommen. Der Import erstellt
keinen Zahlungsauftrag. Für Lieferantenvorauszahlungen sind Plan, Soll-/Haben-
Zuordnung und Kontrolle des Zahlungsledgers geprüft. Die native Mischprobe
`--fixture c` prüfte auf einer frischen isolierten Site auch den
Zuordnungsvorschlag zur Lieferantenrechnung. [ERPNext-Dokumentation zur Eröffnung von Lieferantenvorauszahlungen](https://docs.frappe.io/erpnext/reconcile-advance-payment-made-to-the-supplier)
Bei einer bereits überfälligen Ausgangsrechnung prüft der DEV-Importer die
ursprüngliche Fälligkeit gegen das ursprüngliche Belegdatum. Der Beleg und
das ERPNext-Zahlungsjournal behalten die ursprüngliche Fälligkeit. Das
Buchungsdatum im Haupt- und Zahlungsjournal bleibt der Eröffnungsstichtag.
Die abweichende Datumsprüfung gilt nur für den einzelnen Eröffnungsbeleg
des bestätigten Importplans. Alle übrigen ERPNext-Prüfungen bleiben aktiv.
[ERPNext-Fälligkeitsprüfung im geprüften Release](https://github.com/frappe/erpnext/blob/v16.62.0/erpnext/controllers/accounts_controller.py#L1106-L1128)

Vor Bestätigung der Transaktion gleicht der Importer die erzeugten
Hauptbuchzeilen, Belegstatus, Beträge, Fälligkeiten, Quellenreferenzen und das
Verrechnungskonto mit dem Plan ab. Derselbe Plan prüft unmittelbar danach
die Buchung erneut und fügt keine Belege hinzu. Ein teilweise belegtes Ziel,
ein abweichender Plan oder ein Fehler bei der Kontrolle führen zum Abbruch.
ERPNext-Fehlerdetails stehen im privaten `bexio-native.log`.

Für diesen DEV-Ablauf stellt der Operator die drei normalisierten Dateien
anhand unabhängiger Auszüge zusammen. Für einen Anbieterwechsel sind die
Archivierung der Originaldateien, die Übernahme nachträglicher Änderungen,
die Abnahme mit konkreten Vereinsdaten und die Freigabe zur Umschaltung
eigene Schritte. Der hier abgeglichene Umfang sind Stichtagssalden und die
offenen CHF-Posten.

Die native Probe auf dem Pi verwendete separate Container und eine
synthetische Site mit ERPNext 16.62.0. Bei der ersten Buchung zeigte sich
eine Lücke in der ONFUSE-Installation. Die Schweizer Steuerdimension war
vorhanden, das von ERPNext bei Buchungen benötigte Feld im Budget fehlte.
Das Site-Template ergänzt dieses Feld und die dazugehörige Auswahl.
Die Wiederholung der Einrichtung bestätigte das reparierte Schema.

Der PHP-Plan für die synthetischen Auszüge ergab vier native Dokumente.
Der Abgleich bestätigte das Eröffnungsjournal, die teilbeglichene und
überfällige Kundenrechnung mit QRR, die Kundengutschrift und die überfällige
Lieferantenrechnung. Beim Kundenbeleg lag die Fälligkeit im Zahlungsjournal
am 24. Juni 2026, der Eröffnungsstichtag am 1. Juli 2026. Ein zweiter Aufruf
desselben Plans bestätigte die Buchung ohne neue Dokumente. Ein falscher
SHA-256-Wert wurde abgewiesen.

Die erweiterte Probe auf einer zweiten isolierten Site buchte zusätzlich
einen nicht zugeordneten Kunden-Zahlungseingang. Rechnung und Zahlung
hatten dieselbe Quell-ID und QRR, blieben aber getrennte Vorgänge. Die fünf
Dokumente stimmten mit dem Plan überein. Beim Wiederholen kamen null Belege
hinzu. In der nativen Zahlungszuordnung schlug ERPNext genau CHF 2.50 auf
die offene Rechnung vor. Die Probe beließ die Zuordnung als Vorschau und
erzeugte keinen Zahlungsbeleg.

Eine dritte isolierte Site prüfte Kundenguthaben und Lieferantenvorauszahlung
im selben Import. Ein ausgelöster Fehler nach dem nativen Abgleich und vor
dem Commit hinterliess weder Belege noch Haupt- oder Zahlungsjournalzeilen.
Der folgende Import buchte und glich sechs Dokumente ab. Die Wiederholung
erzeugte keine weiteren Belege. ERPNext schlug die Zuordnung von CHF 2.50
zur Kundenrechnung und CHF 1.75 zur Lieferantenrechnung vor. Beide
Zuordnungen blieben Vorschauen. Es entstanden keine Zahlungsbelege.

### Abnahmestand vor dem DEV-Paket vom 16.12.2026

Die in ClubUnio integrierten Funktionen bestimmen die Vergleichsfälle. Die
Abnahme unterscheidet Buchung, Versand und Banksignal als getrennte
Ereignisse und berücksichtigt die Herkunft älterer Belege.

| Bestehender Pfad | Zu vergleichende Ergebnisse |
| --- | --- |
| `BexioInvoiceTransferService`, `BexioInvoiceActionService` und `BexioApiActions` | Entwurf, Freigabe, Storno, Status lesen und übernehmen, Wiederfinden nach Timeout, Konflikt nach Änderung der Revision, korrekte Empfänger- und Belegbindung |
| `BexioCatalogService`, `BexioContactSyncService` und `BexioBillingRecipientService` | Artikel- und Steuerzuordnung je Position, vollständige Kontaktzuordnung für Familien, Vertreter und Firmen, Abweichungen nach Wiederholung |
| `BexioAttachmentService` und `BexioFinancialActionService` | Spesenbeleg und privater Anhang, Freigabe/Buchung, unverfälschter Zahlungsabgleich bei Teilzahlung, Vollzahlung, Überzahlung und Gutschrift |
| `BexioReconciliationService`, `BexioInvoiceImportWorkService` und `BexioInvoiceImportService` | Status und Saldo je Beleg, Behandlung unbekannter Belege, Original-PDF und historischer Herkunftsnachweis, Erhalt vorhandener IDs |
| `SponsorRunBexioClient`, mobile Rechnungssicht und Assistentenaktionen | Kampagnen-/Zweckbindung, Abgrenzung der Berechtigungen und Idempotenz auch ausserhalb der Administrationsoberfläche |

| Vereinsablauf | ERPNext-Stand im DEV-Paket |
| --- | --- |
| Mitglieder, Firmen und Lieferanten | Verwaltete Sites gleichen aktive Mitglieder als Kunden ab. Das Dossier hält bestätigte ERPNext-Nummern fest. Lieferanten werden bei der Spesenübertragung oder auf Anstoss verknüpft. Das Dossier unterstützt eine bestätigte Schweizer Postadresse für die aktuell nominierte Vertretung eines Mitglieds oder einer Firma. |
| Ausgangsrechnung | Schweizer QR-Referenz, Entwurf, Buchung, Storno und Gutschriften für steuerfreie CHF-Rechnungen sind geprüft. Eine Teilgutschrift mindert die Forderung. Bei nachgewiesener vollständiger Zahlung entsteht Kundenguthaben. Gebuchte Rechnungen können als ERPNext-PDF angesehen und heruntergeladen werden. Die DEV-Versandprobe verarbeitet Rechnung und Mahnung über einen lokalen Testtransport. Teilbezahlte Rechnungen, mehrere Gutschriften pro Rechnung und der reale Versand stehen aus. |
| Spesen und Kreditoren | Freigegebene CHF-Spesen lassen sich auf einer verwalteten DEV-Site als Kreditorenentwurf übertragen, als offene Verbindlichkeit buchen und ohne Zahlungs- oder Gutschriftzuordnung stornieren. Private Belege können zur bestätigten ERPNext-Zuordnung kopiert werden. Nach einem Timeout wird ein bereits angelegter Beleg oder Anhang wiedererkannt. Weitergehende Zahlungs- und Gutschriftabläufe stehen aus. |
| Bank und Zahlungszuordnung | Für CAMT.053 und .054 ist die native Dateivorschau geprüft. Die native Probe ordnete einen bereits gebuchten Vorschuss einer Rechnung zu und wurde zurückgerollt. Die automatische Zuordnung braucht eine Trennung des unveränderlichen Importnachweises von späteren Verrechnungen. Überzahlungen und Zahlungsaufträge bleiben offen. |
| Dashboard | Die ClubUnio-Ansicht zeigt offene und überfällige CHF-Forderungen, Bank- und Kassenbestand, gebuchtes Geschäftsjahresergebnis und gebuchte Ausgaben im Vergleich zum Jahresbudget. Der Budgetvergleich unterstützt freigegebene, eindeutige Kostenstellenbudgets. |
| Sponsoren, Mobile und Assistent | Die bestehende mobile Schnittstelle zeigt ERPNext-Belegnummern und bestätigte Salden und öffnet die ERPNext-PDFs für berechtigte Vereinsmitglieder und Vertretungen. ERPNext-Fachabläufe für Sponsoren und den Assistenten stehen aus. |

### DEV-Auslieferung vom 15.12.2026

Die Pi-Releases `20261215-clubunio-erpnext-dev-parity` und
`20261215-clubunio-erpnext-dev-parity-mobile` verwenden aktualisierte
Frappe-Module für Gutschriften, Rechnungs-PDFs und das Hauptbuch-Dashboard.
Drei additive Migrationen hinterlegen Vertretungsadressen, Gutschriftbindungen
und Nachweise des DEV-Testtransports. Die Migrationen bestanden auf isoliertem
PostgreSQL und in einer zurückgerollten Transaktion auf der aktiven DEV-Datenbank.
Die anschliessende Anwendung erhielt die vorhandenen Rechnungsbindungen
und bestätigte die Leserechte sowie die eingeschränkten Schreibrechte.
Eine verschlüsselte, vollständig gelesene DEV-Sicherung liegt unter
`/root/clubunio-dev-erp-20261215.LKcQdW` auf dem DEV-Datenbankserver.

Die Dashboard-Probe las auf der aktiven DEV-Site die CHF-Kennzahlen über
den echten ERPNext-Connector. Zugewiesene Testrechte wurden zurückgerollt.
Eine isolierte native Probe verglich CHF 80.25 Bank- und Kassenbestand,
CHF 80.25 gebuchtes Ergebnis sowie CHF 45.25 gebuchte Ausgaben mit einem
Jahresbudget von CHF 1’000.00. Ohne geeignetes Budget erscheint «Nicht verfügbar».

Die mobile Probe prüft die bestehende Schnittstelle mit einem berechtigten
Mitglied, einem fremden Beleg, einer unberechtigten Rolle und einer inaktiven
Rechnung. Der offene Saldo stammt vom bestätigten ERPNext-Abgleich. Bei
veraltetem Abgleich bleibt er leer. Die PDF-Auswahl verwendet dieselbe
Rechnungszuordnung wie die Webansicht und behält Bexio-Originale als Quelle.

Beim Versandtest prüft ClubUnio die aktuelle Empfängerzuordnung und das
ERPNext-PDF. Eine Rechnung wird einmal erfasst. Eine nachfolgende Mahnung
setzt einen bestätigten offenen Saldo, ein vergangenes Fälligkeitsdatum
und mindestens sieben Tage Abstand voraus. Bis zu drei Mahnungen können
im Testtransport bestätigt werden. Der Nachweis speichert Prüfsummen,
Zeitpunkt und Stufe. Der Transport hält die erzeugte Nachricht nur im
Arbeitsspeicher der DEV-Anfrage.

Für den Rückweg die vorherige DEV-Release-Verknüpfung und die gesicherten
Frappe-Module wiederherstellen, PHP-FPM und den ERPNext-Webprozess neu laden
und die HTTPS-Gesundheitsendpunkte erneut prüfen. Die neuen Tabellen und
Gutschriftbindungen bleiben für den Abgleich erhalten.

### ERPNext-Rechnungs-PDF in ClubUnio

Im Mitgliedsdossier kann die Geschäftsstelle die Schweizer Postadresse der
aktuell nominierten, genehmigten Vertretung bestätigen. ERPNext führt das
Mitglied oder die Firma als Schuldner und verwendet die bestätigte Adresse
der Vertretung für die Rechnung. Die Adresse ist mandanten- und
vertretungsgebunden. Eine neue Nomination oder geänderte Adresse macht einen
bereits übertragenen Entwurf prüfpflichtig. Übernommene Familienkontakte
benötigen die bestehende kanonische Nomination und eine eigene bestätigte
Postadresse. Gebuchte Belege behalten ihre Adresse.

Die native Probe bestätigte den Namen der Vertretung über der Strasse und
Hausnummer im Adressblock der deutschen und englischen Rechnung. Der
Kundenname und der Schweizer Zahlteil führen den Schuldner weiter. Der
Druck verwendet den Namen nur bei passender Vereinsreferenz und
Kundenzuordnung und speichert keine Änderung an der gebuchten Rechnung.

Die vorhandene Web-Vorschau wählt bei einer gebuchten ERPNext-Rechnung auf
einer verwalteten DEV-Site die ERPNext-Quelle. Rechnungszugriff und
Downloadberechtigung werden vor dem Abruf erneut geprüft. Der Connector
gleicht Site, Firma, Beleg-ID, ClubUnio-Referenz, CHF-Betrag und QRR ab.
Das PDF enthält den Standarddruck und bei einem Restbetrag den Schweizer
Zahlteil. Für den Zahlteil braucht die Gesellschaft Swiss-QR-Einstellungen
mit dem zugeordneten Bankkonto und passender QR-IBAN. Bezahlte Belege werden
ohne Zahlteil ausgegeben. PDF und Zahlteil entstehen ohne Dateianlage oder
Versand. Bestehende Bexio-Originale behalten ihre bisherige Downloadquelle.

### Private ERPNext-Spesenanhänge

Die Aktion **Spesenbelege an ERPNext übertragen** erscheint für berechtigte
Benutzer mit Freigabe- und Downloadrecht, sobald der freigegebene Spesenbeleg
mit einem Entwurf oder einer offenen Verbindlichkeit der verwalteten DEV-Site
verbunden ist. ClubUnio prüft Pflichtbelege, laufende Uploads und private
Speicherzuordnungen mit demselben Verfahren wie beim Bexio-Export. Originale
bleiben in der Vereinsablage und der ERPNext-Connector erhält nur Dateibytes
und die geprüfte Belegzuordnung. Das Limit beträgt zehn PDF-, JPEG- oder
PNG-Dateien mit 10 MiB pro Datei und 20 MiB gesamt.

ERPNext prüft zusätzlich Site, Gesellschaft, Beleg, Lieferant, Betrag,
Aufwandskonto und Dateiprüfsumme. Bereits vorhandene private Anhänge am
selben Beleg werden anhand des Inhalts bestätigt. Ein abgebrochener Transfer
kann mit derselben Aktion wiederholt werden. Sind einzelne Dateien bereits
angekommen, werden sie beim erneuten Abruf überprüft. Buchung und Zahlung
folgen ihren eigenen Fachabläufen. Auf dem öffentlichen DEV-Pilot
hat der private Upload-Endpunkt ein Nginx-Limit von 11 MiB. Die übrigen
öffentlichen ERPNext-Routen behalten 8 MiB. Der vorgeschaltete Proxy auf
dem Pi ist nur via Loopback erreichbar und verarbeitet bis zu 11 MiB.
Die HTTPS-Probe mit 9 MiB ergab HTTP 413 auf der allgemeinen Route
und HTTP 403 für einen Gast am Upload-Endpunkt. Ein nativer Frappe-Test
nahm PDF, JPEG, PNG und ein 10-MiB-PDF an. Beim erneuten Aufruf lag jede
Datei genau einmal privat am Beleg. Lieferanten- und Prüfwertabweichungen
wurden abgewiesen. Die Probe erzeugte keine Buchungen oder Zahlungen.
