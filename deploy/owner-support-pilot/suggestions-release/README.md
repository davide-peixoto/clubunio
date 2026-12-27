# Artikelvorschläge und Assistenz · Code-Release

Die Werkzeuge aus dem Projektstamm starten. Vorgänger ist
`b5ca0e2389def1264afae79914660991f5e1cbb9`. Es gibt keine Migration,
keine Änderung an einer Modellkonfiguration und keinen Test mit einem
externen KI-Dienst.

## DEV und Stage

```powershell
$pilot = 'deploy/owner-support-pilot/suggestions-release/pilot.py'
py -3.12 -B $pilot dev check
py -3.12 -B $pilot dev apply
py -3.12 -B $pilot dev verify
py -3.12 -B $pilot stage check
py -3.12 -B $pilot stage apply
py -3.12 -B $pilot stage verify
py -3.12 -B $pilot prod check
```

Bei einem Fehler anhalten. `check` liest ausschliesslich den Vorgänger.
`apply` und `verify` sind auf die beiden Testinstanzen beschränkt.
Der bekannte Pilotablauf sichert die Vorgänger im jeweiligen privaten Ordner
`/root/clubunio-releases/owner-suggestions-20261226/app-<env>/before-*`.
Bei einer fehlgeschlagenen Probe nimmt er nur unverändert übernommene
Dateien anhand ihrer Hashes zurück.

## PROD

Den vollständigen geprüften Commit mit
`py -3.12 -B deploy/owner-support-pilot/suggestions-release/build.py COMMIT --stage`
privat bereitstellen. Das Paket prüft die PROD-Vorgängerversion, die
Abgrenzung zu Pilotfunktionen und die PHP- und Blade-Syntax. Beide SQL-Pfade
sind `null`. Den ausgegebenen Plan gemäss
[PROD-Gate](../../CLUBUNIO-PROD-RELEASE-GATE.md) mit `inspect` auf einer
frischen Kopie prüfen. Unverändertes Schema, keine Datenänderungen und
keine Abweichungen der geschützten Laufzeit bestätigen. Den so geprüften
Schemahash in `expected_schema_sha256` eintragen und den versiegelten Plan
erneut mit `check` prüfen. Erst bei erfolgreicher Abnahme den identischen
Plan über `apply` aktivieren. Im privaten Paketordner `python3 owner.py verify`
ausführen und die HTTP-Antworten prüfen. Beleg und Migrationsplan nachführen.

Die native Leseprobe führt die Suche und den Assistenten innerhalb einer
schreibgeschützten Transaktion für jeden veröffentlichten Titel aus.
Sie erwartet je Sprache 82 Web- und 46 App-Anleitungen. Sie prüft alle
Vorschläge gegen den jeweils aktuellen Sprachbestand, einschliesslich
der ersten Quelle, Revision und Sprungadresse. Unbekannte Themen dürfen
keine Quelle vortäuschen. Produktive Tickets und Rollen bleiben unverändert.

Für die spätere Rücknahme die Hashes der neun Dateien gegen `manifest.json`
prüfen. Die fünf Vorgänger aus `before/` wiederherstellen und die vier neuen
Dateien ausschliesslich bei unverändertem Hash zurücknehmen. In PROD jeden
Rückweg in einem neuen versiegelten Plan über das Gate abnehmen.
