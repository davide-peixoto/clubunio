# Clubhaus-Anfragen: Benachrichtigungsvertrag

Stand: 01.12.2026. Inzwischen auf DEV und anschliessend Stage migriert und
ausgerollt; keine echte Testnachricht und keine E-Mail-Integration.
Finale Abnahme und Grenzen: [Release-Nachweis](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md).

## Source und Integration

`ClubhouseRequestNotifications::recordInTransaction(int $tenantId, int $requestId,
string $operation, ?int $actorId, int $eventId): void` wird direkt nach dem Insert
in `clubora.clubhouse_request_events` IM Businesscommit aufgerufen. Der
Reservations-Agent hat diesen Hook in `ClubhouseRequestService::journal`
integriert. Es werden nur Identitaeten, Operation und Zeit gespeichert.

Operationen: `created`, `claim`, `reply`, `request_information`, `confirm`,
`reject`, `cancel`. Settings-/Ressourcen-/Blockevents ohne request_id sind
ausgeschlossen. Public-Anfragen haben keinen owner_account_id; sie erzeugen
weder Konto noch Vereinszuordnung und keine externe Bestaetigung.

`changed(tenantId, requestId, operation, ?actorId)` ist nur noch ein
leichtgewichtiger Kompatibilitaetshook ohne DB-Fanout. Der Eltern-Agent entfernt
seinen afterCommit-Listener wieder: kein synchroner Tenant-/Empfaengerfanout
im HTTP-Request. Sourcejournal und Intent IM Businesscommit sind die Queue.
Nur der Worker materialisiert Notifications/Inbox/Pushoutbox.
`replay(tenantId, limit=100)` reconciliert auch Sourceevents ohne Intent;
`processNext(tenantId): bool` verarbeitet hoechstens ein Sourceevent. Source-ID
und Mandant sind die dauerhafte Deduplizierungsidentitaet, nicht der Zustand
oder der Text der Anfrage. Mehrere gleiche Operationen bleiben getrennte Events.

Der Eltern-Agent laedt `routes/clubunio-clubhouse-notification-workers.php`
bereits aus seiner console.php. Die eigene Workerdatei registriert nun auch
den minutlichen Scheduler. Aufruf:
`clubunio:clubhouse-notifications {tenant_id?} {--limit=20} {--tenants=20}`.
Ohne tenant_id werden pending Mandanten verarbeitet. Der Command erlaubt
nur die exakten PostgreSQL-Datenbanknamen clubunio_dev/clubunio_stage und
verifiziert current_database(). Kein globaler
Queuewechsel. Der allgemeine Pushworker bleibt die einzige FCM-Zustellstelle.

### Begrenzter All-Tenant-Scheduler

Der vorhandene Scheduler plant --limit=20 --tenants=20 mit everyMinute() und
withoutOverlapping(30). Kein neuer Cron/Queueworker. Es gilt EIN gemeinsames
Budget von maximal 20 Sourceevents ueber maximal 20 Mandanten, nicht 20 je
Mandant. Der Worker prueft zwischen Events ein 45-Sekunden-Budget; ein bereits
gestartetes atomisches Fanout wird nicht halb abgebrochen. DBfehler werden je
Event erfasst, andere Events/Mandanten bleiben innerhalb des Budgets erreichbar.

Der when-Guard prueft driver und exakten DB-Namen aus Konfiguration ohne
DB-Abfrage; der Command verifiziert zur Laufzeit current_database(). Der Test
weist null DBqueries bei Artisan-/Schedulerregistrierung nach. Keine Abfrage
vor der DDL, keine PROD-Aktivierung. Pending Mandanten werden erst bei Ausfuehrung
ermittelt. Die letzte Versuchzeit je Tenant (auch seiner erledigten Events)
ordnet stark beschaeftigte/fehlerhafte Tenants hinter laenger nicht bediente.
last_attempt_at in der eigenen Migration ist dafuer jetzt erforderlich.
Mandantengezielte manuelle Aufrufe bleiben moeglich. Beide leeren Workercommands
wurden auf DEV/Stage erfolgreich ausgefuehrt, ohne Provideraufruf.
Da dort kein allgemeiner Laravel-Scheduler aktiv ist, fuehren die neuen
clubunio-dev-clubhouse.timer / clubunio-stage-clubhouse.timer ausschliesslich die
beiden Clubhaus-Commands aus. Vor einer spaeteren globalen Scheduleraktivierung
diese Timer abschalten; SQL-Claims/Intents bleiben zusaetzlich dedupliziert.
Stage delivery_enabled bleibt false; kein FCM-Worker neu aktiviert.

## Rechte und Inhalte

Aktive Konten im richtigen Mandanten mit frischem
`ClubhouseReservationAccess::allows(update|approve)` erhalten Mitarbeiter-
Benachrichtigungen. Dieser bestehende Accessadapter vereinigt Modulrechte
`clubhouse_requests.update/approve` und aktive explizite Grants
`requests_write/requests_approve`. view allein reicht nicht.
Der aktuelle Eigentuemer erhaelt Status-/Antwortoperationen einschliesslich
claim, aber nicht nur die eigene Erstellung. Keine Rechte werden vergeben.

Historischer Empfaengernachweis allein ist keine Berechtigung: Zielauflosung
und Pushzustellung verlangen weiterhin aktuellen Mandanten-/Owner-/Manager-
Zugriff. Page-/GET-Rechtesnapshots werden an diesen Grenzen nicht wiederverwendet.
Mobile verlangt zusaetzlich persoenlich sichtbares Modul `Clubhaus` ueber
MobileModuleSettings (inklusive Release-/Profilpolicy), aktive Sitzung und
bestehende Device-/Bindingrevisionen. Opt-out sperrt Push, nicht die Inbox.

Kind `clubhouse_request` (17 Zeichen) referenziert die request_id. Datenpayload
enthaelt nur die vorhandenen Routing-IDs plus Protokollversion/Kind, keine
Kontaktdaten, Betreff-, Antworttexte oder URLs. Titel/Body kommen fest aus
`lang/de/clubhouse_notifications.php` bzw. `lang/en/clubhouse_notifications.php`;
Fallback Deutsch. Mobile Inbox lokalisiert bei Abruf erneut.

MobilePushTargets gibt erst nach frischer Authentifizierung request_id zurueck.
WorkNotificationHub verwendet nach derselben aktuellen Fachpruefung die Page
`ClubhouseRequests::getUrl(['tenant'=>slug,'request'=>id])`. Die Page muss den
Request ebenfalls frisch autorisieren; ihre Implementierung besitzt der Eltern-Agent.

## Clientgrenze

Inbox und FCM verwenden getrennte Kompatibilitaetsnachweise. Neue Apps senden
`inbox_kinds=clubhouse_request` bei allen persoenlichen Inbox-Aufrufen,
einschliesslich Zaehlern und Lesebestaetigungen. Ohne diesen exakten Formatstring
werden die neuen Kinds dort ausgeblendet, nicht geloescht oder als gelesen markiert;
alte Apps scheitern deshalb nicht an ihrer geschlossenen Typvalidierung.
Das Merkmal ist keine Berechtigung. Normale Ziel-/Mandantenpruefungen bleiben
wirksam, und Push-Opt-out sperrt weiterhin nicht die kompatible Inbox.

Es gibt KEIN vorhandenes Session-Metadatenfeld; device_name und beliebiges
Session-/Request-JSON sind kein Nachweis. Mit Faraday abgestimmter konkreter
Transport: PersonalPushRepository.bind sendet bei bestehendem PUT push/devices
`supported_kinds: ['clubhouse_request']`; POST status/DELETE bleiben unveraendert.
Faraday liefert die App-Kindbehandlung und frische Target-/Requestauflosung.

MobilePushDevices::register ist jetzt nach expliziter Freigabe gezielt ergaenzt:

- Validator supported_kinds: sometimes|array|list|max:1, jedes Element string und
  Rule::in(['clubhouse_request']), keine weiteren Keys/Rechte daraus ableiten.
- Nach dem Binding-Upsert IM SELBEN DBcommit registerCapabilities($actor,
  $session, $bindingId, $data['supported_kinds'] ?? []) aufrufen.
- Der Hook muss auch bei unveraendertem Token/Binding laufen. Fehlende/empty
  Deklaration loescht alten Nachweis (Legacy-Downgrade fail-closed).

Der Service prueft aktives NichtAPI-Konto, lebende authentifizierte Session,
passendes nichtwiderrufenes Binding/Geraet und speichert nur die explizit
akzeptierte Capability in clubhouse_push_capabilities, gebunden an
binding_id/account_id/session_id/device_id/device_revision/binding_revision.
Outbox prueft diese DB-Zeile bei Enqueue UND Delivery. Rotation, Sessionwechsel,
Widerruf oder neue Registrierung ohne Capability sperren alte Nachweise.
Die Deklaration ist ausschliesslich Protokollkompatibilitaet, niemals eine
Authentifizierungs-/Fachberechtigung; alle bestehenden Rechte-, Modul-, Tenant-
und Opt-out-Grenzen werden separat frisch geprueft. Alte Apps bleiben ohne
Nachweis inbox-only, neue Apps erhalten mit dem integrierten Hook echten Push
ueber den bestehenden Worker. Keine Provideraufrufe wurden hier ausgefuehrt.

Nur DEV/Stage aktivieren. Runtime-Varianten des bestehenden Registerendpoints
und Providers muessen explizit zusammengefuehrt werden, nie vollstaendig
ueberschreiben. Wenn 010030 bereits angewandt wurde, den neuen Capability-
Tabellenteil in einer separat freigegebenen additiven Folgemigration ausliefern,
nicht die Migrationshistorie zuruecksetzen.

## Dauerhaftigkeit und Fehler

Fanout sperrt Mandant und Intent. Notifications, Empfaengerledger, Inbox,
globale Pushoutbox und completed_at werden gemeinsam committed. Ein Fehler
rollt diese Projektionen vollstaendig zurueck, behaelt den Intent und schreibt
`fanout_failed` plus attempts. Replay kann den rein lokalen DB-Fanout erneut
versuchen, ohne bereits committete Events doppelt zu projizieren.
Es gibt keine Abhaengigkeit von einem erfolgreichen Queue-Dispatch.
Providerunsicherheit verbleibt ausschliesslich in der bestehenden globalen
Outbox als attention/delivery_uncertain, ohne automatischen Versand-Retry.

## Migration und Abnahme

Migration `2026_12_01_010030_clubhouse_request_notifications.php` folgt 010020.
`sql()` ist offline abrufbar; neue Intent-/Empfaenger-/Capabilitytabellen,
Intent.last_attempt_at und Tenant-Sourceidentitaet. Vorhandene reine kind-/object_type-CHECKs in Pushoutbox,
Inbox und Notifications werden aus dem DB-Katalog gelesen und additiv um
den neuen Wert erweitert. Bekannte und unbekannte bestehende Werte bleiben
erhalten. Gemischte Checks werden nicht aufgeweicht: sie brechen mit explizitem
Reviewfehler ab. Vor einer echten Migration native PostgreSQL-DDL pruefen,
Ownerrechte und minimale Runtimegrants separat abnehmen. Kein destruktives down.

Synthetische Tests: `tests/Unit/ClubhouseRequestNotificationsTest.php`.
Isoliertes SQLite :memory:, Fake-Rechte, Fake-HTTP/Mail und FCM-Aufrufzaehler;
keine Verbindung zu DEV/Stage/PROD und keine echten Empfaenger. Enthalten sind
Rechteentzug vor Enqueue/Delivery, Fremdmandant, reine Leser, aktive/inaktive
Grants, Owner/Public, Callback-Crashgap, DB-Fanoutfehler, Wiederaufnahme,
Deduplizierung, Modul-/Client-/Device-/Sessiongrenzen, IDs-only, DE/EN und
uncertain=attention. Native PostgreSQL-Ausfuehrung bleibt offen.

Exakter gezielter Aufruf (historisch 28/305, dann 31/319; jetzt um echte
Registrierung/Rebinding/Validator und Schedulerbudget/Fairness erweitert:
36 Tests / 354 Assertions gruen, FCM-Aufrufzaehler null):

```powershell
php vendor/bin/phpunit tests/Unit/ClubhouseRequestNotificationsTest.php tests/Feature/MobilePushPresentationTest.php tests/Feature/WorkHubTest.php tests/Feature/MobileNotificationReadPerformanceTest.php
```

Zusaetzlich getestet: Capabilityentfernung vor Delivery, beide Revisionswechsel,
fremde Session/Konto, manipuliertes Session-JSON und unbekannte Capabilitywerte.
