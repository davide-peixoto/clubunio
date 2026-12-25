# Buchungsprobe am 25.12.2026

## Befund

Auf der unveränderten isolierten Kopie 253 blockierte die ERPNext-Validierung beim Erfassen einer Eingangsrechnung für eine Dienstleistung. Die permanente Lagerbuchhaltung ist aktiv, das Pflichtfeld Stock Received But Not Billed ist leer. Der Kontenplan hatte kein Konto dieses Typs. Eine Umwidmung vorhandener Konten wäre eine fachliche Entscheidung. Im ersten Durchlauf blieb die Firma unverändert. Die anschliessende Stage-Korrektur ist unten dokumentiert. Auf der Kopie 264 war das Feld bereits konfiguriert.

Nach temporärer Anlage eines separaten CHF-Verrechnungskontos unter der Gruppe 200 auf Kopie 253 bestanden die Buchungen dort und auf 264. Die Zahlen sind Differenzen zum jeweiligen Ausgangsstand der nativen ERPNext-Berichte für 2026. Alle synthetischen Belege verwenden eine Dienstleistung ohne Steuer und ohne Zahlung.

| Schritt | Aktiven | Fremdkapital | Vorläufiger Gewinn | Erfolgsrechnung | Passiven total |
| --- | ---: | ---: | ---: | ---: | ---: |
| Ausgangsrechnung CHF 125 und Eingangsrechnung CHF 45 | +125 | +45 | +80 | +80 | +125 |
| Verkaufsgutschrift und Einkaufsgutschrift in voller Höhe | 0 | 0 | 0 | 0 | 0 |
| Storno der Gutschriften und Originale | 0 | 0 | 0 | 0 | 0 |
| Transaktionsrollback | 0 | 0 | 0 | 0 | 0 |

Je Original und Gutschrift wurden Einreichung, Betrag und Soll/Haben geprüft. Beide isolierten Kopien sahen im parallelen Lauf über je zwölf Abfragen nur ihre eigenen Rechnungspositionen. Die Zeitfenster überlappten neun Sekunden. Die Testbelege waren noch nicht committed. Das ist eine Plausibilitätskontrolle der Datenkopien, kein Ersatz für die separaten API- und Rollenprüfungen. Ausführung als Administrator im Testcontainer. Kein Zahlungsverkehr, kein Versand und keine laufenden Webworker im Test.

## Reproduktion auf dem Stage-Pi

253 mit dem festen Namen cu-qa-book253 und den abgebildeten Stage-Images per bash up253.sh starten. Das Skript setzt eine freie private Laufzeitumgebung voraus. Der einzige Datenzugriff auf die laufende Site ist lesend. DB auf tmpfs, isolierter Redis und Bench teilen einen Netzwerkraum nur mit Loopback. 264 gemäss separater Wiederherstellungsprobe vorbereiten. Keine fremden Verzeichnisse oder produktiven Configs einbinden. Im Verzeichnis mit den Prüfdateien unter Bash je Kopie ausführen, für parallele Prüfung zeitgleich starten.

```bash
set -eo pipefail
cat init.py account253.py invoices.py | docker exec -i cu-qa-book253-web env/bin/python -
cat init.py account253.py invoices.py | docker exec -i qa264-booking env/bin/python -
## Nur auf einer isolierten Kopie von VOR der Kontoanlage ausführen
cat init.py account253.py reverse_test.py | docker exec -i cu-qa-book253-web env/bin/python -
```

Die 253-Probe wurde mit dem Korrekturmodul nochmals erfolgreich wiederholt. Die Anlage mit anschliessender Rücknahme ohne Buchung wurde getrennt getestet. Nach Abschluss nur die eigens erstellte Testumgebung per bash down253.sh entfernen. 264 wird durch das Recovery-Team bereinigt. Keine Sicherungen, Passwörter oder Laufzeitdaten ins Repository übernehmen.

## Erledigte Korrektur für Stage 253

Nach Sicherung und erfolgreicher Testwiederherstellung wurde in Stage 253 das freie CHF-Konto 2001 «Wareneingang ohne Rechnung» unter Gruppe 200 angelegt und als Standard zugeordnet. Das Hauptbuch blieb bei 3’891 Einträgen, davon null auf dem neuen Konto. Die frische Kopie bestand die Buchungsprobe mit der vorhandenen Zuordnung. Der Test verlangt nun ein aktives, passendes Konto und verwendet keine Ersatzkonfiguration. Die Wahl ist auf Stage beschränkt. Für andere Umgebungen bleibt die fachliche Freigabe erforderlich.

Ausgeführter Ablauf für den Einmalwechsel auf 253 bei gesicherter Site im autorisierten Frappe-Kontext mit account253.py. change(frappe, label, number) mit den bestätigten Angaben aufrufen. Keine QA-Bezeichnung übernehmen. Das Modul führt keinen Commit durch. Zuordnung, Typ, Gruppe, Währung und Differenz zum Sicherungsstand vor einem expliziten Commit prüfen. Bei Abweichungen sofort rollback. Anschliessend isolierte Buchungsprobe mit dem neuen Stand wiederholen.

Zur Rücknahme vor jeder Verwendung change(frappe, label, number, reverse=True) mit genau denselben Parametern ausführen und prüfen. Bereits verwendete Konten werden abgewiesen. Bei vorhandenem Buchungsverlauf die Finanzleitung einbeziehen und keine Belege löschen. Keine automatische Übertragung dieser Kontenwahl auf andere Vereine.
