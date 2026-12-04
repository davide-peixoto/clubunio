# ClubUnio

Kanonischer lokaler Projektordner: C:\ClubUnio.
Das eigene Repository ist https://github.com/davide-peixoto/clubunio.git.
C:\Projects\SVS\backend\laravel ist nur eine Kompatibilitaets-Junction.
Keine zusaetzlichen Projektkopien dort oder in OneDrive erstellen.

Vor Arbeiten README.md, deploy/CLUBUNIO-ROADMAP.md und deploy/PI.md lesen.
Gemeinsamer SVS-Kontext bei Bedarf: C:\Projects\SVS\PROJECT-CONTEXT.md.
DEV, Stage und PROD bezeichnen in diesem Projekt immer ClubUnio-Instanzen.
PHPMaker und my.svsissach.ch nur beruecksichtigen, wenn der Benutzer sie
ausdruecklich erwaehnt. Die separaten PHPMaker-Quellen liegen unter
C:\Projects\SVS\backend. Nie ungefragt importieren oder Datenbanken auffrischen.

Die eigene ClubUnio-API ist seit 25.10.2026 freigegeben, siehe deploy/CLUBUNIO-API.md.
Flutter-Weiterentwicklung auf Basis der bestehenden SVS-App ist seit 26.10.2026
freigegeben; siehe deploy/CLUBUNIO-MOBILE.md. SaaS, Store-Veroeffentlichung und
Betriebsumstellungen bleiben ohne weitere Freigabe ausgeschlossen.
Keine echten Bankzahlungen.
Nach Releases Doku und Migrationsplan nachfuehren, gezielt testen, Commit&Sync.
Keine Secrets, .env-Dateien, Uploads, Laufzeitdateien oder vendor committen.
Vorhandene fremde Aenderungen erhalten und nicht pauschal mitcommitten.

## Verbindliche vollstaendige Pruefung vor jedem Push

Benutzervorgabe04.12.2026: Vor JEDEM Push die vollstaendigen Tests des
betroffenen Repositorys durchfuehren und alle Fehler beheben. Auch reine
Doku-Pushes sind eingeschlossen. Gezielte Einzeltests ersetzen den Gesamtlauf
nicht. Keine Pushes mit bekannten Fehlern, kein --no-verify und keine
abgeschwaechten Assertions/Skips, um einen Push zu ermoeglichen.

Backend: `python tools/pre-push-checks.py` prueft die Uebersetzungen und die
vollstaendige Offline-Regression wie GitHub (`php artisan test --compact`),
explizit mit SQLite-In-Memory und ausgeschalteten nativen Opt-ins. Der lokale
Git-Hook `.githooks/pre-push` ist mit `git config --local core.hooksPath .githooks`
zu aktivieren. Der Hook prueft jeden tatsaechlich gepushten Commit in einem
temporaeren isolierten Worktree unter storage/framework/testing, ausschliesslich
mit oeffentlicher .env.example und eigenen Dependencies. Laufende fremde
Aenderungen/private Konfiguration nie fuer eine Pushfreigabe verwenden.
Nach Aenderungen am geprueften Commit den Gesamtlauf wiederholen.
Native PostgreSQL-/Provider-/Releasepruefungen bleiben zusaetzlich erforderlich,
wo die Aenderung sie verlangt; keine Livezugriffe fuer einen Offline-Test.

Bei Mobile-Pushes gilt ebenfalls die vollstaendige Flutter-Testsuite sowie
die vorgeschriebene Analyse-/Sprachpruefung des Mobile-Repositorys. Ein gruener
GitHub-Lauf eines aelteren Commits ist kein Nachweis fuer neue Aenderungen.
Nach dem Push auch den neuen GitHub-Status kontrollieren und Fehler beheben.

## Verbindliche PROD-Releasepruefung

Vor jedem kuenftigen PROD-Release (auch Code-only, Daten-/Konfigurationspromotion
und RunCloud-Deployment) den SV-Sissach-Importvertrag im selben Release pruefen.
Verbindlicher Ablauf: deploy/CLUBUNIO-PROD-RELEASE-GATE.md und
tools/prod-release-svs-gate.py. Erst Release-Schema auf frischer PROD-Kopie
inspizieren, exakten geplanten Schema-/Runtime-Stand pruefen und versiegeln,
dann Delta-Merge/Wiederholung und lokale Fachdatenerhaltung testen. PROD-Deploy
ueber den geprueften Wrapper ausfuehren; er pinnt den Vertrag erst nach exaktem
Abgleich des tatsaechlichen Deployments. Kein direktes Nachziehen aus Live,
kein Abschalten der Delta-Guards. Nicht durch diesen Ablauf gedeckte Aenderungen
vor dem Deploy separat pruefen. RunCloud-Push allein ist kein Releaseverfahren.
Release-Beleg und Migrationsplan nachfuehren, Commit&Sync. PHPMaker bleibt nur
lesende Quelle des bereits freigegebenen Importpfads; keine neuen Providerjobs.

## Verbindliche Mehrsprachigkeit

Bei jeder neuen oder geaenderten Funktion alle aktivierten Sprachen aus
config/clubunio-languages.php beruecksichtigen; aktuell Deutsch und Englisch.
Sichtbare UI-Texte, Validierung, Barrierefreiheitslabels, Exporte und Nachrichten
ueber Uebersetzungsschluessel pflegen, keine neuen fest verdrahteten deutschen
Texte. Beide Kataloge und Platzhalter pruefen: php tools/check-translations.php.
Status-/Lookup-IDs, API-Schluessel, Berechtigungen und Benutzereingaben bleiben
sprachunabhaengig. Freitexte niemals automatisch ersetzen. Dynamische Templates
und Lookups brauchen getrennte Sprachvarianten mit dokumentiertem Fallback.
Neue Sprache erst aktivieren, wenn ihre Kataloge und betroffenen Ablaufe getestet
sind. Stand und offene Bestandsuebersetzungen: deploy/CLUBUNIO-LANGUAGES.md.
