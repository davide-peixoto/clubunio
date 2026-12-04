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
Neuer vollstaendiger GitHub-Lauf nach Push noch ausstehend.
Kein Runtime-/Schema-/Konfigurationsdeploy erforderlich; Migrationsstand des
lokalen Rechnungsagent-Ausbaus bleibt unveraendert.
