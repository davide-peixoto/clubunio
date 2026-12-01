# Owner-Support aus der Plattform

Stand 01.12.2026. Auf DEV aktiviert und nativ geprueft; Stage/PROD unveraendert.
Der bisherige vereinsbezogene Nur-Lesen-Support bleibt unveraendert.
[DEV-Abnahme, native Loginpolicy und Rueckweg](CLUBUNIO-OWNER-DEV-20261201.md).

## Bedienung

Unter `/platform/tenants/{id}` oeffnet die kompakte Kopfaktion
**Verein als Support oeffnen** einen nativen Dialog. Ein persoenlicher aktiver
Plattformadministrator kann nach Eingabe eines
Supportgrunds (10 bis 500 Zeichen) einen der beiden Modi starten:

- **Administrativer Vollzugriff:** Verwaltungsfunktionen des ausgewaehlten Vereins
  unter der eigenen Identitaet. Kein gemeinsames Supportpasswort und keine
  persistente Vereinsmitgliedschaft.
- **Benutzeransicht pruefen:** Auswahl eines aktiven persoenlichen Vereinskontos.
  Dessen tatsaechliche Sichtrechte werden verwendet. Nur die expliziten lesenden
  Dashboard-, Fachlisten-/Detail- und Portalrouten der vorhandenen
  `ImpersonationMiddleware::safeRoute()` sind erlaubt. Schreibaktionen,
  Downloads, Integrationsseiten und Livewire-POSTs einschliesslich dessen
  Filter-/Tab-/Seitenwechsel sind gesperrt. Dies ist eine Diagnoseansicht und
  keine vollstaendig interaktive Benutzersimulation.

Ein Banner zeigt Verein, handelnden Owner, gegebenenfalls das Zielkonto und
Beenden. Rueckkehr zur Plattform und anschliessendes Beenden ermoeglichen den
Vereins-/Moduswechsel. Verschachtelte Support-/Simulationssitzungen sind gesperrt.
Die Form bleibt bis zum Oeffnen des Dialogs verborgen. Eindeutige Vereins-IDs
verbinden Trigger, Dialogtitel, Hilfetexte und Felder. Validierungsfehler oeffnen
nur den zuvor abgesendeten Vereinsdialog erneut; Grund und Zielkonto bleiben
erhalten. CSRF, POST-Ziel und fachliche Validierung sind unveraendert.

Es gibt **keine feste Laufzeit fuer Owner-Support**. Normale Abmeldung,
Sitzungsablauf, bestehende OIDC-/MFA-Frische und zentraler Sitzungswiderruf bleiben
wirksam. Das ist kein neuer 15-/30-Minuten-Supporttimer. Insbesondere wird die
bestehende MFA-Frische der Plattformanmeldung nicht verlaengert.

## Identitaet, Mandant und Nachweise

`OwnerSupportMiddleware` validiert die originale Anmeldung vor jeder Anfrage:
aktiver persoenlicher Plattformadmin, nicht beendete Supportsitzung, gleicher
Ursprung, keine Vereinsdomain. Ein beim Start gebundener AccountSecurity-Stamp
wird mit dem frisch geladenen Konto verglichen; Passwort-/Sitzungswiderruf und
fehlender Stamp beenden den Zugriff. Bei Plattform-OIDC werden HTTPS, exakter
Ursprung und normale Anmeldefrist erneut geprueft. Die weitere Pruefung delegiert
an die **installierte** `RequirePlatformAdministrator`-Policy: der kanonische
Stand verlangt den bestehenden WebAssurance-/MFA-Nachweis. Die bisherige native
DEV-Variante besitzt diese Klasse und den Plattform-MFA-Sessionnachweis nicht;
dort werden die bestehende OIDC-Policy und der neue Support-Stamp verwendet.
Das erweitert keine native Loginpolicy und behauptet keine nachgewiesene
Plattform-MFA fuer diesen Altstand.

Im Vollzugriff wird ausschliesslich fuer den laufenden Request der originale
Owner als Backofficebenutzer gesetzt. `OwnerSupport::allows()` prueft die
Plattformfreischaltung und nicht beendete Supportsitzung nochmals frisch; die
Capability gilt nur fuer genau diesen Actor und Verein. Account-/Modulrechte,
Benutzerverwaltung, Einstellungen, Mitgliederzugriff, Planung, Clubhaus,
Sync-Auftragserfassung und Finanz-Migrationsdienste beruecksichtigen sie.
Datensatz-/Vereinsgrenzen und fachliche Freigaben bleiben bestehen.

In der Benutzeransicht werden beide Webguards nur fuer den Request auf das
Zielkonto gesetzt, ohne Login als Zielbenutzer und ohne administrative Capability.
Der originale Owner und das Zielkonto stehen getrennt im Audit. Das Zielkonto
und dessen Vereinszugang werden bei jeder Anfrage frisch geprueft. Die
Plattform selbst verwendet weiterhin den originalen Owner.

Nach dem Request werden Guardidentitaeten, temporaere Passwort-Hash-Kontexte und
Requestattribute wiederhergestellt. Start/Ende rotieren Session-/CSRF-Kennung;
der Kontextwechsel rotiert die Vereinsrevision, damit alte Mutationformulare
keinen neuen Vereinskontext verwenden. Kein API-/App-Login und kein
Hintergrundjob erhaelt automatisch eine Supportberechtigung. Asynchrone
Fachauftraege behalten ihre eigenen Anbieter-, Actor- und Mitgliedschaftsgates;
ein spaeterer Worker darf diese Request-Capability nicht rekonstruieren.

`owner_support_sessions` speichert Actor, Verein, optionales Zielkonto,
Anmeldeguard, Grund und Start/Ende, bewusst ohne `expires_at`.
`tenant_audit_actors` trennt historische Actor-Zuordnung von Vereinsrechten:
bisherige Mitgliedschaften werden als Attribution uebernommen; neue
Mitgliedschaften und administrative Supportsitzungen registrieren die
urspruengliche Identitaet per Datenbanktrigger. Supportattribution verweist
zusaetzlich mit Vereins-/Actor-Fremdschluessel auf die erste Supportsitzung.
Der Supporttrigger verlangt einen aktiven persoenlichen Plattformadministrator.
Keine Berechtigungspruefung liest diese Registry. Sie wird beim Beenden nicht
geloescht, damit historische Fachjournale gueltig bleiben.

Die Migration stellt ausschliesslich zusammengesetzte Actor-Fremdschluessel von
`tenant_accounts` auf diese Registry um: `actor_id`, `created_by`, `updated_by`,
`reviewed_by`, `requested_by`, `published_by`, `preview_by`, `issued_by`,
`confirmed_by`, `cancelled_by`, `imported_by`, `signed_by`, `shared_by`, `reset_by`,
`verified_by`, `response_reviewed_by`, `connected_by`, `recorded_by`, `approved_by`
sowie `guided_commands.account_id`. Das ist erforderlich, damit beispielsweise
`MemberService` mit dem persoenlichen Owner als Actor ins Fachjournal schreiben
kann. Namen, Validierungsstatus, Deferrability und Loesch-/Updateverhalten der
vorhandenen Constraints bleiben erhalten. Konto-/Empfaenger-/Zugangszuordnungen,
`assigned_to` und `delegated_actor_id` bleiben Mitgliedschafts-Fremdschluessel.
Sie werden ausdruecklich nicht fuer Support aufgebrochen.

`platform_changes` erfasst `support.start`, `request`, `response`, `blocked`,
`failed`, `stop`, `logout`, `revoked` und `target_revoked` mit Sitzungskennung.
Anfragemetadaten enthalten Routenname/Methode/Status, keine Querystrings,
Requestbodies oder Antwortinhalte. Bestehende Fachaudits behalten den persoenlichen
handelnden Account. Normale Sessionvernichtung ohne beobachteten Logout kann
eine Datenbankzeile ohne `ended_at` hinterlassen; ohne originale Browseranmeldung
ist sie trotzdem unbrauchbar. Das Journal ist kein extern unveraenderliches Archiv.

Externe Aktionen behalten bestehende Providerfreigaben und Bestaetigungen.
Keine Bankzahlungen, kein automatischer Testversand. Die parallel in Bearbeitung
befindlichen neuen Clubhaus-Reservations-/Import-/Benachrichtigungsdienste
behalten ihre direkten Mitgliedschaftsgates. Persoenliche Clubhausanfragen
werden im Supportmodus nur mit echter eigener Vereinszuordnung angeboten;
Verwalten/Freigeben bestehender Anfragen bleibt moeglich. Neue Menueimportjobs
brauchen zusaetzlich die normalen Menue-Schreibrechte ohne Support-Capability,
weil der spaetere Worker diese temporaere Berechtigung nicht uebernimmt. UI und
Service sperren unbrauchbare Starts vor Dateiverarbeitung/Queueanlage mit
DE/EN-Hinweis. Direkte Menuebearbeitung und Pruefung vorhandener Importresultate
bleiben moeglich. Eigentums-Fremdschluessel werden nicht aufgeweicht.

## Migration und Rueckweg

Gezielt `database/clubunio/2026_12_01_030011_owner_support.php` auf der bestaetigten
ClubUnio-Zieldatenbank ausfuehren, nach privater gepruefter Sicherung. Keine
Vollmigration fremder paralleler Pakete, keine Konten-/Rechte-/Datenuebernahme.
Runtime braucht SELECT/INSERT/UPDATE auf `clubora.owner_support_sessions`,
SELECT/INSERT auf `clubora.tenant_audit_actors` (auch fuer die mit Runtime-Rechten
laufenden Trigger) sowie bestehende INSERT-Rechte im Plattformjournal. PUBLIC
hat keine Tabellen-/Triggerfunktionsrechte. Die Migration sperrt
`tenant_accounts` waehrend Backfill/Triggeranlage gegen konkurrierende Writes;
die gezielten FK-Aenderungen benoetigen zusaetzliche DDL-Sperren. In einem
geplanten kurzen Wartungsfenster ausfuehren, nicht parallel zu Datenimporten.
Keine neuen Plattformadministratoren werden durch die Migration angelegt.

`routes/clubunio-owner-support.php` wird aus den Plattformrouten geladen.
Middlewareintegration betrifft die globale Webgruppe, Middlewareprioritaet und
Filamentrouten einschliesslich Routecache. Beim Serverrelease bestehende native
Authentifizierungsvarianten gezielt zusammenfuehren und den Routecache erneuern.
Vor Auslieferung DB-Migration zuerst; erst dann UI/Supportcode freigeben.

Rueckweg: vorherige gepruefte Laufzeitdateien wiederherstellen und Caches unter
dem korrekten Instanzbenutzer neu aufbauen. Supportsitzungen vorher beenden;
Tabelle und Journal erhalten. `down()` verweigert das Loeschen der Historie.

## Lokale Abnahme

Zusaetzlich erfolgreich: GitHub-Lauf46536576805 mit nativen PostgreSQL16-
Migrationen, Registrytriggern, Actor-FKs und echtem Mitgliederimport unter Owner-
Identitaet ohne Vereinsmitgliedschaft. Details und Link im
[Paketnachweis](CLUBUNIO-OWNER-COCKPIT.md#github-abnahme-und-synchronisation).

`php vendor/phpunit/phpunit/phpunit tests/Feature/OwnerSupportTest.php`:
14 Tests / 154 Assertions erfolgreich, synthetisches SQLite mit isoliertem
`clubora`-Schema und gesperrten externen HTTP-Aufrufen. Geprueft:

- Eigene Identitaet, mutierende Fachrequests, keine persistente Vereinszuordnung.
- Zeitreise um fuenf Tage ohne neuen Supporttimer; ausdrueckliches Beenden.
- Sofortiger Plattformwiderruf, fremder Verein, verschachtelter Start, fremder Actor.
- Erneute Sitzungsgueltigkeitspruefung innerhalb einer Mutation, Herkunftswechsel
  und ausdruecklicher Plattformlogout mit geschlossenem Supportdatensatz.
- Fehlender Support-Stamp sowie frischer Passwort-/Sessionversionswiderruf.
- Echter Plattform-OIDC-Guard, MFA-Nachweis, regulaerer Ablauf und Guard-/Hash-Restore.
- Benutzeransicht mit tatsaechlichen Rechten, Schreibsperre und Zielwiderruf.
- Echte `MemberService::create()`-Mutation mit zusammengesetztem Audit-FK zur
  Actorregistry: Owner bleibt Actor ohne Mitgliedschaft; Attribution allein
  erlaubt nach Beenden keinen Vereinszugriff. SQLite verwendet hierzu einen
  kleinen Attributionstrigger als Fixture, nicht die PostgreSQL-Migration.
- Clubhaus: Verwalten/Freigeben ohne persoenliche Mitgliedschaft, gesperrte
  persoenliche Anfrageanlage, Queueimport nur mit echten normalen Menue-Rechten,
  Wiederherstellung temporaer entfernter Autorisierungskontexte.

Fuer die native DEV-Laufzeit liegt `tools/owner-support-dev-qa.php` bereit:
exakte PostgreSQL-/DEV-Identitaet, Runtime-Tabellenrechte, synthetische
Plattform-/Vereinskonten und Fachdaten innerhalb einer vollstaendig
zurueckgerollten Transaktion. Er prueft Registrytrigger, echte Mitgliederanlage
mit persoenlichem Actor, Nur-Lesen-Zielkonto, normalen Ablauf und Herkunftsgrenze.
HTTP-Aufrufe sind gesperrt, Mail und Queue gefakt. Das ist ein explizit
synthetischer Konsolen-Servicekontext, kein behaupteter interaktiver
Passwort-/OIDC-/MFA-Login. Der Helfer ersetzt keine Browserabnahme.

Native PostgreSQL-DDL-/Fachabnahme, angemeldete Desktop-/Mobil-Browserabnahme und
instanzspezifischer Serverrollout stehen noch aus. Die Tests behaupten keine
produktive Provider-, Finanz-, App- oder parallele Clubhausabnahme.
