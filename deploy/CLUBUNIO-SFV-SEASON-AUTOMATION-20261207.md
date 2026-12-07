# Saisonweite automatische SFV-Uebernahme (07.12.2026)

Die bestehende Teamautomatik trennt die Horizonte: Trainings bleiben bei
`automatic_planning.horizon_days` (Standard56, maximal90 Tage). Bereits bekannte
SFV-Spiele werden zusaetzlich bis zum Ende der zugeordneten aktiven Saison
beruecksichtigt. Beispiel: am07.12.2026 werden auch Februar2027-Spiele der
Saison2026/2027 verarbeitet; Trainings werden dadurch nicht bis Sommer erzeugt.

Nur lokale SFV-Fakten, keine Provideranfragen im Runner oder beim App-Laden.
Der bestehende SFV-Quellenabruf bleibt getrennt. Er kann nur Spiele bereitstellen,
die vom SFV schon geliefert wurden; dies garantiert keine noch unbekannten
Saisonspiele. Auf PROD lief der Quellenabruf bei der Diagnose alle sechs Stunden,
die Teamautomatik alle15Minuten. Kein Timer-/Konfigurationswechsel in diesem Paket.

## Verarbeitung und Schutz

Zusaetzlich zum Trainingsfenster werden nur Datumsfenster mit eigenen bekannten
SFV-Fakten oder eigenen verwalteten SFV-Bestandsterminen geladen. Fenster maximal
batch_days (Standard14, maximal31); je Quellen-/Bestandsabfrage maximal1000
Eintraege, Ueberschreitung ist ein Fehler statt stiller Abschneidung. Auch alte
Termindaten bleiben zur Erkennung verschobener/fehlender Quellen beruecksichtigt.
Eine bekannte Verschiebung innerhalb der Saison zaehlt nicht als verschwundene
Quelle im alten Datumsfenster. Keine Trainingsprojektion in den Zusatzfenstern.

Flag, Tenant-Allowlist und Team-Opt-in bleiben Voraussetzung. Keine Aktivierung
weiterer Teams, keine Ersatzdelegation: jeder Batch prueft Account und konkrete
Teamrechte frisch unter dem bisherigen Lock. Eventhash/-revision schuetzen
manuelle Aenderungen. Stabile SFV-Matchidentitaet erhaelt Termin und Anwesenheiten
bei Verschiebungen; Wiederholungen erzeugen keine Duplikate. Positive Absagen
behalten die gesonderte Cancel-Rechtepruefung, fehlende Quellen loeschen nichts.

## Persoenlicher App-Vertrag

`GET .../planning/federation-matches` liefert zusaetzlich:

- `AutomaticPlanningEnabled`: effektives Instanz-/Tenant-Gate plus Team-Opt-in.
- `PlanningState`: `accepted`, `removed`, `pending`, `manual` oder `review`.

`pending` bedeutet noch nicht uebernommen, keine Erfolgsmeldung des Jobs.
`last_scanned_at` ist absichtlich kein Erfolgsnachweis. `review` bei fehlendem
Beginn, Vergangenheit, Datum ausserhalb der Team-Saison oder nicht regulaerem
SFV-Spielstatus. Solche Zeilen und automatische Pending-Zeilen erhalten kein
CanAccept. Bestehende POST-Rechte-/Revisions-/Removed-Pruefungen bleiben erhalten;
der bisherige manuelle Bestaetigungspfad bleibt fuer Teams ohne Automatik bestehen.
Datenzugriff bleibt persoenlich, mandanten- und teamgebunden; kein Adminfallback.

App: Tab heisst SFV-Status, startet mit Alle und zeigt Erklaerung, Uebernahmestand,
wartende Automatik oder Pruefhinweis. Automatische offene Zeilen haben keinen
routinemaessigen Uebernehmen-Button. Alter Server ohne beide Zusatzfelder behaelt
den bisherigen manuellen Ablauf. Teilweise/ungueltige neue Metadaten werden
abgelehnt. Alle neuen Apptexte lokal DE/EN/FR/IT/PT.

## Abnahme und Auslieferungsgrenze

SQLite-Vertraege fuer saisonweite Uebernahme, Trainingsgrenze, Saisongrenze,
Mandanten-/Teamquelle, Verschiebung mit Anwesenheitserhalt, manuelle Overrides,
Wiederholung, maximale Quellenmenge und Mobile-Status/Gates. Flutter prueft den
alten manuellen Ablauf, strenge Metadatenvalidierung und Pending-/Pruefkarten
in allen fuenf Sprachen auf320px sowie Navigation und Team-/Revisionsidentitaet.
Vollstaendige isolierte Repositorytests und exakte GitHub-Commitpruefung vor/nach
jedem Push bleiben verbindlich.

Quellcodepaket, keine Migration, kein Opt-in-/Provider-/Timerwechsel. Server-
Deployment ist damit nicht behauptet; ein PROD-Release benoetigt das verbindliche
PROD-Importgate und native Kopieabnahme. Die App-Anzeige benoetigt einen neuen
nativen Build. Keine Storeeinreichung oder Updatekatalogaktivierung.
