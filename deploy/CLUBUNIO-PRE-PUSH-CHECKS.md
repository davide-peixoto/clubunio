# Vollstaendige Tests vor jedem Push

Benutzervorgabe04.12.2026: kein Push vor erfolgreichem vollstaendigem Testlauf,
auch bei reinen Dokumentationsaenderungen. Bekannte Fehler zuerst beheben.

Im Backend versionierter Hook .githooks/pre-push, lokal aktiviert durch:

    git config --local core.hooksPath .githooks

Jeder Push fuehrt tools/pre-push-checks.py aus: DE/EN-Katalogpruefung und
vollstaendiges `php artisan test --compact`, mit expliziten Offline-Variablen
wie im GitHub-Workflow. SQLite-In-Memory, Array-Cache/-Sessions/-Mail,
synchrone Queue, PostgreSQL-/Owner-Opt-ins ausgeschaltet. Kein Live-Deploy,
keine echten Provideranfragen oder Migration durch die Pushvorbereitung.

Fehlende Werkzeuge, Fehler, vorhandener Configcache oder Aenderungen an HEAD/
getrackten Quellen waehrend des Laufs stoppen den Push. Keine Erfolgscaches,
kein Verkuerzen auf betroffene Tests, kein --no-verify. Vorhandene native
Opt-in-Skips bleiben ausdrueckliche separate Abnahmen, keine bestaetigte
PostgreSQL-/Providerfreigabe. Fachlich erforderliche Zusatzpruefungen bleiben.

core.hooksPath ist lokale Git-Konfiguration und muss in weiteren Checkouts
ebenfalls gesetzt werden. AGENTS.md verlangt den Gesamtlauf unabhaengig vom
Hook; Mobile-Pushes verlangen ihre eigene volle Flutter-Abnahme. GitHub bleibt
die zusaetzliche Linux-Pruefung. Plattformunterschiede sind weiter moeglich;
ein lokaler Erfolg garantiert nicht den Erfolg jeder externen Umgebung.

Kein Runtime-/Schema-/Konfigurationsrelease auf DEV, Stage oder PROD.
