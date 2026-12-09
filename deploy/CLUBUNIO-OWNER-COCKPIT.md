# Owner-Cockpit und Plattformausbau

Stand 01.12.2026. Umsetzung im kanonischen Repository `C:\ClubUnio`.
Auf DEV mit83 Dateien, fuenf Migrationen und86 nativen Runtime-/Renderpruefungen
aktiviert; Stage/PROD unveraendert.
[DEV-Abnahme und Rueckweg](CLUBUNIO-OWNER-DEV-20261201.md).
Die Arbeiten betreffen die ClubUnio-Webplattform. Kein Datenrefresh, keine
automatische Rechnungszustellung oder Bankzahlung und keine SaaS-Betriebsumstellung.
Serveraktivierung ist ein eigenes, unten beschriebenes Release; ein Git-Push
ersetzt keine Datenbankmigration oder Instanzabnahme.

## Einstieg und Funktionen

- `/platform`: bestehende Vereinsliste und Vereinsanlage.
- `/platform/owner`: Owner-Dashboard mit React-Kennzahlen, Suchfilter und
  vollstaendiger serverseitiger Ausgabe als Fallback.
- `/platform/operations`: Betriebsnachweise und Kosten, getrennt nach DEV,
  Stage und PROD und optional Verein.
- `/platform/tenants/{id}`: Vereinscockpit mit Verweisen auf Einrichtung,
  Migration, Subscriptions, SMTP und Support sowie bestehendem Branding,
  Domains, Speicher, Konten und Aenderungsjournal.
- Neue Vereine werden nach der vorhandenen validierten Vereinsanlage zum
  fortsetzbaren Einrichtungsablauf geleitet.
- `/platform/tenants/{id}/onboarding`: gespeicherte Checkliste, Ansprechpartner,
  gepruefte Einrichtungsnachweise, Vorlagen, Importvorschau, Fehlerexport und
  ausdruecklicher Importabschluss.
- `/platform/subscriptions`: Vertragsanordnung, MRR je Waehrung,
  offene Vorschauen sowie Verlaengerungs-/Kuendigungshinweise.
- `/platform/tenants/{id}/subscription`: versionierte Vertragskonditionen,
  Zusatz-/Einmalleistungen, unveraenderliche Rechnungsvorschauen und manuell
  dokumentierter Zahlungsstatus.
- `/platform/tenants/{id}/smtp`: verschluesselte Vereins-SMTP-Konfiguration.

Voraussetzung ist eine aktive persoenliche Plattformfreischaltung. Vereinsrollen
allein erlauben keinen Plattformzugriff. Bestehende zentrale Host-/OIDC-/MFA-
Pruefungen bleiben erhalten. Die Plattform verwendet ClubUnio-Farben und das
bestehende Weblayout mit neuen responsiven Karten und React-Kennzahlen;
Formulare bleiben serverseitig validiert. Dark Mode folgt dem System.
DE und EN sind vollstaendige Katalogvarianten; persoenliche Sprachwahl wird
ueber `/platform/language` ausschliesslich fuer den angemeldeten Actor gespeichert.

## Messwerte und Betrieb

Das Dashboard aggregiert aktuelle Mitglieder nach bestehender Fachdefinition,
Sync-Aufmerksamkeitsereignisse, eskalierte Plattformtickets und Antworten aus
dem Journal der eigenen API. Zeitraum 1/7/30 Tage. API-p95 verwendet die letzten
maximal 10'000 protokollierten Antwortzeiten im Zeitraum; Fehlerquote zaehlt
HTTP-5xx unter allen protokollierten Antworten. Das sind keine Messwerte der
gesamten Website oder mobilen API. Fehlende Datenquellen bzw. fehlende Zeitproben
erscheinen als nicht gemessen, nicht als null Fehler oder hundert Prozent Uptime.
Sync-Ereignisse sind nicht mit eindeutigen Stoerungen gleichzusetzen.

KI-Schaetzungen und noch offene Reserven werden getrennt je Verein in USD
angezeigt. Vor Weiterverrechnung ist weiterhin ein Anbieterrechnungsabgleich
notwendig. Vertrags-MRR wird je Waehrung getrennt berechnet; unbezahlte Vorschauen
sind keine bereits ausgestellten Kundenrechnungen.

Betriebsnachweise fuer Verfuegbarkeit, Backup, Wiederherstellungstest, Zertifikate,
Release/Migration/Rueckweg, Queue und Speicher werden mit Actor, Beobachtungszeit
und Gueltigkeit erfasst. Abgelaufene Nachweise erscheinen als abgelaufen,
unabhaengig vom urspruenglich guten Ergebnis. Dies ist ein Nachweiscockpit,
kein neu eingerichteter externer Monitoringdienst. Es gibt keinen willkuerlichen
URL-Abruf, keine DNS-/TLS-Bestellung und keine automatische Serverumstellung.

Kosten werden als additive einzelne Eintraege in Rappen/Cents mit Waehrung,
Kostenmonat und Instanz erfasst. Jede Ausgabe einmal erfassen. Monatsgesamtsummen
beachten den Vereinsfilter und rechnen unterschiedliche Waehrungen nie zusammen.
Zeitangaben der Nachweisformulare sind ausdruecklich UTC.

## Support ohne festen Timer

Der Plattformadmin startet im Vereinscockpit administrativen Vollzugriff unter
seiner eigenen Identitaet oder die lesende Ansicht eines ausgewaehlten Benutzers.
Keine gemeinsamen Vereins-Supportpasswoerter, keine neue normale Vereinsrolle.
Kein fester Supporttimer. Abmelden, normale Sitzungs-/OIDC-Grenzen, Widerruf und
manuelles Beenden bleiben wirksam. Vereins- und Moduswechsel durch Beenden und
neuen Start; alte Formular-Kontextrevisionen werden ungueltig.

Die Audit-Zuordnung ist explizit von Zugriffsrechten getrennt:
`tenant_audit_actors` registriert bestehende Vereinsakteure sowie Owner mit
nachgewiesener Supportsitzung. Bestehende zweispaltige **Actor**-Fremdschluessel
werden gezielt auf dieses Register umgestellt. Konten-/Empfaenger-/Besitz-
Vereinszuordnungen bleiben erhalten. Kein Autorisierungsdienst verwendet das
Auditregister als Zugangsfreigabe. Diese Aenderung ist erforderlich, damit reale
Fachmutationen und deren vorhandene Journale mit dem persoenlichen Owner als
Actor funktionieren, ohne dauerhafte Vereinsmitgliedschaft zu vergeben.

Support-Capability wird nur im validierten Webrequest gesetzt und im finally
wieder entfernt. Hintergrundjobs erhalten dadurch keine pauschale neue
Ownerberechtigung; ihre bestehenden Anbieter- und Actorpruefungen bleiben
erhalten. Die Benutzerdiagnose verwendet echte Zielrechte, aber die bestehende
lesende Routenliste: Livewire-POSTs auch fuer Filter/Tabs, Downloads und
Integrationsaktionen sind darin gesperrt. Diese Grenze ist sichtbar dokumentiert.

Details: [Owner-Support](CLUBUNIO-OWNER-SUPPORT.md).

## Einrichtung, Import und Mail

Der Einrichtungsablauf nutzt vorhandene Branding-, Domain-, Speicher- und
KI-Konfigurationen. Checklistenhaekchen sind ausdrueckliche Betreiberbestaetigungen,
keine behaupteten automatischen Providerpruefungen. Der Abschluss verlangt
Kontakt, aktiven Vereinsadmin, Lizenzpaket, aktive Mitglieder-Lookups und alle
Schrittbestaetigungen; Customdomain ist optional.

Importversion 1 ist **append-only** fuer Mitglieder, Mannschaften, Mitgliederstatus
und Mitgliedertypen. Bestehende Datensaetze werden nicht automatisch ersetzt.
Externe IDs dienen als Herkunft, nicht als erratene Datenbank-IDs. Komplexe
Vertretungsbeziehungen, Finanzhistorie und Dokumentmigration sind kein
automatischer Import dieser Version. Mitglieder laufen durch `MemberService` und
seine bestehenden Fachvertraege; dafuer muss administrativer Owner-Support fuer
denselben Verein aktiv sein. Erst Lookups einrichten/importieren, dann deren
vereinseigene IDs fuer Mitglieder verwenden.

Dateigrenzen: 2 MiB komprimiert, 8 MiB entpackt, 500 Datensaetze, 20 Spalten,
maximal 2'000 Bytes je Zelle, UTF-8. XLSX-Formeln, Makros, externe Beziehungen
und weitere Datenblaetter werden abgewiesen. Vorlagen bieten maschinenstabile
Header und lokalisierte Eingabehinweise/Beispiele; keine Beispielperson wird
automatisch importiert. CSV-Fehlerdateien entschaerfen Formel-Praefixe.

OpenAI-Zuordnung ist optional und verlangt ausdrueckliche Bestaetigung.
Nur eingegebene Spaltennamen werden ueber den bestehenden Vereins-KI-Gateway
gesendet; keine Datenzeilen, Dokumente oder globalen Zugangsdaten. Bestehende
Datenschutz-, Budget- und Aktivierungsgates gelten. Das Ergebnis wird validiert
und vor dem Import vom Betreiber geprueft.

Vereins-SMTP nutzt verschluesselte Zugangsdaten, Revision und Audit. Browser und
Validierungsrueckgabe enthalten kein gespeichertes Passwort; leeres Passwortfeld
erhaelt es. TLS-Zertifikatspruefung bleibt verpflichtend, Ports 465/587.
Oeffentliche DNS-Ziele werden vor dem Verbindungsaufbau geprueft und die
Verbindung auf die gepruefte IP mit urspruenglichem TLS-Peernamen gebunden.
Bestehende Versand-/Empfaengerfreigaben werden nicht geoeffnet. Zentrale
Identitaets-/Sicherheitsmails und Marketing haben weiter ihre dedizierten Wege.

Details: [Onboarding und Import](CLUBUNIO-PLATFORM-ONBOARDING.md),
[Subscriptions](CLUBUNIO-PLATFORM-SUBSCRIPTIONS.md),
[Vereins-SMTP](CLUBUNIO-PLATFORM-TENANT-SMTP.md).

## Migration und kontrolliertes Release

1. Exakten Instanz-/Quellstand bestimmen. Parallel veraenderte Clubhaus-/Push-
   Dateien und native Sicherheits-/Schemanamensvarianten erhalten. Kein
   pauschales Servercheckout und keine Vollmigration aus dem Arbeitsverzeichnis.
2. Private verschluesselte Sicherung erstellen und Wiederherstellbarkeit pruefen.
3. Ausschliesslich diese Migrationen in einer geprueften Transaktion/Owner-CLI
   auf dem freigegebenen Ziel anwenden und deren Migrationsledger nachfuehren:
   - `2026_12_01_030010_platform_operations.php`
   - `2026_12_01_030011_owner_support.php`
   - `2026_12_01_030020_platform_onboarding.php`
   - `2026_12_01_030030_platform_subscriptions.php`
   - `2026_12_01_030040_platform_tenant_smtp.php`
4. Das physische Schema ist lokal `clubora`. Native Ziele mit `clubunio` nur
   nach gepruefter Schemaadaption installieren; keine DB-/Secretkopie.
5. Runtime-Minimalrechte: SELECT/INSERT auf Betriebsnachweise samt neuer Sequenz;
   SELECT/INSERT/UPDATE auf Supportsitzungen und SMTP/Onboarding/Importen;
   SELECT/INSERT/UPDATE auf Subscription-/Vorschautabellen, SELECT/INSERT auf
   Vertragsversionen und neue Sequenzen. Auditregister SELECT/INSERT fuer
   die Mitgliedschafts-/Supportsitzungstrigger, keine Autorisierung daraus.
   Bestehende Plattformjournalrechte erhalten. PUBLIC keine neuen Rechte geben.
6. Geprueftes Dateidelta und gebauten `public/js/clubunio-owner.js` installieren.
   Authentifizierung/Middleware mit nativer Instanzvariante zusammenfuehren.
   Routen-/Views-/gegebenenfalls Konfigurationscache als Runtime neu aufbauen.
7. Erst DEV, dann gesondert freigegebene Stage-/PROD-Promotion. Mit zwei Vereinen
   und persoenlichem Plattformkonto Vollzugriff, Benutzerdiagnose, Widerruf,
   Importtestlauf, Doppelabschluss und Vertragsrevisionen pruefen. Synthetische
   Daten zurueckrollen, keine realen Mails/Providerauftraege/Zahlungen erzeugen.

Rueckweg: Supportsitzungen beenden, SMTP-Profile deaktivieren, vorherige
Laufzeitdateien und Caches wiederherstellen. Neue Tabellen, Register, Actor-
Zuordnungen und Historien erhalten. Keine `down()`-Migration und keine
pauschale Wiederherstellung ueber neuere Vereinsdaten. Die bestehenden
Fremdschluessel bleiben auf dem Auditregister; dies erteilt keine Zugriffsrechte.

## CI und lokale Abnahme

`.github/workflows/platform-owner.yml` prueft Kataloge, deterministischen
React-Build, isolierte PHP-Fach-/HTTP-Tests, Routecache und synthetische
DE/EN-Ansichten. Ein frischer PostgreSQL-16-Service fuehrt die fuenf Migrationen
und native FK-/Check-/Auditregisterpruefungen mit vollstaendigem Rollback aus.
Der Workflow hat nur lesende Repositoryrechte und deployt keine Instanz.

`PlatformOwnerNativeMigrationTest` verlangt ausdrueckliches Opt-in, den exakten
wegwerfbaren Datenbanknamen `clubunio_owner_stage` und ein leeres Schema.
Ohne Opt-in werden die drei nativen Testfaelle lokal uebersprungen; daraus wird kein
bestandener PostgreSQL-Lauf abgeleitet.

Visuell wurden lokale synthetische Ansichten im Browser geprueft: Dashboard DE
mit funktionierendem React-Filter/Fallback, Einrichtung EN und Vertrag DE bei
390px sowie Dashboard am Desktop. Kein horizontaler Seitenueberlauf der
geprueften Mobilansichten. Dies ist keine angemeldete Serverabnahme.
`php tools/preview-platform-owner.php` reproduziert acht synthetische Ansichten
unter `storage/framework/testing/owner-preview`; diese Laufzeitdateien nicht
committen. Der lokale Vorschau-Router dient ausschliesslich der Sichtpruefung.

Gemeinsamer lokaler Lauf: **61 Testfaelle, 422 Assertions, davon 58 bestanden
und drei native PostgreSQL-Faelle mangels expliziter lokaler Testinstanz
uebersprungen**. Enthalten sind OwnerSupport, Onboarding, Subscriptions, SMTP,
Dashboard, DE/EN-Rendering sowie WorkflowMailTheme, TestMailGuard und
CampaignMailOutcome. Routecache wurde erfolgreich erstellt und wieder geloescht;
React-Build und acht synthetische Vorschauansichten erfolgreich erzeugt.
Keine Serveraktivierung wird allein durch die lokale Implementierung behauptet.

## GitHub-Abnahme und Synchronisation

Implementierung: Commit `1d0f310bb7ec977f2fcb39103522943e5d54dbc0`, auf
`origin/codex/support-center` synchronisiert. Fremde laufende Clubhaus-/Push-
Aenderungen wurden nicht aufgenommen; in `ClubhouseAccess` nur die einzelne
Supportpruefung, nicht die parallelen Reservationsaenderungen.

[GitHub-Prueflauf 46536576805](https://github.com/davide-peixoto/clubunio/actions/runs/46536576805)
ist erfolgreich abgeschlossen: **50 Tests / 349 Assertions ohne uebersprungene
Testfaelle**, einschliesslich aller drei nativen PostgreSQL-16-Faelle. Die echten
Migrationen, Trigger und Audit-Fremdschluessel sowie Mitgliederimport ueber
`MemberService` wurden gegen die isolierte Testdatenbank ausgefuehrt und
vollstaendig zurueckgerollt. Eine Auditregisterzeile allein erteilt keinen
Vereinszugriff; fremde Vereins-/Besitzreferenzen bleiben gesperrt.

Auch sauberer Composer-/npm-Aufbau, deterministischer React-Build,
3076 DE/EN-Schluessel, Routecache und acht Vorschauansichten sind im CI-Lauf
erfolgreich. Diese native Abnahme ersetzt weiterhin keine instanzspezifische
Installation oder angemeldete DEV-/Stage-/PROD-Abnahme.
