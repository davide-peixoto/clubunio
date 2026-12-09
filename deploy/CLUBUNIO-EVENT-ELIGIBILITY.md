# Paket 6: Veranstaltungsberechtigung

Stand 30.11.2026: lokal implementiert, initial abwartend/opt-in. Keine Live-
Migration, kein Deployment, keine Sendung, keine Git-Index-/Branch-/Commit-/
Push-Operation. DEV-Integration und Release durch den Hauptagenten/Betreiber;
Stage und PROD bleiben unveraendert. Fremde Dirty-Dateien werden erhalten.

## Aktivierung und Bestand

- `config/clubunio-event-eligibility.php`: standardmaessig `enabled=false`,
  `tenant_ids=[]`. Beide Freigaben sind erforderlich. Umgebungsparameter:
  `CLUBUNIO_EVENT_ELIGIBILITY_ENABLED` und
  `CLUBUNIO_EVENT_ELIGIBILITY_TENANTS` (explizite kommagetrennte Vereins-IDs).
- Zusaetzlich je Veranstaltung `eligibility_configured=false` als DB-Default.
  Erst ausdrueckliches Speichern der Filament-Aktion aktiviert neue Regeln.
  Keine automatische Umstellung vorhandener Veranstaltungen oder Vereine.
- Migration ergaenzt nur `starts_at`, `minimum_age`, `eligibility_configured`,
  `eligibility_audience` (Default `all`) und `event_eligibility_targets`.
  Kein Update/Backfill vorhandener Veranstaltungen oder Anmeldungen.
- Altes `team_id` bleibt organisatorischer Kontext und wird weder geloescht
  noch automatisch in eine neue exklusive Zielgruppe umgedeutet. Bisherige
  Dossier-/API-Anmeldungen hatten keine exklusive Teampruefung. Der bisherige
  QR-Check-in erlaubte Teamzuordnung ODER Einladung; fuer unkonfigurierte Events
  bleibt genau dieser Pfad erhalten. Leere/alte Saisonzuordnungen erzeugen
  deshalb keine neue Unsichtbarkeit. Erst nach expliziter Konfiguration gilt
  die ausgewaehlte neue Zielgruppe, ohne Einladungs-Ausnahme.
- Unkonfigurierte Altveranstaltungen sind ohne neue Alters-/Datumsregeln.
  Kein Veranstaltungsdatum aus Check-in-Fenster oder Saison erraten.

## Regeln und Grenzen

`EventEligibility` ist die gemeinsame serverseitige Fachpruefung. Loginrechte
und Teilnahmeberechtigung sind getrennt; Vertreter erben keine Alterswerte.

- Mindestalter optional 0 bis 120. Bezug ist das Geburtsdatum des konkreten
  Teilnehmers am lokalen Veranstaltungstag, nicht das Alter des Loginkontos.
  Vereinszeitzone ueber vorhandenes `ClubhouseHours::timezone(Tenant)`, dessen
  dokumentierter Fallback `Europe/Zurich` ist. Speicherung von `starts_at` UTC;
  Filament-Picker transportiert einen expliziten Offset.
- Ohne Mindestalter kein Geburtsdatumszwang. Mit Altersregel: fehlendes,
  syntaktisch ungueltiges, unmoegliches oder zukuenftiges Geburtsdatum ablehnen
  und Klaerung beim Verein verlangen. Fehlender Veranstaltungstag ebenso.
  Der 18. Geburtstag selbst ist eingeschlossen. Schaltjahrregel explizit:
  Geburtstag 29. Februar wird im Nichtschaltjahr am 28. Februar erreicht.
- Zielgruppe `all` oder exklusive Vereinigungsmenge ausgewaehlter
  Mannschaft/Saison-IDs. Aktive Spieler- ODER Staffzuordnung erforderlich.
  Assignment, TeamSeason, Team und Saison muessen zum selben Verein gehoeren,
  aktiv sein und zur Veranstaltungssaison passen. Saisonzeitraum muss den
  Veranstaltungstag einschliessen, sofern Grenzen gepflegt sind. Bei undatierten
  Events ohne Altersregel wird fuer Saisonzeitraeume der lokale heutige Tag
  verwendet. Keine Einladung, technische Leitung ohne Staffzuordnung oder
  organisatorische `team_id` erweitert diese explizite Menge.
- Inaktive Veranstaltungen, archivierte/ausgetretene Teilnehmer und inaktive
  oder austrittswirksame Mitgliedsstatus sind bei konfigurierten Events gesperrt.
  Datierte Events vor dem lokalen heutigen Tag sind gesperrt; der laufende
  Veranstaltungstag bleibt fuer Check-ins nutzbar.
- Geburtstage/errechnetes Alter werden nie in neuen DTOs, Hinweisen oder
  Auditwerten ausgegeben. Nur konfigurierte Altersgrenze, generischer Hinweis
  und allgemeiner Ablehnungs-/Klaerungsgrund. Neue Fehlermeldungen DE/EN aus
  `trans('event_eligibility.*')`, keine JSON-Katalogerweiterung.

## Anmeldepfade

1. Filament Veranstaltungsgaeste (`EventAttendeesRelationManager`) und
   Mitgliederdossier (`EventGuestsRelationManager`): vorhandener
   `DossierMaintenanceService` mit unveraenderten Modulrechten, Revisionen,
   Duplikatschutz und Audit. `EventGuest::save()` prueft jede aktive Speicherung
   zentral innerhalb einer Transaktion; Deaktivieren bleibt moeglich.
2. Technische API `event_guests`: `AuxiliaryApiModules::guest()` nutzt denselben
   Dossier-Service und damit denselben Guard, auch fuer Kopie/Reaktivierung.
   Die allgemeinen API-Definitionen und globalen Routen wurden nicht erweitert.
3. Kampagnenantworten: `CampaignResponses::submit()` speichert zunaechst nur die
   Antwort; die eigentliche neue Anmeldung bei `review()` laeuft ueber denselben
   Dossier-/Modell-Guard. Bereits vorhandene aktive Anmeldungen werden durch
   Konfiguration nicht rueckwirkend geloescht. Check-in prueft trotzdem frisch.
4. App-QR-Check-in: `EventCheckinService::show()` filtert nach zentraler Pruefung,
   `confirm()` prueft nach frischem Laden erneut vor dem Insert. Bestehende
   persoenliche Self-only-Bestaetigung bleibt Self-only; keine eigene Vertreter-
   oder MFA-Policy. Anzeigen/Scannen bestaetigt niemals automatisch Anwesenheit.
   Der oeffentliche Web-QR-Einstieg ist nur ein App-Link, keine Anmeldung.
5. Separater neuer persoenlicher Schreibadapter:
   `EventRegistrationService::register()` mit aktueller
   `MemberAccessService::represented(actor, tenant, false, 'schedule')`-API.
   Keine neue Guardian-/Parent-/MFA-Policy. Vereins-/Event-/Teilnehmergrenzen,
   Eventrevision und Revision fuer Reaktivierung werden frisch geprueft.
   Wiederholung aktiver Anmeldung ist idempotent, Audit nur bei Mutation.

Keine separaten bestehenden Tabellen/Klassen `EventAttendee` oder
`EventRegistration` gefunden; bestehende Teilnehmerquelle ist `event_guests`.
`team_participations` betrifft die getrennte Teamplanung, SponsorRunParticipant
den getrennten Sponsorenlauf; keine sachfremde Umstellung dieser Fachprozesse.
Import-/Migrationswerkzeuge sind keine persoenlichen Anmeldewege und wurden
weder ausgefuehrt noch umgestellt. Neue QueryBuilder-Raw-Inserts fuer aktive
EventGuests duerfen den Fachservice/Modell-Guard nicht umgehen.

## Integrationspunkte

1. Offline-Owner-DDL-Compiler: Migration
   `database/clubunio/2026_11_30_020040_event_eligibility.php` bietet reines
   `sql(): string`, qualifiziert `clubora.`, ohne Env/PDO-Abfragen oder Bindings
   beim SQL-Abruf. `up()` verwendet bestehenden `CampaignMigrationTarget` und
   `DB::unprepared(sql())`. Kein SchemaBuilder. Zusammengesetzte Tenant-FKs fuer
   Event und TeamSeason; Runtime benoetigt SELECT/INSERT/DELETE auf neuer
   Targettabelle und die bestehenden Event-/Audit-Schreibrechte. Rechtevergabe
   durch Owner-Releaseverfahren; keine PUBLIC-Freigabe. Rueckweg: Flags aus,
   Daten/Audit behalten; kein automatisches `down()`.
2. Neue `MobileEventEligibilityRoutes::tenant()` nur im bestehenden persoenlich
   authentifizierten, vereinsgebundenen Mobile-Routeblock registrieren. Adapter:
   `POST events/{event}/registrations` mit `member_id`, `event_revision`,
   `revision` (0 bei Neuanlage). Controller authentifiziert Sitzung vor dem
   Schreiben erneut, verwendet vorhandenen MobileAccess und antwortet ohne
   Geburtstagsdaten, mit `private, no-store`. Kein eigener Provider oder neues
   PermissionCatalog-Recht erforderlich. Route absichtlich noch nicht global
   aktiviert; kein generischer Integrationskonto-/Admin-Bypass.
3. Filament: neue Aktion `eventEligibility` in bestehender Eventtabelle und
   Eventdetailseite, bestehendes Vereinsdesign. Mindestalter, Datum und
   Mannschaft/Saison-Multi-Select. Nur vorhandenes `events.update`; Service
   prueft Recht erneut. Globaler Panelprovider blieb unangetastet.
4. App: bestehender Check-in-Screen zeigt optional serverlokalisierte
   `Event.EligibilityHint` und generische `EligibilityNotice`; alte Antworten
   ohne diese Felder bleiben kompatibel. Kein UI-only-Alterscheck. Neue
   Sprachquellen liegen in `l10n_fragments/event_eligibility/app_{de,en,fr,it,pt}.arb`.
   Gemeinsame `lib/l10n/app_*.arb` und generierte Klassen absichtlich NICHT
   regeneriert. Der Screen nutzt deshalb keine noch ungebauten Getter. Merge
   und Generation sowie nativer Neubau beim Hauptagenten. Die Serverhinweise
   folgen der aktiven DE/EN-API-Sprache, nicht einer Uebersetzungs-API.

## Eigene Dateiliste

Backend, relativ zu `C:\ClubUnio`:

```text
app/ClubUnio/Models/ClubEvent.php
app/ClubUnio/Models/EventGuest.php
app/ClubUnio/Services/EventEligibility.php
app/ClubUnio/Services/EventEligibilitySettings.php
app/ClubUnio/Services/EventRegistrationService.php
app/ClubUnio/Services/EventCheckinService.php
app/ClubUnio/Resources/EventEligibilityActions.php
app/ClubUnio/Resources/ClubEventResource.php
app/ClubUnio/Resources/ClubEventResource/Pages/ViewEvent.php
app/ClubUnio/Mobile/MobileEventEligibilityController.php
app/ClubUnio/Mobile/MobileEventEligibilityRoutes.php
config/clubunio-event-eligibility.php
database/clubunio/2026_11_30_020040_event_eligibility.php
lang/de/event_eligibility.php
lang/en/event_eligibility.php
tests/Feature/EventEligibilityTest.php
tests/Feature/EventEligibilityCheckinTest.php
tests/Feature/EventCheckinTest.php
deploy/CLUBUNIO-EVENT-ELIGIBILITY.md
```

`EventCheckinTest.php`: ausschliesslich Fixture-Signatur um optionales `$right`
an die inzwischen parallel erweiterte MemberAccessService-API angepasst.

Mobile, relativ zu `C:\ClubUnio\mobile`:

```text
lib/clubunio/mobile/event_check_in_page.dart
test/event_check_in_test.dart
test/event_eligibility_l10n_test.dart
test/event_eligibility_widget_test.dart
l10n_fragments/event_eligibility/app_de.arb
l10n_fragments/event_eligibility/app_en.arb
l10n_fragments/event_eligibility/app_fr.arb
l10n_fragments/event_eligibility/app_it.arb
l10n_fragments/event_eligibility/app_pt.arb
```

## Nachweise und offene Abnahme

Isolierte In-Memory-SQLite-Fixtures, keine echte Datenbankmigration oder
Netz-/Versandaufrufe. Adminrechte in den Fach-/Filamenttests durch vorhandenen
ModulePermissionService; persoenliche Vertretungsauswahl ueber eng begrenzte
MemberAccess-Testfixture, keine behauptete Guardian-/MFA-Gesamtabnahme.

- PHP: EventEligibilityTest, EventEligibilityCheckinTest (bestehenden QR-Vertrag
  mit Opt-in erneut geprueft), EventCheckinTest, EventCheckinWebTest,
  EventCheckinThrottleTest, EventAppLinksTest. Birthday-Grenze, lokaler
  Tageswechsel, ungueltige/fehlende Daten, explizite Konfiguration, Multi-Team-
  Union, Spieler/Staff, Saison-/Aktiv-/Fremdvereinsgrenzen, Rechte, Revision,
  Wiederholung, Audit, Reaktivierung sowie erneute POST-Pruefung nach Preview.
- Filament-Aktion DE/EN inklusive gespeichertem UTC-Tageswechsel geprueft.
  SQLite-Schema-Stern-Dialektfix ausschliesslich in Testfixture.
- `php tools/check-translations.php`: DE/EN samt eigenem PHP-Katalog.
- Flutter: bestehende Check-in-Widgettests mit Serverhinweis und responsive-
  /Textskalierungsfaellen; separater Quellfragmenttest fuer alle fuenf Sprachen
  samt identischen Schluesseln und `age`-Platzhalter.
- Gezielte Flutter-Analyse der veraenderten Laufzeit-/Testdateien.

Letzter Backendlauf: 60 Tests / 332 Assertions erfolgreich. Sprachchecker:
3075 JSON-Schluessel in DE/EN, eigene PHP-Kataloge und Platzhalter erfolgreich.
Frueher Check-in-Widgetlauf: 16 Tests erfolgreich. Der spaetere Gesamtnachlauf
des bestehenden Check-in-Tests ist durch parallele Chat-Aenderungen beim
Kompilieren blockiert (`chatGroup*`-Getter noch nicht generiert und
`FilePicker.platform` in `chat_group_page.dart`). Keine fremden Dateien dafuer
geaendert. Separate EventEligibility-Widgettests vermeiden den Chat-Bootstrap;
der Quellfragmenttest benoetigt ebenfalls keine Kataloggeneration.
Isolierter Flutter-Endlauf: 9 Tests erfolgreich (8 DE/EN-Widgetvarianten mit
320/1024 Pixeln und Textskalierung 2, 1 Test aller fuenf ARB-Quellen).

Noch offen: echte Owner-DDL-/FK-Abnahme und Runtime-Rechte auf DEV PostgreSQL,
gezielte Bestandsinventur vor Opt-in, angemeldete visuelle Browserabnahme beider
Vereinsdesigns, native Geraeteabnahme/neuer App-Build und globale Routeneinbindung.
Keine Produktionsreife oder Auslieferung durch lokale Tests behauptet.
