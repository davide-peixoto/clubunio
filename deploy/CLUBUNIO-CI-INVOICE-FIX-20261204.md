# Offline-CI: Rechnungstest und AHV-Projektion

Fehlerlauf47220514426, Commitbfc097e: ein fehlgeschlagener Test,2352 bestanden,
1296 Opt-in-Skips. Die Rechnungserlaubnispruefung erreicht im Mitgliederdossier
nun auch MemberAhvAccess. Dessen Berechtigungsprojektion nutzt PostgreSQL-JSONB;
die bewusst minimale SQLite-Rechnungsfixture bildet diesen Teil nicht ab.
Der Fehler ist lokal reproduziert: unrecognized token ':' beim JSONB-Ausdruck.

Nur im betroffenen Rechnungstest liefert ein eng begrenztes AHV-Double keine
AHV. Genau ein Aufruf mit dem richtigen Konto, Verein und Mitglied wird verlangt;
Antwort darf kein AHV-Feld enthalten. Rechnungsdetail, beide Listen, direkter
Zugriff und sofortiger Rechteentzug nach Rollenaenderung bleiben real geprueft.
Keine pauschale Ausnahme fuer die gesamte Testsuite, keine Skip-/Workflow-
Lockerung, kein Produktivcode oder Datenschutzrecht geaendert.
Die separaten AHV-Tests und nativen PostgreSQL-Abnahmen bleiben eigenstaendig.

Gezielte lokale Abnahme:99 Tests/2486 Assertions erfolgreich.
Vollstaendiger neuer GitHub-Lauf47225299514 (c8e38dc8):2356 bestanden,
1296 explizite Opt-in-Skips,148601 Assertions,0 Fehler;117,38 Sekunden.
Auch Platform owner checks47225299470 erfolgreich.
[Gruener Gesamtlauf](https://github.com/davide-peixoto/clubunio/actions/runs/47225299514).
Die alte Fehlermeldung zu bfc097e bleibt historisch; kein blosses Retry behauptet.
DEV/Stage/PROD benoetigen fuer diese reine Testkorrektur keinen Deploy.
