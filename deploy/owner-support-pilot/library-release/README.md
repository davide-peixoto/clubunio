# Erstauslieferung der zentralen Anleitungssammlung

Diese Migration übernimmt je Sprache 82 Web- und 46 App-Anleitungen aus dem bereits
veröffentlichten Katalog. Sie verändert keine Vereinsartikel. Die erste Revision
behält den Veröffentlichungsstatus. Die Tests vergleichen den Erststand vor
späteren redaktionellen Änderungen.

## DEV und Stage

Im Projektstamm zuerst DEV, danach Stage mit derselben Dateifassung prüfen.
Jede Phase einzeln aufrufen und bei Fehler abbrechen.

```powershell
py -3.12 -B deploy/owner-support-pilot/library-release/pilot.py dev check
py -3.12 -B deploy/owner-support-pilot/library-release/pilot.py dev rehearse
py -3.12 -B deploy/owner-support-pilot/library-release/pilot.py dev install
py -3.12 -B deploy/owner-support-pilot/library-release/pilot.py dev apply
py -3.12 -B deploy/owner-support-pilot/library-release/pilot.py dev verify
py -3.12 -B deploy/owner-support-pilot/library-release/pilot.py dev rollback-check
```

Für Stage `dev` durch `stage` ersetzen. `check` prüft acht native Vorgänger
und fünf freie Zielpfade. `rehearse` testet DDL, Seed und Rechte innerhalb
einer zurückgerollten Transaktion. `install` übernimmt das Schema und den
Seed einmalig. `apply` sichert die Dateien und aktiviert sie mit Leseprobe.
`verify` wiederholt die Hash- und Inhaltsprüfung. `rollback-check` nimmt je
Sprache und Oberfläche innerhalb einer Transaktion die Login-Anleitung zurück,
prüft den Ausschluss aus Katalog und Suche und bestätigt den unveränderten
Bestand nach dem Rollback. Private Belege liegen auf dem Anwendungsserver unter
`/root/clubunio-releases/owner-library-20261226/app-{dev,stage}/`.

## PROD

1. Nach erfolgreicher Abnahme und vollständigem Testlauf aus dem Projektstamm
   `py -3.12 -B deploy/owner-support-pilot/library-release/build.py COMMIT`
   mit vollständiger Commit-ID ausführen. Der Builder prüft Generator und
   Sprachquellen gegen den Commit sowie die SQL-Ausgabe gegen die geprüfte
   SHA-256. Die native Fassung berücksichtigt das fehlende Head-Stack-Element
   auf Stage und PROD sowie die Pilotfunktionen, die nur auf DEV und Stage
   existieren. Die Ersetzung der Pilotabschnitte nutzt den Vorgänger
   [kb-prod/build.py](../kb-prod/build.py). Abweichungen stoppen den Build.
2. Mit `--stage` das private Paket auf dem VPS bereitstellen. Der Befehl prüft
   die PROD-Vorgänger, PHP-Syntax und Blade-Kompilierung. Anschliessend den
   [Releaseplan über das Gate](../../CLUBUNIO-PROD-RELEASE-GATE.md) mit
   `inspect` auf einer frischen Kopie prüfen. Erwartet wird nur die neue Tabelle
   `clubunio.help_library` mit ihren Constraints und Indizes. Die Migration
   prüft die 256 Datensätze beidseitig per `EXCEPT ALL`. Die Prüfung muss
   für alle bisherigen Tabellen unveränderte Daten bestätigen.
3. Den geprüften Schemahash als `expected_schema_sha256` im privaten Plan
   ergänzen, dann `check` auf einer weiteren frischen Kopie durchführen. Nur
   nach erfolgreicher Abnahme den identischen Plan durch das Gate mit `apply`
   aktivieren. Der Owner-Befehl erfordert das Ticket des Gates.
4. Im privaten Paketordner `python3 owner.py verify` ausführen, HTTPS prüfen
   und Beleg sowie Migrationsplan fortschreiben. Die Leseprobe vergleicht
   alle vier Kataloge gegen die Vorgängerimplementierung aus `a802d765`,
   einschliesslich Reihenfolge, FAQ-Texten und Medien. Sie prüft ausserdem
   Suche, Modulverweise und die Darstellung der Redaktion in beiden Sprachen.

Bei Fehlern während der Dateiaktivierung werden nur Dateien mit passendem
Auslieferungshash zurückgenommen. Die additive Tabelle bleibt nach dem
SQL-Commit erhalten. Vor einer erneuten Auslieferung den tatsächlichen Stand
und die Gate-Belege abgleichen. Eine spätere Rücknahme in PROD benötigt
einen neuen geprüften Plan mit den Vorgängern aus `before/` und den fünf
neuen Dateien aus dem Manifest. Redaktionelle Inhalte erhalten.
