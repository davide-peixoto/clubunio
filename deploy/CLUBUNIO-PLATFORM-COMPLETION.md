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
Vereinsbereiche und Dialoge ohne Laufzeitfehler. PostgreSQL-CI und native
DEV-Abnahme werden separat als Releasebelege nachgefuehrt; lokale Tests werden
nicht als echte Provider-Abnahme bezeichnet.
