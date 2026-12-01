# Clubhaus: Dokumentaufbereitung, Anfragen und Reservationen

## DEV-Nachabnahme und Commitluecke (01.12.2026)

Ressourcendialog angemeldet auf Desktop und gemeinsamer Anfrage-Reiter mobil
geprueft. Echter Mehrprozesstest in isolierter, schemafrischer QA-Datenbank:
unabhaengige PostgreSQL-PIDs, beobachtete Zeilensperre, genau eine Bestaetigung
und Kapazitaetsfehler beim konkurrierenden Antrag. Keine echten Empfaenger.
Dabei erst beim Commit ausgefuehrte Eventklasse wegen Verzeichnismodus2700
unlesbar: DEV-Verzeichnis gezielt auf2750 korrigiert; Workercheck laedt und
instanziiert sie jetzt als Runtimebenutzer. Reine Rollbacktests deckten dies
nicht ab. Stage/PROD unveraendert; deren Installer muss den Runtimecheck ebenfalls
nachweisen. Echte Provider-/Geraete- und vollstaendige Browserendabnahme offen.
[Belege, exakter Umfang und Rueckweg](CLUBUNIO-DEV-CLOSURE-20261201.md).

Stand: 01.12.2026. Lokal implementiert, DEV geprueft, danach Stage ausgerollt.
PROD ist kein Ziel dieses Pakets. Keine Store-Veroeffentlichung und keine echten
Testbenachrichtigungen. Freigaben und externe Abnahmegrenzen siehe unten.

## DEV-Korrektur: benannte Komponente (01.12.2026)

Der angemeldete GET /clubhouse-requests scheiterte mit
ComponentNotFoundException fuer `clubunio.clubhouse-requests-workspace`.
Die Klasse war installiert; ihre explizite Livewire-Registrierung im
AppServiceProvider fehlte. Die bisherigen Tests luden die Klasse direkt und
deckten den tatsaechlichen Blade-Namen deshalb nicht ab.

Alias im Provider ergaenzt, Workspace-Tests auf den echten Namen umgestellt
und exakte Namens-/Klassenaufloesung separat geprueft. Der Installationscheck
check-clubhouse-worker.php verlangt nun auch diese Webkomponente. Neue native
Pruefung: `php deploy/check-clubhouse-requests-render.php dev`; vollstaendige
Page einschliesslich benanntem Workspace in DE/EN, nur synthetische Daten
innerhalb einer zurueckgerollten Transaktion. Kein echter Versand.

Nur DEV gezielt nachgezogen: eine Registrierungszeile in der bestehenden
nativen Providerdatei, erweiterter Installationscheck und graceful PHP-FPM-
Reload. Private Sicherungen/Hashbelege: Pi `/root/clubhouse-alias-20261201/`.
Env und Konfigurationscache bytegleich, keine DDL, Rollen oder Daten angepasst.
Rueckweg: ausschliesslich die zwei dort gesicherten DEV-Dateien zuruecknehmen
und DEV-FPM neu laden; keine globale Cache-/Datenbankbereinigung.
Stage und PROD in diesem Korrekturlauf unveraendert. Stage-Nachzug separat.
Abnahme: 25 lokale Tests / 220 Assertions, DE/EN-Katalogpruefung und drei native
Renderchecks gruen. Unangemeldeter GET bleibt korrekt auf Anmeldung umgeleitet.

## Bedienung und Veroeffentlichung

### Gemeinsame Clubhaus-Maske auf DEV (01.12.2026)

Eine gemeinsame Tab-Leiste fuer Uebersicht, Oeffnungszeiten, Speisekarten,
Anfragen & Reservationen sowie Zugaenge/Veroeffentlichung. Kein zusaetzlicher
Absprung-Button und kein zweiter Hauptmenueintrag fuer Anfragen. Der Hub montiert
nur die aktuell benoetigte Teilkomponente. Gestaltung und Dialoge bleiben die
bereits vorhandenen ClubUnio-/Filament-Komponenten; keine zweite Designschicht.
Anfragen behalten Liste/Woche/Monat, Filter, Ressourcen und seitliche Details.

Backoffice und Mitgliederportal nutzen denselben Hub, jedoch weiterhin ihre
eigenen Guards. Reine Anfragen-Benutzer erhalten ausschliesslich den Anfragen-
Reiter, niemals Management-/Speisekarten-Entwuerfe. Bestehende Teilkomponenten
pruefen weiterhin ihre eigenen Rechte; Host, Konto, Mandant und aktive
Mandantensitzung werden im Hub frisch geprueft. Keine Rechte erweitert.
Alte /clubhouse-requests- und Portal-Links leiten auf Clubhaus?tab=requests
weiter und behalten die request-ID. Explizite Tab-URLs bleiben beim Neuladen
erhalten; keine Anfrage wird beim Reiterwechsel oder Aufruf geschrieben.

Hub explizit im AppServiceProvider registriert und im Installationscheck
verlangt. Gemeinsame Page samt Hub/Anfragen in DE/EN nativ geprueft, synthetische
Daten vollstaendig zurueckgerollt, kein Versand. DEV-Workercheck ebenfalls gruen.
Gezielte Tests fuer Reiterwechsel, Direktlinks, reine Mitglieder, widerrufene
Rechte und Fremdmandanten. Breite Clubhaus-Suite: 91 Tests / 688 Assertions,
ein optionaler Native-Test ohne lokale Pruef-DB uebersprungen.
Angemeldete Desktop-/Mobile-Sichtpruefung dieses Integrationsschritts noch offen:
der vorhandene Chrome-Tab wird parallel von einem anderen Chat verwendet;
separater Prueftab scheiterte am Browser-Timeout. Keine Sichtabnahme behauptet.

Nur DEV: 14 gezielte Dateien inklusive einer verankerten Registrierungszeile
in der abweichenden nativen Providerdatei. Quellhash-Vergleich vor Austausch,
Sicherung/Belege Pi `/root/clubhouse-hub-20261201/`. Rueckweg: dort vorhandene
Dateien an ihren relativen Pfaden wiederherstellen, neue Hub-Klasse/Teilansicht
entfernen, Viewcache als www-data neu aufbauen und DEV-FPM graceful neu laden.
Env/Configcache bytegleich; keine Datenmigration oder Versand-/Workerumstellung.
Stage und PROD unveraendert. Bei spaeteren Releases Hub, Registrierung,
Page/Portal-Views, Redirects und eingebetteten Workspace gemeinsam ausliefern.

### DEV-Webdesign Clubhaus-Anfragen (01.12.2026)

Die urspruengliche Anfragenseite verwendete eigene Rohformulare und eine
ungestaltete Tabelle. Auf das bestehende ClubUnio-/Filament-Design angeglichen:
Suchfeld mit Icon, aufklappbare Filter, kompakte Einstellungsaktionen,
Status-Badges aus den bestehenden Lookups und seitliche Dialoge fuer Erfassung,
Details sowie Ressourcen/Sperrzeiten/Einstellungen. Native Filament-Schemas fuer
die Formulare; native Action-Dialoge statt JavaScript-Confirm. Kalender auf
Desktop als Wochen-/Monatsraster, auf Mobile als Tagesliste. Leere Liste ohne
breite Tabellenspalten, damit der Hinweis auf kleinen Displays sichtbar bleibt.
DE/EN-Texte bleiben katalogisiert, Vereinsfarben/Darkmode aus den vorhandenen
Designvariablen. Keine neue Berechtigung, keine DDL oder Datenkorrektur.

27 Tests / 248 Assertions bestanden, darunter Dialoge, benoetigte Antwort vor
Ablehnung, frischer Rechteentzug und beide Sprachen. Native DEV-Page in DE/EN
gerendert (3 Checks, Rollback, kein Versand). Angemeldete Sichtpruefung: Desktop
Liste und Erfassung, Mobile 390x844 Erfassung, Filter und Wochenansicht. Vor der
zusaetzlichen Ressourcen-Sichtpruefung lief die Benutzersitzung ab (401, danach
regulaere Anmeldung); Ressourcen/Sperren/Einstellungen sind automatisiert
gerendert, nicht abschliessend im angemeldeten Browser abgenommen.

Nur neun explizite DEV-Dateien gezielt bereitgestellt. Rueckweg/Hashbelege im
privaten Pi-Verzeichnis `/root/clubhouse-ui-20261201/`: gesicherte Dateien am
gleichen relativen Pfad wiederherstellen, neue CSS-Datei entfernen,
`sudo -u www-data php artisan view:cache` und DEV-FPM graceful neu laden.
Env und Konfigurationscache bleiben bytegleich. Keine Provider-, API-, App-,
Rechte- oder Versandkonfiguration geaendert; Stage und PROD unveraendert.
Bei spaeterem Release CSS-Datei und alle fuenf Teilansichten gemeinsam mit der
Workspace-Klasse deployen; die explizite Livewire-Aliasregistrierung beibehalten.

- Clubhaus > Menuekarten: Entwurf speichern, Dokument importieren, Ergebnis
  kontrollieren und in Abschnitten/Positionen bearbeiten. PDF, DOCX, JPEG und PNG
  bis 10 MiB; alte DOC-Dateien zuerst als DOCX/PDF speichern. Bestehender
  PDF-Anhang und strukturierte Darstellung bleiben getrennte Funktionen.
- Ein Import veroeffentlicht nichts. Uebernehmen aendert ausschliesslich die
  Arbeitskopie; Veroeffentlichen bleibt ein eigener Schritt mit eigenem Recht,
  Kanal und Gueltigkeit. Bisherige Publikationssnapshots bleiben unveraendert.
- App und Website zeigen dieselbe validierte Struktur mit Namen, Beschreibung,
  CHF-Preis, deklarierten Allergenen und Ernaehrungsangaben. Keine KI-generierten
  HTML-/CSS-Schnipsel, sondern escaped Inhalte und feste UI-Komponenten.
- Keine automatische Uebersetzung von Dokumentinhalt. DE/EN-Bedienung,
  nachvollziehbarer Inhaltsfallback und gekennzeichnete fehlende Angaben.
  Unsichere Preise bleiben leer; Allergene werden nicht aus Zutaten erraten.
- DOCX verarbeitet begrenzten XML-Text ohne externe Entitaeten, Makros oder
  Archivpfade. Eingebettete Bilder werden nicht stillschweigend als gelesen
  ausgegeben. Bildbasierte DOCX erfordern manuelle Pflege bzw. PDF-/Bildimport.

## KI und private Originale

Mandanteneigener KI-Schluessel bzw. freigegebene Plattformabrechnung ueber den
bestehenden TenantAiGateway; kein globaler Fallback auf einen anderen Verein.
Der Import ist ein ausdruecklicher kostenpflichtiger Benutzerauftrag mit
monatlichem Limit, Budgetreservierung und Nutzungsjournal. Keine KI beim
Oeffnen einer Ansicht. Dokumentinhalt gilt ausschliesslich als untrusted data.

Originale liegen unveraenderlich im privaten Azure-Namespace `clubhouse_import`,
mit UUID-Dateinamen, Inhaltssignatur, SHA256 und Groessenpruefung. Download nur
nach frischer Berechtigung; keine Container-/SAS-Locators im Client.
Scannerfehler sperren Upload bzw. Verarbeitung, statt eine Freigabe anzunehmen.

Importzustaende: queued, running, review, applied, attention, stale. Ein
Claim/Lease verhindert parallele Bearbeitung. Nach unklar abgeschlossenem
Provideraufruf keine automatische bezahlte Wiederholung. Sichere Fehlerkategorie,
Verarbeitungsstufe und Exceptionklasse im Audit, keine Tokens oder Providertexte.

PDFs/Bilder werden begrenzt ueber die Files-/Responses-API verarbeitet; temporare
Providerdateien anschliessend geloescht, zusaetzlich mit Ablaufpolicy.
Referenzen fuer den geprueften Vertrag:
[Files](https://developers.openai.com/api/reference/resources/files/methods/create),
[Bildinputs](https://developers.openai.com/api/docs/guides/images-vision),
[Modell](https://developers.openai.com/api/docs/models/gpt-6-luna).
Eine bestehende Vector-Store-Sammlung wird fuer Menueimporte nicht benoetigt
und nicht um die hochgeladenen Originale erweitert.

## Anfragen und Reservationen

Eigener Bereich Clubhaus-Anfragen, mit Liste, Wochen-/Monatskalender, Konversation,
Zustaendigkeit, Statusfiltern sowie Ressourcen, Kapazitaeten und Sperrzeiten.
Portal und App erlauben Mitgliedern eigene Anfragen; processing/view-Rechte
oeffnen nur den jeweils erlaubten Bearbeitungsbereich, nicht private Menueentwuerfe.

Allgemeine Anfrage darf ohne Ressource/Termin bestehen. Reservation verlangt
Ressource und zusammengehoerige Start-/Endzeit mit expliziter Zeitzone. Nur eine
bestaetigte Reservation belegt Kapazitaet, niemals eine bestaetigte allgemeine
Anfrage. Bestaetigung sperrt Mandant/Ressource und prueft aktuelle Kapazitaet,
Sperren, Oeffnungszeiten und Revision erneut. Sonderoeffnung erfordert erlaubte
Anfrage und ausdrueckliche, begruendete Freigabe. Ressourcenaenderungen duerfen
bestaetigte Reservationen nicht unbemerkt ungueltig machen.

Statuslookup je Mandant: submitted, processing, needs_information, confirmed,
rejected, cancelled. Fachcodes sind sprachunabhaengig. Wiederholung einer
identischen Erstellung mit derselben request_key liefert denselben Datensatz;
anderer Inhalt oder anderer Ersteller mit demselben Key wird abgewiesen.
Mutationen verwenden Revisionen und ein dauerhaftes Ereignisjournal.

Oeffentliches Formular:
`/public/clubhouse/{vereins-slug}/requests/new`. Zusaetzlich zur bisherigen
Clubhaus-Publikation ist die separate Freigabe fuer oeffentliche Anfragen noetig;
beide bleiben bei der Migration unveraendert bzw. standardmaessig aus. Eigenes
Vereinsbranding, mobile Felder und Powered by ClubUnio. Kein anonymes Leserecht
per fortlaufender Anfrage-ID und keine automatische Konto-/Mitgliedsanlage.
CSRF, Mandantendomain, Rate-Limit, Honeypot, sitzungsgebundener Formularschluessel
und Empfangsbestaetigung ohne verbindliche Kapazitaetsbuchung. Nicht existente
oder doppelte lokale Uhrzeiten beim Zeitwechsel werden nicht geraten.

Anonyme Anfragen loesen keine externe Bestaetigungs-E-Mail aus. Ihre Kontaktdaten
stehen ausschliesslich autorisierten Bearbeitern zur Verfuegung; eine externe
Gast-Konversation mit Mailzustellung ist nicht Bestandteil dieses Releases.

## Berechtigungen und Benachrichtigungen

Neues Modul `clubhouse_requests`: view/create/update/approve/cancel/export.
Ergaenzende Clubhaus-Grants `requests_write`/`requests_approve` sind initial false;
keine bestehenden Vereinsrollen oder Kontorechte erweitert. Recht zur
Menuepublikation bleibt von Anfragefreigabe getrennt.

Das Businesscommit speichert zuerst Ereignis und Benachrichtigungsintent.
Ein begrenzter Worker uebernimmt den DB-Fanout unabhaengig vom Seitenaufruf und
kann liegengebliebene Intents erneut zuordnen. Keine synchrone Empfaengersuche
ueber saemtliche Vereinskonten beim Speichern. Deduplizierung erfolgt ueber die
Quellereignis-ID je Mandant. Verarbeitungspersonal benoetigt update/approve
bzw. einen aktiven entsprechenden Zusatzgrant; reine Leser erhalten keinen
Bearbeitungspush. Eigentuemer erhalten relevante Antworten/Statusaenderungen.
Rechte werden auch bei Zielaufloesung und Pushzustellung frisch geprueft.
Kein Betreff, keine Kontaktadresse und kein Nachrichtentext auf dem Lockscreen.
Weiterer Vertrag: [Benachrichtigungen](CLUBUNIO-CLUBHOUSE-NOTIFICATIONS.md).

## Migration, Installation und Rueckweg

Nur diese drei Owner-Migrationen in Reihenfolge, nicht alle parallel vorbereiteten
Dateien aus `database/clubunio` ausfuehren:

1. `2026_12_01_010010_clubhouse_menu_import`
2. `2026_12_01_010020_clubhouse_requests`
3. `2026_12_01_010030_clubhouse_request_notifications`

`php deploy/emit-clubhouse-expansion-migration.php clubunio_dev` bzw.
`clubunio_stage` erzeugt SQL offline mit exakter Datenbank-/Ownerbindung,
Transaktionslock, Zeitlimits, Schema-Mapping clubora -> clubunio, minimalen
Tabellen-/Sequenzrechten und Migrationsmarkern. PROD wird abgewiesen. Bestehende
Task-/Pushkind-Checks erweitern, nicht durch eine veraltete Werteliste ersetzen.
Gemischte Checks verlangen explizite Ownerpruefung.

Vor Installation verschluesselter Vollabzug mit gepruefter Entschluesselung und
pg_restore-Lesetest, plus exakt gehashte native Quelldateien sichern. Erst
Owner-SQL mit ROLLBACK testen, dann atomar anwenden. Quellabgleich muss native
Instanzvarianten erhalten: insbesondere Stage-Azure-Lese-SAS, Chat-Pushvertrag,
Panelnavigation und bestehende Scheduler. Keine .env-/FPM-/Tunnel- oder
pauschale Berechtigungsumstellung. Nur DEV und danach Stage aktualisieren.

Bei Quellfehlern die gesicherten Dateien exakt zuruecknehmen und Route-/Viewcache
erneuern. Additive Tabellen nicht blind loeschen: Originale, Intents, Anfragen und
Audit behalten. Fuer DB-Restore kurze Wartung, seit Backup eingegangene Daten
abgleichen und nur die betroffene Instanz als Owner wiederherstellen. Einen
kompletten DB-Restore nicht als routinemaessiges Down-Migration verwenden.

## Release-Nachweis

### Installierte Instanzen

Backend-Featurebasis `166a8601` auf `codex/support-center`; App-Featurebasis
`27ce77f` und Abnahmedoku `7f5cab2` auf App-main. Instanzvarianten gezielt
bereitgestellt und per Datei geprueft; keine ungepruefte Branch-Promotion nach
stage/prod und keine PROD-Referenz verschoben.

- DEV: Pi-Release `20261128-clubunio-bexio-members-v1`, DB `clubunio_dev` auf dem
  VPS, Schema `clubunio`. Stage: `/home/runcloud/webapps/ClubUnioStage`, DB
  `clubunio_stage`, Schema `clubunio`. Alle SSH-Aufrufe direkt von Windows,
  keine Weiterleitung ueber den Pi und keine dauerhaften SSH-Sitzungen.
- Drei Migrationen je DB atomar installiert; native SQL-Proben zuvor mit ROLLBACK.
  Jeweils null verbleibende Testanfragen, null neue reale Benutzergrants und null
  oeffentlich freigegebene Anfrage-Mandanten. Bestandsfreigaben nicht aufgeweicht.
- 65/66 gezielte Laufzeitdateien, anschliessend kleine gehashte Folgekorrekturen
  und Worker-Pruefskript. Native Stage-Azure-Lese-SAS, Testplattform-Bindung,
  Chat-Pushvariante, Panel-/Schedulerstand und Owner-Isolation erhalten.
  Der parallele Owner-Support-Arbeitsstand wurde nicht nebenbei auf Server kopiert.
- Fehlender DocumentSafety-Adapter auf DEV ergaenzt. Reale Scanner-Readiness auf
  beiden Instanzen gruen, ZIP/DOM verfuegbar. Keine echten Dokumente hochgeladen.
- Route-/Viewcache erneuert, .env, Konfigurationscache, TLS-/DB-Tunnel und
  bestehende Berechtigungsdienste bytegleich erhalten. Login HTTP302, geschuetzter
  neuer Ressourcenaufruf HTTP401. Keine shared PHP-/PROD-Dienste neu gestartet.

### Worker

Ein allgemeiner Laravel-Scheduler war auf beiden Instanzen nicht aktiv. Daher
eigene `clubunio-dev-clubhouse.timer` und `clubunio-stage-clubhouse.timer`, nur
fuer die beiden neuen Commands: ein Import und maximal 20 Benachrichtigungs-
Sourceevents ueber maximal 20 Mandanten pro Lauf. Oneshot verhindert ueberlappende
Timerlaeufe, Claims/Intents sichern zusaetzlich gegen konkurrierende Aufrufe ab.
30 Sekunden Pause nach einem Lauf; Zeitlimits bleiben wirksam. Nach Neustart aktiv.
Beide Timer active/waiting, letzter Servicelauf Result=success/Exit0.
Manueller Leerlauftest: Processed0 bzw. completed0/failed0/tenants0.

Installationsvertrag im Repository:
`deploy/check-clubhouse-worker.php`, `deploy/install-clubhouse-workers.py`,
`deploy/systemd/clubunio-clubhouse-worker.{service,timer}.template`.
Installer verlangt root, exakten DEV-/Stage-Pfad, nachgewiesene Runtime-DB/Rolle
und alle drei Marker. Keine globale Queue-/Schedulerfreigabe und kein PROD-Ziel.
Vor spaeterer allgemeiner Scheduleraktivierung die jeweiligen Clubhaus-Timer
abschalten, damit nur ein Taktgeber verbleibt. Rueckweg: Timer disable/stop,
danach nur die zwei instanzgebundenen Unitdateien entfernen und daemon-reload.
Keine fremden Timer oder Dienste stoppen.

Nur den bereits laufenden DEV-Mobile-Pushworker neu geladen, danach active/running.
Stage `delivery_enabled=false` erhalten und keinen echten FCM-Worker gestartet.
Eine echte Stage-Pushabnahme verlangt separate Testgeraetefreigabe plus neuen
App-Build und Registrierung von `supported_kinds`.

### Sicherungen und Belege

VPS `/root/clubunio-clubhouse-20261201/database-{dev,stage}/database.dump.enc`,
jeweils Vollabzug, AES-256-CBC/PBKDF2 mit vorhandenem privatem Hauptschluessel.
Entschluesselung gehasht und pg_restore-Lesetest bestanden.
SHA256 der verschluesselten Sicherungen:

- DEV: `035f3dfaea6b4cfec363dd3c952dba630edb18e9111fd45c2912955890aaa775`
- Stage: `4edd3d41992d41e7824c956e4e139b62834719717f79b0183d718f9c38f0ec9c`

Quellrueckweg Pi und VPS jeweils `/root/clubunio-clubhouse-20261201/files-{dev,stage}`,
mit before.json, Datei-/Konfigurationspins und Folgehashes. Nur dort die jeweiligen
Instanzdateien verwenden; nicht DEV-Quellen ungeprueft auf Stage zurueckkopieren.
Keine Sicherungen, Secrets, Providerdateien oder Laufzeitansichten ins Git aufgenommen.

### Fachabnahme und noch offene externe Schritte

Lokale Schlussregression inklusive Inbox-Kompatibilitaet und bestehendem
Leseperformance-Gate: 110 Backend-Tests / 807 Assertions, davon ein optionaler
Native-Owner-Test uebersprungen; keine Fehler. PHP-Lint und zentrale DE/EN-
Pruefung gruen, 3076 JSON-Schluessel plus PHP-Gruppen ohne offenen Literaltext.
Abschliessend je 68 normalisierte Laufzeitdateien gegen den geprueften Stand
gehasht; geschuetzte Konfigurationen und Berechtigungsdienste unveraendert.

Je Instanz native PostgreSQL-Tests mit echten JSONB/FKs und vollstaendigem Rollback:
29 Anfrage-/Reservationspruefungen, 44 Importpruefungen und 28 Benachrichtigungs-
pruefungen, insgesamt 101. Letztere verwenden echte Intents, Empfaengerledger,
Inbox-Kindchecks, Quellmandanten-FKs und Device-/Sitzungsnachweis, aber einen
Enqueue-Zaehler statt echten Pushoutbox-/Providerzustellungen. replayAll ist im
Test auf synthetische Sources begrenzt. Kein Zugriff auf echte Empfaenger.

Die 12 simulierten HTTP-Aufrufe und sechs Speicherwrites im Importtest sind
ausschliesslich In-Memory-Ersatzdienste, keine echten Azure-/OpenAI-Aufrufe.
Native Pruefskripte unter `tools/clubhouse-{requests,imports,notifications}-qa.php`;
exakte Instanz-/Rollenbindung, keine DDL und keine PHPUnit-/Mockery-Abhaengigkeit.
Separater Owner-DDL-Test in einer leeren *_test-DB wurde lokal uebersprungen;
die tatsaechlichen Instanz-DDLs wurden dafuer nativ mit ROLLBACK und Apply geprueft.

App-Quellen `27ce77f` auf main synchronisiert: 72 fokussierte Flutter-Tests,
DE/EN, 320/390px, Hell/Dunkel und Textskalierung1.5. Kein nativer Build,
keine Storeaktion, keine behauptete physische iOS-/Android-Abnahme.

Kompatibilitaetsnachlauf: Alte Apps validieren Inbox-Kinds geschlossen; ein neuer
Kind darf deshalb nicht ohne ausdrueckliche Clientdeklaration in ihre Listen,
Zaehler oder Lesebestaetigungen gelangen. Neue App sendet bei persoenlichen
Inbox-Aufrufen `inbox_kinds=clubhouse_request`. Ohne exakt diesen String blendet
die Projektion nur den neuen Kind aus; gespeicherte Hinweise bleiben erhalten.
Dieses Formatmerkmal ersetzt weder Authentifizierung noch Mandanten-/Zielrechte
und benoetigt keine Push-Einwilligung oder Geraeteregistrierung. Derselbe Filter
gilt fuer Wasserzeichen, Zaehler und Lesen. Nachlauf: 41 Flutter-Tests und gezielte
Analyse gruen; Backend-Kompatibilitaet und bisheriges Leseperformance-Gate gruen.
Einzeldatei auf DEV und danach Stage nachgezogen, keine neue Migration oder Freigabe.

Wichtig: Auf DEV und Stage liefert die bisherige Mandanten-KI-Konfiguration
der geprueften SVS-Mandanten noch keine freigegebenen Credentials. Stage besitzt
ausserdem kein aktives beschreibbares privates Storageprofil; die bestehenden
Lese-SAS wurden nicht zu Schreibrechten erweitert. DEV behaelt seinen bisherigen
Legacy-Speicher. Neue Schluessel/Flags deshalb separat privat einrichten;
keine PROD-Schluessel kopiert. Ohne diese Voraussetzungen ist ein echter KI-
Import nicht abgenommen oder freigeschaltet. Die fehlende KI-Konfiguration wird
beim Webimport als Formularfehler statt pauschaler 503 angezeigt.

Noch offen: angemeldete Desktop-/Mobile-Browserabnahme auf den Liveinstanzen,
echte Dokument-/Providerabnahme, echter Mehrprozess-Konflikttest und native
Geraetepruefung einschliesslich Push. Lokale Render-/Widgettests ersetzen diese
Abnahmen nicht. PROD ist unveraendert und nicht als fertig migriert markiert.
