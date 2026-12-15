# Bexio-Originalarchiv und Stichtagsvergleich

Der Offline-Prüfer verarbeitet zwei vollständige normalisierte Bexio-Auszüge
derselben Firma und desselben Stichtags. Jeder Auszug besteht aus
`manifest.json` und dem Verzeichnis `pdf` mit den unveränderten
Originaldateien. Die Quell-ID bleibt als Zeichenfolge erhalten und wird
zusammen mit der Belegart abgeglichen. Die SHA-256-Werte der beiden
Manifestdateien stammen aus dem dokumentierten Export.

Jedes Manifest enthält `version` (1), `provider` (`bexio`), `tenant_id`,
`source_company` (unveränderliche ID der Firma), `cutoff` als ISO-Datum,
`observed_at` als UTC-Zeitstempel `YYYY-MM-DDTHH:MM:SSZ`, `counts` und
`documents`. `counts` enthält die Anzahl Dokumente und PDFs sowie die Summe
der PDF-Bytes unter `documents`, `pdfs` und `pdf_bytes`.

| Feld pro Dokument | Wert |
| --- | --- |
| `kind`, `source_id`, `number` | `invoice`, `credit_note` oder `supplier_bill`, Quell-ID und Belegnummer als Zeichenfolgen |
| `document_date`, `modified_at` | ISO-Belegdatum und UTC-Zeitstempel der letzten Änderung |
| `currency`, `status` | `CHF` und einer der Werte `draft`, `open`, `part_paid`, `paid`, `cancelled`, `unknown` |
| `total_cents`, `outstanding_cents` | Ganze Rappen, bei Gutschriften mit negativem Vorzeichen. Bei unbekanntem Restbetrag bleibt `outstanding_cents` leer (`null`). |
| `original` | `name` des PDFs im Verzeichnis `pdf`, `sha256` und `bytes` der Originaldatei. Der technische Dateiname verwendet Kleinbuchstaben, Ziffern, Bindestriche oder Unterstriche. |

```powershell
python -B deploy/erpnext-club-finance-dev/bexio_archive_verify.py baseline later --tenant 42 --company bu-4250 --baseline-sha256 $baselineHash --current-sha256 $currentHash
```

Der Prüfer kontrolliert Firmenzuordnung, Reihenfolge der Exportzeitpunkte,
Anzahl, Pfade und Datei-Hashes. Er erfasst fehlende und neue Belege,
Änderungen an Originaldateien, Zahlstatus und Saldo, unklare
Änderungszeitpunkte sowie unbekannte oder widersprüchliche Zustände. Der
Bericht nennt bei Abweichungen die Zeilen in den beiden Manifesten. Exitcode
0 bedeutet verifiziert ohne Auffälligkeiten, 1 verifiziert mit
Prüfbedarf, 2 ungültiger Auszug. Alle Dateien bleiben am ursprünglichen
Speicherort.

Der Abgleich deckt die gelieferten PDF-Originale und Dokumentwerte ab.
Echte Firmenexporte, separate Zahlungs- und Buchungsjournaldateien sowie
deren Vollständigkeitsabnahme sind eigene Schritte vor einer Umschaltung.

Die DEV-Probe mit einem synthetischen Original aus «SVS Api Test» zeigte bei
zwei API-Abrufen dieselben Rechnungsfelder und zwei pixelgleiche Seiten.
Die PDF-Erstellzeit und die Dateiprüfsumme änderten sich. Eine Abweichung der
Prüfsumme belegt daher nur andere Dateibytes. Der Bericht meldet sie getrennt
von einer Belegänderung ohne bestätigten Zeitpunkt. Beide Originale
aufbewahren und Dateiänderungen getrennt von Rechnungsdaten beurteilen. Der
Antwortwert `updated_at` des Testbelegs enthielt keinen Zeitzonenoffset.
Für die Manifestnormalisierung muss die Quellzeitzone aus dem Exportvertrag
eindeutig belegt sein. [Bexio-Rechnungs-API](https://docs.bexio.com/#operation/v2ShowInvoice)
