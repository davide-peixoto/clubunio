# ClubUnio-Finanzpaket für DEV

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
| Offene Belege in Quelle und Ziel | `kind` (`receivable` oder `payable`), `source_id`, `account`, `party`, `document_number`, `document_date`, `due_date`, `outstanding_cents`, `total_cents`. Ursprüngliche `payment_reference` gegebenenfalls als String. Gutschriften tragen ein negatives Vorzeichen. |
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

Der Plan gibt IDs und Geschäftsdaten auf der Standardausgabe aus. Für reale
Auszüge die Ausgabe in einem geschützten Arbeitsbereich halten. Eine spätere
native Importfunktion muss den aktuellen Zielstand und verbindliche
Zielbelegtypen nochmals prüfen.

Für eine abgeschlossene Migration fehlen hier noch die automatisierten
Quell- und Zielauszüge, Originaldateien sowie die tatsächliche Buchung und
der Anbieterwechsel. Der Operator erstellt die Auszüge für diesen Test
unabhängig voneinander. Ein passender JSON-Abgleich allein stellt keine
Vollständigkeit von Bexio oder ERPNext fest.
