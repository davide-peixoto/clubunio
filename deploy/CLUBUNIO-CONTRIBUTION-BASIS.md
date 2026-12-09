# Paket 7: Beitragsbasis pro Verein und Saison

Stand: 30.11.2026. Lokal implementiert; isolierte native PostgreSQL-QA durch
den Parent erfolgreich gemeldet (Nachweis unten). Keine Auslieferung oder
DEV-/Stage-/PROD-Migration durch dieses Paket. Fachliche Aktivierung bleibt ausdruecklich opt-in je Verein
UND Saison. Keine bestehenden Vereine, Rechnungen oder Sprachkataloge
automatisch umgestellt. Mobile unveraendert: In `mobile/lib` wurde keine
Beitrags-Verwaltungsoberflaeche gefunden; Rechnungsansichten sind kein neuer
Beitragsprozess.

## Verhalten

- Ohne aktive `contribution_policies`-Zeile gilt unveraendert `birth_year`.
  Auch eine explizite Jahrgangsstrategie nutzt dieselben Regeln, Rundungen,
  Ergebnisse und denselben bisherigen Fingerprint. Jahrgang und Geschlecht
  sind nur bei dieser Strategie erforderlich.
- `team` waehlt den bestehenden Beitragspreis ueber den aktiven Tarif der
  Mannschaft/Saison (`team_season_id`). Der Bexio-Artikel des Preises wird wie
  bisher als `bexio_product_id` in den internen Rechnungsentwurf uebernommen.
  Keine Bexio-POSTs, Queueauftraege, Mails, Pushes oder Zahlungen.
- Genau eine aktive Mannschaft: ihr Tarif. Mehrere unterschiedliche aktive
  Mannschaften: ohne explizite `multiple_teams`-Regel Vorschaufehler, auch wenn
  alle Preise identisch sind. Mehrere Zuordnungen zu derselben Mannschaft
  zaehlen nicht als mehrere Mannschaften.
- `primary_team`: genau eine aktive Hauptmannschaft-Zuordnung fuer Mitglied
  und Saison erforderlich; sie muss zu den aktuell aktiven Spielerzuordnungen
  dieser Saison gehoeren. Nur deren Tarif ist relevant. Fehlende Tarife fuer
  andere Mannschaften blockieren diesen Modus nicht.
- `highest_contribution`: alle aktiven Mannschaften brauchen genau einen
  aktiven Tarif und einen aktiven Beitragspreis. Vergleich mit ganzzahligen
  Zehntausendsteln, vor der unveraenderten Rappenrundung. Gleichstand:
  kleinste `team_season_id`, damit auch das Bexio-Produkt reproduzierbar bleibt.
- Stets nur eine Beitragsposition pro Mitglied/Saison; alle noch ungebundenen
  aktiven Spielerzuordnungen werden mit derselben Position verknuepft.
- Ehren-/Freimitgliedschaft, Familienrabatt samt Deckelung und mehrdeutigen
  Familienzuordnungen, bestehende Beitrags-/Zuordnungskonflikte und der
  25er-Stapellauf bleiben erhalten.
- Neue Team-Fingerprints enthalten Saisonstrategie/Revision, Mehrfachteamregel,
  Mannschaftsliste, gewaehlten Tarif/Revision, Hauptmannschaft/Revision und
  die relevanten Preisgrundlagen. Sprache aendert den Fingerprint nicht.
  Vor jeder Entwurfserstellung erneute Rechte- und Grundlagenpruefung unter
  derselben bestehenden Mandanten-/Mitgliedssperre. Bestehende Rechnungen
  werden weder neu bewertet noch umgebunden.
- Wie im bisherigen Service wird fuer den idempotenten Erstellungsaufruf
  zuerst die aktuelle Vorschau validiert. Ist die Konfiguration inzwischen
  ungueltig, kann die Wiederholung deshalb einen Vorschaufehler liefern;
  sie aendert trotzdem niemals den bestehenden Beleg.

## Web und Sprache

Die bestehende Seite `ContributionPreview` erhaelt drei normale
Konfigurationsaktionen im bisherigen Filament-/Vereinsdesign:
`policy`, `teamRate`, `primaryTeam`. Saisonwahl laedt die vorhandene
Strategie; Mannschaft-/Mitgliedswahl laedt den vorhandenen Tarif bzw. die
Hauptmannschaft samt Revision. Eintraege werden bearbeitet/deaktiviert,
nicht geloescht. Eigene Ansichten/Routen oder ein zusaetzliches Appmodul
sind nicht erforderlich. Einzel- und Stapelvorschau zeigen die gewaehlte Basis
und im Teammodus die Mannschaft.

Texte: ausschliesslich neue PHP-Gruppen `lang/de/contribution_basis.php` und
`lang/en/contribution_basis.php`; bestehende JSON-Kataloge unveraendert.
Technische Schluessel `birth_year`, `team`, `primary_team`,
`highest_contribution` bleiben sprachunabhaengig. Bestehende freie Mannschafts-,
Saison- und Preisnamen bleiben unveraendert; keine automatische Uebersetzung
von Benutzereingaben. Keine neuen dynamischen Nachrichtentemplates oder
uebersetzungspflichtigen System-Lookupwerte. Der alte maschinenrelevante
`discount_reason`-Wert bleibt fuer die Fingerprint-Kompatibilitaet erhalten;
die Webanzeige lokalisiert ihn ueber den eigenen Katalog.

## Exakte Integration durch Hauptagent

Keine gemeinsamen Provider-, Routes-, PermissionCatalog-, README- oder
Roadmap-Dateien wurden von diesem Paket bearbeitet.

1. Migration `database/clubunio/2026_11_30_020030_contribution_basis.php`
   in den freigegebenen DEV-Owner-DDL-/Migrationsplan aufnehmen.
   `sql(): string` ist ohne ENV-/PDO-/Datenbankabfragen aufrufbar, liefert nur
   qualifiziertes DDL ohne DML oder Bindings. `up()` fuehrt nur
   `DB::connection('clubunio')->unprepared($this->sql())` aus. Kein SchemaBuilder.
2. Nach Sicherung nur als Schema-Owner ausfuehren, niemals mit dem Webkonto.
   Drei neue Tabellen: `clubora.contribution_policies`,
   `clubora.contribution_team_rates`, `clubora.contribution_primary_teams`.
   Zusaetzlicher eindeutiger Index
   `clubora.contribution_team_season_identity` auf
   `clubora.team_seasons(tenant_id,season_id,id)`. Keine Datenuebernahme.
   Zusammengesetzte Fremdschluessel sichern Mandant UND Saison am Team,
   Mandant am Mitglied und am Beitragspreis; eindeutige Konfigurationsidentitaet
   und positive Revisionen sind im DDL festgelegt.
3. Runtime-Rolle: `SELECT, INSERT, UPDATE` ausschliesslich auf die drei neuen
   Tabellen, `USAGE, SELECT` auf deren drei Identity-Sequenzen. Kein DELETE,
   kein Owner-/DDL-Recht, keine pauschalen Schema-/Tabellengrants.
4. In `App\ClubUnio\Resources\ProfileUi::actionAllowed()` VOR dem allgemeinen
   `actionFunction()`-Fallback diesen Sonderfall integrieren:

   ```php
   if ($component instanceof \App\ClubUnio\Pages\ContributionPreview
       && in_array($action->getName(), ['policy', 'teamRate', 'primaryTeam'], true)) {
       return self::allows('contributions', 'create')
           || self::allows('contributions', 'update');
   }
   ```

   Die Domain entscheidet weiterhin frisch anhand des vorhandenen Datensatzes
   zwischen `contributions.create` und `contributions.update`; Aktivwechsel
   benoetigen zusaetzlich `deactivate` bzw. `restore`. Der UI-Sonderfall vergibt
   keine Schreibrechte. Ohne diese Integration bleiben die neuen Aktionen fuer
   Profilkonten durch die zentrale Aktions-Allowlist blockiert.
5. Keine neue Serviceprovider-Bindung, Route, Modellpolicy-Registrierung,
   PermissionCatalog-Erweiterung oder Tenant-Relation erforderlich: Services
   werden automatisch aufgeloest; Pflege ausschliesslich auf bestehender
   `ContributionPreview`, direkte Servicepruefung ueber bestehendes Modulrecht.
   Die zwei vorhandenen Vorschauaktionen bleiben unveraendert registriert.
6. Erst nach DEV-Fach-/Browserabnahme die gewuenschte Saison explizit auf
   `team` setzen und Tarife/Mehrfachteamregel pflegen. Keine automatische
   Fortschreibung dieser Konfiguration in eine andere Saison. Bestehende
   Saisonplanung wird nicht um neue Kopierlogik erweitert.

## Dateien dieses Pakets

Neue Dateien:

- `app/ClubUnio/Models/ContributionPolicy.php`
- `app/ClubUnio/Models/ContributionTeamRate.php`
- `app/ClubUnio/Models/ContributionPrimaryTeam.php`
- `app/ClubUnio/Services/ContributionPolicyService.php`
- `app/ClubUnio/Resources/ContributionBasisActions.php`
- `database/clubunio/2026_11_30_020030_contribution_basis.php`
- `lang/de/contribution_basis.php`
- `lang/en/contribution_basis.php`
- `tests/Feature/ContributionBasisTest.php`
- `tests/Unit/ContributionBasisMigrationTest.php`
- `deploy/CLUBUNIO-CONTRIBUTION-BASIS.md`
- `deploy/check-club-requirements-ddl.sh`

Geaenderte Dateien:

- `app/ClubUnio/Services/ContributionInvoiceService.php`
- `app/ClubUnio/Services/ContributionBatchService.php`
- `app/ClubUnio/Pages/ContributionPreview.php`
- `resources/views/clubunio/contribution-preview.blade.php`

## Lokale Pruefung

`php vendor/phpunit/phpunit/phpunit tests/Feature/ContributionBasisTest.php tests/Unit/ContributionBasisMigrationTest.php`:
30 Tests, 360 Assertions gruen. Nur synthetische SQLite-In-Memory-Daten;
keine echten DB-Verbindungen, keine Migrationen gegen vorhandene Instanzen.
Die Domain-/Rechtepruefungen sind real; nur der allgemeine Backoffice-
Render-Snapshot wird in den zwei Filament-Harness-Tests ausgelassen, da sein
PostgreSQL-Schema-Wildcard-SQL nicht SQLite-kompatibel ist. Die Konfigurations-
Aktionen selbst, Zustandshooks, gespeicherte Werte, Revisionenkonflikte und
ungueltige Hauptmannschaftsauswahl sind geprueft. `mountedActionSchema0` wird
im geoeffneten Dialog explizit adressiert; nach Erfolg werden Datenbankwerte
und geschlossener Dialog bzw. Fehlerfreiheit geprueft.

Die Offline-DDL-Tests pruefen die Ausgabe und Schluesseldefinitionen, nicht die
Ausfuehrung auf PostgreSQL. Der Stapeltest deckt 25+1 Mitglieder und
wiederholte Erstellung ohne Doppelrechnung ab. HTTP/Mail sind in allen
Featuretests gesperrt/gefaket und ohne Sendungen geprueft.

`php tools/check-translations.php` wurde ohne Generator-/Sync-Option ausgefuehrt:
abschliessend gruen, 3075 DE/EN-Schluessel und 0 offene Literaltexte. Der erste
Lauf hatte fremde PHP-Gruppenschluessel aus dem parallelen Arbeitsstand gemeldet;
nach dessen Integration ist die gemeinsame Pruefung erfolgreich. Eigene
DE/EN-Schluessel und Platzhalter sind zusaetzlich separat gruen im obigen
Testlauf. Keine globalen Kataloge oder generierten Flutter-Dateien durch dieses
Paket geaendert.

`php -l` fuer die 13 PHP-Dateien dieses Pakets erfolgreich, kein appweiter
Lint. Pint ebenfalls ausschliesslich fuer diese 13 Dateien verwendet.

Die anschliessende separate Integrationspruefung gegen den vom Parent
erweiterten `ModulePermissionService`/`ProfileUi` bestand 40 isolierte
Pruefungen (Aktionsfreigaben, erforderliches Leserecht, unbekannte Aktionen,
Modellregistrierungen und fremde Mandanten). Kein nativer Konkurrenztest.

## Nativer QA-Nachweis vom Parent

Am 30.11.2026 meldete der Parent die erfolgreiche Ausfuehrung des expliziten
QA-Compilers und von `deploy/check-club-requirements-ddl.sh` auf dem VPS:

- Native PostgreSQL-Datenbank `clubunio_requirements_qa_20261130`, Owner
  `postgres`; ausschliesslich Schema-only-Uebernahme aus `clubunio_dev`,
  ohne Quelldatensaetze. Die QA-Datenbank bleibt erhalten.
- Alle sechs Paket-DDLs und 18 neue Tabellen erfolgreich; transaktionale
  DDL-/Strukturpruefungen und die sechs Migration-Ledgereintraege bestanden.
- Alle zwoelf negativen Contribution-FK-/UNIQUE-/CHECK-Pruefungen bestanden.
  Synthetische Daten anschliessend per Rollback entfernt; DDL und Ledger
  bleiben in der isolierten QA-Datenbank erhalten.
- Exakter Evidence-Ordner:
  `/root/clubunio-requirements-qa-20261130.HmnNKMVn`.
- Keine DEV-Schreibzugriffe. Dieser Nachweis wurde vom Parent gemeldet,
  nicht in diesem Chat erneut ausgefuehrt oder remote nachgeprueft.

Der Nachweis belegt die native DDL-/Constraint-Vertraeglichkeit des getesteten
Schema-only-Stands. Er belegt KEINE parallelen Laravel-Serviceaufrufe,
Zwei-Session-Sperr-/Race-Tests, Runtime-Zugriffe mit App-Login oder Browser-/
Mobileablaeufe. Insbesondere keine pauschale Konkurrenz- oder DEV-Freigabe.

Nach diesem Lauf wurde nur die kuenftige Schema-Wiederherstellung im Runner
um `psql -q` ergaenzt, um normale Restore-Statuszeilen zu unterdruecken.
`ON_ERROR_STOP` und ausfuehrliche Fehlerdiagnosen bleiben erhalten. Diese
Ausgabeaenderung ist nur per `bash -n` geprueft, nicht erneut nativ ausgefuehrt.

## Offene Abnahme

Offen und nicht als abgenommen behauptet:

- Owner-DDL-Ausfuehrung, Grants und echte zusammengesetzte FK-Pruefungen auf DEV.
- PostgreSQL-Parallelitaet und bestehende PG-Regressionssuite (lokal kein pdo_pgsql).
- Ende-zu-Ende-Pruefung mit Profilkonten; zentrale ProfileUi-Integration ist
  erfolgt und separat isoliert geprueft.
- Angemeldete Browserabnahme DE/EN, Desktop/Handy, Vereinsdesign und reale Lookups.
- Keine Stage-/PROD-Freigabe und kein Store-/App-Build.

## Rueckweg

Vor Aktivierung keine Datenmigration noetig. Fachlicher Rueckweg ist die
explizite Saisonstrategie `birth_year` bzw. Deaktivierung der Saisonpolicy;
Rechnungen und Audit bleiben unveraendert erhalten. Alte Vorschauen neu laden.
Code-Ruecknahme nur koordiniert; additive Tabellen/Index nicht blind entfernen.
`down()` verweigert destruktive Rueckmigration.
