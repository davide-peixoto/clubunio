# Plattformausbau ohne Zahlungsautomatisierung (01.12.2026)

Freigegeben sind Livemonitoring/Alarme, gefuehrte Domain-/Provider-Einrichtung,
relationale Datenimporte und eine zusammenhaengende React-Oberflaeche.
Automatische Fakturierung, Zahlungsabgleich, Mahnwesen und Zahlungsanbieter
bleiben ausdruecklich ausgeschlossen. Bestehende manuelle Vertragsfunktionen
werden weiterverwendet. Auslieferungsziel dieses Folgepakets ist ausschliesslich
DEV; kein Datenrefresh und keine Betriebsumstellung von Stage oder PROD.

## React-Anwendung und bestehende Fachvertraege

Die angemeldete Plattform wird durch einen gemeinsamen React-Root gerendert:
Navigation, Konto-/Sprachmenue, Seiten, Dialoge, Formulare, Supportassistent und
Liveansichten. Der versionierte Komponentenvertrag `schema_version=1` wird aus
den vorhandenen vertrauenswuerdigen serverseitigen Praesentationen erzeugt.
Blade bleibt die serverseitige Praesentations-/No-JS-Quelle, nicht eine parallel
zu pflegende zweite Fachlogik. Dies ist eine servergesteuerte React-Anwendung;
die vorhandenen Laravel-Controller und Autorisierungsregeln bleiben massgebend.

`RenderPlatformReact` liefert initial den HTML-Fallback und einen gegen
Scriptausbruch codierten Startvertrag. Navigation verhandelt mit
`X-ClubUnio-Platform: 1` und `Accept: text/html` denselben Vertrag als privates,
nicht cachebares JSON. Keine neuen Benutzerrechte oder ungeschuetzten Read-APIs.
FormData, CSRF, Dateiupload, Revisionen und Fehlerzustand bleiben erhalten.
Authentifizierungs-, Passwort- und Supportwechsel sowie Downloads bleiben
native Browseraktionen. Unterbrochene Mutationen werden nicht automatisch
wiederholt. Exporte und aussergewoehnlich grosse Seiten bleiben native HTML-/
Dateiantworten. Bestehende HTML-Antworten bleiben auch ohne JavaScript nutzbar.

Inline-Handler, ausfuehrbare Scripts, aktive eingebettete Dokumente und unsichere
URL-Schemata werden nicht in React uebernommen. Nur bestehende eingeschraenkte
YouTube-Wissensvideos bleiben als sandboxed Embed erlaubt. Passwortwerte werden
grundsaetzlich nicht serialisiert. Typisierte Formularattribute, SVG und Text
bleiben erhalten; Byte-/Knoten-/Tiefengrenzen begrenzen den Vertrag.

Die neue Liveansicht pollt alle 30 Sekunden, pausiert in unsichtbaren Tabs und
bricht eigene veraltete Readrequests ab. Diagramme erhalten reale Zeitluecken
und zeigen je Zeitintervall Spitzenwerte bzw. Erreichbarkeitsminima. Rohpunkte
sind tabellarisch erreichbar. Ausbleibende Updates werden nicht als gesund
interpretiert. DE/EN gelten auch nach interner Sprach-/Seitenumschaltung.

## Monitoring und Alarme

Echte lokale Linux-CPU-, RAM-, Speicher-, Load-, Hostlaufzeit-, FPM-, Datenbank-
und Queueproben; separate unabhaengige HTTPS-Proben vom vorhandenen VPS auf
den vorhandenen DEV-Healthendpoint `/up`. Ein privater Loopback-FPM-Status
enthaelt nur Summen, keine oeffentlichen Requestdetails.

Nach drei Grenzwertverletzungen entstehen persistente Owner-Alarme; nach zwei
gesunden Proben wird Entwarnung protokolliert. Fehlende Sammler haben eigene
Stoerungen. Historische fehlgeschlagene HTTPS-Proben werden privat gepuffert und
nach Erholung signiert nachgeliefert. Messabdeckung und Erfolgsquote sind getrennt;
keine behauptete 100-Prozent-Verfuegbarkeit fuer ungemessene Zeiten. Alarmierung
ist als Plattform-Inbox implementiert; ohne eingerichtetes Vereins-SMTP werden
keine Mails an erratene Empfaenger geschickt.

[Metrikdefinitionen, HMAC, Rechte und Betrieb](CLUBUNIO-PLATFORM-LIVE-MONITORING.md).

## Datenmigration

Userauswahl: Mannschaftszuordnungen und Vertretungsbeziehungen. Externe IDs
verknuepfen vorher importierte vereinseigene Lookups, Personen, Mannschaften und
Saisons. Die 14 Importtypen umfassen die dafuer erforderlichen Abhaengigkeiten;
keine Finanzhistorie, Konten-/Loginimporte oder stillen Bestandsupdates.
Vorschau zeigt konkrete Referenzaufloesungen und Fehler. U18-Mitglieder und
gesetzliche Vertretungen werden gemeinsam ueber die bestehenden Fachservices
validiert. Gesamtrollback und Wiederholung sind abgesichert. Optionale einzelne
Dokumente nutzen den vorhandenen Scan-/Uploadvertrag, keine behauptete atomare
Cloud-Dateimigration.

[Versionierte Vorlagen, Reihenfolge und Grenzen](CLUBUNIO-PLATFORM-RELATIONAL-IMPORTS.md).

## Domains und Provider-Abnahme

Eigentumschallenge, DNS-/TLS-/Instanz-Binding-Nachweise, idempotente Schritte,
Retry/Reconcile und enger Rueckweg. Cloudflare-Zonen, RunCloud-Webapps oder
DEV-NPM sind nur nach expliziter instanzgebundener Operator-Konfiguration
automatisierbar. Keine beliebigen SSH-/Shellbefehle, keine generischen Web-URLs,
kein Ueberschreiben fremder DNS-Records und kein automatischer Providerwechsel.

Fuer die vom Benutzer benannte SV-Sissach-Konfiguration gilt:
`dev-clubunio.svsissach.ch` zeigt bereits auf den vorhandenen DEV-Frontdoor.
Autoritative Nameserver sind Microsoft365. Dessen dokumentierter Graph-Vertrag
bietet keine freie DNS-Zonen-Recordmutation; die exakten erforderlichen Records
werden deshalb manuell gefuehrt, bis eine passende delegierte/API-faehige Zone
konfiguriert ist. Bestehende Vereinsziele werden nicht ungefragt umgeleitet.

SMTP prueft TLS und AUTH ohne MAIL/RCPT/DATA. OpenAI verwendet nur synthetische
Spaltennamen ueber bestehende Datenschutz-/Budget-/Kostenfreigaben.
Die aktuelle DEV-Vereinskonfiguration hat kein SMTP-Profil; OpenAI ist deaktiviert
und ungeprueft. Diese Zustaende bleiben `unconfigured`, bis Zugang und Freigaben
geschuetzt im Cockpit hinterlegt sind. Ein vorhandener Domain-Flag oder eine
erfolgreiche Provider-API-Antwort allein wird nicht als vollstaendige Abnahme
ausgegeben.

[Provider, Konfiguration und sichere Mutation](CLUBUNIO-PLATFORM-PROVISIONING.md).

## Releasevertrag und Abnahme

Zwei additive Owner-Migrationen `2026_12_01_040010` und `040020` erzeugen acht
Tabellen. Relationale Importe verwenden den vorhandenen Import-/Herkunftsvertrag;
keine neue Migration oder automatische Uebernahme realer Vereinsdaten dafuer.
Runtime erhaelt nur Rechte auf die neuen Tabellen/Sequenzen, keine Ownerrolle.

Native Quellvarianten werden gegen ihren echten DEV-Stand zusammengefuehrt.
Private Sicherung, vollstaendige Wiederherstellungsprobe, DDL-Rollbackprobe,
gepinntes Dateidelta und automatischer Quellrueckweg sind Releasevoraussetzungen.
Neue Konfigurationswerte werden begrenzt ergaenzt; bestehende Env-Bytes,
Konfigurationswerte, native Authentifizierung und andere Dienste bleiben erhalten.
Dedizierte DEV-Timer ersetzen keine globalen Scheduler-/Versandfreigaben.

Repositorypruefung: 122 lokale Tests/940 Assertions ohne Skip, DE/EN-Pruefung
3076 JSON-Schluessel plus PHP-Kataloge, reproduzierbarer React-Build.
Synthetische Chrome-Abnahme bestaetigt einen React-Root, interne Navigation,
Vereinsbereiche und Dialoge ohne Laufzeitfehler. Die abschliessende GitHub-CI
fuer Quellstand `17d9af4b` ist mit **130 Tests / 1068 Assertions, ohne Skip**
erfolgreich, einschliesslich acht isolierter PostgreSQL-Faelle. Reproduzierbarer
React-Build, Uebersetzungen, Routencache und Vorschauen ebenfalls erfolgreich.
[CI-Lauf46620433000](https://github.com/davide-peixoto/clubunio/actions/runs/46620433000).

## Tatsaechliche DEV-Auslieferung

56 Quellpfade auf dem unveraenderten Release
`/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1` aktiviert.
Vorhandene Varianten in Bootstrap und API-Routen per Dreiwegevergleich erhalten.
Danach zwei gepruefte React-Dateien nachgezogen: neue Sprache auch bei spaeten
Fehlerantworten und Zurueckweisen ueberholter Navigationsantworten. Kein neues
Datenbank- oder Providerverhalten dieses Nachtrags.

Vorab verschluesselter Vollabzug mit Entschluesselungs-/Lesetest und vollstaendiger
Wiederherstellung von **314 Tabellen**; beide Migrationen auf der Wiederherstellung
und als exakte DEV-Rollbackprobe geprueft, danach verbindlich angewandt.
Die acht neuen Tabellen enthalten ausschliesslich Monitoring-, Domainworkflow-
und Provider-Abnahmedaten. Keine bestehenden Mitglieder-/Vereinsdaten importiert.

Native Abnahme: **16 DE/EN-Renderpruefungen + 26 Monitoring/Provider/React-Pruefungen
+ 41 relationale Importpruefungen = 83**. Alle synthetischen Daten samt Audit
zurueckgerollt, HTTP-/Mail-/Queuezustellung der Fixtures gesperrt. Die relationale
Abnahme verwendet echte kanonische U18-/Vertretungs-, Katalog- und Teamservices;
Minimalrechte, Mandantentrennung und Wiederholung sind dabei geprueft.

Pi-Sammler und VPS-Sammler arbeiten wirklich, alle drei Timer sind aktiv.
CPU/RAM/Disk/Load/Laufzeit, FPM, Datenbank und Queues liefern Messwerte;
HTTPS wird unabhaengig mit TLS-/DNS-Pin und HMAC-Ingest gemessen. Der separate
FPM-Summary-Endpunkt liegt nur auf Loopback-Port 8094; derselbe Pfad oeffentlich404.
Fuer den Instanznachweis genau `/.well-known/clubunio-binding/` im vorhandenen
DEV-Nginx zur Anwendung geleitet. Andere Punktpfade bleiben gesperrt.

Elf begrenzte neue Env-Keys und drei neue Configgruppen ergaenzt. Vorherige
Env-Bytes und alle bestehenden gecachten Configwerte nachweislich erhalten;
keine globale Config-Neuerzeugung. Die aktive `.env` ist eine private Datei im
aktuellen Release, keine angenommene Shared-Junction. Native OIDC-/MFA-/Owner-
Sicherheitsdateien und vorhandene Dienste unveraendert.

Reale SVS-Abnahme auf Benutzerfreigabe: DNS und Zertifikat gueltig, anschliessend
kryptografischer HTTPS-Binding-Nachweis erfolgreich. Ein eigener Einrichtungsplan
haelt die frische Eigentumschallenge fest; diese wurde nicht durch manuelle
Flags uebersprungen. Daher bleibt die verbindliche Setup-Abnahme ausstehend,
obwohl der separate Routingtest erfolgreich ist. Microsoft365-DNS bleibt
`manual_guided`. Keine DNS-Ziele, Hostbindings oder Zertifikate bestellt/geaendert.
Kein SMTP-Profil und kein aktiviertes/geprueftes OpenAI-Profil vorhanden: weiterhin
`unconfigured`, keine Mailzustellung oder kostenpflichtige OpenAI-Probe.

Die angemeldete Live-Chrome-Abnahme des neuen Standes ist **offen**:
`DNS_PROBE_FINISHED_NXDOMAIN` auf dev.clubunio.ch. Browser-/DNS-Einstellungen
wurden nicht veraendert. Lokale vollstaendige React-Abnahme, native Renders und
unabhaengige HTTPS-/Ingest-/Binding-Proben sind separate, erfolgreiche Nachweise.
Stage und PROD wurden nicht veraendert.

## Private Sicherungen und Rueckweg

Pi: `/root/clubunio-platform-completion-20261201/`, VPS:
`/root/clubunio-releases/platform-completion-dev-20261201/`.
Pi enthaelt unveraenderliche Quell-/Env-/Config-/Routencache-/FPM-Sicherungen,
Baseline/Manifest,83 QA-Belege, gesicherte vorherige Nginx-Konfiguration und `react-followup/`.
VPS enthaelt verschluesselte Vollsicherung, exakte DDL und Restore-/Rolloutbelege.
Externe Probe laeuft als eigener `clubunio-monitor` mit privatem Configfile (0600)
und Spoolverzeichnis (0700), ohne Zugriff auf Vereinsdaten oder Datenbankcredentials.

Vor Rueckweg beide Pi-Timer und VPS-Timer stoppen. Aktuellen Releasepfad und
Dateihashes pruefen; neuere fremde Aenderungen gesondert zusammenfuehren.
Zuerst React-Nachtrag, dann nur eigene Quelldateien anhand `before.json`
zuruecknehmen. Native Env-/Configwerte gezielt zurueckfuehren; neue Privatekeys
widerrufen, ohne neuere Betreiberwerte zu ueberschreiben. Gesicherte FPM-
Konfiguration und eigenen Loopback-Nginx entfernen/zurueckfuehren. Binding-Prefix
nur gegen seinen gepinnten Nginx-Nachstand entfernen; andere Regeln erhalten.
Eigene Unitdateien zuruecknehmen, daemon-reload, Configtests und View-/Routencache,
FPM/Nginx neu laden und Wartung beenden. Daten, Incidenthistorie und die zwei
Migrationsledger erhalten, **keine down()-Migration und kein Vollrestore ueber
inzwischen neuere Vereinsdaten**.

Nichtgeheime Belege: [Release](evidence/platform-completion-dev-20261201/release.json)
und [56 Dateihashes](evidence/platform-completion-dev-20261201/runtime-manifest.json).
Private Backups, Env-/Configwerte, Credentials, Uploads und Laufzeitdateien werden
nicht committet.
