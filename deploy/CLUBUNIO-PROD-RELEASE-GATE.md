# Verbindliche Releaseprüfung für ClubUnio PROD

ClubUnio PROD ist die Datenquelle für Releases. Die Prüfung erstellt ein
aktuelles PostgreSQL-Backup und stellt es in einer isolierten Datenbank wieder
her. PHPMaker dient bei Bedarf zum gezielten Nachschlagen fehlender Altdaten.

## Ablauf für jedes PROD-Release

1. Releaseartefakte, DDL und Argumentlisten der Owner-Kommandos unter
   `/root/clubunio-releases/RELEASE/` vorbereiten und per SHA-256 versiegeln.
   Native Prüfungen und Rückweg für das konkrete Paket dokumentieren.
2. `inspect` stellt das Backup wieder her und wendet die geplante DDL nur auf
   der Kopie an. Kandidatenschema und Änderungen an Bestandstabellen gegen
   den fachlichen Plan prüfen. Schemahash und gegebenenfalls die ausdrücklich
   geprüften Tabellen in den Plan aufnehmen.
3. `check` wiederholt die Probe mit einem aktuellen Backup. Es prüft den
   versiegelten Schemahash und die vorhandenen Zeilen in den ursprünglichen
   Spalten. Abweichungen sind nur für die geprüften Tabellen zulässig. Für
   bewusste Fachdateneingriffe ist zusätzlich die gezielte Abnahme im
   Owner-Verfahren erforderlich.
4. `apply` prüft erneut auf einer frischen Kopie. Anschliessend startet der
   Wrapper ausschliesslich die versiegelten Owner-Kommandos. Er bindet ihre
   Argumente und Skripthashes an ein kurzlebiges Ticket. Erst wenn Schema und
   geschützte Runtime auf PROD exakt dem Plan entsprechen, schreibt der
   Wrapper den neuen ClubUnio-Stand fest.
5. Funktions- und HTTPS-Abnahme durchführen und Release-Beleg und
   Migrationsplan nachführen. Datenänderungen durch Owner-Kommandos brauchen
   ihre eigene Kopieprobe und gezielte Live-Verifikation.

RunCloud ist der Auslieferungsweg für geprüfte Pakete. Die Freigabe erfolgt
durch das Gate. Bei bestehender Schema- oder Runtimeabweichung die Ursache
separat prüfen, bevor die nächste Freigabe erteilt wird.

```sh
gate=/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py
plan=/root/clubunio-releases/RELEASE/plan.json
python3 "$gate" inspect --plan "$plan"
python3 "$gate" check --plan "$plan"
python3 "$gate" apply --plan "$plan"
```

## Planformat

| Feld | Inhalt |
| --- | --- |
| `version` | `2` |
| `release_id`, `source_commit` | Neue 32-stellige Hex-ID und vollständiger Git-Commit |
| `gate_sha256`, `target` | Hash des installierten Gate-Skripts und `clubunio_prod` |
| `artifacts` | Absolute private Dateipfade und deren SHA-256 |
| `migration_sql`, `migration_live_sql` | Versiegelte Kopie- und Live-DDL, bei Releases ohne DDL beide `null` |
| `expected_schema_sha256` | Geprüfter Schemahash aus `inspect`, für `check` und `apply` erforderlich |
| `expected_data_changes` | Optionale Liste der bewusst veränderten Bestandstabellen. Standard ist eine leere Liste |
| `expected_runtime` | Vollständige Liste der geschützten Pfade und ihrer erwarteten SHA-256 |
| `commands` | Argumentarrays der versiegelten Owner-Kommandos |

Die DDL der Kopie muss der Live-DDL bis auf den Datenbanknamen entsprechen.
In der Kopie steht dafür `__CLUBUNIO_REHEARSAL_DATABASE__`. Die DDL muss die
Zieldatenbank mit `current_database()` prüfen. Der Schemahash umfasst Spalten,
Migrationshistorie, Constraints, Indizes, Trigger und Funktionen. Das Gate
erstellt und entfernt ausschliesslich seine eigene Rehearsal-Datenbank.

## Ausgangsstand, Belege und Rückweg

`/root/clubunio-svs-production/native-release-state.json` enthält den freigegebenen
Schemahash und die geschützten Runtime-Hashes. Bei der einmaligen Umstellung
werden die bisherigen freigegebenen Spalten, die Migrationsliste und alle
Runtime-Hashes zunächst mit der aktuellen ClubUnio-Instanz verglichen. Die neue
Baseline erhält den vollständigen Schemahash aus der überprüften Kopie.

`cycle.lock` verhindert konkurrierende Releases. Private Belege liegen unter
`/root/clubunio-svs-production/release-checks/RELEASE-ID/MODE-ID/`. Ein
Fehler vor dem Deployment hält den Release an. Bei einem Fehler nach dem
Deployment den dokumentierten Rückweg des Owner-Kommandos verwenden. Das Gate
bestätigt den neuen Ausgangsstand erst nach erfolgreicher Prüfung. Sicherungen
und mögliche Cleanup-Reste stehen im privaten Beleg.

Die alte PHPMaker-Automation bleibt ausser Betrieb. Ein allfälliger Zugriff
auf PHPMaker erfolgt separat für einen konkret benannten Altfall. Vorhandene
historische Importbelege und die bisherige Importversion dienen der
Nachvollziehbarkeit. Die neue Releaseprüfung aktualisiert nur die
ClubUnio-Baseline.

## Tests

`python tools/test-prod-release-svs-gate.py` und der GitHub-Workflow
`ClubUnio PROD release checks` prüfen Planvalidierung, Ticketgrenzen, DDL,
Datenerhaltung und Aktivierungsreihenfolge. Native Abnahme erfolgt mit einer
frisch wiederhergestellten PROD-Kopie.
