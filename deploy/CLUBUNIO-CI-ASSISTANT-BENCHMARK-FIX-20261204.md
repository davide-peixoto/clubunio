# Offline-CI: Benchmark nach Rechnungsagent-Erweiterung

GitHub-Lauf47331300142 zum neuen Commit108261ad: ein fehlgeschlagener
AssistantBenchmarkTest,2454 Tests bestanden,1296 explizite Opt-in-Skips.
Die produktiven Assistant-Anweisungen enthalten seit diesem Commit zusaetzliche
Beitrags-/Saison-, Entwurfs- und Bexio-Sicherheitsregeln. Der eigenstaendige
Benchmark-Vergleichstext war noch auf dem vorherigen Stand. Lokal reproduziert.

Benchmark um exakt diese beiden Anweisungen ergaenzt; der strikte Vergleich in
DE/EN bleibt erhalten. Der Test prueft pro Sprache nun auch Anzahl und Ziel
der synthetischen Requests und vergleicht die Anweisungen direkt mit lesbarem
PHPUnit-Textdiff. Die bisherige assertSent-Bedingung hatte einen vorhandenen
Request mit abweichendem Text irrefuehrend als fehlenden Request gemeldet.
Keine Lockerung oder Abschaltung des Abgleichs; keine echten Provideraufrufe.
Produktivcode, Datenschutz, Freigaben, Rechnungen und Instanzen unveraendert.

3082 DE/EN-Katalogschluessel erfolgreich geprueft. Gezielte Assistant-Abnahme:
125 Tests bestanden,1782 Assertions,47 explizite Opt-in-Skips,0 Fehler.
Vollstaendiger GitHub-Lauf47337401956 zu Korrekturcommit13b71ee0 erfolgreich:
2455 Tests bestanden,149374 Assertions,1296 explizite Opt-in-Skips,0 Fehler,
136,03 Sekunden. Platform owner checks47337402252 ebenfalls erfolgreich.
[Gruener Gesamtlauf](https://github.com/davide-peixoto/clubunio/actions/runs/47337401956).
Kein Runtime-/Schema-/Konfigurationsdeploy erforderlich; Migrationsstand des
lokalen Rechnungsagent-Ausbaus bleibt unveraendert.
