# Paket9: automatische Teamplanung, 30.11.2026

Aktuelle Erweiterung07.12.2026: [saisonweite SFV-Uebernahme und App-Status](CLUBUNIO-SFV-SEASON-AUTOMATION-20261207.md). Der unten beschriebene gemeinsame56-Tage-Horizont gilt neu nur fuer Trainings; manuelle Uebernahme bleibt fuer Teams ohne Automatik.

## Stand und Gates

Implementiert, lokal gezielt getestet und am 30.11.2026 auf DEV migriert und
bereitgestellt. Auf DEV ist das Modul ausschliesslich fuer Mandant4 freigegeben;
alle bestehenden Mannschaften bleiben ohne Opt-in. Keine Termine fuer reale
Teams durch den Release erzeugt, keine Stage-/PROD-Aenderung. Ausserhalb dieser
expliziten DEV-Konfiguration global aus, Tenant-Allowlist standardmaessig leer:

- CLUBUNIO_AUTOMATIC_PLANNING_ENABLED=true nur fuer die freigegebene Instanz.
- CLUBUNIO_AUTOMATIC_PLANNING_TENANT_IDS=<kommagetrennte native Tenant-IDs>.
- Zusaetzlich Checkbox je TeamSeason notwendig. Bestehende und kopierte
  Zuordnungen erhalten kein Opt-in. Kein automatischer Rechtezuwachs.

configure(enabled=true), Resourcecheckbox und Runner pruefen beide Gates.
Abschalten bleibt auch bei ausgeschaltetem Gate ohne Sync-Rechte moeglich.
Gewoehnliche Off-Team-Saves erstellen keine Delegation und brauchen weder
Sync-Rechte noch eine vorzeitig vorhandene Konfigurationstabelle.

Scheduler, ProfileUi und Mannschaft-/Saison-Dossiers gemeinsam integriert.
Kein Refresh oder externer Testversand. Release-/Backup-/Cachebelege und
Rueckweg: [gemeinsame Auslieferung](CLUBUNIO-CLUB-REQUIREMENTS-20261130.md).

## UI und autorisierte Delegation

TeamSeasonResource integriert AutomaticTeamPlanningFields sowie transaktionale
create/edit-Aktionen. saveAssignment() ruft normale TeamAssignmentService-
Version-/Referenzpruefung und Opt-in in EINER Transaktion auf. Konfigurations-
konflikte rollen auch die normale Zuordnungsaenderung zurueck. Copy uebernimmt
keine Automatik. Gemeinsamer TeamAssignmentService bleibt unveraendert.

TeamSeasonsRelationManager bietet die separate Zeilenaktion automaticPlanning
in Team- und Saison-Dossiers. Sie verwendet dieselben Fields/Services, prueft
frisch teams.update, Ownerzugriff, Zugehoerigkeit zur Ownerrelation und Tenant.
Parent hat automaticPlanning in ProfileUi auf teams.update gemappt.
TeamSeasonResource.getRelations() enthaelt auf ausdruecklichen Auftrag zudem
TeamMaterialRelationManager; alle sieben bisherigen Relationen bleiben.

Aktivierender Benutzer delegiert ausschliesslich seine eigene Identitaet.
Konfiguration mit UUID, Payloadhash, erwarteter Revision und Audit. Frischer
Account, teams.update und planning create/update/sync samt konkretem Team
pro Batch; kein beliebiger Adminfallback, kein API-only-Ersatzkonto.
Explizite Absagen brauchen zusaetzlich frisches planning.cancel und Teamzugriff.
configure()/saveAssignment() laufen gezielt mit BackofficeReadContext::
withoutSnapshot; der vorherige Renderkontext wird wiederhergestellt, keine
globalen Modulcaches werden geloescht.

## Quellen, Identitaet und Schutz

- Rollierender Horizont 56 Tage ab heute, auf Saisonbeginn/-ende begrenzt,
  Transaktionen je 14 Tage. Maximal 90 Tage, Batch maximal 31 Tage und
  maximal 1000 Kandidaten. Keine komplette Saisongenerierung im Formular-POST.
- ActiveTrainingPlan liefert die aktuelle Sommer-/Winter-/Hallenperiode.
  Ausschliesslich eigene Slots/Ausnahmen/Areale laden, authoritative
  PitchPlanningProjection.occurs()/training() verwenden. KEIN entries() oder
  ready(), KEIN mandantenweiter Kalender-/Wettkampfabruf je Mannschaft.
- Eigene Areale gebuendelt laden; kein Area-Lookup je Wiederholung. Regulaere
  Slots ohne Signage-Szenarioflags sowie Hallentraining ohne field_id enthalten.
  Keine erfundene Platz-ID und keine Mutation von TrainingSlot-Modellen.
- Fehlende Trainingsperiode/Platzprojektion blockiert SFV nicht. SFV kommt aus
  lokalen sfv_schedule-Fakten und wird ueber SfvPlanningService.import()
  gespeichert. Keine refreshNow-/Provider-/HTTP-Aufrufe.
- Trainingsidentitaet training:<SlotID>:<Originaldatum>. Verschiebungen
  behalten denselben Event. SFV sfv:<MatchID> je TeamSeason, unabhaengig vom Datum.
- Shared Tenantlock, danach Settings-/Sourcelock; positive Revisionen und
  Quelleneindeutigkeit in der DB. Eventrevision UND kompletter Eventhash
  schuetzen manuelle Aenderungen auch bei Altpfaden ohne Revisionserhoehung.
- Bereits manuell/durch SfvReconcileService uebernommene SFV-MatchIDs werden
  nicht dupliziert oder ungefragt als automatisch gepflegt beansprucht.
- Manuelle/Legacy-Trainings am selben Mannschaftstag konservativ erhalten.
  Eindeutige Alttermine nur managed=false verknuepfen. Mehrdeutige Konflikte
  protected; manuelle Overrides frieren die Pflege ein.
- Positive Absagen ausschliesslich fuer bekannte, managed/unveraenderte Links:
  cancelled=true bei exakt SlotID+Originaldatum oder SFV-Quellzeile mit
  identischer SourceID/MatchID und Status abgesagt/annulliert.
  saveEvent(status=ABGESAGT) nutzt bestehende Fach-/Cancel-/Workflowlogik;
  Anwesenheiten, Eventidentitaet und sonstige Einstellungen bleiben erhalten.
- Keine Absage aus Abwesenheit, fehlendem Abruf, Loeschung, verschoben,
  deaktiviertem Slot oder Periodenwechsel. Solche aktiven Bestandslinks werden
  als review gezaehlt, nicht geaendert. Neue Trainings auf einem Tag mit einer
  verschwundenen alten Trainingsquelle werden ebenfalls geschuetzt.
- Wiederauftauchen einer Quelle stellt abgesagte Termine NICHT still wieder
  her. Restore und Konfliktloesung bleiben explizite Pruefung.
- Kein eigener Pushsender oder direkter Teilnahme-Schreibpfad. Vorhandene
  Fachservices/Audit/Nachrichten-Outbox; unveraenderte Quellen fuehren zu keinem
  saveEvent oder neuen Workflow. Abschalten loescht keine Daten.

## Command und Scheduler

Ohne Argumente/--all verweigert der Command den Lauf. Gezielt:

```text
php artisan clubunio:automatic-team-planning <tenant-id> <team-season-id>
php artisan clubunio:automatic-team-planning --all --limit=100
```

--all laedt maximal 100 gespeicherte aktive Opt-ins pro Aufruf, nur fuer
Allowlist-Tenants mit vorhandenen Tenant-/Team-/Saisonreferenzen und aktiven
TeamSeason/Team/Saison, deren Saison den Planungshorizont schneidet.
Das Schema besitzt keinen allgemeinen tenants.active-Schalter: bewusste
Instanz-/Tenant-Aktivierung erfolgt hier ueber Flag/Allowlist, danach frische
Mitgliedschafts-/Delegationspruefung.

Persistentes last_scanned_at priorisiert nie/am laengsten nicht gepruefte
Opt-ins; auch Fehler erhalten einen Versuchstimestamp. Kein fluechtiger
Cachecursor, kein Verhungern hinter den ersten 100. Jeder Teamlauf prueft
Konfiguration und delegierte Rechte erneut. Teamfehler lassen andere Teams
weiterlaufen. Der Parent hat anschliessend sanitisierte Fehlernachverfolgung
mit failure_id sowie Status und Exceptionklasse im Logger ergaenzt; interne
Tenant-/TeamSeason-IDs und Trace-ID machen Fehler nachvollziehbar. Keine rohen
Exceptionmeldungen, PII oder SQL-Payloads. Bei mindestens einem Fehler Exitcode 1.
Bereits abgeschlossene Teilbatches bleiben bestehen und werden idempotent
wieder aufgenommen.

Parent hat in routes/console.php eingerichtet:

```php
Schedule::command('clubunio:automatic-team-planning --all --limit=100')
    ->everyFifteenMinutes()->withoutOverlapping()
    ->when(fn () => config('automatic_planning.enabled', false));
```

Der echte Parent-Code kann eine explizite Lockablaufzeit verwenden.
Keine zusaetzliche Console-Route oder Jobregistrierung erforderlich.
Nach gespeichertem Opt-in erzeugt der naechste berechtigte Scan automatisch die
bevorstehenden Termine. Bei mehr als 100 Opt-ins verteilt sich die Abdeckung
fair auf weitere Laeufe. Kein echter Lauf gegen reale Mannschaften ausgefuehrt.

## Owner-DDL und Integrationshinweise

Eigene additive Migration:
database/clubunio/2026_11_30_020060_automatic_team_planning.php.
sql() liefert Offline-DDL. Drei Tabellen: automatic_team_planning_settings,
automatic_team_planning_sources, automatic_team_planning_events.
Composite Tenant-FKs, Source-/Command-Eindeutigkeit, Revisionen, REVOKE PUBLIC.
Keine Bestandsupdates/automatischen Aktivierungen, kein destruktives down().

WICHTIG: settings enthaelt seit der Fairnesshaertung zusaetzlich
last_scanned_at timestamptz. Vorbereitetes Owner-DDL VOR Ausfuehrung neu
kompilieren. Runtime benoetigt SELECT/INSERT/UPDATE plus neue Sequenzen nach
Parent-Ownerverfahren. Der Parent hat das finale DDL einschliesslich
last_scanned_at in der separaten nativen QA v2 erfolgreich geprueft; siehe
Nachweis unten. Kein DEV-Schreibzugriff durch diese QA.

Resource, Dossieraktion, Materialrelation, Scheduler und ProfileUi-Mapping
nicht doppelt verdrahten. Weitere gemeinsame Assignment-Aufrufer koennen
spaeter denselben eigenen Wrapper saveAssignment(actor,tenant,id,data) nutzen.
Ohne die drei automatic_planning_*-Formularfelder aendern sie kein Opt-in.

## Ausgefuehrte Tests

- Kombinierter Nachlauf: AutomaticTeamPlanningTest, ExpenseFiltersTest,
  ExpenseSeasonTeamCorrectionTest, MobileExpenseAttachmentsTest:
  39 Tests / 313 Assertions bestanden.
- Darunter Paket9 zuletzt: 21 Tests / 116 Assertions. Positive Training-/SFV-Absagen,
  frischer Cancelrechteentzug, Event-/Attendanceerhalt, manuelle Overrides,
  No-period-SFV, eigener Periodenfilter, eigener Quellenumfang trotz 200 fremden
  Slots, Horizontlimit, 101 Opt-ins/100er-Scan, sanitisierte Fehler, expliziter
  Commandmodus und Widerruf unter altem Renderkontext.
- Nur angehaengtes SQLite-:memory:-Schema. Planungsspeicher und SFV-Import in
  Runner-Tests gezielt gemockt; echte occurs()/training()-Fachprojektion fuer
  eigene Quellen geprueft, entries()/ready() explizit verboten.
- php tools/check-translations.php: DE/EN JSON plus eigene PHP-Gruppen gruen.
  PHP-Lint fuer eigene Laufzeitdateien/Command/Resource/Migration gruen.

## Native QA v2: Parent-Nachweis

Vom Parent am 30.11.2026 als PASS gemeldet, hier nicht selbst erneut ausgefuehrt:

- Datenbank: clubunio_requirements_qa_20261130_v2.
- Evidence-Verzeichnis: /root/clubunio-requirements-qa-20261130.Np6frYkH.
- Finale sechs Migrationen, 18 Tabellen und zwoelf Negativpruefungen: PASS.
- Finales DDL von 020060 einschliesslich last_scanned_at enthalten.
- Separate native QA-Datenbank; keine DEV-Schreibzugriffe.
- Zentrales ProfileUi-Mapping und Scheduler vom Parent bereits integriert.

Der abschliessende Automatiknachlauf prueft auch failure_id-/Loggerdiagnose
mit exakt freigegebener, datensparsamer Struktur und besteht mit 21 Tests /
116 Assertions. DEV-DDL einschliesslich last_scanned_at inzwischen angewendet,
Scheduler alle 15 Minuten registriert; vorhandene Opt-ins weiterhin null.

Noch offen beziehungsweise durch den obigen DDL-Nachweis nicht behauptet:
PostgreSQL-Lock-/Parallelabnahme und Real-Filament-
Create/Edit/Dossier-Roundtrip, native Workflow-/Push-Outbox-Abnahme,
SommerWinterwechsel/DST und grosse reale Saisonbestaende. Keine vollstaendige
oder Live-Abnahme behauptet. Fehlende Quellen/Restore bleiben bewusst Review;
eine komfortable Reviewoberflaeche ist noch nicht Teil dieses Pakets.
Angemeldete DEV-Sichtpruefung zudem durch Chrome-DNS-Aufloesung blockiert.

## Eigene Dateiliste

- app/ClubUnio/Services/AutomaticTeamPlanningService.php
- app/ClubUnio/Services/AutomaticTeamPlanningSources.php
- app/ClubUnio/Resources/AutomaticTeamPlanningFields.php
- app/ClubUnio/Resources/TeamSeasonResource.php
- app/ClubUnio/Resources/Relations/TeamSeasonsRelationManager.php
- app/Console/Commands/AutomaticTeamPlanningCommand.php
- config/automatic_planning.php
- database/clubunio/2026_11_30_020060_automatic_team_planning.php
- lang/de/automatic_planning.php, lang/en/automatic_planning.php
- tests/Feature/AutomaticTeamPlanningTest.php
- deploy/CLUBUNIO-AUTOMATIC-TEAM-PLANNING-20261130.md

Rueckweg: Flag/Allowlist ausschalten, vorhandene Termine/Teilnahmen und
Delegations-/Quellenhistorie erhalten. Keine Loeschmigration.
