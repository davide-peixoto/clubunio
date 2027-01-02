# ClubUnio DEV auf dem Pi: dev.clubunio.ch

## 02.01.2027 – [DEV-Abnahme und Rückweg für ERP DEV](CLUBUNIO-PATCHES-20270102.md)

Die Composer-Pakete auf DEV sind abgenommen. Der Frontend-Lock enthält
lru-cache 11.6.9. Der neue WebSocket-Container lief bei der Prüfung nicht.
Der Rückweg auf ws 8.23.1 und die externe Abnahme waren erfolgreich.
Stage und PROD blieben unverändert. Keine Migration.

## 01.01.2027 – [Paketwartung und Pi-Ausfall](CLUBUNIO-PATCHES-20270101.md)

Der Paketwechsel auf DEV bestand die lokalen Prüfungen. Danach war der Pi
nicht mehr erreichbar. Die externe Abnahme und die ERP-Verbindung von Stage
sind offen. Stage und PROD wurden nicht aktualisiert. Keine Migration.

## 01.01.2027 – [Keycloak-Mailversand](CLUBUNIO-KEYCLOAK-MAIL-20270101.md)

Der gemeinsame Keycloak auf dem VPS verwendet wieder den ClubUnio-Mailprovider.
DEV, Stage und PROD wurden geprüft. Auf dem Pi war kein Eingriff erforderlich.

## 30.12.2026 – [ERP-Hintergrundaufgaben auf dem Pi](owner-support-pilot/jobs89/README.md)

Nach dem Wechsel auf Frappe 16.69.1 sind die Anzeigezähler und
Ansichtseinstellungen der gemeinsamen DEV- und Stage-Site erneut geprüft.
Beide Jobs liefen erfolgreich. Die regulären Zeiten bleiben unverändert.

## 30.12.2026 – [Pi-Stilllegung und Frappe-Migration](CLUBUNIO-FRAPPE-16691.md)

LibreChat, n8n und die zwei zugehörigen Datenbanken sind gesichert und
auf dem Pi gestoppt. Ollama und MCP laufen weiter. Frappe 16.69.1 und
pypdf 7.4.2 sind auf allen zehn Sites aktiv. Die acht ERP-Sites laufen
mit ERPNext 16.64.2. Die einmalige Freigabe ist abgeschlossen.

## 30.12.2026 – [Patchbetrieb und Neustartfreigaben](CLUBUNIO-PATCHBETRIEB-20261230.md)

Dienst- und Containerneustarts für geprüfte Patches sind freigegeben.
Hostneustarts und Migrationen bleiben separat freigabepflichtig. ODBC,
Node in LibreChat, n8n, beide Tunnel und das ERP-Datenbankimage wurden
aktualisiert. Keine Migration und kein weiterer Hostneustart.

## 30.12.2026 – [Plattformupdates und OpenAI-Kosten](CLUBUNIO-PLATTFORM-20261230.md)

Der PROD-Kostenabruf hat beide Monate erfolgreich geladen. Keycloak 26.8.4,
Redis 8.6.10, ERPNext 16.64.1 und Frappe 16.68.0 waren der Zwischenstand. Kein Wechsel des
ClubUnio-Schemas. ERP separat migriert und die Socket.IO-Verbindung korrigiert.
Die [Hostwartung um 03:00 Uhr](CLUBUNIO-HOSTS-20261230.md) ist abgeschlossen.

## 29.12.2026 – [Livewire-Sicherheitsrelease und Paketprüfung](CLUBUNIO-PATCHES-20261229.md)

DEV, Stage und PROD laufen mit Livewire 4.4.14, Filament 5.12.7 und Laravel
12.78.0. Keine Daten- oder Schemaänderungen. Das PROD-Gate bestätigte Release
`4c97ed95047a4835adaed691dc9194ef`. Weitere Dienste und Hostwartung sind
im Releasebericht separat aufgeführt.

## 29.12.2026 – [Nummern im Mitgliederdossier](CLUBUNIO-MEMBER-IDS-20261229.md)

DEV, Stage und PROD erlauben berechtigte Änderungen von SFV-PersonID,
J&S-Nummer und AHV-Nummer im Reiter «Person». Keine Schema- oder Datenmigration.
PROD-Release `dd96f4dc6e8d40ebbad452c207792727` über das geprüfte Gate.

## Website: Vereinsgrössen und Angebotsformular (26.12.2026)

DE/EN-Angebote und Formular berücksichtigen bis 50, 150, 500 und 1’000
Mitglieder. Standardumfang und individuelle Erweiterungen klarer beschrieben;
Signage-Hardware und externe Gebühren ausgewiesen. Keine öffentlichen Preise.
Bestehender Anfrageversand, CRM, Spamprüfung und Rechtsseiten erhalten.
[Umsetzung und Releasebeleg](CLUBUNIO-WEBSITE-OFFER-20261226.md).

## Betreiber-Support und Wiki-Probe auf DEV und Stage (26.12.2026)

[Aktueller Stand mit SV Sissach](CLUBUNIO-SUPPORT-SVS-20261226.md) ·
[Datenbankzugänge der Worker und Scheduler-Pause](owner-support-pilot/queue-fix/README.md) ·
[Redaktion und Wiederanlauf](owner-support-pilot/editor/README.md)

Der [zweite Pilotschritt](CLUBUNIO-SUPPORT-KB-ACCESS-20261226.md) dokumentiert
die ERP-Erweiterung, zwei Wiki-Lesedienste über Unix-Sockets, den Zugriff
über die Plattformanmeldung und den manuellen Wiederanlauf nach einem Pi-Neustart.

Kategorien und Prioritäten auf der gemeinsamen Pi-Site ergänzt, technische
Anbindung mit beiden App-Identitäten geprüft. Die Wiki-Probe verwendet ein
eigenes internes Docker-Netz ohne freigegebene Ports und eigene Datenbanken.
[Einrichtung, Rechteprüfung und Rückweg](CLUBUNIO-SUPPORT-KB-PILOT.md).

## Keycloak-Standardmaske mit Vereinsdesign (25.12.2026)

Alle neun Login-Clients auf DEV, Stage und PROD nutzen die helle Keycloak-Maske mit ClubUnio- oder SV-Sissach-Design. Glassy bleibt je Client auswählbar. 18 DE/EN-Formularprüfungen, keine Fachmigration. [Release, Abnahme und Rückweg](CLUBUNIO-KEYCLOAK-STANDARD-20261225.md).

## Keycloak-Favicon ClubUnio (25.12.2026)

ClubUnio-Signet im gemeinsamen Login-Parent ausgeliefert; sechs geerbte
Login-URLs oeffentlich SHA-geprueft. PROD-Gate370 Checks, kein Schema-/
Datenwechsel oder Neustart; gezielte Gzip-Iconcaches erneuert.
[Abnahme, Release und Rueckweg](CLUBUNIO-KEYCLOAK-FAVICON-20261225.md).

## Website: Figma-Refresh veröffentlicht (24.12.2026)

Kompakter DE/EN-Auftritt mit grossen echten Web-/App-Aufnahmen, Lightbox,
Themenwechsel und SV-Sissach-Geschichte. ERP- und Website-/CMS-Angebotsumfang
aufklappbar ergänzt, ohne internen ERP-Produktnamen oder Entwicklungsstatus.
Formular, Versand, CRM-Übergabe, Datenschutz und Bilder erhalten.
CRM-Übergabe auch mit echtem Browser und Zustellbeleg geprüft; gezielte
RunCloud-Pfadkorrektur für die vorhandene private Outbox über das PROD-Gate.
[Umsetzung, Abnahme und Migrationsvertrag](CLUBUNIO-WEBSITE-REFRESH-20261224.md).

## Social-Media-Impressum und Datenschutz (22.12.2026)

DE/EN-Impressum und Datenschutz mit bestätigtem Einzelfirmennamen und Social-
Media-Abschnitt über das PROD-Gate veröffentlicht und öffentlich geprüft.
Facebook-Rechtsangaben gespeichert; Instagram-Profil-Link in der App noch offen.
[Umfang und Status](CLUBUNIO-SOCIAL-LEGAL-20261222.md).

## PROD-Releaseprüfung mit ClubUnio-Daten

Für die PROD-Freigabe wird ein aktuelles ClubUnio-Backup isoliert wiederhergestellt.
Schema, Bestandsdaten und geschützte Runtime werden gegen den versiegelten
Releaseplan geprüft. PHPMaker ist ausschliesslich eine Reserve für Altbestände.
[Verbindlicher Releaseablauf](CLUBUNIO-PROD-RELEASE-GATE.md).


## Web-Social-Login auf PROD (14.12.2026)

Microsoft, Google und Facebook gelten fuer Plattform und Vereinswebzugang
(einschliesslich Custom-Domain) ohne zusaetzliche ClubUnio-MFA. Eigener
Social-Sitzungsbeleg; Passwort- und native App-MFA bleiben erhalten.
Bestehende Plattformidentitaet exakt dem bereits berechtigten Vereinskonto
zugeordnet, keine neue Rolle. PROD-Gate mit frischer Kopie, 84 native
Loginpruefungen und vollstaendige Offline-/CI-Pruefung bestanden.
Echte Provideranmeldung nach Auslieferung durch den Benutzer noch offen.
[Policy, Releasebelege und Rueckweg](CLUBUNIO-WEB-SOCIAL-POLICY-20261214.md).

## PROD: fehlende zweite Elternkontakte ergänzt (11.12.2026)

Alle 2454 SV-Sissach-Mitglieder geprüft und 348 eindeutige Elternbeziehungen
ergänzt (126 Mütter, 222 Väter). Zuerst auf frischer PROD-Kopie getestet, dann
über das versiegelte Release-Gate angewandt und als echter App-Benutzer live
nachgeprüft. Beide gemeldeten Kinder haben Mutter und Vater im Dossier.
Bestehende Vertreter, Zugriffsrechte und Rechnungsempfänger erhalten.
Zwölf unbenannte Elternangaben und sieben fehlerhafte Kontaktfelder brauchen
noch manuelle Quelldatenkorrektur; Normalimport bleibt beendet.
[Abgleich, Erhaltung und Grenzen](CLUBUNIO-PROD-PARENT-CONTACT-COMPLETION-20261211.md).


## KI-Plattform nach nativer Abnahme ausgerollt (11.12.2026)

DEV: verschluesselte gepruefte Sicherung und drei additive Migrationen am VPS,
anschliessend62 ausgewaehlte App-Dateien am Pi; nativer Boot, Richtlinien,
Abrechnung, DE/EN und unabhaengige HTTPS-/Hashpruefung bestanden.52 Kopiechecks,
358 Bestandstabellen erhalten, danach366Tabellen einschliesslich acht neuer.
Vorhandener DEV-Scheduler bleibt aktiv, kein doppelter Kostentimer; keine
PROD-Schluessel oder Vektorbindung nach DEV kopiert. Stage/PROD anschliessend
ebenfalls angewandt, PROD ausschliesslich ueber Gate293. Normalimport bleibt
beendet, Ledger61 unveraendert. [Release und verbleibende Einrichtung](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md).

## PROD: alle 3362 Bexio-Rechnungen zugeordnet und live geprueft (11.12.2026)

Auch die letzten zwei Rechnungen mit geloeschtem Stammkontakt anhand der
authentifizierten Originalempfaenger eindeutig zugeordnet. Auf frischer PROD-Kopie
geprueft, ueber das Release-Gate tatsaechlich angewandt und beide PDFs live gelesen.
Alle 3362 Belege: 0 Status-/Betraegdifferenzen und 0 offene Rechnungs-Importfaelle.
Keine unbekannte Kontaktnummer erfunden, keine vorhandenen Rechnungen ueberschrieben.
[PROD-Abnahme und verbleibende benoetigte Angaben](CLUBUNIO-PROD-BEXIO-ORPHAN-HISTORY-20261211.md).

## Gesetzliche U18-Vertretungen auf PROD (11.12.2026)

Genehmigte gesetzliche Vertretungen mit verifiziertem persönlichem Zugang
erhalten die fünf Kinderdossierrechte automatisch bis zum 18. Geburtstag.
Code-Release mit 285 Erhaltungsprüfungen, ohne Tabellenmigration.
[Regel, Abnahme und Rückweg](CLUBUNIO-U18-REPRESENTATIVE-ACCESS-20261210.md).


## PROD: Daten-Nacharbeit angewandt und live geprueft (10.12.2026)

PROD allein:12 Elternzuordnungen und fehlerhafter Login korrigiert;6 bestaetigte
Bexio-Kontaktbindungen,6 neue Rechnungen,1 Originalbindung erhalten.3360 aktuelle
Zuordnungen ohne ungeklaerte Status-/Betraegdifferenzen.16 SFV-Datumsplatzhalter
reservieren keinen Platz mehr;1130 Aussentrainingsvorkommen ohne Ueberlappung.
Kopie19478/Gate285/Repeat0, echte PROD-Anwendung und30 separate App-Benutzerchecks.
[Grenzen und benoetigte Familienangaben](CLUBUNIO-PROD-DATA-COMPLETION-20261210.md).

## PROD: Igloo und Elternrechte tatsaechlich angewandt (10.12.2026)

Nur PROD-Daten-/Konfigurationspaket, keine DEV-/Stage-Aenderung: drei Igloo-Boxen
und323 eindeutige Elternbeziehungen nach Kopie358 und Release-Gate uebernommen.
Separater Read-only-Nachweis als `clubunio-prod` auf `clubunio_prod` bestaetigt
den echten Anwendungsstand.20 Beziehungen sowie physischer Igloo-Test offen.
[Details und Rueckweg](CLUBUNIO-PROD-IGLOO-PARENTS-20261210.md).

## Anmeldungsaktionen und Prozessfilter (10.12.2026)

Kompakte Resource mit zwei Zeilenaktionen, sichtbaren Lookup-Filtern und
bestehendem Detailaufruf auf DEV installiert.75 native Checks auf frischer
DEV-Kopie am VPS mit unveraenderter Aktionssicht fuer Geschaeftsstelle, Trainer,
Mitglied/Eltern, Admin und technische Leitung;358 Tabellen erhalten.
Vorher unlesbare Resource und zwei Sprachverzeichnisse gezielt der vorgesehenen
App-Lesegruppe zugaenglich gemacht; vorherige Dateimodi/Gruppen privat gesichert.
Keine Fachrechte-, Konfigurations-, Provider- oder Datenbankaenderung.
Stage und PROD ebenfalls aktualisiert; PROD ueber Gate285/Repeat0 bei gleichem Schema.
Angemeldete Desktop-/Mobile-Sichtpruefung wartet noch auf die Stage-Anmeldung.
[Abnahme und Rueckweg](CLUBUNIO-REGISTRATION-LIST-UI-20261210.md).

## PROD: bestaetigte Kindersicht korrigiert (10.12.2026)

Zwei importierte gesetzliche Vatervertretungen mit deaktivierten Loginrechten
nach Kopie23/Gate285 korrigiert;12 produktive App-Benutzerchecks liefern beide
Kinder, Termine und Dossiers. Keine Rollen-/Rechnungsempfaenger-/Provideraktion.
343 andere gesetzliche Vertretungsbeziehungen bleiben als eigene Loginpendenz
sichtbar. [Abnahme und Abgrenzung](CLUBUNIO-PARENT-LOGIN-PROD-20261210.md).

## PROD-Teststart (10.12.2026)

Vier bestehende Zugaenge wirksam geprueft; Keycloak-Einladungsweg, allgemeine
Vorstartsperre und Chat-Pilotfilter nach Kopie17/Gate285/Repeat0 freigegeben.
Keine Nachrichten oder Live-Importe. Sourcevergleich auf Kopie0Delta; beendeter
PHPMaker-Runner bleibt beendet. Fachliche und physische Grenzen ausdruecklich
aufgelistet: [Abnahme und Testablauf](CLUBUNIO-PROD-TESTSTART-20261210.md).

## PROD:500 nach Login korrigiert (10.12.2026)

Fehlende Ursprungsvariablen in der nativen Sitzungspruefung ergaenzt; bestehende
PROD-Haertungen erhalten. Fehler auf frischer Kopie reproduziert, danach24
Checks fuer angemeldete Verwaltungs-/Portalsitzungen und echte HTTP-Verarbeitung
bestanden;362 Tabellen unveraendert. Sechs Offline-Regressionen ergaenzt.
PROD-Gate285/Repeat0, keine Konfigurations-/Fachdatenauffrischung oder Live-Delta.
[Ursache, Korrektur und Abnahme](CLUBUNIO-POSTLOGIN-500-PROD-20261210.md).

## SV-Sissach-Anmeldung auf Kundendomain (10.12.2026)

my.svsissach.ch nutzt jetzt den eigenen PROD-Client mit stabilem SV-Sissach-
Design. DE/EN-Login und Passwort-Reset-Seite mit Vereinslogo/roten Akzenten
geprueft; zentraler Login bleibt bei ClubUnio. Zwei frische PROD-Kopien je71
Checks/362 unveraenderte Tabellen,22 Keycloak-Vergleiche, PROD-Gate285/Repeat0
und27 oeffentliche Checks bestanden. Keine Fachdatenaenderung oder Live-Delta.
[Zuordnung und Abnahme](CLUBUNIO-SVS-DOMAIN-LOGIN-20261210.md).

## PROD-Kundendomain angebunden (10.12.2026)

my.svsissach.ch fuehrt ueber Cloudflare zur bestehenden PROD-Instanz;
customers.clubunio.com ist nur das technische CNAME-Ziel. Kunden-DNS bleibt beim
Kunden. Login-Weiterleitung und Signage /signage oeffentlich und im Browser
geprueft;40 native Kopiechecks,362 Tabellen erhalten,19 Keycloak-Vergleiche und
PROD-Gate285 Checks/Wiederholung0Writes bestanden. Kein Live-Delta.
Persoenliche MFA-Abnahme und RunCloud-Origin-Zertifikatserneuerung separat offen.
[Abnahme und Betriebsstand](CLUBUNIO-CUSTOM-DOMAIN-PROD-20261210.md).

## Vollstaendiger main-Nachzug (09.12.2026)

DEV/SV Sissach4:224 gepruefte Release-Dateien, frisches Vite-Manifest samt Assets
und50 fehlende Anleitungsbilder nachgezogen.82 native Kopiechecks,358 Tabellen
unveraendert;2'361 Quellen fuer www-data lesbar. Sprachpruefung, HTTPS, signierter
DE/EN-App-Rueckweg und196 echte Bildhashes bestanden. Stage/PROD ebenfalls
nachgezogen, PROD ausschliesslich ueber den Release-Wrapper. Keine DDL oder
Mitgliederdatenauffrischung; bestehende Pi-ERP-/Providerkonfiguration erhalten.
[Gemeinsamer Releasebeleg](CLUBUNIO-MAIN-PROMOTION-20261209.md).

## Automatische Identitaetszuordnung und App-Rueckweg (09.12.2026)

DEV/SV Sissach4: bisher fehlenden Keycloak-App-Registrierungsadapter nachgezogen,
eindeutige Mitglieder-/Elternzuordnung und Trainer-/TL-Abgleich aktiviert.
17 Runtime-Dateien gezielt zusammengefuehrt, Allowlist und Cache gemeinsam;
bestehende Provider-/ERP-Konfiguration erhalten. Frische DEV-Kopie mit45 nativen
Checks und358 unveraenderten Tabellen; echter App-Benutzerbootstrap und DE/EN-
HTTPS-Rueckweg bestanden. Keine Mitgliedsdatenauffrischung oder echten Mails.
[Gemeinsamer Vertrag und Belege](CLUBUNIO-IDENTITY-RETURN-20261209.md).

## Weitere PROD-Rechnungszuordnungen abgeschlossen (09.12.2026)

65 Kategorien,38 Saisonzuordnungen und7 Beitragsmarkierungen auf101 Rechnungen
ergaenzt. Nur bereits bestaetigte lokale Originalmetadaten mit exakten Quellhashes;
keine Preis-, Zahlstatus- oder Saldoaenderung. Alle19 vorherigen Betragskorrekturen
erhalten. Frische PROD-Kopien, Delta-Erhaltung, Wiederholung0Writes,285 native
Checks je Release und369 Fachfingerprints bestanden. Aktive Mitglieder- und
Registrierungs-Migrationslisten0offen.13 uneindeutige Altbelege und8 externe
Faelle getrennt dokumentiert; Bexio lieferte eine HTML-Wartungsseite statt JSON.
[Abnahme und genaue Restliste](CLUBUNIO-INVOICE-PENDING-20261209.md).

## PROD-Rechnungen: 20 Betraege und307 Kalenderbeitraege nachgeprueft (08.12.2026)

19 eindeutige Preis-/Rabattabweichungen aus Bexio-Originalpositionen korrigiert;
ein Storno war bereits richtig und wird korrekt verglichen. Alle307 Passivbeitraege
als Kalenderjahre bestaetigt, keine kuenstliche Fussballsaison-Zuordnung.
Frische PROD-Kopien, Delta-Erhaltung, atomarer finanzieller Konfliktschutz und
Wiederholung0Writes bestanden;285 native Releasechecks und366 Fachfingerprints.
PROD angewandt, zwei Original-PDFs HTTP200, Importfreigabe aktiv, kein Live-Delta.
[Abnahme und verbleibende Altperiode](CLUBUNIO-INVOICE-FOLLOWUP-20261208.md).

## PROD-Rechnungen: Bereinigung und Audit-Fix abgeschlossen (08.12.2026)

Auf PROD9'602 Kategorien, 2'379 Saisons und 416 Bexio-Verknuepfungen ergaenzt;
3'353 Dokumentstatus gesetzt und die Zahlungs-/Dashboardanzeige abgeglichen.
Beide betroffenen Original-PDFs wieder HTTP200. Betragsabweichungen und unklare
Perioden bleiben erhalten. Frische Kopien, Delta-Erhaltung, Wiederholung0Writes,
285 native Releasechecks und365 Fachdatenerhaltungsfingerprints bestanden.
Der freigegebene enge Audit-Fix ist aktiv. [Abnahme und Grenzen](CLUBUNIO-INVOICE-RECONCILIATION-20261208.md).

## SV-Sissach-Migrationsabschluss (08.12.2026)

DEV47 offene Empfaengerfaelle auf self, danach0 offen;20 vorhandene native
Altplaene korrekt erkannt. Zehn weitere Altplaene bleiben ohne Zuordnung.
Exakte Pi-Runtime auf frischer DEV-DB-Kopie am VPS geprueft,358 Tabellen nach
Rollback identisch, HMAC-gebundener Apply am Pi und HTTPS200 erfolgreich.
Stage/PROD separat auf deren eigenen Kopien geprueft und ausgerollt.
[Gemeinsamer Beleg und Grenzen](CLUBUNIO-MIGRATION-COMPLETION-20261208.md).

## Spesen teilen auf DEV, Stage und PROD (08.12.2026)

Teilen-Wizard für E-Mail-Inhalte, PDF und Bilder sowie vereinsweite eindeutige
Schiedsrichter-/Dresswäschepositionen pro SFV-Spiel implementiert und auf allen
drei Backend-Instanzen ausgerollt. Vorhandene zentrale OpenAI-Verbindung
angeschlossen; vollständige Backendprüfung und native Kopieprüfungen grün.
[Vertrag, Tests, Migration und Releasegrenzen](CLUBUNIO-EXPENSE-SHARING-20261207.md).
App-Integration auf dem aktuellen Branch erhält den ergänzten Geräteschutz;
Neubuild und signierte iOS-Geräteabnahme bleiben separat am Mac.
PROD-Storekatalog unverändert.

## Zentrale Buchhaltung auf DEV abgenommen (07.12.2026)

Bestehende Bexio-/ERPNext-Verbindungen werden als kanonische Referenzen verwaltet;
Zugangsdaten bleiben in ihrer bisherigen verschlüsselten Quelle. DEV: 24 native
Prüfungen und deutsche/englische Verwaltungsansichten mit HTTP 200 bestanden,
ohne externe Provideraufrufe oder finanzielle Schreibvorgänge der Abnahme.
Stage und PROD wurden separat auf dem VPS geprüft und ausgeliefert; deren
Erfolg bezeichnet keine PROD-Instanz auf dem Pi.
[Gemeinsamer Vertrag und Releasebeleg](CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md).

## Separater Marketing-Relaunch auf dem VPS (07.12.2026)

Die öffentliche DE/EN-Webseite wurde über das PROD-Release-Gate auf der
eigenständigen RunCloud-Webapp `unio` verdichtet und veröffentlicht. Fünf
HTML/CSS/JS-Dateien,273 native Kopieprüfungen und öffentliche HTTP-Abnahme grün.
ERPNext-Anfragen, CAPTCHA, Versand und Datenschutzseiten erhalten. Bestehende
DEV-/Stage-/PROD-Anwendungsinstanzen gehören nicht zu diesem Upload.
[Details](CLUBUNIO-WEBSITE-RELAUNCH-20261207.md).

## Zahlungsanbieter-Sandbox auf DEV und Stage (07.12.2026)

Stripe, SumUp und Worldline Saferpay: zentrale mandantengebundene Konfiguration,
dauerhafte Webhooks, App-Rücksprung und Provider-Abgleich. Echte Sandbox-E2E auf
DEV bestanden; DEV und Stage jeweils 50 native und 7 öffentliche HTTP-Prüfungen
grün. Vollständige isolierte Backend-Prüfung: 2797 Tests/154276 Assertions;
mobile Prüfung: 1460 Tests, Analyse und Sprachen grün. Stage: 80 Dateien,
6 additive Migrationen/8 Tabellen, Worker aktiv; alle bestehenden Mandanten
für Onlinezahlungen weiterhin aus, keine DEV-Zugangsdaten oder Daten übernommen.
Payrexx zurückgestellt. GitHub-Testalarm als synthetische Fixture geklärt;
QA-Signaturwert jetzt pro Lauf zufällig. Geräte-E2E des letzten App-Artefakts
bleibt offen. [Vertrag und Releasebeleg](CLUBUNIO-PAYMENT-SANDBOX-20261207.md).

## Kompakte Integrationsverwaltung (07.12.2026, DEV)

Vier Zahlungszuordnungen als kurze aufklappbare Zeilen; Zahlungsanbieter und
Buchhaltung getrennt. Formulare, Testwerkzeuge und bestehende Sandbox-Konfiguration
werden erst beim Bearbeiten sichtbar. Fehler oeffnen passende Bereiche, Sandbox-
und Simulationseingaben bleiben getrennt; Passwortfelder werden nie vorbefuellt.
14 UI-Tests/743 Assertions, DE/EN und27 native lesende Renderchecks erfolgreich.
Kombinierte UI-/Saferpay-Regression21Tests/929Assertions: spezifische Formular-,
CSRF-, Szenario- und Disclosurepruefung ersetzt den alten Kartenklassen-Check.
Tastaturfokus innerhalb der aufklappbaren Zeilen gezeichnet, damit der Rahmen
durch die abgerundete Begrenzung nicht abgeschnitten wird.
Sieben Runtime-Dateien, CSS200 mit passendem Hash; Konfiguration, Routen und
bestehende Sandbox-Transporte unveraendert. Keine Daten-/Zahlungsaktionen.
Browser-Sichtpruefung wegen Debugger-/Eingabegeometriefehler offen. Eigenstaendige
CLI-Sandboxfixture liegt ausserhalb des UI-Deltas; ihr Vor-/Nachhash ist beobachtet.
Isolierter Gesamtlauf vor Push und exakte GitHub-Commitpruefung bleiben verbindlich.
[Abnahme und Runtime-Pins](evidence/payment-routing-dev-20261207/compact-ui.json).

## Sichtbarer Integrationseinstieg beim Verein (07.12.2026)

DEV-Vereinsansicht: Integrationen als direkter Reiter nach Allgemein und als
Schnellzugriff in der Uebersicht. Der bisherige einzelne Link oberhalb der Reiter
war kein Menueintrag. Vorhandene Plattformrechte und DEV-Funktionsfreigabe bleiben
Voraussetzung; keine Zahlungs-, Datenbank- oder Konfigurationsaenderung.
26 gezielte Tests/249 Assertions, Sprachpruefung und12 native DE/EN-Renderchecks
inklusive React-Protokoll bestanden. Zwei Runtime-Dateien, Quellabweichungen vor
Auslieferung geprueft; native Layout-Ergaenzung erhalten. Die vollstaendige
isolierte Regression vor Push und GitHub-Pruefung bleiben verbindlich.
[Beleg](evidence/payment-routing-dev-20261207/navigation.json).

Nachpruefung: gemeinsamer Formularhelfer initialisiert auch React-Seitenwechsel;
Aus/Standard leert und deaktiviert die bisherige Verbindung. Acht Frontendtests
inklusive React-Lifecycle und Submit, reproduzierbarer Owner-Build und3092 DE/EN-
Schluessel erfolgreich. Zwei JS-Assets auf DEV, erneut12 native Renderchecks und
HTTP200 mit Manifesthash; Konfiguration und Routencache per Hash unveraendert.
Unabhaengiges Review ohne offene Befunde; keine Daten-/Zahlungsaktionen. Der
Frontendtest und der Helper-Pfad sind in Owner-CI eingebunden.
[Formularabnahme](evidence/payment-routing-dev-20261207/navigation-spa.json).

## Zahlungsrouting je Verwendungszweck auf DEV (07.12.2026)

Zentrale DE/EN-Regeln fuer Standard, Mitgliederbeitraege, allgemeine Rechnungen
und Sponsorenlauf: aus/eigene Verbindung/ausdruecklich geerbter Standard.
Resolver prueft Faehigkeiten, Revision und konkrete Kontenbindung. Die App-
Rechnungssimulation prueft Fachquelle und Zahlbetrag frisch; bestehende Versuche
wechseln den Anbieter nicht. Zwei additive Tabellen, Altledger weiter nur
SELECT/INSERT. Sponsorenlauf-Onlineablauf und echte Anbietertransporte bleiben offen.
69 gezielte Tests/515 Assertions; native DEV-Abnahme120 mit SQL-Rollback,
verschluesselt restaurierter Sicherung355 Tabellen und DDL-Rollbackprobe.
17 Runtime-Dateien; Demo nur FC Horizon19490: Mitglieder aus, allgemeine
Rechnungen Stripe3, Sponsorenlauf Payrexx22, Standard aus. Wiederholung0Aenderungen.
HTTP DE/EN/JavaScript200, unangemeldeter Zahlungs-POST401. Keine echten Zahlungen,
Buchhaltungsaktionen oder Nachrichten. Stage/PROD unveraendert.
Vollstaendiger isolierter Gesamtlauf und GitHub-Status sind vor/nach Push verbindlich.
[Architektur und Grenzen](CLUBUNIO-INTEGRATION-PLATFORM-PLAN.md), [Releasebeleg](evidence/payment-routing-dev-20261207/release.json).

## Saisonweite SFV-Teamautomatik ausgerollt (07.12.2026)

Drei Fachdateien und nativer CLI-Pruefer auf DEV, Stage und PROD. Je20 native
Rollbackchecks; PROD zusaetzlich frische Kopie und verpflichtender Release-Gate
mit273 Erhaltungschecks, Wiederholung0Writes und unveraendertem Schema192.
Regulaerer stummer Planungsdienst:28 Teams,27 neue Termine, Wiederholung0Neue.
Die beiden Februarspiele sind je einmal enthalten. Keine Konfigurations-/Opt-in-
Aenderung, kein Live-Deltaimport; neuer App-Build fuer den SFV-Status bleibt noetig.
[Vertrag, Belege und Rueckweg](CLUBUNIO-SFV-SEASON-AUTOMATION-20261207.md).


## Bexio: echter Stage-Test und PROD-Freigabe (07.12.2026)

Eigene Stage-Verbindung und echter Testtransfer mit Empfaenger-, Positions-,
Steuer-, Rundungs- und Betragsabgleich DE/EN erfolgreich: lokale Rechnung13602
zu Bexio20, kein zweiter POST. PROD nur fuer SV Sissach12 und die fest gebundene
Bexio-Firma freigegeben; bestaetigte Einzelanlage als Entwurf, keine Ausgabe,
Nachricht oder Zahlung. Deutsch, BLKB und30 Tage wie bestaetigt gesetzt.
2674 Offline-Tests/151890 Assertions, Stage54 und PROD55 native Rollbackchecks,
fuenf echte lesende Firmen-/Verbindungschecks, je22 Versandsperrchecks und
PROD-Gate273 Erhaltungschecks mit Wiederholung0Writes erfolgreich. Schema192
unveraendert; drei gezielte Parameterwerte, keine Fachdatenpromotion.
[Abnahme, Firmenbindung und Rueckweg](CLUBUNIO-AGENT-BEXIO-PRODUCTION-20261207.md).


## Zahlungskonten und dauerhafter Ereigniseingang (07.12.2026)

Drei neue Tabellen verbinden Anbieter-Konten, Zahlungsvorgaenge und verschluesselte
Ereignishinweise. Stripe/Payrexx mit Lease-Fencing, Dublettenschutz, begrenzten
Wiederholungen und auditiertem Replay. App-Rechnungsversuche werden bei konfiguriertem
Konto atomar zugeordnet; deaktivierte Konten sperren Button und POST.
123 gezielte Tests/1085 Assertions; nach nativer Rechtekorrektur 28/265 erneut geprueft.
21 Runtime-Dateien und drei additive Tabellen auf DEV, 55 native Rollbackchecks.
Keine echten Zahlungen oder Anbieter-HTTP-Aufrufe. Gesamtlauf und exakte GitHub-
Commitpruefung bleiben vor/nach jeder Synchronisation verbindlich.
[Umfang, Abnahme und Transportgrenzen](CLUBUNIO-PAYMENT-EVENTS-DEV-20261207.md).

## Worldline Saferpay nach Dokumentationsabgleich (06.12.2026)

ReturnUrl-Objekt korrigiert, kurze Anbieterreferenzen und kontextgebundene IDs.
Sieben synthetische Initialize-/Assert-/Capture-Ablaufe zentral in DE/EN;
71 gezielte Tests/718 Assertions und 39 native DEV-Rollbackchecks erfolgreich.
11 Runtime-Dateien ohne DDL ausgeliefert. Nur FC Horizon DEMO19490: Saferpay12
bereit; App-Auswahl bleibt Stripe. Keine echten Zahlungen oder Rechnungsbuchungen.
Stage/PROD unveraendert. Der komplette isolierte Gesamtlauf bleibt vor jedem Push
verbindlich; der GitHub-Status ist fuer die jeweils gepushte Commit-ID zu pruefen.
[Dokumentationsabgleich, Abnahme und offene Anbieterpruefungen](CLUBUNIO-SAFERPAY-DEV-20261206.md).

## RaiseNow Initialisierung und Offline OAuth (06.12.2026)

11 begrenzte Runtime-Dateien auf DEV ohne DDL nachgefuehrt. Zentraler Simulator
mit synthetischem CHF-10-Ablauf und verschluesseltem Token-Cache; kein Netzwerk,
keine echte Zahlung oder Rechnungsbuchung. 61 gezielte Tests/402 Assertions und
28 native Rollbackchecks erfolgreich. Nur FC Horizon DEMO19490: RaiseNow8 bereit,
Stripe3 fuer App unveraendert. Neue Labels DE/EN, keine App-/PROD-Aenderung.
[Umfang, Sicherung und Abnahme](CLUBUNIO-RAISENOW-INITIALIZATION-DEV-20261206.md).

## Integrationsframework auf DEV (06.12.2026)

36 Runtime-Dateien und zwei additive Migrationen auf DEV; zentrale Verbindungen
pro Mandant und dauerhafte Simulationsversuche. Verschluesselter Restore mit
350 Tabellen, DDL-Rollbackprobe und 14 native Checks erfolgreich. Nur FC Horizon
DEMO19490 fuer Stripe-Simulation eingerichtet; kein echter Zahlungstransport.
RaiseNow-Hub-Eingaenge samt Signatur und separater Fassade nachgefuehrt,
20 abschliessende native Rollbackchecks bestanden. Bexio-/ERPNext-Bestand erhalten,
Stage/PROD unveraendert. App-Quellstand benoetigt
neuen Build. Configcache-Freischaltung faellt bei Neuaufbau auf aus zurueck.
[Umfang, Tests, Sicherung und Rueckweg](CLUBUNIO-INTEGRATION-PLATFORM-DEV-20261206.md).

## Mobiler MFA-Uebergang ohne zweites Passwort (05.12.2026)

Die Web-Korrektur03.12. liess mobile Pairings noch aus. Auch diese Fortsetzung
nutzt jetzt den gerade verifizierten ersten Faktor; initialer App-Einstieg,
MFA, Frische, Identitaets- und Geraetebindung bleiben erhalten.
[Ursache, Abnahme und Auslieferungsstand](CLUBUNIO-MOBILE-MFA-STEPUP-20261205.md).

## Realm-Praezisierung und App-Zugang (05.12.2026)

Direkte Keycloak-Selbstregistrierung ist gemaess Betreiberkorrektur wieder aus;
Passkeys, E-Mail-Bestaetigung und Passwortreset bleiben an. Das gilt wegen des
gemeinsamen Realms auch fuer DEV. Der App-Registrierungsadapter wird fuer Stage
und PROD aktiviert; keine DEV-App-Konfigurationspromotion. Je33 native Kopiechecks,
PROD-Gate273 Checks und echte DE/EN-Einstiege erfolgreich. Passwortreset bereits
vorhanden, App-Biometrie persoenlicher Geraete-Opt-in. Versand bleibt gesperrt.
[Abnahme und Betrieb](CLUBUNIO-APP-REGISTRATION-CORRECTION-20261205.md).

## Gemeinsame Keycloak-Kontoerstellung und Passkeys (05.12.2026)

Historischer Zwischenschritt: direkte Kontoerstellung danach wieder aus,
Passkeys und E-Mail-Bestaetigung erhalten; massgeblich ist die obige Praezisierung.

Drei explizit freigegebene Realm-Schalter einschliesslich DEV aktiviert, keine
Pi-/Stage-/PROD-App-Datei oder private App-Konfiguration ersetzt.17 native
Identitaetschecks,273 PROD-Erhaltungschecks und DE/EN-Einstiege erfolgreich.
MFA/Passkey-User-Verification und vorhandene Rechte erhalten; Versand gesperrt.
Native App-Biometrie bereits vorhanden, je Geraet ueber Profil; kein neuer Build.
[Gate, Sicherungen, Abnahme und Rueckweg](CLUBUNIO-IDENTITY-REGISTRATION-PASSKEYS-20261205.md).

## Owner-ERPNext fuer DEV und Stage (04.12.2026)

Beide ClubUnio-Instanzen verwenden jetzt das Owner-Kunden-/Supportinterface mit
`https://erp-dev.clubunio.com` auf diesem Pi. Getrennte Support-API-Konten und
Namespaces, keine Finanzberechtigungen. DEV-/Stage-Timer aktiv, je 15 native
Checks und vier echte API-Lesepruefungen. ERPNext-Kopientest auf isolierter
RAM-Datenbank bestanden, vorhandene Geschaeftsdaten erhalten. PROD unveraendert.
[Migration, Sicherungen und Betrieb](CLUBUNIO-OWNER-ERPNEXT-PI-20261204.md).

## Versandstopp und PROD-Rechnungspruefung (04.12.2026)

DEV/Stage/PROD je22 Read-only-Checks der zentralen Mail-/Push-/Einladungssperre
bestanden, HTTPS200. Freigabe weiterhin false, fruehestens10.12.2026 und nur
manuell nach gepruefter Outbox. Bestehende native Konfiguration erhalten.
Rechnungspruefung/Transferledger zusaetzlich auf PROD:55 native Checks,
Migration192,273 Gate-Erhaltungschecks und Wiederholung0Writes; keine reale
Nachricht oder externe Rechnungsuebertragung. [Versand](CLUBUNIO-MESSAGE-DELIVERY-20261204.md),
[PROD-Auslieferung und gepruefter Wiederanlauf](CLUBUNIO-AGENT-BILLING-PROD-20261204.md).

Direkte Apple-Wallet-/Meta-Transporte ebenfalls gesperrt; PROD-Unterkontakt-
pruefung nachgezogen. Android0.1.0(29) intern verfuegbar, DEV/Stage-Katalog29.
Kein oeffentlicher App-Release oder PROD-Updatebanner.
[Android-Abnahme und Testzugang](https://github.com/davide-peixoto/clubunio_mobile/blob/main/docs/REGRESSION-ANDROID29-20261204.md).

## Bexio-Rechnungsagent DEV/Stage (04.12.2026)

15 gezielte Dateien pro Instanz, neue Transfer-Ledgertabelle mit minimalen Rechten,
verschluesseltem Schema-Backup und DDL-Rollbackprobe. Je54 native Checks DE/EN,
vollstaendiger Fixture-Rollback, HTTP200. Bestehende Konfiguration erhalten, keine
PROD-Promotion. DEV-Testfirma live lesend bestaetigt; Stage-OAuth fehlt.
[Belege, Grenzen und Migration](CLUBUNIO-AGENT-BEXIO-20261204.md).

## ERPNext Owner-Support (04.12.2026)

Owner-ERPNext-Kundencockpit und Issue-Anbindung ersetzen den aktiven Zammad-Pfad.
PROD-Release auf PostgreSQL-/ERPNext-Kopien und ueber den verbindlichen
SVS-Vertrag geprueft und aktiv:272 Erhaltungschecks, API4Checks und HTTPS200.
DEV/Stage noch nicht ausgerollt; eigene stabile
Namespaces und private API-Konfiguration erforderlich. Umsetzung und Abnahme:
[ERPNext Owner-Support](CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md).

## Anmeldungsprozess ohne Versand auf allen Instanzen (04.12.2026)

DEV auf Pi mit bestehender VPS-DB:69 Bestandsantraege migriert,55 historische
Aufnahmen abgeschlossen,24 native App-Benutzer-Checks erfolgreich. Stage162/112,
PROD96/73 mit37/24 Checks; alle Healths200. Zwei additive Migrationen,
Prozess aktiv, Einladungs- und Anmeldungs-Mailversand explizit aus, keine neuen
Konten. Originale Daten und Rechte erhalten, kontrollierte Adresse nur vorbereitet.
PROD-Gate269 Erhaltungschecks, Wiederholung0Writes und Vertrag190 aktiviert.
[Abnahme, Vorabkorrekturen, Rueckweg und Versandgrenzen](CLUBUNIO-REGISTRATION-PROCESS-PROMOTION-20261204.md).

## Rechnungsagent auf DEV/Stage (04.12.2026)

Bestehender Assistent um Saison-/Beitragspruefung, bestaetigte Entwurfserstellung
und begrenzte Bexio-Pruefung erweitert. Zehn Dateien pro Instanz gezielt mit
erhaltenen nativen Varianten/ACLs bereitgestellt; je40 native Checks DE/EN mit
vollstaendigem Rollback, persistente Testdaten0 und Versand0. Health jeweils200,
Konfiguration erhalten; PROD-Dateien bei Stage-Installation unveraendert.
Keine DDL, keine echten Provideraufrufe oder produktiven Rechnungen.
[Migration, Grenzen und Rueckweg](CLUBUNIO-AGENT-BILLING-20261204.md).

## PROD: Delta-Schutz fuer lokale Daten und Vertreter (04.12.2026)

Privaten VPS-Importer und Releasewrapper geprueft aktualisiert; kein App-Code,
keine ENV-/Konfigurationspromotion.348 interne native Erhaltungspruefungen,
268 Releasechecks und95 Integrationstabellen auf frischen Kopien erfolgreich.
128 Fachtests/1034 Assertions,16 Wrappertests, DE/EN gruen. Live-Baseline/Ledger
und zehn native Bereiche unveraendert, Frozen-Hashes exakt, Importfreigabe aktiv,
HTTPS200. Kein Live-Delta; bestehender12-Stunden-Aufruf unveraendert.
[Release und Migrationsplan](CLUBUNIO-DELTA-PRESERVATION-20261204.md).

## PROD: Vertreter im Mitgliederdossier oeffnen (04.12.2026)

Eine Callbackzeile in RepresentativesRelationManager korrigiert, native
Dateivarianten und POSIX-ACLs erhalten.64 Tests/408 Assertions, DE/EN3079 Keys,
je13 native Kopie-/Live-Checks READ ONLY, PROD-Gate268 Erhaltungschecks und
HTTPS200 erfolgreich. Keine DDL/DML oder Konfigurations-/Rechteaenderung;
DEV/Stage nicht ausgeliefert.
[Releasebeleg und Rueckweg](CLUBUNIO-REPRESENTATIVE-TAB-20261204.md).

## SV Sissach Vereins-KI auf allen Instanzen freigegeben (04.12.2026)

DEV/Stage/PROD verifiziert und aktiviert, Datenschutz bestaetigt; auf expliziten
Benutzerwunsch identisches PROD-Projekt und gleicher Key, je USD30 Monatsbudget.
Echte Verbindungen HTTP200 samt Bildmodell; keine kostenpflichtigen Testbilder.
PROD-Gate268 Erhaltungschecks, Wiederholung0Writes, Schema/Runtime unveraendert.
[Abnahme, Ausnahme und Rueckweg](CLUBUNIO-SVS-AI-ACTIVATION-20261203.md).

## Mitgliederdubletten auf PROD zusammengefuehrt (04.12.2026)

3909 auf4816 und4771 auf4794:13 Rechnungen, fuenf Bexio-Verknuepfungen und alle
gefundenen Abhaengigkeiten erhalten; Altzeilen entfernt. Alte Import-/Bexio-
Identitaeten bleiben am Ziel erhalten.36 Tests/618 Assertions, je15 native
Pruefungen, PROD-Gate268 Erhaltungschecks und Delta-Wiederholung0Writes gruen.
Schema188 unveraendert, HTTPS200; DEV/Stage unveraendert.
[Merge, Historie und Rueckweg](CLUBUNIO-MEMBER-MERGE-20261203.md).

## Rechnung an Mitglied selbst auf allen Instanzen (03.12.2026)

Altersunabhaengige Auswahl und Standard fuer leere Formulare auf DEV/Stage/PROD.
Je25 native Checks, PROD-Kopie/Datenerhaltung und Wiederholung0Writes erfolgreich.
Android27 signiert/validiert, kein Store-Upload; iOS-Neubuild am Mac offen.
[Release und Abnahme](CLUBUNIO-BILLING-SELF-20261203.md).

## Bestaetigte Verbandszuordnungen auf PROD (03.12.2026)

16 direkt bestaetigte Dossiers um53 Felder korrigiert/ergaenzt; erneuter
Abgleich0Writes. PROD-Gate268 Checks, separate Daten-/Deltawiederholung0Writes,
346 andere Tabellen erhalten, verschluesselte Sicherung und HTTPS200.
Zwei bestaetigte Dubletten-Merges am04.12.2026 abgeschlossen;
vier unbekannte Quellzuordnungen offen. DEV/Stage und Original-XLS unveraendert.
[Umfang, Kopieabnahme und Merge-Pendenzen](CLUBUNIO-ASSOCIATION-REVIEWED-20261203.md).

## KI-Menuebilder im Clubhaus (03.12.2026)

Manuelle Bilderstellung mit privater Vorschau, Uebernehmen/Verwerfen und
Veroeffentlichung ueber den Menue-Snapshot. Vereins-KI samt Budget/Freigabe
erforderlich; keine automatische Generierung oder Wiederholung. DEV/Stage/PROD
installiert, PROD-Gate268 Erhaltungschecks und0 Wiederholwrites.
Lokal61 Tests/373 Assertions, DE/EN3079 Keys;
je26 native Rollbackchecks ohne kostenpflichtige Provideraufrufe. Keine DDL,
Demo-Inhalte nur DEV/Stage. [Bedienung und Releasebeleg](CLUBUNIO-CLUBHOUSE-MENU-IMAGES-20261203.md).

## Vollstaendige AHV in berechtigten Dossiers (03.12.2026)

DEV/Stage/PROD: eigene und berechtigt zugeordnete Dossiers zeigen die volle AHV
im Web und in der vorhandenen App. Eltern-/Teamrechte werden frisch geprueft;
fremde Dossiers und Kontaktlisten geben keine AHV aus. Speicherung verschluesselt.
Je25 native Pruefungen, vier lokale Tests/elf Assertions, DE/EN3079 Schluessel,
PROD-Gate268 Erhaltungschecks und HTTPS200. Kein Schema-/Live-Datenimport;
Pruef-XLS und manuelle Zuordnungsfaelle unveraendert.
[Zugriff, Abnahme und Rueckweg](CLUBUNIO-MEMBER-AHV-20261203.md).

## Clubhaus Signage auf Stage/PROD nachgezogen (03.12.2026)

DEV unveraendert mit3 Demokarten/20 Artikeln; Stage zusaetzlich20 Demoartikel,
PROD nur Funktion ohne Demo-Inhalte/-Foto. Je15 native Fachchecks und HTTPS200;
PROD-Release-Gate mit268 Erhaltungschecks, frischer Kopie und0 Wiederholwrites.
Keine DDL oder Betriebsumstellung. [Release und Migrationsplan](CLUBUNIO-CLUBHOUSE-SIGNAGE-PROMOTION-20261203.md).

## Provider-Nachabnahme erfolgreich (03.12.2026)

Vier echte Providerchecks erfolgreich:42 Azure- und31 native DEV-Assertions.
Keine neue Rechnung/Versand/Zahlung, keine Runtime-Promotion. Chrome-Datenschutz
DE/EN sichtbar; interaktive DEV-Abnahme wartet auf Login/MFA.
[Nachweis und Grenzen](CLUBUNIO-PROVIDER-BROWSER-ACCEPTANCE-20261203.md).

## Passwort vor MFA nur einmal (03.12.2026)

Web-Rollen-Step-up verwendet die bestehende Fuenf-Minuten-Frische statt
max_age=0; Konto-/Subjectbindung und MFA bleiben zwingend. Fehler mit echtem
DEV-Provider reproduziert, korrigierter MFA-Abschluss signiert geprueft.
DEV/Stage/PROD je22 native Checks; PROD-Gate268 Erhaltungschecks bestanden.
[Abnahme, Release und Rueckweg](CLUBUNIO-MFA-STEPUP-20261203.md).

## PROD: bestaetigte Ba-Absagen geben datierte Belegung frei (03.12.2026)

Fuenf neue Ausnahmen fuer01./08./15.12. Kunstrasen und24./31.12. Halle;
zehn Auditzeilen, keine Wochenplan-/Mannschaftstermin-/Altlinkaenderung.
346 andere Tabellen auf Kopie erhalten, Wiederholung0Writes und automatische
Ba-Planung ohne Neuerzeugung.68 Tests/716 Assertions, DE/EN3079 Schluessel,
PROD-Gate268 Erhaltungschecks und native Liveprojektion/HTTPS200 erfolgreich.
Nur PROD-Datenkorrektur, kein Code-/Schema-/ACL-/Provider-/Nachrichtenrollout.
[Abnahme, Sicherung und Rueckweg](CLUBUNIO-BA-TRAINING-CANCELLATIONS-20261203.md).

## Clubhaus Signage auf DEV (03.12.2026)

18 SHA-gepruefte Runtime-Dateien gezielt installiert, keine DDL/Konfiguration.
15 native Rollbackchecks, DE/EN-Komponentenrender je20 Artikel/4 DEMO-Sponsoren,
24 statische Browserlayouts; CSS/JS/bisherige Signage HTTPS200.
Karten21/22/23 und Tagesangebot fuer interne Vorschau vorbereitet, weiterhin
Entwuerfe; neuer oeffentlicher Clubhaus-Schalter aus (HTTPS404).
Dateirueckweg `/root/clubhouse-signage-dev-1796329330508704347`.
Stage/PROD unveraendert. [Release und Migrationsplan](CLUBUNIO-CLUBHOUSE-SIGNAGE-20261203.md).

## Aufnahme und Kontodatenschutz auf DEV/Stage/PROD (03.12.2026)

DEV186, Stage187, PROD188 Migrationen; je53 native Rollbackchecks erfolgreich.
PROD-Gate268 Datenerhaltungschecks, Kopiedelta konfliktfrei/Wiederholung0Writes;
kein Live-Import, Health und DE/EN-Datenschutzseiten200. Chrome-Endabnahme wegen
DNS-Fehler separat offen. Android26 lokal signiert/validiert; Geraeteabnahme offen. Keine automatische
Altantragsuebernahme oder Storeveroeffentlichung. [Releasebeleg](CLUBUNIO-ADMISSION-PRIVACY-RELEASE-20261203.md).

## Clubhaus-Demokarten SV Sissach (03.12.2026)

Nur DEV/Mandant4: Karten21/22/23 mit 20 Demoartikeln als Entwurf ohne Kanaele
angelegt. Bestandskarte6 erhalten; Wiederholung0Writes an Menuekarten.
Keine DDL, Konfiguration oder Veroeffentlichung; Stage/PROD unveraendert.
[Daten und Rueckweg](CLUBUNIO-CLUBHOUSE-DEMO-20261203.md).

## Eindeutige Verbandsdaten auf PROD uebernommen (03.12.2026)

Nach ausdruecklicher Freigabe81 Dossiers um216 Angaben korrigiert/ergaenzt,
darunter zehn Geburtsdaten,78 PersonIDs und eine fehlende eigene E-Mail.
Bestehende E-Mails, Namen, Adressen und Nominierungen erhalten. Kopieabnahme
mit Datenwiederholung0Writes und erhaltenen Korrekturen nach Delta-Merge.
PROD-Gate257 Erhaltungschecks gruen, Schema/Runtime unveraendert, HTTPS200;
DEV/Stage unveraendert.22 Quellfaelle und gezielte Kennnummernausnahmen offen.
[Freigabe, Abnahme und Rueckweg](CLUBUNIO-ASSOCIATION-AUTHORISED-20261203.md).

## Gesamtcheck bereinigt und in CI abgesichert (03.12.2026)

Alle126 zuvor fehlgeschlagenen Tests bereinigt. Vollstaendige Suite auf Windows
und Linux:je2299 bestanden,0Fehler;1295 Opt-in-Checks weiterhin uebersprungen.
Gesamte Regression jetzt automatisch in CI, separater Plattform-/PostgreSQL-Lauf
ebenfalls gruen. DEV/Stage/PROD mit je17 nativen Rollbackchecks, PROD-Gate mit257
Erhaltungschecks bestanden; keine Datenmigration, alle Healthchecks200.
[Ursachen, Abnahme, CI und Rueckweg](CLUBUNIO-SUITE-FIXES-20261203.md).

## Mitgliederdossier nach Speichern aktuell (03.12.2026)

Nach erfolgreicher Bearbeitung werden die bestehende Seiteninstanz und geladene
Beziehungen erneuert: Stammdaten, Titel, Kontaktlinks und Status-/Typbezeichnungen
zeigen sofort den gespeicherten Stand. DEV/Stage/PROD mit je17 nativen
Rollbackchecks,71 Tests/437 Assertions und DE/EN geprueft. PROD-Gate mit257
Erhaltungspruefungen,0 Importaenderungen, Schema unveraendert; HTTPS200.
[Ursache, Abnahme und Rueckweg](CLUBUNIO-MEMBER-VIEW-REFRESH-20261203.md).

## Rechnung an Mitglied nach Geburtsdatum-Korrektur (03.12.2026)

Empfaengerauswahl beruecksichtigt jetzt das aktuelle Geburtsdatum und die Firma
im Bearbeitungsentwurf. Volljaehrige koennen sofort Mitglied selbst waehlen;
vorhandene Nominierungen bleiben explizit. DEV/Stage/PROD mit je18 nativen
Rollbackpruefungen,69 Tests/419 Assertions und DE/EN geprueft. PROD durch
Release-Gate mit257 Erhaltungschecks,0 Importaenderungen und unveraendertem
Schema ausgeliefert. [Ursache, Abnahme und Rueckweg](CLUBUNIO-MEMBER-BILLING-DRAFT-20261203.md).

## Websiteanfragen im ERPNext-CRM (03.12.2026)

Formularanfragen werden verschluesselt zwischengespeichert und automatisch als
Lead/Anfragenotiz uebernommen. Dedupe, Wiederholungen und DE/EN geprueft;
vorhandene Leadangaben/Status erhalten. Private Bridge ohne ERP-Webzugangsdaten.
[Abnahme, Sicherung und Rueckweg](CLUBUNIO-WEBSITE-CRM-20261203.md).

## Gefuehrte Aufnahme (03.12.2026)

Additive Aufnahme-/Beitragsmigration auf der DEV-Datenbank am VPS nach echter
Restore- und Rollbackprobe; geschuetzter Dateidelta am Pi und native Fachabnahme.
Bestehende Fachdaten, ENV, Composer und Providerfreigaben erhalten.
Basis inzwischen separat auf Stage/PROD ausgeliefert. Die fortgesetzte DEV-
Verwaltungsabnahme im integrierten Browser prueft Aufnahme, U18-Vertretungsnachweis,
Lizenz,50%-Entscheid und Warteliste. Neue deckende Dialoge, schnellerer Formularaufbau
und sofortige Tab-Zaehler nur DEV,74 Tests und26 native Checks gruen.
Altdatenuebernahme nur mit Rollback geprobt; restliche Rollen-/Geraeteabnahme offen.
Eigenes TL-Demokonto nur auf DEV bereit, MFA nicht ausgenommen. Acht native
Rechtechecks gruen; Erstlogin mit MFA-Einrichtung noch durchzufuehren.
[Ablauf, Sicherung und Pilotfreigabe](CLUBUNIO-ADMISSIONS-20261203.md).

## ERP-Anmeldung mit ClubUnio beschriftet (03.12.2026)

Button DE/EN: «Anmelden mit ClubUnio» / «Login with ClubUnio».
Nur Anzeigename angepasst; Provider-ID, Callback, MFA und Zugangsdaten erhalten.
[Abnahme und Release](CLUBUNIO-ERPNEXT-KEYCLOAK-20261203.md#anzeigename-clubunio-03122026).

## ERPNext: Schweizer Paket produktiv (03.12.2026)

Swiss Accounting Software0.0.6 nach nativer Kopieabnahme und PROD-Gate installiert.
Manuelle CH-QR-Werkzeuge mit109 DE/EN-Texten; Zahlungsautomatisierung hart gesperrt.
36 Regressionstests, QR-PDFs DE/EN, HTTP403-Sperre und Restore von805 Tabellen
erfolgreich. Vorhandene Gesellschaft und Fachdaten erhalten; ERP-Mail/Scheduler pausiert.
[Release, Abnahme und Rueckweg](CLUBUNIO-ERPNEXT-SWISS-20261203.md).

## ERPNext mit Keycloak und persoenlichem Administrator (03.12.2026)

Nativer Keycloak-Login und `info@clubunio.com` als System-/Vertriebsadministrator
mit44 Verwaltungsrollen aktiviert. Eigener OIDC-Client, exakter HTTPS-Callback,
Plattform-MFA-ACR und gesperrtes Social-Signup. Kopie-/HTTP-Pruefungen und
PROD-Gate257 Erhaltungspruefungen erfolgreich; Sicherung mit797 Tabellen restauriert.
Firmenassistent offen, keine Website-/SMTP-Umschaltung.
[Einrichtung, Abnahme und Rueckweg](CLUBUNIO-ERPNEXT-KEYCLOAK-20261203.md).

## ERPNext-Produktivsoftware bereitgestellt (03.12.2026)

Eigener ERPNext16.62.0/Frappe16.62.1-Stack auf `erp.clubunio.com`, separate
MariaDB11.8.10 und Redis8.6.8; RunCloud-MariaDB11.4.13 unveraendert. HTTPS,
Administratorlogin, leere CRM-APIs und797 Tabellen per Restore geprueft.
PROD-Gate257 Erhaltungspruefungen, Wiederholung0Writes; ClubUnio unveraendert.
Firmenassistent bleibt offen; SMTP/Scheduler pausiert und Website nicht umgestellt.
[Release, offene Einrichtung und Rueckweg](CLUBUNIO-ERPNEXT-PRODUCTION-20261203.md).

## PROD: Altbelege als Ansichtsarchiv (03.12.2026)

6'360 migrierte Rechnungen aus abgeschlossenen Saisons ohne Bexio-Verknuepfung
aus Standardlisten/-uebersichten ausgeblendet. Backend-/Portalfilter und
bestehende App-Historie blenden sie wieder ein; Rechte und Originale erhalten.
Code-only, keine Schema-/Baselineaenderung.58 Tests/851 Assertions, DE/EN und
frische native PROD-Kopie erfolgreich; DEV/Stage nicht ausgerollt.
PROD-Gate257 Erhaltungspruefungen, Wiederholung0 Writes. Zwischenzeitlichen500
durch verlorene Datei-ACLs mit separatem Gate behoben; App-Benutzer-Bootstrap,
HTTPS200 und echter Browserfilter3'375/9'735/3'375 erfolgreich geprueft.
[Regel, Betriebsnachweis und Rueckweg](CLUBUNIO-LEGACY-INVOICE-ARCHIVE-20261203.md).

## Hilfebibliothek auf Stage/PROD (03.12.2026)

34 App-/60 Web-Anleitungen jeweils DE/EN mit 56 neuen/geänderten Schrittbildern
gezielt auf Stage und PROD ausgeliefert. Je 766 native und 69 HTTPS-Prüfungen
erfolgreich. PROD über verbindliches Release-Gate: Schema/Runtime unverändert,
257 Erhaltungsprüfungen und Wiederholung 0 Writes; keine Live-Datenpromotion.
DEV auf dem Pi unverändert. Kein neuer App-Build für die Inhaltsaktualisierung.
[Release, Nachweise und Rückweg](CLUBUNIO-HELP-LIBRARY-RELEASE-20261203.md).

## Mobile Login Stage/PROD:404 korrigieren (02.12.2026)

Einladungsschalter und bestehende mobile Anmeldung entkoppelt; nativen Pairing-
Browserstart unter Erhalt der nativen Sicherheitsanpassungen korrigiert.
39 Tests/224 Assertions und beide frischen Kopien gruen. Stage/PROD gezielt
ausgeliefert; HTTPS-Einstieg200/302 bis Keycloak, Health jeweils200. PROD-Gate
mit257 Erhaltungspruefungen erfolgreich, keine Live-Deltauebernahme. Echte
iPhone-Abnahme noch vom Benutzer zu bestaetigen; kein App-Neubau erforderlich.
[Details und Grenzen](CLUBUNIO-MOBILE-LOGIN-REPAIR-20261202.md).

## SV Sissach: PROD-Startpaket abgeschlossen (02.12.2026)

Nur PROD: SMTP verschluesselt/Versand aus, Custom Domain und Signage-Alias
inaktiv vorbereitet, Kiona/Alban als Vereinsadmins verknuepft.28 Mannschaften,
374 neue Termine/14 geschuetzte bestehende; Aussenplaetze konfliktfrei,
Hallen unveraendert. Zwei gezielte Timer fuer SFV und stille Terminplanung
aktiv und erfolgreich ausgefuehrt.26 Tests/134 Assertions, native Kopie,
Release-Gate und verschluesselte Abschlusssicherung erfolgreich.
[Nachweise, offene Schritte und Rueckweg](CLUBUNIO-SVS-PROD-STARTUP-20261202.md).

## Bexio-Historie auf PROD (02.12.2026)

2'937 Rechnungen ergaenzt,424 Prueffaelle, vorhandene Rechnungen/Positionen
erhalten. Eigene PROD-OAuth-Verbindung zur Firma Sportverein Sissach;
nur GET, keine Sendungen/Zahlungen oder regelmaessigen Bexio-Jobs.
33 Tests/608 Assertions, Kopie/Wiederholung und Release-Gate erfolgreich.
[Nachweise und Rueckweg](CLUBUNIO-BEXIO-HISTORY-PROD-20261202.md).

## Store-Review und ClubUnio-Markenpraesenz vorbereitet (02.12.2026)

Nur Stage-Demodaten angelegt: Mandant184, sechs synthetische Mitglieder, ein
Team/vier Trainings, zwei noch deaktivierte Reviewkonten und eigene Managed-
Ablage. Native Isolation/read-only gruen; Keycloak-Provisionierung und echte
Geraetelogins offen. Mobile-Branding/Storeentwuerfe lokal vorbereitet, keine
PROD-/Storeaenderungen oder neue Updatekatalogfreigabe.
[Umfang, private Ablage und Abnahme](CLUBUNIO-STORE-REVIEW-PREPARATION-20261202.md).

## PROD-Supportzugriff korrigiert (02.12.2026)

Nur PROD: Web-/Filament-Middleware des vorhandenen Owner-Supports eingebunden.
Kopie3 Tests/22 Assertions, lokal16 Tests/466 Assertions, Release-Gate257
Erhaltungspruefungen und echte Bexio-Seite im Browser erfolgreich. Keine DDL,
Rollen- oder Providerfreigabe durch diese Korrektur; OAuth inzwischen abgeschlossen.
[Belege und Rueckweg](CLUBUNIO-OWNER-PROD-WIRING-20261202.md).

## Freigabezentrale: Kontextlisten ausgeliefert (02.12.2026)

Sieben gezielte Dateien auf DEV/Stage/PROD, bestehende native Sprachwerte und
Konfiguration erhalten. DEV8 Spesen in DE/EN nativ gerendert und mit Vorschau
abgeglichen, alle Queuepruefungen READ ONLY.22 lokale Tests/241 Assertions und
PROD-Desktop/Mobile gruen; keine echte Freigabe oder Datenmigration durchgefuehrt.
[Nachweise, Altbeleg-Hinweis und Rueckweg](CLUBUNIO-APPROVAL-CONTEXT-20261202.md).

## Verbandsdaten ergaenzt und SFV-Dossier angebunden (02.12.2026)

PROD489 Dossiers um1301 fehlende Werte ergaenzt:488 PersonIDs,159 Passnummern,
121 J&S-Nummern,216 verschluesselte AHV und weitere fehlende Angaben.
Keine Bestandswerte oder Adressen ersetzt. DEV/Stage nur Schema/Code und
synthetische QA;0 weitere automatische Schreibkandidaten.102 Verbandsfaelle
zur manuellen Pruefung,42 bisherige Vertreter-Pendenzen unveraendert.
SFV-Clubdaten/Fotoproxy implementiert;7 SFV-Einstellungen aus PHPMaker-PROD
verschluesselt uebernommen. Bestehende SFV-API200, neue Clubrouten404;
SFV-Staging lehnt bestehende Zugangsdaten mit401 ab. Providerfreigabe offen. [Details, Sicherungen und Rueckweg](CLUBUNIO-ASSOCIATION-SYNC-20261202.md).

## Zwei bestaetigte Organisationen zugeordnet (02.12.2026)

PROD: Firma ClubUnio-ID4452 und Verband Mitgliedsnummer918 (ClubUnio-ID3333)
als Organisation erfasst und Rechnung an Mitglied gesetzt. Urspruengliche
Namen/Kontakte erhalten,42 Mitglieder-Migrationsfaelle verbleiben.
[Identitaetspruefung, Sicherung und Rueckweg](CLUBUNIO-CONFIRMED-ORGANISATIONS-20261202.md).

## Restfaelle geprueft und weitere Zuordnungen erledigt (02.12.2026)

PROD3 weitere Mitglieder ueber vollstaendigen Elternkontakt trotz unvollstaendiger
zweiter Elternangabe zugeordnet; Originale erhalten. Verbleibenden Anmeldungs-
Migrationsfall ebenfalls erledigt. Jetzt44 Mitgliederfaelle und0 Anmeldungs-
Reviews:32 ohne Geburtsdatum,12 Minderjaehrige ohne nutzbaren Elternkontakt.
129 Tests/791 Assertions und je48 native Rollbackchecks; DEV/Stage/PROD
gesichert nachgezogen. [Analyse, Details und Rueckweg](CLUBUNIO-REMAINING-REVIEWS-20261202.md).

## Anmeldungsreferenzen aus Originalkatalogen restauriert (02.12.2026)

DEV69 migrierte Anmeldungen geprueft: bereits gueltig, keine DB-Aenderung.
Stage-Refresh81 und PROD95 verschluesselte Payloads nach Vorschau und echter
Backup-Restoreprobe gezielt korrigiert. Alle vier eingebetteten Lookupreferenzen
wieder gueltig, sonstige Daten/Status/Rechte erhalten. Import-Automation nicht
umgestellt; Kandidat fuer gesondert freizugebenden Import-Nachlauf vorbereitet.
[Quelle, Tests, Sicherungen und verbleibende Freigabe](CLUBUNIO-REGISTRATION-LOOKUP-RECOVERY-20261202.md).

## Anmeldungen: Bearbeiten und Laenderauswahl (02.12.2026)

Vier gepinnte UI-/Sprachdateien auf DEV installiert; native DE/EN-Formulare,
Speichern/Audit/Revision und Rechte in19 Rollbackchecks geprueft. Stage/PROD
ebenfalls installiert und im Browser getestet. DEV-Browser derzeit wegen
DNS_PROBE_FINISHED_NXDOMAIN nicht abgenommen. Keine Env-/Rechte-/DB-Aenderung.
[Nachweis, Alt-ID-Nacharbeit und Rueckweg](CLUBUNIO-REGISTRATION-FORM-20261202.md).

## Sponsorstatus oder Mitgliederart ebenfalls Eigenempfaenger (02.12.2026)

DEV/Stage/PROD je39 weitere offene Sponsorfaelle auf Rechnung an Mitglied
gesetzt. PROD86→47 offene Mitgliederfaelle;1 Anmeldung separat unveraendert.
Status- und Artkatalog sauber getrennt, Verstorben nicht als Sponsor erkannt.
121 Tests/705 Assertions, je44 native Rollbackchecks und frische Restorepruefung.
[Regel, Zaehler und Rueckweg](CLUBUNIO-SPONSOR-REVIEW-RULES-20261202.md).

## Lieferanten und Eltern-Fallback nachgezogen (02.12.2026)

Status oder Mitgliederart Lieferant wie Firma behandeln; bisherige Mutter-/
Vaterdaten fuer Mitglieder und Anmeldungen nutzen: alte Rechnungsauswahl,
sonst Vater, dann Mutter. DEV/Stage/PROD gesichert und nachgezogen. PROD3 weitere
Lieferanten,8 Mitgliederfaelle und21 Anmeldungen zugeordnet;86 Mitgliederfaelle
und1 Anmeldung verbleiben. Keine manuelle Wahl ueberschrieben, keine Logins.
[Regeln, Tests, Zaehler und Rueckweg](CLUBUNIO-PARENT-RECIPIENT-RULES-20261202.md).

## Offene Bestandsfaelle nach freigegebenen Regeln reduziert (02.12.2026)

Firmen und belegbar Volljaehrige in offenen Mitgliederfaellen gezielt auf
Rechnung an Mitglied gesetzt; Inaktive aus der offenen Nacharbeit genommen.
PROD1036→97 offene Mitgliederfaelle;22 Anmeldungen separat unveraendert.
Keine Daten ergaenzt oder manuellen Zuordnungen ueberschrieben. DEV/Stage/PROD
gesichert, angewandt und geprueft;117 Tests/684 Assertions, je25 native Checks.
[Regeln, Bestandszahlen, Sicherungen und Rueckweg](CLUBUNIO-BILLING-REVIEW-RULES-20261202.md).

## Migrationsfaelle zur manuellen Bearbeitung (02.12.2026)

Arbeitsliste fuer Mitglieder und Anmeldungen auf DEV/Stage/PROD bereitgestellt:
Pruefgruende, Suche, Bearbeitungsstand und direkte bestehende Bearbeitungswege.
Manuelle Korrekturen erhalten, kein erneuter Backfill.115 Tests/665 Assertions
und je16 native Rollbackchecks gruen. Bestehende Browserabnahme vom Benutzer
bestaetigt; neue Liste technisch geprueft.
[Bedienung, Berechtigungen, Sicherungen und Grenzen](CLUBUNIO-MIGRATION-REVIEW-LIST-20261202.md).

## Dossierreiter umgebrochen (02.12.2026)

Drei-Dateien-Layoutdelta auf DEV installiert, Ausgangs-/Zielhashes und PHP-Lint
geprueft. Dossierbereiche bleiben ohne horizontalen Scrollbalken erreichbar;
Desktop/1280/Mobile390 im angemeldeten Browser bestaetigt. Neun Tests/207
Assertions und DE/EN-Pruefung gruen. Keine Daten-/Rechte-/Configcacheaenderung,
kein Poolneustart. Nachfolgend auch Stage/PROD nach Freigabe ergaenzt und
im Browser geprueft; native Profilfoto-Erweiterungen und Konfigurationen erhalten.
[Sicherung, Migration und Rueckweg](CLUBUNIO-DOSSIER-TABS-20261202.md).

## Keycloak-Verknuepfungsseiten ausgeliefert (02.12.2026)

DEV zuerst, danach Stage/PROD: kontrastreiche Meldungen, Glass-Buttons und
mobile Verknuepfungsseiten. DE/EN-Vorschau und echte Fehlerseiten geprueft.
Keine Authentifizierungslogik oder Migration geaendert.
[Abnahme und Rueckweg](CLUBUNIO-KEYCLOAK-FEEDBACK-20261202.md).

## DEV-/Stage-/PROD-SSO aktiv (02.12.2026)

13 Auth-/Sitzungsdateien je Instanz zusammengefuehrt und installiert,
dauerhaftes SSO-Flag/Cache gezielt gesetzt. Eine Stunde Inaktivitaet,
interaktionsgesteuerte Erneuerung; Hintergrundpolls halten nicht offen.
Gemeinsamer Keycloak-Flow fuer sieben Clients; Plattform bleibt MFA-pflichtig.
Je 34 native Rollbackchecks und separater echter Provider-SSO-/Refresh-/Logouttest
gruen. Keine DDL, sonstige Env-/Cachewerte und Composer-Lock erhalten.
[Abnahme, bestehende Zehnstundengrenze und Rueckweg](CLUBUNIO-WEB-SSO-20261201.md).

## Stage-/PROD-Nachzug und Mitgliederanmeldungen (02.12.2026)

DEV-Abschluss geprueft; Stage17 und PROD21 Migrationen sowie die offenen
Backendpakete installiert und nativ geprueft. Mitglieder/Anmeldungen auf
gesetzliche Vertretung vorbereitet, eindeutige Faelle migriert; fachliche
Reviewfaelle bleiben offen. Formulare DE/EN angepasst, keine neuen Loginrechte.
[Bestandszahlen, Pruefungen, Sicherungen und verbleibende Abnahmen](CLUBUNIO-PENDING-PROMOTION-20261202.md).
Fruehere DEV-only-/PROD-unveraendert-Abschnitte sind historische Staende.

## App-Trainingswiederherstellung auf DEV (02.12.2026)

Einzeltermin-Restore mit Revision, Update-/Restore-Rechten und Platzkonflikt-
pruefung auf DEV aktiv; Pushwarnung nutzt aktuelle Anbindung. 41 native
Controllerchecks plus 24 Regressionchecks mit Rollback, 77 PHP- und 41 Fluttertests
gruen. Android-SVS-Testkandidat2.0.0+3 lokal; Geraete-/Browserabnahme pendent.
Stage/PROD unveraendert. [Vertrag, Migration und Rueckweg](CLUBUNIO-MOBILE-TRAINING-RESTORE.md).

## Gemeinsame Materialverwaltung ausgeliefert (01.12.2026)

37 gezielt integrierte Dateien auf DEV; verschluesselte Sicherung, echter Restore
und DDL-Rollback vor der Auslieferung erfolgreich. Abschliessend 101 native Checks mit echtem
Quittungs-PDF und DE/EN-Seitenrender bestanden; synthetische Daten vollstaendig
zurueckgerollt, keine externen Aufrufe. Derselbe Fachstand auf Stage separat
geprueft, PROD unveraendert.

Historische Nachweise gestagt: ein SV-Sissach-Prueffall, keine Anfangsmengen;
vier Testmandanten ohne Chief ausgelassen. Fachlicher Abgleich bleibt offen.
Begrenzte angemeldete DEV-Sichtpruefung: Materialseite, neue Reiter, Dressliste
und Erfassungsdialog mit Aufdrucken ohne Speichern geprueft. Sport-Menuezuordnung
mit engem Zwei-Dateien-Nachlauf ausgeliefert und nativ geprueft. Keine vollstaendige Browser-/
Rollenfreigabe; physische App-/iOS-Abnahme weiterhin offen. Desktop/390-Pixel-
Sichtpruefung und Formularkorrektur auch auf Stage bestaetigt; kein echter Empfang.
[Materialverwaltung: Migration, Auslieferungsnachweise und Rueckweg](CLUBUNIO-MATERIAL-INVENTORY.md).

## DEV-Browserabnahme: Materialdialog korrigiert, Gesamtpruefung offen (01.12.2026)

Angemeldetes Dashboard und Material-Erfassungsdialog geprueft. Verschachtelte
Formulare im Auswahlwertdialog behoben, Zuruecksetzen klar benannt und DE/EN-
Leertext korrigiert; vier Dateien auf DEV, Konfiguration unveraendert.
Drei gezielte Tests/64 Assertions und native DE/EN-Renders gruen. Wiederholte
Chrome-Steuerungszeitlimits verhindern die vollstaendige Clubhaus-/Beitrags-/
Owner-Abnahme; keine Gesamtfreigabe. Stage/PROD unveraendert.
[Pruefumfang, Belege und Rueckweg](CLUBUNIO-DEV-BROWSER-ACCEPTANCE-20261201.md).


## Trainingsabsage gibt Platzslot frei (01.12.2026)

Fuenf Laufzeitdateien aus `0c3cc71c` mit nativen PostgreSQL-Varianten
zusammengefuehrt, dazu ein CLI-QA-Werkzeug auf bestehendem DEV-Release
`20261128-clubunio-bexio-members-v1`. Keine DDL oder Bestandskorrektur.
Erweiterte Kandidatenpruefung ausserhalb der Webwartung: 71 Checks; danach
24 Checks ueber installierte Klassen mit echtem synthetischem Trainer und
vollstaendigem Rollback. FPM geprueft/graceful geladen, HTTP200/302/401.
Sechs Quelldigests und unveraenderte Env-/Configcache-/Composer-Lock-Bytes
bestaetigt; parallele MFA-Konfiguration erhalten. Sicherung und Receipt unter
`/root/team-training-cancellations-dev-20261201-1796159305817039301`.
Stage/PROD unveraendert. Physische Push-/Browserabnahme separat offen.
[Migration, praktischer Rueckweg und Performance-Abnahme](CLUBUNIO-TEAM-TRAINING-CANCELLATIONS.md).

Performance-Folgepaket `cdfda049` ebenfalls auf DEV: vier Services plus QA,
native Originale/Receipt unter
`/root/training-cancellation-performance-dev-20261201-1796161442146796929`.
88 Kandidatenchecks ausserhalb der Webwartung, anschliessend 24 Runtimechecks;
alle synthetischen Daten zurueckgerollt, keine externen Aufrufe. Keycloak-
Trainerabsage 13,506 auf 5,542 Sekunden/253 auf 108 SQL-Abfragen im identischen
synthetischen Vergleich; installierter ungebundener Trainer 4,999 Sekunden/98
Abfragen. Keine garantierte HTTP-Latenz oder abgeschlossene Geraeteabnahme.
Frische Rechte, Audit und Inbox-/Push-Intents erhalten. Fuenf SHA256-Digests,
unveraenderte Env-/Configcache-/Lockbytes, FPM und HTTP200/302/401 bestaetigt.
Kein offener Wartungsmodus, keine DDL, keine breiten Cache-/Workerumstellungen.
Stage/PROD unveraendert.

Trainings-Abnahmenachlauf: nur private CLI-Pruefwerkzeuge auf /var/tmp,
kein weiteres Runtime-Deployment oder Cache-/Rechtewechsel. 23 Controllerchecks
auf nativer DEV-Datenbank mit vollstaendigem Rollback; kein Providerkontakt.
Browser nach fremder regulaer beendeter DEV-Wartung wieder an der Anmeldung.
Eigener Pushempfaenger noch ohne Bindung; kein Versandversuch. App-Restore
und veraltete Warnungsquelle als konkrete offene Funktionen dokumentiert.
[Pruefgrenzen und Fortsetzung](CLUBUNIO-TRAINING-ACCEPTANCE-20261201.md).

## Rollen-MFA auf DEV aktiv (01.12.2026)

Plattform-DEV-Client mit obligatorischem OTP-Flow/ACR geprueft, danach neun
Auth-Dateien installiert und exakt ein Env-/Configcache-Flag aktiviert.
29 native Rollbackchecks, 55 lokale Regressionstests und beide Healthchecks
gruen. Andere Envbytes, Configwerte und Composer-Lock erhalten; verschluesselte
Sicherungen unter `/root/role-mfa-app-20261201-v2`. Keine Migration,
Stage/PROD unveraendert. Ersten Rueckweg praktisch getestet.
[Abnahmebelege und Rueckweg](CLUBUNIO-ROLE-MFA-APP-DEV-20261201.md).

## Technische DEV-Pendenzen abgeschlossen / Grenzen (01.12.2026)

Beitragsentscheidungen:17 gezielt zusammengefuehrte Quellen auf bestehendem
Releasepfad, Journalmigration050010 auf clubunio_dev nach verschluesselter
Vollsicherung/322-Tabellen-Restore und DDL-Rollbackprobe. 21 native Checks gruen;
Remoteanpassungen aus, Env/Configcache/Composer-Lock erhalten.
Clubhaus-Events-Verzeichnis2700 auf2750 korrigiert; Runtimecheck laedt Eventklasse.
Echter Clubhaus-/Automatik-Mehrprozesstest in isolierter QA-DB ohne Vereinsdaten,
je ein Gewinner/422 und beobachteter PostgreSQL-Lock. Material-504 mit zwei
Quellen behoben:423 Teams/fuenf Abfragen, native DE/EN-Page unter drei Sekunden.
83 Owner-/Render-/Importchecks erneut gruen; Pi ohne fehlgeschlagene Dienste.
Browserendabnahmen durch zeitweiliges Chrome-NXDOMAIN/erneuten Login begrenzt.
MFA-Nachtrag: beide DEV-Clientflows nach Freigabe auf separaten Stufenflow
umgestellt; reale Passwort-/OTP-/ACR-Tests erfolgreich. Im anschliessenden
App-Paket Rollenpolicy auf DEV aktiviert und neun Auth-Dateien abgenommen.
[Providerabnahme und Rueckweg](CLUBUNIO-ROLE-MFA-DEV-20261201.md).
Keine Stage-/PROD-Aenderung.
[Nachweise, Sicherungen und Rueckwege](CLUBUNIO-DEV-CLOSURE-20261201.md).

## Vereinsmodule: mobile Designkorrektur (01.12.2026)

Zwei Dateien auf bestehendem DEV-Release aktualisiert: Konfliktkarten unter
768 Pixeln einspaltig, Stylesheet-Cacheparameter erhöht. Ausgangs-/Folgehashes
geprüft, Sicherung `/root/module-design-20261201`. Env/Configcache/Composer-Lock
bytegleich, Blade kompiliert, FPM geladen, `/up` erfolgreich. Angemeldeter
Browser bestätigt 358-Pixel-Karten bei 390 Pixeln ohne horizontalen Überlauf.
[Prüfumfang und Rückweg](CLUBUNIO-MODULE-DESIGN-REVIEW-20261201.md).

## Clubhaus: gemeinsame Reitermaske (01.12.2026)

Backoffice/Portal auf ClubhouseHub umgestellt, Anfragen als gemeinsamer Reiter
statt eigenem Modulabsprung. Alte Links bleiben als Redirects erhalten. Rechte
der Teilkomponenten unveraendert; nur ausgewaehlte Teilmaske wird montiert.
14 gezielte DEV-Dateien, nativen Provider nur um eine Registrierungszeile
ergaenzt. Backup/Hashbelege `/root/clubhouse-hub-20261201/`; DE/EN-Rendergate und
Worker-Installationscheck gruen. Env/Configcache unveraendert, Viewcache und
DEV-FPM gezielt erneuert. Stage/PROD unveraendert. Angemeldete Browserabnahme
noch offen wegen paralleler Browserbelegung/Timeout.
[Bedienung, Migration und Rueckweg](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md).

## Clubhaus-Anfragen: aktuelles Webdesign (01.12.2026)

Neun gezielte Webdateien auf dem bestehenden Release aktualisiert: native
Filament-Formulare, Slideovers, Such-/Filterleiste, Status-Badges und responsiver
Kalender. Quellhashes gegen native Basis geprueft, Sicherung/Belege unter
`/root/clubhouse-ui-20261201/`. Native DE/EN-Renderpruefung, Viewcache erneuert,
DEV-FPM graceful geladen, Env/Configcache unveraendert. Keine DDL/Rechte oder
Stage-/PROD-Aenderung. Desktop/Mobile angemeldet geprueft, zusaetzliche
Ressourcen-Sichtpruefung nach abgelaufener Anmeldung noch offen.
[Umfang, Tests und Rueckweg](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md).

## Clubhaus-Anfragen: Komponentenregistrierung (01.12.2026)

HTTP500 durch fehlenden Livewire-Alias behoben. Eine gezielte Registrierungszeile
in der aktiven nativen AppServiceProvider.php und erweiterter Installationscheck;
kein pauschales Ueberschreiben abweichender Provider. Vollstaendige Page in DE/EN
nativ gerendert, synthetische Daten zurueckgerollt. Env/Configcache erhalten,
DEV-FPM graceful neu geladen. Keine DDL/Rechte oder Stage-/PROD-Aenderung.
Backup/Hashbelege `/root/clubhouse-alias-20261201/` auf dem Pi.
[Ursache, Regressionstest und Rueckweg](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md).

## Keycloak-Einladungen sieben Tage (01.12.2026)

Admin-Aktionslinks im Realm clubunio auf sieben Tage gesetzt; angeforderten
Aktivierungslink erneut versendet. DEV-Gateway auf 604800 Sekunden angepasst,
vier Tests bestanden; keine Datenmigration.
[Selbst erneut senden, Prüfung und Rückweg](CLUBUNIO-KEYCLOAK.md).

## Support-Timeout auf DEV (01.12.2026)

Support-Rechte pro GET gebuendelt, Materialnavigation mit fruehem Abbruch.
Nativer DEV-Kernel: 2,724s statt 44,214s; Dashboard und Mitglieder im
angemeldeten Chrome bestaetigt. Keine DDL oder neue Rechte.
[Ursache, Tests und Rueckweg](CLUBUNIO-SUPPORT-TIMEOUT-20261201.md).

## Plattform-Folgepaket: Monitoring, React, relationale Importe (01.12.2026)

56 native Quellen, zwei additive Migrationen/acht Tabellen. CI: 130 Tests/1068
Assertions und 83 native Rollback-/Renderpruefungen erfolgreich. Ein begrenzter
React-Navigationsnachtrag aktualisiert zwei Dateien. Linux- und unabhaengiger
VPS-Sammler alle 60 Sekunden sowie taegliche Retention aktiv; kein globaler
Scheduler. FPM-Status nur 127.0.0.1:8094, oeffentlich404. Festen lesenden
Binding-Proof-Prefix im vorhandenen Nginx freigegeben; alle anderen Dotpaths
gesperrt. Elf neue DEV-Env-Keys; bisherige Bytes/Configwerte und native Auth
unveraendert. Reale DNS/TLS/Instanzpruefung fuer dev-clubunio.svsissach.ch erfolgreich,
keine DNS-Mutation. Microsoft365 manuell gefuehrt, SMTP/OpenAI unconfigured.
Live-Chrome-Abnahme durch DNS_PROBE_FINISHED_NXDOMAIN blockiert; lokale React-
Abnahme und Serverproben separat erfolgreich. Stage/PROD unveraendert.
[Konfiguration, Sicherungen und Rueckweg](CLUBUNIO-PLATFORM-COMPLETION.md).

## Owner-Plattform: neues ClubUnio-Design (01.12.2026)

32 gezielte Runtime-Dateien plus sechs gepruefte UI-Verfeinerungen auf DEV.
Vereinskarten, gemeinsame Seitenleiste und getrennte Arbeitsbereiche; Dialoge
fuer Support und Anlage. Angemeldete Chrome-Abnahme Desktop/390 × 844 erfolgreich,
je zwoelf native DE/EN-Renderpruefungen nach beiden Auslieferungen. GitHub-CI
79 Tests/625 Assertions ohne Skip erfolgreich. Keine DDL,
Env-/Konfigurations-/Routencache-/Authentifizierungsaenderung. Stage/PROD unveraendert.
[Bedienung, Sicherung und Rueckweg](CLUBUNIO-PLATFORM-REDESIGN.md).

## Clubhaus: Dokumentimporte und Reservationen (01.12.2026)

DEV zuerst, danach Stage: 65/66 gezielte Quellen plus gepruefte Nachkorrekturen
und Worker-Pruefdatei, bestehende native Sicherheits-/Schema-/Azure-Varianten
erhalten. Drei additive Owner-Migrationen in clubunio_dev bzw. clubunio_stage;
keine Benutzerrechte oder oeffentlichen Freigaben geaendert. DEV fehlender
DocumentSafety-Adapter nachgezogen, echter ClamAV-Readiness-Test auf beiden gruen.
Bestehenden DEV-Pushworker neu geladen; Stage-Pushzustellung bleibt ausgeschaltet.
Nur neue Clubhaus-Jobs ueber eigene dev/stage Timer, kein globaler Scheduler aktiviert.
Keine .env-/Konfigurationscache-/TLS-/Tunnel- oder PROD-Aenderung.
[Abnahme, Sicherungen, Installationsvertrag und Grenzen](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md).

## Owner-Plattform auf DEV (01.12.2026)

Owner-Cockpit, Support ohne festen Timer, Einrichtung/Import, Subscriptions,
Vereins-SMTP und Betriebsnachweise auf DEV aktiviert.83 gezielt zusammengefuehrte
Dateien auf unveraendertem Releasepfad20261128-clubunio-bexio-members-v1;
fuenf Migrationen in clubunio_dev,85 Actorzuordnungen und41 gezielte Audit-FKs.
Verschluesselte Vollsicherung mit305 wiederhergestellten Tabellen und DDL-Probe,
danach86 native Runtime-/Renderpruefungen, alle Testdaten zurueckgerollt.
Env-/Konfigurationscache-/Rechtepins und native OIDC-Policy erhalten. FPM,
Pushdienst und Clubhaus-Timer aktiv. Stage/PROD unveraendert. Kein Datenrefresh,
keine echten Providerauftraege oder Zahlungen. Angemeldete Browserabnahme mit dem Plattform-Redesign abgeschlossen.
[Release, Sicherungen und Rueckweg](CLUBUNIO-OWNER-DEV-20261201.md).

## Mobile Supportdiagnose (30.11.2026)

DEV, Stage und PROD mit fuenf gezielten Quelldateien erweitert; bestehende native
Schema-/Betriebsvarianten, Rechte, Env und Caches erhalten. Synthetische Tickets
mit verschluesseltem Anhang geprueft und zurueckgerollt. Keine Provideraufrufe.
PROD nach ausdruecklicher Rueckfrage ebenfalls aktiviert und geprueft. [Abnahme](CLUBUNIO-SUPPORT-DIAGNOSTICS-UPDATES.md).

## Vorstand-Kennzeichnung - 30.11.2026

DEV zuerst mit eigener verschluesselter DB-Sicherung und vorhandener nativer
Pi-Quelle nachgezogen; danach Stage/PROD separat. Keine Env-/Rechte-/Tunnel-
Aenderung und keine Mitglieder neu zugeordnet. Je SVS-Mandant 40 Katalogflags,
31 Vorstand/neun andere. Je 17 native Pruefungen bestanden, synthetische Daten
zurueckgerollt; neue Spalte/Filter in Vereinsfunktionen und Boolean in API/Swagger.
[Quellen, Migration, Sicherungen und Rueckweg](CLUBUNIO-CLUB-FUNCTION-BOARD.md).

## Rechnungsempfaenger und Vertretungen auf DEV (30.11.2026)

36 gepruefte Laufzeitdateien plus zwei additive Rollen-Konstanten in der
abweichenden DEV-Berechtigungsdienst-Variante. Keine bestehenden Methoden,
Benutzerrechte oder MFA-Dateien ersetzt. Releasepfad unveraendert,
Route-/Viewcache erneuert und PHP-FPM nach Quell-/Konfigurationswechsel geladen.
Owner-DDL 020070 nach verschluesselter, offline vollstaendig gepruefter Sicherung;
1369 von 2440 Mitgliedern eindeutig migriert, 1071 urspruengliche Review-Ledger;
separates Verify ohne erneute Anlage oder weitere Datenwrites. DEV-Folgekorrektur
nach neuer verschluesselter Vollsicherung: Status Verstorben ends_membership=true,
32 gepruefte Firmen auf self mit erhoehter Revision und Objekt-Audit. Alle alten
Ledger und Personendaten erhalten. Noch 219 offene aktuelle Prueffaelle.
Fuenf Laufzeitdateien gezielt installiert, Cache/Flags/MFA unveraendert;
32 native Identitaeten, zwei Snapshots und Legacy-Sperre read-only geprueft.
Rechnungsimport lief unabhaengig weiter; kein neuer Kontakt-/Versandjob erzeugt.
Representatives dauerhaft nur fuer Mandant4 aktiviert; andere Flags unveraendert.
DE/EN-Formular per HTTPS geprueft, angemeldete Chrome-Abnahme wegen DNS offen.
Stage/PROD unveraendert. Sicherungen, Pins, Reviewgruende und Abnahmegrenzen:
[Rechnungsempfaenger](CLUBUNIO-REPRESENTATIVE-BILLING.md).

## Vereinsausbau auf DEV (30.11.2026)

Aktiver Releasepfad bleibt `20261128-clubunio-bexio-members-v1`.
159 gepruefte Laufzeitdateien gezielt unter kurzer Wartung aktualisiert,
Route-/View-/Konfigurationscache erneuert, PHP-FPM neu geladen und ausschliesslich
DEV-Mobile-Pushworker neu gestartet. Sechs additive Owner-Migrationen in
`clubunio_dev`, keine Bestandsdaten aufgefrischt oder Mannschaften aktiviert.
Automatik/Chatgruppen/Veranstaltungsregeln/Material nur fuer DEV-Mandant4
freigegeben; alle Team-Opt-ins aus. Vertreter und neue MFA-Policy bleiben aus,
sechs Auth-Dateien und vier abweichende Vertreteradapter nicht uebernommen.
Elf eigene nichtgeheime Featureflags dauerhaft hinterlegt, alle anderen
Umgebungsbytes und instanzspezifischen Sicherheitsvarianten erhalten.

Verschluesselte DB-Sicherung mit gepruefter Entschluesselung und Dumpverzeichnis:
VPS `/root/clubunio-releases/club-requirements-db-20261130`.
Datei-/Konfigurationsrueckweg und versiegelte Belege: Pi
`/root/clubunio-releases/club-requirements-20261130/`.
HTTPS-Health200, Login302, geschuetzte Mobile-API401; Scheduler registriert.
Keine echten Testsendungen/Termine, keine Aenderung an Stage/PROD.
Angemeldete Chrome-Pruefung wegen DEV-DNS-Aufloesung offen, native App braucht
neuen Build. [Abnahme, Hashbelege und Rueckweg](CLUBUNIO-CLUB-REQUIREMENTS-20261130.md).

## Bexio-Ausbau auf DEV (29.11.2026)

Aktiv: `20261128-clubunio-bexio-members-v1`, vorher alignment-v1.
41 Laufzeitdateien nach Hashabgleich, beide Migrationen mit minimalen Runtime-
Rechten, zwoelf zurueckgerollte PostgreSQL-Fachpruefungen, HTTPS und Scheduler
geprueft. Kontakt-/Importworker fuer die bestaetigte Bexio-Sandbox aktiv.
Bestehende Sandbox-Rechnungen mit Zuordnungskonflikten bleiben in Pruefung;
keine blinde Uebernahme. Stage/PROD unveraendert, kein Datenrefresh.
[Owner-DDL, Testfreigabe und Rueckweg](CLUBUNIO-BEXIO-MEMBER-INVOICES.md).

## Gemeinsamer Releaseabgleich (26.11.2026)

DEV aktiv: 20261126-clubunio-alignment-v1. Gemeinsame React-, Dashboard-,
Assistenten- und Navigationsdateien auch auf Stage/PROD geprueft. Instanzbezogene
Sicherheitskonfiguration nicht angleichen. Kein blindes Server-Checkout von main.
[Abnahme, Branch-Verfahren und Rueckweg](CLUBUNIO-ALIGNMENT-20261126.md).

## Sicherheitsrelease Stage/PROD und VPS (25.11.2026)

MFA, zentraler Sitzungswiderruf, Malwareprüfung und getrennte Runtime-/DB-Rechte sind aktiv und geprüft. Verschlüsselte Sicherungen wurden wiederhergestellt und extern manuell kopiert. Automatisches Hetzner-Backup und geplante VPS-Wartung bleiben offen; keine pauschale Go-live-Freigabe. DEV-App unverändert.
[Abnahme, Migration, Rückweg und offene Punkte](CLUBUNIO-SECURITY-RELEASE-20261125.md).


## Keycloak: freigegebener Stand auf Stage/PROD (25.11.2026)

CSS-v10/JS-v8 aus DEV übernommen: Ecken bleiben während der Eingabe sichtbar
und verschwinden erst nach Kontakt beim Absenden. Zehn DE/EN-Anmeldeseiten,
elf Serverhashes und Browseransichten geprüft. Keine Datenmigration.
[Abnahme, Sicherung und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Glasecken während der Eingabe sichtbar (25.11.2026)

Öffnung von der Mitte nach außen; Ecken bleiben bis zum Absenden sichtbar.
Nur beim Absenden Kontakt und Ausblendung. CSS-v10/JS-v8 auf DEV geprüft,
keine Datenmigration; Stage/PROD unverändert.
[Prüfung und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Keycloak-Geometrie und Bewegung (25.11.2026)

Nur DEV-Theme-Dateien auf dem VPS aktualisiert: CSS-v9/JS-v8.
Kein Pi-App-Release; stabile Themes per elf Ressourcenhashes unverändert.
[Prüfung und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).


## Keycloak-Promotion auf Stage/PROD (25.11.2026)

Stabile Themes auf dem VPS übernehmen CSS-v7 vom geprüften DEV-Stand.
DEV bleibt unabhängig; kein Pi-App-Release und keine Datenbankänderung.
[Dateistand, Tests und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Keycloak-Glasecken (25.11.2026)

Nur DEV-Theme-CSS auf dem VPS-Identitätsdienst aktualisiert. Glasecken
verschwinden nach Kontakt; Prüfstatus bleibt bis zur Antwort bestehen.
Keine Pi-Anwendungsdatei oder Datenbank geändert.
[Nachweise und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## Clubhaus (24.11.2026)

Release `20261125-clubunio-clubhouse-ui-v1`, Rückweg Clubhaus-v2 bzw. ohne Modul
`20261124-clubunio-veo-calendar-v5`.
Sieben additive DEV-Tabellen, verschlüsselte Owner-Sicherung unter
`/root/clubunio-releases/clubhouse-20261124`; 17 native Prüfungen mit Rollback.
Benutzerzuordnungen erhalten, öffentliche Freigabe aus, Stage/PROD unverändert.
25.11.: Zeitfenster DE/EN und stabile Navigation in Chrome geprüft; keine neue
Migration. 22 PHP-Tests / 125 Assertions und acht JS-Tests bestanden.
25.11.: Clubhaus anschließend gezielt auf Stage/PROD übernommen: je 43 Dateien,
sieben additive Tabellen, verschlüsselte Sicherung mit isolierter Wiederherstellung.
Je 17 Fach-, acht DE/EN-Render- und sieben HTTPS-Prüfungen bestanden; vorhandene
Sicherheitsregeln/Rechte erhalten, öffentliche Ausgabe aus. DEV nicht verändert.
[Bedienung und Prüfgrenzen](CLUBUNIO-CLUBHOUSE.md).

## DEV: automatische SFV-Nachführung v2 (24.11.2026)

Aktiv: `/var/www/svs-laravel/releases/20261124-clubunio-daily-v2`.
Direkter Rückweg `20261124-clubunio-daily-v1`. 37 Runtime-Hashes, unveränderte
Konfiguration/Composer-Lock, keine Migration. SFV-Verschiebungen automatisch,
Wettkampf-ID und lokale Garderoben erhalten; Kalender gemeinsam aktualisiert.
17 native DEV-Prüfungen ohne Browser-Sitzung sowie 42 lokale Tests / 561 Assertions
erfolgreich. HTTP 302 zum geschützten Login, Route-/View-Cache erneuert.
[Verhalten und Rückweg](CLUBUNIO-DAILY-WORKFLOWS.md).

## DEV: Alltagsabläufe v1 (24.11.2026)

Aktiv: `/var/www/svs-laravel/releases/20261124-clubunio-daily-v1`.
Rückweg: `20261124-clubunio-work-hub-v3`. 37 Runtime-Dateien per SHA-256,
Konfiguration/Composer-Lock unverändert, keine Migration. 39 isolierte native
DEV-Prüfungen und 69 lokale Tests / 874 Assertions erfolgreich. Chrome Desktop
und responsive 390 × 844 einschließlich Mandanten-/Designwechsel geprüft;
Browser-Belegupload durch Erweiterungsfreigabe blockiert, echte Kamera offen.
[Bedienung, Testdaten, Prüfgrenzen und Rückweg](CLUBUNIO-DAILY-WORKFLOWS.md).

## DEV: Keycloak-Glasdesign (24.11.2026)

Die drei DEV-Loginclients verwenden die neuen ClubUnio-/SV-Sissach-Glas-Themes
auf dem gemeinsamen VPS-Identitätsdienst. Dieser Theme-Release ändert keinen
Pi-Anwendungsrelease und benötigt keine Laravel-/Datenbankänderung.
v6 bestätigt vollständige OTP-Codes automatisch und hält Login-/OTP-Prüfstatus
bis zur Antwort/Weiterleitung sichtbar. Verzögerte native POST-Antworten sowie
parallele Submit-Auslöser synthetisch geprüft. DE/EN und native Eingabe erhalten.
[Rückweg und Social-/SSO-Abhängigkeiten](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Work Hub v3 (24.11.2026)

Release `/var/www/svs-laravel/releases/20261124-clubunio-work-hub-v3`,
fachlicher Rückweg `20261124-clubunio-personal-workflows-v4`.
Vier additive Tabellen ausschließlich in `clubunio_dev` als PostgreSQL-Owner;
Webrolle bleibt ohne Schema-Erstellrecht. Vollständige verschlüsselte und
lesbar geprüfte Sicherung auf dem VPS unter
`/root/clubunio-releases/work-hub-20261124`. 39 Runtime-Dateien per Hash geprüft,
private Konfiguration/Storage/Composer erhalten, Route-/View-Cache erneuert.
Fachtests und angemeldete Chrome-Abnahme erfolgreich. Desktop und responsive
390 × 844 geprüft; v3 korrigiert die Livewire-Parameter des Konfliktbuttons.
[Betrieb, Migration und Rückweg](CLUBUNIO-WORK-HUB.md).

## DEV: geprüfte Arbeitsabläufe v4 (24.11.2026)

Aktiv: `/var/www/svs-laravel/releases/20261124-clubunio-personal-workflows-v4`.
Direkter Vorgänger v3; fachlicher Rückweg `20261124-clubunio-module-workspaces-v1`.
Gezielte UI-Korrekturen mit Vorher-/Nachhermanifest, unveränderter `.env` und
Composer-Lock; Route-/View-Cache erneuert und PHP-FPM aktiv. Desktop-/Mobil-
Browserabnahme abgeschlossen; DE/Systemtheme und normale Fenstergrösse erhalten.
[Prüfprotokoll](CLUBUNIO-PERSONAL-WORKFLOWS.md).

## DEV-Release: persönliche Arbeitsabläufe (24.11.2026)

Aktiv: `/var/www/svs-laravel/releases/20261124-clubunio-personal-workflows-v1`.
Vorher: `20261124-clubunio-module-workspaces-v1`. Private `.env`, Storage,
Composer-Lock und DEV-Schema `clubunio` erhalten, keine Migration. Route-/View-
Cache aktualisiert; PHP-FPM aktiv. 23 Laufzeitdateien mit Manifest geprüft,
27 DEV-Fach-/Renderprüfungen und 29 lokale Tests erfolgreich.
[Bedienung und Rollback](CLUBUNIO-PERSONAL-WORKFLOWS.md).

## DEV-Release: sechs Modulpakete (24.11.2026)

Aktiv: `/var/www/svs-laravel/releases/20261124-clubunio-module-workspaces-v1`.
Vorher: `20261124-clubunio-backend-theme-v5`. Bestehende `.env`, Composer-Lock,
Storage und DEV-Schema `clubunio` erhalten; keine Migration. PHP-FPM aktiv.
48 serverseitige DE/EN-/React-an/aus-Renders plus zwölf zurückgerollte
Fixture-Renders, Browser- und lokale Regressionstests geprüft. Social-Streaming-
Header korrigiert; beide vorhandenen Grafiken laden mit 1080 × 1350.
Details und Rollback: [Arbeitsansichten](CLUBUNIO-MODULE-WORKSPACES.md).

## Backend-Theme und Mandantenfarben – 24.11.2026

Aktiv: `20261124-clubunio-backend-theme-v5`. Gemeinsame Oberflächen und
Vereinsdesign aus bestehenden Einstellungen; keine Schema-Migration oder
dauerhafte Farbänderung. Dark Mode, Mitglieder-/Trainingsformulare und
Mandantenwechsel geprüft. Stage/PROD unverändert.
[Bedienung, Abnahme und Rückweg](CLUBUNIO-BACKEND-THEME.md).

## V35-Navigationsbewegung – 24.11.2026

Aktiv: `20261124-clubunio-navigation-motion-v3`. Schwebende blaue Icon-Leiste,
mitwandernde helle Markierung, Hover-/Fokusaufklappen und Seitenübergänge.
DE/EN, Tastatur und mobile Breite auf DEV geprüft; React-Parameter bleibt
massgebend. [Bedienung und Abnahme](CLUBUNIO-REACT-UI.md).

## Doppelte Menülupe entfernt – 24.11.2026

Aktiv: `20261124-clubunio-react-menu-v3`. Bei React = Ja bleibt nur die neue
Menüsuche. Klassische Suche bei Nein, Breitensteuerung erhalten. DEV im Browser
bestätigt, gezielte PHP-/JS- und Übersetzungsprüfungen erfolgreich.

## React-Parameter und Menü – 24.11.2026

Aktiv: `20261124-clubunio-react-menu-v2`. Allgemeiner Vereinsparameter
`REACT_ENABLED=1` für SV Sissach, verschlüsselt in tenant_settings; die alten
drei ENV-Gates werden ignoriert. Keine Schema-Migration. Browserwechsel
Nein/Ja in allen vier Bereichen erfolgreich, Endwert Ja. Stage/PROD unverändert.
[Release, Prüfungen und Rückweg](CLUBUNIO-REACT-UI.md).

## DEV-Teamplanung – 24.11.2026

Aktiv: `20261124-clubunio-team-ui-v1`, Gate `CLUBUNIO_PLANNING_UI_ENABLED=true`.
CI-Terminliste, Kalenderkarten und mobile Agenda; bisherige Ansicht umschaltbar.
Keine Migration oder Stage-/PROD-Änderung. PHP-FPM aktiv, CSS HTTP 200,
DE/EN und Browserabnahme erfolgreich. [Prüfung und Rückweg](CLUBUNIO-TEAM-PLANNING-UI.md).

## Interaktive DEV-Anlagenplanung – 24.11.2026

Neue Tages-/Wochen-/Monatsplanung in ClubUnio-Farben mit Anlagen-, Status-
und Konfliktfiltern, Zeitauswahl, Verschiebevorschlägen und mobiler Liste.
Bisherige Ansicht bleibt umschaltbar. Bestehende Rechte und Bestätigungen,
keine Migration oder Stage-/PROD-Änderung.
[Bedienung, Abnahme und Rückweg](CLUBUNIO-FACILITY-UI.md).

## DEV-Dashboard: Begrüssung und Animationen – 24.11.2026

Doppelte Begrüssung entfernt; V42-inspirierte Titel-, Karten-, Kennzahl- und
Diagrammanimationen ergänzt. Eigener DE/EN-Animationsschalter berücksichtigt
die beim ersten Aufruf geltende Bewegungseinstellung. DEV und Browserprüfung
erfolgreich; klassischer Rückweg bleibt erhalten.
[Abnahme und Migrationsstand](CLUBUNIO-DASHBOARD-DESIGN.md).

## DEV-Dashboard: CI und V42-Grafiken – 23.11.2026

ClubUnio-Blau/Hellblau und neue React-Balken-/Donutdiagramme auf DEV aktiv.
Echte Daten und bestehende Rechte, Datentabellen als Fallback; klassisches
Design jederzeit auswählbar. 16 Tests/66 Assertions und 9 Diagrammszenarien
erfolgreich. [Stand und Rückweg](CLUBUNIO-DASHBOARD-DESIGN.md).

## Umschaltbares DEV-Dashboard – 23.11.2026

Glasdesign mit jederzeit erreichbarem bisherigen Design auf DEV aktiviert.
React-Begrüssung, bestehende Filament-Kennzahlen und Rechte, DE/EN; keine
Migration. Stage/PROD unverändert. 13 Tests/53 Assertions sowie beide Designs
serverseitig geprüft; visuelle Browserabnahme offen.
[Umfang, Abnahme und Rückweg](CLUBUNIO-DASHBOARD-DESIGN.md).

## Kampagnen: Versandcockpit und Ruecklauf (19.11.2026)

Aktiv: `20261119-clubunio-campaign-operations-v3`; Rueckweg:
`20261119-clubunio-support-panel`. Die additive Migration
`2026_11_19_010000_campaign_operations` wurde nach privater Sicherung
gezielt auf DEV angewendet. Neue Versandauftraege laufen ausschliesslich
im Speicher; kein SMTP und keine Rechnungen. Fachtest mit synthetischen
Mandanten und Rueckrolltransaktion erfolgreich.
[Fachregeln, Stage-Abnahme und Migrationsplan](CLUBUNIO-CAMPAIGN-OPERATIONS.md).

## Feldbezogene Freigabe von Mitgliederaenderungen

Fachregel, Tests und migrationsfreier Rueckweg:
[Mitgliederaenderungen und Konflikte](CLUBUNIO-MEMBER-CHANGE-CONFLICTS.md).
Nur das Fachservice-Delta und die DE-/EN-Texte auf die aktive DEV-Basis
aufsetzen; keine Stage- oder PROD-Aktualisierung.

## Persoenliches Profil (17.11.2026)

Aktiv: `20261117-clubunio-profile-brand`, Rueckweg:
`20261117-clubunio-profile-schema-fix`. Der Konfigurationscache des
vorigen Deltas hatte noch den View-Quellpfad eines alten Releases.
Beim Delta alle release-lokalen Cachepfade auf das Zielrelease umstellen.
Vor Freigabe Quell- und Kompilatpfad sowie neue HTML-Merkmale und
versioniertes CSS im angemeldeten Profil pruefen.

Der Profilcontroller nutzt
die bestehende Kontobeziehung fuer die Vereinszuordnung. Beim vorherigen
Oberflaechendelta war das lokale Schema im Controller erneut enthalten.
Vor der Umschaltung den angemeldeten Aufruf gegen DEV-PostgreSQL pruefen:
HTTP 200 mit Vereinsschale und Sicherheitslink; ein anonymer Redirect
prueft die Mitgliedschaftsabfrage nicht. Keine DB- oder Stage-Aenderung.

## Trainer-Webportal (17.11.2026)

Aktiv: `20261117-clubunio-trainer-consistency`, Rueckweg:
`20261117-clubunio-personal-profile-host-scope`. Gezieltes Web-Delta, Konfiguration und
Shared Storage unveraendert, keine Migration. HTTPS-Health, Auth-Redirect
sowie CSS und JavaScript geprueft. Stage unveraendert.
Siehe [Trainerportal und Abnahme](CLUBUNIO-TRAINER-WEB.md).

## Dashboard: offene Reservierungsanfragen

Offene Bus- und Platzanfragen stehen als klickbare Kennzahlen oben im Dashboard.
Die Einzelfaelle bleiben im Arbeitskorb, der doppelte Dashboard-Block entfaellt.
Die Kennzahlen nutzen dieselben Mandanten-, Status- und Berechtigungsfilter
wie die Detailansicht. Keine Migration.
Aktiver DEV-Release: `20261115-clubunio-dashboard-requests`; Rueckweg:
`20261115-clubunio-security-wizard`. Admin-Kennzahlen und Arbeitskorb-Links
gegen DEV geprueft; Login HTTP 200.

## Verbindliche Admin-Regel

`admin` ist die oberste Rolle innerhalb eines Vereins. Aktive Vereinsadmins
erhalten jede registrierte Modulaktion automatisch, ohne Berechtigungsprofil.
Neue Fachfunktionen an die zentrale Modulberechtigung anbinden und bei
zusaetzlichen Fachrollenpruefungen den Vereinsadmin nicht ausschliessen.
Das gilt nicht fuer andere Mandanten, Plattformadministration, deaktivierte
Konten, Simulationen oder technische Versand- und Integrationssperren.
Keine Datenmigration erforderlich.

## Vereinsadmin: Social Media und Kampagnen

Vereinsadmins verwalten Social Media und Kampagnenentwuerfe im eigenen
Mandanten. Vor dem Wechsel von `current` die vier Kampagnenmigrationen
000500, 000610, 000620 und 000630 gezielt auf `clubunio_dev` ausfuehren.
Aktiv: `20261113-clubunio-admin-campaigns`, Rueckweg:
`20261113-clubunio-season-layout`. Migration auf DEV nach Sicherung der
betroffenen Tabellendefinition als Datenbank-Owner ausgefuehrt; der App-Rolle
wurden nur die benoetigten Rechte an den neuen Objekten erteilt.
Beim Paketbau `storage` ausschliessen und vor der Umschaltung sicherstellen,
dass `storage` als Symlink auf den gemeinsamen Laufzeitordner zeigt.
Admin-Berechtigungen fuer Social Media und transaktionaler Entwurfs-Test
geprueft. Login HTTP 200, Kampagnen ohne Anmeldung HTTP 302.
Oeffentliche Einladungen,
Kampagnenfreigabe und SMTP bleiben auf den bestehenden Stage-Piloten
beschraenkt. Keine Aenderung an Konten oder Rollen ausserhalb des Mandanten.

## Social Media: Ladezeit (13.11.2026)

Aktiv: `20261113-clubunio-social-performance`; Rueckweg:
`20261113-clubunio-social-jobs-sfv`. Keine Datenbankmigration, kein Import,
keine Aenderung an Scheduler oder Meta-Versand. [Messwerte und Abnahme](CLUBUNIO-SOCIAL-PERFORMANCE.md).

## Social Media: Frauen-Jobs mit echten SFV-Daten (13.11.2026)

Aktiv: `20261113-clubunio-social-jobs-sfv`, Rueckweg
`20261113-clubunio-social-jobs`. Kein Schemawechsel. Zwei DEV-Regeln fuer
Frauen 1te/2te mit eigenen Vorlagen, 08:00 und 02:00, ausschliesslich Entwuerfe.
Echter SFV-Schedule, Matchdetails 403. Historischer Replay 07.11.2026:
zwei Entwuerfe, Resultat 0:2, Wiederholung ohne Dublette, null Meta-Zustellungen.
[Abnahme und Datenvertrag](CLUBUNIO-SOCIAL-JOBS.md).

## Geplante Social-Media-Beitraege (13.11.2026)

Aktiv: `20261113-clubunio-social-jobs`, Rueckweg
`20261113-clubunio-social-studio-delta`. Zwei additive Tabellen in VPS-DEV
nach verschluesselter, lesbar gepruefter Sicherung. Vorhandener Minutenscheduler
fuehrt neue Jobregeln aus, keine Regeln produktiv vorkonfiguriert und kein
Meta-Liveversand. PostgreSQL-Abnahme mit synthetischen Resultaten, Teamauswahl,
Dublettenpruefung und Rollback; HTTPS, Zugriffsschutz und Assets geprueft.
[Bedienung und Migration](CLUBUNIO-SOCIAL-JOBS.md).

## Social Media V1 (13.11.2026)

Aktiv: `20261113-clubunio-social-studio-delta`, auf Basis von
`20261113-clubunio-public-intake` (auch Ruecksprungziel). Nur Social-Media-Dateien
und gebuendelte Browserassets ergaenzt. Konfiguration der bestehenden Dienste
und gemeinsame private Dateien erhalten. Sechs additive Tabellen ausschliesslich
in der VPS-DEV-Datenbank nach verschluesselter und lesbar gepruefter Sicherung
unter `shared/backups/social-studio-20261113-verified` angelegt.
Angemeldete synthetische Kernelpruefung mit Rollback, Browserexport auf Desktop
und Mobilbreite, HTTPS- und Assetschutz geprueft. Kein Meta-Liveversand.
Siehe [Bedienung und Migration](CLUBUNIO-SOCIAL-STUDIO.md).

## Geltungsbereich der Umgebungen

DEV, Stage und PROD meinen immer die ClubUnio-Instanzen. Der Pi und
`dev.clubunio.ch` gehoeren zu ClubUnio DEV, nicht zu ClubUnio Stage.
PHPMaker und `my.svsissach.ch` sind kein Teil des ClubUnio-Deployments und
werden nur bei ausdruecklicher Anforderung beruecksichtigt.

## Vereinsbranding

Vereinslogo und Vereinsfarben ersetzen den Plattformhinweis nicht.
Die gemeinsame Blade-Teilansicht `clubunio.brand.attribution` zeigt
«Powered by ClubUnio» im Vereinsportal, in der Verwaltung und beim Login,
auf oeffentlichen Formularen und in der Signage-Kopfzeile samt Vorschau.
Keine Datenmigration oder mandantenspezifische Einstellung erforderlich.

## Vereinsmail: Antwortadresse

Die mandantenspezifische Antwortadresse unter Einstellungen > Mailversand
benutzt bestehende Tabellen und braucht keine DB-Migration. Keine neuen
SMTP-Zugangsdaten fuer DEV, kein Versand an echte Mitglieder.
Siehe [Mailversand](CLUBUNIO-MAIL-DELIVERY.md).

Aktiver Release: `20261112-clubunio-tenant-reply-to-v4`, Rueckweg
`20261110-clubunio-vps-db`. Der DB-Pflichtcheck, die Verschluesselungs-
und Vorlagenpruefung sowie die transaktionale Testanmeldung waren erfolgreich.
PHP-FPM und Push-Worker sind aktiv. Versand bleibt deaktiviert.

## DEV-Datenbank auf dem VPS (10.11.2026)

Die Anwendung bleibt auf dem Pi. Aktiver Release `20261110-clubunio-vps-db`,
PostgreSQL 16 auf dem VPS ueber privaten Pi-Tunnel, Schema `clubunio`.
Fuer neue Releases auf dem Pi
`bash /var/www/svs-laravel/shared/release-clubunio-pi.sh <release-name>` verwenden.
Versionierte Quelle: `deploy/release-clubunio-pi.sh`.
Der Runner bindet die private VPS-Verbindung ein, mappt das Schema in der
inaktiven Kopie und verlangt den DB-Pflichtcheck vor dem Wechsel von `current`.
Mit `--prepare-only` und einem separaten Release-Namen ohne Umschaltung testen.
Paketgebundene historische Runner nicht fuer neue VPS-DEV-Releases verwenden.
Details: [Migrations- und Abnahmeplan](CLUBUNIO-DEV-DB-MOVE.md).

## Sportneutrale Anlagen (09.11.2026)

Aktiv `20261109-clubunio-sport-neutral-facilities` mit Fachcode `79293a0`;
Basis und Rueckweg `20261109-clubunio-my-teams-trial`. 23 Paketdateien und
bestehende Baselines geprueft. ENV, Shared Storage und Composer unveraendert.
Vollstaendig lesbare verschluesselte PostgreSQL-Sicherung unter
`shared/backups/sport-neutral-facilities-20261109`. Nur additive Migration
`2026_11_09_000100_sport_neutral_facilities` atomar ausgefuehrt.
Sissacher Optionen, Trainingszeiten, Anlagenstatus, Statuswerte und
Mandanteneinstellungen per Fingerabdruck unveraendert; Live-Projektion
drei aktive Plaetze im bisherigen Modus. Kein Testverein angelegt.
FPM und Push-Worker aktiv; Health/Login/Plattformlogin200, Anlagenbelegung
und Signage-Vorschau anonym302, persoenliche API anonym401. 16 gezielte
Backendtests/182 Assertions und DE/EN geprueft. Vor erster neutraler Nutzung
kann der Symlink zurueckgestellt werden, additive Spalten erhalten; danach
kompatible Leser beibehalten. Kein PHPMaker- oder App-Release.
[Einrichtung und Abnahme](CLUBUNIO-SPORT-NEUTRAL-FACILITIES.md).

## Mandantenspeicher und Logo-Upload (07.11.2026)

Aktiv `20261107-clubunio-tenant-storage` aus `961afff`, Basis und Rueckweg
`20261107-clubunio-push-bound`. 42 Paketdateien, bestehende Dateibaselines,
Composer-Plattform, unveraenderte Konfiguration und Push-Servergate geprueft.
Vollstaendig lesbare verschluesselte PostgreSQL-, APP_KEY/ENV- und
Privatdatei-Sicherung unter `shared/backups/tenant-storage-20261107`. Additive
Migrationen000100/000200 atomar ausgefuehrt, Tabellen leer und ohne
PUBLIC-Rechte. Alle Speicherflags bleiben aus; keine Providerverbindung und
keine Verlagerung bestehender Dateien. Logo-Upload ist verfuegbar.
FPM und Push-Worker aktiv; Health/Login/Plattformlogin200, Plattform anonym302,
unbekanntes Logo404. Lokal9 Speicher- und1 synthetischer Logo-Test gruen, DE/EN
geprueft. Rueckweg: vorherigen Release-Symlink wiederherstellen, FPM neu laden
und den Push-Worker neu starten; additive Tabellen nicht zurueckrollen.
PHPMaker DEV/PROD unveraendert. [Einrichtung](CLUBUNIO-TENANT-STORAGE.md).

## Offene Reservierungsanfragen im Dashboard (05.11.2026)

Aktiv20261105-clubunio-dashboard-reservations-v2, Basis/Rueckweg pitch-request-inbox.
Acht Dateihashes und bestehende Dateibaselines geprueft. Keine DB-/ENV-/Profil-
oder PHPMaker-Aenderung. Frische Rechtepruefung, lesendes Servergate, DE/EN,
30 gezielte Tests/136 Assertions (ein optionaler Fragmentexport ausgelassen).
Cacheaufbau/FPM erfolgreich; Health/Login200, private Seiten anonym302.
Anfragenzaehler und Trainer403 lesend bestaetigt. Keine echte Genehmigung oder
Nachricht. Nachweise/Migrationspfad: CLUBUNIO-DASHBOARD-RESERVATIONS.md.

## Datumsunabhaengige App-Anfragebox (05.11.2026)

Aktiv `20261105-clubunio-pitch-request-inbox`, Rueckweg facilities-status.
Acht verifizierte Dateien; eigene aktuelle Trainer-/TL-Anfragen und alle
Admin-/Backoffice-Anfragen mit Statusfilter.71 Backendtests/1768 Assertions,
72 Fluttertests/Analyse, lesende Serverpruefung und Health200/API401 erfolgreich.
Konfiguration/Firebase und geschlossene Pushflags erhalten, keine DB-/Rechte-
oder PHPMaker-Aenderung. App c2d784a benoetigt neues installiertes Testbuild.
CLUBUNIO-PITCH-REQUEST-INBOX-RELEASE.md.

## App-Anlagenstatus korrigiert (05.11.2026)

Aktiv `20261105-clubunio-facilities-status`, Rueckweg pitch-usability-v3.
Zwei Runtime-Dateien plus zwei CLI-Gates per Hash verifiziert; Konfiguration
inklusive privater Firebase-Registry unveraendert.39 Backendtests/686 Assertions,
lesender Trainercheck (drei Plaetze, keine Schreibrechte), Health200/API401.
Keine DB-/Profil-/Provider-/PHPMaker-Aenderung. App baae0db bringt Statusstart
und feste Zeitspalte; neues Testbuild erforderlich.56 Fluttertests/Analyse gruen.
CLUBUNIO-FACILITIES-STATUS-RELEASE.md.

## Firebase-Credentials vorbereitet (05.11.2026)

Auf bestehendem pitch-usability-v3 nur private iOS-Appregistry gesetzt.
Serviceaccount /etc/clubunio/secrets/firebase-service-account.json, root:www-data0640.
Google OAuth erfolgreich; beide Pushflags weiterhin false, keine Nachricht,
keine eigene iOS-Bindung. Cache/FPM und Health geprueft. Private Konfiguration
bei naechsten Deployments erhalten. CLUBUNIO-FIREBASE-CREDENTIALS.md.

## Platzplanung: Bedienungsnachlauf (05.11.2026)

Release20261105-clubunio-pitch-usability-v3, Basis native-pitch.
Saisonoptionen, kompakte Platzspalten/Paralleltermine, mobile Sprachwahl.
Keine DB-/ENV-/Rechteaenderung, keine echten Nachrichten. Native Pitch bleibt
aktiv, Push/Mail geschlossen. Nachweis/Rueckweg: CLUBUNIO-PITCH-USABILITY.md.

## Native Platzplanung freigegeben (05.11.2026)

Aktiv `20261105-clubunio-native-pitch`, Rueckweg training-halves. Nur der
releaseprivate Native-Pitch-Schalter aktiviert, keine Fachcode-/DB-/Rechteaenderung.
Sieben persoenliche API-Routen, eigener Moduladapter und alte Clientansicht
lesend geprueft;50 Backendtests/595 Assertions und44 Fluttertests erfolgreich.
Health200, anonyme API401, PHP-FPM aktiv. Push/Mail weiterhin geschlossen.
Angemeldete DE/EN-Websicht nachgeholt; Bedienungsbefunde und native Restabnahme:
[Freigabeprotokoll](CLUBUNIO-NATIVE-PITCH-ACTIVATION.md).

## Trainingshaelften (05.11.2026)

Aktiv `20261105-clubunio-training-halves` aus `6d35c0f`, Rueckweg web-chat-v1.
Halbplatzstandard in Wochenvorlagen/Saisonplanung, automatische A/B-Auswahl;
ganzer Platz bleibt explizit waehlbar. Nach verifizierter verschluesselter
Sicherung95 bestehende Trainings auf sechs neue Haelften verteilt, Revision/Audit.
553 fehlende Plaetze nicht geraten. Sperren/Spiele/Zeiten/Garderoben unveraendert.
Zehn Runtimehashes, Cacheaufbau, Servergates und52 gezielte Tests/550 Assertions.
Keine Migration/ENV-/Rechte-/PHPMaker-Aenderung und kein realer Versand.
Nachweis und Rueckweg: CLUBUNIO-TRAINING-HALVES.md.

## Gemeinsamer Webchat (04.11.2026)

Aktiv `20261104-clubunio-web-chat-v1` aus `f3aef80`, Rueckweg pitch-v1.
23 Dateihashes und vorherige Serverbaseline geprueft; keine Migration, Seeds,
ENV-/Composer-/Rechteaenderung. Inaktiver Cacheaufbau nach gezielter Korrektur
uebernommener www-data-Dateirechte, danach alle gemeinsamen Servergates bestanden.
Webchat59 HTTP-/Sicherheitschecks,27 Idle-SQL; Direktkontakte272, Chatdelta62.
Synthetische Fixtures zurueckgerollt, kein realer Versand. HTTPS Health/Login/
CSS/JS200; Chats302 zum Login, anonyme JSON-Aufrufe401. PHP-FPM aktiv.
Uploads bleiben aktiviert, KI/Push/Native Pitch geschlossen. Angemeldete
manuelle Sicht-/Geraeteabnahme noch offen. PHPMaker DEV/PROD unveraendert.
Nachweis, Paket-Hashes, Grenzen und Pendenzen: CLUBUNIO-WEB-CHAT-RELEASE.md.

## Platzbelegung: Web-Testrelease (04.11.2026)

Aktiv `20261104-clubunio-pitch-v1` aus `9c0fbbe`; Rueckweg chat-delta-v1.
68 Dateihashes, Cacheaufbau und PHP-FPM geprueft. Vier Migrationen001500-001800
nach gepruefter verschluesselter Elternsicherung atomar angewendet, alte Werte
unveraendert; acht neue leere Tabellen und56 neue DE/EN-Vorlagen/Revisionen.
211 kombinierte Tests/3589 Assertions (ein visuelles Fragment ausgelassen),
126 Unit-Tests, echte Zwei-Verbindungen-Rennen und Server-Kernelgates bestanden.
HTTPS Health/Login/CSS200, persoenliche API401 anonym, Webkalender302 zum Login.
Native Pitch und Push/Mail bleiben geschlossen. Angemeldete Sichtpruefung vom
Benutzer verschoben; historische SFV-Zuordnung nur lesend, sieben Mehrdeutigkeiten
nicht automatisch bereinigt. PHPMaker DEV/PROD, Rechte und ENV unveraendert.
Verbindlicher Iststand/Abnahme/Sicherung: CLUBUNIO-PITCH-FOLLOWUP.md.

## Angemeldete DE/EN-Sichtabnahme (04.11.2026)

Nachlauf `20261104-clubunio-languages-reviewed-v2`, auf reviewed/complete.
Einstellungen, Lookup-/Vorlagendialoge, englische Vorlagenvorschau Desktop/Mobil,
Teamplanung, Bus und Signage geprueft. Resttexte in eingebetteten Ansichten und
Menuehilfen korrigiert;2523 Katalogschluessel, Ressourcenpruefung erweitert.
Keine Migration oder Fachdatenmutation. Sprache nach Pruefung wieder Deutsch;
PHPMaker DEV/PROD und Benutzerrechte unveraendert. CLUBUNIO-LANGUAGE-COMPLETION.md.

## DE/EN Fachoberflaechen (04.11.2026)

Aktiv `20261104-clubunio-languages-complete` auf `20261104-clubunio-languages`.
Sprachdelta ae7feb3,370 Dateihashes geprueft;2487 Katalogschluessel ohne offene
historische Ausnahme. Migrationen001300/001400 gezielt und transaktional nach
verschluesselter Sicherung; Bestandsvorlagen/Revisionen unveraendert.
368 Vorlagen gerendert, vier Servergates erfolgreich, Caches aufgebaut/FPM reload.
HTTPS EN/DE und Login Desktop/Mobil geprueft; angemeldete manuelle Fachsicht noch
offen wegen abgelaufener Browsersitzung. Keine Env-/Rechte-/PHPMaker-Aenderung.
Rueckweg vorheriger Code mit erhaltenen additiven Sprachdaten. Details:
CLUBUNIO-LANGUAGE-COMPLETION.md und CLUBUNIO-MESSAGE-LANGUAGES.md.

## Freigegebene historische Spesenkorrektur (03.11.2026)

14 Mannschaftssaison-Verknuepfungen ausd5cb1f2 korrigiert, nur ClubUnio. Belegsaison
und191 Positionen unveraendert; verschluesselte Sicherung0600 vor Apply geprueft,
14 Revisions-/Auditereignisse. PostgreSQL-Rollbacktest und nachtraeglicher
Sicherungsvergleich erfolgreich;0 verbleibende Beleg-/Teamsaison-Widersprueche.
Kein Runtime-Release/Cachewechsel oder PHPMaker-DEV-/PROD-Eingriff.
CLUBUNIO-EXPENSE-SEASON-CORRECTION.md.

## Zentraler Trainingsplan (03.11.2026)

Aktiv: 20261103-clubunio-active-training-plan, gezieltes Delta681833e aus
setting-lookups. Migration000090 einzeln ausgefuehrt. Setting14255 nach general
verschoben, Periode22/Sommer und Datensatz-ID unveraendert. Keine Trainingszeiten,
Rechte, Env-/Composer-Dateien oder PHPMaker-Umgebungen geaendert.
Config/Route/View-Cache aufgebaut, PHP-FPM neu geladen; vier Gates erfolgreich
(Grundpruefung, Rollen, Simulation, Mobile-Saison). Angemeldete Desktoppruefung:
Allgemein-Lookup bietet Nicht festgelegt/Sommer/Winter, Trainingszeiten zeigen
Sommer, Signage folgt zentral, Vereinsdesign ohne zweite Periodenauswahl.
Dialoge ohne Speichern geschlossen. Screenshot lokal unter
storage/app/active-training-plan-20261103.png (nicht versioniert).
Rollback: Migration000090 gezielt zuruecknehmen, dann Release setting-lookups.
Details: CLUBUNIO-ACTIVE-TRAINING-PLAN.md.

## Saisonreferenz-Audit (03.11.2026)

READ ONLY / REPEATABLE READ gegen ClubUnio und legacy_prod-Snapshot unter
shared/season-audit ausgefuehrt.23 Referenzfelder und17 Importgruppen ohne
Mapping-/Mandantenfehler;451 Teilnahmezuordnungen vorhanden.14 fachliche
Spesen-/Teamsaison-Widersprueche bereits identisch in der Quelle, nicht geaendert.
Kein Runtime-Release, Schemaeingriff oder PHPMaker-Zugriff. Nachweis und
Wiederholung: CLUBUNIO-SEASON-REFERENCE-AUDIT.md.

## Allgemeine Parameter-Lookups (03.11.2026)

Aktiv20261103-clubunio-setting-lookups, Rueckweg finance-season-parameter.
Gezieltes Delta4afbe3e; aktuelle Saison per vereinseigenem Lookup, Altwerte klar
gekennzeichnet, Verwendung/Freigabe statt pauschalem Aktivsymbol.5 Tests/32
Assertions und vier Servergates gruen. Angemeldeter Lookupdialog ohne Speichern
visuell geprueft. Keine Migration, Parameter-/Rechte-/Env-Aenderung oder
PHPMaker-DEV-/PROD-Aktion. CLUBUNIO-SETTING-LOOKUPS.md.

## Finanzlisten ueber SaisonID (03.11.2026)

Aktiv20261103-clubunio-finance-season-parameter aus6994bd5 auf
planning-statistics-v2. general/SaisonID statt Kalenderauswahl; Parameter38 wird
auf die interne Saison37 aufgeloest. Spesen/Rechnungslisten und Lookups SQL-seitig
begrenzt, Rechte erhalten, explizite Rechnungs-/PDF-Links unveraendert.
36 lokale Tests/525 Assertions,13 Gates plus native17-Routen und zwei synthetische
PG-Kerneltests erfolgreich; alle Testdaten zurueckgerollt.14 Archiveintraege und
sieben Quellhashes bestaetigt; Login200/Finanz-GETs anonym401. Keine Migration,
Env-/Parameteraenderung oder PHPMaker-DEV-/PROD-Aktion.
CLUBUNIO-MOBILE-FINANCE-SEASON.md; vorheriger Release bleibt Rueckweg.

## Persoenliche Statistik/Anwesenheit (03.11.2026)

Aktiv20261103-clubunio-planning-statistics-v2, Rueckweg mobile-season-scope.
Sechs-Dateien-Delta204d1c6, atomare Aktivierung auf parallelem Saisonrelease
nach Versionswechsel neu abgeglichen. Keine Migration/Env-Aenderung, Saison-
korrekturen erhalten.12 Bestandsgates plus Saison-/Planungsgates, persoenliche
HTTP-Kernablaeufe und alle Quellhashes erfolgreich. Statistik401 anonym.
Details: CLUBUNIO-MOBILE-PLANNING-STATISTICS.md. Gesamtmigration weiter aktiv.

## App current-season scope (03.11.2026)

Aktiv20261103-clubunio-mobile-season-scope ausa9e056e auf mobile-planning.
Zentrale SQL-Begrenzung der persoenlichen Team-/Planungsabfragen; keine Schema-,
Env- oder Rechteaenderung.13 Gates, native15-Routenpruefung und zwei synthetische
PG-HTTP-Kernelpruefungen gruen, Fixtures vollstaendig zurueckgerollt.
33 lokale Regressionen/481 Assertions; HTTPS login200/App anonym401.
PHPMaker DEV/PROD unveraendert; CLUBUNIO-MOBILE-SEASON-SCOPE.md.

## Mobile Teamplanung/My Teams (03.11.2026)

Aktiv20261103-clubunio-mobile-planning, Rueckweg mobile-foundation mit
geschlossenem nativen Planungsschalter und neuem Entfernen-Scope. Quellen
90d1ac0 auf550cc65, Aktivierung ecefc4f. Migrationen84-87 nach geprueftem
verschluesseltem Tabellenexport atomar angewendet; Bestandsfelder identisch.
Zwoelf bestehende Gates,15 geschuetzte Planungsrouten und persoenliche
HTTP-Kernelablaeufe einschliesslich My Teams/Absenzen/Gaeste/Serien erfolgreich.
23 Dateihashes bestaetigt, HTTPS login200/API401 anonym, PHP-FPM aktiv.
Kein vollstaendiger Datenbank-Restore-Nachweis; Hoster-Gesamtbackup nur queued.
Keine native App-Gesamtabnahme oder Gesamtpaketfertigstellung. Alte Releases
ohne Entfernen-Scope nicht fuer normalen Ruecksprung verwenden.
Details und Sicherung: CLUBUNIO-MOBILE-PLANNING-DEV.md.

## Document preview zoom (03.11.2026)

Release20261103-clubunio-preview-zoom on mobile-account-shell. Shared local
PDF/image viewer with zoom and width/height fit; no DB/env/permission change.
Previous release retained for rollback. CLUBUNIO-PREVIEW-ZOOM.md.
Twelve gates and synthetic rollback check passed; authenticated PDF/image zoom
and 390px mobile toolbar verified. Existing PHPMaker environments unchanged.

## Mobile Account-Shell (03.11.2026)

Aktiv20261103-clubunio-mobile-account-shell, Rueckweg member-access vom03.11.
Profil/Passwortwechsel/Modulkatalog, keine Schema-/Env-/Bestandsdatenmigration.
Zwoelf Gates und sechs Dateihashes gruen; PG-Kerneltest mit synthetischem Konto
vollstaendig zurueckgerollt. HTTPS profile/modules/password401, Weblogin200.
Offene Gesamtmigration und App-Abnahme: CLUBUNIO-MOBILE-ACCOUNT-SHELL.md.


## Benutzerzugriff im Mitgliederdossier (03.11.2026)

Ausgeliefert20261103-clubunio-member-access ausdea1ab8 auf compact-shell
(Rueckweg erhalten): persoenliche Benutzerzuordnungen
im Dossier, pruefbar ueber vorhandene Services; Benutzereditor weiterhin Admin.
Trainer/TL-Elternzuordnungen bleiben sichtbar, keine pauschalen Rollenzugriffe.
Keine Migration/Freischaltung/PHPMaker-Aenderung. Nachweis:
CLUBUNIO-MEMBER-PERSONAL-ACCESS.md. Elf Gates/vier Laufzeitdateihashes gruen,
6 neue Tests/61 Assertions plus4 bestehende Regressionen/36 Assertions.
Angemeldete Desktop-/Mobilabnahme390px, beide Editoren ohne Speichern geprueft.
Keine Migration, reale Daten-/Rechteaenderung oder PHPMaker-DEV-/PROD-Aktion.

## Kompakte Navigation/Dashboard (02.11.2026)

Ausgeliefert20261102-clubunio-compact-shell ausb595257 auf
mobile-communication (Rueckweg erhalten): Lupe statt permanenter Suche,
ziehbarer Menue-Seitenrand statt Slider, persoenliche Dashboard-Ueberschrift
ohne AccountWidget. Profil-Abmeldung und Rechte unveraendert. Keine Migration.
Elf Release-Gates, sieben Laufzeithashes,9 PHPUnit-Tests/81 Assertions und
3 Node-Verhaltenstests gruen. Begruessung/Lupensuche/Escape live bestaetigt;
native Maus-/Mobilabnahme durch URL-Sicherheitsstopp der Browsersteuerung offen.
Nachweis/Rueckweg: CLUBUNIO-COMPACT-SHELL.md.

## Mobile-Kommunikation DEV (02.11.2026)

Release20261102-clubunio-mobile-communication auf navigation-cleanup aktiviert.
Gezielte additive Migrationen82/83 nach echtem isoliertem PG18-Backup-Restore und
zurueckgerollter DDL-Pruefung angewendet. Elf Release-Gates erfolgreich,
25 Dateihashes verifiziert; Kommunikation/Uploads an, KI mangels Providerkey aus.
ClamAV aktuell, synthetischer Scan erfolgreich;29 Tests/287 Assertions gruen.
Kein PHPMaker-/PROD-/SVS-App-Eingriff. Ausfuehrung, Rueckweg und offene echte
App-/KI-Abnahme: CLUBUNIO-MOBILE-DEV-DEPLOYMENT.md.


## Navigationsbereinigung (02.11.2026)

Ausgeliefert20261102-clubunio-navigation-cleanup ausf5c3ce2 auf
season-navigation (Rueckweg erhalten): unabhaengige Aufklapppfeile fuer Saisons
und Rechnungen, Finanz-Untermenues, Altplanuebernahme in Einstellungen und
verstaendliche Listenbezeichnungen. Keine DB-/Rechte-/Datenmigration.
Neun Gates/acht Laufzeitdateihashes,10 Tests/80 Assertions gruen. Angemeldete
Desktoppruefung von Pfeilen/Tastatur/Suche/Bezeichnungen erfolgreich.
Mobile Sichtabnahme am02.11. abgeschlossen:390x844/320x740, Pfeile ohne
Navigation, Suche mit Zustandswiederherstellung, direkte Untermenueziele,
Bezeichnungen und Datenuebernahme. Screenshots lokal, Viewport aufgehoben.
Keine Codekorrektur oder neuer Runtime-Release; nur Doku nachgefuehrt.
Abnahme und Rueckweg: CLUBUNIO-NAVIGATION-CLEANUP.md.

## Saison-Untermenues (02.11.2026)

Ausgeliefert20261102-clubunio-season-navigation aus0eb9e17 auf
absence-management (Rueckweg erhalten): sechs saisonabhaengige
Bereiche unter Saisons statt als gleichrangige Sportmenues. Nur autorisierte
Links umordnen; keine DB-/Rechte-/Routenmigration oder Mobile-Auslieferung.
Menuesuche samt Elternknoten und aktive Gruppen erhalten. Abnahme/Rueckweg:
CLUBUNIO-SEASON-NAVIGATION.md. Neun Gates und drei Laufzeitdateihashes gruen;
6 Integrationstests/46 Assertions, Layouttest1/5, Desktop-/Mobil-Menuesuche
angemeldet geprueft. Keine fachlichen Daten geaendert.

## Absenzen verwalten (02.11.2026)

Ausgeliefert20261102-clubunio-absence-management ausa0d59a6 auf
20261102-clubunio-administration-ui-responsive (Rueckweg erhalten):
Trainer/TL koennen Absenzen der eigenen Teams erfassen/bearbeiten; Admin und
Geschaeftsstelle alle aktiven Vereinsmitglieder. Keine erweiterten Loeschrechte,
keine Migration/Seeder/Profileinstellung. Fristen, Datenschutz und Audit bleiben.
Parallele Mobile-Arbeiten und PHPMaker DEV/PROD nicht mit ausrollen.
Neun Release-Gates und sechs Laufzeitdateihashes bestaetigt;13 Tests/157
Assertions plus ueberlappender Negativnachlauf1/17 erfolgreich. Angemeldete
Desktop-/Mobilpruefung ohne echte Speicherung, Viewport zurueckgesetzt.
Release-/Abnahmenachweis: CLUBUNIO-ABSENCE-MANAGEMENT.md.

## Einheitliche Verwaltung (02.11.2026)

Geprueftes UI-Delta auf20261102-clubunio-family-navigation, Ziel
20261102-clubunio-administration-ui. Keine Migration/Seeder/Composer-/Env-
Aenderung. Gemeinsame Storage und Schluessel erhalten, releasebezogenen
Konfigurations-/Routen-/Viewcache neu erstellen. Bisherige acht Gates plus
check-administration-ui pruefen native Tabellenklassen und Darstellungsassets.
Vorheriger Release bleibt als Rueckweg; kein bestehendes PHPMaker DEV/PROD
oder Providerkonto wird umgestellt. Genaue Abdeckung/Abnahme:
CLUBUNIO-ADMINISTRATION-UI.md.

Ausgeliefert:20261102-clubunio-administration-ui-responsive, Quellstand168ff09,
71 Laufzeitdateien verifiziert. Nine gates gruen; Desktop-/Mobilabnahme
abgeschlossen. Letzter Rueckweg administration-ui-final; vollstaendig vor UI
family-navigation. Keine Schema-/Daten-/Rechte-Migration oder Provideraktion.

## Provider API release (26.10.2026)

Target20261026-clubunio-api-providers is a narrowly packaged delta on the verified
current ClubUnio release, preserving concurrent tenant/domain deployment files.
Additive migration79 only; no composer/env/setting/profile changes. Durable work
and event tables retain original/approving actors and encrypted inputs/results.
Network execution requires committed intent; no automatic uncertain-write retry.
Admin-only Bexio approval, SFV read/refresh/review/import and quota/quality-checked
training AI/PDF. Cache rebuild plus six API/web gates (and combined tenant gate
if present), each wrapped to exit nonzero on exceptions before symlink switch.
Release script rechecks the previous target to avoid replacing another release.
Exact contract, test limits and final evidence: CLUBUNIO-API-PROVIDERS.md.
Existing PHPMaker DEV/PROD and scheduler remain unchanged.
Deployed from90dc47f on20261026-clubunio-tenant-api; all seven gates passed,
including20 guarded API routes. HTTPS isolated QA acceptance passed; no provider
processing invoked, tokens revoked/accounts disabled. Final example-only
follow-up20261026-clubunio-api-providers-final retains the provider release as
rollback. Runtime contract228 paths/138 scopes/15 actions. No new dependency.

## API v1 release (26.10.2026)

Deployed delta20261026-clubunio-api-v1 on sponsor-chf. Own technical integration
API, admin tokens, private Swagger/OpenAPI, explicit service-backed resources,
documents/upload recovery and reports.70 resources/209 documented paths/128
scopes. Additive migrations76/78 already applied through the shared ClubUnio
journal, no import/refresh/profile grants. Sanctum4.3.3 added, Livewire4.4.7
patched narrowly to4.4.8; Composer audit clean. Final119 API tests/26,554
assertions pass; previous profile groups passed without expanded rights.
API exact-domain/token guard and its service/config dependencies are included;
the separate web-branding/domain provider package is not rolled out here.
Existing runtime keys/storage preserved, config/routes/views rebuilt and six
CLI checks are release gates. Existing PHPMaker DEV/PROD, clients, scheduler,
SaaS and bank payments untouched. Real HTTPS QA acceptance passed (club15478,
integration620): four feeds200, member/write403, revoked401; fixtures disabled.
Authenticated Chrome administration and Swagger rendered successfully.
Final follow-up20261026-clubunio-api-v1-final on api-v1: responsive scope grid,
Swagger scope extensions and private no-store/referrer response middleware.
No further migration/dependency change; same six gates, previous api-v1 retained.
Scope and deliberate remaining adapters: CLUBUNIO-API.md and
CLUBUNIO-API-COVERAGE.md.

## Sponsorenlauf CHF (25.10.2026)

Delta20261025-clubunio-sponsor-chf auf sponsor-visual: Webadapter und Formulare,
Vorlagen/JS fuer CHF statt Rappen. Keine Datenmigration oder neue Abhaengigkeit.
Bestandsdaten unveraendert, Rechte/Fristen/Public-Gate unveraendert. Alle Caches
releasebezogen neu aufbauen, vorherigen Release und gemeinsame Storage erhalten.
Keine Provider-Writes/Mails/Zahlungen oder Aenderung an PHPMaker DEV/PROD.
Details und Nachweis: CLUBUNIO-SPONSOR-RUN.md.

## Web-Sichtabnahme (25.10.2026)

Aktiv:20261025-clubunio-sponsor-visual, Rueckweg sponsor-live-acceptance.
Nur Blade-Layoutregeln fuer Sponsorenlauf/Dokumentenserien/Abrechnung und Doku.
Konfigurations-/Routen-/Viewcache fuer neuen Release neu erstellt (absolute
Viewpfade duerfen nicht auf den vorherigen Release zeigen). Modul-/Profilchecks
erfolgreich, keine Rechteaenderung. Angemeldeter Desktop-/390px-Sichttest ueber
oeffentlichen ClubUnio-Proxy erledigt; bestehende QA-Objekte unveraendert.
Keine Migration, Provider-Writes, Zustellung oder Zahlung. Browser-PDF selbst vom
Benutzer geprueft; automatisierter Viewer durch Erweiterungsansicht blockiert.
Details CLUBUNIO-SPONSOR-DOCUMENT-ACCEPTANCE.md. Legacy DEV/PROD unveraendert.

## Live-Abnahme-Nachlauf (25.10.2026)

Delta20261025-clubunio-sponsor-live-acceptance auf sponsor-documents:
ein Laenderfeld im Bexio-Adapter korrigiert, neue explizite CLI-/Webkernel-
Abnahme und Doku. Keine Schemamigration. Echte Azure-/Bexio-Abrufe auch auf
ClubUnio-Pi erfolgreich, QA-Saison/Teamzuordnungen deaktiviert, Modulkonfiguration
wieder inaktiv. Private QA-Evidenz und Journal erhalten. Keine Bestandsdatei oder
Legacy-DEV-/PROD-Aenderung, keine Zahlung. Angemeldete manuelle Sichtpruefung offen.
CLUBUNIO-SPONSOR-DOCUMENT-ACCEPTANCE.md.
Aktiv deployed auf20261025-clubunio-sponsor-live-acceptance, Rueckweg
20261025-clubunio-sponsor-documents. Fuenf CLI-Checks erfolgreich,196 Settings
entschluesselbar/46 Vorlagen unveraendert. Neue Verwaltungswege anonym302,
Login200, /.env403. Erneuter echter Bexio-Abgleich auf Pi: RE-00017 Versendet,
Zahlung/Gutschrift0. Urspruenglicher Bestandshash unveraendert.

## Dokumentenserien und Sponsorenlauf (25.10.2026)

Aktiv:20261025-clubunio-sponsor-documents; Basis/Rueckweg:
20261023-clubunio-season-planning-acceptance. Additive Migrationen73/74/75
bereits gezielt auf gemeinsamer ClubUnio-DB angewendet; Pi prueft das Journal.
Neue native Webseiten Dokumentenserien, Sponsorenlauf und dessen Abrechnung,
geschuetzte Dokumentrouten sowie Portal-/Public-Testwege. Public-Links erst nach
bewusster Admin-Aktivierung, keine Aktivierung durch Deployment. Versandkonfiguration
default inaktiv, fixe Bexio-Sandboxidentitaet, Testempfaenger ausschliesslich Admin.
Schreibabbrueche bleiben bis zum Abgleich gesperrt. Keine echten Bankzahlungen.
Releasecheck: check-sponsor-documents.php zusaetzlich zu bisherigen vier Checks;
Caches erneut aufbauen, bisherige .env/Storage/Schluessel unveraendert erhalten.
Bei Ruecksprung neue Tabellen und Evidenz nicht entfernen. PHPMaker DEV/PROD,
App-API, SaaS und Betrieb unveraendert. Details und Abnahmegrenzen:
CLUBUNIO-DOCUMENT-SERIES.md, CLUBUNIO-SPONSOR-RUN.md, CLUBUNIO-SPONSOR-BILLING.md.
Deployment abgeschlossen: alle fuenf CLI-Checks erfolgreich,195 verschluesselte
Settings/46 Nachrichtenvorlagen und zwei bestehende Saisonentwuerfe unveraendert.
Login/Public/CSS/JS HTTP200, drei neue Verwaltungsseiten anonym302, /.env403.
50 neue Tests/390 Assertions bestanden; bestehende Profil-/Queue-Regression
inklusive korrigierter historischer Navigationsannahme geprueft. Vier Standard-
PDFs visuell A4 geprueft. Angemeldete Desktop-/Mobil- und neue echte Azure-/Bexio-
Abnahme bleiben offen, Browser steht bei Login. Keine echten Dateien versendet.

## Saison-Fachabnahme (23.10.2026)

Aktiv:20261023-clubunio-season-planning-acceptance, Rueckweg:
20261023-clubunio-season-planning-interactions. Page/Blade-Delta fuer Staff-Drag-
Funktion, ID-Suche und explizite Seitenbestaetigung beim Abschluss. Keine Migration,
Konfiguration oder Rechteaenderung. Cache-, Tenant-, Profil- und Entwurfschecks
erfolgreich. Verbindliche Browserabnahme ausschliesslich mit isolierten QA-Daten,
alle25 Ergebnisverknuepfungen geprueft, Vorlage/Bestand unveraendert. Temporaren
Testbereich danach entfernt und Browser auf SV Sissach zurueckgestellt.
CLUBUNIO-SEASON-ACCEPTANCE.md. PHPMaker DEV/PROD unveraendert.

## Wizard-Interaktionen (23.10.2026)

Aktiv:20261023-clubunio-season-planning-interactions, vorheriger Release
20261023-clubunio-season-planning-visual als Rueckweg erhalten. Delta: Page-Autosave
behaelt laufende Browsereingaben; Blade mit Seitenbestaetigung fuer Neue Planung
und Verwerfen. Keine Migration/Konfiguration/Rechteaenderung. Cache-, Tenant-,
Profil- und Entwurfschecks erfolgreich. Browsernachlauf: Drag/drop, volle Trainings-
zeit nach Neuladen, mobile Ansicht und Verwerfen des QA-Entwurfs136 erfolgreich.
Keine Saison verbindlich erstellt; bestehender Entwurf112 unveraendert.
CLUBUNIO-SEASON-PLANNING.md. PHPMaker DEV/PROD unveraendert.

## Wizard-Anzeige (23.10.2026)

Delta20261023-clubunio-season-planning-visual auf20261021-Saisonplanung:
Navigation unter Sport, Firmen-/ID-Fallback und Suche im Pool, Scrollbegrenzung,
CSS-Version3. Keine Migration, Rechte- oder Konfigurationsaenderung. Bestehende
Entwuerfe erhalten; Vorschau vor Abschluss frisch pruefen (erweiterte Fakten).
Aktiv deployed; Checks erfolgreich, angemeldete Desktop-/Mobil-Nachkontrolle
erfolgreich. Gefuellte Trainingszeiten und Drag-and-drop bleiben offen.
CLUBUNIO-SEASON-PLANNING.md. PHPMaker DEV/PROD unveraendert.

## Saisonplanung (21.10.2026)

Aktiv: 20261021-clubunio-season-planning, Ruecksprung:
20261019-clubunio-performance-acceptance. Sieben Webschritte, Migration72 mit zwei
neuen Planungstabellen ausschliesslich in ClubUnio. Lokaler und Pi-Code teilen
dieselbe ClubUnio-DB; Migrationsjournal verhindert Doppelanlage. Vorhandene
Konfiguration/Storage erhalten. Caches, Tenant-/Profil-/Verschluesselungschecks
erfolgreich; Login/CSS200, Wizard anonym302. Keine echte Saison/Rechnung oder
Nachricht erzeugt. Planungstabellen/Audit bei Code-Rollback erhalten.
Details und offene visuelle Abnahme: CLUBUNIO-SEASON-PLANNING.md.
API/SaaS/Betrieb und PHPMaker DEV/PROD unveraendert.

## Performance-Gesamtmessung (19.10.2026)

Delta 20261019-clubunio-performance-acceptance auf Platzwart-Basis.
Nur CLI-Messwerkzeuge und Doku, keine Runtime-/Profil-/Schemamigration.
Anwendungscode unveraendert. Wiederholungsmatrix, Sicherheitsgrenzen und
Ruecksprung: CLUBUNIO-PERFORMANCE-ACCEPTANCE.md.

## Platzwart (19.10.2026)

Delta 20261019-clubunio-caretaker auf Sync-View-Performance-Basis. Vier
Fachdateien plus gezielter CLI-Profilupdate. Keine Schemamigration.
Rollbacks sperren das schmale Profil statt alte breite Rechte zu vergeben.
Details: CLUBUNIO-CARETAKER-SCOPE.md.

## Synchronisations-/Protokollperformance (18.10.2026)

Delta 20261018-clubunio-sync-view-performance auf Trainingsplan-Performance.
Nur Synchronisationsseite und View, keine Migration/Sync-Automatisierung.
Synthetischer Vergleich mit20 Auftraegen/2000 Ereignissen und Rollback.
Pruefungen und Ruecksprung: CLUBUNIO-SYNC-VIEW-PERFORMANCE.md.

## Trainingsplan-Performance (18.10.2026)

Delta 20261018-clubunio-training-performance, Basis Dossier-UI-Fixes.
Nur Trainings-Webcontroller/-Service und Listenview; keine DB-Migration.
Synthetische Planliste/PDF/Kopie mit Rollback, kein externer KI-Aufruf.
Messung, Sicherheitspruefung und Ruecksprung:
CLUBUNIO-TRAINING-PERFORMANCE.md.

## Dossierdialoge (18.10.2026)

Delta 20261018-clubunio-dossier-ui-fixes auf Serien-/Absenzperformance-Basis.
Keine Migration oder Rechteumstellung. View-/Konfigurations-/Routencache neu
aufbauen; CSS-Version4. Pruefung/Rollback: CLUBUNIO-DOSSIER-UI-FIXES.md.

## Serien-/Absenzperformance (18.10.2026)

Delta 20261018-clubunio-series-absence-performance auf verifiziertem Release.
Zwei Planungsservices, keine Migration oder Berechtigungsumstellung.
Synthetischer CLI-Vergleich mit Rollback, keine echten Termine geaendert.
Releasepruefung und Ruecksprungbasis siehe
CLUBUNIO-SERIES-ABSENCE-PERFORMANCE.md.

## Beitrags-/Entwurfsperformance (17.10.2026)

Delta 20261017-clubunio-contribution-performance auf verifiziertem Release.
Zwei Fachservices, keine DB-/Rollenmigration. CLI-Pruefung mit synthetischen
Rollback-Entwuerfen, HTTP gesperrt, keine echte Rechnung/Bexio-Zustellung.
Messungen/Rollback: CLUBUNIO-CONTRIBUTION-PERFORMANCE.md.

## Saison-/Mehrfachaktionsperformance (17.10.2026)

Delta 20261017-clubunio-season-bulk-performance auf aktuellem Profil-Release.
Vier Fachdateien, keine Migration oder Berechtigungsumstellung. Frische
Schreibservices und Rollbackbasis erhalten. Messungen und Tests siehe
CLUBUNIO-SEASON-BULK-PERFORMANCE.md. PHPMaker DEV/PROD unveraendert.

## Dynamische Rollen (16.10.2026)

Release `20261016-clubunio-access-profiles`, aktiviert als gezieltes Delta
auf `20261016-clubunio-announcement-performance-v2`. Migrationen69/70 sind
angewendet; Aktivierung71 erfolgte nach Umschaltung auf geschuetzten Code.
Keine automatische Benutzerzuordnung. Nur-Lesen-Vorlage, Modul-/Funktionsrechte,
Untertabellen, Webaktionen und Dateizugriffe gemeinsam ausrollen.

Pruefung: 156 Bestands-Tests/1720 Assertions, 73 Profiltests/1059 Assertions,
22 Lese-/Navigationstests/441 Assertions; weitere gezielte Blade-Render-Tests.
Profil-Editor Desktop/Mobil und Benutzerliste lokal visuell geprueft.
Aktivierungscheck: `php deploy/check-access-profiles.php` erfolgreich; genau
ein Nur-Lesen-Profil angelegt. PHP-Syntax:164 geaenderte PHP-/Blade-Dateien
geprueft, Blade-Cache lokal und auf Server erfolgreich aufgebaut.
Login HTTP200, Profilverwaltung ohne Sitzung HTTP302 auf /login.
Routen-/Mandantenschutz,195 verschluesselte Parameter und46 Templates geprueft.

Ruecksprungbasis ist der obige Performance-Release. Keine Datenbankmigration
zurueckrollen: neue Profilkonten bleiben mit altem Code gesperrt statt zu Office
zu werden. Keine Secrets, Uploads oder Laufzeitdaten im Delta. PHPMaker DEV/PROD,
API, SaaS und Betrieb unveraendert. Details: CLUBUNIO-DYNAMIC-ROLES.md.

## Rundnachrichten-Performance (16.10.2026)

Gezieltes Delta 20261016-clubunio-announcement-performance-v2 auf verifiziertem
Release. Nur Resource/AnnouncementChoices und lesende CLI-Pruefung/Doku,
keine Rollen-/DB-Migration oder Legacy-Deployments. Messungen und Rollback:
CLUBUNIO-ANNOUNCEMENT-PERFORMANCE.md.

## Formular-/Lookupperformance (16.10.2026)

Gezieltes Delta 20261016-clubunio-form-performance auf verifiziertem Release.
Nur sechs Formular-/Fachdateien plus CLI-Pruefung/Doku; keine Rollen-Migration,
keine DB-Aenderung. Syntax-, Routen- und Tenantchecks vor Aktivierung.
Messung/Rollback: CLUBUNIO-FORM-PERFORMANCE.md. PHPMaker DEV/PROD unveraendert.

## PDF-/Vorschauperformance (16.10.2026)

Gezieltes Delta 20261016-clubunio-pdf-performance auf verifiziertem Release.
Keine Migration; geschuetzte PDF-Reads und OIDC-/Sandboxpruefungen erhalten.
Viewer-Assets und Blade-Teilansicht gemeinsam laden, Viewcache erneuern.
Messungen und Rollback: CLUBUNIO-PDF-PERFORMANCE.md. PHPMaker DEV/PROD unveraendert.

## Signage-/Busperformance (16.10.2026)

Gezieltes Delta 20261016-clubunio-signage-bus-performance auf aktuellem Release.
Keine Migration; bestehende Konflikt-/Revisions-/Freigabepruefungen erhalten.
Messungen, Tests und Ruecksprung: CLUBUNIO-SIGNAGE-BUS-PERFORMANCE.md.
Keine PHPMaker DEV/PROD- oder Betriebskonfiguration geaendert.

## Dossier-Auswahlaktionen (16.10.2026)

Release `20261016-clubunio-dossier-selection`, Delta auf aktuellem Release.
Bulk-Status fuer Funktionen/Sponsoring/Veranstaltungen und gezielte
Saisonuebernahme. Keine Migration, keine PHPMaker-Deployments. Installer
meldet Rollback-Release. Details: CLUBUNIO-DOSSIER-COMFORT.md.

## Listen-/Exportperformance (16.10.2026)

Delta-Release 20261016-clubunio-report-performance, auf verifiziertem aktuellem
Release aufgebaut. Keine Schemaaenderung; Konfigurations-/Routen-/Viewcache
erneuert, vorhandene Guards geprueft. Messergebnisse und Rollback:
CLUBUNIO-REPORT-PERFORMANCE.md. PHPMaker DEV/PROD unveraendert.

## Dossier-Komfortfunktionen (16.10.2026)

Release `20261016-clubunio-dossier-comfort`, Dateidelta auf aktuellem Release.
Installer nennt konkrete Rollback-Basis. Keine DB-Migration oder Legacy-
Deployments. Details: CLUBUNIO-DOSSIER-COMFORT.md.

## Spesen-/Dokumentperformance (16.10.2026)

Gezieltes Delta fuer Anmeldeliste, Spesenpositionsbuttons und bedarfsgesteuerte
Anhangvorschau. Keine DB-Migration; frische Schreibberechtigungen und private
Azure-Zugriffe erhalten. Messungen und Release:
CLUBUNIO-EXPENSE-DOCUMENT-PERFORMANCE.md.

## Weitere DB-Leseoptimierung (16.10.2026)

Release `20261016-clubunio-db-read-performance`, Basis/Ruecksprung
`20261016-clubunio-relation-actions`. Bestehenden Readkontext fuer Menue- und
Leseeinstieg verwendet, eigene Mitglieder-/Einladungsfilter in SQL verschoben.
Frische Schreib-/Portalrechte erhalten.49 Tests/683 Assertions erfolgreich.
Pi: Mitglieder1154->833ms/30->19 Queries, Planung1065->650ms/32->17,
Woche1098->662ms/35->17, Rechnungsdetail1199->961ms/37->26.
CLI-Stichproben ohne Browser/Proxy, keine SLA. Keine DB-Migration;
Caches/Guards erneuert, PHP-FPM graceful geladen, Login/Health HTTP200.
Details: CLUBUNIO-DB-READ-PERFORMANCE.md. PHPMaker DEV/PROD unveraendert.

## Untertabellen-Aktionen (16.10.2026)

Delta-Release `20261016-clubunio-relation-actions`, auf aktuellem Release
aufgebaut. Installer meldet den konkreten Ruecksprung. Keine DB-Migration.
Details: CLUBUNIO-RELATION-ACTIONS.md. PHPMaker DEV/PROD unveraendert.

## Teamplanung und Kalenderperformance (16.10.2026)

Release `20261016-clubunio-planning-performance`, Basis/Ruecksprung
`20261016-clubunio-dashboard-details-performance`. Datumsvergleiche gebuendelt,
autorisierte Teamlabels wiederverwendet, keine Berechtigungs-/Fristaenderung.
Pi: Liste941ms/32 Queries, Detail1103ms/38, Woche1175ms/35, Monat1087ms/35.
Synthetische reine Kalenderberechnung860.97->32.75ms bei gleichen Ergebnissen;
keine Browser-SLA.32 Tests/423 Assertions erfolgreich. Keine DB-Migration.
Caches/Guards aktualisiert, PHP-FPM graceful geladen, Login/Health HTTP200.
Details: CLUBUNIO-PLANNING-PERFORMANCE.md. PHPMaker DEV/PROD unveraendert.

## Dashboard- und Detailperformance (16.10.2026)

Release `20261016-clubunio-dashboard-details-performance`, Basis/Ruecksprung
`20261016-clubunio-dossier-lifecycle`. Kennzahlen504->202ms/16->6 Queries;
zehn Widgets sequenziell2030->1586ms/63->51; Rechnungsdetail1555->1221ms,
Refresh885->635ms. Mitglieder-/Spesendossiers mitgeprueft, Rechte unveraendert.
54 Tests/634 Assertions erfolgreich; keine DB-Migration. Config-/Route-/
Viewcache und Guards OK, PHP-FPM graceful reload, Login/Health HTTP200.
Details und Messgrenzen: CLUBUNIO-DASHBOARD-DETAIL-PERFORMANCE.md.
PHPMaker DEV/PROD, API und SaaS unveraendert.

## Dossier-Aktivstatus und Kopien (16.10.2026)

Release `20261016-clubunio-dossier-lifecycle`, Delta auf aktuellem Release.
Nur Funktionen, Sponsoring und Veranstaltungszuordnungen; keine DB-Migration.
Details: CLUBUNIO-DOSSIER-LIFECYCLE.md. PHPMaker DEV/PROD unveraendert.

## Filter und Suche optimiert (16.10.2026)

Release `20261016-clubunio-filter-performance`, Basis/Ruecksprung
`20261016-clubunio-dossier-finance`. Rendering mit begrenztem Rollen-Snapshot,
Aktionen/Eingaben weiterhin frisch. Mitglieder-Suche4471->410ms/160->11 Queries,
Filter plus Suche4313->428ms/161->12; Rechnungen452ms, Spesen448ms.
CLI-Lifecycle-Stichproben, keine Browser-/Lasttest-SLA. GET unveraendert schnell.
Config-/Route-/Viewcache erneuert, graceful FPM reload, Guardchecker und
HTTP200 fuer /login und /up erfolgreich. Keine DB-/Pool-/Netzwerkaenderung.
Details, Tests und Upgradegrenzen: CLUBUNIO-PERFORMANCE.md.
PHPMaker DEV/PROD, API und SaaS unveraendert.

## Familien-, Anmeldungs- und Finanz-Fachdialoge (16.10.2026)

Release `20261016-clubunio-dossier-dialogs`, gezieltes Delta auf dem bei
Deployment aktuellen Release. Keine DB-Migration, kein echter Finanzversand.
Basis/Ruecksprung: `20261016-clubunio-filter-performance`.
Ruecksprungpfad wird vom Installer ausgegeben. Details und Testumfang:
CLUBUNIO-DOSSIER-DIALOGS.md. PHPMaker DEV/PROD unveraendert.

## Dossier-Finanzdialoge (16.10.2026)

Release `20261016-clubunio-dossier-finance`, Basis/Ruecksprung
`20261016-clubunio-season-finance`. Finanzdialoge fuer Mitglieder,
Mannschaften und Mannschaften pro Saison; keine DB-Migration.
Details: CLUBUNIO-DOSSIER-FINANCE.md. PHPMaker DEV/PROD unveraendert.

## Saison-Finanzdialoge (16.10.2026)

Release `20261016-clubunio-season-finance`, Basis/Ruecksprung
`20261016-clubunio-73-performance`. Belegkopf, Neuanlage und eingebettete
Rechnungs-/Spesenpositionen sowie interne Statusaktionen direkt in Saison.
Keine DB-Migration, kein Finanzversand im Deployment. Die Performance73-
Aenderungen bleiben erhalten. Details: CLUBUNIO-SEASON-FINANCE.md.
PHPMaker DEV/PROD unveraendert.

## Performance73 bereitgestellt (16.10.2026)

Gemessen: ca.12GiB RAM verfuegbar, CPU99% frei; FPM max_children4 erreicht.
Hauptengpass wiederholte Rollenabfragen: Mitglieder278 Queries/7.9s, Rechnungen
145/4.2s und Spesen146/4.3s im lesenden Pi-CLI-Profil. GET-Requestkontext und
gebuendeltes Tenant-Laden lokal Mitglieder30 Queries/1.2s, Rechnungen33/1.1s.
Schreibrechte bleiben frisch, Snapshot wird nach jedem GET verworfen.
46 Tests485 Assertions erfolgreich,1 optionaler Azuretest ausgelassen.
Aktuell20261016-clubunio-73-performance, Ruecksprung Navigation-QA. Fremde
Finanzdateien unveraendert. Pi-Nachmessung: Mitglieder1.07s/30 Queries,
Rechnungen1.20s/33 und Spesen1.17s/33, zuvor7.92s/278,4.20s/145,4.28s/146.
FPM-Pool dynamic2-8 statt ondemand4;256M je Anfrage unveraendert. Validiert,
graceful geladen; Backup20261016T064300-4082078 unter
/var/backups/clubunio-fpm-performance. Caches/Guards195Settings46Vorlagen OK.
Livewire-POST-Rendering bewusst weiter mit frischen Rechten, separat zu messen.
Details und Ruecknahme: CLUBUNIO-PERFORMANCE.md.

## Menuesuche: Sichtpruefung (16.10.2026)

Delta 20261016-clubunio-navigation-qa auf Basis des aktuellen Releases72:
Filament-Gruppen bei Suchtreffern korrekt oeffnen, Assetversion3.
Keine DB-Migration. Lokale Desktop-/Mobile-Pruefung und 11 Tests/117 Assertions.
Releasearchiv enthaelt nur Navigationsassets, Brand-Head und Dokumentation.

## Nginx-Wiederanlauf abgesichert (16.10.2026)

Explizit beauftragter Betriebsschutz nach dem heutigen Adressausfall:
Systemd-Drop-in Restart=on-failure, RestartSec=10s, StartLimitIntervalSec=0.
Automatische erneute Starts auch nach fehlgeschlagenem ExecStartPre/nginx -t;
manueller Stop bleibt respektiert. Installiert ohne Nginx-Neustart, vorhandene
listen-/Proxy-/Firewallregeln unveraendert. Backup unter
/var/backups/clubunio-nginx-recovery/20261016T062439-4075122.
Details, Testverfahren und Ruecknahme: CLUBUNIO-NGINX-RECOVERY.md.
Isolierter echter Bind-/ExecStartPre-Fehler automatisch wiederholt; nach
Testadresswechsel selbstheilend HTTP200. Bewusster Stop bleibt gestoppt,
Testunit aufgeraeumt. Drop-in-Hash identisch, bash -n/systemd-Verify/nginx -t OK.
Oeffentliche /login und /up abschliessend HTTP200, Nginx seit08:18:56 unveraendert
aktiv. Keine Appdateien deployt oder Datenbanken angefasst.

## Erreichbarkeit wiederhergestellt (16.10.2026)

Oeffentlicher Login meldete502 vom vorgeschalteten Proxy. Nginx war seit06:46
CEST gestoppt: Neustart scheiterte beim Binden an192.168.3.157:8092 mit
Cannot assign requested address. PHP8.3-FPM lief, Release72 und Speicherplatz
waren unauffaellig. Adresse war bei Pruefung wieder auf wlan0 vorhanden.
Konfiguration erfolgreich geprueft, Nginx um08:18 CEST gestartet. Oeffentliche
GETs /login und /up danach HTTP200, Loginformular vorhanden. Keine Aenderung
an Appcode, Proxyregeln, DB oder bestehendem PHPMaker DEV/PROD. Lokaler
Ordnerwechsel war nicht die Ursache. Ausloeser der temporaer fehlenden Adresse
nicht abschliessend untersucht; keine neue Restart-/Netzwerkautomation gesetzt.

Aktuell: `20261016-clubunio-72-uploads`, Basis/Ruecksprung
`20261016-clubunio-navigation`. Eigene additive Migration68; keine Altdateien
geloescht.58Tests432Assertions inkl. echtem privaten Azuretest erfolgreich.
Caches/Checker und17 Quellhashes OK, Azurefilter Desktop/Mobil390px geprueft.
Abschliessend23 Delta-Dateihashes identisch; Finanzregression33/161 ebenfalls OK.
GS-00005 auf RE-00013 verrechnet,10.00 Rueckfluss bestaetigt, Restrechnung10.00.
Details und Ruecknahme: CLUBUNIO-DOCUMENT-UPLOADS.md.

Vorher: `20261016-clubunio-navigation`, Ruecksprung `20261016-clubunio-workspace-editing-v2`.
Aufgabenorientiertes Menue und Einstellungen-Uebersicht unter /configuration.
11 Tests117 Assertions erfolgreich; keine DB-Migration. Caches/Checker OK.
Nur ClubUnio aktualisiert. Details: CLUBUNIO-NAVIGATION.md.

Historisch: `20261016-clubunio-workspace-editing-v2`, Ruecksprung `20261016-clubunio-71-sync-final`.
Navigation/Mitgliederdossier und direkte Zuordnungsdialoge, keine DB-Migration.
Aus dem aktuellen Sync71-Release geklont; dessen Aenderungen bleiben erhalten.
Config-/Routen-/Viewcache und Mandantenchecker erfolgreich, Login HTTP200.
Tests:9/104 neu plus31/353 Regressionen (1 optionaler Livetest ausgelassen).
Visuelle Anmeldung noch ausstehend. Details: CLUBUNIO-WORKSPACE-EDITING.md.
PHPMaker DEV/PROD unveraendert.

Release70 historisch: `20261015-clubunio-70-mobile`, Ruecksprung69.
Mobile Wortumbrueche und zusammenhaengende Reservations-Klickflaeche korrigiert.
Live390px: Bus/VW lesbar, Klick navigiert /bus/16; Planung kein Seitenoverflow.
Desktop1440px ebenfalls geprueft. Config/Route/Viewcache erneuert, Checker OK.
Keine DB-Migration/Providerwrites. DEV/PROD unveraendert. Details:WORKSPACE.

Release69: `20261015-clubunio-69-admin-workspace`, Ruecksprung68.
Bexio-Verbindungsseite in normaler Verwaltung; Dokument-/PDF-URLs ohne Verein.
Alle bisherigen Objektberechtigungen und OAuth-Callbacks erhalten. Keine
DB-Migration oder Aenderung der Bexio-Verbindung. Nur Delta auf Basis68.
21 Tests/273 Assertions mit Routencache erfolgreich; weitere Dokument-/Material-
Tests:19 erfolgreich,1 optionaler Azure-Livetest ausgelassen,176 Assertions.
Browsersteuerung derzeit
nicht verfuegbar; neue Bexio-Ansicht noch nicht visuell abgenommen.
Details und bewusste Ausnahmen: CLUBUNIO-WORKSPACE.md. DEV/PROD unveraendert.

Release68 aktiv: `20261015-clubunio-68-workspace`, Ruecksprung67.
Bus und Teamplanung in gemeinsamer Filament-Navigation, saubere /bus- und
/planning-URLs, Sitzungsmandant samt Formular-/Livewire-Revisionsschutz.
Keine DB-Migration. 51 Tests/485 Assertions mit aktivem Routencache erfolgreich.
Zusaetzlicher Gast-/Deep-Link-Test1/14 erfolgreich; Planungslinks gehen ohne
Anmeldung auf /login statt auf den getrennten Portal-Login (live302 geprueft).
Angemeldete Desktoppruefung: Busliste, Busdetail /bus/16, Teamplanung und
Weiterleitung des alten Planungs-Lesezeichens erfolgreich. Mobile Browser-
Pruefung wegen Verbindungsabbruch der Browsersteuerung nicht abgeschlossen.
Config-/Routen-/Viewcache auf Pi erneuert, FPM geladen, Route-Checker erfolgreich.
Release67 als Basis komplett erhalten, nur eigenes Workspace-Delta hinzugefuegt.
Details/Migrationshinweise: CLUBUNIO-WORKSPACE.md. PHPMaker DEV/PROD unveraendert.

Release67 aktiv: `20261015-clubunio-67-customer-credits`, Ruecksprung66.
Eigene additive Migration66: Kundenguthaben/Verrechnungsjournal, Dossierwerte.
55 Tests392 Assertions plus abschliessend8/112 (ueberlappend) erfolgreich.
PMP-Metadatencheck104 Objekte OK, angemeldete neue Webliste auf Pi geprueft,
Servicehashes lokal/Pi identisch.195 Settings/46 Vorlagen/Outbound aus.
RE-00006/ClubUnio-Korrektur18 weiterhin Bexio-Gutschrift0: manuelle Anlage und
Live-Teilkorrektur nicht abgeschlossen; keine echten Bankzahlungen oder Mails.
Paket aus Basis66 plus explizitem Finanzdelta gebaut; nebenlaeufige lokale
Workspace-/Navigationsaenderungen bewusst nicht deployed/committed.
Details und Restgrenzen:CLUBUNIO-CUSTOMER-CREDITS.md.

Release66 aktiv: `20261015-clubunio-66-signage-design`, Ruecksprung65.
Vereinsdesign und kompakte TV-Ansicht, eigene additive Migration65 angewendet.
27 Tests/158 Assertions erfolgreich. Oeffentliche Signage/CSS HTTP200,
195 Settings/46 Vorlagen, Outbound aus. Layout mit synthetischen40 Spielen
bei1024x768 sowie Desktop/Mobil geprueft, automatischer Seitenwechsel bestaetigt.
Details und Bedienung: CLUBUNIO-SIGNAGE-DESIGN.md.

Release65 aktiv: `20261015-clubunio-65-public-web`, Ruecksprung64.
Signage-Alias repariert, oeffentliche Signage/Testanmeldung und Migration64.
Zugaenge/Schutz/Abnahmegrenzen: CLUBUNIO-PUBLIC-WEB.md. Outbound aus.
Regression29/168 und finaler Public-Web-Nachlauf12/77 (ueberlappend) erfolgreich,
letzter Lauf mit aktivem Routen-Cache. Beide oeffentlichen Seiten/CSS200,
POST ohne CSRF419. Quellhashes lokal/Pi gleich,191 Settings/46 Vorlagen geprueft.
69 Bestandsanmeldungen unveraendert, synthetische Testdaten zurueckgerollt.
Azure-Uploads gemockt; keine manuelle Browserabnahme (Chrome blockiert).

Release64 aktiv: `20261015-clubunio-64-invoice-transfer`, Ruecksprung63.
Direkter Sandbox-Rechnungsbutton, separate Testkontakte und additive Migration63.
Live synthetisch RE-00010/CHF1.00/Entwurf7, PDF-Guard erfolgreich.
Details: CLUBUNIO-INVOICE-TRANSFER.md. Outbound bleibt aus, keine Bankzahlung.
Regression32/246 und68/311 (teilweise ueberlappend), finaler Nachlauf8/45
erfolgreich. Pi-Lesetest/Quellhashes passen, Login200/geschuetzte Rechnung302,
189 Settings/46 Vorlagen geprueft. Keine manuelle Browserabnahme: Chrome-
Erweiterungsfenster blockiert Automation; Webaktion automatisiert getestet.

Release63: `20261015-clubunio-63-credit-allocation`, Ruecksprung62.
Konkreter GS-00004-Rueckfluss auf RE-00009, Webauswahl und Provider-ID-Pruefung.
Keine Migration, Outbound unveraendert aus. Details: CLUBUNIO-CREDIT-ALLOCATION.md.
59 Tests/394 Assertions plus ueberlappender Doppelschutz-Nachlauf1/2 erfolgreich.
Live-Sandboxwerte auf Pi lesend bestaetigt, Quellhashes identisch,
189 verschluesselte Settings/46 Vorlagen. Keine echten Bank-/Versandaktionen.

Release62: `20261015-clubunio-62-material-receipts`, Ruecksprung61.
Materialuebergaben/Empfangsbestaetigung und historische Quittung, Migration61/62.
Weitere18 private archivierte Altplaene, elf Zuordnungen offen. Outbound aus.
Details: CLUBUNIO-MATERIAL-RECEIPTS.md. Bexio-Gutschriftrueckfluss noch ausstehend.
53 Tests/496 Assertions erfolgreich, angemeldete neue Listen/Erfassungsmaske
geprueft. Beide historischen Azure-PDFs auf Pi200/Hash passend, keine Testbelege
oder Bestaetigungen gespeichert. 189 Settings/46 Vorlagen, Outbound aus.

Release61: `20261015-clubunio-61-announcements`, Ruecksprung60.
Interne Web-Ankuendigungen/Rundnachrichten, additive eigene Migration60.
Keine externe Zustellung, keine echten Nachrichten aus Tests. Branding60 bleibt.
Details: CLUBUNIO-ANNOUNCEMENTS.md.

Release60: `20261015-clubunio-60-blue-brand`, Ruecksprung59.
Blaue SVG-Identitaet, Login/Navigation/Portal/Favicon, versioniertes CSS.
Keine DB-/ENV-Aenderung. Details: CLUBUNIO-BLUE-BRAND.md.

Release59: `20261015-clubunio-59-member-changes`, Ruecksprung58.
Eigene additive Migration59, Mitgliederantraege und allgemeine Dokumentpflege.
Private Azure-Praefixe, explizite Portal-Freigabe, interne Notifications;
kein Versand an echte Empfaenger. Details: CLUBUNIO-MEMBER-CHANGES-DOCUMENTS.md.

Release58: `20261015-clubunio-58-pmp-parity`, Ruecksprung57.
Eigene Migration58: Revisionsfelder fuer Dossier-/Stammdatenpflege.
PMP-Abgleich/Abgrenzung: CLUBUNIO-PMP-ACCEPTANCE.md und CLUBUNIO-PMP-COVERAGE.md.

Release57: `20261015-clubunio-57-registration-completion`, Ruecksprung56.
Eigene additive Migration57. Mitgliederanmeldungen/Wiedereintritt, private
ClubUnio-Azure-Uploads und gezielter Testmailversand; externe Pushzustellung aus.
Details: CLUBUNIO-REGISTRATION-COMPLETION.md. PHPMaker DEV/PROD unveraendert.

Release56: `20261015-clubunio-56-training-keybox-instagram`, Ruecksprung55.
Eigene additive Migrationen55/56. Keine echte Schluesselboxausgabe, kein Versand
und keine Bankzahlung. Details: CLUBUNIO-TRAINING-KEYBOX-INSTAGRAM.md.

## Verbindlicher Releaseabschluss

Nach jedem Release Aenderungen und Secret-Ausschluesse pruefen, committen
und mit origin im ClubUnio-Repository synchronisieren. Arbeitsbaum und
Remote-Abgleich abschliessend kontrollieren; Pushfehler offen melden.
Private ENV-Dateien, Uploads, Logs und Testartefakte bleiben ausgeschlossen.

## Fachpaket55: Gutschriften und Rueckerstattungen

Aktiv20261014-clubunio-55-financial-corrections auf Basis54-tenant-navigation.
Eigene Migration52/53/54 angewendet, keine PHPMaker-DEV-/PROD-Aenderung.
Storno-Gutschrift33 bestaetigt, steuerhaltige Teilgutschrift10 lokal freigegeben;
manuelle Bexio-Anlage noch offen. Live Bexio7 Eingangslista15/Total10/Guthaben5,
manueller Rueckerstattungsnachweis5 ausdruecklich simuliert, keine Bankzahlung.
Details/Abnahmegrenzen: CLUBUNIO-CREDITS-REFUNDS.md.
Regression62Tests/440Assertions erfolgreich mit gecachten Routen, eigener
DB/Rollback-Fixtures. Nachlauf15/77 einschliesslich expliziter Zeitoffsets.
Angemeldete Listen/Dossiers und Gutschriftsdialog Desktop/390px geprueft.
Providerwerte/Journal idempotent, 189 Settings/42 Vorlagen/Outbound aus
verifiziert. Kurze URLs/Tenant-Middleware auf Pi geprueft, Ruecksprung54.
Zeitoffsets nur neue Modelle/Snapshotwrites; drei synthetische Belege und
deren Finanzsnapshot auditiert korrigiert. Kein globaler Altbestand-Update.

## Release54: mandantenlose Verwaltungs-URLs

https://dev.clubunio.ch/login und / als Dashboard; /members, /invoices usw.
Mandant serverseitig aus eigener Mitgliedschaft, Wechsel ueber Dropdown.
Keine DB/ENV-Aenderung; Ruecksprung53. Details/Testgrenzen:
CLUBUNIO-TENANT-NAVIGATION.md.

14.10.2026 Routingkorrektur: Assetordner public/clubunio darf Panelroute
nicht verdecken. Nginx try_files ohne Verzeichnispruefung; beide neuen
Domainwurzeln erreichen jetzt HTTPS-Login200 ohne internen Port. CSS200.
Details CLUBUNIO-DOMAINS.md. PHP-Release53 unveraendert.

## Zentraler Bexio-Callback Release53-bexio-domain

Hauptdomain https://dev.clubunio.ch, APP_URL entsprechend umgestellt.
Verbindung /integrations/bexio, Callback /integrations/bexio/callback.
Alte Routen kompatibel; Filament-Pfade unveraendert. Keine DB-Migration.
Details/Abnahmegrenzen: CLUBUNIO-BEXIO-DOMAIN.md.

## Domainvorbereitung 14.10.2026

dev.clubunio.ch am Pi zugelassen; dev.clubunio.com leitet auf .ch weiter.
HTTPS ueber Proxy mit DNS-Override erfolgreich (200/308), alter Login200.
Oeffentlich beide dev-Namen noch NXDOMAIN. APP_URL/Bexio und Release52
unveraendert; Mandantenpfade noch nicht entfernt. Details/weitere Schritte:
[CLUBUNIO-DOMAINS.md](CLUBUNIO-DOMAINS.md).

## Freie Rechnungen und Steuern Release52, 14.10.2026

Aktiv:20261014-clubunio-52, Ruecksprung51 erhalten. Migration50/51 bereits
auf der eigenen gemeinsamen PostgreSQL-DB ausgefuehrt. Manuelle Kategorien,
Steuersnapshots und CHF-Rundung inklusive Web/Portal/PDF/Finanzabgleich.
Live Bexio6 CHF40.25 bisBezahlt/Rest0, Bexio7/8/9 Draft-Pruefungen bestanden.
Regression41/324 und fokussierte Nachlaeufe erfolgreich (ueberlappend).
Webdialog in angemeldeter Sitzung auf Desktop und Mobilgeraet geprueft.
Keine realen Forderungen, Bankzahlungen oder Emails; PHPMaker DEV/PROD unveraendert.
Details CLUBUNIO-GENERAL-INVOICES.md.

## Artikel-/Steuerkatalog Release51, 14.10.2026

Aktiv: 20261014-clubunio-51, Ruecksprung50 erhalten. Quelle beruecksichtigt
fertige technische Umbenennung. Eigene Migration48/49 bereits angewendet.
Live Testartikel1 und Rechnung8371/Bexio5 CHF10 accepted, idempotent.
Keine echten Zahlungen/Emails. Steuerpflichtiger Versand bleibt gesperrt.
Details/Testgrenzen: CLUBUNIO-BEXIO-CATALOG.md.
Deployment mit Caches/Autoload,189 verschluesselte Settings/42 Vorlagen und
Outbound aus verifiziert. Login200/Katalog unangemeldet302. Server-CLI
bestaetigt dieselben Fixture-IDs, Quellhashes fuer Katalogservice/Fixture/
Resource stimmen lokal/Pi. Angemeldete visuelle Abnahme steht noch aus.
Finaler Nachlauf4 Tests/51 Assertions erfolgreich (Eltern-/Generalversand,
Timeout-Artikel und lokale Rechnungsfreigabe).

## Technische Umbenennung Release50, 14.10.2026

Aktiv: 20261014-clubunio-50; Ruecksprung49 erhalten. Namespace/Guards/Panel/
interne DB-Verbindung/Quelldateien/CLI jetzt ClubUnio. Physische DB/Schema,
Callback und bestehende Dokument-URLs unveraendert. Keine Migration.
Autoload/Caches neu,189 Settings/42 Vorlagen geprueft, HTTPS200 und alte
Login-Weiterleitung geprueft. Details: CLUBUNIO-REBRAND.md.

## PDF-Vorschau, Release49, 14.10.2026

Aktiv releases/20261014-clubunio-49, Ruecksprung Release48 erhalten.
Geschuetzte PDF.js-Vorschau mit lokalen Assets im Rechnungs-SlideOver.
Keine DB-Migration. Artikel/Steuern nur vorbereitet, Versand unveraendert.
Pruefung und offene Abnahme: CLUBUNIO-PDF-PREVIEW.md.
Regression 19 Tests/145 Assertions bestanden. Login-Redirect302, lokale
Renderer-/Worker-Assets200 mit application/javascript verifiziert.

## Finanzabgleich und Testzahlungen, Release48, 14.10.2026

Aktiv releases/20261014-clubunio-48, Ruecksprung clubunio-brand erhalten.
Neue Benennung und /clubunio-Zugang aus vorherigem Branding-Release uebernommen.

Rechnung7765/Bexio3 live: zwei Buchungen10/10, Status8->16->9, Rest10->0,
Zahlungs-IDs5/7, beide accepted. Spesen1114/Bill ebb98b7c-ac67-4ce0-bda4-b0e598c8a708:
BOOKED -> MANUAL -> PAID, Zahlung81261068-a919-413b-ac41-2aa89e81fb2b,
Rest0, lokal B und ein expense.paid-Ereignis. Zahlungsdetail MANUAL/PAID,
Datum/Konto/Notiz/Betrag stimmen, banking_payment_id fehlt. Keine Bankuebermittlung.
Eltern-Storno7950 mit Gutschrift33/Rest0 abgeglichen.
Migration47 auf gemeinsamer eigener DB: Finanzsnapshot und Aktionsjournal.
Offene Listen/Dashboard/CSV nutzen geprueften Restbetrag, alte Imports bleiben
mit Positionsregeln kompatibel. Keine neuen Parameter/Jobs, Outbound aus.
Details und verbleibende Grenzen: CLUBUNIO-FINANCIAL-SANDBOX.md.
Gezielte Regression26/179,5/55,3/33 (ueberlappende Laeufe), Dashboard2/21
erfolgreich. Finaler Nachlauf8/90 mit lokaler Freigabe/Positionsschutz und
neuem Verwaltungszugang bestanden. Dossier-Nachlauf2/29 mit Rechnung/Spesen
HTTP200 und sichtbaren Finanzfeldern bestanden. Quellhashes Finanzaktion/Abgleich/Dashboard
lokal/Pi identisch. Servernachtest: Rechnung9/Rest0, SpesenB/Rest0/1Paid-Ereignis,
alle4 Finanzaktionen accepted; MANUAL/PAID und keine banking_payment_id.
189 verschluesselte Einstellungen/42 Vorlagen verifiziert, Outbound deaktiviert.
Browser-Anmeldung nach Branding abgelaufen; angemeldete visuelle Nachpruefung
steht noch aus. Webaktionen/Ansichten automatisiert mit Livewire geprueft.
PHPMaker DEV/PROD,API,SaaS,Betrieb unveraendert; ClubUnio-Branding erhalten.


## Rechnungsprozess Sandbox, Release47, 14.10.2026

Aktiv releases/20261014-clubora-47, Ruecksprung46 erhalten. Migration45/46
auf eigener gemeinsamer ClubUnio-DB angewendet. Eltern-Testrechnung7950/Bexio4,
CHF33 nach7 Rabatt, Freigabe8 und Stornierung19 live erfolgreich. Positionsstatus
und Workflow cancelled. QR-PDF vor Storno200/106120 Bytes visuell und per
QR-Decoder geprueft; nach Storno Pi200/109159 Bytes. Browser-PDF-Request im
Nginx-Log200; Chrome-Vorschaufenster blieb in der Automationsansicht weiss,
daher eingebettete Darstellung dort nicht visuell bestaetigt. Das PDF selbst
ist lesbar. Sandbox-Seite/Rechnungsdossier angemeldet auf Pi geprueft.
Regression75 Tests/343 Assertions, anschliessend4 gezielte Lebenszyklus-Tests
mit35 Assertions (ueberlappend) nach Workflow-Nachbesserung erfolgreich.
Outbound aus;189 verschluesselte Einstellungen/42 Vorlagen geprueft.
Keine neuen Jobs, keine Zahlungen/Mails. PHPMaker DEV/PROD,API,SaaS,Betrieb ausgenommen.
Details: CLUBUNIO-INVOICE-SANDBOX.md; Migrationsplan: CLUBUNIO-ROADMAP.md.


## Allgemeiner Sandbox-Webversand, Release46, 14.10.2026

Aktiv releases/20261014-clubora-46. Migration44 auf eigener gemeinsamer DB
angewendet. Versandpruefung mit expliziter Admin-Sandboxaktion, mehrere Belege,
allgemeine Positions-/Rabatt-/Azure-Pruefung, Statusabgleich auf accepted-Fixtures
begrenzt. Rechnung7765 -> Bexio3, Spesen1114 -> Bill
ebb98b7c-ac67-4ce0-bda4-b0e598c8a708, jeCHF20/2Positionen, beide accepted.
Live Status7 auf Rechnung/Positionen uebernommen; DRAFT bei Spesen unveraendert.
Pi-Nachtest Checks180/181 beide unveraendert. FPM/Scheduler aktiv, Outbound aus,
189 verschluesselte Einstellungen und42 Vorlagen geprueft. Keine neuen Jobs.
Regression31 Tests/183 Assertions plus zweiter Lauf59 Tests/220 Assertions
(ueberlappende Suites, inklusive neuem Livewire-/Azure-PDF-/PAID-Test).
Angemeldete Desktopansichten Sandbox/Versand/Abgleich und mobile Versandansicht
390px geprueft. Tabellenabstaende/Live-Ergebnislink nachgebessert, Viewcache neu.
Archiv46 anschliessend mit finalen Quellen/Dokumenten aktualisiert.
Rollback45 vorhanden, aber kein Weiterbetrieb des Versands mit dessen alter
Ein-Beleg-Annahme. Auftraege zuerst pruefen, keine automatische DB-Rueckmigration.
Live-PAID bleibt separate Fachabnahme; automatisiert getestet, keine Zahlung.
Details/Migrationsgrenzen: CLUBUNIO-GENERAL-SANDBOX.md und CLUBUNIO-ROADMAP.md.
PHPMaker DEV/PROD,API,SaaS und Betrieb unveraendert.

## Release45 Nachtest nach OAuth-Anmeldung, 14.10.2026

Scope-Blocker behoben, neue Sandbox-Verbindung geprueft. Spesen1083 mit PDF
erfolgreich angelegt (beide POST201) und lesend verifiziert; accepted.
Bill-UUID7b605483-9abb-4e9f-a5d8-86b7348886aa. Korrektur Rueckpruefung:
amount_calc statt gross, CHF und manual_amount=false. Service auf aktuellem
Release45 gezielt ersetzt, php8.3-fpm reload erfolgreich; Archivstand enthaelt
diesen Nachpatch noch nicht. Regression9/42 erfolgreich. Keine erneute Bill-Anlage,
keine Zahlungen, kein allgemeiner Versand. PHPMaker DEV/PROD unberuehrt.

## Sandbox-Webversand 14.10.2026, Release45

Aktiv: releases/20261014-clubora-45, Ruecksprung44 erhalten. Migration43 auf
eigener gemeinsamer ClubUnio-DB angewendet; keine PHPMaker-Aenderungen.
Adminseite Finanzen > Bexio-Sandbox: feste Testbelege, bestaetigter Liveversand,
Schrittjournal und lesender Abgleich. Allgemeiner Versand bleibt Simulation.
Rechnung7688 -> Sandbox2 erfolgreich (201, CHF25, Entwurf); Spesen1083 noch
blockiert: PDF-Upload403 wegen fehlendem file-Scope, keine Bill angelegt.
file ist inzwischen konfiguriert; Benutzer muss erneut SVS Api Test verbinden,
dann Verbindung pruefen, Upload wieder freigeben und explizit senden.
Bis dahin einschliesslich PDF keine Nutzung der alten OAuth-Verbindung.
36 Tests/239 Assertions erfolgreich; Login200, anonymer Seitenzugriff302,
FPM/Scheduler aktiv. Angemeldete Desktopansicht auf Pi visuell geprueft.
Tabellenabstaende nach Archiv-Deployment gezielt in der Blade-Datei korrigiert
und Viewcache erneuert; urspruengliches Release45-Archiv enthaelt diesen kleinen
Darstellungspatch noch nicht. Aktuelle lokale Quelle und Pi-View stimmen ueberein.
Ruecksprung entfernt keine Testbelege/Migrationen und ersetzt keine OAuth-Neuanmeldung.
Details und Resttest in CLUBUNIO-BEXIO-SANDBOX.md, Migrationsplan CLUBUNIO-ROADMAP.md.
PHPMaker DEV/PROD unveraendert; Outbound aus, keine Zahlungen/Mitgliedernachrichten.

## Bexio-Sandbox-Verbindung 14.10.2026

Release43 unveraendert; Diagnosewerkzeug clubunio-bexio-sandbox-inspect.php auf Pi
ergaenzt. Sandbox SVS Api Test: Firmenprofil/Kontakte/Rechnungen HTTP200.
OpenID-Refresh auf Pi erfolgreich. Lokale Grunddatenanlage und PDF-Test separat
in CLUBUNIO-BEXIO-SANDBOX.md dokumentiert. Kein neuer Web-Schreibadapter,
keine Migration und kein allgemeiner Versand aktiviert.

## Altlisten-Abgleich 14.10.2026

Release20261014-clubora-43: Schluesselliste und Spots-Versandliste; Details in
CLUBUNIO-LEGACY-REPORTS.md. Migration40/41 eigene gemeinsame ClubUnio-DB angewendet.
20 von20 importierten Schluesseln vorhanden,509 Einzelmitglieder/88 Familien im
aktuellen Spots-Bericht. Keine PHPMaker-Aenderung, kein realer Versand/Hardwareaufruf.
12 gezielte Tests/190 Assertions erfolgreich: Berichte,Filter/CSV,gespeicherte
Ansichten,Statuspflege,Berechtigungen. Blade-Kompilierung erfolgreich.
Angemeldete visuelle Benutzerabnahme weiter offen. Trainingsplaene nur strukturell
geprueft, nicht importiert. Bexio unveraendert bis zur Sandbox.
Release43 aktiv, Ruecksprung42 erhalten. Login HTTP200, beide neuen Listen
HTTP302 ohne Anmeldung; PHP-FPM/Scheduler aktiv.189 verschluesselte Einstellungen
und42 Nachrichtenvorlagen geprueft, Outbound weiterhin aus.

## Listen, Signage, Bus und KI-Training 14.10.2026

Release20261014-clubora-42: Web-Ergaenzungen, Migration000039 auf gemeinsamer
eigener ClubUnio-DB angewendet. Archivfeld Training und sechs Bankadressfelder,
2838 Bankstammsaetze mit importiertem Domizil. Keine PHPMaker-DB veraendert.
Details, Abnahmematrix und verbleibende Punkte: CLUBUNIO-WEB-COMPLETION.md.
Migrationspfad/Ruecksprunggrenzen: CLUBUNIO-ROADMAP.md und Abschlussdokument.
14 historische Busreservationen weiter fachlich zuzuordnen. Keine Hardwarecodes,
kein Instagram-Token aktiviert, keine echten KI-/Bexio-Aufrufe in Tests.
Listenregression29 Tests/376 Assertions erfolgreich; ergaenzter Mitgliederlisten-
Exporttest1/15 erfolgreich. Trainings-PDF alle drei Seiten visuell geprueft.
Browser-Maskenabnahme noch offen: Chrome-Verbindung nicht nutzbar, im neuen
Codex-Browser fehlt die Anmeldung. Kein visueller Gesamt-Abnahmetest.
Finale Training-/Bus-/Signage-Regression33 Tests/225 Assertions erfolgreich.
Release42 aktiv; Ruecksprung41 erhalten. Login HTTP200, Bus/Training/Signage
HTTP302 ohne Anmeldung; PHP-FPM/Scheduler aktiv.189 verschluesselte Einstellungen
und42 Vorlagen geprueft, Outbound aus. Keine Bexio-Aenderung bis Sandbox.

## Bexio-Testablauf und Finanzkorrekturen 13.10.2026

Release20261013-clubora-41 aktiv, Ruecksprung40 erhalten. Migration000038 auf gemeinsamer
eigener ClubUnio-DB angewendet. Kein Finanz-Bestandsdatenumbau/keine neuen ini.
Transport ausschliesslich MockHandler; keine echten Bexio-Schreibaufrufe.
Finanzen: Position wiederherstellen, Storno archivieren/wiederherstellen,
Freigabe-Konsistenzpruefung. Details und Grenzen in CLUBUNIO-BEXIO-DISPATCH.md
und CLUBUNIO-INVOICES.md, Migrationspfad in CLUBUNIO-ROADMAP.md.

16 Rechnungstests/195 Assertions erfolgreich inklusive Livewire-Aktionen,
PDF und frischer Berechtigung. Blade-Kompilierung erfolgreich.
Visuelle Browserpruefung erneut durch CDP-Timeout bei
Emulation.setFocusEmulationEnabled blockiert. Kein visueller Gesamttest.
47 Transport-/Dispatchtests mit164 Assertions erfolgreich. Zusammen mit den
Rechnungstests63 Tests/359 Assertions; kein Gesamttest und kein echter Versand.
Deployment erfolgreich: Login200,geschuetzte Bexio-/Rechnungsseiten302 ohne
Anmeldung,PHP-FPM/Scheduler aktiv.189 verschluesselte Einstellungen und42
Vorlagen geprueft; Outbound weiterhin aus.

## Bexio-Spesenanhaenge 13.10.2026

Release20261013-clubora-40 aktiv, Ruecksprung39 erhalten.
Migration000037 auf gemeinsamer eigener ClubUnio-DB angewendet. Nur additive
Pruefstatistik, keine Bestandsdateien veraendert. Azure-Reads vor DB-Locks,
Fingerprint-Version4, Fehlermeldungen ohne SAS/Dateiinhalt. Echter Versand aus.
Visuelle Browserpruefung wegen CDP-Verbindungs-Timeout nicht moeglich.
Details/Grenzen und offene Transportarbeit: CLUBUNIO-BEXIO-DISPATCH.md.
45 gezielte Tests/162 Assertions erfolgreich (Dispatch, Azure-Reader,
Anhang-Grenzfaelle). Kein Gesamttest, keine echten Azure-Dateien im Test gelesen,
kein Cloud-Schreibtest. Blade-Kompilierung erfolgreich.
Login HTTP200,Versandpruefung302 ohne Anmeldung,FPM/Scheduler aktiv.
189 verschluesselte Einstellungen/42 Vorlagen geprueft,Versand aus.

## Bexio-Rechnungsempfaenger 13.10.2026

Release20261013-clubora-39 aktiv, Ruecksprung38 erhalten.
Migration000036 auf gemeinsamer eigener ClubUnio-DB angewendet; neue Felder
ohne Bestandszuordnung. 31 gezielte Tests/99 Assertions erfolgreich,
inklusive Filament-Aktion und Rollen-/Mandanten-/Revisionsschutz.
Kein Gesamttest oder echter Bexio-Schreibtest. Visuelle Browserpruefung wegen
zweier CDP-Verbindungs-Timeouts nicht moeglich. Versand weiterhin gesperrt.
Parameter unveraendert. Doku/Grenzen CLUBUNIO-BEXIO-DISPATCH.md.
Login200, Mitglieder302 ohne Anmeldung, FPM/Scheduler aktiv. 189
verschluesselte Einstellungen und42 Vorlagen geprueft, Versand aus.

## Bexio-Payload-Aufbereitung 13.10.2026

Release20261013-clubora-38 aktiv, Ruecksprung37a erhalten. Migration000035 auf
gemeinsamer eigener ClubUnio-DB angewendet; nur fehlende leere Parameter.
25 Tests/141 Assertions plus4 Grenzfalltests/8 Assertions erfolgreich.
Kein Gesamttest, keine visuelle Aenderung, kein echter Bexio-Schreibtest.
Provider-Anfragen werden ausschliesslich im Speicher vorbereitet; Parameter,
Adressdaten und Mapping im Fingerprint. Echtversand weiterhin gesperrt.
Grenzen/Parameterpflege siehe CLUBUNIO-BEXIO-DISPATCH.md. PHPMaker unveraendert.
Login HTTP200, geschuetzte Versandpruefung302 ohne Anmeldung, FPM/Scheduler aktiv.
189 verschluesselte Einstellungen/42 Vorlagen geprueft, Versand aus. Fuenf
fehlende Parameter ergaenzt; bestehende Werte unveraendert. Keine echte
Dokumentanlage, kein angemeldeter visueller Pi-Test dieses Pakets.

## Bexio-Versandpruefung 13.10.2026

Current:20261013-clubora-37a. Migration000034 auf gemeinsamer eigener ClubUnio-DB.
Release37 hatte fehlende Seitenregistrierung;37a korrigiert dies. Fuer
Ruecksprung auf vorherigen Fachstand Release36 verwenden (bleibt erhalten).
21 Tests/120 Assertions erfolgreich,anschliessend10/37 inklusive echtem
HTTP-Seitenaufruf im Integrationstest. Kein Gesamttest/visueller Browsertest.
Login200,Versandpruefung302 ohne Anmeldung,Dienste aktiv;184 Einstellungen und
42 Vorlagen geprueft,Versand aus. Kein echter Bexio-Schreibtest.
Neue Web-Simulation ohne HTTP/Tokenzugriff; keine Originaldokumente veraendert.
Kein fertiger echter Versandadapter. Grenzen siehe CLUBUNIO-BEXIO-DISPATCH.md.

## Speziallisten-Exporte 12.10.2026

Current:20261012-clubora-36, Ruecksprung35 erhalten. Keine Datenmigration
oder neuen Einstellungen.10 gezielte Tests/137 Assertions erfolgreich, inklusive
Livewire-Downloads mit Testdaten. Kein Gesamttest oder manueller echter CSV-Export.
Login200,geschuetzte Listen302 ohne Anmeldung,FPM/Scheduler aktiv.
184 verschluesselte Einstellungen/42 Vorlagen geprueft,Versand aus.
CSV fuer Ohne-Mannschaft-/Passivlisten mit bestehenden fachlichen Regeln,
Such-/Saison-/Ansichten-Erhalt und protokolliertem Download. Keine echten
Mitgliederdaten exportiert; Tests verwenden isolierte Daten mit Rollback.
Details CLUBUNIO-REPORTS.md und CLUBUNIO-ROADMAP.md. Versand bleibt aus.

## Wetter und Instagram 12.10.2026

Current:20261012-clubora-35, Ruecksprung34 erhalten. Migration000033 auf
eigener gemeinsamer ClubUnio-DB erfolgreich, vier additive Wetterparameter.
Keine bestehenden Instagram-Aktivflags veraendert, keine externen Writes.
Neuer Feed-Test9/43 und bestehende gezielte Regression28/289 erfolgreich,
gesamt37 Tests/332 Assertions. Kein Gesamttest aller Testsuiten.
Wetter live lokal/Pi und Desktop/Mobil lokal geprueft. Angemeldete Pi-Anzeige OK.
Login/CSS200, Signage ohne Anmeldung302; FPM/Scheduler aktiv.
184 verschluesselte Einstellungen und42 Vorlagen geprueft, Versand weiterhin aus.
Instagram noch deaktiviert, nur automatisiert getestet. Details/Grenzen:
CLUBUNIO-SIGNAGE-FEEDS.md, CLUBUNIO-ROADMAP.md, CLUBUNIO-FACILITIES.md.

## Vereinsstamm und Signage-Logos 12.10.2026

Current:20261012-clubora-34, Ruecksprung33 erhalten. Migration000032 und Einmalimport
auf eigener gemeinsamer ClubUnio-DB erfolgreich:1447 Vereine,3 Konfliktnummern
ohne geratenen Namen. Bestehende Wettkaempfe/Garderoben/Quellkennungen unveraendert.
Neue Maske football-clubs, Vereinslookup, Zuordnungs-Prueffilter und Signage-Logos.
Gezielte Regression:28 Tests/289 Assertions erfolgreich, inklusive bestehender
SFV-, Anlagen-, Signage- und gespeicherter Ansichten. Kein neuer Gesamttestlauf.
Desktop/Mobil-Vereinsformular, Wettkampf-Lookups und echte Signage-Logos lokal
visuell geprueft, ohne bestehende Vereine oder Wettkaempfe zu veraendern.
Keine Parameter/Aenderungen an Abhaengigkeiten; Versand weiterhin aus.
Deployment erfolgreich: Login/CSS200, Vereinsstamm/Signage ohne Anmeldung302.
Vereinsliste auch angemeldet auf dem Pi geprueft. PHP-FPM/Scheduler aktiv.
180 verschluesselte Einstellungen und42 Vorlagen geprueft, Versand aus.
Details: CLUBUNIO-FOOTBALL-CLUBS.md, CLUBUNIO-FACILITIES.md, CLUBUNIO-ROADMAP.md.
Ruecksprung33 kann die additive Tabelle behalten. Kein PHPMaker DEV/PROD-Deployment.

## Benutzerverwaltung und SFV-Sammelpruefung 12.10.2026

Current: 20261012-clubora-33, Ruecksprung32 erhalten. Migration000031 auf eigener
gemeinsamer ClubUnio-DB ausgefuehrt: Konten-/Zuordnungsrevisionen, Zuordnungs-ID,
account_roles-Lookup/FK. Keine bestehenden Konten/Rollen/Aktivflags geaendert.
Admin-only Benutzerverwaltung und SFV-Zeitraumpruefung mit atomarer Bestaetigung,
Ausblendvorschlaegen bei Absage/Wegverlegung und unveraenderten Garderoben.
Keine neue Automation, keine neuen Ini-Werte, kein Versand/externes Schreiben.
Desktop/Mobil-Kontenformular und echte SFV-Sammelvorschau lokal geprueft,
ohne echte Benutzerrechte oder Wettkaempfe zu veraendern.
Deployment abgeschlossen: Login/CSS HTTPS200, geschuetzte Konten-/SFV-Seiten302
ohne Anmeldung. PHP-FPM und bestehender Scheduler aktiv.180 verschluesselte
Einstellungen und42 Vorlagen geprueft; Versand weiterhin deaktiviert.
Breite Regression ClubUnioTest/TeamPlanningTest:151 Tests/1487 Assertions.
Anschliessender gezielter Nachtest der letzten Ergaenzungen:8 Tests/62 Assertions.
PHP-Syntax, Pint und Blade-Cache erfolgreich. Kein Gesamttest aller Testsuiten.
Ruecksprung32 kann additive Migration31 behalten. Details: CLUBUNIO-ACCOUNTS.md,
CLUBUNIO-FACILITIES.md und CLUBUNIO-ROADMAP.md. API/SaaS/Betrieb ausgeklammert.

## SFV-Wettkaempfe 12.10.2026

Current: 20261012-clubora-32, Ruecksprung31 erhalten. Migration000030 auf gemeinsamer eigener
ClubUnio-DB ausgefuehrt: zwei nullable Teamnamen-Spalten im SFV-Lesebestand.
Keine Aenderung an PHPMaker DEV/PROD oder legacy_prod. Keine neuen Parameter.
Manueller SFV-Abruf, Vorschau und bestaetigte Einzeluebernahme; Garderoben und
andere lokale Felder bleiben erhalten. Bestehende Spiele nie blind duplizieren.
16 gezielte Tests/139 Assertions erfolgreich (inklusive vorhandener SFV- und
Anlagen-/Signage-Regression). Isolierte Testdaten mit Rollback. Kein Gesamttest.
Blade-Cache und Formatpruefung erfolgreich; Desktop/Mobil lokal geprueft.
Echter SFV-Abruf und Vorschau erfolgreich, ohne bestehende Wettkaempfe zu aendern.
Ruecksprung31 kann additive Spalten behalten, keine Schema-Rueckmigration.
Vollstaendige Benutzer-/Rollenverwaltung noch offen, Zuordnungen vorhanden.
Fachdetails/Grenzen CLUBUNIO-FACILITIES.md; API/SaaS/Betrieb ausgenommen.
Deployment erfolgreich:180 verschluesselte Einstellungen und42 Vorlagen geprueft,
Versand weiterhin aus. HTTPS-Login/CSS200, SFV-Seite ohne Anmeldung302;
PHP-FPM und bestehender Scheduler aktiv. Kein neuer Cronjob eingerichtet.

## Fachlisten-Exporte 12.10.2026

Current: 20261012-clubora-31, vorher30 fuer Ruecksprung erhalten.
Spieler-/Staff-/Familien-/Bankkontenlisten mit gefiltertem CSV-Download,
Admin/Office- und Mandantenschutz, maskierter IBAN, festen Fachspalten,
Formelneutralisierung,5000-Zeilen-Limit und export_prepared-Audit.
Keine neue Migration, Parameter oder Abhaengigkeiten. Datenbestand unveraendert.
Gezielte Tests10/135 erfolgreich inklusive bestehender Finanzexport-Regression,
isolierte Testvereine und Rollback; kein neuer Gesamttestlauf.
Format-/Bladepruefung erfolgreich, Schaltflaeche lokal angemeldet Desktop/Mobil
geprueft. Kein echter Mitgliederexport bei der visuellen Pruefung erzeugt.
Deployment:180 verschluesselte Einstellungen,42 Vorlagen geprueft, Versand aus.
HTTPS-Login/CSS200, alle vier Listen ohne Anmeldung302, FPM/Scheduler aktiv.
API/SaaS/Betrieb und PHPMaker DEV/PROD unveraendert. Fachdetails/Grenzen:
CLUBUNIO-REPORTS.md. Weitere Speziallisten und Benutzerabnahme bleiben offen.

## Bus-Umbuchung und Kalender 12.10.2026

Current: 20261012-clubora-30. Release29 als Ruecksprung behalten.
Umbuchungen mit Revision/Konflikt/Audit, interne Aenderungs-/Stornonachrichten,
optionale Busanzeige/ICS im Kalender, Keybox-Zeitfenstervorschau ohne Codeausgabe.
Keine neue Schemamigration. clubunio:seed-message-templates ausgefuehrt:
42 Vorlagen, bestehende Texte unveraendert. 180 Einstellungen entschluesselbar;
outbound_enabled=false. Bei Rollback29 bleiben Daten/Vorlagen erhalten;
dessen alter Vorlagen-Pruefer kennt die zwei neuen Eventkeys noch nicht.

Gezielte Regression erfolgreich: Bus11/80 und Kalender/Vorlagen8/174,
zusammen19 Tests/254 Assertions. Kein neuer Gesamttestlauf dieser Version.
Blade-Cache/Formatpruefung erfolgreich. Desktop-/Mobilpruefung lokal angemeldet,
ohne reale Reservation zu aendern. HTTPS-Login/CSS200, geschuetzte Umbuchung
und Kalender302 ohne Anmeldung. FPM und Scheduler aktiv. Importierte18
Reservationen samt Workflowhistorie unveraendert,14 Zuordnungen offen.
API/SaaS/Betrieb und PHPMaker DEV/PROD nicht veraendert.
Details und verbleibende Keybox-/Fachabnahme: CLUBUNIO-BUS-RESERVATIONS.md.

## Busreservierungen 12.10.2026

Current: 20261012-clubora-29, vorherige Version28 als Ruecksprung erhalten.
Migration000029 nur gemeinsame ClubUnio-DB: neue Bus-/Status-/Reservationstabellen,
1 Bus und18 Reservationen aus bestehendem legacy_prod-Abzug importiert.
14 historische Reservationen mit fehlender Team-/Antragstellerzuordnung; keine
geratenen Datenkorrekturen. Workflow-Originaldaten fuer18 Eintraege erhalten.
Details, Regeln und offene Punkte: CLUBUNIO-BUS-RESERVATIONS.md.

Webmodul /bus/sv-sissach, Verwaltungseintrag Anlagen und Spielbetrieb.
Anfragen/Entscheidungen/Storno, Konflikt- und Revisionsschutz, interne Nachrichten,
Bus-/Statuspflege. API, SaaS, Cutover und echter Versand bleiben ausgenommen.
Keine PHPMaker-DEV/PROD-Aenderung. Kein neuer externer Scheduler/FCM-Versand.

Gesamtregression175 Tests/1661 Assertions bestanden; vorher fokussiert17/120.
Desktop/Mobil lokal angemeldet visuell geprueft, keine echten Formulare gespeichert.
Nach Deployment: Login200, neue Busseiten ohne Anmeldung302, CSS200;
php8.3-fpm und clubunio-scheduler.timer aktiv, current-Symlink29 bestaetigt.
180 verschluesselte Settings/40 Nachrichtenvorlagen erfolgreich geprueft,
outbound_enabled=false. Angemeldete Fachabnahme auf Pi bleibt beim Benutzer.
Ruecksprung auf28 kann additive Bus-Tabellen behalten; nicht automatisch loeschen.

## KI-Trainingsplanung 12.10.2026

Release26 deployed, Migration27 auf gemeinsamer ClubUnio-DB ausgefuehrt.
Webmodul unter /planning/sv-sissach/training-plans; Erstellen/Bearbeiten,
Teamfreigabe, bestaetigte KI-Review und PDF mit sicheren Positionsgrafiken.
32 Tests/305 Assertions erfolgreich, neutraler echter OpenAI-Test erfolgreich.
Rollback25 kann additive Tabellen behalten. Keine PHPMaker- oder App-Aenderung,
kein externer Bexio-Schreibbetrieb/Versand. Details CLUBUNIO-TRAINING-PLANS.md.
KI-Provider wartet maximal85s: ClubUnio-FastCGI-Limit120s. Am vorgeschalteten
Nginx Proxy Manager fuer Host dev-my2.svsissach.ch muss ebenfalls
`proxy_read_timeout 120s;` konfiguriert werden; Benutzer dazu angefragt.

## Bexio OpenID und SFV-Navigation 12.10.2026

Release25 erfolgreich deployed, Ruecksprung24 mit untenstehender DB-Einschraenkung.
OpenID-Verbindung nur Admin, eigener Tokenbestand, automatische Rotation und
ein PDF-Retry. Jumbojett1.0.2 plus phpseclib3.0.57 via Composer-Lock.
Fokussierte Tests9/96 erfolgreich; SFV-Pagination1/19 erfolgreich.
Migration26 bereits auf gemeinsamer ClubUnio-DB ausgefuehrt:5 alte Bexio-
Parameter entfernt,179 Settings verbleiben. Verschluesselte Sicherung nur
lokal unter storage/app/private/migration-backups; nicht oeffentlich deployen.
Account19 auf ausdruecklichen Wunsch admin statt office, auditierte Aenderung.
Alte Releases lesen entfernten BEXIO_TOKEN: bei Rollback bleibt ihr Bexio-PDF
deaktiviert, bis Codefix oder gepruefter Restore; keine PROD-Refresh-Tokens
reaktivieren. Fachliche Daten unveraendert, neue Verbindung erst nach Consent.
Details/Migrationspfad: CLUBUNIO-BEXIO-OIDC.md und CLUBUNIO-ROADMAP.md.
PHPMaker DEV/PROD und API/SaaS bleiben unberuehrt.
Regression115/1165 erfolgreich, fokussierte OIDC/PDF/Settings9/96 erfolgreich.
Consent abgeschlossen; BEXIO_OIDC_CONNECTION angelegt, jetzt180 Settings.
Echter PDF-Abruf Rechnung6790 lokal und Pi HTTP200,1893246 Bytes, PDF-Signatur
geprueft. Eigener Tokenrefresh auf Pi erfolgreich, anschliessender PDF-Abruf
ebenfalls200. Kein Legacy-Refresh-Token verwendet. Login200, OIDC-Seiten ohne
Anmeldung302, CSS200, FPM/Scheduler aktiv. Settings180/Templates40 verifiziert.

## Kalender und Terminansicht 12.10.2026

Release24 erfolgreich deployed, Ruecksprung23. Keine Datenbankmigration erforderlich.
Monat/Woche/Mannschaften, erhaltene Filter, sichtbarkeitsgeschuetzte
Ueberschneidungen und authentifizierter manueller ICS-Export.
Sabre VObject4.6.1 wird ueber composer.lock im Release installiert.
Teamplanung17 Tests/162 Assertions; abschliessend Kalender3/46 erfolgreich.
Desktop-Matrix und mobile Wochenansicht390px visuell geprueft.
Details/Migrationsgrenzen: CLUBUNIO-CALENDAR.md und CLUBUNIO-ROADMAP.md.
API/SaaS und PHPMaker DEV/PROD bleiben unveraendert.
Config/Routes/Views erneuert, Settings184/Templates40 verifiziert.
HTTPS Login200, Kalender/Export ohne Anmeldung302, CSS200.
FPM und Scheduler aktiv; bestehende Erinnerungen weiterhin alle5 Minuten.

## SFV, Gastspieler und Serien 12.10.2026

Release23 / rollback22. Additive Migration24/25 auf derselben separaten ClubUnio-DB
wie lokal ausgefuehrt. Keine neue PROD-Kopie, kein PHPMaker-Deployment.
SFV-Liveabruf lesend, explizite Uebernahme/Aktualisierung; Gaeste/Einladungen;
Serienvorschau mit atomarer Bestaetigung, Frist- und Revisionsschutz.
17 bestehende Serientermine,7 SFV-Verknuepfungen,20 aktive historische
Einzeleinladungen; Snapshot-Gaeste0. SFV-Lesetest63 Spiele erfolgreich.
Nur7 SFV-Leseparameter aktiviert, sonstige Integrationsschalter unveraendert.
Konfiguration/Secrets liegen weiter verschluesselt in tenant_settings und
privaten shared-Dateien, nicht im Deploymentarchiv. Kein FCM/echter Mailversand.
Browserpruefung: SFV-Uebernahme, Termin/Serie und mobile390px-Ansicht; keine
echten Termine/Teilnahmen durch Browserpruefung gespeichert.
Details, Tests und Migrationsgrenzen: CLUBUNIO-TEAM-PLANNING.md / ROADMAP.md.
Regression128/1270 plus zusaetzlicher Serien-Fristtest1/6 erfolgreich.
Deployment23 erfolgreich: Config/Routes/Views erneuert, Settings184/Templates40
verifiziert; HTTPS Login200, Portal200, geschuetzte SFV/Serienseiten302, CSS200.
FPM und Scheduler-Timer aktiv,5-Minuten-Erinnerungsjob weiterhin eingetragen.
SFV-Live-Lesetest direkt als www-data auf Pi erfolgreich:63 Spiele.
Abschliessender Teamplanungs-Testlauf14/116 erfolgreich.
API/SaaS bleiben geparkt. Vor Cutover Einladungen/Serien/SFV-IDs und saisonale
Team-Zuordnung erneut abgleichen; niemals Migration:fresh/erneuten Snapshot
ueber den bereits benutzten ClubUnio-Bestand laufen lassen.

## Teamplanung und Absenzen 12.10.2026

Release: 20261012-clubora-22; Teamplanung-Erstdeployment21, kompatibler Ruecksprung20.
Release22 ergaenzt die gepruefte Gastweiterleitung zur Spieler-/Eltern-Portal-Anmeldung.
Migration22/23 auf gemeinsamer neuer ClubUnio-DB und Snapshotimport ausgefuehrt.
26 aktive Termine, 451 Teilnahmen, 2 Absenzen. Keine Live-PROD-Datenmigration.
Webmodul und Portalzugriff, Fristschutz, Absenzen mit Wiederherstellung,
Teilnahme/Anwesenheit, Auswahlwerte/Farben, woechentliche Einzeltermine und
interne Erinnerungen. Bestehender Scheduler laeuft weiter, keine externe Push-
oder E-Mail-Zustellung durch Teamplanung. API/SaaS nicht erweitert.
Tests zusammen131/1264 erfolgreich, Browser Liste/Detail/Formular und mobile
Breite geprueft. Details/Migrationsgrenzen: CLUBUNIO-TEAM-PLANNING.md.
Deployment21: HTTPS Login200, geschuetzte Planung302, FPM/Config/Routes/Views
erneuert, Settings184/Templates40 geprueft. Scheduler erkennt den 5-Minuten-Job,
manueller Lauf und idempotenter Import erfolgreich. Kein PHPMaker-Deployment.
Release22 aktiv verifiziert: Planung302 zur Portal-Anmeldung, Portal200.
Zusaetzlicher Login-Weiterleitungstest1/9 erfolgreich. Systemd bestaetigt den
planmaessigen Erinnerungsjob am12.10.2026 um15:50CEST als erfolgreich.

## Invoice workflow and PDF 12.10.2026

Current release: 20261012-clubora-20; rollback: release19 (additive DB remains).
Migration000021 applied/verified on shared NEW ClubUnio DB; workflow lookup,
invoice revision and separate local processing state. No source migration.
Draft header/position editing, internal release/cancellation, 25-member season
preview batches and confirmed drafts, right-side PDF/download. Dompdf3.1.6.
Bexio document GET ignores synchronization activation; no external writes.
Full suite120 tests/1176 assertions passed; final expanded finance rerun13 tests/
148 assertions passed. Includes two added form/batch-bound tests not in full run.
Local fixture PDF rendered and visually inspected. Authenticated invoice list,
positions and right-side error panel visually checked. Real Bexio request401:
valid independent ClubUnio credential still required, no refresh of PROD token.
Deployment/config/routes/views/FPM successful; settings184/templates40 verified.
HTTPS login200; invoices/PDF302 to login; migration status21 verified on Pi.
Outbound remains disabled, no real draft created by browser checks. PHPMaker
DEV/PROD unchanged. Scope/remaining finance work: CLUBUNIO-INVOICES.md.

## Contribution preview and drafts 12.10.2026

Previous release: 20261012-clubora-19; rollback: release18. No DB migration.
Admin/office contribution preview with family discount/exemption, exact cents,
rule ambiguity checks, confirmed individual pending drafts and audit trail.
Existing seasonal contributions prevent duplicates. No release or Bexio writes.
Full regression: 116 tests / 1129 assertions passed. Final focused rerun after
UI adjustments: four tests / 31 assertions passed. Authenticated local browser
preview checked, including existing-invoice protection; no real invoice created.
Release switched, config/routes/views rebuilt, FPM reloaded. Settings184 and
templates40 verified; outbound remains disabled. HTTPS login200, protected
preview302 to login. Details: CLUBUNIO-CONTRIBUTIONS-TRAINING.md.
Finance and remaining business packages are not complete; API/SaaS deferred.
PHPMaker DEV/PROD and legacy source snapshot unchanged.

## Family and bank reports 12.10.2026

Previous release: 20261012-clubora-18; rollback: release17. No DB migration.
Two admin/office-only read-only reports with named/default saved views and
combined search/filters. IBAN masked; optional staff-season EXISTS filter.
Exact legacy semantics and remaining fields/exports: CLUBUNIO-REPORTS.md.
Full regression: 112 tests / 1098 assertions passed; Blade cache build passed.
Release switched successfully, config/routes/views rebuilt, FPM reloaded.
Encrypted settings184/templates40 verified; outbound remains disabled.
HTTPS login200, new family/bank report routes302 to login when unauthenticated.
Browser remains at login; authenticated visual acceptance still pending.
PHPMaker DEV/PROD and source snapshot unchanged. API/SaaS remain deferred.

## Facilities, display colors and dashboards 12.10.2026

Previous release: 20261012-clubora-17; rollback: release16 (new tables/columns remain).
Migration000018-20 applied to NEW shared ClubUnio DB only. Snapshot imports:
165 competitions, eight notices, three fields; 47 initial configurable colors.
Original member recorded dates preserved separately from import timestamps.
Backoffice CRUD, source-ID protection, saved date filters, internal Signage
preview and five dashboard widgets. Scope/gaps: CLUBUNIO-FACILITIES.md.
Full suite: 107 tests / 1019 assertions passed. Final date-filter hardening:
one additional focused rerun / 23 assertions passed. Blade cache build passed.
Release installed successfully, config/routes/views rebuilt, FPM reloaded.
Encrypted settings184 / templates40 verified, outbound disabled.
HTTPS login and stylesheet200; competitions/signage-preview/status-styles302
without login. Local browser reached login, authenticated visual check pending.
No real recipient delivery, no source refresh, no PHPMaker DEV/PROD changes.
Overall migration remains incomplete; API and SaaS explicitly deferred.

## Membership reports package 12.10.2026

Previous release: 20261012-clubora-16; compatible rollback: release15.
Migration000017 applied to NEW shared DB: configurable member-type reporting
flags; legacy meanings seeded only for imported SV Sissach types. Two read-only
lists with saved views and tenant/role/season scope. Details CLUBUNIO-REPORTS.md.
Full regression passed: 97 tests / 922 assertions. Release switched successfully,
config/routes/views rebuilt, FPM reloaded. Settings184/templates40 verified.
HTTPS login200, both new protected lists302 checked after deployment.
Browser reaches login; authenticated visual acceptance requires a fresh login.
No PHPMaker or external integration changes, no source refresh.

## Reports/dashboard package 12.10.2026

Previous release: 20261012-clubora-15; compatible rollback: release14.
Four read-only reports (open invoices, players, staff, payment-ready expenses),
saved views, open invoice KPIs, member age chart and expense season totals.
No migration or source refresh. See CLUBUNIO-REPORTS.md for exact semantics
and outstanding work. Three focused tests / 27 assertions passed.
Full regression: 93 tests / 884 assertions passed. Deployed successfully with
config/routes/views rebuilt and FPM reloaded. Encrypted settings184/templates40
verified, HTTPS login200 and protected open-invoices302 after release switch.
Local browser check interrupted by expired session and browser control timeout;
authenticated synthetic Livewire tests cover rendering and combined filters.

## Personal saved views release 11.10.2026

Previous release: 20261011-clubora-14; compatible rollback: release13.
Additive migration000016 already applied to NEW shared DB. Six admin/office
lists support private named/default views (CLUBUNIO-SAVED-VIEWS.md).
Full suite passed: 90 tests / 857 assertions. Local browser save dialog checked
without persisting real data. No PHPMaker/DEV/PROD or external service changes.
Deployed successfully, config/routes/views rebuilt, FPM reloaded. Encrypted
settings184 and template rendering40 verified. HTTPS login200 and protected
members302 checked after switching the release.

## Dashboard/list foundation release 11.10.2026

Previous release: 20261011-clubora-13; rollback: release12. No DB migration.
Two status distribution charts, first member flag reports, status tabs with
tenant-wide totals for registrations/expenses, central status/lookup colors in
Filament. Long-term parallel-build decision and remaining dashboard/list parity
documented in CLUBUNIO-ROADMAP.md. API/SaaS deferred, no PHPMaker changes.
86 tests / 799 assertions passed; final report count optimization additionally
tested (1 test / 9 assertions). Local browser charts and report tabs verified.
Config/routes/views rebuilt, FPM reloaded; encrypted settings184/templates40
verified. HTTPS login200 and protected member-reports302 verified.
Personal saved/default filters, full legacy dashboard/list parity and editable
database color configuration remain pending. No external writes or new mail.

## Contributions/training/dashboard release 11.10.2026

Previous release: 20261011-clubora-12; compatible rollback: release11.
Migration 000015 and marked import on NEW shared DB: 9 contribution prices,
117 rules, 21 training lookup values, 648 training rows. No legacy DB changes.
Admin/office maintenance, team-season training subtable and initial dashboard.
See CLUBUNIO-CONTRIBUTIONS-TRAINING.md for limits, especially pending Signage
and automatic contribution billing. Full suite: 84 tests / 782 assertions.
Snapshot verified unchanged: 84 tables / 49,946 rows. Browser checked dashboard,
training list and contribution prices locally. Config/routes/views rebuilt,
FPM reloaded. HTTPS login200, protected training/prices302; encrypted settings184
and template rendering40 verified on Pi. External writes remain disabled.

## Invoice portal release 11.10.2026

Previous release: 20261011-clubora-11. Adds member-derived invoice visibility,
combined status/season/search/member filters and active position details in
the restricted portal. No additional migration or Bexio request. See
CLUBUNIO-INVOICES.md. Compatible rollback: release10.
80 tests / 737 assertions passed, including combined filters, foreign invoice
IDs, inactive positions, pending/revoked/adult parent links and trainer/TL scope.
Deployment rebuilt caches/reloaded FPM. HTTPS login200 and protected invoice
portal302 verified; encrypted settings184/template rendering40 verified on Pi.

## Expense workflow release 11.10.2026

Previous release: 20261011-clubora-10. Role-scoped expense transitions,
position editing, laundry defaults, review indicator, own bank account management,
private attachment reads and editable finance catalogs. See CLUBUNIO-EXPENSES.md.
Migrations 000012..000014 applied to the NEW shared ClubUnio DB only.
Email events use the fixed-admin test outbox; Bexio writes and FCM remain off.
Rollback target is release09; migrations are additive and retained on rollback.
Source snapshot verification: 84 tables / 49,946 rows unchanged.
Full suite: 79 tests / 708 assertions passed. Local browser verified laundry
prefill and expense-type configuration without changing real records.
Deployment rebuilt configuration/routes/views and reloaded FPM. HTTPS login200,
protected expenses302. Private Azure expense sample read on Pi (image/png,
291240 bytes). Both registration and expense outboxes appear in schedule:list.
Encrypted settings184 and template rendering40 verified before the switch.

## Expanded registrations release 11.10.2026

Previous release: 20261011-clubora-09. Encrypted applicant details, atomic member
acceptance/reactivation, separate identity references, private Azure reads,
restricted TL portal, persistent notifications and fixed-admin mail outbox.
See CLUBUNIO-REGISTRATIONS.md. Migrations 000010/000011 applied to NEW ClubUnio DB;
69 details imported, 40 editable templates. PHPMaker DEV/PROD untouched.
Full suite: 70 tests/627 assertions passed. Browser new applicant form
checked without submitting real data. HTTPS login200/protected portal302.
Pi scheduler service/timer installed independently of legacy cron jobs; first
minute run succeeded. Emails only admin@svsissach.ch, external FCM/writes off.
Settings decryption184/template rendering40 verified on Pi. Rollback release08.

## Registration review release 11.10.2026

Previous release: 20261011-clubora-08. Backoffice review of registration status,
team and TL assignment, revision protection, audit and held events. See
CLUBUNIO-REGISTRATIONS.md for scope. Acceptance/member transfer, TL portal and
automatic notification delivery remain pending. Migration 000009 applied once
on the shared new ClubUnio DB. No PHPMaker DEV/PROD changes.

62 tests / 560 assertions passed. Browser list and review slide-over checked;
no real registration changed. Source verification: 84 tables / 49,946 rows.
Deployment rebuilt config/routes/views and reloaded PHP. Public login200,
unauthenticated registrations302; encrypted settings/template checks passed.
Release07 is the compatible rollback. No real mail or push sent by this slice.

## Identity and restricted portal release 11.10.2026

Previous release 20261011-clubora-07: see CLUBUNIO-ACCESS.md. Admin/office console stays
/clubora; restricted read-only member area uses /portal/login with a separate
guard. Verwaltung / Benutzerzuordnungen supports audited reviews/revocation.
Migration 000008 and snapshot import applied once: 66 self-links, 25 pending
parent proposals, zero unresolved non-empty source member IDs. Re-running import
is a no-op. Unknown technical roles remain disabled for the portal.

Full suite: 58 tests / 531 assertions passed, including 18th-birthday approval
with timezone-safe date comparison. Local administrative list
and desktop/mobile portal login checked. Authenticated portal tests use synthetic
rolled-back users, not real-user browser credentials. Source snapshot unchanged.
Release06 remains a compatible rollback. PHPMaker DEV/PROD remain untouched;
test email guard and all external write/push restrictions remain in force.
Post-deploy HTTPS: portal login/CSS200, unauthenticated member list302 to portal
login, account links302 to administrative login. Server caches rebuilt, encrypted
settings/template checks passed and link counts verified. No real-user portal
browser login was performed; role/login/session tests ran with synthetic users.

## Test mail and Azure document release 11.10.2026

Current deployed release 20261011-clubora-06: fixed admin test mail and authenticated member
attachment preview/download. See CLUBUNIO-COMMUNICATION.md / CLUBUNIO-DOCUMENTS.md.
Migration 000007 applied once to the shared new DB. 51 tests / 479 assertions
passed; actual local SMTP sample accepted, two Azure samples read successfully.
Local browser PDF preview verified. Previous release05 remains rollback-compatible.
Post-deploy: public HTTPS login200, protected document302 to login; PDF/JPEG
samples also read on Pi as www-data. A second sample email from Pi was accepted
by SMTP, exclusively to admin@svsissach.ch. Total: two actual test emails.
Snapshot hash/count check: 84 tables / 49,946 rows unchanged.

Private integration config: shared/.env.clubora-integrations.local, mode640,
admin:www-data, symlinked into each release before config caching. Never include
it in Git or deployment archives. TEST_MAIL_ENABLED=0 blocks all Laravel mail;
rebuild config cache after a config change. SMTP encryption is required.
Only fixed admin sample delivery and private Azure reads are enabled. No FCM,
Bexio writes or Azure writes. Previous deployment sections below are historical.

## Communication and note editing release 11.10.2026

Current deployed release: 20261011-clubora-05. Editable tenant email/push templates,
version history/restore, language variants and safe preview. Expense recipient
planning only (no delivery), plus audited member-note editing/deactivation.
39 starter templates / 34 events. Migration 000006 and seeding already applied
once to the shared ClubUnio DB. Prior release04 is rollback-compatible.
45 tests / 433 assertions passed; Blade cache compilation passed. Original
snapshot checked: 84 tables / 49,946 rows unchanged. Desktop editor and preview
checked; mobile DOM widths fit. No production PHPMaker changes or outbound calls.
See CLUBUNIO-COMMUNICATION.md. Older release sections below are historical.

Post-deploy: login HTTP 200, templates and expense details without authentication
302 to ClubUnio login. Server-side rendering check passed for all 39 templates;
184 encrypted settings and 155 encrypted bank accounts verified. Dossier counts
and financial totals unchanged. No authenticated browser session on Pi was used;
interactive editor/save tests ran locally against the same new DB.

## Member dossier release 11.10.2026

Current release: 20261011-clubora-04. All member child tables from the PMP,
finance read views with nested positions, and family/team/season master pages.
See CLUBUNIO-MASTER-DETAIL.md for scope, dependencies and limitations.
Migration 000005 and one-time import applied to the shared new ClubUnio DB;
no live PROD/DEV source writes or integration calls. Code rollback to release03
is compatible with these additive tables and columns.

Verification: 36 tests / 288 assertions, all passed. Source/target counts and
decimal financial totals match, no unresolved player/invoice-line references,
155 encrypted bank records decrypt correctly. Local authenticated browser:
member dossier tabs and child lists checked. Shared snapshot unchanged.
The release sections below are historical.

After release04: public login 200; members, invoices and expenses without
authentication 302 to ClubUnio login; /admin still redirects to ClubUnio.
Server-side dossier verification passed, including all 155 encrypted IBANs.
Original snapshot independently reverified: 84 tables / 49,946 rows unchanged.

## Pilot removed 11.10.2026

Current release: 20261011-clubora-03. Only the ClubUnio panel remains.
Old pilot panel, SQL Server models/configuration, invoice routes/views and
pilot-only tests removed from the active codebase. No legacy DB connection
is registered. GET /admin and its subpaths, plus /, redirect to /clubora.
Old /invoices/* PDF endpoints no longer exist. Shared data and previous
offline releases are retained; PHPMaker DEV/PROD are untouched.
Sections below describe historical releases.

Verified: 29 tests / 212 assertions passed after removing pilot-only tests.
Live / and /admin (including login/invoices subpaths) return 302 to /clubora;
old invoice PDF returns 404; ClubUnio login 200; members without login redirect
to ClubUnio login. All 184 encrypted settings verified; outbound disabled.

## Extended modules release 11.10.2026

Active: /var/www/svs-laravel/releases/20261011-clubora-02.
Entry: https://dev-my2.svsissach.ch/clubunio/login.
Scope/remaining work: [CLUBUNIO-MIGRATION.md](CLUBUNIO-MIGRATION.md).
Includes extended member creation/editing, families, player/staff/TL assignments,
lookup catalogs and audit viewer. Document metadata only, no Azure file access yet.
Local and Pi use the same ClubUnio database. Source PROD snapshot unchanged.

Migrations 000003/000004 and one-time imports already applied to ClubUnio locally;
server deployment did not rerun them. PHP dependencies reused from previous
release and checked against lock; assets/config/routes/views rebuilt. Private
config and APP_KEY unchanged; PHP-FPM reloaded after atomic symlink switch.
Previous 20261011-clubora-01 retained for rollback (schema additions compatible).

Verification: 35 tests, 236 assertions, two legacy DEV-read tests skipped. Synthetic
fixtures rolled back. All 84 snapshot tables / 49,946 rows independently verified.
Both imports rerun safely as no-ops. Pi counts match local; 184 encrypted settings
decrypt successfully. HTTPS login/CSS 200; members/families/players/audit redirect
302 without login; /.env 403. Authenticated browser acceptance remains with user.
No SmarterASP deployment, external notifications, Bexio or Azure writes.

Releases can now use release-clubunio-pi.sh with an explicitly named, reviewed
archive in shared. It refuses an existing release and keeps a rollback target.
Do not include .env, the storage directory, runtime cache/logs, uploads or
local vendor in the archive.

## ClubUnio release 11.10.2026

Current release: /var/www/svs-laravel/releases/20261011-clubora-01.
Entry: https://dev-my2.svsissach.ch/clubunio/login (old /admin still available).
Includes members with edit slide-over, catalog management, team seasons,
registrations and encrypted settings. Uses the existing new ClubUnio PostgreSQL
database, not the old DEV SQL database. No migrations/imports rerun.

Installed php8.3-pgsql. Separate shared/.env.clubora and
shared/.env.postgresql.local, admin:www-data 640. ClubUnio APP_KEY preserved from
local for existing encrypted settings; former staging key retained as previous
key. Different session cookie; log in again for ClubUnio. Old shared/.env retained
unchanged for rollback. PostgreSQL TLS verify-full uses Linux system CA bundle.

Composer locked production dependencies installed, assets published, configuration,
routes and views cached, current symlink switched and FPM reloaded. No container
or proxy changes. Outbound integrations remain disabled. Login/CSS HTTP 200,
unauthenticated members redirect 302, /.env denied 403. Authenticated editing
needs user acceptance; local automated suite documented in CLUBUNIO-FOUNDATION.md.

Rollback: point current back to releases/20261010-01 and reload PHP-FPM.
No database rollback necessary. Private transport JSON removed on both machines.
Scripts install-clubunio-pi.sh / install-clubunio-env.php describe this initial
deployment and deliberately refuse overwriting an existing release/configuration.
Future deployments must reuse private configuration and storage, not regenerate keys.

## Original pilot installation

Deployment 10.10.2026, SSH admin@svs-pi-server. Separate Laravel pilot;
existing SmarterASP DEV/PROD unchanged. DEV SQL connection is read-only in code.

## Reverse proxy

- Public hostname: dev-my2.svsissach.ch (actual proxy/DNS hostname).
- Backend: http://192.168.3.157:8092
- Proxy address: 192.168.2.105 (existing UFW rules confirmed this address).
- TLS certificate and HTTP-to-HTTPS redirect at the proxy.
- Preserve Host; overwrite X-Forwarded-Proto with https on TLS requests.
- Pass X-Forwarded-For normally. Only 192.168.2.105 is trusted by Laravel.
- No WebSocket requirement. Proxy timeout >= 60 seconds recommended.
- Do not cache authenticated pages or PDF routes.
- Secure session cookies are enabled; browser login requires HTTPS.

DNS/proxy/TLS configured by user, HTTPS login verified 200 on 10.10.2026.
Original planned my-dev2 hostname has no DNS record. Use dev-my2 instead.
Pi global real-IP handling rewrites remote_addr to visitor IP. Site access uses
realip_remote_addr to verify the actual proxy peer; PHP receives that peer for
Laravel trusted-proxy handling. No blanket public access was enabled.

## Installation

Release: /var/www/svs-laravel/releases/20261010-01
Current symlink: /var/www/svs-laravel/current
Private config: /var/www/svs-laravel/shared/.env (640, admin:www-data)
Persistent runtime: /var/www/svs-laravel/shared/storage
Web root: current/public (never the project root)
FPM pool: /etc/php/8.3/fpm/pool.d/svs-laravel.conf
Nginx: /etc/nginx/sites-available/svs-laravel
Only proxy IP and localhost allowed; UFW allows proxy IP on port 8092.
php8.3-bcmath installed; pdo_sqlsrv already available.

Composer installed locked dependencies on Linux ARM64 without development
packages. Assets published, config/routes/views cached. No migrations or seeds.
No local user sessions or logs uploaded. A new APP_KEY was generated.
Only database credentials were copied, not the complete PHPMaker secret file.
Temporary environment transfer file removed after installing shared/.env.

Checks: nginx and FPM config valid; HTTP login 200; /.env 403;
unauthenticated invoice list 302. DEV connectivity successful.
Public HTTPS, stylesheet, secure cookies and HTTP-to-HTTPS redirect verified.
Real-user login still needs verification.

For later releases retain shared/.env and storage, install dependencies and
publish assets before switching current. Back up modified configuration first;
never run migrate:fresh or seed against the shared DEV database.
# Release27: Bexio reconciliation (12.10.2026)

Deployed 20261012-clubora-27; previous release26 retained for rollback.
Migration28 applied to ClubUnio PostgreSQL only. Web preview and confirmed
local status application for invoices/lines and paid expenses; no Bexio writes.
36 related tests / 341 assertions passed. Desktop/mobile rendering checked.
HTTPS login 200, protected reconciliation route 302 without authentication;
FPM and scheduler active. Real server-side Bexio preview: unchanged, status 8.
Outbound remains disabled. Details: CLUBUNIO-BEXIO-RECONCILIATION.md.

# Release28: Finanzeditoren, Exporte, Signage (12.10.2026)

Aktiv: 20261012-clubora-28, Ruecksprung27 beibehalten. Keine Migration.
Bexio-/Positionsstatus-Editoren, auditierte Archivierung manueller eigener
Entwurfspositionen, gefilterte Finanz-CSV und Signage-Aktualisierung/Tageswechsel.
Gesamtregression ClubUnio/Bexio127 Tests /1248 Assertions bestanden. Nachlauf
der finalen Web-Aktionen und Tageswechsel4 Tests /62 Assertions bestanden.
Lokale Status-Editormaske und Signage visuell kontrolliert; kein Bestandsdatensatz
geaendert. HTTPS login200, geschuetzter Editor302, CSS200; FPM/Scheduler aktiv.
Outbound deaktiviert,180 verschluesselte Settings und40 Vorlagen verifiziert.
Kein PHPMaker DEV/PROD-Eingriff, keine API/SaaS oder Produktivumschaltung.
Details: CLUBUNIO-FINANCE-EDITORS-EXPORTS.md, CLUBUNIO-FACILITIES.md und ROADMAP.

# ClubUnio Release44 (14.10.2026)

Aktiv: 20261014-clubora-44; Ruecksprung43 erhalten. Migration42 auf gemeinsamer
ClubUnio-DB angewendet; nicht nochmals auf Pi notwendig. Sandbox-Fixture-Service
und PDF-Zuordnungsschutz deployed. Rechnung7640 / Remote1, drei synthetische
Mitglieder. Seed wiederholt lokal und Pi ohne Duplikate; PDF-Service lokal/Pi
HTTP200,105930 Bytes. Login200, geschuetzte Rechnung302 anonym; FPM/Scheduler aktiv.
24 Tests/181 Assertions (Sandbox,OpenID,Abgleich) erfolgreich. Kein angemeldeter
visueller Browsertest. 189 verschluesselte Settings/42 Vorlagen geprueft.
Outbound bleibt aus, Statusabgleich im Sandbox-Mandanten absichtlich gesperrt.
Details CLUBUNIO-BEXIO-SANDBOX.md. Kein Live-Web-Schreibadapter/kein Zahlungstest.
API/SaaS/Betrieb/PHPMaker DEV/PROD unveraendert. Remote-Schreib-Fixture-CLI bewusst
nicht im neuen Releasearchiv enthalten. Ruecksprung43 hebt Sandbox-Schutz auf:
deshalb keine Bexio-PDFs/Abgleiche unter43 bei aktiver Sandbox verwenden.

# ClubUnio Branding (14.10.2026)

Aktiv: 20261014-clubunio-brand; Ruecksprung: 20261014-clubora-47.
Neuer Login /clubunio/login, alte /clubunio-GET-Links leiten weiter.
Nur Branding-Delta, keine neue Migration/Fachfunktion. HTTP200, Caches neu,
189 Einstellungen und42 Vorlagen geprueft. Details CLUBUNIO-REBRAND.md.

## Gemeinsamer Tenant-/API-Release (26.10.2026)

Aktiv:20261026-clubunio-tenant-api, Rueckweg:20261026-clubunio-api-v1-final.
Quellrevision a09a197157594bc6a532c30a6d5c7d11f27806f4 basiert auf der fertigen
API cb8d89a plus Release-Gates. Jetzt auch Web-Domainprovider/Branding enthalten;
keine realen Domainzuordnungen oder DNS/TLS-Aenderungen. Neue parallele
Provider-API79 nicht mitausgeliefert.128 Tests/26755 Assertions isoliert gruen,
sieben Servergates und Schemaaudit erfolgreich,1220 Dateihashes identisch.
HTTPS/QAToken-200/403/401 erfolgreich; QA15889/941 danach deaktiviert/gesperrt.
Shared-Konfiguration/Storage erhalten; keine Schema-/Rechte-/Scheduleraenderung
durch diesen Release, keine Zahlungen oder PHPMaker-DEV-/PROD-Aenderung.
Details, Archivhash und Rueckweg: CLUBUNIO-TENANT-API-RELEASE.md.

# Benutzersimulation (26.10.2026)

Release20261026-clubunio-impersonation aus39094d3, Rueckweg
20261026-clubunio-api-providers-final. Migration81 bereits auf gemeinsamer
ClubUnio-DB vorhanden; keine Freischaltungen angelegt.48 Tests/617 Assertions
und sechs Releasegates gruen; HTTPS-Supportseite anonym302 zum Login.
Details und Grenzen: CLUBUNIO-IMPERSONATION.md. PHPMaker DEV/PROD unveraendert.

## Plattformverwaltung (26.10.2026)

Aktiv20261026-clubunio-platform, Rueckweg20261026-clubunio-impersonation.
Festgehaltenes21-Dateien-Delta aus5262c6d, keine Uebernahme paralleler Mobile-
Arbeitsdateien. Gemeinsame Vorversionen vor Ueberlagerung abgeglichen, acht
Servergates vor Wechsel gruen, danach21 Dateihashes identisch und HTTPS geprueft.
Migration80/Batch79 bereits installiert; initiale globale Freigabe explizit,
keine weiteren Rechte automatisch. Zentral /platform bzw. /platform/login,
Vereinsdomains bleiben fuer Plattformzugriffe gesperrt. Alte API-/Support-
Funktionen erhalten, Cache releasebezogen neu. Keine echten Domain-/DNS-/TLS-
Aenderungen, Abos, Bankzahlungen oder PHPMaker-DEV-/PROD-Aenderung.
Abnahme und noch offene angemeldete Sichtpruefung: CLUBUNIO-PLATFORM-ADMINISTRATION.md.


## Mobile Folgepakete: geschlossene DEV-Grundlage03.11.2026

Aktiviert20261103-clubunio-native-followups-foundation-v3 aus dbba405;
Rueckweg20261103-clubunio-parameter-modernization.38 Fach-/Releasequelldateien
plus aktualisierte synthetische Kernfixture (39 Dateihashes), Baseline aller8
vorhandenen Dateien gegen bekannte Gitstaende und exakte Bytes geprueft.
Die bestehenden parallelen Parameter-/Profil-/Saisonanpassungen bleiben erhalten.
Composer installierte ausschliesslich die gesperrten Versionen FPDI2.6.9,
FPDF1.9.0 und MIME7.4.22.14 bestehende Freigabegates,21 Planungsrouten,
14 native Spesenrouten+2 kompatible Leserouten,12 Dokumentrouten und2/7
Anlagen-/Busrouten erfolgreich. Persoenliche Konto-, Planungs-/My-Teams-/
Dossierablaeufe sowie geschlossener Dokumentzugriff durch echte HTTP-Kerneltests
mit anschliessendem Rollback bestanden.

Nur Migration88 und89 atomar angewendet: drei neue leere Tabellen sowie
additiver Archivindex fuer mandantengebundene Signaturnachweise. Bestehende
Archivfelder und Indizes byte-/metadatengeprueft unveraendert. Kein pauschaler
Migrationslauf und keine Migration100/200/300. Vorher privater verschluesselter
Archiv-/Migrationsledgerexport, vollstaendig entschluesselt und digestgeprueft:
shared/backups/mobile-before-88-89-20261103.cuenc,0600, SHA256
6eb89b20a2e97401a16ca360ef2577c6000dc510381a64ddef940e9cf195bf57.
Dies ist eine begrenzte Archiv-/Ledgersicherung, kein vollstaendiger DB-Restore.

Planung/My Teams bleiben aktiv; Spesen/Dokumente/Anlagen/Bus weiterhinfalse,
OCR ohne ausdrueckliche Konfiguration geschlossen. Training/Sponsor/Anmeldungen
nicht ausgeliefert. Naechster Schritt: persoenliche Fachregressionen und eigene
Aktivierungsgates. Kein realer Upload/Providerauftrag, keine Signatur echter
Dokumente, keine Bankzahlung, PHPMaker-/Store-/Betriebsumstellung.


## Native Folgepakete aktiviert04.11.2026

Aktiv20261103-clubunio-native-followups-v4, Rueckweg
20261103-clubunio-native-followups-foundation-v3. Quellrevision7a0d8c2,
Routensnapshot bewusstc0b4551: parallel vorbereitete Training-/Sponsor-/
Directory-/Anmeldungsquellen sind NICHT Bestandteil dieser Aktivierung.
Neun ausgelieferte Dateihashes nach Wechsel verifiziert; bestehender letzter
Parameter-/Profil-/Saisonstand bleibt aus der unveraenderten Vorversion erhalten.
Nur releaseeigene Schalter Spesen/Dokumente/Anlagen/Bus auftrue; Planung und
My Teams weitertrue. Keine weitere Schema-/Composer-/Providerkonfigurationsaenderung.

Vor Wechsel:13 gemeinsame Struktur-/Schemaguards plus explizites Kerngate,
21 Planungsrouten,14 native Spesenrouten+2 kompatible Leserouten,12 private
Dokumentrouten sowie2 Anlagen-/7 Busrouten erfolgreich. Echte DEV-HTTP-Kernel-
Pruefungen mit synthetischen Daten und Rollback: Dokument-Scan/Upload,
unveraendertes Original, gezeichnete Signatur, Replay und beide PDF-Hashes;
Anlagenstatus/Stale-Sperre, Busanlage/Genehmigung/Storno und geschlossene Keybox;
47 persoenliche Spesenpruefungen fuer Bank/Beleg/Position/Workflow/Privatsphaere;
Konto/Passwort/11 Module sowie gesamte Planung/My Teams/Dossier/Saisonwechsel.
Private Chatdetails jetzt frisch berechtigt ohne Abhaengigkeit vom Listenlimit.
HTTPS nach Wechsel: Spesen/Dokumente/Anlagen/Bus/Chatdetail anonym jeweils401,
php8.3-fpm aktiv. Die native Spesenoption behaelt den bisherigen seasons-Vertrag;
gezielter PG-Nachweis1/55 gruen, vorab gesamte Kommunikation37/535 gruen.

Noch offene externe Abnahme: echte Azure-Belege, Kamera/Dateiauswahl und
Android-/iPhone-Gesamtabnahme, Hardware-Keybox und echte Pushzustellung.
OCR ohne ausdrueckliche Mandanten-/Kosten-/Anbieterkonfiguration geschlossen.
Kerneltests umgehen den HTTP-Frontserver; dessen reale Uploadgroessen werden
separat geprueft (bisher ClubUnio-Nginx10m, eigener FPM-Socket svs-laravel).
Keine echten Geschaeftsunterlagen, Providerauftraege, Nachrichten oder Zahlungen.


## ClubUnio-DEV Uploadtransport04.11.2026

Nur eigener Laravel-VHost auf8092 und eigener FPM-Pool svs-laravel.sock
angepasst: Nginx40MiB Request, Pool20MiB je Datei/40MiB POST. Vorher
Nginx10MiB und keine eigenen Upload-/Postueberschreibungen (globale2M/8M).
Endpointregeln bleiben unveraendert strenger: Spesen5MiB, Dokumente10MiB,
private Anmeldeanhaenge20MiB, oeffentliches Portrait5MiB plus maximal3
Identitaetsdateien zu10MiB. Keine neuen MIME-/Rechte-/Malwareausnahmen.
Die gesamte Konfiguration vor/nach Installation validiert; nur zwei durch
exakte bekannte SHA256 abgesicherte Zieldateien installiert, beide Dienste
graceful neu geladen und aktiv. Private Originaldateien gesichert unter
/var/backups/clubunio-mobile-upload-limits/20261104; Installer b5b8485 enthaelt
Syntaxpruefung und automatische Dateiwiederherstellung bei Fehler.
Andere FPM-Pools, Review-VHost und PHPMaker-DEV/PROD unveraendert.

Echter HTTPS-Transportnachweis durch Frontproxy/Nginx/FPM:4 absichtlich
synthetische Dateien (5+10+10+10MiB; insgesamt36.701.378 Multipartbytes)
an persoenlichen Login mit eindeutig nicht vorhandenem Testnamen.
Erwarteter401/unauthenticated beweist erhaltene Loginfelder und erlaubten
Gesamttransport statt413 oder durch post_max_size verlorener Felder.
Es wurde keine Sitzung angelegt und kein authentifizierter Dateihandler,
Blob-/Mail-/Bankprovider oder Geschaeftsprozess aufgerufen. PHP-Tempdateien
werden am Requestende entfernt. Dies ist ein Transportnachweis, keine
Scanner-/Azure-/Kamera-/Geraeteabnahme der grossen Dateien.


## Mobile Originalmodule auf DEV freigegeben (04.11.2026)

Aktiv:20261104-clubunio-mobile-packages-v1, Rueckweg zur geschlossenen
20261104-clubunio-mobile-packages-foundation-v3.50 explizite Quelldateien aus
5524e914 auf native-followups-v4;11 vorhandene Dateien gegen bekannte Git-
Historie/Baseline-SHA geprueft,39 neue Dateien. Fremder Parameter-/Saisonstand
erhalten, keine PHPMaker-, Integrations- oder Storeumstellung.

Nur100/200/300 nach separatem Export und Verifikation atomar angewendet:
Trainingsfreigaben, Sponsor-Callerledger und Anmeldungs-Callerledger. Acht
Eltern-/Ledgertabellen mit Metadaten, Indizes, Constraints und Zeilendigests
vor/nach verglichen; drei neue leere Tabellen, zehn tenantgebundene FKs und
exakter Dreizeilen-Ledgerdelta bestaetigt. Verschluesselte0600-Sicherung:
shared/backups/mobile-before-100-200-300-20261104-20261104002006-d8918d0b849d731270a61614963f91c4.cuenc
SHA256 a04f6f1a9bddb60f423f15c17f27b01907de49dec9015a5550895ffef7ee4528.
Dies ist eine begrenzte Eltern-/Ledger-Sicherung, kein Vollrestore-Nachweis.

Sechs native persoenliche Flags jetzt true: Mitglieder, Mitgliederausweis,
Training, Sponsorenlauf, Sponsorabrechnung und Anmeldungen. KI-, Mail-, Kosten-
und externe Providerkonfiguration unveraendert. Bestehende Freigaben fuer
Planung/My Teams/Spesen/Dokumente/Anlagen/Bus erhalten. Auth400/Push500/
Challenge600/Keybox700 und weitere Paritaetsarbeit noch nicht deployed/applied.

13 bestehende Gates, Planung21-Routen, bestehendes natives Kern-Gate, Training11,
Anmeldungen11, Sponsor15, Billing4 und Ausweis1 geschuetzte Routen bestaetigt.
Geschlossene Foundation31 und aktivierte Module79 echte HTTP-Kernelchecks,
Login/Profil/11-Module/Passwort/Sitzungswiderruf sowie native Planung/My Teams
mit zurueckgerollten synthetischen Daten gruen. Keine Provider-/Mail-/Bankaktion.
50 Quelldigests nach Gates bestaetigt, FPM aktiv; HTTPS Login200 und sechs
persoenliche Modulrouten anonym401. Erste zwei inaktive Stagings wurden durch
Routen-/Argumentgates gestoppt und unveraendert erhalten. Native/externe
Gesamtabnahme und verbleibende Originalparitaet bleiben Teil des offenen Auftrags.


## Mobile Identity/Push/Challenge/Keybox: DEV-Unterbau und Schema (04.11.2026)

Aktiv20261104-clubunio-mobile-identity-push-foundation auf packages-v1,
Produktsnapshot d1dc1e5 und Paketd68874d.62 explizite Quelldateien,15 vorhandene
Baselinefiles gegen Git/SHA bekannt,47 neue Dateien. Nur google/auth1.55.3,
firebase/php-jwt7.2.1 und psr/cache3.0.0 addiert, keine bestehenden Lockversionen
geaendert; Install ohne Composerplugins/Scripts. Env und bisherige Modulflags
unveraendert. Bestehende Gates,79 persoenliche Modul-Kernelchecks sowie
Login/Profil/Passwort/Sitzungen und My Teams/Planung mit Rollback gruen.
Neue geschlossene Gates: Identity8/2, Push6/Notifications4, Keybox6, Challenge5.

400/500/600/700 jetzt atomar angewendet,14 neue leere Tabellen/30 validierte
FKs/14 exakte PKs/PUBLIC-Sperren bestaetigt. Neun Eltern-/Ledgertabellen vor/nach
mit Spalten, Indizes, Constraints und kompletten Zeilendigests verglichen.
Einzige erlaubte Elternmetadatenergaenzung: mobile_sessions_id_account_unique
auf(id,account_id) und genau zugehoeriger Uniqueindex; keine Sitzung umgeschrieben.
Nur vier neue Ledgerzeilen/ein Batch. Verschluesselte0600-Sicherung:
shared/backups/mobile-before-400-500-600-700-20261104-20261104004038-e3918be54084187fd51c305e901e4401.cuenc
SHA256 81cc17646abbc41d3d3713dc646e3ff2b84d081b96d7301ada2744da01ca2f13.
Begrenzte Eltern-/Ledger-Sicherung, kein Vollrestore-Nachweis.

Der erste Apply wurde durch die Blueprint-Spaltenpruefung gestoppt und voll
zurueckgerollt. Fresh-/Sicherungspruefung bestaetigte danach unveraenderte Daten.
Nur irrtuemlich als Spalten erfasste Constraintausdruecke korrigiert; DDLquellen
unveraendert. Gepruefter Operatorrunner8281a17 separat unter
shared/schema-mobile-identity-push-v2/; Runtimeartefakt unveraendert.
Erneute Verifikation vor erfolgreichem Apply, danach62 Runtimehashes bestaetigt.

HTTPS Login200, oeffentliche Identity bewusst503, Notifications/Pushstatus/
Keybox/Challenge anonym401; PHP-FPM aktiv. Identity/Mail, Pushzustellung,
Challengehauptflag und Keyboxhaupt-/Provider-/PINflags bleiben geschlossen.
SMTP/FCM/APNs/Igloo-Konfiguration und physische Abnahme fehlen weiterhin;
kein echter Mail-, Push-, PIN-, Hardware- oder Zahlungsaufruf. NativeChallenge-
Shell/Modulfreigabe und800/900/1000-Paritaetsarbeit sind noch offen. Fremde
Aenderungen, PHPMaker DEV/PROD und SVS-Original erhalten.


## Mobile Originalablaeufe: DEV-Paritaetsrelease (04.11.2026)

Massgeblicher Iststand: current zeigt auf20261104-clubunio-mobile-parity-v1,
Produktsnapshot3560c6e, Toolingcdf8889, Aktivierunga5b253f.56 explizite
Runtimefiles mit SHA geprueft. Rollbackzielparity-foundation-v2 behaelt das
additive Schema.800/900/1000 atomar angewendet: vier neue leere Tabellen,
11 FKs; vorhandene Elternzeilen erhalten. Nur fehlende App-Defaults, der
gepruefte AI-Uniqueindex und admin_notice im Outboxcheck hinzugefuegt.
Verschluesselte0600-Sicherung vor Apply separat verifiziert:
shared/backups/mobile-before-800-900-1000-20261104-20261104012923-235b6a199ff2ae189d721cc87ce5689e.cuenc
SHA2563678ba69e56812ce9e438b28e12f417b6b9a055836ffd597f32c2c10ac82a0e3.
Begrenzte Eltern-/Ledger-Sicherung, kein Vollrestore-Nachweis.

Bootstrap/DEV-Origin, Rollenhilfe, OCR-Provenienz, Pushverwaltung, Challenge
und Keybox mit Verwaltung intern freigegeben. Bestehende Modulrechte bleiben
massgeblich; keine automatische Penalty-Modulfreigabe. Externe Identity/SMTP,
FCM/APNs-Zustellung, Azure-OCR und Igloo-Provider/PIN-Ausgabe bleiben geschlossen.
Alle bestehenden Gates plus Admin18 und Modulmenue79 Kernelpruefungen gruen;
fachliche Konten-/Planungspruefungen mit Rollback. Erster inaktiver Releaseversuch
wegen PHPUnit-Abhaengigkeit eines Gatehelpers abgebrochen; produktionsfaehigen
Helper korrigiert, neuen unveraenderten Release geprueft und aktiviert.

Nach Aktivierung HTTPS: Login200, PublicBootstrap200 mit no-store und nur
neun oeffentlichen Vertragsfeldern; PublicIdentity503; Notifications, Keybox
und persoenlicher Bootstrap anonym401. PHP-FPM aktiv, Runtimehashes geprueft.
App: kompletter Flutterlauf468 Tests bestanden, finaler Android-Debugbuild
bestanden. Original-SVS-Ablaufabgleich G1-G12 einschliesslich Anmelde-HEIC,
Sponsoridentitaet und redigierter Profildiagnose nachgefuehrt. Native iOS-/
Android-Endabnahme, echte Biometrie/HEIC und externe Providerkonfiguration
bleiben offen. Kein echter Mail-/Push-/PIN-/Zahlungsaufruf; kein Store-Release.
Details: CLUBUNIO-MOBILE-PARITY-RELEASE.md, CLUBUNIO-MOBILE-PARITY-SCHEMA.md,
CLUBUNIO-SVS-MOBILE-COMPLETENESS-AUDIT.md und mobile/docs/ALL-PACKAGES-STATUS.md.

Abschlussquellen: App42a227f mit112 gezielt geprueften Quelldateien/Dokumenten;
Flutteranalyse ohne Befund. Unabhaengiger Quellenabgleich findet keine weitere
bestaetigte Implementierungsluecke in G1-G12 und den Design-/Mandantenvorgaben.
Native/externe Abnahmen bleiben als separate offene Inbetriebnahmearbeit erfasst.


## App-Performance: Chat und Spesen (04.11.2026)

DEV aktiv:20261104-clubunio-mobile-performance-v1, Quelle199d3f8e11af385c4bf2800891a69399a2c23d5f.
Sieben explizite PHP-Dateien gegen bekannte Git/SHA-Baselines paketiert und
vor/nach Bereitstellung geprueft. Env/Composer/Schema/Providerflags gleich,
kein Import/Refresh oder echte Zahlung. Runtime-Rollback:parity-v1.
Chatlisten/Nachrichten/Metadaten und OCR-Provenienz gebuendelt; private
Anhangbytes werden nicht mehr fuer Metadaten geladen. Spesenlisten verwenden
explizite requestlokale Read-Capabilities; Schreibpolicy bleibt frisch gleich.
Common/Boundary43/652, neue TEMP-PG-Projektionen2/44, bestehende vier Spesen-/
OCR-/Indexfaelle und Rollen-/Status-/Widerrufsmatrix4/235 gruen. Fuer eine und
20 Belegprojektionen gleiche Queryzahl, alte20er-Trainerprojektion ueber5x
so viele Queries. Kein behaupteter iPhone-Zeit-/FPS-Nachweis.
Alle bisherigen DEV-Gates einschliesslich Admin18/Menue79/Konten/MyTeams/
Planung-Rollback bestanden. HTTPSnachlauf:Login200/PublicBootstrap200/no-store,
Chat/Spesen anonym401, geschlossene Identity503. PHP-FPM aktiv,7 Hashes erneut
bestaetigt. Details:PERFORMANCE-RELEASE.md und PERFORMANCE-BACKEND.md.
Betroffene Nutzerumgebung:iPhone-Simulator; kein Xcode-/nativer iOS-Lauf hier.
Apprequest-/Widgetnachweise und kompletter Abschluss:mobile/docs/PERFORMANCE.md.


## Alle Appmodule: gemessene API-Performance (04.11.2026)

DEV aktiv:20261104-clubunio-mobile-modules-performance-v1 ausacfda56.
17 committete Dateien,15 bekannte Git/SHA-Baselines,2 neue vorab abwesend;
alle Gates vor atomarem Wechsel/FPMreload bestanden. Env/Composer/Schema/
Providerflags unveraendert. Rollback:20261104-clubunio-mobile-performance-v1.
Gemeinsame Fakten nur in exakt einem authentifizierten GET, kein TTL-/Cross-
Requestcache, keine Wiederverwendung bei Writes/Locks/Reauth. Planung/MyTeams/
Dossier/Training/Anmeldungen/Dokumente/Sponsor/Notifications lesend gebuendelt;
Anlagen/Bus/Profil/Keybox/Challenge geprueft, bestehende Fachablaufe erhalten.

500 App-Tests gruen, Analyse ohne Befund; Shared47/744, ModulePermission13/80,
Planung22 unterschiedliche PG-Faelle, MyTeams3/54+Members6/125 und weitere
Module6/204 plus bestehende Fachregressionen gruen. Ausschliesslich synthetische
Rollbackfixtures; kein Import/Refresh, Provideraufruf oder echte Bankzahlung.

Vorher/nachher mit vorhandenen DEV-Daten und synthetischen Rollen, je2 warme
Kernelaufrufe: Planung20 14.6s→0.78s (608/609→29/30SQL), TL-Modulmenue5.9s→0.73s
(241→26SQL), TL-Spesen19 1.8s→0.63s (73→22SQL), Adminspesen61 0.82s→0.54s.
Datensatzanzahlen erhalten. Keine FPM-/Internet-/iPhone-Renderingzeit enthalten.
Numerischer Server-Timing-Anteil jetzt optional im privaten redigierten SDK-
Diagnosering; keine Headertexte/URLs/IDs/Token exportiert. HTTPSnachlauf200/
401/503 korrekt,17Hashes erneut bestaetigt, PHP-FPM aktiv. iOS-Simulator selbst
hier nicht gemessen. Details:PERFORMANCE-MODULES-RELEASE.md und
PERFORMANCE-API-MEASUREMENTS.md; App:mobile/docs/PERFORMANCE-ALL-MODULES.md.


## 04.11.2026: Mobile Funktionsparität, Rechte und Chat auf DEV

Aktiv: 20261104-clubunio-mobile-functional-v2 (Runtime9cf83de, Produktc7de5b4),
App546844e. 21 committete Runtime-/Gate-/Schema-Dateien mit exakten Git-/SHA-
Baselines und Nachprüfung, PHP-FPM aktiv. Alle DEV-Gates inklusive neuer Chat-
HTTP-Prüfung grün. V1-Staging blieb wegen MailFake-Prüfskriptfehler inaktiv;
1100 war bereits additiv angewendet. V2 prüfte das Schema ausschliesslich lesend
gegen die private verschlüsselte V1-Sicherung; keine erneute Anwendung.
Runtime-Rollback:20261104-clubunio-mobile-modules-performance-v1.

525 Fluttertests grün, Analyse ohne Befund; Kommunikation46/710;
PG Mitglieder/MyTeams12/254, Einstieg3/49, Bus2/57, Keybox6/122, Challenge4/134.
Trainerverzeichnis privat, frische Dossiers mit Ausweis/Rechnungen/Antrag,
verantwortliche Probetrainings, Busleerlisten und Profil-/Keyboxeinstiege
korrigiert. ChatPlus mit Bild/Datei/Termin/Poll, Emoji-Reaktionen und Opt-in-
Übersetzungseinstellungen; Posteingang oben, Chat fest mittig, MyTeams unten.

Genau zwei bestehende Elternvorschläge und SV-Sissach-Challenge nach getrennten
expliziten Benutzerbestätigungen auf DEV gesichert/auditiert freigegeben;
Trainerrolle, andere Konten und App-Modulprofile unverändert. Nachprüfung am
betroffenen Konto: exakt drei persönliche Mitglieder, drei Rechnungs-/Ausweis-
Endpunkte200 und frische Dossierfähigkeiten; Bus/MyTeams200, Challenge sichtbar,
Keybox-Einstieg vorhanden. Temporäre Prüfsitzung vollständig zurückgerollt.
HTTPS200/401/503 korrekt. Keine Provider-/PHPMaker-/PROD-/SaaS-/Storeumstellung.
Übersetzungsanbieter weiterhin aus; Keyboxen nicht eingerichtet, physische
Ausgabe geschlossen. Windowsprüfungen ersetzen keinen nativen iPhone-Lauf.
Details:CLUBUNIO-MOBILE-FUNCTIONAL-PARITY.md.


## 04.11.2026: Teamgebundene Dossiers und einheitliche App-Navigation

Aktiv auf DEV:20261104-clubunio-mobile-team-access-v2, Runtime59cb059,
Produkt056fc93; Appbe6bec5.7 committete Dateien mit bekannten Git-/rohen SHA-
Baselines; nach Aktivierung alle7Hashes erneut bestätigt, PHP-FPM aktiv.
Rollback:20261104-clubunio-mobile-functional-v2. Schema,Umgebung,Composer,
Betriebs-/Providerflags und PHPMaker unverändert.

Trainer/Assistenztrainer benötigen echte aktive Funktion im konkreten aktuellen
Team; Helfer/Coach/fehlende Funktionen erteilen keine Trainerdossiers oder
Anträge. Eltern sehen im Team nur Spielernamen und Staffkontakte, persönliche
Kinderdossiers separat vollständig. team_id separat validierte Query, Antrag
statt Direktänderung, erneute Rechteprüfung bei Verwaltungsfreigabe. Kein neues
Finanz-/Dokument-/Ausweis-/Prüfrecht aus der Trainerrolle. Mitglieder öffnen
direkt ohne zusätzliche Aufklapp-/Linkstufe. Einheitliches Menü/Profil; obere
Leiste Heute,Profil,Posteingang,Menü,Abmelden, genau eine eigene Abmeldung.

550/550 App-Tests und Analyse grün; Kommunikation47/721, PG-Team-/Member-
Regression16/360 plus Common-Änderungsabläufe3/22; Roster23/23SQL konstant.
Alle bisherigen DEV-Gates plus neue60 HTTP-Prüfungen bestanden und Fixtures
zurückgerollt. V1-Staging blieb wegen eines Testdatenfehlers (insertGetId auf
Composite-Key-Modulkatalog) inaktiv/erhalten; V2 enthält die korrigierte Probe.

Lesender Nachlauf am betroffenen Konto:3 eigene/vertretbare Mitglieder,2 volle
Kinderdossiers, echte Trainerdetails/Optionen;2 Elternteams mit24 namensreinen
Spielern und2 Staffkontakt-GETs, genau eine aktuelle Sitzung. Keine echten
Änderungsanträge angelegt, temporäre Sitzung zurückgerollt. HTTPS200/401,
keine Provideraufrufe/Importe/Bankzahlungen. Native iPhone-Abnahme nicht behauptet;
Mac-App muss den synchronisierten Stand neu bauen.
Details:MOBILE-TEAM-MEMBER-ACCESS.md; App:docs/MEMBERS-PROFILE-RELEASE.md.


## 04.11.2026: Chatentwurf, Kamera und Reaktionspersonen

DEV aktiv: `/var/www/svs-laravel/releases/20261104-clubunio-chat-composer-v1`,
Backendruntime `e894d6b`, App `32ecc4f`. Rückfall: vorheriges
`20261104-clubunio-mobile-team-access-v2`. Nur drei Runtimequellen und ein
neues Gate bereitgestellt; keine Schema-, ENV-, Composer- oder Provideränderung.
Alle bisherigen Gates sowie das neue Gate mit29 HTTP-/Privatheitsprüfungen
ausgeführt; synthetische Daten zurückgerollt. Rohdatei-SHAs vor/nach Aktivierung,
HTTPS200/401 und aktive FPM-Verknüpfung geprüft.

Termin wird vor dem Senden im Entwurf angezeigt und mit dem bearbeitbaren Text
als eine Nachricht gesendet. Kamerabutton mit kontrollierter Bildübernahme und
bestehendem Upload-/Scanablauf. Blasen bis80% verfügbarer Chatbreite, eigene und
fremde Nachrichten verschieden ausgerichtet/eingefärbt. Langes Drücken öffnet
Aktionen/Emoji-Auswahl; vorhandene Reaktion zeigt Namen statt sie umzuschalten.
Namenliste frisch autorisiert und paginiert, nur bei Bedarf, keine neuen
Namensabfragen im laufenden Polling.569/569 Fluttertests, Analyse ohne Befund;
Backend Kommunikation49/768, PG-Probe1/3 plus29 Kernelprüfungen grün.
Keine echten Vereinsnachrichten oder Provideraktionen für die Abnahme.
Mac nach Pull neu bauen; echte iPhone-Kameraaufnahme bleibt separat zu prüfen.
Details: deploy/MOBILE-CHAT-COMPOSER.md, App docs/CHAT-FEATURES.md und CHAT-CAMERA.md.


## 04.11.2026: zentrale Sprachfreigabe der App

Aktiv auf DEV:20261104-clubunio-language-policy-v1; Runtime6ee1afa,
Paket-/Basisprüfung2f35e8c. Rollback:20261104-clubunio-language-autoswitch.
App81b097e synchronisiert. Einzige Freigabequelle bleibt
config/clubunio-languages.php über LanguagePreferences::enabled(), unverändert
DE/EN. Fünf lokale Appkataloge sind Fähigkeiten, keine eigenständige Freigabe.
Context/Profil/Chat-Präferenzen liefern language_policy+wirksame Sprache.
Fehlende/ungültige/leere Policy sperrt Auswahl/Save. Gesperrte Altwerte nur
wirksam aufgelöst, keine GET-Mutation; keine Chat-Zustimmung für Ersatzsprache.
API validiert Freigabe frisch beim Schreiben und vor KI-/Providerarbeit.

617/617 App-Tests grün, Analyse und1917/5-Katalog-/AST-Prüfung sauber.
Backend58/820 plus28 echte PostgreSQL-/Kernelprüfungen; alle DEV-Gates bestanden,
Fixtures zurückgerollt, Rohdatei-SHAs und PHP-FPM/HTTPS200/401 bestätigt.
Sieben gezielte Dateien aus Gitblobs bereitgestellt, parallele Webänderungen
über aktuelle Basiskopie erhalten. Keine neue Sprach-/Providerfreigabe,
Schema-/ENV-/Composeränderung, echten Nachrichten oder Bankzahlungen.
Mac-App vollständig neu bauen; Doku:MOBILE-LANGUAGE-POLICY.md und App docs/I18N.md.


## 04.11.2026: Direktchatkontakte und Suchperformance

Aktiv20261104-clubunio-direct-contacts-v1, Quellstand956af46; Rückweg
20261104-clubunio-language-policy-v1. Vier explizite PHP-Dateien samt Gate aus
Git-/Roh-SHA-Baselines geprüft. Alle bestehenden Gates plus272 neue Prüfungen
bestanden, FPM aktiv, HTTPSup200/context401, Env/Composerbytes unverändert.
Konstante1/100-Kontobudgets Spieler14/14, Trainer17/17, Eltern15/15 SQL;
synthetische Kernelzeiten ungefähr0,35–0,55s. Keine native Simulatorzeit.
Keine Migration, Providerfreigabe oder PHPMaker-Änderung.
MOBILE-DIRECT-CONTACTS.md; Mobile8e38148,640 App-Tests grün.


## 04.11.2026: Delta-Chat und RAMcache

Aktiv20261104-clubunio-chat-delta-v1, Quelle7442f67; Rückweg
20261104-clubunio-direct-contacts-v1. Drei explizite Dateien, Git-/Roh-SHA-
Baselines vor/nach Aktivierung geprüft. Alle bisherigen Gates plusDelta62
bestanden; unveränderter Chat14SQL ohne Nachrichten-/Anhang-/Reaktions-/
Stimmenprojektion. FPM aktiv, up200/context401, Env/Composerbytes unverändert.
Keine Migration, Providerfreigabe oder PHPMaker-Änderung. App660f0d9,653 Tests.
MOBILE-CHAT-DELTA.md.


## 05.11.2026: Explizite Admin-Genehmigung trotz aktuellem Platzstatus

Aktiv DEV20261105-clubunio-pitch-admin-status-override, Rueckweg dashboard-reservations-v2.
Runtime b416136, lesender Gatefix5a04213; App b9e38dd. Nur ausdruecklicher Admin
mit Update-Recht darf aktuellen Anlagenstatus fuer genau eine Genehmigung
uebergehen; Belegungs-/Sperrzeitkonflikte und Revision bleiben geprueft.
Auditflag, kein Status-/Schema-/Providerwechsel, keine echte Anfrage genehmigt.
53 Backendtests/824 Assertions und64 App-Tests erfolgreich; Code-/i18n-Pruefung
sauber. Vier Dateihashes und Konfigurationsgleichheit geprueft, FPM aktiv,
HTTPSup200/context401. CLUBUNIO-PITCH-ADMIN-STATUS-OVERRIDE.md.


## 05.11.2026: Chatbilder vor Upload und Speicherung komprimiert

DEV aktiv20261105-clubunio-chat-image-compression, Basis pitch-admin-status-override.
Runtime bd6a414, App5157a59. Lange Seite1600px, Ziel350KiB, hart512KiB;
Alpha/Ausrichtung erhalten, Metadaten entfernt, PDFs unverändert.
42 App-Tests und69 Backendtests/1052Assertions grün; PG-Fixtures zurückgerollt,
Analyse und1997/5-i18n-Prüfung sauber. Drei Rohdateihashes/Baseline und vollständige
Konfiguration geprüft; synthetisches Servergate118819->30690Bytes/Alphaerhalt,
FPM aktiv, HTTPSup200/context401. Keine Migration/Provider-/PHPMakeränderung.
Bestehende Bilder nicht verändert. Rückbau nach neuen Uploads benötigt weiterhin
den neuen Dateinamensleser/Replaypfad. CLUBUNIO-CHAT-IMAGE-COMPRESSION.md.


## 05.11.2026: Persönliches iOS-Push auf DEV freigeschaltet

Auf ausdrücklichen Auftrag beide Pushflags true; vorhandene iOS-Core-Registry
und übrige Konfiguration byte-/arraygeprüft erhalten. www-data-Capability true,
unsupported Clients weiter false. Neuer Minutentimer/oneshotwww-data-Worker,
max10 Einträge und kein Parallellauf. Vorher0 Geräte/Bindungen/Outbox, erster
Lauf erfolgreich0 verarbeitet, kein künstlicher Testversand. FPM aktiv,
HTTPSup200/context401. Kein Runtime-/DB-/PHPMakerwechsel, noch keine physische
FCM-/APNs-Zustellungsabnahme. CLUBUNIO-DEV-PUSH-ACTIVATION.md.


## 05.11.2026: Teamplanungsliste trotz Push wieder schnell

DEV aktiv20261105-clubunio-planning-push-list aus938d386, Basis chat-image-compression.
Eager Aufgebotsempfänger-/Pushfingerprints aus Listen/Heute entfernt, Detail-/
Versandprüfung unverändert. Gleiche2Termine25.328s/906SQL→1.322s/46SQL;
Servergate Kandidat1326ms/47SQL und vor Aktivierung1180ms/47SQL,0Snapshots.
Pushflags/Registry und kompletter Konfigurationsstand erhalten, Versandtimer/FPM
aktiv, Health200/context401.52 Backendtests/963Assertions und25 Fluttertests
bestanden. Keine Migration, echten Nachrichten oder Appbuildänderung.
MOBILE-PLANNING-PUSH-LOADING.md.


## 05.11.2026: Geteilte Teamtermine schnell öffnen

DEV aktiv20261105-clubunio-planning-detail-loading, Runtime64d01be.
Optionaler leichter Detailabruf ohne vorgezogene Push-Empfängerprojektion;
frische Rechte/Roster bleiben, bisherige Clients erhalten weiter volle Details.
Flutter öffnet Terminroute sofort, 1Detailabruf, explizite Pushvorbereitung mit
Aufgebotsvergleich/Bestätigung. Vergleich12.973s→1.155s; Releasegate679ms/26SQL,
22Personen/0Snapshots. Pushflags/Registry unverändert, Timer/FPMaktiv, Health200.
52Backendtests/990Assertions und45Flutterregressionen grün, extra UI-Fall ergänzt.
Keine Migration. MOBILE-PLANNING-DETAIL-LOADING.md; neuer Flutterstand nötig.


## 05.11.2026: Interaktive Erste Schritte und Support-Mail

Rollen-/modulabhängige aufklappbare Checkliste, direkte Aktionen und ausdrücklich
markierter Fortschritt. Lokale Speicherung jeOrigin/Benutzer/Mandant, begrenztes
Warten auf Gerätespeicher, Fehler sichtbar, keine automatischen Fachdatenänderungen.
Supportformular bereitet Mail an info@clubunio.ch mit Benutzer-/Vereins-/Geräteinfos
und begrenztem bereinigtem Diagnoseanhang vor; Benutzer sendet im Mailprogramm.
Fehlende native Anhangsunterstützung bietet Share-Fallback. Allgemeinen
Aktualisieren-Menüeintrag entfernt; gezieltes Refresh bleibt erhalten.

53 gezielte Fluttertests grün (20Guide/33Support-Navigation-Layout), Codeanalyse
sauber,2020Texte in5lokalenSprachkatalogen/i18n-Prüfung erfolgreich. Neue native
Mail-/Geräteplugins: vollständiger Appneubau erforderlich, physischer Mailversand
offen. Kein Backend-/DB-Vertrag geändert, kein DEV-Release notwendig.
CLUBUNIO-MOBILE-GUIDANCE-SUPPORT.md; Appdoku docs/GETTING-STARTED-SUPPORT.md.


## 05.11.2026: Posteingang akzeptiert Platzbelegungsziele

Appfehler «Unbekanntes Benachrichtigungsziel» für bestehende pitch_planning-
Mitteilungen reproduziert/behoben. Posteingang und Push verwenden dieselbe
strikte Zielzuordnung; Mandanten-/Objektprüfungen bleiben.30Flutterfälle grün,
Analyse sauber. Kein Backend-/DB-/DEV-Wechsel; aktueller Appbuild erforderlich.
CLUBUNIO-PITCH-NOTIFICATIONS.md; App docs/PERSONAL-NOTIFICATIONS.md.


## 06.11.2026: Chatversand ohne Push-Timeout

DEV aktiv20261106-clubunio-chat-send-push-candidates, Runtimefae451d,
Basisassistant-v1 unverändert erhalten. Sendeversuch499 bei bereits gespeicherter
Nachricht: Pushfanout prüfte36Konten/2024SQL/55.199s auch ohne Gerät. Jetzt aktive
Bindingkandidaten zuerst, danach frische Objekt-/Mute-/Leave-/Revoke-Rechte.
Lesendes Gate31ms/1SQL; Teiloperation, keine neueNachricht/Pushqueue für Abnahme.
55Backendtests/1019Assertions und27Fluttertests grün,2806DE/EN-Schlüssel geprüft.
KompletteConfig/Assistant-/Pushflags/Registry/ENV/Composer erhalten, FPM/Timeraktiv,
Health200/context401. Keine Migration/Appcodeänderung/neuerBuild erforderlich.
MOBILE-CHAT-SEND-PERFORMANCE.md.


## 06.11.2026: Chat mit dauerhafter Pushqueue und Timeout-Abgleich

DEV aktiv20261106-clubunio-chat-async-locks, Runtimefd2e181; vorherasync-send
31e25fd mit genauadditiverMigration200. Nachricht+Pushintentatomar, Workerfanout
undProviderhintergründig. OwnclientUUIDGET striktlesend, keineWiederbeitritte.
SharedSend-/Providerlocks kompatibel, UUIDadvisory+Chatsperre gegenDoppelversand,
Widerrufeweiterexklusiv. PG2-Verbindungscheck22msShared, Exclusiveblockiert,
UUIDserialisiert; keineFachnachricht/Push erzeugt.77Backendtests/1416Assertions
und830Appfällegrün, Analyse/I18n2029/5App und2806DE/ENBackend sauber.
KompletteConfig/Registry/Flags/ENV/Composererhalten, FPM/Timeraktiv, Health200.
AppzeigtsofortPending, sichereverschlüsselteWiederaufnahme/Timeoutlookup,
keinAutoReplaybei404, alterBody/UUIDbeiRetry. NeuerAppstandfürUIerforderlich.
MOBILE-CHAT-ASYNC-SEND.md / App CHAT-RELIABLE-SEND.md.

## 06.11.2026: Chat ohne blockierten Composer und mit Wischantworten

DEV aktiv: 20261106-clubunio-chat-interaction, Runtime d887662, Basis async-locks.
Genau die additive Replymigration000300 atomar mit Ledger angewendet; nullable
Referenz, Tenant-FK/Ordnungscheck/Index, frische Chat-/Joinfloorprüfung und gebündelte
Livezitate. Edit/Delete aktualisiert Antwortzitate auch im Delta. 80 Backendtests
mit1453Assertions grün. Beide lesenden DEV-Gates erfolgreich: 81SQL,2224 beziehungsweise
2201ms CLI-Lookup; keine Sendezeitmessung. Vollständige Konfiguration einschließlich
Registry, Push-/Assistantflags, ENV und Composer erhalten. FPM und Pushtimer aktiv,
Worker erfolgreich, Health200/context401. Keine Testnachricht erzeugt.
App: getrennte Sendeversuche, sofort freies Feld, optimistische Reaktionen mit Status,
Antwort per Wischgeste. Abschließende Appprüfungen in MOBILE-CHAT-INTERACTION.md.

App-Gesamtsuite mit 855 Fällen und anschließend 46 gezielte Regressionen nach der
letzten Sitzungsablaufkorrektur grün. Neun Dateien ohne Analysebefund; 2042 Texte
in fünf Appkatalogen und 2806 Backendschlüssel DE/EN geprüft. Aktueller Appstand nötig.

## 06.11.2026: Persönliche Chat-Lesemarkierungen

DEV aktiv: 20261106-clubunio-chat-readers-i18n, Runtime67ee58e, Basisreaders/be81c6c.
Autorengebundener rein lesender GET mit frischen Leserrechten und Joinfloor;
minimale Namenliste, begrenztes Paging und bestehende Cursor statt Lesezeit.
App-Langdruckaktion nur für eigene gespeicherte Nachrichten, Abruf auf Nachfrage.
84 Backendtests/2382Assertions, abschließend vier Leserfälle/929Assertions und
40 Appregressionen grün. Analyse sauber, 2046Texte/5Appkataloge und2806DE/EN geprüft.
Beide Rollouts ohne Migration, komplette Config/Registry/Flags/ENV/Composer erhalten.
Lesende Gates erfolgreich, final149SQL/3741 beziehungsweise3624msCLI, keine
Testnachricht/Push erzeugt. FPM/Timer aktiv, Worker erfolgreich, Health200/context401.
CHAT-READ-RECEIPTS.md; aktueller Appstand erforderlich.

## 06.11.2026: Posteingang schneller als gelesen markieren

DEV aktiv: 20261106-clubunio-notifications-read-all, Runtime05ad543, Basisreaders-i18n.
Historische Nachprüfung entfernt, Ziele einmal je gesperrter Rechteprojektion
geprüft und Marker gebündelt. Frame endet vor Writes; übrige POSTs ohne Rechtecache.
Stichtag, Sourcebindung und frische Session-/Mandantenrechte bleiben erhalten.
Baseline: bereits24 von26 Prüfungen40.160s/1489SQL. Voller korrigierter Controller:
26 Marker und20 beobachtete ACKs,130SQL/3572ms beziehungsweise3558ms in beiden Gates.
Sämtliche Testmarker und synthetische Sitzung nachweislich zurückgerollt.
93 Backendtests/2521Assertions, drei PG-Fälle/44Assertions und33 Appfälle grün.
Analyse und2052/5App- sowie2806DE/EN-Katalogprüfung sauber. Keine Migration,
vollständige Config/Registry/Flags/ENV/Composer erhalten. FPM/Timer aktiv,
Worker erfolgreich, Health200/context401. Doku MOBILE-NOTIFICATIONS-READ-ALL.md.
App übernimmt ACK ohne Folgeabrufe; Netzwerkfehler erhalten die Liste. Neuer Appstand nötig.

## 06.11.2026: Performance-Abgleich häufiger Appabläufe

DEV aktiv20261106-clubunio-mobile-hotpaths aus85378af, Basisnotifications-read-all.
Planningrechte der Inbox gebündelt, akzeptierte Direktchatnamen gemeinsam geladen;
Chat-GETs mit Provider-Sharedlock kompatibel und Rechte nach Sperrerwerb frisch.
Echte Zweiverbindungsprüfung: Liste/Detail laden, exklusive Rollenwrites blockiert.
Gleiche Inbox26/Page20 von3926ms/138SQL auf766ms/26SQL, Read-all26 von3558ms/130SQL
auf1185ms/40SQL. Chatliste7/Direct0 von749ms/23SQL auf759ms/26SQL; zusätzliche
frische Prüfung bewusst, kein erfundener warmer Geschwindigkeitsgewinn.
Alle Gate-Sitzungen/Marker-/Metadatenwrites zurückgerollt, keine Provideraktionen.
97 Backendtests/2555Assertions, fünf PG-Fälle/103Assertions und gesamte894Appfälle
grün. Zwölf Dartdateien analysefrei,2052/5App- und2806DE/EN-Katalogprüfung sauber.
Keine Migration, komplette Config/Registry/Flags/ENV/Composer erhalten; Diensteaktiv,
Worker erfolgreich, Health200/context401. PERFORMANCE-HOTPATH-AUDIT.md und
App PERFORMANCE-UX-AUDIT.md. Neuer Appstand erforderlich, native Messgrenzen dokumentiert.


## 06.11.2026: Chatpush mit Vorschau und kurzem Versandintervall

DEV aktiv: 20261106-clubunio-push-preview, Basis mobile-hotpaths. Bisher zwei
Chatpushs mit 35,5s Mittel/48s Maximum bis Providerannahme, keine Gerätezeit.
Timerwartezeit von 60s auf 2s nach Abschluss, Genauigkeit 1s; Journal bestätigt
nun etwa 3s für leere Zyklen. Bis 100 Outboxeinträge, Versand unmittelbar je
Fanout. Kurzvorschau Absender80/Text180 erst nach frischen Quell-/Empfängerrechten
und Joinfloor; Routing bleibt IDs, andere Pusharten generisch. DE/EN-Systemtexte,
Freitext unverändert. Firebase/APNs erhalten den Kurztext; OS-Vorschau wirkt.
87 lokale Regressionen/2367 Assertions plus 18 PG-Pushfälle/219 Assertions grün;
Sprachprüfung2806 DE/EN plus PHP-Gruppen. PG-Fixtures zurückgerollt, Provider gefälscht.
Keine Migration/Appänderung, gesamte Config/Registry/Flags/ENV/Composer erhalten.
FPM/Timer aktiv, Worker success/Exit0, Health200/context401. Physische Ankunft noch
nicht neu gemessen. MOBILE-PUSH-PREVIEW-LATENCY.md; Manifest
1f56877364ae8196a1efbeff4aead1947145ffb71639e364a6be7e91d9d8b7dd.


## 07.11.2026: Verbleibende iPhone-Pushwartezeit reduziert

DEV aktiv: 20261107-clubunio-push-worker, Basis push-preview. Benutzer misst
10–12s bis iPhone; letzte zwei Pushs zuvor bereits 8/9s bis Firebase-Annahme.
Dauerhafter einzelner Worker mit 250ms Ruhepause, maximal 300s je Prozesslauf,
systemd-Neustart; Timer deaktiviert und als Rollbackunit erhalten. Neue Request-
kontexte je Zyklus, keine übernommenen Saison-/Rechtefakten. Fachsammlung weiter
alle zwei Sekunden nach Abschluss; Chat zuerst. Quell-/Empfängerprüfung jeweils
lokaler frischer Leserahmen, keine allgemeine Rechtecachefreigabe. Ziel65SQL/1702ms
auf47SQL/1255ms, Quelle37SQL/901ms auf12SQL/329ms im inaktiven Lesegate.
98 lokale Fälle/2481 Assertions plus18 PG-Pushfälle/219 Assertions grün;
Sprachprüfung2806 DE/EN plus PHP-Gruppen erfolgreich. Keine Migration/Appänderung.
Komplette Config/Registry/Flags/ENV/Composer erhalten. FPM und Worker aktiv,
Worker enabled/running ohne Restartschleife, Timer disabled/inactive,
Health200/context401. Keine Testnachricht/Providerzustellung erzeugt. Neue
physische iPhone-Ankunft noch nicht gemessen. MOBILE-PUSH-RESIDENT-WORKER.md.
Manifest cbbe1480e8b7217efaf5bbb622b44490720c4ee3ca7a8488cca1df83d3fb471d.


## 07.11.2026: Chatpush-Empfängerprüfung an echte Sitzung gebunden

DEV aktiv: 20261107-clubunio-push-bound, Basis push-worker. Letzte zwei neuen
Pushs vor diesem Release jeweils5s bis Firebase, nicht bis zum iPhone gemessen.
Privater CLI-Chatadapter liest die reale aktive Empfängersitzung frisch und
verwendet den bestehenden Leserahmen nur während eines Zielrechtechecks;
endet vor Writes/Quellprüfung/Provider, nächste Auslieferung wieder frisch.
HTTP-Aufrufe und Nicht-Chatziele unverändert. Ziel47SQL/1084ms auf11SQL/268ms
im Lesegate; Aktivierung11SQL/295ms. Keine TTL-/Prozess-Rechtecacheablage.
104 lokale Fälle/2593 Assertions plus18 PG-Fälle/219 Assertions grün;
Sprachprüfung2806 DE/EN plus PHP-Gruppen erfolgreich. Keine Migration/Appänderung.
Komplette Config/Registry/Flags/ENV/Composer erhalten. FPM und Worker aktiv,
keine Restartschleife, Health200/context401. Neue physische Pushzeit noch offen;
APNs-Best-Effort ausdrücklich dokumentiert. MOBILE-PUSH-BOUND-PROOF.md.
Manifest217585196c29b306be750ac1bb36d8393e1b1368fc6b56c9ca639e6418229a19.


## 09.11.2026: Akzeptierte Probetrainings aus My Teams ausblenden

Die Teamdetails und die separate teambezogene Liste blenden Anmeldungen mit
`workflow_key=accepted` aus. Die Filterung erfolgt mandantenbezogen in der
Abfrage und unabhängig von der Anzeigesprache. Im Modul Anmeldungen bleiben
Liste und Detail verfügbar. Die Mannschaftsliste zeigt übernommene Mitglieder.

DEV-Release `20261109-clubunio-my-teams-trial`, Basis `20261107-clubunio-tenant-storage`.
Zwei PostgreSQL-Tests mit 57 Assertions bestanden. DE/EN-Sprachprüfung grün.
Health200/context401 und FPM/Pushdienst aktiv. Keine Migration und kein App-Build erforderlich.


## 19.11.2026 – Kalenderslots für Platzanfragen

Gezieltes Delta im aktuellen Release 20261117-sv-sissach-mobile-oidc.
Die Webaktion requestSlot füllt eine Anfrage aus dem Tageskalender vor.
Neuer DE/EN-Hinweis erklärt den aktuellen Anlagenstatus im Anfrageablauf.
Bootstrap/CSS HTTP 200, beide Bladevorlagen kompiliert, PHP-FPM aktiv.
Quelldateisicherung unter shared/pitch-slots-backup-20261119. Details und
Rückweg in [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


## 19.11.2026 – Aufgezogene Zeitbereiche für Platzanfragen

Gezieltes Delta auf die aktuelle Basis
20261119-clubunio-member-change-conflicts. Die Webauswahl übergibt Beginn
und Dauer an das Anfrageformular. CSS v6 und JavaScript v2 sowie Bootstrap
liefern HTTP 200. JavaScriptquelle auf beiden Customdomains bytegleich
geprüft. Rückwegsicherung unter shared/pitch-range-backup-20261119.
Details in [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


## 19.11.2026 – Randscrollen für aufgezogene Platzanfragen

Gezieltes Oberflächendelta auf 20261119-clubunio-member-change-conflicts.
Der Webkalender scrollt während der Bereichsauswahl an seinen Rändern,
Beginn und Dauer bleiben an die markierten Zeitfelder gebunden. Bootstrap
und JavaScript v3 liefern auf beiden Customdomains HTTP 200, das JavaScript
ist bytegleich zum geprüften Quellstand. Rückwegsicherung unter
shared/pitch-edge-scroll-backup-20261119. Details in
[Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


## Laravel-E-Mail-Themes auf DEV und Stage (19.11.2026)

ClubUnio- und Custom-Domain-Vereinsdesign für App-Kontomails und Kampagnen
aktiviert. DE/EN, HTML/Klartext, Identity-Proofs und die jeweils aktiven
Kampagnenabläufe geprüft. Kein Schemawechsel und kein externer Testversand.
Release, Abnahme und Rückweg stehen in CLUBUNIO-EMAIL-THEME.md.


## 19.11.2026 – Randscrollen für vorhandene Belegungen

Gezieltes Webdelta auf 20261119-clubunio-support-panel. Kalenderkarten
scrollen beim Verschieben am Rand weiter. Die Drop-Zeit wird aus der
aktuellen Spaltengeometrie ermittelt. Beide Bladevorlagen kompilieren auf
DEV und Stage. Bootstrap und JavaScript v4 liefern HTTP 200, JavaScript
bytegleich zum geprüften Quellstand. Sicherung der drei Quelldateien unter
shared/pitch-move-scroll-backup-20261119. Details und Rückweg in
[Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


### 19.11.2026: Horizontaler Kalender-Randlauf

Gezieltes Zwei-Dateien-Webdelta auf `20261119-clubunio-support-management`, Stage `3ac81c0`. Belegungs-Drag scrollt in beide Achsen; Zielspielfeld wird beim Drop frisch ermittelt. Blade kompiliert, JS v5 öffentlich HTTP 200 und bytegleich auf DEV/Stage. Backup `shared/pitch-horizontal-scroll-backup-20261119`; Details/Rückweg in [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


22.11.2026: Modulweiser Mobile-Designumbau mit Spesen gestartet; vollständige
Implementierungs-/Prüfliste im Mobile-Repository docs/EXPENSES-REDESIGN.md.
44 gezielte Tests grün, native Geräteabnahme offen; weitere Module separat
ausgewiesen in docs/APP-REDESIGN.md. Backend/API unverändert.


## 22.11.2026: Modulweiser Appumbau abgeschlossen

Mobile-Implementierung aller verbleibenden Modulgruppen im neuen Design mit
vier parallelen Arbeitsgruppen integriert und gegenseitig geprüft. Mobile
Commit `769bf3d` auf `main` synchronisiert. 965 Tests im Gesamtlauf plus 40
Nachprüfungen nach den letzten Layoutkorrekturen erfolgreich; Dartanalyse und
lokale Übersetzungsprüfung grün. Figma und Flutter-Prüfbilder nachgeführt.
Umfang, Modulmatrix und native Restabnahmen: Mobile docs/APP-MODULE-REDESIGN.md.
Keine Backend-/Datenbank-/APIänderung, kein Deployment oder Store-Release.


## 22.11.2026 - Mobile: Ausweiskarte und Kalender abgeschlossen

Mobile main `53f17c3` (synchronisiert): tatsächliche Mitgliederausweiskarte
mit lokalem Markenlogo und abgesichertem PNG-Export neu gestaltet;
Platzstatuskarten nutzen volle Breite. Echte Monatsraster für Teamplanung
(kompakte Agenda bleibt Standard) und Bus, neues Platz-Tagesraster inklusive
Auswahl/Verschieben. Zivile Datumsberechnung gegen DST-Lücken/Duplikate geprüft.
Profil im bestehenden neuen Design zusätzlich geprüft. Lokale Monats-/Tageswahl
verursacht keine zusätzlichen API-Abfragen; Rollen-/Mandantenschutz bleibt.
1011/1011 Flutter-Tests bestanden, Analyse ohne Befund, 2129 vollständige lokale
Meldungen; zentrale Backend-Sprachfreigabe unverändert. Figma nun 28 Prüfansichten.
Details und visuelle Nachweise: mobile/docs/REDESIGN-CARD-CALENDARS.md.
Native iPhone-/Android-Abnahme auf Benutzergerät bleibt offen. Kein Backenddelta
und kein Backenddeployment für diese Darstellungsänderung erforderlich.


## 22.11.2026 - Mobile: iPhone-Rueckmeldungen korrigiert

Profil-/Login-/Sprachkarten und Mitgliederdossier vereinheitlicht; Teamplanung
mit korrigierten Tab-Symbolen, Markenfarben und Teilnehmerdarstellung.
Mobile-Quellcommit `9c4ffb4` baut auf dem erhaltenen iOS-Buildcommit `e842ff9` auf.
Pruefung und native Grenzen im Mobile-Repo docs/PROFILE-MEMBERS-PLANNING-FIXES.md.

Serverursachen behoben: Stage-Ausweisfreigabe war deaktiviert, jetzt aktiviert;
DEV bereits aktiv. Bestehende Mitgliederdokument-PDFs verwenden reine Vorschau
statt strenger Quittungsnormalisierung. Upload-/Scan-/Signaturregeln erhalten.
Zwei-Dateien-Delta auf DEV/Stage nach Baselineabgleich, kein Schemawechsel,
keine neuen Testdateien oder Konten und kein PROD-Eingriff. Acht Stage-Dateien
inklusive zweier bisheriger422-Faelle jetzt200 mit passendem Hash; Ausweis auch
fuer Elternprofil bestaetigt. Sechs PDFtests/31 Assertions und DE/EN-Pruefung gruen.
Bereitstellung/Rueckweg: CLUBUNIO-MOBILE-DOCUMENT-PREVIEW.md.


## 22.11.2026 - Vereinsausweis, Live-QR und Apple Wallet

Mobile main `48f498f`: Ausweis immer mit autoritativem Vereinslogo/-farbe,
unabhaengig vom App-Theme; echter QR in Ansicht/PNG und nativer PassKit-Dialog.
1046 App-Tests bestanden, separate Bildaufnahme bestanden, Analyse/i18n2138 gruen.
Backend: explizite Ausweisfreigabe je Mitgliederstatus, private Tokenausgabe mit
Widerruf/Neuausgabe, oeffentliche statusfrische QR-Pruefung in DE/EN ohne Login.
Kein Geburtsdatum/Kontakt/AHV im oeffentlichen Nachweis. Apple-Wallet-Ausgabe,
signierter Pass, Updateprotokoll und begrenzter Zertifikats-Push vorbereitet.
21 Backendtests/154 Assertions plus echte PG-Rueckrollpruefung auf DEV/Stage
erfolgreich. Zwei additive Migrationen und gezieltes Dateidelta auf DEV/Stage
bereitgestellt; QR-Pruefung aktiviert, Apple Wallet ohne Pass-Type-Zertifikat
bewusst deaktiviert, keine echten Apple-Pushes. Konkreter Stage-Refresh-Ausweis
mit rotem Logo/gueltigem Status und seinem oeffentlichen HTTPS-Ziel geprueft.
Keine Kontorechte geaendert, kein Datenimport, kein PROD-/Store-Eingriff.
Betrieb, Sicherungen und Rueckweg: CLUBUNIO-MEMBER-CARD-VERIFICATION.md.
Ausstehende Zertifikatseinrichtung mit Anleitung: CLUBUNIO-APPLE-WALLET.md.
Native iPhone-/Swift-/Wallet-Updateabnahme nach Einrichtung auf Benutzer-Mac.


## Event-QR-Check-in (22.11.2026)

Event-Zeitfenster, druckbarer QR-Aushang und ausdrückliche eigene
Anwesenheitsbestätigung in der App auf DEV/Stage bereitgestellt. RSVP bleibt
getrennt; Wiederholungen/Timeout-Abgleich ohne doppelte Anwesenheit. Additive
Migration `2026_11_22_000120_event_checkin` nach privater Sicherung gezielt auf
beiden Instanzen angewandt; synthetische PostgreSQL-Abnahme zurückgerollt.
Backend 28 Tests/162 Assertions, Mobile 1061 Tests erfolgreich, Analyse sauber.
Mobile-Commit `a0596e9` auf main synchronisiert. Öffentliche Association-Dateien
auf allen vier Hosts geprüft. Neuer nativer Build und Geräteabnahme erforderlich;
Android-Signierfingerabdruck laut Benutzer noch nicht vorhanden.
[Bedienung, Deployment, Rückweg und native Einrichtung](CLUBUNIO-EVENT-CHECKIN-RELEASE.md).


## Apple Wallet aktiviert (22.11.2026)

Echte Apple-Zertifikate auf DEV/Stage und nach zusätzlicher ausdrücklicher
Benutzerfreigabe auch PROD eingerichtet. PROD-Ausweis-/Walletdelta gezielt
samt Migrationen000100/000110 und Sicherung ergänzt, kein Datenimport.
Signaturen, PostgreSQL-Fachabläufe und HTTPS auf allen Instanzen geprüft;
Testdaten zurückgerollt. Minutenupdates eingerichtet und Lauf nachgewiesen.
Zertifikatsablauf22.12.2027. Physische iPhone-Abnahme und echte APNs-Zustellung
noch offen; Google Wallet folgt separat.
[Betrieb und Rückweg](CLUBUNIO-APPLE-WALLET.md).


## Google-Wallet-/PROD-Push-Konten (22.11.2026)

Bestehendes Cloud-Projekt clubunio-e8d01 und Aussteller3388000000023233410.
Wallet DEV als vorhanden bestätigt, Wallet Stage/PROD und eigenes PROD-Push-Konto
in Chrome erstellt. Wallet- und FCM-API bereits aktiviert. Keine Schlüssel
erzeugt und kein Serverbetrieb aktiviert. FCM-Rollenspeicherung wartet auf
explizite Bestätigung, Wallet-Developerzuordnung und Integration noch offen.
[Einrichtung und nächste Schritte](CLUBUNIO-GOOGLE-WALLET.md).


## Google-Wallet-Zugänge und PROD-Push eingerichtet (22.11.2026)

FCM-Rolle nach Benutzerbestätigung erteilt, drei Walletkonten als Developer
im Aussteller3388000000023233410 bestätigt. Vier getrennte Schlüssel privat
erzeugt/abgelegt; Wallet-OAuth und Lesezugriff auf DEV/Stage/PRODHTTP200,
FCM-PROD-Prüfung nur validate_onlyHTTP200, keine Zustellung. Core-PROD-Push
für iOS/Android sowie erforderlicher authentifizierter Mobile-Zugang aktiviert;
residenter runcloud-Worker eingerichtet und geprüft. Vorher0 Geräte/0 Outbox.
Bestehende produktive Plattformpräfixe erhalten, gezielt im Source nachgeführt
und gegen interne Präfixe als Clientkennung abgesichert.14Tests/35Assertions.
Google-Wallet-Fachintegration/Publishing und echte Gerätezustellung noch offen.
[Betrieb, private Ablage und Rückwege](CLUBUNIO-GOOGLE-WALLET.md).


22.11.2026: Google Wallet Backend/Flutter implementiert und auf DEV/Stage/PROD
aktiviert: Vereinsbranding, stabile umgebungsgetrennte Objekte, verschluesselte
Projektion, idempotenter API-Abgleich, Hintergrund-Statusupdates und bestehende
QR-Livepruefung. 33 Backendtests/200 Assertions, 20 Mobiletests (1 Capture-Skip),
echte PG-Rollback- und synthetische Google-Providerpruefungen alle drei Umgebungen
erfolgreich. Publishing access in Google-Konsole weiterhin1/2; Freigabe und
Android-Geraeteabnahme offen. Details: deploy/CLUBUNIO-GOOGLE-WALLET.md.


22.11.2026: Google-Wallet-Publishingantrag nach Benutzerbestaetigung ueber offiziellen Google-Support eingereicht (Request-Button ohne Wirkung). Submitted bestaetigt, Rueckmeldung laut Dialog bis36 Stunden per E-Mail; Publishingfreigabe noch ausstehend. Details: deploy/CLUBUNIO-GOOGLE-WALLET.md.


22.11.2026: iOS-Signierung geprueft: Core Associated Domains/Push/Wallet vorhanden; fehlende SVS-Test-App-ID mit diesen Capabilities registriert. Benutzer waehlt aktuelle Geraete-/Entwicklungsprofile durch automatische Xcode-Signierung am Mac. Strikter Nachweis der signierten Domains im Markenwerkzeug; Anleitung und offener Geraetest siehe deploy/CLUBUNIO-APPLE-WALLET.md und mobile/docs/IOS-DEVICE-SIGNING.md. Parallel bestaetigter IPA-Export des alten Core-Build15 ersetzt keinen aktuellen PROD-Neubau.


22.11.2026: Stage-Walletfehler auf FPM-open_basedir eingegrenzt; CLI hatte private Dateien lesen koennen, Webprozess nicht. Nur umgebungseigene Apple-/Google-Wallet-Ordner in Stage-/PROD-Pools ergaenzt, Konfiguration geprueft/graceful reloaded. FPM-Freigaben true und synthetischer PKPass in beiden Pools erfolgreich; Doku: deploy/CLUBUNIO-WALLET-RUNTIME.md.


23.11.2026: Elternlogins altersabhaengig umgesetzt, dokumentiert und DEV/Stage/PROD aktiviert. 39 synthetische PG-Pruefungen je Instanz, 13 lokale Backendtests/108 Assertions, 25 fokussierte Fluttertests. Stage-Kinderverknuepfungen ausdruecklich bestaetigt und auditiert freigegeben. Profilseite nach App-Neubau am Mac testen.


23.11.2026: Stage-Gmail403 auf falsche Backofficepruefung im Vereinsdomain-Callback eingegrenzt und durch mandantengenauen Mitgliederzugang ersetzt. Berechtigter nativer Member-Callback und verweigerter Mandant getestet,7Tests/36Assertions. Korrektur Stage/DEV/PROD mit gezielten Dateibackups bereitgestellt; erneuter Geraetelogin offen.


23.11.2026: Autorisierte PROD-Kontoaktivierung abgeschlossen: Konto105 aktiv, Portalzugang fuer bestehenden Mandanten12, Trainerrolle unveraendert, bestehende Keycloak-Identitaet autoritativ geprueft und eindeutig gebunden. Gezieltes Subject-Mapping statt globaler Freischaltung; private Sicherungen und Audit vorhanden.10Tests/54Assertions; echter iPhone-Login durch Benutzer noch ausstehend.


23.11.2026: Anonymer App-Einstieg Neue Mitgliedschaft nur noch in fest mandantengebundenen Custom Builds und bei ausdruecklicher Backendfreigabe sichtbar. Core blendet ihn aus; Anmeldung weiterer Kinder im angemeldeten Vereinskontext bleibt erhalten. Zwei Widgettests und gezielte Analyse erfolgreich; Mobile-Commit f9c278e synchronisiert, iPhone-Neubau erforderlich.


23.11.2026: Igloohome-Backendvollstaendigkeit und Authentifizierung geprueft; Notfallfunktion ergaenzt, beideAuditluecken behoben. Garderobe/Ballhaus7Tage, BusReservationsfenster+4h. Max60sOffenlegung nach3bestaetigten prePIN-Ausfaellen. DEV/Stage/PROD Migration160+Ansicht/Admin/Notfall bereit, Provider/Ausgabe weitergeschlossen bisrealeKonfiguration.50PGChecks jeInstanz,21FlutterTests,3051DEENSchluessel,2172MobileTexte/5Sprachen. NativeNeubau und echteBoxabnahme offen.


23.11.2026: SeparateChatTranslationLanguages/configFreigabe fuer24OpenAI-Ziele; UI bleibt2Sprachen. EigenerFlutterPolicytyp ohneUI-Katalogschnittmenge, lokalisierteAnzeigenamen, Arabic/PersianRTL. Migration170 erweitertbisherigeEnumconstraint; je47PGChecks/rollback,10Backendtests132Assertions,41Fluttertests. DEEN3075Schluessel undmobile2172/5Kataloge geprueft. Doku/neuerAppBuild-Hinweis nachgefuehrt.


## Support-Wissensbasis – 23.11.2026

Support auf DEV, Stage und PROD aktiviert; 18 kuratierte Hilfethemen DE/EN,
Titel-/Inhaltssuche mit bestehenden Zugriffsgrenzen. App öffnet Hilfe zuerst,
mit Leerzustand und Wiederholen; neuer App-Build erforderlich.
76 Live-Prüfungen je Umgebung, 6 Backendtests/120 Assertions und 15 Fluttertests grün.
Details: [Supportartikel und App-Wissensbasis](CLUBUNIO-SUPPORT-HELP-APP.md).


## Wiki für App und Web – 23.11.2026

25 App- und44 Web-Anleitungen jeweils DE/EN, Schritte/Bilder,138 vertonte
Schrittvideos mit Untertiteln; zusätzlich echte Android-Beispiele für vier Module.
DEV/Stage/PROD mit87 Live-Prüfungen je Umgebung aktualisiert. Native Anzeige
erfordert neuen App-Build. [Inhalt, Medien, Pflege und Abnahme](CLUBUNIO-WIKI.md).


## Wiki ohne Videos – 23.11.2026

DEV und Stage: Anleitungen, Schritte und 146 Bilder/Screenshots bleiben aktiv;
Videos/Player/Untertitel privat archiviert und nicht mehr verlinkt. Je 91 Live-
Prüfungen erfolgreich. PROD auf ausdrücklichen Wunsch unverändert.
[Freigabestand und Rückweg](CLUBUNIO-WIKI.md).


## 24.11.2026: Dashboard-Innenabstand auf DEV

Kleines CSS-/View-Delta auf `20261124-clubunio-daily-v2`: Kennzahlenpanel
mit 12 bis 20 px Innenabstand und erneuerter Asset-Cacheversion. Keine Migration.
Chrome Desktop/Mobil gemessen; Mandantenfarben und bisheriges Design erhalten.
[Abnahme und Rueckweg](CLUBUNIO-DASHBOARD-DESIGN.md).


## 24.11.2026: fertige DEV-Pakete auf Stage und PROD

Dashboard, Navigation, Backend-Arbeitsansichten, Alltagsablaeufe und SFV-Nachfuehrung
auf Stage/PROD aktiviert; Login-Themes V6 fuer vier Clients uebernommen.
Vier additive Work-Hub-Tabellen nach gepruefter verschluesselter Sicherung.
53 native Stage-/49 PROD-Pruefungen, bestehende Sicherheits-/Integrationskonfiguration
erhalten. Keine Datenauffrischung. Abnahme, Migrationsplan und Rueckweg: [Releaseprotokoll](CLUBUNIO-PROMOTION-20261124.md).


## App: Datumskacheln und reguläre Trainings – 24.11.2026

Heute: einheitliche Datumskacheln und lokale Datumsformatierung. My Teams zeigt
auch reguläre/Hallenzeiten ohne Sperrflags innerhalb des aktiven Plans. Backend
auf DEV/Stage geprüft; PROD unverändert. Stage Tenant1: Planwahl 0, Winterfreigabe
noch offen. Neuer App-Build für Kacheln erforderlich.
[Ursachen, Konfiguration und Abnahme](CLUBUNIO-MOBILE-TODAY-TEAM-TRAININGS.md).


## Winter Stage und App-Fixes auf PROD – 24.11.2026

Stage SV Sissach: Winterplan mit Audit aktiviert. PROD: Trainingsfilter und
Bild-only-Wiki gezielt nachgezogen, Videos privat archiviert. Bestehender Gmail-
Zugang zeigt zwei Wintertrainings beim Ba-Team.91 Wiki- und5 Trainingsprüfungen
auf PROD grün; kein neuer nativer Build.
[Freigabe, Prüfungen und Rückweg](CLUBUNIO-MOBILE-TODAY-TEAM-TRAININGS.md).


## 25.11.2026: React-Ladeoptimierungen auf DEV

Gemeinsame React-Laufzeit, Diagramme erst in Sichtweite und gebuendelte
Rechnungs-/Meldungsabfragen auf DEV aktiviert; Gestaltung und Animationen erhalten.
JavaScript gzip 126 auf 66 KB, Kennzahlen 1592 auf 167 ms, Aufgabenzaehler
bei 24 Aufgaben 1043 auf 127 ms. 59 Tests/757 Assertions, 41 DEV-Pruefungen.
Keine Migration; Stage/PROD unveraendert. [Messung und Rueckweg](CLUBUNIO-REACT-PERFORMANCE.md).


## Google Play Testvorbereitung – 27.11.2026

ClubUnio-Storeentwurf und Alpha-Zielregion EU27 + Schweiz gespeichert. Signierter Android-Testbuild in Vorbereitung; Upload/Testrollout wegen Chrome-Dateifreigabe und Testkanalauswahl noch offen. Keine öffentliche Veröffentlichung. [Stand und Abnahme](CLUBUNIO-GOOGLE-PLAY.md).


## App-Rechnungszugriff Geschäftsstelle – 30.11.2026

Fehlenden Rechnungsbutton auf PROD korrigiert: zentrale Rechnungs-Leseberechtigung statt alleiniger Admin-Rollenprüfung in Dossier, Listen und direktem Zugriff. 10 Tests/114 Assertions sowie native READ-ONLY-PROD-Prüfungen bestanden. Keine Migration, kein neuer App-Build. [Ursache, Abnahme und Rückweg](CLUBUNIO-MOBILE-OFFICE-INVOICES.md).

## 30.11.2026: App-Modulfreigaben ausgeliefert

DEV/Stage/PROD migriert, gesichert und geprüft. SV Sissach PROD Chat-Pilot Admin/Backoffice; DEV/Stage Nutzung erhalten. Native Kontenprüfung 37/37/3 erfolgreich, HTTPS gesund. Neues Modulmanagement unter App; nativer Neubau noch erforderlich. [Stand, Migration und Rückweg](CLUBUNIO-APP-MODULE-RELEASES.md).

## Sportanlage und Chatübersetzung – 30.11.2026

Gemeinsamer Menüpunkt Sportanlage mit getrennten Teilfreigaben Anlagenstatus/Platzreservationen sowie separater Chatübersetzung auf DEV, Stage und PROD. Bestehender Chatpilot bleibt erhalten. [Migration und Abnahme](CLUBUNIO-SPORT-SECTIONS.md); App-Neubau erforderlich.

## DEV-Datenbankwiederverwendung - 30.11.2026

Auf aktiver Pi-Basis gezieltes, DEV-gegates Connector-Delta aktiviert.
Warme FPM-Verbindungszeiten etwa 30-72 ms statt 229-418 ms ohne Wiederverwendung;
Sitzungsreset und bestehende Rechte erhalten. Keine gemeinsame Dienstumstellung,
keine DB-Migration, Stage/PROD unveraendert. Bei Folgereleases privaten
`CLUBUNIO_DEV_DATABASE_REUSE`-Schalter und gecachte Providerliste beachten.
[Messung, Abnahme, Migration und Rueckweg](CLUBUNIO-DEV-DATABASE-PERFORMANCE.md).

## Keycloak-Administrationsdesign (01.12.2026)

ClubUnio-Admin-Theme auf auth.clubunio.com erweitert: blaue Navigation,
abgerundete Arbeitsbereiche, mobiles Layout und korrigiertes Startseitenlogo.
Keine Datenmigration oder Auth-/Rechteaenderung. Rueckweg und Abnahme:
[Keycloak-Design](CLUBUNIO-KEYCLOAK-ADMIN-DESIGN.md).

## PROD-Release und Delta-Vertrag (02.12.2026)

Verbindlicher Release-Wrapper mit frischer PROD-Kopie, geplanter DDL, Delta-Merge/Wiederholung und Schutz lokaler Fachdaten ergaenzt. Exakte Schema-/Runtime-Pins werden erst nach passendem Deployment aktiviert; bestehende Spaltenaenderungen bleiben reviewpflichtig. Aktuelle Owner-Adapter verlangen ein gebundenes Ticket; CI-Schutztests ergaenzt. [Ablauf, Abnahme und Migrationsplan](deploy/CLUBUNIO-PROD-RELEASE-GATE.md).

## Schnittstellen-Schluessel auf PROD (02.12.2026)

Einmalig ausdruecklich freigegebene PHPMaker-Keys einschliesslich OpenAI und Azure Blob verschluesselt uebernommen:41 neue Settings,7 vorhandene SFV-Werte erhalten. Auf PROD-Kopie und durch den neuen Release-Wrapper geprueft; keine neuen Jobs/Freigaben/Provideraufrufe. Bexio/Meta benoetigen eigene OAuth-Freigabe; OpenAI-Projekt getrennt fuer Verein/Support hinterlegt (Support-Key noch offen), Azure-Profil inaktiv. [Zuordnung, Callbacks, Abnahme und Rueckweg](deploy/CLUBUNIO-PROVIDER-CREDENTIALS-20261202.md).


## 03.12.2026 — Kontoloeschantrag und Kinderchatfreigabe vorbereitet

Persoenlicher, idempotenter Antrag an die Geschaeftsstelle ohne automatische
Kontosperre/Vereinsaustritt. Separate, widerrufbare Elternentscheidung fuer
eigene Chatkonten unter13, serverseitig vor Chataktionen und Push geprueft.
19 PHP-Tests/185 Assertions gruen, DE/EN geprueft. Migration und neue App
vorbereitet, noch kein Instanzdeploy/Store-Release.
[Vertrag, Bearbeitung, Tests und Aktivierungsplan](CLUBUNIO-ACCOUNT-PRIVACY-20261203.md).

## 03.12.2026 — Aktualisierung nach Bearbeitung anwendungsweit

Gemeinsame Aktualisierung fuer elf Detailseiten, Finanzsummen und Elternereignisse.
12 neue Regressionstests/130 Assertions bestanden; DEV/Stage/PROD mit je29 nativen
Rollbackchecks geprueft, PROD-Gate mit257 Erhaltungschecks bestanden. Gesamtcheck:
Die anschliessend gefundenen126 Testfehler sind bereinigt; kompletter Windows-/Linux-Lauf mit je2299 bestandenen Tests,0Fehlern und1295 uebersprungenen Checks. Details: [Befund und Migrationsplan](CLUBUNIO-UI-REFRESH-20261203.md).


## FC Horizon: DEV-Storezugang (03.12.2026)

Zwei dedizierte Apple-/Google-Reviewer mit Keycloak und Trainerrechten nur im
synthetischen Demoverein19490 eingerichtet. Native HTTPS-Pairinglogins und
Modulzugriffe erfolgreich; anderer Verein403, Testsitzungen widerrufen.
Vier fehlende Demomodule und vier kommende Trainings ergaenzt. Keine Stage-/
PROD-Promotion oder Storeeinreichung; echte Geraeteabnahme bleibt offen.
[Einrichtung, private Ablage und Reviewanleitung](CLUBUNIO-DEV-HORIZON-STORE-REVIEW-20261203.md).


## FC Horizon: Vereinsadmin-Reviewzugang (03.12.2026)

Zwei zusaetzliche Vereinsadmin-Testkonten nur DEV/Mandant19490, ausdruecklich
ohne Plattformrechte. Regulaere MFA eingerichtet, falscher OTP abgewiesen;
beide nativen HTTPS-Pairinglogins und sechs API-Lesepfade200, fremder Verein403.
Geheimnisse nur privat, keine Storeeinreichung; Apple-Anmeldung bleibt offen.
[Abnahme und MFA-Reviewanleitung](CLUBUNIO-DEV-HORIZON-STORE-REVIEW-20261203.md).


## Korrektur: Storekonten ohne MFA (03.12.2026)

Nur zwei exakt gepinnte FC-Horizon-Vereinsadmins auf DEV von MFA ausgenommen;
OTP-Credentials entfernt. Plattform/weitere Vereine/Stage/PROD ausgeschlossen.
15 Tests/70 Assertions, Passwort-Only-Pairinglogins und Isolation erfolgreich.
Fruehere MFA-Anleitung fuer diese Storekonten aufgehoben.
[Abnahme und Rueckweg](CLUBUNIO-DEV-HORIZON-STORE-REVIEW-20261203.md).


## Mobile-Anmeldeanhaenge auf PROD (04.12.2026)

Historischen Lesezugriff auf vorhandene verschluesselte Vereinsquelle begrenzt
wiederhergestellt; kein Uploadprofil aktiviert, keine Datenmigration.
PROD-Importvertrags-Gate aktiviert:268 Erhaltungspruefungen, Wiederholung0Writes.
Drei gemeldete JPEGs und mobiler Datei-Controller nativ erfolgreich geprueft;
HTTPS200/unauthentifiziert401. Mobile Signatur unter der Navigation und kompakte
Anhangsaktionen separat im Mobile-Repository, Darstellung braucht neuen App-Build.
[Releasebeleg und Abnahme](CLUBUNIO-REGISTRATION-ATTACHMENT-RESTORE-20261204.md).


## Bestaetigter Elternzugriff auf PROD (06.12.2026)

Gezielt beauftragten Elternlogin fuer ein minderjaehriges Kind eingerichtet;
separate bestaetigte Loginvertretung erhaelt Ansicht/Teamplanung, Geschaefts-
kontakt und Rechnungsempfaenger bleiben unveraendert. Bestehende verifizierte
Adresse verwendet, keine neuen Rollen oder Einladungen. Zweimal16 Kopiechecks,
273 Gate-Erhaltungschecks und zweimal16 Livechecks erfolgreich; Wiederholung
ohne weitere Aenderung. Bestehende App kann die Ansicht neu laden.
[Umfang, Abnahme und Migration](CLUBUNIO-VERIFIED-MINOR-PARENT-20261206.md).


## Elternzugriffs-Korrektur auf allen Umgebungen (06.12.2026)

DEV und Stage auf denselben geprueften Reparaturdienst wie PROD nachgezogen;
Dateihash und fuenf Berechtigungsabhaengigkeiten auf allen drei Instanzen gleich.
Je20 native Checks und HTTPS200, Konfiguration erhalten, Daten-/Provideraktionen0.
Die persoenliche Freigabe bleibt PROD-spezifisch; kein weiterer PROD-Deploy.
[Release-Matrix und Abnahme](CLUBUNIO-VERIFIED-MINOR-PARENT-20261206.md).


## Mobile Mitgliedstatus/-typ (06.12.2026)

Status und Typ in Liste/Dossier, Bearbeitung nur Admin/Geschaeftsstelle mit
frischer API-Rollen-/Katalog-/Versionspruefung. Listenlookups gebuendelt und
mandantengebunden. Keine Migration; Backenddeployment und nativer Build offen.
[Umfang und Abnahme](CLUBUNIO-MOBILE-MEMBER-CLASSIFICATION-20261206.md).


## My Teams: Vereinsreihenfolge (07.12.2026)

Staff Trainer → Assistenten → weitere Funktionen; eigene Teams zuerst, zentrale
manuelle Vereinsreihenfolge mit Automatik. Keine Schemaänderung; Backenddeploy
und nativer Build separat. [Umfang und Prüfung](CLUBUNIO-TEAM-ORDER-20261207.md).


## App-Anmeldungen ohne abgeschlossene Dossiers (07.12.2026)

Zwei-Dateien-Backendkorrektur auf DEV/Stage/PROD, je10 native Read-only-Checks.
PROD-Gate273 Erhaltungschecks, Schema unveraendert, kein Live-Delta.
Neuer App-Build fuer Einschluss-Checkbox. [Abnahme](CLUBUNIO-REGISTRATION-COMPLETION-20261206.md).


## Mobile Mitglieder / Teamreihenfolge auf Stage und PROD (07.12.2026)

Zwölf gezielte Runtime-Dateien; je21 native Kopiechecks und17 lesende Livechecks,
HTTPS200. PROD-Gate273 Erhaltungschecks, Wiederholung0Writes, Schema192 erhalten.
Keine DDL, Datenmigration oder Änderung vorhandener Vereinsreihenfolgen.
Aktueller nativer Build separat erforderlich, DEV nicht verändert.
[Auslieferung und Abnahme](CLUBUNIO-TEAM-ORDER-20261207.md).
