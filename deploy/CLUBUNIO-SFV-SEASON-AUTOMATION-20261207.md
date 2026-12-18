# Saisonweite automatische SFV-Uebernahme (07.12.2026)

Dieser Bericht dokumentiert den damaligen Release. Der aktuelle Ablauf nutzt
ClubUnio-PROD-Daten. [Aktueller Releaseablauf](CLUBUNIO-PROD-RELEASE-GATE.md).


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

Backend auf DEV, Stage und PROD ausgerollt (siehe Releasebeleg unten). Keine
Schema-/Konfigurationsmigration und kein Opt-in-/Provider-/Timerwechsel. Die
neue App-Anzeige benoetigt weiterhin einen neuen nativen Build. Keine
Storeeinreichung oder Updatekatalogaktivierung.


## Auslieferung auf DEV, Stage und PROD (07.12.2026)

Fachcode aus `4b5e7218b1f9e4ef2351a48f0de43ed52b8f6954`: drei eng begrenzte
PHP-Dateien plus nativer CLI-Pruefer. Native Namespacevarianten per Dreiwegmerge
erhalten; Fachdateien und Pruefer auf allen drei Instanzen identisch. Keine
Promotion weiterer Entwicklungen. Konfiguration, Mandanten-Allowlist,
Team-Opt-ins, delegierte Konten und Composerstand blieben unveraendert.
Dateimetadaten und POSIX-ACLs erhalten, Lesbarkeit/Bootstrap unter dem jeweiligen
App-Benutzer und FPM-Neuladen bestaetigt. Vorherbilder bleiben root-privat.

Je20 native Rollbackchecks auf DEV/Stage/PROD: nahe Trainings und fernes SFV-Spiel,
Saisongrenze, unveraenderter Trainingshorizont, Wiederholung DE/EN, Verschiebung
mit identischem Termin und unveraenderter Anwesenheit, manuelle Aenderung,
Entfernen, sofortiger Entzug delegierter Rechte und keine Ausgangsnachrichten.
Testkonten/Dossiers/Termine wurden vollstaendig zurueckgerollt. Der Pruefer
benoetigt keine PHPUnit-Abhaengigkeit auf den Produktivservern.

Zusaetzlich20 Fachchecks vor PROD auf einer frischen, ACL-erhaltend restaurierten
PROD-Kopie mit exakt den geplanten Dateien. Der App-Login darf absichtlich nur
auf die echte Instanz zugreifen; fuer die Kopie wurde die bestehende private
Deploy-Verbindung verwendet und vor allen Fachschreibzugriffen `SET ROLE` auf
die eingeschraenkte App-Rolle gesetzt. Datenbankidentitaet und effektive Rolle
wurden vor und nach den Fachtests geprueft. Die anschliessende Liveabnahme lief
unter dem tatsaechlichen App-Betriebssystembenutzer und App-Datenbanklogin.
Keine HBA-/Rollen-/Authentifizierungsregeln geaendert. Kopien/Temporaerdateien
entfernt. Fruehe Verbindungs-/Prueferprobleme stoppten beziehungsweise rollten
den Dateinachzug zurueck; die Schutzpruefungen wurden beibehalten.

PROD-Release-Gate `6c2cf1226c6a47ba835e5332e177a748`, Apply
`f805c75aea2a433393c35ae2ae3b119b`: inspect, Schema-Seal, eigenstaendige
Kopiepruefung und erneut pruefendes apply erfolgreich.273 native
Erhaltungschecks, keine Runtime-Baselineabweichung, Wiederholung0Writes.
Schema unveraendert bei192 Migrationen und SHA256
`2c27ea69429a43833bbc55b8cbdf1f4f7aa6a91d3efdc58630016c7c183865f1`.
Der Kopiemerge (6 Inserts/178 Updates) blieb ausschliesslich auf den Kopien;
kein Live-Deltaimport. Frischen Quellsnapshot nur ueber den bestehenden lesenden
Exportpfad erstellt. Direkter PROD-Aufruf ohne Wrapper-Ticket wurde vor jeder
Aenderung abgewiesen. Der Importvertrag ist an den geprueften Stand gebunden.

Der regulare bestehende PROD-Planungsdienst mit `--without-notifications` wurde
zur Funktionsabnahme ausgefuehrt:28 Teams,27 neue Termine,377 unveraendert,
12 geschuetzte Kandidaten,0 Fehler/Prueffaelle. Wiederholung:0 neue/geaenderte
Termine,404 unveraendert,12 geschuetzt. SFV-Spiele4410294 (06.02.2027,
TeamSeason821) und4415857 (13.02.2027,835) haben jeweils genau einen aktiven
Termin. Diese regulaeren Planungsdaten bleiben erhalten; keine Rundmail/Push-
Erzeugung durch den stummen Planungslauf. Die Timerdefinitionen blieben erhalten.

HTTPS: `/up` auf allen drei Instanzen200, anonyme persoenliche SFV-Route401.
Keine nativen App-Builds, Stores oder Updatekataloge geaendert. Fuer den neuen
Tabnamen/die Statuskarten bleibt der neue App-Build erforderlich; die
serverseitige saisonweite Uebernahme arbeitet bereits mit bestehenden Builds.

Belege: [DEV](evidence/sfv-season-release-20261207/dev-deploy.json),
[Stage](evidence/sfv-season-release-20261207/stage-deploy.json),
[Live-/PROD-Abnahme](evidence/sfv-season-release-20261207/live-verification.json),
[Kopie-Fachtest](evidence/sfv-season-release-20261207/prod-copy.json),
[Kopie-Vertrag](evidence/sfv-season-release-20261207/prod-check-summary.json),
[erster Planungslauf](evidence/sfv-season-release-20261207/prod-planning-first.json),
[Wiederholung](evidence/sfv-season-release-20261207/prod-planning-repeat.json).

## Operator und Rueckweg

`tools/build-sfv-season-release.py <dev|stage|prod> <gepruefter-Commit>` bereitet
nur dieses Dateipaket mit exakten Vorherhashes vor. `tools/sfv-season-release.py`
steuert den nativen Owner; `prod deploy` ist ausgeschlossen. PROD verlangt
`copy`, `make`, `inspect`, Schema-Review/`seal`, `check`, `apply` ueber den
bestehenden Gate-Wrapper. Der Aufruf `prod deny-direct` prueft die Ticketsperre.
Lange Gatepruefungen haben ein laengeres Abfragezeitlimit; ein lokaler SSH-Timeout
rechtfertigt keinen parallelen Wiederholungslauf. Vor Fortsetzung den laufenden
Serverprozess/Nachweis kontrollieren. `tools/collect-sfv-season-release.py`
sammelt begrenzte nichtpersoenliche Belege; `--run-planning` startet nur den
geprueften bestehenden stummen PROD-Planungsdienst, keinen SFV-Providerabruf.

Ownerfehler stellen ausschliesslich eigene Quelldateien aus den jeweiligen
Vorherbildern wieder her. Ruecknahme eines erfolgreich aktivierten Releases
braucht ein neues geprueftes Paket/Gate; keine Datenbankruecksicherung und kein
Zuruecksetzen von Feld-/Importbaselines. Bereits regulaer angelegte Termine,
Anwesenheiten und Benutzerbearbeitungen nicht loeschen. Gemeinsamer
[PROD-Releaseablauf](CLUBUNIO-PROD-RELEASE-GATE.md) bleibt verbindlich.
