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

Gezielte lokale Abnahme und neuer vollstaendiger GitHub-Lauf folgen unten.
DEV/Stage/PROD benoetigen fuer diese reine Testkorrektur keinen Deploy.
