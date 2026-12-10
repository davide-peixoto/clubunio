# Zentrale App-Modulfreigaben – 30.11.2026

## Betrieb und Bedienung

Backend im gewünschten Verein: **App → App-Modulfreigaben**. Nur ein
Vereinsadministrator darf Freigaben ändern. Geschäftsstelle/Backoffice gehört
zum freigegebenen Chat-Publikum, erhält dadurch aber keine Benutzerverwaltung.

- **Aus**: Modul wird ausgeblendet; zugehörige persönliche Mobile-API gesperrt.
- **Testbetrieb**: ausgewählte Rollen, aktive Vereinsprofile oder ausdrücklich
  ausgewählte Testkonten. Diese drei Auswahlarten werden mit ODER verknüpft.
- **Ein**: für alle fachlich berechtigten Vereinskonten freigegeben.

Freigabe UND aktive Moduloption UND bestehendes App-Profil UND fachliche
Berechtigungen müssen passen. Eine Freigabe erteilt keine Daten-, Versand-
oder Verwaltungsrechte. Die Benutzervorschau erklärt diese Grenze ausdrücklich.
Änderungen benötigen eine Begründung; Versionsprüfung verhindert Überschreiben
paralleler Änderungen. Vorher-/Nachherwerte und Akteur landen in object_changes.
Testkonten/Profilzuordnungen anderer Vereine oder inaktive Ziele werden abgewiesen.

Die Daten liegen je Instanz und Verein in `mobile_module_releases`.
Modulschlüssel bleiben sprachneutral, Bedienung und Validierung DE/EN.
Die vorhandenen Moduloptionen und App-Profile bleiben die zusätzliche Basis;
bei neuen Vereins-Onboardings müssen auch die Moduloptionen angelegt werden.
Fehlende Chat-Freigaben bleiben gesperrt. Andere Module behalten ohne neue
Freigabezeile ihre bisherige Verfügbarkeit, damit die Einführung keine übrigen
Abläufe pauschal abschaltet. Die Vereinschallenge benötigt eine Freigabe mit
einem gültigen Zeitraum.

### Vereinschallenge planen

Unter **App → App-Modulfreigaben → Vereinschallenge** die Zielgruppe über
**Ein** oder **Testbetrieb** freigeben und Beginn und Ende in Schweizer
Ortszeit setzen. Der Beginn gilt inklusive, das Ende exklusiv. **Aus**
schliesst die Challenge sofort. Eine fehlende Moduloption wird beim Planen
angelegt. Bestehende App-Profile, Moduloptionen und die native
Challenge-Freigabe der Instanz gelten zusätzlich.

Die App erhält das Ende als `available_until` nur für berechtigte, aktuell
sichtbare Vereinschallenges und blendet Menü- und Dashboard-Einträge nach
Ablauf aus. Bei der nächsten Menüöffnung fragt sie den Freigabestand ab.
Die API prüft den Zeitraum auch für gewertete Runden, Rangliste und Reset.
Ergebnisse bleiben gespeichert. Mitglieder-Langdruck und Ladeanzeige
starten weiterhin das lokale Training.

Vor dem Backend-Code die Migration
`2026_12_10_210000_mobile_penalty_release_window` anwenden und die vorhandenen
Freigaben prüfen. Früher aktivierte Penalty-Freigaben ohne Zeitraum bleiben
geschlossen, bis ein Admin einen Zeitraum einträgt. Das Ausblenden bei
geöffneter App erfordert den zugehörigen neuen Mobile-Build.

## Ausgelieferte Freigabe

| Instanz | Verein | Chat |
| --- | --- | --- |
| DEV | bestehende Vereine | Ein; bisherige Nutzung erhalten |
| Stage | bestehende Vereine | Ein; bisherige Nutzung erhalten |
| PROD | SV Sissach, ID 12 | Testbetrieb: `admin`, `office` |
| PROD | andere Vereine / fehlende Freigabe | Aus |

PROD-Auswahl ausdrücklich vom Benutzer bestätigt: Admin/Backoffice. Keine
zusätzlichen Testkonten oder Profile freigegeben. Die Änderung wurde über den
gleichen revisionsgeprüften Dienst wie die Verwaltungsoberfläche protokolliert.

## App und Zugriffsschutz

Persönlicher Bootstrap liefert `chatAvailable`, Modulmenü zusätzlich
`chat_available` und bei Freigabe das Modul `Chat`. Die App blendet Navigation,
Profil-Chatkontrollen und Chat-Schritte im Assistenten passend aus. Ohne Chat
verteilen sich die verbleibenden unteren Menüeinträge ohne leeren Mittelplatz.
Beim Wiederöffnen der App wird die Freigabe frisch geprüft; entzogener Chat
leert den lokalen Chatcache und schliesst eine geöffnete Chatansicht.
Serverrechte werden bei jeder Anfrage geprüft; es gibt keine dauerhafte
Berechtigungsentscheidung im Gerätespeicher.

ChatAccess schützt Lesen, Senden, Reaktionen, Anhänge, Kontakt-/Direktchatwahl
und die bestehenden Web-Chat-Einstiege. Kontaktfilterung geschieht bereits vor
Such-Paginierung; ausgeschlossene Pilotkonten werden nicht angeboten.
Ausstehende Chat-Pushes prüfen beim Versand erneut Absender und Empfänger.
Historische Unterhaltungen und Dateien werden durch Ausschalten nicht gelöscht.
Die Inbox verwirft historische Chatziele ohne aktuelle Chatberechtigung.

MobileMiddleware begrenzt auch die übrigen persönlichen Modulrouten, darunter
Planung, Teams, Spesen, Mitglieder/Rechnungen, Dokumente, Bus, Platzplanung,
Anmeldungen, Training, Sponsorenlauf, Challenge und Clubhaus. Die allgemeinen
Backend-Fachmodule werden damit nicht ausgeschaltet; dies ist eine App-Steuerung.

**Ein neuer nativer Build ist für das Ausblenden der Buttons erforderlich.**
Alte installierte Builds können das Chat-Icon weiterhin zeigen, erhalten für
gesperrte Konten aber keine Chatdaten und können keine Nachrichten senden.
Keine sofortige Fernänderung aller bereits geöffneten Alt-Builds behauptet.
Core- und Vereinsbuild verwenden denselben persönlichen Vertrag.

## Migration, Deployment und Rückweg

Additive Migration `2026_11_30_010000_mobile_module_releases` erstellt Tabelle,
Tenant-FK, eindeutige Modulzuordnung, Modus-/Array-/Versionsbedingungen und
initiale Chatoptionen. Normale Migration startet Chat sicherheitshalber mit Aus.
Der geprüfte Offline-DDL-Compiler erhält DEV/Stage explizit auf Ein, PROD auf Aus;
anschliessend wird nur SV Sissachs bestätigter PROD-Pilot revisionsgeprüft gesetzt.
Keine pauschalen Fremdmigrationen oder Datenimporte.

`tools/package-app-module-releases.py` paketiert ausschliesslich 9 geprüfte
Quell-Deltas und 7 neue Dateien. Instanzschema `clubunio` wird beim Paketieren
berücksichtigt. Native Varianten werden mit null Patch-Fuzz erhalten. Keine
komplette Provider-, Auth-, Composer- oder Runtime-Konfiguration ersetzt.

`deploy/migrate-app-module-releases.py` läuft als DB-Eigentümer auf dem VPS:
verschlüsselter vollständiger DB-Dump vor jeder Migration, Entschlüsselung mit
Hashvergleich und pg_restore-Inhaltsprüfung, danach transaktionale DDL mit
DB-/Benutzerprüfung. Runtime erhält ausschliesslich die benötigten Tabellen-
und Sequenzrechte. Nachweise und Sicherungen root-privat:
`/root/clubunio-releases/app-module-db-20261130/{dev,stage,prod}`.

`deploy/deploy-app-module-releases.py` prüft Ausgangshashes, erhält Besitzer und
ACL, aktiviert nur `CLUBUNIO_MOBILE_MODULE_RELEASES_ENABLED`, baut Routen-/Viewcache
und lädt FPM neu. Private .env-/Config-Rückwege sind verschlüsselt. Nachweise:
`/root/clubunio-releases/app-module-releases-20261130/{dev,stage,prod}/complete.json`
auf dem jeweiligen Server. Pi-Schlüssel nur root-privat im übergeordneten
Releaseordner; VPS verwendet den bestehenden privaten Backup-Schlüssel.
Die aktiven DEV-/PROD-Pushworker wurden neu gestartet und als aktiv geprüft,
damit auch langlebige Versandprozesse die neue Konfiguration verwenden.

Bei Fehlern während der Auslieferung stellt der Helfer die vorherigen Quellen,
Config, Routen und ACL wieder her. Additive DB-Struktur und Audit bleiben stehen.
Im regulären Betrieb ist **Modus Aus** der schnelle Rückweg. Den globalen
Featureflag nicht einfach deaktivieren: dies schaltet den bisherigen Legacy-
Freigabepfad wieder ein. Ein vollständiger Quell-Rollback benötigt vorher die
App-Wartungssperre oder weiterhin wirksame Zugriffsgates. Kein Tabellen-Drop.

## Abnahme

- 93 Backendtests / 2566 Assertions: Freigaben, Rollen-/Profil-/Vereinsgrenzen,
  Kontaktwahl, Push-Entzug, Audit, Paralleländerungen, übrige Module und bestehende
  Kommunikationsabläufe erfolgreich.
- 18 Fluttertests: Navigation mit/ohne Chat, zentrierter Chat bei Freigabe,
  Wiederaufnahme mit entzogener Freigabe und bestehende Kommunikation erfolgreich.
- Dart-Analyse ohne Befund; App-i18n-Prüfung: 2253 Texte in fünf lokalen Katalogen,
  keine neuen hart codierten UI-Texte. Backend-DE/EN: 3075 JSON-Schlüssel plus
  PHP-Gruppenkataloge geprüft.
- Native Abnahme als Runtime-Benutzer: DEV 37, Stage 37, PROD 3 aktive Konten;
  reale Rollen-/App-Profil-Schnittmenge, Modul-/Bootstrapantworten, DE/EN-Formular-
  Aufbau und registrierte Verwaltungsroute geprüft. Ausgehendes HTTP gesperrt;
  keine Testnachrichten oder Pushzustellungen erzeugt.
- PROD: Admin/Office zulässig, Trainer ausgeschlossen. Schützenswerte Auth-/
  Composerdateien unverändert. `/up` auf allen Instanzen 200, ohne Anmeldung
  Chat-API jeweils 401. Keine Browser-, Store- oder physische Geräteabnahme.

Nativer Neubau und Sichtprüfung auf iPhone/Android stehen noch aus. Dieses Paket
ändert keinen Store-Testkanal und veröffentlicht keinen neuen Store-Build.

## Ergänzung Sportanlage / Chatübersetzung

Sportanlage hat getrennte Teilfreigaben für Anlagenstatus und Platzreservationen; Chatübersetzung ist unabhängig vom Chat schaltbar. Vier initiale Freigabezeilen erhalten den bisherigen Betrieb. [Bedienung, Migration und Abnahme](CLUBUNIO-SPORT-SECTIONS.md).
