# Paket 8: Material je Mannschaft und Saison

Stand 30.11.2026: lokaler, initial gesperrter Funktionsumfang. Integration und
DEV-Release beim Hauptagenten/Betreiber. Kein Deployment, DB-Refresh, Live-DDL,
Versand, Einkauf oder Zahlung durch dieses Paket. Stage/PROD unveraendert.

## Fachlicher Umfang

- Eigene Mannschafts-/Saisonliste: Kategorie, Artikel-Freitext, urspruengliche
  Anzahl, Groesse, Nummer, Ausgangszustand, Bemerkung, verantwortliches Mitglied.
- Kategorien und Zustaende sind eigene mandantenbezogene Lookups mit stabiler
  Kennung, DE/EN-Namen, Aktivstatus und Revisionsschutz. Keine Umdeutung von
  training_options. Initial leer; Kategorie/Zustand bewusst ueber die
  Lookup-Pflege anlegen, keine automatische Aenderung vorhandener Vereine.
- Ausgabe erzeugt atomar genau eine neue MaterialReceipt mit einer Position,
  konkretem Empfaenger, Anzahl, Datum, Artikelmerkmalen und Quittungssnapshot.
  MaterialReceiptService stellt sie intern zur Bestaetigung bereit; keine
  externe Zustellung. Bestaetigung und bestehende PDF-/Portalwege bleiben bei
  der bestehenden Fachlogik, keine Bestaetigung durch Staff im Namen Dritter.
- Ruecknahme mit konkreter Uebergabe, Anzahl, Datum, Zustand und UUID verwendet
  MaterialReturnService. Teilruecknahmen bleiben additive Ruecknahmen.
- Verlust/Beschaedigung/Ersatz sind eigene begruendete, auditierte Vorgange.
  Verlust kann eine konkrete Uebergabe oder nicht ausgegebenes Team-Material
  betreffen; verlorene Gegenstaende duerfen nicht zusaetzlich als zurueckgegeben
  gezaehlt werden. Beschaedigung ist eine Beobachtung, keine Rueckgabe.
  Ersatz ist auf die noch nicht ersetzte Verlustmenge begrenzt und erhoeht
  explizit die aktuelle Team-Anzahl, nie still die urspruengliche Anzahl.
- Nach Ausgabe/Vorfall/Uebernahme sind Artikelmerkmale, urspruengliche Anzahl
  und Ausgangszustand eingefroren; Bemerkung/Verantwortung bleiben aenderbar.
- Aktuelle Anzahl = urspruengliche Anzahl - Verluste + Ersatz.
  Nicht ausgegeben = aktuelle Anzahl - offene, nicht verlorene Ausgaben.
  Das sind Listen-/Uebergabemengen, keine Lagerbuchungen oder zentralen Bestaende.
- Saisonuebernahme nur innerhalb derselben Mannschaft auf eine andere Saison:
  explizite Vorschau, erneut berechneter Fingerprint unter Tenant-Lock,
  Dublettenpruefung (Kategorie-ID, normalisierter Artikel, Groesse, Nummer).
  Offene Ausgaben, inaktive Lookups und leere Mengen werden nicht uebernommen.
  Keine Quittung/Ruecknahme kopiert. Verantwortliche ohne aktive Zielteam-
  Zuordnung werden explizit leer uebernommen. Wiederholte alte Vorschau wird
  abgewiesen. Quelllisten bleiben als saisonbezogene Historie bestehen.

Keine Lagerorte, kein zentraler Bestand, keine Lagerbuchungen, kein Einkauf.
Keine Aenderung historischer oder bestaetigter Quittungssnapshots.

## Rechte und Opt-In

`config/clubunio-team-material.php`: `CLUBUNIO_TEAM_MATERIAL_ENABLED` standardmaessig
false, `CLUBUNIO_TEAM_MATERIAL_TENANTS` standardmaessig leer. Erst nach Schema,
Lookup-Einrichtung und gezielter Abnahme ausgewaehlte Tenant-IDs freigeben.

Finaler zentraler Modulvertrag `team_material`:
`view`, `create`, `update`, `issue`, `return`, `loss`, `damage`, `replacement`,
`carryover`, `catalogs`. Keine pauschale documents.*-Freigabe. Die Fachaktionen
verwenden diese exakten granularen Schluessel, nicht approve/transfer.
`TeamMaterialAccess::FUNCTIONS` ist die lokale Referenz.

Admin/Office/Profile: aktuelles Modul-/Funktionsrecht im gewaehlten Mandanten.
Trainer/TL: nur eigene Teams aus MemberAccessService::responsibleTeams(),
aktive Mannschaft und TeamSaison, aktive aktuelle konfigurierte Saison,
eigene aktive Mitgliedschaft inkl. ends_membership und Austritt strikt > heute.
Eltern-/Kindervertretungen erteilen keine Staff-Rechte. Lookup-Pflege benoetigt
gesondert `team_material.catalogs`, keine automatische Staff-Freigabe.
Impersonation bleibt schreibgesperrt. Rechte werden in Mutationen unter Lock
erneut geprueft; UUIDs sind actor-/payloadgebundene Wiederholungskennungen.

## Integration

Globale Dateien werden vom Hauptagenten gepflegt, nicht von diesem Paket:

1. Zentralen PermissionCatalog/ModulePermissionService wie oben ergaenzen;
   Modelle TeamMaterial/TeamMaterialCategory/TeamMaterialCondition zuordnen.
2. TeamMaterialResource explizit im ClubUnio-Panel registrieren (isDiscovered=false,
   eigene tenant-gesicherte Query, kein automatisches tenantRelationship am Tenant).
   `TeamMaterialRelationManager` bei TeamSeasonResource, TeamResource und
   SeasonResource in getRelations aufnehmen. Der Manager baut seine Relation
   selbst; keine neuen Methoden an den gemeinsamen Modellen erforderlich.
3. `routes/clubunio-team-material.php` einmal neben `routes/mobile.php` mit
   identischem aeusserem API-Prefix laden; es enthaelt selbst mobile/v1 und
   MobileMiddleware. Nicht noch einmal innerhalb mobile/v1 verschachteln.
   Pfad teams/... benutzt die vorhandene Teams-Modulgrenze. MobileSession und
   Club-Zugriff werden fuer Schreibzugriffe nach Tenant-/Session-Lock neu geprueft.
4. Hauptintegration hat die enge Pfad-/Methoden-/Query-Pruefung in
   club_requirements_contract.dart an MobileApi.call angeschlossen.
   Der Modultest verwendet diesen echten gemeinsamen Vertrag mit dessen
   Body-/Query-/Methodenpruefungen. Kein doppelter Modulhelper und keine
   pauschale Freigabe aller teams-Unterpfade.
5. Nativen Screen vom autorisierten TeamSaison-Kontext oeffnen:
   TeamMaterialPage(repository: TeamMaterialRepository(api, tenantId, teamSeasonId)).
   MyTeamsScreen hat jetzt onOpenMaterials: ValueChanged<int>? (native
   TeamSaisonID). Nur bei persoenlichem Zugriff, vorhandenem Callback UND
   frisch geladenem bundle.team['material_allowed'] == true sichtbar.
   MobileTeamsData::teamDto liefert diese Capability fuer jede Teamzeile ueber
   TeamMaterialAccess; MobileTeamsController reicht sie unveraendert durch.
   mobile_app.dart-Wiring bleibt bei der Hauptintegration.
   Keine globale App-Navigation in diesem Paket geaendert. Beim Tenant-/Account-
   Wechsel Screen wie bestehende Teamdetails verwerfen und Repository neu bauen.
6. ARB-Fragment team_material hat alle fuenf Repo-Sprachen. Gemeinsame
   lib/l10n und generierte Kataloge NICHT regeneriert. Das isolierte Modulbundle
   team_material_messages.g.dart stammt ausschliesslich aus diesem Fragment:
   `dart tools/team_material_l10n.dart --write`; Pruefung ohne --write.
   UI folgt Localizations/ThemeData/AppSectionHeading. Zentrale Sprachfreigabe
   bleibt unveraendert. Dynamische Lookup-Namen: Englisch bei en, sonst Deutsch;
   beide Varianten Pflicht. Freitext wird nie uebersetzt/ersetzt.

Filament Actions: create, update, issue, return, loss, damage, replacement,
history, carryover, catalogs. Keine unverdrahteten Buttons. Keine generischen
Loesch-, Kopier-, Deaktivierungs- oder Wiederherstellaktionen.

## Persoenlicher API-Vertrag

Basis `/mobile/v1/clubs/{tenant}/teams/{teamSeason}/materials` (aeusserer
API-Prefix durch Integration). Keine technischen Integrationstokens.

| Methode | Relativer Pfad | Zweck |
| --- | --- | --- |
| GET | leer | Liste, Lookups, Teammitglieder, Capabilities, Uebergaben, Verlauf |
| POST | leer | Erfassen (revision=0) |
| PATCH | /{material} | Metadaten aendern (revision erforderlich) |
| POST | /{material}/issue | konkrete Ausgabe und Quittung |
| POST | /{material}/return | konkrete Teil-/Gesamtruecknahme |
| POST | /{material}/loss, /damage, /replacement | begruendeter Vorgang |
| GET | /carryover-preview?target={teamSeason} | Vorschau/Fingerprint |
| POST | /carryover | target + token erneut pruefen und ausfuehren |

Erfassung: category_id, condition_id, article, quantity, optionale size/number/
note/responsible_member_id. Anzeige umfasst stabile IDs und lokalisierte Labels.
Vorgaenge: revision, command_key (UUID), quantity, reason; issue zusaetzlich
member_id/date, return handover_id/date/condition. Verlust/Beschaedigung optional
handover_id, sonst nicht ausgegebenes Material. Kein Mengenaenderungs-Endpunkt.

## Migration und Rueckweg

`database/clubunio/2026_11_30_020050_team_material.php` bietet `sql(): string`:
reines PostgreSQL-DDL, alle Tabellen qualifiziert clubora., keine Env-/PDO-/DB-
Abfragen oder DML-Bindings beim SQL-Abruf. Kein SchemaBuilder. up() besitzt den
Targetguard; Owner-Compiler kann sql() direkt ohne Datenbankzugriff lesen.

Fuenf additive Tabellen: team_material_categories, team_material_conditions,
team_materials, team_material_handovers, team_material_events. Zusammengesetzte
Tenant-FKs, Identity-/UUID-Eindeutigkeit, keine Quittungs-ALTERs, keine Seeds.
Owner-DDL/Minimalrechte und PostgreSQL-Abnahme durch Hauptintegration.
Runtime benoetigt SELECT/INSERT/UPDATE fuer Listen/Lookups/Uebergaben,
SELECT/INSERT fuer Events sowie die Identity-Sequenzen; Event-UPDATE/DELETE
nicht freigeben. Bestehende Receipt-/Return-/Auditrechte bleiben erforderlich.
Rueckweg: Featureflag aus, Einstieg entfernen, Daten/Quittungen/Events behalten.
down() verweigert absichtliches Loeschen; Restore nur separat geprueft.

## Nachweise und Grenzen

- `php vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Feature/TeamMaterialTest.php`:
  9 Tests / 89 Assertions gruen (isoliertes SQLite :memory:, keine Live-DB).
  Exaktes sql()-DDL mit SQLite-Syntaxanpassung; echte Receipt-/Returnservices,
  echte Staff-/TL-/Mitgliedschaftsregeln. ModulePermission fuer den
  granularen Profilrechtetest echt, fuer die uebrigen Fixtures isoliert ersetzt;
  PostgreSQL-Elternalters-SQL ist fuer diese Fixture geschlossen ersetzt.
  Livewire: Filament-Tabelle, konkrete Ausgabeaktion, Lookup-Pflege und Vorschau.
  Profil nur mit view+issue darf eine Quittung ausgeben, aber kein Material
  erfassen, keine Ruecknahme/Verluste/Ersatz oder Lookup-Pflege ausfuehren.
  Ruecknahme-/Mengen-/Revisions-/Idempotenzschutz und kompletter Rollback bei
  gesperrtem issued-Status. MyTeams-Capability fuer Staff/Mitglied/Opt-Out geprueft.
- `php tools/check-translations.php`: 3075 JSON-Schluessel DE/EN sowie eigene
  PHP-Kataloge geprueft, keine neuen Namespace-Schluessel in JSON.
- `flutter test --no-pub test/team_material_test.dart`: 22 Tests gruen nach
  zentralem Allowlist-Anschluss. Alle fuenf Sprachen bei 320/900 Pixeln,
  Listen-/Quittungsverlauf, Ausgabe/Ruecknahme/Verlust/Beschaedigung/Ersatz,
  Eingabeerhalt und gleiche UUID bei Fehlerwiederholung, Kontextwechsel und
  MyTeams-Callback nur bei expliziter frischer Server-Capability.
- Isoliertes ARB-Bundle: 49 Texte vollstaendig in allen fuenf Sprachen;
  gemeinsame generierte Kataloge unveraendert durch dieses Paket.
- `dart analyze` fuer team_material-Dateien, MyTeamsScreen, Modultest und
  Modul-Lokalisierungstool: ohne Befund; globale App-/Katalogabnahme bleibt
  in Hauptintegration.
- Neue PHP-Dateien gezielt mit Pint formatiert; keine fremden Dateien formatiert.
- Noch offen: native PostgreSQL-Constraints/Parallelitaetsabnahme, integrierte
  Browserpruefung in beiden Vereinsdesigns, echter Android-/iOS-Neubau und
  Geraeteabnahme. Kein Live-/Gesamt-Abnahmenachweis aus diesen isolierten Tests.

## Eigene Dateiliste

Backend neu:
- config/clubunio-team-material.php
- database/clubunio/2026_11_30_020050_team_material.php
- app/ClubUnio/Models/TeamMaterial.php
- app/ClubUnio/Models/TeamMaterialCategory.php
- app/ClubUnio/Models/TeamMaterialCondition.php
- app/ClubUnio/Models/TeamMaterialEvent.php
- app/ClubUnio/Models/TeamMaterialHandover.php
- app/ClubUnio/Services/TeamMaterialAccess.php
- app/ClubUnio/Services/TeamMaterialLookups.php
- app/ClubUnio/Services/TeamMaterialReceiptScope.php
- app/ClubUnio/Services/TeamMaterialService.php
- app/ClubUnio/Mobile/TeamMaterialController.php
- app/ClubUnio/Resources/TeamMaterialResource.php
- app/ClubUnio/Resources/TeamMaterialResource/Pages/ListTeamMaterials.php
- app/ClubUnio/Resources/Relations/TeamMaterialRelationManager.php
- app/Livewire/ClubUnio/TeamMaterialCarryover.php
- app/Livewire/ClubUnio/TeamMaterialLookups.php
- routes/clubunio-team-material.php
- resources/views/clubunio/team-material/history.blade.php
- resources/views/clubunio/team-material/carryover.blade.php
- resources/views/clubunio/team-material/carryover-modal.blade.php
- resources/views/clubunio/team-material/lookups.blade.php
- resources/views/clubunio/team-material/lookups-modal.blade.php
- lang/de/team_material.php
- lang/en/team_material.php
- tests/Feature/TeamMaterialTest.php
- deploy/CLUBUNIO-TEAM-MATERIAL.md

Backend eng geaendert:
- app/ClubUnio/Services/MaterialReceiptService.php (optionaler typisierter
  TeamMaterialReceiptScope nur fuer neue konkrete Teamquittung/Ausgabe).
- app/ClubUnio/Services/MaterialReturnService.php (optionaler typisierter Scope;
  Verlustmengenschutz auch fuer normale Ruecknahmen verknuepfter Teamquittungen).
- app/ClubUnio/Mobile/MobileTeamsData.php (ein per Team geprueftes material_allowed;
  explizit nachtraeglich zur Bearbeitung freigegeben).

Mobile neu:
- lib/clubunio/mobile/team_material_repository.dart
- lib/clubunio/mobile/team_material_page.dart
- lib/clubunio/mobile/team_material_editor.dart
- lib/clubunio/mobile/team_material_l10n.dart
- lib/clubunio/mobile/team_material_messages.g.dart
- l10n_fragments/team_material/app_de.arb
- l10n_fragments/team_material/app_en.arb
- l10n_fragments/team_material/app_fr.arb
- l10n_fragments/team_material/app_it.arb
- l10n_fragments/team_material/app_pt.arb
- tools/team_material_l10n.dart
- test/team_material_test.dart

Mobile eng geaendert:
- lib/features/teams/presentation/my_teams_screen.dart (explizit freigegebener
  onOpenMaterials-Callback und serverseitig gesteuerter Einstieg).

Fremde Dirty-Dateien sowie globale Provider/Routen/PermissionCatalog/README/
Roadmap und App-Navigation nicht durch dieses Paket bearbeitet. Keine Git-Index-,
Branch-, Commit- oder Push-Operationen ausgefuehrt.
