# Paket5: ClubUnio-Chatgruppen

Stand 30.11.2026: lokale Implementierung, **standardmaessig deaktiviert**.
Keine Live-Migration, kein Deployment, keine externen Sendungen und keine
Git-Schreiboperationen durch dieses Paket. Fremde Dirty-Aenderungen erhalten.

## Fachumfang

- Bestehende ChatService-/ChatControls-/Anhang-/Umfrage-/Reaktions-/Pushengine.
  Keine zweite Nachrichtenablage, kein alternativer Login und kein neues Design.
- `all_staff`: aktive Teamstaffs und technische Leiter der aktuell konfigurierten
  Saison, jeweils ueber genehmigten eigenen Mitgliederlink; zusaetzlich Admin/Office.
- `sporting_leadership`: aktive technische Leiter derselben Saison + Admin/Office.
- `board`: ausschliesslich aktive Funktionszuordnungen eines aktuellen Mitglieds
  ueber genehmigten SELF-Link. Kein vererbtes Eltern- und kein Admin-Leserecht.
  Funktionsnamen werden niemals als Berechtigung interpretiert.
- `chat_board_functions` ordnet vorhandene Funktions-IDs explizit dem Vorstand zu.
  **Leer ist geschlossen.** Keine automatische Ableitung aus Freitext/Legacy-IDs.
  Fachlich freigegebene Zuordnung erfolgt explizit durch Admin/Office im
  bestehenden Chatdialog; Konfigurieren verleiht selbst kein Vorstandleserecht.
- Private Gruppen: `chat.create_group`, nicht `chat.groups` (letzteres bleibt
  Alle-Mannschafts-/Staffchats-Sicht). Bestehende Profile erhalten keine neuen Grants.
  Ersteller wird konkreter Moderator; Admin/Office erhaelt keine private Mitgliedschaft.
- Kontaktpicker und serverseitige Einladungspruefung verwenden vorhandene autorisierte
  Kontakte; keine willkuerlichen Namen oder mandantenfremden Mitglieder-IDs.
- Name/Beschreibung, nach Erstellung optionales Gruppenbild aus der bestehenden
  privaten Upload-/Normalisierungs-/Scanpipeline; keine freie Bild-URL.
- Hinzufuegen/Entfernen, Moderatorwechsel, Verlassen, Archivieren. Letzter noch
  zugriffsberechtigter Moderator muss zuerst uebergeben oder archivieren.
- Neue und erneut hinzugefuegte Teilnehmer sehen nur Nachrichten nach ihrem
  `joined_after`. Entfernte verlieren History, Delta, Objekte und Pushzugriff.
- Archivierte Gruppen bleiben fuer Mitglieder lesbar, sind aber nicht beschreibbar.
- Saison/Funktion/Konto-/Mandantenentzug wird bei Read, Send und Push frisch geprueft.
  Pushlieferung verwirft bei eigenen Gruppen auch vor dem Beitritt liegende Jobs.

## Migration und Opt-in

`database/clubunio/2026_11_30_020020_club_chat_groups.php` hat eine reine
`sql(): string` ohne Datenbank-/ENV-/PDO-Aufrufe, SchemaBuilder oder Bindings.
Alle Tabellen sind `clubora.*`-qualifiziert. `up()` prueft den bestehenden
PostgreSQL-Targetguard und ruft `unprepared($this->sql())` auf.

Additiv: zwei Conversation-Kinds, Moderatorflag an bestehenden Memberships,
`chat_groups`, explizite `chat_board_functions`, verschluesselte
`chat_group_commands` mit Actor, Aktion, Payload, Hash und Ergebnisrevision.
Tenant-/Conversation-FKs und tenantgebundene Bildreferenzen bleiben verbindlich.
Owner-Compiler muss die bestehende Kind-Constraint-Erweiterung erlauben.
Kein Datenrefresh/Import; `down()` verweigert destruktives Loeschen.

Nach separater Owner-Migration und DEV-Abnahme gezielt
`config('clubunio-chat-groups.enabled') = true` setzen und nur die fachlich
freigegebenen Vereins-IDs in `clubunio-chat-groups.tenant_ids` eintragen
(eigene Configdatei, Default false/leere Liste). Ohne Opt-in keine Systemgruppenprovisionierung und kein
Erstellen-Button. Rueckweg: Opt-in wieder false; Daten/Audit behalten.
Runtime benoetigt SELECT/INSERT/UPDATE fuer die neuen Chatmetadaten/Commands,
SELECT/INSERT/DELETE auf `chat_board_functions`, SELECT auf `club_functions`
und INSERT auf das bestehende `object_changes`. Diese Runtime-DB-Rechte sind
keine Fachdatenberechtigung: ausschliesslich der gesicherte Admin/Office-Service
darf die Zuordnung aendern. Keine neuen Profilgrants oder automatische Zuordnung.

## Gemeinsame Integration

1. Zentrale PermissionCatalog-Funktion `chat.create_group`, Label
   `club_chat_groups.create_permission` (DE/EN enthalten). Parent hat dies waehrend
   der Arbeit bereits ergaenzt. Keine Profilrechte automatisch migrieren.
2. Innerhalb des vorhandenen authentifizierten `mobile/v1/clubs/{tenant}`-Blocks:
   `\App\ClubUnio\Mobile\ChatGroupRoutes::register();` (laut Parent integriert).
   Keine neue globale Middleware oder Providerregistrierung fuer dieses Paket.
3. **MobileMiddleware-Modulmapping:** `chat-groups` dem vorhandenen Modul `Chat`
   zuordnen, damit MobileModuleReleases auch fuer die neuen Endpunkte gilt.
   Durch Parent integriert und im aktuellen Quellstand geprueft.
4. **Flutter MobileApi.call:** `chat_group_contract.dart` importieren, einmal
   `final chatGroup = chatGroupOperationAllowed(method, path, body: body,
   query: query, anonymous: anonymous);` pruefen und `chatGroup` in die zentrale
   Allowlist aufnehmen. Der Helfer wirft bei falschen Verben/Queries/Anonymitaet.
   Inzwischen durch Parent integriert und im aktuellen Quellstand geprueft.
5. **Flutter Generierung nur durch Parent:** alle aktuellen Fragmente gemeinsam
   vereinigen und gen-l10n ausfuehren. Eigene 16 neue Schluessel in allen fuenf
   `l10n_fragments/chat_groups/app_{de,en,fr,it,pt}.arb` sind stabil.

Web verwendet bereits vorhandene `/chat-data/{operation}`-Route mit erweitertem
WebChatController, unveraendertem ActiveTenant-/CSRF-/Sessionkontext.
Flutter benutzt den bestehenden MobileApi-Client. Einstieg fuer Erstellung im
vorhandenen Chat-Appbar bei serverseitigem `can_create_group`; Verwaltung bei
`kind=group`. Erfolgreiche Erstellung oeffnet wieder MobileChatPage. Kein
zusaetzlicher Shell-/Hauptnavigationsumbau erforderlich.

## Sicherheit und Transaktionen

Gruppencommands halten Tenant- und danach Gruppenmetadatenlock. Bestehende
Sends/Pushlieferung verwenden denselben Tenant-Lock. Revisionen verhindern
verlorene Aenderungen. `command_id` ist je Tenant/Actor eindeutig; Wiederholung
mit anderem Inhalt ist 409. Entfernen/Verlassen kann idempotent quittiert werden,
ohne private Metadaten erneut auszugeben. Netzwerkunklare Web/App-Wiederholungen
behalten den kompletten Command, nicht nur seine UUID.

ChatAccess.php: ausschliesslich `create_group` zur bestehenden Legacy-
Admin/Office-Funktionsbehandlung ergaenzt; fremde MobileModuleReleases-Pruefungen
unveraendert. Profile laufen weiter ueber ModulePermissionService.
MobilePushOutbox.php: eine gezielte Source-Aufruf-Erweiterung um Empfaenger-ID,
um historische Gruppenpushes nach Rejoin nicht als generische Pushes zuzustellen.

## Vorstandsfunktionen konfigurieren (30.11.2026)

Im bestehenden Chattoolbar oeffnet der berechtigungsabhaengige Button
**Vorstandsfunktionen konfigurieren** den vorhandenen Chatdialog mit einer
nativen Mehrfachauswahl. Optionen sind ausschliesslich aktive
`club_functions` des aktuellen Mandanten, projiziert nur als `id` und `name`.
Es werden keine Mitglieder-, Personen-, Zuordnungs- oder Kontaktdaten ausgegeben.
Bezeichnungen sind bestehende Vereinsinhalte (unveraendertes `name` in beiden
UI-Sprachen); Bedienelemente und Fehler sind im eigenen DE/EN-Katalog gepflegt.

Die Konfiguration ist nach installierter Tabelle bereits vor dem Gruppen-Opt-in
moeglich. Sie aktiviert weder das Paket noch einen Mandanten und provisioniert
keine Gruppe. Leere Auswahl ist bewusst erlaubt und schliesst die Vorstandsgruppe.
Nur frische aktive Admin-/Office-Konten desselben Mandanten mit bestehendem
Chat-Zugang koennen lesen oder speichern. Dynamische Profile (auch mit
`chat.groups`/`chat.create_group`), API-only-Konten und Supportsimulationen koennen
nicht konfigurieren. Admin-/Office-Konten bekommen dadurch kein Board-Leserecht.

`ChatGroupSystemSettings` liest einen mandantengebundenen Fingerprint der
sortierten bisherigen Funktions-IDs. Speichern prueft unter Tenant-/Account-/
Membershiplocks Rechte und aktive Funktions-IDs erneut. Ein geaenderter anderer
Stand ergibt 409; keine automatische Neufassung/kein stilles Ueberschreiben.
Eine bereits identische gueltige Auswahl wird ohne doppeltes Audit quittiert,
so dass eine unklare Netzwerkantwort sicher wiederholt werden kann.
Zuordnungswechsel und `object_changes` mit Actor, Tenant, vorherigen und neuen
IDs sind eine Transaktion. Ein Auditfehler rollt die gesamte Zuordnung zurueck.

Webadapter: GET `/chat-data/group-system-settings`, POST
`/chat-data/group-system-settings-save`, jeweils bestehender
ActiveTenant-/Session-/CSRF-Kontext. Der Dialog laedt nach 409 erst auf explizites
Aktualisieren neu; nach Zugriffsentzug durch die eigene Konfigurationsaenderung
werden eine offene Board-Historie und der Composer sofort verworfen.

Optionaler persoenlicher API-Adapter: **GET/POST**
`/api/mobile/v1/clubs/{tenant}/chat-groups/system-settings`, Methode
`ChatGroupController::systemSettings`, exakter Routenname
`clubunio.mobile.chat-groups.system-settings`. Registrierung im eigenen
ChatGroupRoutes-File **vor** `{chat}`. Bestehende explizite Routennamen erhalten;
Parent kann diese eine neue Route reviewen. Kein globaler Routen-/Provideredit.
Flutter benoetigt derzeit keine Admin-Konfiguration und keinen neuen Allowlist-
Eintrag; Sichtbarkeit/Zugriff der App-Gruppen folgen sofort der Serverpolicy.

Keine DDL-Aenderung dieses Nachtrags. Neue Service-Datei:
`app/ClubUnio/Mobile/ChatGroupSystemSettings.php`. Erweitert wurden ausschliesslich
die eigenen Chatcontroller/-routes, der vorhandene Web-Chatdialog/JS,
DE/EN-Kataloge, Fach-/Browsertests und diese Doku.

## Gruppenbild-Lifecycle (30.11.2026)

Vor Aktivierung nachgeprueft und gehaertet, ohne weitere Schema-/UI-/Routen-
oder Flutteraenderung:

- Beide vorhandenen Upload-Abbruchadapter rufen jetzt
  `ChatAttachments::removeStaged()` auf. Ein aktuell referenziertes Bild ist
  auch fuer seinen Uploader/Moderator kein abbrechbarer Entwurf mehr (409).
  Entzug von Mitgliedschaft oder Schreib-/Uploadrecht wird frisch geprueft.
- Nachrichtenzuordnung und Gruppenbildzuordnung sind gegenseitig exklusiv.
  Derselbe Upload kann nicht zuerst Bild und danach Nachricht werden oder
  umgekehrt. Bestehende Tenantlocks serialisieren Bindung, Entfernen und Cleanup.
- Ein autorisierter Moderator entfernt/ersetzt das Bild ausschliesslich ueber
  den bestehenden revisionierten Gruppencommand, auch wenn jemand anderes es
  hochgeladen hat. Alte nicht mehr referenzierte Bytes werden in derselben
  Transaktion geloescht; UUID, Hash und Metadaten bleiben als Tombstone erhalten.
  Auditfehler rollen Referenzwechsel und Bytefreigabe gemeinsam zurueck.
- Gleichbleibende Bild-ID und idempotente Command-Replays loeschen/rehydrieren
  keine Bytes. Archivieren behaelt das aktuelle Bild fuer die lesbare Historie.
- Scanabschluss liest unter demselben Tenantlock frisch. Ein spaetes Ergebnis
  kann weder einen bereits bereinigten Upload wiederherstellen noch eine
  inzwischen gebundene saubere Bilddatei nachtraeglich verwerfen. Scanner-I/O
  bleibt ausserhalb der Transaktion.
- Nachrichtentombstones verwenden `removeForDeletedMessage()`: selbst eine
  fruehere inkonsistente Doppelbindung kann kein weiterhin referenziertes
  Gruppenbild loeschen. Umgekehrt behaelt ein noch lebender Nachrichtenanhang
  seine Bytes beim Entfernen einer solchen alten Gruppenbildreferenz.
- Referenzschutz fragt persistierte Gruppenmetadaten ab, unabhaengig von
  Opt-in/aktivierten Mandanten. Deaktivieren/Archivieren macht ein Bild nicht
  zum herrenlosen Entwurf. Die Existenz der Tabelle wird geprueft, damit der
  bisherige Chat auch ohne installierte Gruppenmigration funktioniert.

Es existierte bisher kein Chat-Anhang-Cleanup. Der neue explizite Wartungs-
Service `ChatAttachments::cleanupStaged($tenant, before: $cutoff, limit: 100)`
bereinigt nur nicht nachrichtengebundene, nicht gruppenreferenzierte Bytes
des angegebenen Mandanten. Defaultcutoff: mindestens 24 Stunden alt;
Batchlimit 1..500. Neue/juengere Uploads und fremde Mandanten bleiben erhalten.
UUIDs werden niemals geloescht oder als freie Uploadslots wiederverwendet.
Wiederholungen sind wirkungslos; Upload-Retries sehen `removed`, nicht neue Bytes.

**Keine automatische Ausfuehrung/Scheduler-/Routenregistrierung.** Parent kann
den begrenzten Service nach eigener Wartungsfreigabe aufrufen. SELECT auf
`chat_groups` ist fuer den Schutz persistierter Referenzen auch bei deaktiviertem
Paket erforderlich; fehlende DB-Rechte duerfen nicht durch eine ungeschuetzte
Fallbackbereinigung umgangen werden.

Geaenderte Dateien dieses Nachtrags: `ChatAttachments.php`, `ChatGroups.php`,
`ChatControls.php`, `MobileController.php` (nur cancelAttachment),
`Http/WebChatController.php` (nur attachment-remove), beide
`lang/{de,en}/club_chat_groups.php`, `tests/Feature/ChatGroupsTest.php`, diese Doku.
Fremde Parent-Zugriffsaenderungen in MobileController bleiben erhalten.

## Pruefstand und Grenzen

- Nach Vorstandskonfiguration: **38 Backendtests / 298 Assertions bestanden**
  (`ChatGroupsTest.php`, `ChatAccessPolicyTest.php`). Acht neue Settings-Faelle
  pruefen Vorabkonfiguration ohne Opt-in/PII, Funktionsfreigabe und -entzug bei
  Read/Send/Push, fehlendes universales Admin-Leserecht, frische Rollenpruefung
  auch nach Lock/innerhalb Read-Scope, aktive/mandantenfremde IDs, Fingerprint-
  Konflikte, Wiederholung, Audit-Rollback sowie gemeinsame Web-/API-Projektion.
- `ClubRequirementsRoutesTest.php`: **50 Tests / 662 Assertions bestanden**, ohne
  Datenbankzugriff. Der eigene Settings-Test prueft zudem den exakten neuen Namen
  und GET/POST der registrierten Route. Parent kann deren Vertragsliste um den
  neuen system-settings-Endpunkt erweitern; bestehende Namen wurden nicht ersetzt.
- Chrome-Vollregression: **24 Tests bestanden**, darunter fuenf neue Vorstand-
  Settings-Faelle fuer 320/1280px, Textsicherheit, Konfigurationsrecht, explizite
  Konfliktpruefung und unveraenderten Retry mit sofortiger Historienverwerfung.
  Screenshot `board-settings-320.png` visuell geprueft. Zwei bestehende
  `tests/Browser/module-chat.test.cjs`-Faelle und DE/EN-Sprachpruefung ebenfalls gruen.
- Erweiterter Backendlauf vor der letzten zusaetzlichen Lockpruefung: 57 Faelle,
  37 ausgefuehrt / 293 Assertions, 20 PostgreSQL-Opt-in-Faelle uebersprungen.
  Weder SQL-Migration noch reale DEV-/Stage-/PROD-Daten fuer diese Pruefung genutzt.
- Lifecycle-Nachtrag: **30 ausgefuehrte Tests / 236 Assertions bestanden** mit
  `php vendor/phpunit/phpunit/phpunit tests/Feature/ChatGroupsTest.php
  tests/Feature/ChatAccessPolicyTest.php`. Zwoelf neue Lifecycle-Faelle decken
  Referenzschutz bei Demotion/Leave, echten Web-Abbruchdispatch, beide
  Bindungsrichtungen, Austausch/Entfernen/Replays, Audit-Rollback,
  Archiv-/Opt-in-unabhaengigen Cleanup, Mandantengrenzen, Batch/Alter/Tombstones,
  alte Doppelbindungen, spaete Scanergebnisse und den Legacy-Chat ohne
  Gruppenschema ab.
- Erweiterter Lifecycle-Regressionslauf zusaetzlich mit
  `ChatImageCompressionUploadTest.php` und `WebChatTest.php`: 50 Faelle,
  davon dieselben 30 ausgefuehrt und **20 PostgreSQL-Opt-in-Faelle uebersprungen**.
  Keine neue native PostgreSQL-/HTTP-API-Abnahme durch diesen Chat.
  PHP-Syntax, gezieltes `git diff --check` und DE/EN-Sprachpruefung gruen.
- Urspruenglicher gezielter Backendlauf vor Lifecycle-Nachtrag: `php vendor/phpunit/phpunit/phpunit
  tests/Feature/ChatGroupsTest.php tests/Feature/ChatAccessPolicyTest.php`:
  **18 Tests / 157 Assertions bestanden**.
- Zusaetzlicher Regressionslauf mit ChatTranslationLanguagesTest und
  ChatImageCompressionUploadTest: 20 Faelle / 188 Assertions, davon drei
  PostgreSQL-Opt-in-Faelle uebersprungen; diese sind kein Abnahmenachweis.
- Web: 15 bestehende native Chrome-Fixtures plus vier neue Gruppenfaelle
  bestanden; `node --test tests/Browser/module-chat.test.cjs`: zwei Tests gruen.
  Gruppenpruefbilder liegen lokal unter `%TEMP%/clubunio-web-chat-frontend/`,
  320px-Bild visuell geprueft. Keine Live-/Benutzerdaten in den Fixtures.
- Flutter: `flutter test --no-pub test/chat_group_contract_test.dart
  test/chat_group_page_test.dart test/chat_features_test.dart test/chat_reply_test.dart`:
  **25 Tests bestanden**. Analyse von `chat_group_api.dart`,
  `chat_group_contract.dart`, `chat_group_page.dart`, `chat_page.dart` ohne Befund.
- `php tools/check-translations.php`: gruen; 16 eigene ARB-Schluessel mit
  identischen Schluesselmengen in allen fuenf Quellfragmenten geprueft.
- Isolierte SQLite-In-Memory-Fachtests in `tests/Feature/ChatGroupsTest.php`:
  Opt-in, separate Erstellungserlaubnis, Tenant/Kontakt/Blockgrenzen,
  Idempotenz/Audit, Revision, Moderatorwechsel, Beitritt/Rejoin/Entzug,
  saisonfrische Systemgruppen, Vorstand ohne Admin-/Elternvererbung,
  Pushquelle/-empfaenger, Original-Umfragen/Reaktionen/Deltas und Bildrechte.
- Bestehende ChatAccessPolicy-Regressionssuite und DE/EN-Sprachpruefung ausgefuehrt.
- Native Headless-Chrome-Fixtures fuer vorhandenen Chat und neue Gruppenflows,
  inklusive 320-/1280px-Gruppendialogen. Keine angemeldete DEV-/Live-Abnahme.
- Flutter-Vertragstests ausgefuehrt; API-/Vertragshelfer und Gruppen-UI analysiert.
  Parent hat die Sprachgenerierung inzwischen integriert; gezielte
  Gruppen-Widgettests verwenden isolierte API-Fixtures. Die echte API-Anbindung
  benutzt den inzwischen durch Parent integrierten zentralen Allowlist-Hook.
  Keine vollstaendige native Geraeteabnahme behauptet.
- Parent meldet erfolgreiche Native-QA aller sechs Migrationen/18 Tabellen
  auf einem reinen Source-Schema, ohne DEV-Schreibzugriffe. Dieser Nachtrag
  aendert keine Migration. PostgreSQL-Lock-/Racepruefung und Runtime-Ownerrechte
  separat abnehmen; keine Live-Pruefung/Refresh durch diesen Chat.
- Physischer Push, Kamera/Dateipicker, grosse aktive Gruppen, native Screenshots
  und gleichzeitige Entzuege auf PostgreSQL separat abnehmen.
- Gruppenbild-Entfernen, Doppelbindung, Freigabe und Cleanup sind durch den
  Lifecycle-Nachtrag abgesichert und mit isolierten Fachtests geprueft.
  Echte gleichzeitige PostgreSQL-Ausfuehrung bleibt eine gesonderte Abnahmegrenze.
- Kontaktpruefung ist absichtlich konservativ: bei mehr als 40 identischen
  Kontaktnamen kann ein nicht in der begrenzten Namenssuche enthaltener Kontakt
  nicht hinzugefuegt werden; keine breitere Namensauskunft als Ersatz.

## Eigene Dateien

Backend neu: ChatGroups.php, ChatGroupController.php, ChatGroupRoutes.php unter
`app/ClubUnio/Mobile/`; eigene Migration, Config, DE/EN-Kataloge,
`tests/Feature/ChatGroupsTest.php` und diese Doku.
Zusaetzlich neu: `app/ClubUnio/Mobile/ChatGroupSystemSettings.php`.
Backend erweitert: ChatAccess.php (eine Funktionsliste), ChatService.php,
ChatAttachments.php, ChatControls.php, ChatPushPublications.php, MobilePushOutbox.php (ein Aufruf),
`app/ClubUnio/Mobile/MobileController.php` (nur Anhangabbruch, fremde Aenderungen erhalten),
`app/ClubUnio/Http/WebChatController.php`,
`resources/views/clubunio/chat/page.blade.php`, `public/js/clubunio-chat.js`,
neu `public/js/clubunio-chat-groups.js`, Browserfixture/-tests in
`tests/Frontend/web-chat.browser.test.mjs`.
Flutter neu: `chat_group_{api,contract,page}.dart`,
`test/chat_group_contract_test.dart`, `test/chat_group_page_test.dart`, fuenf eigene ARB-Fragmente.
Flutter erweitert: ausschliesslich `lib/clubunio/mobile/chat_page.dart`.
Globale README/Roadmap/Provider/Routes/PermissionCatalog und generierte
Flutter-Kataloge wurden durch diesen Chat nicht editiert.
