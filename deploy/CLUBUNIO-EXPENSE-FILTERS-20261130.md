# Paket4: Spesenfilter, 30.11.2026

## Stand

Lokal implementiert, kein Deployment, keine Migration, kein Git-Schreibvorgang.
Native und Legacy-Mobile-API, Portal, ExpenseResource und Spesen-Relationstabellen
unterstuetzen kombinierbare member_id, team_season_id, team_id und Saisonfilter.
Status und Suche bleiben erhalten; neue API-/Portalsuche umfasst Mannschaft und
Person. Filter werden vor total/offset/limit auf die vorhandene Sicht angewandt.
MobileSeasonScope und TrainerWebSeasonScope bleiben unveraendert verbindlich.

Die Filteroptionen stammen ausschliesslich aus der unfiltrierten autorisierten
Spesenabfrage. Keine tenantweiten Member-/Teamverzeichnisse und keine Uebernahme
von Editoroptionen. Das neue `filters`-Objekt unter dem bestehenden Mobile-
`/options` ist von `members`/`teams` fuer die Erfassung getrennt. Ein alter Server
ohne `filters` liefert dem neuen Picker keine Ersatz-Erfassungsoptionen.
Unzulaessige, unbekannte oder widerspruechliche IDs ergeben keine Treffer.
Keine Berechtigungs-, Bankdaten-, Statuswechsel- oder Schreiblogikaenderung.

## Persistenz und Sprachen

Web nutzt unveraendert HasSavedViews und dessen persoenliche, mandantengebundene
Sessionkeys. Bestehende active/season/status_id-Namen bleiben erhalten; neue
SelectFilter nutzen member_id/team_season_id/team_id. Beim Laden gespeicherter
Ansichten werden IDs erneut gegen aktuelle sichtbare Optionen validiert.
Portal/App hatten keine SavedViews-Integration: kein neuer persistenter Speicher.
App-Filter bleiben bei Statuswechsel/Aktualisieren bestehen; Kontextwechsel setzt
Auswahl/Suche zurueck. Optionsabfragen werden beim Aktualisieren frisch geladen.

DE/EN: eigene lang/{de,en}/expense_filters.php. Lookupbezeichnungen verwenden
LookupTranslations mit vorhandenen Varianten und bestehendem Rohwert-Fallback;
Personen-/Team-/Saisonfreitexte werden nicht automatisch veraendert.
Flutter: eigene l10n_fragments/expense_filters/app_{de,en,fr,it,pt}.arb.
KEIN Merge oder gen-l10n ausgefuehrt. Bis zur koordinierten Generierung verwendet
die neue Filterleiste ausschliesslich bereits vorhandene lokalisierte Labels.
Nach serieller Generierung kann der Parent die folgenden getter im eigenen
expense_list_filter_panel.dart auf die neuen eigenen Schluessel umstellen:

| Bisher | Eigener Schluessel |
| --- | --- |
| planningText019 | expenseFilterPerson |
| expensesMessage360 / membersInvoicesSeason (kombiniert) | expenseFilterTeamSeason |
| expensesMessage360 | expenseFilterTeam |
| membersInvoicesSeason | expenseFilterSeason |
| uiSearch | expenseFilterSearch |
| expensesMessage151 | expenseFilterAll |
| membersReset | expenseFilterReset |
| supportCenterRetry | expenseFilterRetry |

Der Abschnittstitel verwendet weiterhin das bestehende planningFilter-Label.

## Exakter API-Integrationspunkt fuer Parent

Mobile API ist direkt integriert; Routes/Provider sind unveraendert.
Der gemeinsame WorkflowApiModules wurde von diesem Agenten NICHT geaendert.
Der Parent hat ExpenseApiFilters in definitions()/list() inzwischen integriert.
Diese Einbindung wurde gelesen und mit einer eigenen SQLite-V1-Probe inklusive
echter ApiContext-Token-/Profilpruefung getestet. Bestehende Filter bleiben
erhalten. V1 akzeptiert wie die gemeinsame Listenvalidierung 200 Suchzeichen;
Mobile/Portal bleiben bei 120 Zeichen.

In app/ClubUnio/Api/Modules/WorkflowApiModules.php:
1. Bereits Parent: expenses.filter_fields um season_id/team_id erweitert.
2. Bereits Parent: NACH authorize(), Validierung und baseQuery(), fuer expenses:
   `$q = app(ExpenseApiFilters::class)->apply($q, (int) $context->tenant->id, $data);`
3. Bereits Parent: generische filters-/search-Anwendung im Spesenzweig
   uebersprungen; page/per_page und DTO-/Registryautorisierung erhalten.
4. Noch Parent: Suche trotz leerer search_fields im ApiDocumentation-Schema
   fuer expenses ausweisen (maxLength 200). WorkflowApiModulesTest.php:377
   scheitert bisher an team_id als berechnetem Filter ohne DTO-Lesefeld.
   Testregel gezielt anpassen, NICHT dafuer DTO-Felder oder Rechte erweitern.
   Kein neuer
   Endpoint, kein Token-/Profilgrant und KEINE Umstellung auf persoenliche Sicht:
   der Adapter verengt die bestehende autorisierte Profilabfrage.

## Ausgefuehrte Pruefungen

- `php vendor/bin/phpunit tests/Feature/ExpenseFiltersTest.php tests/Feature/ExpenseSeasonTeamCorrectionTest.php tests/Unit/MobileExpenseAttachmentsTest.php --do-not-cache-result`:
  initial 17 Tests / 195 Assertions bestanden. In-Memory-SQLite, kein Live-DB-Zugriff.
- Nach Parent-Integration: 11 eigene Filtertests, inklusive V1-Token-/Profil-
  Widerruf und 200-Zeichen-Suche. Kombinationen, eigene/TL-/Office-
  Sicht, Fremdmandant, aktive Saison, unveraenderte Erfassungsoptionen, beide
  Mobile-Listen, total/Pagination, Validierung, Suche, vorbereiteter APIadapter
  und echte HasSavedViews-Validierung gegen konfigurierte Filamentfilter.
- Letzter gemeinsamer Nachlauf mit Paket9 und beiden Spesenregressionen:
  39 Tests / 313 Assertions bestanden. Davon Spesen: 18 Tests / 203 Assertions,
  inklusive 11 eigenen Filtertests / 75 Assertions.
- `flutter test --no-pub test/expense_filters_test.dart test/personal_expense_repository_test.dart test/personal_expense_performance_test.dart test/expense_redesign_test.dart`:
  24 Tests bestanden; DE/EN, 320/430px, doppelte Textgroesse, Pagination,
  Reset, Repositorywechsel, alter Server und fuenf Fragmentquellen enthalten.
- Gezieltes `flutter analyze --no-pub` fuer die fuenf geaenderten/neuen
  Laufzeitdateien und expense_filters_test.dart: keine Befunde.
- PHP-Lint fuer eigene Backenddateien und `php tools/check-translations.php`:
  bestanden, 3075 JSON-Schluessel plus PHP-Gruppen DE/EN.
- Separater gemeinsamer Metadatentest: 1 erwarteter Fehler an
  WorkflowApiModulesTest.php:377 (team_id ist relationaler Filter, kein DTO-Feld).
- Separater ApiDocumentationTest: im gelesenen Parallelstand 22 Tests / 734
  Assertions, 7 Fehler + 1 Failure wegen fehlendem Schema fuer
  registrations.representatives. Gemeinsame Registrierungs-/Dokudateien erhalten.

Keine vollstaendige Suite, PostgreSQL-/Browser-E2E- oder native Geraeteabnahme.
SQLite prueft nicht PostgreSQL-Locks oder dessen ILIKE-Ausfuehrungsplan.
Webfilter-/SavedView-Test ist ein Komponenten-/Validierungsprobe, kein kompletter
Livewire-Seiten-Roundtrip. Reale Suche/Lookupvarianten nach Integration auf DEV
mit Trainer, TL, Office und beiden Designs pruefen. Keine externen Sendungen.

## Eigene Dateiliste

Backend:
- app/ClubUnio/Services/ExpenseFilters.php (neu)
- app/ClubUnio/Services/ExpenseApiFilters.php (neu)
- app/ClubUnio/Mobile/MobileExpenseIndex.php
- app/ClubUnio/Mobile/MobileExpenseController.php
- app/ClubUnio/Mobile/MobileExpenseOptions.php
- app/ClubUnio/Mobile/MobileExpenseData.php
- app/ClubUnio/Http/ExpensePortalController.php
- app/ClubUnio/Resources/ExpenseFields.php
- app/ClubUnio/Resources/ExpenseResource.php
- app/ClubUnio/Resources/Relations/ExpensesRelationManager.php
- resources/views/clubunio/portal/expenses.blade.php
- lang/de/expense_filters.php, lang/en/expense_filters.php (neu)
- tests/Feature/ExpenseFiltersTest.php (neu)
- deploy/CLUBUNIO-EXPENSE-FILTERS-20261130.md (neu)

Eigenes Mobile-Repository:
- lib/clubunio/mobile/personal_expense_repository.dart
- lib/features/expenses/data/expense_repository.dart
- lib/features/expenses/domain/expense_list_filters.dart (neu)
- lib/features/expenses/presentation/expense_list_filter_panel.dart (neu)
- lib/features/expenses/presentation/expenses_screen.dart
- test/expense_filters_test.dart (neu)
- l10n_fragments/expense_filters/app_{de,en,fr,it,pt}.arb (fuenf neue Dateien)

Rueckweg: nur dieses eigene Dateidelta zuruecknehmen; kein Datenrollback noetig.
Generierte Kataloge und fremde Dirty-Aenderungen gehoeren nicht zu diesem Delta.
