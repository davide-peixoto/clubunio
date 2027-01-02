# ClubUnio

## 02.01.2027 – [DEV-Abnahme und Rückweg für ERP DEV](deploy/CLUBUNIO-PATCHES-20270102.md)

Die Composer-Pakete auf DEV sind abgenommen. Der Frontend-Lock enthält
lru-cache 11.6.9. Der neue WebSocket-Container lief bei der Prüfung nicht.
Der Rückweg auf ws 8.23.1 und die externe Abnahme waren erfolgreich.
Stage und PROD blieben unverändert. Keine Migration.

## 01.01.2027 – [Paketwartung und Pi-Ausfall](deploy/CLUBUNIO-PATCHES-20270101.md)

Der Paketwechsel auf DEV bestand die lokalen Prüfungen. Danach war der Pi
nicht mehr erreichbar. Die externe Abnahme und die ERP-Verbindung von Stage
sind offen. Stage und PROD wurden nicht aktualisiert. Keine Migration.

## 01.01.2027 – [Keycloak-Mailversand](deploy/CLUBUNIO-KEYCLOAK-MAIL-20270101.md)

Der gemeinsame Keycloak-Dienst versendet wieder Bestätigungsmails.
Beide betroffenen Registrierungen erhielten einen neuen Versandauftrag.
Der Patch-Agent prüft künftig zwölf Mailfälle vor und nach jedem Update.

## 30.12.2026 – [ERP-Hintergrundaufgaben auf dem Pi](deploy/owner-support-pilot/jobs89/README.md)

Nach dem Wechsel auf Frappe 16.69.1 sind die Anzeigezähler und
Ansichtseinstellungen der gemeinsamen DEV- und Stage-Site erneut geprüft.
Beide Jobs liefen erfolgreich. Die regulären Zeiten bleiben unverändert.

## 30.12.2026 – [Pi-Stilllegung und Frappe-Migration](deploy/CLUBUNIO-FRAPPE-16691.md)

LibreChat, n8n und die zwei zugehörigen Datenbanken sind gesichert und
auf dem Pi gestoppt. Ollama und MCP laufen weiter. Frappe 16.69.1 und
pypdf 7.4.2 sind auf allen zehn Sites aktiv. Die acht ERP-Sites laufen
mit ERPNext 16.64.2. Die einmalige Freigabe ist abgeschlossen.

## 30.12.2026 – [Patchbetrieb und Neustartfreigaben](deploy/CLUBUNIO-PATCHBETRIEB-20261230.md)

Dienst- und Containerneustarts für geprüfte Patches sind freigegeben.
Hostneustarts und Migrationen bleiben separat freigabepflichtig. ODBC,
Node in LibreChat, n8n, beide Tunnel und das ERP-Datenbankimage wurden
aktualisiert. Keine Migration und kein weiterer Hostneustart.

## 30.12.2026 – [Plattformupdates und OpenAI-Kosten](deploy/CLUBUNIO-PLATTFORM-20261230.md)

Der PROD-Kostenabruf hat beide Monate erfolgreich geladen. Keycloak 26.8.4,
Redis 8.6.10, ERPNext 16.64.1 und Frappe 16.68.0 waren der Zwischenstand. Kein Wechsel des
ClubUnio-Schemas. ERP separat migriert und die Socket.IO-Verbindung korrigiert.
Die [Hostwartung um 03:00 Uhr](deploy/CLUBUNIO-HOSTS-20261230.md) ist abgeschlossen.

## 29.12.2026 – [Livewire-Sicherheitsrelease und Paketprüfung](deploy/CLUBUNIO-PATCHES-20261229.md)

DEV, Stage und PROD laufen mit Livewire 4.4.14, Filament 5.12.7 und Laravel
12.78.0. Keine Daten- oder Schemaänderungen. Das PROD-Gate bestätigte Release
`4c97ed95047a4835adaed691dc9194ef`. Weitere Dienste und Hostwartung sind
im Releasebericht separat aufgeführt.

## 29.12.2026 – [Nummern im Mitgliederdossier](deploy/CLUBUNIO-MEMBER-IDS-20261229.md)

DEV, Stage und PROD erlauben berechtigte Änderungen von SFV-PersonID,
J&S-Nummer und AHV-Nummer im Reiter «Person». Keine Schema- oder Datenmigration.
PROD-Release `dd96f4dc6e8d40ebbad452c207792727` über das geprüfte Gate.

## Website: Vereinsgrössen und Angebotsformular (26.12.2026)

DE/EN-Angebote und Formular berücksichtigen bis 50, 150, 500 und 1’000
Mitglieder. Standardumfang und individuelle Erweiterungen klarer beschrieben;
Signage-Hardware und externe Gebühren ausgewiesen. Keine öffentlichen Preise.
Bestehender Anfrageversand, CRM, Spamprüfung und Rechtsseiten erhalten.
[Umsetzung und Releasebeleg](deploy/CLUBUNIO-WEBSITE-OFFER-20261226.md).

## Support und Knowledge Base auf DEV und Stage (26.12.2026)

[SV Sissach, Hintergrunddienste und zentrale Wiki-Redaktion](deploy/CLUBUNIO-SUPPORT-SVS-20261226.md)
beschreibt den aktuellen Testbetrieb und die Grenzen der Freigabe.

[Dashboard, interne Reaktionsziele, Fallrechte und Wiki-Lesezugriff über Keycloak](deploy/CLUBUNIO-SUPPORT-KB-ACCESS-20261226.md)
sind im Pilot eingerichtet. Die erste persönliche Zuweisung und Antwortfreigabe stehen aus.

Der Betreiber-Support hat einen gemeinsamen ERPNext-Katalog und je Umgebung
interne DE/EN-Entwürfe. [Einrichtung und Abnahme](deploy/CLUBUNIO-SUPPORT-KB-PILOT.md)
und [Umsetzungsplan für Plattform und Vereine](deploy/CLUBUNIO-PLATTFORM-VEREINE-PLAN.md)
beschreiben auch die nächsten Schritte für Low-Code und Vereinsshops.

## Website: Figma-Refresh veröffentlicht (24.12.2026)

Kompakter DE/EN-Auftritt mit grossen echten Web-/App-Aufnahmen, Lightbox,
Themenwechsel und SV-Sissach-Geschichte. ERP- und Website-/CMS-Angebotsumfang
aufklappbar ergänzt, ohne internen ERP-Produktnamen oder Entwicklungsstatus.
Formular, Versand, CRM-Übergabe, Datenschutz und Bilder erhalten.
CRM-Übergabe auch mit echtem Browser und Zustellbeleg geprüft; gezielte
RunCloud-Pfadkorrektur für die vorhandene private Outbox über das PROD-Gate.
[Umsetzung, Abnahme und Migrationsvertrag](deploy/CLUBUNIO-WEBSITE-REFRESH-20261224.md).

## Social-Media-Impressum und Datenschutz (22.12.2026)

DE/EN-Impressum und Datenschutz mit bestätigtem Einzelfirmennamen und Social-
Media-Abschnitt über das PROD-Gate veröffentlicht und öffentlich geprüft.
Facebook-Rechtsangaben gespeichert; Instagram-Profil-Link in der App noch offen.
[Umfang und Status](deploy/CLUBUNIO-SOCIAL-LEGAL-20261222.md).

## Website: Vereinsfinanzen im Überblick (22.12.2026)

DE/EN-Marketing mit Beiträgen, QR-Rechnungen, Kontaktabgleich, Spesenfreigaben,
Buchhaltungsübergabe, Zahlstatus und Finanzexporten unter der Marke ClubUnio.
Kompakte aufklappbare Übersicht; Cloudflare-Text auf aktiven Schutz aktualisiert.
Formular und CRM-Übergabe bleiben erhalten.
[Umfang, Quellen und Releasevertrag](deploy/CLUBUNIO-WEBSITE-FINANCE-20261222.md).

## PROD-Releases und Altbestand

PROD-Releases werden mit einer frischen Kopie von ClubUnio PROD geprüft.
PHPMaker bleibt als Nachschlagequelle für einzelne fehlende Altdaten verfügbar.
[Verbindlicher Releaseablauf](deploy/CLUBUNIO-PROD-RELEASE-GATE.md).


## Web-Social-Login auf PROD (14.12.2026)

Microsoft, Google und Facebook gelten fuer Plattform und Vereinswebzugang
(einschliesslich Custom-Domain) ohne zusaetzliche ClubUnio-MFA. Eigener
Social-Sitzungsbeleg; Passwort- und native App-MFA bleiben erhalten.
Bestehende Plattformidentitaet exakt dem bereits berechtigten Vereinskonto
zugeordnet, keine neue Rolle. PROD-Gate mit frischer Kopie, 84 native
Loginpruefungen und vollstaendige Offline-/CI-Pruefung bestanden.
Echte Provideranmeldung nach Auslieferung durch den Benutzer noch offen.
[Policy, Releasebelege und Rueckweg](deploy/CLUBUNIO-WEB-SOCIAL-POLICY-20261214.md).

## Hilfe für App und Web auf Stand 11.12.2026 vorbereitet

44 App-/77 Web-Anleitungen jeweils DE/EN: KI-Rechte/Kosten, geführte Aufnahme,
geteilte Spesenbelege, aktuelle Vertreterrechte, Datenschutz, Rechnungen und
Integrationen ergänzt. Bestehende Eltern-FAQ und Anmeldungsanleitungen korrigiert;
Schrittbilder reproduziert. Diese Inhaltserweiterung ist noch nicht ausgerollt.
[Umfang, Quellen und Auslieferungsplan](deploy/CLUBUNIO-HELP-UPDATE-20261211.md).

## Website: Sicherheit und neue Funktionen (11.12.2026)

Kompakte DE/EN-Startseite mit Familienzugriffen, geteilten Spesenbelegen, KI und
Vereinsdomain. Eigener Sicherheitsbereich mit Web-MFA, Zugriffsrechten und
Datensicherung; Cloudflare ausdrücklich zum öffentlichen GoLive. Formular und
ERPNext-Übergabe bleiben erhalten. [Umfang und Releasevertrag](deploy/CLUBUNIO-WEBSITE-SECURITY-20261211.md).


## PROD: fehlende zweite Elternkontakte ergänzt (11.12.2026)

Alle 2454 SV-Sissach-Mitglieder geprüft und 348 eindeutige Elternbeziehungen
ergänzt (126 Mütter, 222 Väter). Zuerst auf frischer PROD-Kopie getestet, dann
über das versiegelte Release-Gate angewandt und als echter App-Benutzer live
nachgeprüft. Beide gemeldeten Kinder haben Mutter und Vater im Dossier.
Bestehende Vertreter, Zugriffsrechte und Rechnungsempfänger erhalten.
Zwölf unbenannte Elternangaben und sieben fehlerhafte Kontaktfelder brauchen
noch manuelle Quelldatenkorrektur; Normalimport bleibt beendet.
[Abgleich, Erhaltung und Grenzen](deploy/CLUBUNIO-PROD-PARENT-CONTACT-COMPLETION-20261211.md).


## KI-Plattform auf DEV, Stage und PROD (11.12.2026)

13 KI-Funktionsbereiche mit zentraler Freigabe, Vereinsrollen, Projekt-/Speicher-
verwaltung und Istkostenabrechnung ausgeliefert. Drei additive Migrationen;
Bestandseinstellungen erhalten. Alter SV-Sissach-Trainingsindex auf PROD mit
293 vorhandenen Dateien eingebunden, ohne neue Indexierung. Vollsuite3001Tests,
drei GitHub-Checks, native Kopien52/53/57 und PROD-Gate293 bestanden.
Kostentimer Stage/PROD aktiv; echte Kosten brauchen den zentralen OpenAI-Admin-
Zugang, CHF-Tarif/FX und ERPNext-Freigabe bleiben explizit. Persoenliche
Browserabnahme separat offen. [Release, Belege und Einrichtung](deploy/CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md).

## PROD: alle 3362 Bexio-Rechnungen zugeordnet und live geprueft (11.12.2026)

Auch die letzten zwei Rechnungen mit geloeschtem Stammkontakt anhand der
authentifizierten Originalempfaenger eindeutig zugeordnet. Auf frischer PROD-Kopie
geprueft, ueber das Release-Gate tatsaechlich angewandt und beide PDFs live gelesen.
Alle 3362 Belege: 0 Status-/Betraegdifferenzen und 0 offene Rechnungs-Importfaelle.
Keine unbekannte Kontaktnummer erfunden, keine vorhandenen Rechnungen ueberschrieben.
[PROD-Abnahme und verbleibende benoetigte Angaben](deploy/CLUBUNIO-PROD-BEXIO-ORPHAN-HISTORY-20261211.md).

## Gesetzliche U18-Vertretungen auf PROD (11.12.2026)

Genehmigte gesetzliche Vertretungen mit verifiziertem persönlichem Zugang
erhalten die fünf Kinderdossierrechte automatisch bis zum 18. Geburtstag.
Code-Release mit 285 Erhaltungsprüfungen, ohne Tabellenmigration.
[Regel, Abnahme und Rückweg](deploy/CLUBUNIO-U18-REPRESENTATIVE-ACCESS-20261210.md).


## PROD: Daten-Nacharbeit ausgefuehrt (10.12.2026)

Zwölf weitere Elternbeziehungen korrigiert und einen Login mit vertippter E-Mail
deaktiviert. Sechs Bexio-Identitaeten bestaetigt, sechs Rechnungen neu uebernommen,
ein vorhandenes Original erhalten.3360 zugeordnete Rechnungen aktuell verglichen:
keine ungeklaerten Status-/Betraegdifferenzen.16 SFV-Datumsplatzhalter belegen
keinen Platz;1130 Aussentrainingsvorkommen ohne Ueberlappung. Nach Kopie19478/
Gate285 auf echter PROD angewandt, separat30 App-Benutzerchecks bestanden.
[Live-Nachweis und verbleibende benoetigte Angaben](deploy/CLUBUNIO-PROD-DATA-COMPLETION-20261210.md).

## PROD: Igloo und323 Elternbeziehungen produktiv uebernommen (10.12.2026)

Nach Kopie358 und erneutem Release-Gate auf der echten `clubunio_prod`
angewandt; als `clubunio-prod` separat live nachgelesen. Drei Igloo-Boxen aktiv,
323 eindeutige Eltern-Loginbeziehungen vorbereitet, Gmail weiterhin zwei Kinder.
20 mehrdeutige/unvollstaendige Beziehungen und der physische Igloo-Test bleiben
offen. Keine Rollen-/Rechnungs-/Trainingsaenderung oder Wiederaufnahme des
PHPMaker-Abgleichs. [Abnahme und genauer Umfang](deploy/CLUBUNIO-PROD-IGLOO-PARENTS-20261210.md).

## Mitgliederanmeldungen: kompakte Aktionen (10.12.2026)

Eine Aufnahme-Hauptaktion und ein gruppiertes Drei-Punkte-Menue statt der breiten
Aktionsleiste; Einstellungen gebuendelt, Namensklick oeffnet bestehende Details.
Anmeldestatus bleibt getrennt von sichtbaren Aufnahme-/Lizenzfiltern mit
mandantenbezogenen Lookup-Zaehlern. DE/EN, keine neuen Rollen oder Datenmigration.
DEV/Stage je75, PROD74 native Kopiechecks bestanden; alle drei Instanzen aktualisiert.
PROD-Gate285 Checks, Wiederholung0Writes und unveraendertes Schema bestaetigt.
Angemeldete Desktop-/Mobile-Sichtpruefung wartet auf die Stage-Anmeldung.
[Bedienvertrag, Abnahme und Rueckweg](deploy/CLUBUNIO-REGISTRATION-LIST-UI-20261210.md).

## PROD: Kindersicht und Eltern-Loginmigration (10.12.2026)

Zwei bestaetigte Vatervertretungen hatten nach dem Kontaktimport keine
Login-/Ansicht-/Terminrechte. Nach Kopie23/Gate285 sind beide Kinder in
App-Mitgliederliste, Teamprojektion und Dossier sichtbar;12 produktive
App-Benutzerchecks bestanden. Rolle und Rechnungsempfaenger erhalten.
343 weitere gesetzliche Vertretungsbeziehungen brauchen separaten Loginabgleich;
die Rechnungsempfaengerliste0offen ist dafuer kein Abschlussnachweis.
[Ursache, Korrektur und Restbestand](deploy/CLUBUNIO-PARENT-LOGIN-PROD-20261210.md).

## PROD-Teststart und verbleibende Fachfaelle (10.12.2026)

Vier persoenliche Testzugaenge geprueft; Plattform-Keycloak-Einladungen, allgemeine
Vorstartsperre und Chat-Pilotfilter gezielt freigegeben. Frische PROD-Kopie17
Checks, Gate285/Repeat0, eingefrorener Quellvergleich0Delta; Live-Importer bleibt
beendet. Rechnungsempfaenger-/Anmeldungsreview0 offen,34 Trainingsplaene verknuepft. Verbleibende
Spiel-/Rechnungs-/Igloo-Faelle und Grenzen der Selbstregistrierung sind benannt.
[Abnahme und Testablauf](deploy/CLUBUNIO-PROD-TESTSTART-20261210.md).

## PROD:500 nach Login korrigiert (10.12.2026)

Fehlende Ursprungsvariablen in der nativen Sitzungspruefung ergaenzt; bestehende
PROD-Haertungen erhalten. Fehler auf frischer Kopie reproduziert, danach24
Checks fuer angemeldete Verwaltungs-/Portalsitzungen und echte HTTP-Verarbeitung
bestanden;362 Tabellen unveraendert. Sechs Offline-Regressionen ergaenzt.
PROD-Gate285/Repeat0, keine Konfigurations-/Fachdatenauffrischung oder Live-Delta.
[Ursache, Korrektur und Abnahme](deploy/CLUBUNIO-POSTLOGIN-500-PROD-20261210.md).

## SV-Sissach-Anmeldung auf Kundendomain (10.12.2026)

my.svsissach.ch nutzt jetzt den eigenen PROD-Client mit stabilem SV-Sissach-
Design. DE/EN-Login und Passwort-Reset-Seite mit Vereinslogo/roten Akzenten
geprueft; zentraler Login bleibt bei ClubUnio. Zwei frische PROD-Kopien je71
Checks/362 unveraenderte Tabellen,22 Keycloak-Vergleiche, PROD-Gate285/Repeat0
und27 oeffentliche Checks bestanden. Keine Fachdatenaenderung oder Live-Delta.
[Zuordnung und Abnahme](deploy/CLUBUNIO-SVS-DOMAIN-LOGIN-20261210.md).

## PROD-Kundendomain angebunden (10.12.2026)

my.svsissach.ch fuehrt ueber Cloudflare zur bestehenden PROD-Instanz;
customers.clubunio.com ist nur das technische CNAME-Ziel. Kunden-DNS bleibt beim
Kunden. Login-Weiterleitung und Signage /signage oeffentlich und im Browser
geprueft;40 native Kopiechecks,362 Tabellen erhalten,19 Keycloak-Vergleiche und
PROD-Gate285 Checks/Wiederholung0Writes bestanden. Kein Live-Delta.
Persoenliche MFA-Abnahme und RunCloud-Origin-Zertifikatserneuerung separat offen.
[Abnahme und Betriebsstand](deploy/CLUBUNIO-CUSTOM-DOMAIN-PROD-20261210.md).

## main auf DEV, Stage und PROD nachgezogen (09.12.2026)

Anwendungsstand `0ae9a22f` mit den nativen Sicherheits-/Umgebungsadaptern sowie
frischem, reproduziertem Vite-Build ausgeliefert. Fehlende Anleitungsbilder auf
DEV ergaenzt. PROD ueber den versiegelten Release-Wrapper:285 Erhaltungspruefungen,
Wiederholung0Writes,199 Migrationen/Schema unveraendert und Importfreigabe aktiv.
Private Konfiguration erhalten; DEV/Stage bleiben am Pi-ERP. Keine Datenauffrischung.
[Release, Kopiepruefungen und Nachtests](deploy/CLUBUNIO-MAIN-PROMOTION-20261209.md).

## Registrierung und App-Rueckweg auf DEV, Stage und PROD (09.12.2026)

Automatische eindeutige Mitglieder-/Elternzuordnung und frische Trainer-/TL-Rollen
jetzt auf DEV4, Stage3 und PROD12 aktiv. Keine manuellen Sonderrechte aus der
Automatik. Verifikationsmail mit freigegebenem Rueckweg und signierter DE/EN-
App-Fortsetzung. Je45 native Kopiechecks,358/361/362 Tabellen erhalten;
PROD-Gate285 Checks und Wiederholung0Writes, HTTPS je Umgebung bestanden.
Gemeinsame Keycloak-Erfolgsseite nach eigenem PROD-Gate ebenfalls nachgezogen;
neues Skript auf allen drei Client-Loginseiten per Hash geprueft.
Android-Core0.1.0(31) signiert und im internen Google-Play-Test bereitgestellt;
iOS-Neubau/Verteilung und Geraeteabnahme offen. Mobile-main `8d276062`,
vollstaendige Fluttertests, Analyse und Sprachpruefung sowie GitHub gruen.
[Vertrag, Releasebelege und App-Grenzen](deploy/CLUBUNIO-IDENTITY-RETURN-20261209.md).

## Weitere PROD-Rechnungszuordnungen abgeschlossen (09.12.2026)

65 Kategorien,38 Saisonzuordnungen und7 Beitragsmarkierungen auf101 Rechnungen
ergaenzt. Nur bereits bestaetigte lokale Originalmetadaten mit exakten Quellhashes;
keine Preis-, Zahlstatus- oder Saldoaenderung. Alle19 vorherigen Betragskorrekturen
erhalten. Frische PROD-Kopien, Delta-Erhaltung, Wiederholung0Writes,285 native
Checks je Release und369 Fachfingerprints bestanden. Aktive Mitglieder- und
Registrierungs-Migrationslisten0offen.13 uneindeutige Altbelege und8 externe
Faelle getrennt dokumentiert; Bexio lieferte eine HTML-Wartungsseite statt JSON.
[Abnahme und genaue Restliste](deploy/CLUBUNIO-INVOICE-PENDING-20261209.md).

## Automatische Vereinszuordnung auf Stage (09.12.2026)

SV Sissach3: eindeutige Mitglieder-/Elternzuordnung nach bestaetigter Identitaet;
Trainer und technische Leiter bei jedem Login frisch ableiten und zurueckstufen.
Admin/Geschaeftsstelle/Clubhaus manuell. Unbekannte Registrierung ohne Konto/Mail.
50 gezielte Tests/263 Assertions,40 native Kopiechecks und361 Tabellen erhalten;
App-Callback, Token und Kontext geprueft, DE/EN-HTTPS-Antworten korrekt.
DEV/PROD unveraendert. [Vertrag und Abnahme](deploy/CLUBUNIO-AUTOMATIC-IDENTITY-STAGE-20261209.md).

## PROD-Rechnungen: 20 Betraege und307 Kalenderbeitraege nachgeprueft (08.12.2026)

19 eindeutige Preis-/Rabattabweichungen aus Bexio-Originalpositionen korrigiert;
ein Storno war bereits richtig und wird korrekt verglichen. Alle307 Passivbeitraege
als Kalenderjahre bestaetigt, keine kuenstliche Fussballsaison-Zuordnung.
Frische PROD-Kopien, Delta-Erhaltung, atomarer finanzieller Konfliktschutz und
Wiederholung0Writes bestanden;285 native Releasechecks und366 Fachfingerprints.
PROD angewandt, zwei Original-PDFs HTTP200, Importfreigabe aktiv, kein Live-Delta.
[Abnahme und verbleibende Altperiode](deploy/CLUBUNIO-INVOICE-FOLLOWUP-20261208.md).

## Importierte PROD-Rechnungen: Korrektur abgeschlossen (08.12.2026)

Auf PROD9'602 Kategorien, 2'379 Saisons und 416 Bexio-Verknuepfungen ergaenzt;
3'353 Dokumentstatus gesetzt und die Zahlungs-/Dashboardanzeige abgeglichen.
Beide betroffenen Original-PDFs wieder HTTP200. Betragsabweichungen und unklare
Perioden bleiben erhalten. Frische Kopien, Delta-Erhaltung, Wiederholung0Writes,
285 native Releasechecks und365 Fachdatenerhaltungsfingerprints bestanden.
Der freigegebene enge Audit-Fix ist aktiv. [Abnahme und Grenzen](deploy/CLUBUNIO-INVOICE-RECONCILIATION-20261208.md).

## SV-Sissach-Registrierung auf Stage (08.12.2026)

Korrigiert auf aktuellen SV Sissach3 (`sv-sissach-refresh`); historischer
SV Sissach(old)1 aus App-Auswahl entfernt. Konto-/Mitgliedsanmeldung und
Webformular aktiv, elf HTTP-Pruefungen und native App-Benutzerpruefung bestanden.
DEV/PROD unveraendert.
[Testzugang, Freigabe und Rueckweg](deploy/CLUBUNIO-STAGE-SVS-REGISTRATION-20261208.md).

## SV-Sissach-Migrationsabschluss (08.12.2026)

Ohne ermittelbare Vertretung geht die Rechnung fuer offene Migrationsfaelle an
das Mitglied selbst. DEV47, Stage44+44 und PROD39 Faelle geprueft angewandt;
jeweils0 offen und0 Wiederholungswrites. Vorhandene native Trainingsplaene
werden ueber ihren bestehenden Gegenverweis als uebernommen erkannt; historische
Quellen bleiben unveraendert. PROD34 weiterhin im Archiv. Kopietests, PROD-Gate
und HTTPS-Nachkontrollen bestanden. [Abnahme und Grenzen](deploy/CLUBUNIO-MIGRATION-COMPLETION-20261208.md).

## Spesen teilen auf DEV, Stage und PROD (08.12.2026)

Teilen-Wizard für E-Mail-Inhalte, PDF und Bilder sowie vereinsweite eindeutige
Schiedsrichter-/Dresswäschepositionen pro SFV-Spiel implementiert und auf allen
drei Backend-Instanzen ausgerollt. Vorhandene zentrale OpenAI-Verbindung
angeschlossen; vollständige Backendprüfung und native Kopieprüfungen grün.
[Vertrag, Tests, Migration und Releasegrenzen](deploy/CLUBUNIO-EXPENSE-SHARING-20261207.md).
App-Integration auf dem aktuellen Branch erhält den ergänzten Geräteschutz;
Neubuild und signierte iOS-Geräteabnahme bleiben separat am Mac.
PROD-Storekatalog unverändert.

## Zentrale Buchhaltung auf DEV, Stage und PROD abgenommen (07.12.2026)

Die Plattformverwaltung übernimmt bestehende Bexio-/ERPNext-Anbindungen als
kanonische Referenzen, ohne Zugangsdaten zu kopieren oder erneut zu autorisieren.
PROD: SV Sissach (Mandant 12) mit genau einer gültigen Bexio-Referenz; alle 20
bestehenden Einstellungen samt verschlüsselten Werten unverändert. Die tatsächliche
CLI-Wiederholung änderte nichts. ClubUnio-eigenes ERPNext bleibt separat im
Plattformkontext; die Anzeige bestätigt lokale Konfiguration, keine Liveverbindung.

DEV 24 und Stage 22 native Prüfungen, PROD 24 native Prüfungen sowie die deutschen
und englischen Verwaltungsansichten (HTTP 200) bestanden. Stage/PROD bestanden
zusätzlich je acht HTTP-Prüfungen mit den erwarteten Erfolgs- und Sperrantworten.
Auf PROD sind Simulationen und Zahlungs-Sandbox weiterhin aus; keine Bankzahlung,
Tokenkopie oder externe Buchhaltungsübertragung gehörte zu dieser Abnahme.
[Vertrag und Releaseverlauf](deploy/CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md),
[bereinigter Releasebeleg](deploy/evidence/accounting-platform-20261207/release.json).

## Kompakter Website-Relaunch (07.12.2026)

Ergänzung: drei sichtbare Web-/App-Vorschauen direkt unter dem Einstieg,
mobil seitlich scrollbar und per Lightbox vergrösserbar. Die App-Vorschau zeigt
die anonymisierte Startseite mit Schnellaktionen und Pendenzen.
[Abnahme/Releaseweg](deploy/CLUBUNIO-WEBSITE-RELAUNCH-20261207.md).

clubunio.com: neuer DE/EN-Auftritt nach editierbaren Figma-Konzepten, vier
interaktive Themenwelten und rund60% weniger Text. App/KI, Integrationen,
Baselbieter Herkunft und Angebote bleiben sichtbar. Bestehende Formularübergabe
an ERPNext erhalten. Vollständige Offline-Regression und PROD-Gate bestanden;
fünf öffentliche Dateien veröffentlicht,273 native Prüfungen und HTTPS-Abnahme
grün. [Releasebeleg](deploy/CLUBUNIO-WEBSITE-RELAUNCH-20261207.md).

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
bleibt offen. [Vertrag und Releasebeleg](deploy/CLUBUNIO-PAYMENT-SANDBOX-20261207.md).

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
[Architektur und Grenzen](deploy/CLUBUNIO-INTEGRATION-PLATFORM-PLAN.md), [Releasebeleg](deploy/evidence/payment-routing-dev-20261207/release.json).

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
[Abnahme, Firmenbindung und Rueckweg](deploy/CLUBUNIO-AGENT-BEXIO-PRODUCTION-20261207.md).


## Saisonweite SFV-Teamautomatik (07.12.2026)

Bekannte SFV-Spiele bis Saisonende, Trainings weiterhin56Tage. App mit
SFV-Status und geschuetztem manuellem Restablauf. Backend auf DEV, Stage und
PROD mit je20 nativen Checks und PROD-Gate ausgerollt;27 zusaetzliche Termine,
Wiederholung0Neuanlagen. Neuer App-Build fuer die Darstellung erforderlich. [Vertrag und Abnahme](deploy/CLUBUNIO-SFV-SEASON-AUTOMATION-20261207.md).

## Zahlungskonten und dauerhafter Ereigniseingang (07.12.2026)

Drei neue Tabellen verbinden Anbieter-Konten, Zahlungsvorgaenge und verschluesselte
Ereignishinweise. Stripe/Payrexx mit Lease-Fencing, Dublettenschutz, begrenzten
Wiederholungen und auditiertem Replay. App-Rechnungsversuche werden bei konfiguriertem
Konto atomar zugeordnet; deaktivierte Konten sperren Button und POST.
123 gezielte Tests/1085 Assertions; nach nativer Rechtekorrektur 28/265 erneut geprueft.
21 Runtime-Dateien und drei additive Tabellen auf DEV, 55 native Rollbackchecks.
Keine echten Zahlungen oder Anbieter-HTTP-Aufrufe. Gesamtlauf und exakte GitHub-
Commitpruefung bleiben vor/nach jeder Synchronisation verbindlich.
[Umfang, Abnahme und Transportgrenzen](deploy/CLUBUNIO-PAYMENT-EVENTS-DEV-20261207.md).

## Abgeschlossene App-Anmeldungen optional (06.12.2026)

SQL-Filter vor Zaehlern/Pagination und expliziter Einschluss bei der App-Suche.
Kein Loeschen oder Aendern der Aufnahme-/Detailrechte. [Vertrag und Abnahme](deploy/CLUBUNIO-REGISTRATION-COMPLETION-20261206.md).


## Worldline Saferpay nach Dokumentationsabgleich (06.12.2026)

ReturnUrl-Objekt korrigiert, kurze Anbieterreferenzen und kontextgebundene IDs.
Sieben synthetische Initialize-/Assert-/Capture-Ablaufe zentral in DE/EN;
71 gezielte Tests/718 Assertions und 39 native DEV-Rollbackchecks erfolgreich.
11 Runtime-Dateien ohne DDL ausgeliefert. Nur FC Horizon DEMO19490: Saferpay12
bereit; App-Auswahl bleibt Stripe. Keine echten Zahlungen oder Rechnungsbuchungen.
Stage/PROD unveraendert. Der komplette isolierte Gesamtlauf bleibt vor jedem Push
verbindlich; der GitHub-Status ist fuer die jeweils gepushte Commit-ID zu pruefen.
[Dokumentationsabgleich, Abnahme und offene Anbieterpruefungen](deploy/CLUBUNIO-SAFERPAY-DEV-20261206.md).

## RaiseNow Initialisierung als DEV Simulation (06.12.2026)

Dokumentierter Zahlungs-POST, getrennte Eingangssimulation und verschluesselt
gecachte synthetische OAuth-Tokens. Zentraler Simulator fuer vier feste
CHF-10-Testablaeufe; kein Netzwerk, keine echte Zahlung/Rechnungsbuchung.
61 gezielte Tests/402 Assertions, DE/EN und 28 native DEV-Rollbackchecks erfolgreich.
Nur FC Horizon DEMO, keine DB-Migration. Vollstaendige Pre-Push-Pruefung bleibt
verbindlich; App und PROD unveraendert.
[Umfang, API-Vertraege und Abnahme](deploy/CLUBUNIO-RAISENOW-INITIALIZATION-DEV-20261206.md).

## Integrationsframework und App Zahlungssimulation (06.12.2026)

Zentrale Verbindungen pro Mandant, Bexio-/ERPNext-Adapterbruecken und vier
API-basierte Checkoutsimulationen auf DEV implementiert. RaiseNow-Hub-Eingangsvertrag
und HMAC auf DEV geprueft, explizite Eingangsfassade mit 20 nativen Checks. App-Aktion Jetzt zahlen mit ehrlicher Simulation ohne
Zahlung oder Rechnungsbuchung, Figma-Komponente wiederverwendet. Native DEV-Abnahme
mit 14 Checks und restaurierter Sicherung erfolgreich; Gesamtpruefungen laufen.
Demo nur FC Horizon; Stage/PROD unveraendert.
[Umfang, Teststand und Rueckweg](deploy/CLUBUNIO-INTEGRATION-PLATFORM-DEV-20261206.md).

## Mobiler MFA-Uebergang ohne zweites Passwort (05.12.2026)

Die Web-Korrektur03.12. liess mobile Pairings noch aus. Auch diese Fortsetzung
nutzt jetzt den gerade verifizierten ersten Faktor; initialer App-Einstieg,
MFA, Frische, Identitaets- und Geraetebindung bleiben erhalten.
[Ursache, Abnahme und Auslieferungsstand](deploy/CLUBUNIO-MOBILE-MFA-STEPUP-20261205.md).

## Registrierung in der App auf Stage und PROD (05.12.2026)

Direkte Keycloak-Selbstregistrierung aus; Kontoanlage ueber die App und
Freigabe/Rechte im Backend. Passkeys, E-Mail-Bestaetigung und Passwortreset an.
Stage/PROD je33 native Kopiechecks, Gate273 Erhaltungschecks und vier DE/EN-
Einstiegsproben erfolgreich. Bestehendes Servicekonto ohne neue Rollen verwendet,
allgemeiner Versand weiter gesperrt. App-Biometrie bleibt pro Geraet im Profil.
[Abnahme, korrigierter Auslieferungshelfer und Rueckweg](deploy/CLUBUNIO-APP-REGISTRATION-CORRECTION-20261205.md).

## Historischer Zwischenschritt: Keycloak-Kontoerstellung (05.12.2026)

Die direkte Realm-Kontoerstellung wurde anschliessend gemaess obiger
Betreiberpraezisierung wieder ausgeschaltet; Passkeys bleiben aktiv.

Gemeinsamer Realm fuer Stage/PROD und ausdruecklich auch DEV: Kontoerstellung,
E-Mail-Bestaetigung und Passkeys freigegeben. Keine automatischen Vereinsrechte;
bestehende Konten/Faktoren/Rollen erhalten. Native App-Biometrie je Geraet im
Profil aktivierbar, kein neuer Build.17 Identitaets- und273 PROD-Erhaltungschecks,
DE/EN-Einstiege200, Wiederholung0Writes; allgemeiner Versand weiter gesperrt.
[Umfang, Abnahme, korrigierter Pruefhelfer und Rueckweg](deploy/CLUBUNIO-IDENTITY-REGISTRATION-PASSKEYS-20261205.md).

## Owner-ERPNext auf DEV/Stage am Pi (04.12.2026)

Kunden-/Supportinterface auf DEV und Stage aktiv, ausschliesslich ERPNext Pi
`https://erp-dev.clubunio.com`, getrennte API-Konten und Namespaces. Je 15 native
Checks und vier echte API-Lesepruefungen; bestehende Daten erhalten. PROD von
diesem Release unberuehrt. [Auslieferung und Migration](deploy/CLUBUNIO-OWNER-ERPNEXT-PI-20261204.md).

## Versand gesperrt und Rechnungspruefung auf PROD (04.12.2026)

Zentrale Sperre fuer Mail, Push und Keycloak-Einladungen auf DEV/Stage/PROD:
je22 native Checks, HTTPS200, Versand0. Frueheste Freigabe10.12.2026, keine
automatische Datumsumschaltung. Lokale Beitrags-/Rechnungspruefung und
Transferledger auf PROD:55 native Checks, Gate273 Erhaltungschecks,
Wiederholung0Writes, Migration192. Echte Bexio-Transfers auf PROD bleiben aus.
[Versandsperre](deploy/CLUBUNIO-MESSAGE-DELIVERY-20261204.md),
[PROD-Abnahme und Wiederanlauf](deploy/CLUBUNIO-AGENT-BILLING-PROD-20261204.md).

Direkte Apple-Wallet-/Meta-Transporte ebenfalls gesperrt; PROD-Unterkontakt-
pruefung nachgezogen. Android0.1.0(29) intern verfuegbar, DEV/Stage-Katalog29.
Kein oeffentlicher App-Release oder PROD-Updatebanner.
[Android-Abnahme und Testzugang](https://github.com/davide-peixoto/clubunio_mobile/blob/main/docs/REGRESSION-ANDROID29-20261204.md).

## Bexio-Rechnungsagent auf DEV/Stage (04.12.2026)

Bestaetigte Einzeluebertragung intern freigegebener Rechnungen an die Bexio-
Testfirma, dauerhafte Claims und kompletter Empfaenger-/Positions-/Betragsabgleich.
Je54 native Rollbackchecks, HTTP200; PROD von diesem Ausbau unberuehrt. Stage
braucht noch seine eigene Testverbindung; kein echter Provider-POST ausgefuehrt.
[Umfang, Abnahme und Migration](deploy/CLUBUNIO-AGENT-BEXIO-20261204.md).

## Owner-Support mit ERPNext (04.12.2026)

Zammad aus aktiver Runtime entfernt. Owner-Kundencockpit und ERPNext-Issues mit
expliziten Eskalationen, veroeffentlichten Antworten und Mandantentrennung
auf PROD aktiv; lokale, native Kopie-, API- und SVS-Releasepruefungen bestanden. Release und
Betrieb: [ERPNext Owner-Support](deploy/CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md).

## Anmeldungen auf DEV/Stage/PROD migriert (04.12.2026)

69/162/96 Bestandsantraege im gefuehrten Prozess;55/112/73 bereits akzeptierte
Faelle explizit abgeschlossen, keine weiteren Aufgaben. Originale Stammdaten,
Konten/Rechte und Dokumente erhalten; keine Einladungen, Mails oder neuen Konten.
Versand getrennt gesperrt. Native Abnahme24/37/24 Checks,122 lokale Tests,
PROD-Gate269 Erhaltungschecks und Wiederholung0Writes erfolgreich, HTTPS gesund.
[Auslieferung, Rueckweg und offene Versandabnahme](deploy/CLUBUNIO-REGISTRATION-PROCESS-PROMOTION-20261204.md).

## Rechnungsagent: erster lokaler Ausbau (04.12.2026)

Saisonbezogene Beitragsluecken und Ausnahmen, einzeln bestaetigte Entwuerfe und
begrenzter Bexio-Status-/Betragscheck im bestehenden Assistenten implementiert.
DEV/Stage bereitgestellt, je40 native Rollbackchecks DE/EN erfolgreich; PROD
unveraendert. Produktive Uebertragung und dauerhafte Arbeitsauftraege noch offen.
[Umfang, Grenzen und Migrationsplan](deploy/CLUBUNIO-AGENT-BILLING-20261204.md).

## Restabnahme auf Stage: U18, Beitraege und Datenschutz

40 native Fach- und26 Datenschutzchecks mit vollstaendigem Rollback erfolgreich.
Lokale Regressionen und DE/EN-Formulare erweitert. Kein echter Versand, keine
Zahlungen, kein Runtime-/Datenrelease auf DEV oder PROD. Mobile Sichtpruefung
wartet auf entsperrten Windows-Desktop; echte App-Geraeteabnahme separat.
[Testmatrix und verbleibende Abnahme](deploy/CLUBUNIO-REMAINING-QA-20261204.md).

## PROD-Delta erhaelt native Daten und Vertreter (04.12.2026)

Jeder Lauf prueft348 native Tabellen/lokale Datenanteile vor dem Commit;
abweichende Alt-Elterndaten kanonischer Dossiers stoppen zur Pruefung.
Frische PROD-Kopien, Wiederholung0Writes und neue Konflikt-/Seiteneffekttests
erfolgreich. Importer aktiv, Live-Baseline/Ledger/Konfiguration unveraendert;
kein Live-Delta gestartet,12-Stunden-Takt unveraendert.128 Fachtests/1034 Assertions,
16 Wrappertests und DE/EN erfolgreich.
[Regeln, Abnahme und Rueckweg](deploy/CLUBUNIO-DELTA-PRESERVATION-20261204.md).

## Vertreter-Tab auf PROD korrigiert (04.12.2026)

Null-Fehler beim Oeffnen durch falsch benannten Filament-Queryparameter
behoben.64 Tests/408 Assertions und je13 native READ-ONLY-Checks auf frischer
PROD-Kopie und live; befuellte/leere Dossiers in DE/EN vollstaendig gerendert.
PROD-Gate268 Erhaltungschecks, ACLs erhalten, HTTPS200. Keine Vertreterdaten,
Rechte oder Konfiguration geaendert.
[Ursache, Abnahme und Rueckweg](deploy/CLUBUNIO-REPRESENTATIVE-TAB-20261204.md).

## SV Sissach Vereins-KI auf allen Instanzen freigegeben (04.12.2026)

DEV/Stage/PROD verifiziert und aktiviert, Datenschutz bestaetigt; auf expliziten
Benutzerwunsch identisches PROD-Projekt und gleicher Key, je USD30 Monatsbudget.
Echte Verbindungen HTTP200 samt Bildmodell; keine kostenpflichtigen Testbilder.
PROD-Gate268 Erhaltungschecks, Wiederholung0Writes, Schema/Runtime unveraendert.
[Abnahme, Ausnahme und Rueckweg](deploy/CLUBUNIO-SVS-AI-ACTIVATION-20261203.md).

## Mitgliederdubletten auf PROD zusammengefuehrt (04.12.2026)

3909 auf4816 und4771 auf4794:13 Rechnungen, fuenf Bexio-Verknuepfungen und alle
gefundenen Abhaengigkeiten erhalten; Altzeilen entfernt. Alte Import-/Bexio-
Identitaeten bleiben am Ziel erhalten.36 Tests/618 Assertions, je15 native
Pruefungen, PROD-Gate268 Erhaltungschecks und Delta-Wiederholung0Writes gruen.
Schema188 unveraendert, HTTPS200; DEV/Stage unveraendert.
[Merge, Historie und Rueckweg](deploy/CLUBUNIO-MEMBER-MERGE-20261203.md).

## Rechnung an Mitglied selbst auf allen Instanzen (03.12.2026)

Altersunabhaengige Auswahl und Standard fuer leere Formulare auf DEV/Stage/PROD.
Je25 native Checks, PROD-Kopie/Datenerhaltung und Wiederholung0Writes erfolgreich.
Android27 signiert/validiert, kein Store-Upload; iOS-Neubuild am Mac offen.
[Release und Abnahme](deploy/CLUBUNIO-BILLING-SELF-20261203.md).

## Bestaetigte Verbandszuordnungen auf PROD (03.12.2026)

16 direkt bestaetigte Dossiers um53 Felder korrigiert/ergaenzt; erneuter
Abgleich0Writes. PROD-Gate268 Checks, separate Daten-/Deltawiederholung0Writes,
346 andere Tabellen erhalten, verschluesselte Sicherung und HTTPS200.
Zwei bestaetigte Dubletten-Merges am04.12.2026 abgeschlossen;
vier unbekannte Quellzuordnungen offen. DEV/Stage und Original-XLS unveraendert.
[Umfang, Kopieabnahme und Merge-Pendenzen](deploy/CLUBUNIO-ASSOCIATION-REVIEWED-20261203.md).

## KI-Menuebilder im Clubhaus (03.12.2026)

Manuelle Bilderstellung mit privater Vorschau, Uebernehmen/Verwerfen und
Veroeffentlichung ueber den Menue-Snapshot. Vereins-KI samt Budget/Freigabe
erforderlich; keine automatische Generierung oder Wiederholung. DEV/Stage/PROD
installiert, PROD-Gate268 Erhaltungschecks und0 Wiederholwrites.
Lokal61 Tests/373 Assertions, DE/EN3079 Keys;
je26 native Rollbackchecks ohne kostenpflichtige Provideraufrufe. Keine DDL,
Demo-Inhalte nur DEV/Stage. [Bedienung und Releasebeleg](deploy/CLUBUNIO-CLUBHOUSE-MENU-IMAGES-20261203.md).

## Vollstaendige AHV in berechtigten Dossiers (03.12.2026)

DEV/Stage/PROD: eigene und berechtigt zugeordnete Dossiers zeigen die volle AHV
im Web und in der vorhandenen App. Eltern-/Teamrechte werden frisch geprueft;
fremde Dossiers und Kontaktlisten geben keine AHV aus. Speicherung verschluesselt.
Je25 native Pruefungen, vier lokale Tests/elf Assertions, DE/EN3079 Schluessel,
PROD-Gate268 Erhaltungschecks und HTTPS200. Kein Schema-/Live-Datenimport;
Pruef-XLS und manuelle Zuordnungsfaelle unveraendert.
[Zugriff, Abnahme und Rueckweg](deploy/CLUBUNIO-MEMBER-AHV-20261203.md).

## Clubhaus Signage auf Stage und PROD (03.12.2026)

Funktion DE/EN uebernommen; Stage mit20 Demoartikeln und vier DEMO-Sponsoren,
PROD ohne Demo-Menues, Demo-Logos und Demo-Foto. Je15 native Rollbackchecks,
56 lokale Tests/345 Assertions, HTTPS200. PROD-Release-Gate mit frischer Kopie,
268 Erhaltungschecks und Wiederholung0Writes erfolgreich; keine DDL/Liveimporte.
[Release, Trennung und Rueckweg](deploy/CLUBUNIO-CLUBHOUSE-SIGNAGE-PROMOTION-20261203.md).

## Provider-Nachabnahme erfolgreich (03.12.2026)

Vier echte Providerchecks erfolgreich:42 Azure- und31 native DEV-Assertions.
Keine neue Rechnung/Versand/Zahlung, keine Runtime-Promotion. Chrome-Datenschutz
DE/EN sichtbar; interaktive DEV-Abnahme wartet auf Login/MFA.
[Nachweis und Grenzen](deploy/CLUBUNIO-PROVIDER-BROWSER-ACCEPTANCE-20261203.md).

## Ba-Absagen in der PROD-Platzplanung nachgefuehrt (03.12.2026)

Fuenf migrierte Dezemberabsagen als datierte Platzfreigaben uebernommen:
Kunstrasen01./08./15.12., Halle24./31.12. Wochenzeiten, Mannschaftstermine
und geschuetzte Altlinks erhalten, keine erneuten Benachrichtigungen.
Frische PROD-Kopie, Wiederholung0Writes,68 Tests/716 Assertions und
Release-Gate268 Erhaltungschecks erfolgreich; Liveprojektion und HTTPS200.
[Ursache, Umfang und Rueckweg](deploy/CLUBUNIO-BA-TRAINING-CANCELLATIONS-20261203.md).

## Clubhaus Signage auf DEV (03.12.2026)

Tagesangebot, Speisen/Getraenke, heutige Spiele und rotierende Sponsorenleiste
im ClubUnio-/aktivierten Vereinsdesign. DE/EN, eigener Freigabekanal und
geschuetzte Entwurfsvorschau; 20 SV-Sissach-Demoartikel vorbereitet.
56 lokale Tests, 15 native Rollbackchecks und 24 Browserlayouts erfolgreich.
Nur DEV: Vorschaugroesse an bestehende Signage angeglichen; oeffentliche
Clubhaus-Ausgabe mit 20 Demoartikeln und vier DEMO-Logos aktiv, ohne separaten
Aktivierungsschalter. Stage/PROD unveraendert.
[Bedienung, Release und Migrationsplan](deploy/CLUBUNIO-CLUBHOUSE-SIGNAGE-20261203.md).

## Aufnahme und Kontodatenschutz auf allen Instanzen (03.12.2026)

DEV186, Stage187, PROD188 Migrationen; je53 native Rollbackchecks erfolgreich.
PROD-Gate268 Datenerhaltungschecks, Kopiedelta konfliktfrei/Wiederholung0Writes;
kein Live-Import, Health und DE/EN-Datenschutzseiten200. Chrome-Endabnahme wegen
DNS-Fehler separat offen. Android26 lokal signiert/validiert; Geraeteabnahme offen. Keine automatische
Altantragsuebernahme oder Storeveroeffentlichung. [Releasebeleg](deploy/CLUBUNIO-ADMISSION-PRIVACY-RELEASE-20261203.md).

## Eindeutige Verbandsdaten auf PROD uebernommen (03.12.2026)

Nach ausdruecklicher Freigabe81 Dossiers um216 Angaben korrigiert/ergaenzt,
darunter zehn Geburtsdaten,78 PersonIDs und eine fehlende eigene E-Mail.
Bestehende E-Mails, Namen, Adressen und Nominierungen erhalten. Kopieabnahme
mit Datenwiederholung0Writes und erhaltenen Korrekturen nach Delta-Merge.
PROD-Gate257 Erhaltungschecks gruen, Schema/Runtime unveraendert, HTTPS200;
DEV/Stage unveraendert.22 Quellfaelle und gezielte Kennnummernausnahmen offen.
[Freigabe, Abnahme und Rueckweg](deploy/CLUBUNIO-ASSOCIATION-AUTHORISED-20261203.md).

## Gesamtcheck bereinigt und in CI abgesichert (03.12.2026)

Alle126 zuvor fehlgeschlagenen Tests bereinigt. Vollstaendige Suite auf Windows
und Linux:je2299 bestanden,0Fehler;1295 Opt-in-Checks weiterhin uebersprungen.
Gesamte Regression jetzt automatisch in CI, separater Plattform-/PostgreSQL-Lauf
ebenfalls gruen. DEV/Stage/PROD mit je17 nativen Rollbackchecks, PROD-Gate mit257
Erhaltungschecks bestanden; keine Datenmigration, alle Healthchecks200.
[Ursachen, Abnahme, CI und Rueckweg](deploy/CLUBUNIO-SUITE-FIXES-20261203.md).

## Mitgliederdossier nach Speichern aktuell (03.12.2026)

Nach erfolgreicher Bearbeitung werden die bestehende Seiteninstanz und geladene
Beziehungen erneuert: Stammdaten, Titel, Kontaktlinks und Status-/Typbezeichnungen
zeigen sofort den gespeicherten Stand. DEV/Stage/PROD mit je17 nativen
Rollbackchecks,71 Tests/437 Assertions und DE/EN geprueft. PROD-Gate mit257
Erhaltungspruefungen,0 Importaenderungen, Schema unveraendert; HTTPS200.
[Ursache, Abnahme und Rueckweg](deploy/CLUBUNIO-MEMBER-VIEW-REFRESH-20261203.md).

## Rechnung an Mitglied nach Geburtsdatum-Korrektur (03.12.2026)

Empfaengerauswahl beruecksichtigt jetzt das aktuelle Geburtsdatum und die Firma
im Bearbeitungsentwurf. Volljaehrige koennen sofort Mitglied selbst waehlen;
vorhandene Nominierungen bleiben explizit. DEV/Stage/PROD mit je18 nativen
Rollbackpruefungen,69 Tests/419 Assertions und DE/EN geprueft. PROD durch
Release-Gate mit257 Erhaltungschecks,0 Importaenderungen und unveraendertem
Schema ausgeliefert. [Ursache, Abnahme und Rueckweg](deploy/CLUBUNIO-MEMBER-BILLING-DRAFT-20261203.md).

## Websiteanfragen im ERPNext-CRM (03.12.2026)

Formularanfragen werden verschluesselt zwischengespeichert und automatisch als
Lead/Anfragenotiz uebernommen. Dedupe, Wiederholungen und DE/EN geprueft;
vorhandene Leadangaben/Status erhalten. Private Bridge ohne ERP-Webzugangsdaten.
[Abnahme, Sicherung und Rueckweg](deploy/CLUBUNIO-WEBSITE-CRM-20261203.md).

## Gefuehrte Aufnahme (03.12.2026)

Sportliche Zusage, endgueltige Aufnahme, Lizenznachweis und saisonbezogener
Beitragsentscheid getrennt; Webdialoge und persoenliche App/API vorbereitet.
Basis inzwischen separat auf Stage/PROD ausgeliefert. Verwaltungsabnahme auf DEV
im integrierten Browser fortgesetzt: Aufnahme, U18-Vertretungsnachweis, Lizenz,
50%-Entscheid und Warteliste geprueft. Dialog-/Performance-/Tab-Korrekturen nur DEV,
74 Regressionen und26 native Fachchecks gruen. Altdatenplan nur mit Rollback
geprueft, keine dauerhafte Uebernahme; volle Rollen-/Geraeteabnahme noch offen.
[Ablauf, Abnahme und Migrationsplan](deploy/CLUBUNIO-ADMISSIONS-20261203.md).

## ERP-Anmeldung mit ClubUnio beschriftet (03.12.2026)

Button DE/EN: «Anmelden mit ClubUnio» / «Login with ClubUnio».
Nur Anzeigename angepasst; Provider-ID, Callback, MFA und Zugangsdaten erhalten.
[Abnahme und Release](deploy/CLUBUNIO-ERPNEXT-KEYCLOAK-20261203.md#anzeigename-clubunio-03122026).

## ERPNext: Schweizer Paket produktiv (03.12.2026)

Swiss Accounting Software0.0.6 nach nativer Kopieabnahme und PROD-Gate installiert.
Manuelle CH-QR-Werkzeuge mit109 DE/EN-Texten; Zahlungsautomatisierung hart gesperrt.
36 Regressionstests, QR-PDFs DE/EN, HTTP403-Sperre und Restore von805 Tabellen
erfolgreich. Vorhandene Gesellschaft und Fachdaten erhalten; ERP-Mail/Scheduler pausiert.
[Release, Abnahme und Rueckweg](deploy/CLUBUNIO-ERPNEXT-SWISS-20261203.md).

## ERPNext mit Keycloak und persoenlichem Administrator (03.12.2026)

Nativer Keycloak-Login und `info@clubunio.com` als System-/Vertriebsadministrator
mit44 Verwaltungsrollen aktiviert. Eigener OIDC-Client, exakter HTTPS-Callback,
Plattform-MFA-ACR und gesperrtes Social-Signup. Kopie-/HTTP-Pruefungen und
PROD-Gate257 Erhaltungspruefungen erfolgreich; Sicherung mit797 Tabellen restauriert.
Firmenassistent offen, keine Website-/SMTP-Umschaltung.
[Einrichtung, Abnahme und Rueckweg](deploy/CLUBUNIO-ERPNEXT-KEYCLOAK-20261203.md).

## ERPNext-Produktivsoftware bereitgestellt (03.12.2026)

Eigener ERPNext16.62.0/Frappe16.62.1-Stack auf `erp.clubunio.com`, separate
MariaDB11.8.10 und Redis8.6.8; RunCloud-MariaDB11.4.13 unveraendert. HTTPS,
Administratorlogin, leere CRM-APIs und797 Tabellen per Restore geprueft.
PROD-Gate257 Erhaltungspruefungen, Wiederholung0Writes; ClubUnio unveraendert.
Firmenassistent bleibt offen; SMTP/Scheduler pausiert und Website nicht umgestellt.
[Release, offene Einrichtung und Rueckweg](deploy/CLUBUNIO-ERPNEXT-PRODUCTION-20261203.md).

## Alte Backend-Rechnungen als Archivansicht (03.12.2026)

PROD:6'360 migrierte Rechnungen abgeschlossener Saisons standardmaessig
ausgeblendet, ueber Archivfilter/App-Historie weiterhin erreichbar. Bexio-
Rechnungen und aktuelle Saisons bleiben sichtbar; keine Daten geloescht oder
Importflags geaendert.58 Tests/851 Assertions und native PROD-Kopie erfolgreich.
Release-Gate und Browserfilter geprueft; verlorene native Datei-ACLs restauriert,
Runtime-Bootstrap/HTTPS200 bestaetigt und Deploy-Helfer dagegen gehaertet.
[Regel, Nachweise und Rueckweg](deploy/CLUBUNIO-LEGACY-INVOICE-ARCHIVE-20261203.md).

## Hilfebibliothek für App und Web erweitert (03.12.2026)

Stage/PROD: 34 App-/60 Web-Anleitungen jeweils DE/EN: neue Modulfreigaben, Material,
Clubhaus, Trainingsänderungen, Vertretungen, Check-in und Verwaltungsabläufe.
62 Dateien gezielt ausgeliefert, je 766 native und 69 HTTPS-Prüfungen erfolgreich.
PROD-Release-Gate mit 257 Erhaltungsprüfungen grün; DEV unverändert.
[Releasebeleg und Rückweg](deploy/CLUBUNIO-HELP-LIBRARY-RELEASE-20261203.md).

## Mobile Anmeldung Stage/PROD korrigiert (02.12.2026)

404 durch Einladungsschalter und alte native Pairing-Anbindung behoben.
Bestehende Identitaeten funktionieren bei weiterhin deaktivierten neuen
Einladungen.39 Tests/224 Assertions, frische Kopien, PROD-Releasegate und
oeffentlicher HTTPS-Einstieg200/302 bis Keycloak erfolgreich. Kein App-Neubau
noetig; erneute iPhone-Anmeldung noch bestaetigen.
[Nachweise und Rueckweg](deploy/CLUBUNIO-MOBILE-LOGIN-REPAIR-20261202.md).

## SV Sissach: PROD-Startpaket umgesetzt (02.12.2026)

SMTP verschluesselt hinterlegt (Versand aus), Custom Domain mit Signage-Alias
inaktiv vorbereitet, Kiona/Alban als Vereinsadmins aktiviert.28 Mannschaften
automatisch geplant,374 Termine ergaenzt/14 vorhandene geschuetzt. SFV alle
sechs Stunden und stille Planung alle15 Minuten aktiv und erfolgreich getestet.
Aussenplaetze konfliktfrei, Hallentermine unveraendert. PROD-Kopie, Release-Gate
und verschluesselte Abschlusssicherung geprueft.
[Ergebnis, offene Schritte und Rueckweg](deploy/CLUBUNIO-SVS-PROD-STARTUP-20261202.md).

## Bexio-Historie auf PROD ergaenzt (02.12.2026)

Eigene Verbindung zur Firma Sportverein Sissach bestaetigt.2'937 historische
Rechnungen mit Originalpositionen und Zahlungssaldo ergaenzt,424 Faelle zur
Pruefung markiert. PROD-Kopie, Wiederholung, Release-Gate und echter Browser
geprueft; keine Bexio-Schreibaktionen oder automatische Folgeimporte.
[Ergebnis, Grenzen und Rueckweg](deploy/CLUBUNIO-BEXIO-HISTORY-PROD-20261202.md).

## PROD-Supportzugriff korrigiert (02.12.2026)

Fehlende Middleware-Einbindung nachgezogen: Der Wechsel von der Plattform
in den SV-Sissach-Supportmodus und zur Bexio-Verbindung funktioniert jetzt.
Frische PROD-Kopie, Release-Gate und echter Browser geprueft; keine Rollen-
oder Fachdatenaenderung durch diese Korrektur. Bexio-OAuth inzwischen abgeschlossen.
[Nachweis und Rueckweg](deploy/CLUBUNIO-OWNER-PROD-WIRING-20261202.md).

## Meta-App fuer Social Media vorbereitet (02.12.2026)

Facebook Pages API sowie Lese-, Publishing- und Insights-Capabilities bei Meta
vorbereitet. Haupt- und Custom-Domain-Callbacks einzeln als gueltig bestaetigt.
Echter OAuth-/Kontotest und Backendfreigabe bleiben offen; keine Publikation.
[Stand und Migrationsplan](deploy/CLUBUNIO-META-SOCIAL-SETUP-20261202.md).

## Freigabezentrale mit fachlichem Kontext (02.12.2026)

Listen/Vorschau zeigen Person, Mannschaft, Saison, Betrag, belegten Ersteller
und Termine passend zur Queue. Fehlende Historie/Positionen klar gekennzeichnet,
Rechte und Entscheidungen unveraendert. DEV/Stage/PROD ausgeliefert,22 Tests/
241 Assertions, native DE/EN-Pruefung und PROD-Desktop/Mobile-Abnahme gruen.
[Anzeige, Datengrenzen und Rueckweg](deploy/CLUBUNIO-APPROVAL-CONTEXT-20261202.md).

## Verbandsdaten ergaenzt und SFV-Dossier angebunden (02.12.2026)

PROD489 Dossiers um1301 fehlende Werte ergaenzt:488 PersonIDs,159 Passnummern,
121 J&S-Nummern,216 verschluesselte AHV und weitere fehlende Angaben.
Keine Bestandswerte oder Adressen ersetzt. DEV/Stage nur Schema/Code und
synthetische QA;0 weitere automatische Schreibkandidaten.102 Verbandsfaelle
zur manuellen Pruefung,42 bisherige Vertreter-Pendenzen unveraendert.
SFV-Clubdaten/Fotoproxy implementiert;7 SFV-Einstellungen aus PHPMaker-PROD
verschluesselt uebernommen. Bestehende SFV-API200, neue Clubrouten404;
SFV-Staging lehnt bestehende Zugangsdaten mit401 ab. Providerfreigabe offen. [Details, Sicherungen und Rueckweg](deploy/CLUBUNIO-ASSOCIATION-SYNC-20261202.md).

## Zwei bestaetigte Organisationen zugeordnet (02.12.2026)

PROD: Firma ClubUnio-ID4452 und Verband Mitgliedsnummer918 (ClubUnio-ID3333)
als Organisation erfasst und Rechnung an Mitglied gesetzt. Urspruengliche
Namen/Kontakte erhalten,42 Mitglieder-Migrationsfaelle verbleiben.
[Identitaetspruefung, Sicherung und Rueckweg](deploy/CLUBUNIO-CONFIRMED-ORGANISATIONS-20261202.md).

## Restfaelle geprueft und weitere Zuordnungen erledigt (02.12.2026)

PROD3 weitere Mitglieder ueber vollstaendigen Elternkontakt trotz unvollstaendiger
zweiter Elternangabe zugeordnet; Originale erhalten. Verbleibenden Anmeldungs-
Migrationsfall ebenfalls erledigt. Jetzt44 Mitgliederfaelle und0 Anmeldungs-
Reviews:32 ohne Geburtsdatum,12 Minderjaehrige ohne nutzbaren Elternkontakt.
129 Tests/791 Assertions und je48 native Rollbackchecks; DEV/Stage/PROD
gesichert nachgezogen. [Analyse, Details und Rueckweg](deploy/CLUBUNIO-REMAINING-REVIEWS-20261202.md).

## Original-Lookups der Anmeldungen wiederhergestellt (02.12.2026)

PROD95 und Stage-Refresh81 migrierte Anmeldungen ueber belegte Originalkataloge
korrigiert; Land, Nationalitaet und Geschlecht wieder vorbelegt. Bereits gueltige
DEV-/Stage-Werte erhalten. Verschluesselte Sicherung und Restoreprobe,49 Tests/
340 Assertions und PROD-Browserpruefung gruen. Separater Import-Release noch pendent.
[Ursache, Datenreparatur und Migrationsnachlauf](deploy/CLUBUNIO-REGISTRATION-LOOKUP-RECOVERY-20261202.md).

## Mitgliederanmeldungen bearbeitbar, Lookups korrigiert (02.12.2026)

Beschrifteter Bearbeiten-Knopf und vollstaendige durchsuchbare Laenderauswahl
auf DEV/Stage/PROD. Unbekannte Alt-IDs erfordern eine bewusste neue Auswahl,
keine Angaben automatisch ersetzt.41 Formtests/330 Assertions und je19 native
Rollbackchecks gruen; Stage/PROD im Browser geprueft, DEV-Browser DNS-blockiert.
[Befund, verbleibende Nacharbeit und Migration](deploy/CLUBUNIO-REGISTRATION-FORM-20261202.md).

## Sponsorstatus oder Mitgliederart ebenfalls Eigenempfaenger (02.12.2026)

DEV/Stage/PROD je39 weitere offene Sponsorfaelle auf Rechnung an Mitglied
gesetzt. PROD86→47 offene Mitgliederfaelle;1 Anmeldung separat unveraendert.
Status- und Artkatalog sauber getrennt, Verstorben nicht als Sponsor erkannt.
121 Tests/705 Assertions, je44 native Rollbackchecks und frische Restorepruefung.
[Regel, Zaehler und Rueckweg](deploy/CLUBUNIO-SPONSOR-REVIEW-RULES-20261202.md).

## Lieferanten und Eltern-Fallback nachgezogen (02.12.2026)

Status oder Mitgliederart Lieferant wie Firma behandeln; bisherige Mutter-/
Vaterdaten fuer Mitglieder und Anmeldungen nutzen: alte Rechnungsauswahl,
sonst Vater, dann Mutter. DEV/Stage/PROD gesichert und nachgezogen. PROD3 weitere
Lieferanten,8 Mitgliederfaelle und21 Anmeldungen zugeordnet;86 Mitgliederfaelle
und1 Anmeldung verbleiben. Keine manuelle Wahl ueberschrieben, keine Logins.
[Regeln, Tests, Zaehler und Rueckweg](deploy/CLUBUNIO-PARENT-RECIPIENT-RULES-20261202.md).

## Offene Bestandsfaelle nach freigegebenen Regeln reduziert (02.12.2026)

Firmen und belegbar Volljaehrige in offenen Mitgliederfaellen gezielt auf
Rechnung an Mitglied gesetzt; Inaktive aus der offenen Nacharbeit genommen.
PROD1036→97 offene Mitgliederfaelle;22 Anmeldungen separat unveraendert.
Keine Daten ergaenzt oder manuellen Zuordnungen ueberschrieben. DEV/Stage/PROD
gesichert, angewandt und geprueft;117 Tests/684 Assertions, je25 native Checks.
[Regeln, Bestandszahlen, Sicherungen und Rueckweg](deploy/CLUBUNIO-BILLING-REVIEW-RULES-20261202.md).

## Migrationsfaelle zur manuellen Bearbeitung (02.12.2026)

Arbeitsliste fuer Mitglieder und Anmeldungen auf DEV/Stage/PROD bereitgestellt:
Pruefgruende, Suche, Bearbeitungsstand und direkte bestehende Bearbeitungswege.
Manuelle Korrekturen erhalten, kein erneuter Backfill.115 Tests/665 Assertions
und je16 native Rollbackchecks gruen. Bestehende Browserabnahme vom Benutzer
bestaetigt; neue Liste technisch geprueft.
[Bedienung, Berechtigungen, Sicherungen und Grenzen](deploy/CLUBUNIO-MIGRATION-REVIEW-LIST-20261202.md).

## Dossierreiter ohne horizontalen Scrollbalken (02.12.2026)

Auf DEV/Stage/PROD mehrzeilig dargestellt, native Profilfoto-Aktionen erhalten.
Neun Tests/207 Assertions, DE/EN und angemeldete Browser-/HTTPS-Pruefung gruen.
Keine Datenmigration oder Rechte-/Konfigurationsaenderung.
[Auslieferung und Rueckweg](deploy/CLUBUNIO-DOSSIER-TABS-20261202.md).

## SSO mit einer Stunde Inaktivitaet (02.12.2026)

DEV, Stage und PROD verwenden denselben Keycloak-SSO-Flow. Aktive Interaktion
verlaengert die Web-Sitzung; eine Stunde Inaktivitaet beendet sie. Die separate
bisherige Keycloak-Gesamtgrenze bleibt zehn Stunden. Sieben echte Provider-
Clientwechsel und je 34 native Rollbackchecks bestanden; persoenlicher
Browser-/Heartbeat-Langzeittest noch offen. Keine DDL oder geteilten App-Tokens.
[Konfiguration, Abnahme und Rueckweg](deploy/CLUBUNIO-WEB-SSO-20261201.md).

## Stage-/PROD-Nachzug und Mitgliederanmeldungen (02.12.2026)

DEV-Abschluss geprueft; Stage17 und PROD21 Migrationen sowie die offenen
Backendpakete installiert und nativ geprueft. Mitglieder/Anmeldungen auf
gesetzliche Vertretung vorbereitet, eindeutige Faelle migriert; fachliche
Reviewfaelle bleiben offen. Formulare DE/EN angepasst, keine neuen Loginrechte.
[Bestandszahlen, Pruefungen, Sicherungen und verbleibende Abnahmen](deploy/CLUBUNIO-PENDING-PROMOTION-20261202.md).
Fruehere DEV-only-/PROD-unveraendert-Abschnitte sind historische Staende.

## App-Trainingswiederherstellung auf DEV (02.12.2026)

Einzeltermin-Restore mit Revision, Update-/Restore-Rechten und Platzkonflikt-
pruefung auf DEV aktiv; Pushwarnung nutzt aktuelle Anbindung. 41 native
Controllerchecks plus 24 Regressionchecks mit Rollback, 77 PHP- und 41 Fluttertests
gruen. Android-SVS-Testkandidat2.0.0+3 lokal; Geraete-/Browserabnahme pendent.
Stage/PROD unveraendert. [Vertrag, Migration und Rueckweg](deploy/CLUBUNIO-MOBILE-TRAINING-RESTORE.md).

## Einheitliche Materialverwaltung (01.12.2026)

Bestand, persoenliche und Mannschaftsuebergaben, Dresssaetze/Aufdrucke,
Quittungen, Ruecknahme, Inventur und Saisonabschluss auf DEV und Stage vereint.
Je 101 native Pruefungen mit echtem PDF und vollstaendigem Testdaten-Rollback;
PROD unveraendert. Android-Testbuild lokal, physische App-/iOS-Abnahme offen.
[Fachumfang, Migration, Sicherungen und Abnahmegrenzen](deploy/CLUBUNIO-MATERIAL-INVENTORY.md).

## DEV-Browserabnahme: Materialdialog korrigiert, Gesamtpruefung offen (01.12.2026)

Angemeldetes Dashboard und Material-Erfassungsdialog geprueft. Verschachtelte
Formulare im Auswahlwertdialog behoben, Zuruecksetzen klar benannt und DE/EN-
Leertext korrigiert; vier Dateien auf DEV, Konfiguration unveraendert.
Drei gezielte Tests/64 Assertions und native DE/EN-Renders gruen. Wiederholte
Chrome-Steuerungszeitlimits verhindern die vollstaendige Clubhaus-/Beitrags-/
Owner-Abnahme; keine Gesamtfreigabe. Stage/PROD unveraendert.
[Pruefumfang, Belege und Rueckweg](deploy/CLUBUNIO-DEV-BROWSER-ACCEPTANCE-20261201.md).


## Trainingsabsage und Platzfreigabe (01.12.2026)

Auf DEV: verknuepfte Mannschaftstrainings geben bei Absage/Entfernung genau ihre
datierte Platz-/Teilflaechenbelegung frei. Wiederherstellung prueft Herkunft,
Revisionen, Sperren und neue Belegungen. Wochenplan bleibt erhalten;
Web/App/Signage verwenden die bestehenden datierten Ausnahmen. 71 native
Kandidatenchecks und 24 Checks der installierten Klassen bestanden, Testdaten
zurueckgerollt. Keine neue DDL, kein Backfill; Stage/PROD unveraendert.
[Fachvertrag und Migrationsweg](deploy/CLUBUNIO-TEAM-TRAINING-CANCELLATIONS.md).

Performance-Folgepaket auf DEV: frische Rechteabfragen und Vorlagenlesen
gebuendelt, ohne neuen Rechtecache oder weniger Verlauf/Nachrichten. Native
Keycloak-Trainerabsage 13,506 auf 5,542 Sekunden, 253 auf 108 SQL-Abfragen
(synthetischer Rollbackvergleich, kein HTTP-/Geraetebenchmark). 88 native
Kandidatenchecks, 24 Runtimechecks und 234 lokale Tests/3104 Assertions gruen
(neun native Tests ausgelassen); dazu 24 bestehende Nachrichtenfaelle.
Konfiguration unveraendert, keine DDL; Stage/PROD unveraendert.

Web-/App-Teilabnahme: 23 native Controllerchecks plus 88 PHP- und84 Fluttertests
erfolgreich. Eigene DEV-Pushprobe vom Benutzer bestaetigt; fehlende App-Navigation
nach Push im Quellcode korrigiert,58 gezielte Fluttertests gruen. Neuer nativer
Build, vollstaendige Web-/App-Abnahme und direkte App-Wiederherstellung offen.
[Ergebnisse und offene Punkte](deploy/CLUBUNIO-TRAINING-ACCEPTANCE-20261201.md).

## DEV-Pendenzen: technischer Abschluss (01.12.2026)

Beitragsentscheidungen mit gesicherter Journalmigration auf DEV installiert;
Remote-Bexioaenderungen weiter gesperrt. Echter Clubhaus-/Teamautomatik-
Mehrprozesstest in leerer QA-Datenbank erfolgreich. Unlesbares Ereignisverzeichnis
und Material-504 behoben: 423 Teams in fuenf Abfragen, DE/EN-Render unter drei
Sekunden. Owner-/Import-/Monitoringchecks erneut gruen, Android-Testkandidaten
gebaut. Beide DEV-MFA-Clientflows umgestellt und Passwort-/OTP-/Signaturtests
bestanden. Rollenbezogene App-Policy auf DEV aktiv; Plattform-OTP-/ACR-Abnahme
und 29 native Checks erfolgreich. Fachliche Datenkorrekturen und weitere
Provider-/Browser-/Geraete-Endabnahmen bleiben getrennt; Stage/PROD unveraendert.
[Abschluss, Belege und verbleibende Grenzen](deploy/CLUBUNIO-DEV-CLOSURE-20261201.md).

Rollen-MFA-Folgepaket abgeschlossen: neun Auth-Dateien auf DEV aktiv,
verpflichtenden Plattform-OTP-Flow/ACR geprueft; 29 native Rollbackchecks und
55 Regressionstests gruen. Erster Rueckweg praktisch getestet.
[Paketstand und konkreter Abschluss](deploy/CLUBUNIO-ROLE-MFA-APP-DEV-20261201.md).

## Designprüfung der Vereinsmodule (01.12.2026)

Neue Arbeitsmodule sowie Clubhaus und Anfragen auf DEV mit dem Vereinsdesign
verglichen. Mobile Konfliktkarten auf eine lesbare Spalte korrigiert; zwei
Runtime-Dateien, keine Migration. Browsernachweis bei 390 Pixeln, Übersetzungen
und Blade-Kompilierung erfolgreich. Grenzen der erweiterten Sichtprüfung dokumentiert.
[Prüfumfang und Rückweg](deploy/CLUBUNIO-MODULE-DESIGN-REVIEW-20261201.md).

## Keycloak-Einladungen sieben Tage (01.12.2026)

Admin-Aktionslinks im Realm clubunio auf sieben Tage gesetzt; angeforderten
Aktivierungslink erneut versendet. DEV-Gateway auf 604800 Sekunden angepasst,
vier Tests bestanden; keine Datenmigration.
[Selbst erneut senden, Prüfung und Rückweg](deploy/CLUBUNIO-KEYCLOAK.md).

## Beitragsentscheidungen im Einzel- und Saisonlauf (01.12.2026)

Lokaler Folgeausbau: gemeinsamer Entscheidungsdialog mit Mannschaftsauswahl,
Rabatten, bestehendem/neuem Betrag, Differenz und Bearbeitbarkeitsgrund.
Explizites Behalten oder kontrolliertes Anpassen statt stiller Neuberechnung.
Bexio-Aenderungen nur ueber abgesicherte Sandbox-Intents mit Ergebnisabgleich;
Feature standardmaessig aus. Noch keine Auslieferung oder Bestandsaenderung.
[Fachvertrag, Migration und Abnahme](deploy/CLUBUNIO-CONTRIBUTION-DECISIONS.md).

## Plattformausbau ohne Zahlungsautomatisierung (01.12.2026)

Zusammenhaengende React-Plattform, echtes Linux-/FPM-/DB-/Queue-Monitoring mit
unabhaengigen VPS-HTTPS-Proben und Alarm-Inbox auf DEV aktiv. Relationale Importe
fuer Mannschaftszuordnungen und Vertretungen mit aufgeloesten externen IDs.
Gefuehrte Domain-/Provider-Einrichtung samt DNS/TLS/Instanznachweisen.
SVS-DNS/TLS/Routing geprueft; Microsoft365-DNS manuell gefuehrt, SMTP-/OpenAI-
Zugaenge noch einzurichten. Zahlungsautomatisierung ausgeschlossen.
CI: 130 Tests/1068 Assertions, 83 native Pruefungen mit Datenrollback.
[Umfang, Abnahmegrenzen und Rueckweg](deploy/CLUBUNIO-PLATFORM-COMPLETION.md).

## Plattform-Redesign (01.12.2026)

Owner-Bereich auf DEV im bestehenden ClubUnio-Design neu strukturiert:
eine Seitenleiste, Vereinskarten, getrennte Vereinsbereiche und kompakte Dialoge.
Einrichtung, Migration, Abrechnung und SMTP mit klaren Zusammenfassungen und
aufklappbaren Details. DE/EN und angemeldete Chrome-Abnahme Desktop/Mobil.
Keine neue Datenmigration; Stage/PROD unveraendert.
[Bedienung, Abnahme und Rueckweg](deploy/CLUBUNIO-PLATFORM-REDESIGN.md).

## Clubhaus-Erweiterung (01.12.2026)

Strukturierte Speisekarten aus PDF/DOCX/Bild, manuelle KI-Pruefung und Publikation,
Anfragen/Reservationen mit Ressourcen/Kapazitaeten sowie dauerhafte
Benachrichtigungsintents auf DEV und danach Stage ausgerollt. App-Quellen erweitert;
nativer Neubau und reale Provider-/Geraeteabnahme noch erforderlich. PROD unveraendert.
[Fachvertrag, Konfigurationsvoraussetzungen und Abnahme](deploy/CLUBUNIO-CLUBHOUSE-EXTENSIONS.md).

## Owner-Cockpit und Plattformausbau (01.12.2026)

Owner-Dashboard im React-/ClubUnio-Design, Betriebsnachweise/Kosten, Vereinscockpit,
fortsetzbare Einrichtung mit XLSX-/CSV-Migration und optionaler KI-Spaltenzuordnung,
versionierte Subscription-Vertraege/Rechnungsvorschauen und verschluesseltes
Vereins-SMTP auf DEV aktiviert. Owner-Support je Verein ohne festen Timer,
mit persoenlichem Audit und separater lesender Benutzerdiagnose.
Fuenf gezielte Migrationen, verschluesselte Wiederherstellungsprobe und86 native
Runtime-/Renderpruefungen erfolgreich. Stage/PROD unveraendert; keine automatische
Fakturierung, echte Zahlung oder SaaS-Betriebsumstellung.
[DEV-Release und Rueckweg](deploy/CLUBUNIO-OWNER-DEV-20261201.md).
[Umfang, Abnahme und Migrationsplan](deploy/CLUBUNIO-OWNER-COCKPIT.md).

## Mobile Supportdiagnose und Updatehinweis (30.11.2026)

Supporttickets im aktuellen App-Design, optionaler Diagnoseanhang (standardmaessig
aktiv) und vorbereiteter Updatebanner. Backend auf DEV, Stage und PROD bereit.
Neuer App-Build und echte Releaseeintraege fuer den Banner erforderlich.
[Umsetzung und Abnahme](deploy/CLUBUNIO-SUPPORT-DIAGNOSTICS-UPDATES.md).

## Vorstand-Kennzeichnung (30.11.2026)

Vereinsfunktionen auf DEV, Stage (beide SVS-Mandanten) und PROD als Vorstand
klassifiziert: je 31 von 40 Funktionen aus vorhandenen PHPMaker-Sicherungen.
Unter Stammdaten pflegbar, filterbar und in der bestehenden API verfuegbar.
Rechte und Mitgliederzuordnungen unveraendert.
[Migration und Abnahme](deploy/CLUBUNIO-CLUB-FUNCTION-BOARD.md).

## DEV-Datenbanklatenz (30.11.2026)

DEV bleibt auf dem Pi. Gepruefte FPM-Verbindungswiederverwendung mit komplettem
Sessionreset und weniger Setup-Rundlaeufen aktiviert; Rechte und Stage/PROD
unveraendert. [Messung und Rueckweg](deploy/CLUBUNIO-DEV-DATABASE-PERFORMANCE.md).

## Gesetzliche Vertretung als Rechnungsempfaenger (30.11.2026)

Gemeinsame Auswahl fuer Wizard, Mitgliedermaske, Anmeldung und Annahme auf DEV
fuer SV Sissach aktiviert; expliziter Kontakt statt fester Mutter-/Vater-Auswahl.
Gesicherte Bestandsmigration: 1369 eindeutige Zuordnungen uebernommen,
1071 urspruengliche Prueffaelle unveraenderlich protokolliert. DEV-Folgekorrektur:
32 gepruefte Firmen auf Eigenempfaenger umgestellt; Verstorben beendet zentral
die Mitgliedschaft. Noch 219 offene aktuelle Prueffaelle, ohne erratene Status
oder Personendaten. Frische Vorschau ohne weitere Aenderungen. Stage/PROD
unveraendert; deren spaeterer Migrationsablauf ist dokumentiert.
[Fachvertrag und Abnahme](deploy/CLUBUNIO-REPRESENTATIVE-BILLING.md).

## Vereinsausbau auf DEV (30.11.2026)

Vertretungen/Anmeldung, rollenbezogene MFA, Spesenfilter, Vereinschats,
Veranstaltungsregeln, Mannschaftsbeitraege, Mannschaftsmaterial ohne Lager und
automatische Teamplanung. Grundpaket mit sechs additiven Migrationen und 159
Laufzeitdateien auf DEV, Rechnungsempfaenger-DDL anschliessend ergaenzt;
bestehende Mannschaften bleiben ohne Automatik-Opt-in. Vertretungen
sind inzwischen im Rechnungsempfaenger-Folgepaket aktiviert; die neue MFA-Policy
bleibt bis zu ihrer separaten Abnahme deaktiviert.
Keine Stage-/PROD-Aenderung, App-Neubau und Geraeteabnahme noch erforderlich.
[Pakete, Abnahme und Migrationsgrenzen](deploy/CLUBUNIO-CLUB-REQUIREMENTS-20261130.md).

## Bexio: Mitgliederkontakte und Rechnungshistorie (28.11.2026)

Kontaktmutationen mit Warteschlange, schreibgeschuetzte Rechnungsspiegel und
App-Archiv umgesetzt. DEV seit 29.11. mit Sandbox aktiv. Code und Migrationen
seit 30.11. auch auf Stage/PROD; externe Bexio-Aufrufe bleiben dort bis zur
eigenen Verbindungseinrichtung gesperrt. Native App-Neubau/Geraeteabnahme und
die Pruefung bestehender Sandbox-Zuordnungskonflikte bleiben getrennt.
[Stand, Migration und Rueckweg](deploy/CLUBUNIO-BEXIO-MEMBER-INVOICES.md).

## Gemeinsamer Releaseabgleich (26.11.2026)

React-/Dashboard-/Assistentenstand auf DEV, Stage und PROD nachgefuehrt.
Private Konfiguration, Daten und gehaertete Instanzvarianten bleiben getrennt.
[Abnahme und Rueckweg](deploy/CLUBUNIO-ALIGNMENT-20261126.md).

## Sicherheitsrelease Stage/PROD und VPS (25.11.2026)

MFA, zentraler Sitzungswiderruf, Malwareprüfung und getrennte Runtime-/DB-Rechte sind aktiv und geprüft. Verschlüsselte Sicherungen wurden wiederhergestellt und extern manuell kopiert. Automatisches Hetzner-Backup und geplante VPS-Wartung bleiben offen; keine pauschale Go-live-Freigabe. DEV-App unverändert.
[Abnahme, Migration, Rückweg und offene Punkte](deploy/CLUBUNIO-SECURITY-RELEASE-20261125.md).


## Keycloak: freigegebener Stand auf Stage/PROD (25.11.2026)

CSS-v10/JS-v8 aus DEV übernommen: Ecken bleiben während der Eingabe sichtbar
und verschwinden erst nach Kontakt beim Absenden. Zehn DE/EN-Anmeldeseiten,
elf Serverhashes und Browseransichten geprüft. Keine Datenmigration.
[Abnahme, Sicherung und Rückweg](deploy/CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Glasecken während der Eingabe sichtbar (25.11.2026)

Öffnung von der Mitte nach außen; Ecken bleiben bis zum Absenden sichtbar.
Nur beim Absenden Kontakt und Ausblendung. CSS-v10/JS-v8 auf DEV geprüft,
keine Datenmigration; Stage/PROD unverändert.
[Prüfung und Rückweg](deploy/CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Keycloak-Vorlagenabgleich korrigiert (25.11.2026)

Login/OTP mit passender Eckengeometrie, Annäherung von außen und Ausblendung
nach Kontakt. Karte exakt mittig; mobile Sprachauswahl ohne Überlagerung.
DEV CSS-v9/JS-v8 geprüft, Stage/PROD unverändert.
[Prüfung und Rückweg](deploy/CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).


## Keycloak: Stage und PROD aktualisiert (25.11.2026)

Geprüftes Glasdesign CSS-v7/JS-v6 in den stabilen Themes aktiv. Ecken blenden
nach Kontakt aus; OTP-Automatik und Prüfstatus bleiben erhalten. Zehn DE/EN-
Login-/Assetprüfungen sowie Stage-/PROD-Browseransichten bestanden.
[Promotion, Sicherung und Rückweg](deploy/CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Glasecken abschließen (25.11.2026)

Login-/OTP-Ecken verschwinden nach dem Zusammentreffen. Prüfstatus bleibt
bis zur Antwort sichtbar. CSS-v7 auf DEV geprüft und aktiviert.
[Details und Rückweg](deploy/CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## Clubhaus (24.11.2026)

Öffnungszeiten einzeln/Serie, Ausnahmen, Menükarten Text/PDF und getrennte
Freigabe mit zusätzlichen Pflegerechten in Backend/App im neuen Vereinsdesign.
25.11.: Auf Stage/PROD gezielt übernommen, vorhandene Sicherheitsregeln und
Benutzerzuordnungen erhalten; Website-Ausgabe weiterhin aus.
[Umfang, Website-Feed und Abnahme](deploy/CLUBUNIO-CLUBHOUSE.md).

## DEV: SFV automatisch nachführen, Garderoben erhalten (24.11.2026)

Neue eindeutig zugeordnete SFV-Heimspiele und Verschiebungen werden beim
Backend-Abgleich automatisch in Wettkämpfe, Plantafel und Mannschaftskalender
übernommen. Bestehende Wettkampf-ID, Heim-/Gastgarderoben und lokale Zusatzdaten
bleiben erhalten. Release `20261124-clubunio-daily-v2`, keine Migration.
[Verhalten, Fachprüfungen und Rückweg](deploy/CLUBUNIO-DAILY-WORKFLOWS.md).

## DEV: Keycloak-Glasdesign (24.11.2026)

Login v6 auf DEV: vollständige OTP-Codes werden automatisch bestätigt.
Login-/OTP-Animation und Prüfstatus bleiben bis zur Antwort/Weiterleitung aktiv. Paste und erfolgreiche Anmeldung vom Betreiber
bestätigt; generische OTP-Tools mit/ohne Input-Ereignis synthetisch geprüft.
DE/EN und Mobil geprüft. Social-Registrierungen und SSO-Umstellung bleiben offen.
[Betrieb, Rückweg und offene Schritte](deploy/CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: einfache Alltagsabläufe (24.11.2026)

SFV-Abgleich mit eindeutiger Kalender-/Platzübernahme, Tagescockpit, Aufgabenboard,
Team-/Busalternativen, gruppierte Meldungen und Spesenentwurf mit privatem Beleg
auf DEV aktiviert. 69 lokale Tests / 874 Assertions und 39 isolierte DEV-Prüfungen.
Chrome Desktop/Mobil, DE/EN und getrennte Mandantendesigns geprüft; Browser-Belegupload
und physische Kamera als offene Prüfgrenze dokumentiert. Keine Schemaänderung.
[Verhalten, Abnahme und Rückweg](deploy/CLUBUNIO-DAILY-WORKFLOWS.md).

## DEV: sechs Alltagspakete (24.11.2026)

Benachrichtigungen mit Chaterwähnungen, berechtigte Objektsuche, freie
Planungsalternativen, geführte Erfassung, Teamaufgaben sowie Bedienungs- und
Ladeverbesserungen implementiert. Release `20261124-clubunio-work-hub-v3`;
vier additive Tabellen, Owner-Migration nach verschlüsselter DEV-Sicherung.
DE/EN, beide Designs, Fach- und isolierte Chrome-Tests erfolgreich;
Chrome/Desktop und responsive Handyansicht abgenommen; Konfliktbutton korrigiert.
[Umfang, Tests und Rückweg](deploy/CLUBUNIO-WORK-HUB.md).

## DEV: Desktop- und Mobilabnahme abgeschlossen (24.11.2026)

Persönliche Arbeitsabläufe in Chrome und responsiver Handyansicht geprüft.
Menüzuordnung, Spesen-Schnellaktion, Favoritenauswahl und mobile Vorschau
korrigiert; aktiv ist `20261124-clubunio-personal-workflows-v4`.
[Abnahme und Prüfgrenzen](deploy/CLUBUNIO-PERSONAL-WORKFLOWS.md).

## DEV: persönlicher Arbeitsbereich und Freigaben (24.11.2026)

„Mein Verein“, Freigabezentrale, Mitglieder-Zeitleiste, Planungskonflikte,
mobile Schnellaktionen sowie persönliche Favoriten/Ansichten auf DEV aktiv.
Bestehende Fachservices und Rechte; verschlüsselte Ablage je Benutzer und
Verein, DE/EN und vorhandenes Mandantendesign. Keine Migration.
[Bedienung und Abnahme](deploy/CLUBUNIO-PERSONAL-WORKFLOWS.md).

## DEV: sechs Modulpakete im Vereinsdesign (24.11.2026)

Training/Saison, Mitgliederdossiers, Rechnungen/Spesen, Kampagnen/Social Media,
Chat/Arbeitskorb und Synchronisation verwenden modulspezifische Arbeitsansichten.
Der bestehende React-Parameter steuert alle Ansichten; Mandantenfarben und
klassische Darstellung bleiben zentral. DEV: `20261124-clubunio-module-workspaces-v1`.
[Umfang und Abnahme](deploy/CLUBUNIO-MODULE-WORKSPACES.md).

## Einheitliches Backend mit Vereinsdesign – 24.11.2026

Gemeinsame Tabellen, Formulare, Dialoge, Tabs und Arbeitsbereiche auf DEV;
Dashboard, Navigation und Planung verwenden Farben und Logo des ausgewählten
Vereins. Dark Mode und kontrastabhängige Schriftfarben, zentraler React-Rückweg.
[Designquelle, Umfang und Abnahme](deploy/CLUBUNIO-BACKEND-THEME.md).

## Zentraler React-Parameter und Menü – 24.11.2026

Ein Vereinsparameter **React Ja/Nein** steuert Dashboard, Menü, Team- und
Anlagenplanung. Einzelne Designschalter entfallen. Neues CI-Menü mit
React-Suchpalette, Ctrl/⌘+K und mobiler Bedienung auf DEV ausgeliefert.
[Bedienung und Abnahme](deploy/CLUBUNIO-REACT-UI.md).

## Teamplanung auf DEV – 24.11.2026

Neue CI-Oberfläche für Terminliste und Teamkalender, mobile Agenda und
jederzeit umschaltbare bisherige Ansicht. DE/EN, gezielte Tests und
Browserabnahme erfolgreich. [Stand und Rückweg](deploy/CLUBUNIO-TEAM-PLANNING-UI.md).

## Interaktive DEV-Anlagenplanung – 24.11.2026

Neue Tages-/Wochen-/Monatsplanung in ClubUnio-Farben mit Anlagen-, Status-
und Konfliktfiltern, Zeitauswahl, Verschiebevorschlägen und mobiler Liste.
Bisherige Ansicht bleibt umschaltbar. Bestehende Rechte und Bestätigungen,
keine Migration oder Stage-/PROD-Änderung.
[Bedienung, Abnahme und Rückweg](deploy/CLUBUNIO-FACILITY-UI.md).

## DEV-Dashboard: Begrüssung und Animationen – 24.11.2026

Doppelte Begrüssung entfernt; V42-inspirierte Titel-, Karten-, Kennzahl- und
Diagrammanimationen ergänzt. Eigener DE/EN-Animationsschalter berücksichtigt
die beim ersten Aufruf geltende Bewegungseinstellung. DEV und Browserprüfung
erfolgreich; klassischer Rückweg bleibt erhalten.
[Abnahme und Migrationsstand](deploy/CLUBUNIO-DASHBOARD-DESIGN.md).

## DEV-Dashboard: CI und V42-Grafiken – 23.11.2026

ClubUnio-Blau/Hellblau und neue React-Balken-/Donutdiagramme auf DEV aktiv.
Echte Daten und bestehende Rechte, Datentabellen als Fallback; klassisches
Design jederzeit auswählbar. 16 Tests/66 Assertions und 9 Diagrammszenarien
erfolgreich. [Stand und Rückweg](deploy/CLUBUNIO-DASHBOARD-DESIGN.md).

## Umschaltbares DEV-Dashboard – 23.11.2026

Glasdesign mit jederzeit erreichbarem bisherigen Design auf DEV aktiviert.
React-Begrüssung, bestehende Filament-Kennzahlen und Rechte, DE/EN; keine
Migration. Stage/PROD unverändert. 13 Tests/53 Assertions sowie beide Designs
serverseitig geprüft; visuelle Browserabnahme offen.
[Umfang, Abnahme und Rückweg](deploy/CLUBUNIO-DASHBOARD-DESIGN.md).

Vereins-KI: [Mandantenbezogene OpenAI-Zugaenge, Wissensspeicher und Migrationsplan](deploy/CLUBUNIO-TENANT-AI.md).

Identitätsdienst: [Keycloak-Betrieb, Realms und Login-Theme](deploy/CLUBUNIO-KEYCLOAK.md).

Installation und Releases: [Statische Livewire-Dateien veroeffentlichen und pruefen](deploy/CLUBUNIO-INSTALL-ASSETS.md).

Kommunikationsmodul fuer die Flutter-App: [API und Entwicklungsstand](deploy/CLUBUNIO-COMMUNICATION-API.md),
[KI-/Azure-Betrieb](deploy/CLUBUNIO-COMMUNICATION-AI.md). Noch deaktiviert; kein Serverrelease.

Zentrale [Plattformverwaltung fuer Vereine, Domains, Design und Benutzerzuordnungen](deploy/CLUBUNIO-PLATFORM-ADMINISTRATION.md)
unter `/platform`, eigene Anmeldung `/platform/login`. Nur separat freigeschaltete
Plattformadmins, keine automatische Fachdatenberechtigung oder SaaS-Abrechnung.
Mandantenbezogener [Dokumentenspeicher und Logo-Upload](deploy/CLUBUNIO-TENANT-STORAGE.md)
mit Azure Blob, Amazon S3, Google Workspace, Microsoft 365 und privatem ClubUnio-Speicher.

Persoenlich freigeschalteter [Nur-Lesen-Supportmodus](deploy/CLUBUNIO-IMPERSONATION.md)
unter `/support/impersonation`, ohne automatische Freischaltung bestehender Konten.

Eigene [API-Plattform mit Admin-Tokens und geschuetzter Swagger-Doku](deploy/CLUBUNIO-API.md).
API-Basis `/api/v1`, Adminverwaltung `/api-integrations`, Dokumentation `/api-docs`.
Lesender Webseite-Zugang ist vom Mitgliederdaten-/Fachzugriff getrennt.
Die bestehende App und PHPMaker DEV/PROD werden dadurch nicht umgestellt.
Spezialisierte [Bexio-, SFV- und KI-API-Auftraege](deploy/CLUBUNIO-API-PROVIDERS.md)
mit dauerhafter Ergebnisnachverfolgung und bestehender Admin-Freigabe fuer Bexio.

Neue Webmodule: [Dokumentenserien](deploy/CLUBUNIO-DOCUMENT-SERIES.md) und
[Sponsorenlauf](deploy/CLUBUNIO-SPONSOR-RUN.md), mit eigener
[Bexio-Abrechnung und Wiederaufnahme](deploy/CLUBUNIO-SPONSOR-BILLING.md).
Legacy-DEV/PROD und App-API bleiben unveraendert.
Sponsorenlauf im Web durchgehend in CHF, intern weiterhin ganzzahlige Rappen.
Echter [Azure-/Bexio-Abnahmenachweis](deploy/CLUBUNIO-SPONSOR-DOCUMENT-ACCEPTANCE.md)
mit synthetischen Daten und Testversand ausschliesslich an Admin.
Angemeldete Desktop-/Mobil-Sichtpruefung nachgefuehrt; Layoutkorrekturen auf
ClubUnio bereitgestellt, keine Aenderung am bestehenden PHPMaker DEV/PROD.

Saisonplanung: [Speicherbarer Wizard mit verbindlichem Abschluss](deploy/CLUBUNIO-SEASON-PLANNING.md).
Technische [Fachabnahme mit isolierten Testdaten](deploy/CLUBUNIO-SEASON-ACCEPTANCE.md)
inklusive verbindlichem Browserabschluss und vollstaendigem Ergebnisabgleich.

Finanztest: [Sandbox-Guthaben auf zwei Zielrechnungen](deploy/CLUBUNIO-FINANCE-ACCEPTANCE.md),
vorbereitet mit neuen Testbelegen; manuelle Bexio-Verrechnung noch offen.

Gesamtmessung: [Performance-Abnahme und Wiederholungspruefung](deploy/CLUBUNIO-PERFORMANCE-ACCEPTANCE.md).

Synchronisation: [Uebersicht und Protokollperformance](deploy/CLUBUNIO-SYNC-VIEW-PERFORMANCE.md).

Trainingsplaene: [KI-Webplanung und PDF-Performance](deploy/CLUBUNIO-TRAINING-PERFORMANCE.md).

Teamplanung: [Serienaenderungen und Absenzen](deploy/CLUBUNIO-SERIES-ABSENCE-PERFORMANCE.md).

Beitraege: [Stapelvorschau und interne Entwuerfe](deploy/CLUBUNIO-CONTRIBUTION-PERFORMANCE.md).

Saisonwechsel: [Uebernahme und Mehrfachaktionen](deploy/CLUBUNIO-SEASON-BULK-PERFORMANCE.md).

Rundnachrichten: [Empfaengerauswahl und Listenperformance](deploy/CLUBUNIO-ANNOUNCEMENT-PERFORMANCE.md).

Benutzerverwaltung: [Dynamische Modul- und Funktionsprofile](deploy/CLUBUNIO-DYNAMIC-ROLES.md),
inklusive Nur-Lesen-Vorlage und separater Download-/Exportrechte.

Formulare: [Lookup- und Speicherperformance](deploy/CLUBUNIO-FORM-PERFORMANCE.md).

PDF-Anzeige: [Performance und private Dokumentzugriffe](deploy/CLUBUNIO-PDF-PERFORMANCE.md).

Anzeigen und Reservationen: [Signage-/Busperformance](deploy/CLUBUNIO-SIGNAGE-BUS-PERFORMANCE.md).

Listen und CSV: [Performance und Zugriffsgrenzen](deploy/CLUBUNIO-REPORT-PERFORMANCE.md).

Performance: [Spesen, Anmeldungen und private Dokumente](deploy/CLUBUNIO-EXPENSE-DOCUMENT-PERFORMANCE.md).
Anmeldeliste ohne Mandantenabfrage pro Zeile, gebuendelte Positionsbutton-
Lesechecks und bedarfsgesteuerte Anhangvorschau; Schreibrechte unveraendert.

## Lokaler Projektordner

Seit16.10.2026 eigenstaendig unter `C:\ClubUnio`, eigenes Git-Repository:
https://github.com/davide-peixoto/clubunio.git. Der bisherige Ordner
`C:\Projects\SVS\backend\laravel` ist nur noch eine Verknuepfung hierher.
Lokaler Start: `powershell -ExecutionPolicy Bypass -File tools/start-local.ps1`.
Adresse: http://127.0.0.1:8093/login. Lokale Konfiguration/APP_KEY bleiben erhalten.
Keine Server-/Datenbankmigration durch den Verzeichniswechsel.
Details und getrennte PHPMaker-Importquellen: [Lokaler Umzug](deploy/CLUBUNIO-LOCAL-WORKSPACE.md).

Fachpaket69: Verwaltungs-Audit, Bexio-Verbindung in normaler Oberflaeche und
PDF-/Anhang-URLs ohne Vereinskennung. Details und bewusste oeffentliche/Portal-
Ausnahmen: [Workspace-Migrationsplan](deploy/CLUBUNIO-WORKSPACE.md).

Fachpaket68: [Busverwaltung und Teamplanung im gemeinsamen Arbeitsbereich](deploy/CLUBUNIO-WORKSPACE.md).
Verwaltungswege `/bus` und `/planning` ohne Vereinskennung, normale Seitenleiste
und Mandantenwahl. Teamkalender bleibt bei der Planung; bestehende Portalrechte
und Fachservices bleiben erhalten. Keine Datenbankmigration.

Fachpaket67: [Teilgutschriften und Kundenguthaben](deploy/CLUBUNIO-CUSTOMER-CREDITS.md).
Webjournal fuer manuell attestierte Kundengutschriften und frisch nachgewiesene
Bexio-Mehrrechnungsverrechnungen, Mitgliederdossier und Restbetragschutz.
Live-Teilkorrektur inzwischen als GS-00005 gegen RE-00013 bestaetigt.
Aktueller [Finanz-Abnahmestand](deploy/CLUBUNIO-FINANCE-ACCEPTANCE.md).

Fachpaket66: [Signage in Vereinsfarben](deploy/CLUBUNIO-SIGNAGE-DESIGN.md).
Kompakte TV-Ansicht; Logo, Farbe, Titel und Trainingsperiode je Verein unter
Signage-Vorschau > Vereinsdesign (Admin), gemeinsam fuer Vorschau und Display.

Fachpaket65: [Oeffentliche Signage und Mitgliederanmeldung](deploy/CLUBUNIO-PUBLIC-WEB.md).
Signage-Vorschau repariert; anonyme Display-/Testformularseiten mit privaten
Dokumenten, Lookups und Spam-/Doppelschutz. Kein Ersatz der bestehenden Website.

Fachpaket64: [An Bexio uebertragen direkt bei der Rechnung](deploy/CLUBUNIO-INVOICE-TRANSFER.md).
Admin-Webaktion nach interner Freigabe, nur Sandbox, separate Testkontakte auch
fuer weitere Mitglieder; kein E-Mail-Versand oder Bankzahlung.

Fachpaket63: [Konkreter Bexio-Gutschriftrueckfluss](deploy/CLUBUNIO-CREDIT-ALLOCATION.md).
RE-00009/GS-00004 abgeglichen, konkrete Voucher-/Betragspruefung statt nur Summen.

Fachpaket62: [Materialuebergaben und Empfangsbestaetigungen](deploy/CLUBUNIO-MATERIAL-RECEIPTS.md).
Mitgliederdossier/Portal, PDF-Quittung, historischer Azure-Nachweis und sichere
Altplanuebernahme. Keine externe Zustellung oder Bankzahlung.

Fachpaket61: [Ankuendigungen und Rundnachrichten](deploy/CLUBUNIO-ANNOUNCEMENTS.md).
Webentwurf, Empfaengervorschau und bestaetigte interne Zustellung; kein E-Mail/FCM.

Fachpaket59: [Mitgliederantraege und Dokumentpflege](deploy/CLUBUNIO-MEMBER-CHANGES-DOCUMENTS.md).
Web-Antraege mit Alt-/Neuvergleich, Genehmigung/Konfliktschutz und private
Azure-Mitgliederdokumente mit expliziter Portal-Freigabe. API/DEV/PROD unveraendert.

Fachstand58: [PMP-Abgleich und Abnahmegrenzen](deploy/CLUBUNIO-PMP-ACCEPTANCE.md),
[Abdeckungsmatrix](deploy/CLUBUNIO-PMP-COVERAGE.md). Dossier-/Stammdatenpflege
ergaenzt; neue offene Webthemen ausdruecklich ausgewiesen.

Fachpaket56: Trainingsaltbestand mit expliziter Zuordnung und Qualitaetssperre,
Bus-Schluesselbox-Simulation (keine echte Hardwareausgabe) und Instagram-Livecheck.
Siehe [Stand und offene Schritte](deploy/CLUBUNIO-TRAINING-KEYBOX-INSTAGRAM.md).

Vereinsverwaltung auf Laravel und Filament. Anmeldestand Release57,
Mitgliederanmeldungen/Wiedereintritt und private Dokumentverwaltung:
[Workflow und Migrationsschritte](deploy/CLUBUNIO-REGISTRATION-COMPLETION.md).

Finanzstand Release55:
Gutschriften und manuelle Rueckerstattungsnachweise, ausschliesslich
Bexio-Sandbox; keine echten Bankzahlungen. PHPMaker DEV/PROD bleibt parallel.
Siehe [Migrationsplan](deploy/CLUBUNIO-ROADMAP.md), [Pi-Stand](deploy/PI.md)
und [Gutschriften/Rueckerstattungen](deploy/CLUBUNIO-CREDITS-REFUNDS.md).

<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

You may also try the [Laravel Bootcamp](https://bootcamp.laravel.com), where you will be guided through building a modern Laravel application from scratch.

If you don't feel like reading, [Laracasts](https://laracasts.com) can help. Laracasts contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

## Laravel Sponsors

We would like to extend our thanks to the following sponsors for funding Laravel development. If you are interested in becoming a sponsor, please visit the [Laravel Partners program](https://partners.laravel.com).

### Premium Partners

- **[Vehikl](https://vehikl.com/)**
- **[Tighten Co.](https://tighten.co)**
- **[WebReinvent](https://webreinvent.com/)**
- **[Kirschbaum Development Group](https://kirschbaumdevelopment.com)**
- **[64 Robots](https://64robots.com)**
- **[Curotec](https://www.curotec.com/services/technologies/laravel/)**
- **[Cyber-Duck](https://cyber-duck.co.uk)**
- **[DevSquad](https://devsquad.com/hire-laravel-developers)**
- **[Jump24](https://jump24.co.uk)**
- **[Redberry](https://redberry.international/laravel/)**
- **[Active Logic](https://activelogic.com)**
- **[byte5](https://byte5.de)**
- **[OP.GG](https://op.gg)**

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
# SVS: Local Laravel / Filament Pilot

Read [PILOT.md](PILOT.md) before running commands. Shared DEV database,
read-only; no migrations or production deployment.

## Flutter-App auf bestehender SVS-Basis (26.10.2026)

Lokaler Einstieg unter `mobile/`: uebernommene Flutter-Prozesse, erste
Designvorschau und separater v1-Terminadapter. Persoenlicher App-Login und
Modulmigration folgen; kein Store-Release. [Stand und API-Abgleich](deploy/CLUBUNIO-MOBILE.md).

## Eigenes Flutter-Repository (27.10.2026)

Die App unter `mobile/` gehoert zum separaten Repository
https://github.com/davide-peixoto/clubunio_mobile.git und wird vom Backend-Git
ausgeschlossen. App-eigene Anweisungen und Migrationsdoku liegen im App-Repository.


Elternlogins: [Altersabhaengige Freigabe und Profilverwaltung](deploy/CLUBUNIO-PARENT-ACCESS.md).


Igloohome-App: [SVS-Abgleich, Notfallfunktion und Betriebsstand](deploy/CLUBUNIO-IGLOOHOME-APP.md).


[Chatuebersetzung: eigene24-Sprachen-Freigabe](deploy/CLUBUNIO-CHAT-TRANSLATION-LANGUAGES.md), unabhaengig von der DE/EN-Oberflaeche.


## Support-Wissensbasis – 23.11.2026

Support auf DEV, Stage und PROD aktiviert; 18 kuratierte Hilfethemen DE/EN,
Titel-/Inhaltssuche mit bestehenden Zugriffsgrenzen. App öffnet Hilfe zuerst,
mit Leerzustand und Wiederholen; neuer App-Build erforderlich.
76 Live-Prüfungen je Umgebung, 6 Backendtests/120 Assertions und 15 Fluttertests grün.
Details: [Supportartikel und App-Wissensbasis](deploy/CLUBUNIO-SUPPORT-HELP-APP.md).


## Wiki für App und Web – 23.11.2026

25 App- und44 Web-Anleitungen jeweils DE/EN, Schritte/Bilder,138 vertonte
Schrittvideos mit Untertiteln; zusätzlich echte Android-Beispiele für vier Module.
DEV/Stage/PROD mit87 Live-Prüfungen je Umgebung aktualisiert. Native Anzeige
erfordert neuen App-Build. [Inhalt, Medien, Pflege und Abnahme](deploy/CLUBUNIO-WIKI.md).


## Wiki ohne Videos – 23.11.2026

DEV und Stage: Anleitungen, Schritte und 146 Bilder/Screenshots bleiben aktiv;
Videos/Player/Untertitel privat archiviert und nicht mehr verlinkt. Je 91 Live-
Prüfungen erfolgreich. PROD auf ausdrücklichen Wunsch unverändert.
[Freigabestand und Rückweg](deploy/CLUBUNIO-WIKI.md).


## 24.11.2026: fertige DEV-Pakete auf Stage und PROD

Dashboard, Navigation, Backend-Arbeitsansichten, Alltagsablaeufe und SFV-Nachfuehrung
auf Stage/PROD aktiviert; Login-Themes V6 fuer vier Clients uebernommen.
Vier additive Work-Hub-Tabellen nach gepruefter verschluesselter Sicherung.
53 native Stage-/49 PROD-Pruefungen, bestehende Sicherheits-/Integrationskonfiguration
erhalten. Keine Datenauffrischung. Abnahme, Migrationsplan und Rueckweg: [Releaseprotokoll](deploy/CLUBUNIO-PROMOTION-20261124.md).


## App: Datumskacheln und reguläre Trainings – 24.11.2026

Heute: einheitliche Datumskacheln und lokale Datumsformatierung. My Teams zeigt
auch reguläre/Hallenzeiten ohne Sperrflags innerhalb des aktiven Plans. Backend
auf DEV/Stage geprüft; PROD unverändert. Stage Tenant1: Planwahl 0, Winterfreigabe
noch offen. Neuer App-Build für Kacheln erforderlich.
[Ursachen, Konfiguration und Abnahme](deploy/CLUBUNIO-MOBILE-TODAY-TEAM-TRAININGS.md).


## Winter Stage und App-Fixes auf PROD – 24.11.2026

Stage SV Sissach: Winterplan mit Audit aktiviert. PROD: Trainingsfilter und
Bild-only-Wiki gezielt nachgezogen, Videos privat archiviert. Bestehender Gmail-
Zugang zeigt zwei Wintertrainings beim Ba-Team.91 Wiki- und5 Trainingsprüfungen
auf PROD grün; kein neuer nativer Build.
[Freigabe, Prüfungen und Rückweg](deploy/CLUBUNIO-MOBILE-TODAY-TEAM-TRAININGS.md).


## 25.11.2026: React-Ladeoptimierungen auf DEV

Gemeinsame React-Laufzeit, Diagramme erst in Sichtweite und gebuendelte
Rechnungs-/Meldungsabfragen auf DEV aktiviert; Gestaltung und Animationen erhalten.
JavaScript gzip 126 auf 66 KB, Kennzahlen 1592 auf 167 ms, Aufgabenzaehler
bei 24 Aufgaben 1043 auf 127 ms. 59 Tests/757 Assertions, 41 DEV-Pruefungen.
Keine Migration; Stage/PROD unveraendert. [Messung und Rueckweg](deploy/CLUBUNIO-REACT-PERFORMANCE.md).

## App-Modulfreigaben – 30.11.2026

Zentrale Steuerung Aus/Testbetrieb/Ein mit Rollen, Profilen und Testkonten auf DEV, Stage und PROD. SV Sissach PROD: Chat nur Admin/Backoffice; DEV/Stage bisheriger Betrieb. [Bedienung, Migration und Abnahme](deploy/CLUBUNIO-APP-MODULE-RELEASES.md). Neuer nativer Build für ausgeblendete Buttons erforderlich.

## Keycloak-Administrationsdesign (01.12.2026)

ClubUnio-Admin-Theme auf auth.clubunio.com erweitert: blaue Navigation,
abgerundete Arbeitsbereiche, mobiles Layout und korrigiertes Startseitenlogo.
Keine Datenmigration oder Auth-/Rechteaenderung. Rueckweg und Abnahme:
[Keycloak-Design](deploy/CLUBUNIO-KEYCLOAK-ADMIN-DESIGN.md).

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
[Vertrag, Bearbeitung, Tests und Aktivierungsplan](deploy/CLUBUNIO-ACCOUNT-PRIVACY-20261203.md).

## 03.12.2026 — Aktualisierung nach Bearbeitung anwendungsweit

Gemeinsame Aktualisierung fuer elf Detailseiten, Finanzsummen und Elternereignisse.
12 neue Regressionstests/130 Assertions bestanden; DEV/Stage/PROD mit je29 nativen
Rollbackchecks geprueft, PROD-Gate mit257 Erhaltungschecks bestanden. Gesamtcheck:
Die anschliessend gefundenen126 Testfehler sind bereinigt; kompletter Windows-/Linux-Lauf mit je2299 bestandenen Tests,0Fehlern und1295 uebersprungenen Checks. Details: [Befund und Migrationsplan](deploy/CLUBUNIO-UI-REFRESH-20261203.md).


## FC Horizon: DEV-Storezugang (03.12.2026)

Zwei dedizierte Apple-/Google-Reviewer mit Keycloak und Trainerrechten nur im
synthetischen Demoverein19490 eingerichtet. Native HTTPS-Pairinglogins und
Modulzugriffe erfolgreich; anderer Verein403, Testsitzungen widerrufen.
Vier fehlende Demomodule und vier kommende Trainings ergaenzt. Keine Stage-/
PROD-Promotion oder Storeeinreichung; echte Geraeteabnahme bleibt offen.
[Einrichtung, private Ablage und Reviewanleitung](deploy/CLUBUNIO-DEV-HORIZON-STORE-REVIEW-20261203.md).


## FC Horizon: Vereinsadmin-Reviewzugang (03.12.2026)

Zwei zusaetzliche Vereinsadmin-Testkonten nur DEV/Mandant19490, ausdruecklich
ohne Plattformrechte. Regulaere MFA eingerichtet, falscher OTP abgewiesen;
beide nativen HTTPS-Pairinglogins und sechs API-Lesepfade200, fremder Verein403.
Geheimnisse nur privat, keine Storeeinreichung; Apple-Anmeldung bleibt offen.
[Abnahme und MFA-Reviewanleitung](deploy/CLUBUNIO-DEV-HORIZON-STORE-REVIEW-20261203.md).


## Korrektur: Storekonten ohne MFA (03.12.2026)

Nur zwei exakt gepinnte FC-Horizon-Vereinsadmins auf DEV von MFA ausgenommen;
OTP-Credentials entfernt. Plattform/weitere Vereine/Stage/PROD ausgeschlossen.
15 Tests/70 Assertions, Passwort-Only-Pairinglogins und Isolation erfolgreich.
Fruehere MFA-Anleitung fuer diese Storekonten aufgehoben.
[Abnahme und Rueckweg](deploy/CLUBUNIO-DEV-HORIZON-STORE-REVIEW-20261203.md).


## Mobile-Anmeldeanhaenge auf PROD (04.12.2026)

Historischen Lesezugriff auf vorhandene verschluesselte Vereinsquelle begrenzt
wiederhergestellt; kein Uploadprofil aktiviert, keine Datenmigration.
PROD-Importvertrags-Gate aktiviert:268 Erhaltungspruefungen, Wiederholung0Writes.
Drei gemeldete JPEGs und mobiler Datei-Controller nativ erfolgreich geprueft;
HTTPS200/unauthentifiziert401. Mobile Signatur unter der Navigation und kompakte
Anhangsaktionen separat im Mobile-Repository, Darstellung braucht neuen App-Build.
[Releasebeleg und Abnahme](deploy/CLUBUNIO-REGISTRATION-ATTACHMENT-RESTORE-20261204.md).


## Bestaetigter Elternzugriff auf PROD (06.12.2026)

Gezielt beauftragten Elternlogin fuer ein minderjaehriges Kind eingerichtet;
separate bestaetigte Loginvertretung erhaelt Ansicht/Teamplanung, Geschaefts-
kontakt und Rechnungsempfaenger bleiben unveraendert. Bestehende verifizierte
Adresse verwendet, keine neuen Rollen oder Einladungen. Zweimal16 Kopiechecks,
273 Gate-Erhaltungschecks und zweimal16 Livechecks erfolgreich; Wiederholung
ohne weitere Aenderung. Bestehende App kann die Ansicht neu laden.
[Umfang, Abnahme und Migration](deploy/CLUBUNIO-VERIFIED-MINOR-PARENT-20261206.md).


## Elternzugriffs-Korrektur auf allen Umgebungen (06.12.2026)

DEV und Stage auf denselben geprueften Reparaturdienst wie PROD nachgezogen;
Dateihash und fuenf Berechtigungsabhaengigkeiten auf allen drei Instanzen gleich.
Je20 native Checks und HTTPS200, Konfiguration erhalten, Daten-/Provideraktionen0.
Die persoenliche Freigabe bleibt PROD-spezifisch; kein weiterer PROD-Deploy.
[Release-Matrix und Abnahme](deploy/CLUBUNIO-VERIFIED-MINOR-PARENT-20261206.md).


## Mobile Mitglieder / Teamreihenfolge auf Stage und PROD (07.12.2026)

Zwölf gezielte Runtime-Dateien; je21 native Kopiechecks und17 lesende Livechecks,
HTTPS200. PROD-Gate273 Erhaltungschecks, Wiederholung0Writes, Schema192 erhalten.
Keine DDL, Datenmigration oder Änderung vorhandener Vereinsreihenfolgen.
Aktueller nativer Build separat erforderlich, DEV nicht verändert.
[Auslieferung und Abnahme](deploy/CLUBUNIO-TEAM-ORDER-20261207.md).
