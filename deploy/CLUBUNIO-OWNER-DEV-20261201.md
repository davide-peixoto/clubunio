# Owner-Plattform auf DEV – 01.12.2026

Aktiv: <https://dev.clubunio.ch/platform/owner>.
Vereinscockpit unter `/platform/tenants/{id}` mit Einrichtung, Import,
Subscriptions, SMTP und Support ohne festen Supporttimer.
Stage und PROD wurden nicht veraendert; ihre Owner-Tabellen sind weiterhin abwesend.

## Nachfolgendes UI-Redesign und angemeldete Abnahme

Am selben Tag die Plattform im ClubUnio-Template neu aufgebaut und in der
angemeldeten Chrome-Sitzung auf Desktop und Mobil abgenommen. Neue Auslieferung,
Dateihashes und Rueckweg: [Plattform-Redesign](CLUBUNIO-PLATFORM-REDESIGN.md).
Die folgenden Abschnitte dokumentieren weiterhin den urspruenglichen Fachrelease.

## Auslieferung

83 gepruefte Dateien als gezieltes Delta auf dem vorhandenen Pi-Release
`/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1` installiert.
Grundlage ist Owner-Commit `1d0f310b`, mit den unten beschriebenen Support-
Kompatibilitaetskorrekturen. Vorhandene Clubhaus-Erweiterungen bleiben erhalten.
Kein Servercheckout, keine komplette Kopie einer anderen Instanz, kein Datenrefresh.

Alle bestehenden Dateien wurden aus ihrem tatsaechlichen DEV-Stand mit dem
gezielten Owner-Delta zusammengefuehrt. Ein Konflikt in `CampaignMailQueue`
wurde bewusst aufgeloest: native Nachrichtentexte, Array-Testtransport und
Versandgates erhalten, ausschliesslich Vereins-SMTP ergaenzt.
`deploy/owner-dev-campaign-runtime.patch` dokumentiert diesen nativen Unterschied.
Neue SQL-/Quellreferenzen verwenden das physische DEV-Schema `clubunio`.

`.env`, gecachte Konfiguration, private KI-Zugaenge, vorhandener Berechtigungskatalog
und native Sicherheitsvarianten sind unveraendert. Routen- und Viewcache neu
erstellt, FPM neu geladen. Pushdienst, Support-Triage und Clubhaus-Timer bleiben
im bisherigen Betrieb; keine neuen externen Versandfreigaben oder Scheduler.
Nur die aktuelle DEV-Logdatei wurde auf die vorhandene Runtime-Gruppe und Modus660
korrigiert, damit der Webprozess Fehler weiterhin protokollieren kann.

## Datenbank und Sicherung

Exaktes Ziel `clubunio_dev` auf dem VPS; DDL ausschliesslich als PostgreSQL-Owner.
Fuenf Migrationen `2026_12_01_030010`, `030011`, `030020`, `030030`, `030040` im
nativen Migrationsledger. Keine anderen offenen Migrationen ausgefuehrt.

Vorheriger Vollabzug privat verschluesselt mit vorhandenem Backup-Hauptschluessel,
Entschluesselung und kompletter `pg_restore`-Lesetest geprueft. Vollstaendig in
einer privaten Wegwerf-Datenbank wiederhergestellt: **305 Tabellen**. Darauf alle
fuenf echten Migrationen ausgefuehrt, anschliessend Testdatenbank entfernt.
Zusaetzlich exakte DEV-DDL auf der echten DEV-Verbindung in einer zurueckgerollten
Transaktion geprueft, erst danach verbindlich angewandt.

Verschluesselte Sicherung und private Belege auf VPS:
`/root/clubunio-releases/owner-platform-dev-20261201/`.
Ciphertext-SHA256:
`484705c71166f59f34e61f2550f3473c376788ae230f81b74c65ace425c6da3c`.

85 vorhandene Vereinszuordnungen im separaten Auditregister erfasst;
41 zusammengesetzte Actor-FKs gezielt auf dieses Register umgestellt.
Mitgliedschafts-, Besitzer-/Empfaengerreferenzen bleiben bestehen.
Vereinszuordnungen, Plattformfreischaltungen und Berechtigungsprofile wurden
vorher/nachher gehasht: unveraendert. Nur neue Tabellen/Sequenzen erhielten die
gezielt erforderlichen Runtime-Rechte. Keine neuen echten Plattformadmins,
Mitglieder, Subscriptions, SMTP-Profile oder Supportsitzungen angelegt.

## Native Authentifizierung und fachliche Grenzen

DEV besitzt einen aelteren OIDC-Plattformvertrag ohne kanonische
`KeycloakWebAssurance`-Klasse bzw. entsprechenden gespeicherten MFA-Nachweis.
Der Supportdienst erfindet deshalb keinen solchen Nachweis und fuehrt keine
pauschale Loginumstellung aus. Er prueft die **installierte**
`RequirePlatformAdministrator`-Policy bei jedem Plattform-Supportrequest:
urspruenglicher Plattformguard, exakter HTTPS-Ursprung, bestehende normale
Sitzungsgueltigkeit und frische persoenliche Plattformfreischaltung.
Kanonische Installationen behalten dadurch weiterhin ihre staerkere MFA-Policy.
Zusaetzlicher Support-Stamp beendet Zugriff bei Passwort-/Sitzungswiderruf;
fehlender Stamp sperrt geschlossen. Kein neuer fester Supporttimer.

Persoenliche Clubhausanfragen benoetigen weiterhin eine echte Vereinszuordnung,
weil sie einen Mitgliedschafts-Besitzer speichern. Owner-Support darf vorhandene
Anfragen weiterhin verwalten/freigeben, wird aber nicht zum kuenstlichen Mitglied.
Neue asynchrone Speisekartenimporte lassen sich nur starten, wenn der Actor auch
ausserhalb der temporaeren Support-Capability die noetigen Menue-Rechte hat.
Ungeeignete Starts werden vor Dokument-/Providerverarbeitung gesperrt und in der
Oberflaeche erklaert. Bestehende Jobs und Providerfreigaben bleiben unveraendert.

## Abnahme

Unter dem echten DEV-Runtimekonto mit nativer PostgreSQL-Verbindung:

- **29 Plattformpruefungen:** Fortsetzen/Revision, Teamimport/Vorschau/Idempotenz,
  Vereinsgrenzen, Subscription-Berechnung/Vorschau, Kennzahlen, Betriebsnachweise,
  SMTP-Verschluesselung/Passworterhalt und vollstaendiger Fixture-Rollback.
- **45 Supportpruefungen:** Runtime-Minimalrechte, echte Registrytrigger,
  persoenlicher Owner ohne Mitgliedschaft, echte Mitgliederanlage ueber
  `MemberService` samt Actor-FK, Zielrechte/Nur-Lesen, Abmeldung, Herkunft und
  normale native Sitzungsgueltigkeit. Kein interaktiver Login behauptet.
- **12 Renderpruefungen:** Dashboard, Betrieb, Vereinscockpit, Einrichtung,
  Subscription und SMTP jeweils DE/EN. Synthetische Actor-/Vereinsdaten,
  vollstaendig zurueckgerollt, keine Mail-/HTTP-/Queue-/Providerzustellung.

Insgesamt **86 native Runtime-/Renderpruefungen** erfolgreich. Die anschliessende
Inventur bestaetigte alle 83 Dateihashes und keinen Wartungsmodus.
Neue Supportsitzungs-/Onboarding-/Import-/Subscription-/SMTP-Tabellen waren
nach den Tests leer; Mitgliedschaften und Auditregister jeweils 85 Zeilen.

HTTPS: `/up`200, geschuetzte Owner-/Betriebs-/Subscriptionseiten302 zur bestehenden
Anmeldung, `/api/mobile/v1/context` ohne Token401; CSS/React-JavaScript200 mit
exakten Pakethashes. Browser bestaetigt die Weiterleitung zur normalen
Keycloak-Anmeldung. Die damals noch offene angemeldete Desktop-/Mobilabnahme
wurde anschliessend mit dem [Plattform-Redesign](CLUBUNIO-PLATFORM-REDESIGN.md)
abgeschlossen. Die urspruengliche Console-/Renderpruefung bleibt davon getrennt.

Lokale gezielte Folgepruefung: 49 Tests/331 Assertions erfolgreich;
Owner-Support abschliessend 14 Tests/154 Assertions, DE/EN-Pruefung 3076
JSON-Schluessel plus PHP-Gruppen ohne offenen Literaltext.

Release-/Kompatibilitaetsquellen als `8117fe15` auf `origin/codex/support-center`
synchronisiert. [GitHub-Lauf46596587922](https://github.com/davide-peixoto/clubunio/actions/runs/46596587922)
erfolgreich: **52 Tests/377 Assertions ohne Skip**, einschliesslich aller drei
isolierten PostgreSQL-Faelle. React-Build, Uebersetzungen, Routecache und
Vorschauansichten ebenfalls gruen. Keine Stage-/PROD-Promotion durch diesen Push.

Zwei Fehler im QA-Aufbau wurden vor Freigabe korrigiert: fehlende Bindung einer
synthetischen Route sowie Laravels beim Request-Rebinding ersetzter User-Resolver.
Die Fehlversuche fuehrten jeweils automatisch zum Quelldatei-/Cache-Rueckweg und
Wiedereroeffnen von DEV. Keine fehlgeschlagenen Tests oder Fixtures blieben aktiv.
Der endgueltige Lauf hat alle Pruefungen bestanden.

## Rueckweg und Nachweise

Privater Quell-/Cache-Rueckweg auf Pi:
`/root/clubunio-owner-platform-20261201/{before,cache-before,before.json,cache-attributes.json}`.
Baseline, Kandidat, Dateimanifest, Fehlversuchsbelege und erfolgreicher Abschluss
liegen ebenfalls dort. Vor manuellem Rueckweg aktuelle Supportsitzungen beenden,
gegebenenfalls neue SMTP-Profile deaktivieren und aktuellen Releasepfad sowie
83 Dateihashes gegen das Abschlussmanifest pruefen. Neuere fremde Aenderungen
nicht ueberschreiben. Dann ausschliesslich gesicherte Dateien/Cache inklusive
urspruenglicher Besitzer/Modi wiederherstellen, Views neu bauen, FPM laden und
Wartung beenden. Der Installer verwendet denselben geprueften Rueckweg automatisch.

Neue Tabellen, Migrationsledger und Auditregistry erhalten; keine `down()`-
Migration, kein Loeschen historischer Zuordnungen und kein pauschaler DB-Restore
ueber inzwischen neuere Vereinsdaten. Vorherige Fachprozesse funktionieren mit
dem erhaltenen Actorregister und seinen Mitgliedschaftstriggern weiter.

Nichtgeheime Belege im Repository:
[Release](evidence/owner-dev-20261201/release.json),
[83 Dateihashes](evidence/owner-dev-20261201/runtime-manifest.json),
[Runtimepruefungen](evidence/owner-dev-20261201/runtime-qa.json).
Werkzeuge: `tools/package-owner-dev.py`, `deploy/emit-owner-platform-dev.php`,
`deploy/backup-owner-platform-dev.py`, `deploy/apply-owner-platform-dev.py`,
`deploy/install-owner-platform-dev.py`, drei `tools/owner-*-dev-qa.php` und
`tools/record-owner-dev-release.py`. Private Backups, Schluessel, Konfiguration,
Runtimeviews und Paketarchive werden nicht committet.
