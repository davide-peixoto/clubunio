# ClubUnio migration work packages

## 01.01.2027 – [Paketwartung und Pi-Ausfall](CLUBUNIO-PATCHES-20270101.md)

Der Paketwechsel auf DEV bestand die lokalen Prüfungen. Danach war der Pi
nicht mehr erreichbar. Die externe Abnahme und die ERP-Verbindung von Stage
sind offen. Stage und PROD wurden nicht aktualisiert. Keine Migration.

## 01.01.2027 – [Keycloak-Mailversand](CLUBUNIO-KEYCLOAK-MAIL-20270101.md)

Keycloak 26.8.4 auf dem VPS neu gebaut und neu gestartet. Keine Schema-
oder Versionsmigration. Zwei gezielte Nachsendungen abgeschlossen. Keine
Konten manuell aktiviert. Die Mailprüfung gilt für alle künftigen Updates.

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

## 30.12.2026 um 03:00 Uhr - [Hostwartung und Paketfreigabe](CLUBUNIO-HOSTS-20261230.md)

Beide Hosts aktualisiert, alle 59 Container wieder in Betrieb. CommonMark
2.12.2 und Sabre URI 3.1.4 auf DEV, Stage und PROD. Der Wrapper hat die
Baseline nach erfolgreichem Abgleich aktualisiert. Keine Datenmigration.
Die beiden zugelassenen ERP-Aufgaben bestanden die neue Restore-Prüfung.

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

## 27.12.2026 – [Mobiles Backendmenü](CLUBUNIO-MENU-TOUCH-20261227.md)

DEV, Stage und PROD haben das Touch-Scrolling und die schmale Kopfzeile
erhalten. Elf Dateien je Instanz. Keine Schema-, Daten- oder
Konfigurationsmigration. PROD-Release 5fa686232e6d41c9a7ca38b744c16b5d.

## 27.12.2026 – [Einzelprüfung der 218 Unterschiede](CLUBUNIO-ABGLEICH-218-20261227.md)

Keine neue Datenbankmigration. 38 Pfade vereinheitlicht und fünf teilweise
abgeglichen. DEV und Stage mit geschützter Mailverwaltung, PROD mit
Clubhaus-Dokumentprüfung und Supportkorrektur. Die Finanzanbindung bleibt
unverändert. Release 69d4d5885b674e588e1550751045d9af.

## 27.12.2026 – [Instanzabgleich](CLUBUNIO-ABGLEICH-20261227.md)

DEV Batch 187 ergänzt Abmeldesperren und Spesenaufträge. Stage und PROD
ohne neue Datenbankmigration. SFV-Datei auf allen drei Instanzen vorhanden.
Keine Übernahme der SVS-Buchhaltung und keine Änderung des Anbieters.

## 26.12.2026 – SSO auf der Website

Release `71b0e199721f4773a2fd84a4b335405b` in `/root/clubunio-releases/website-sso-20261226`.
DE und EN beschreiben verbindliches Single Sign-On für Web, App und ERP.
Nur die drei Startseiten ändern. Keine Migration oder Änderung an Login und
CRM. Formular bytegenau vergleichen. Nachweise in apply.json, deployed.json
und public-check.json. Rückweg über PROD-Gate mit den Vorversionen aus before/.

## 26.12.2026 – Öffentliche Website DE/EN

Release `5018402e5e59415da502e9349943331d` unter `/root/clubunio-releases/website-update-20261226`.
Familienzugang, gemeinsames Login, ERP-Einrichtung nach Rollen, Hilfeportal und
Backup-Überwachung. Optionen nach Vereinbarung, keine Produktfreischaltung.
Nur `index.html`, `de/index.html` und `en/index.html` in der Webapp unio.
Keine Datenmigration. Formular, CRM-Übergabe, PHP, Skripte und Rechte erhalten.
Vor Freigabe Formular und Sprachvarianten vergleichen, dann PROD-Gate mit
frischer Wiederherstellung. Nachweise im Releaseordner (apply.json, deployed.json,
public-check.json). Rückweg über das Gate mit den drei Vorversionen aus
`before/` und Prüfung der ACLs sowie der unveränderten Formularverarbeitung.

## 26.12.2026 – Artikelvorschläge und Antworten mit Quellen auf DEV, Stage und PROD

[Release-Beleg, Abnahme und Rückweg](CLUBUNIO-HELP-SUGGESTIONS-20261226.md).
Release `9820170dd6cd4c63ae974ecb5a0bf5cf` aktualisiert fünf Dateien und
ergänzt vier. Keine Migration, keine Bestandsänderung und keine geänderten
KI-Freigaben. Die API ergänzt `suggest`, `guide` und `previous_guide`.
Mobile main enthält die Vorschau und Quellenanzeige. Geräteabnahme ausstehend.
Nur über einen neuen versiegelten Plan mit den geprüften Vorgängern zurückrollen.

## 26.12.2026 – Öffentliche Anleitungen und Modulhilfe auf DEV, Stage und PROD

[Release-Beleg und Rückweg](CLUBUNIO-HELP-LIBRARY-20261226.md).
Release `530ec7df156d4ee8a79d90fb1b0ed1b0` ergänzt `clubunio.help_library`
mit den 256 bereits öffentlichen Sprachfassungen als Revision 1. Alle
Bestandstabellen blieben unverändert. Die Veröffentlichung erfolgt je Kanal
und Sprache. Die API ergänzt `module_help` für die App. Für eine Rücknahme
das Manifest und die gesicherten Vorgänger über das Gate prüfen, widerrufene
Schlüssel sperren und den neuen Versionsbestand erhalten.

## 26.12.2026 – SV Sissach · Wissensbasis und Support-Assistent auf DEV, Stage und PROD

[Release-Beleg, Prüfung und Rückweg](CLUBUNIO-KNOWLEDGE-SVS-20261226.md).
Release `95e13484ae5b4dd79b1aa3a72afa0fa9` ergänzt zwei Tabellen für
Kategorien und versionierte Vereinsanleitungen, vier lokalisierte
Kategorieeinträge und sechs freigegebene Sprachfassungen pro Instanz.
Neun Anwendungsdateien. PROD über inspect, check und apply aktiviert.
Keine Datenänderung in Bestandstabellen. Bei Rücknahme Freigaben entziehen
und die Inhalts- und Versionshistorie erhalten.

## 26.12.2026 – Plattformzuweisung und Veröffentlichungen

[Freigabe und Betrieb](CLUBUNIO-SUPPORT-FREIGABE-20261226.md). Je eine neue
Tabelle für Wiki-Fassungen in DEV und Stage. Zuerst Transaktionsprobe,
dann Anlage und Laufzeitprüfung. Je neun Anwendungsdateien, getrennte
Kontobindungen und zwei Timer auf dem gemeinsamen Test-Pi. Alle
Veröffentlichungsproben zurückgerollt. Keine PROD-Änderung.

## 26.12.2026 – SV Sissach, ERP-Worker und Wiki-Redaktion

[Betriebsnachweis und Rückweg](CLUBUNIO-SUPPORT-SVS-20261226.md). DEV 4 und
Stage 3 haben getrennte Kunden im Betreiber-ERP. Hostgebundene Datenbankrechte
für zwei Worker und lesend für den pausierten Scheduler. Neue Wiki-Editorrolle
und getrennte Schreibdienste auf dem Pi. Neun Anwendungsdateien pro Umgebung,
keine ClubUnio-Schemaänderung und kein Eingriff in PROD oder Vereins-ERP.

## 26.12.2026 – Supportrechte, Dashboard, interne SLA-Ziele und Wiki-Lesezugriff

[Zweiter Pilotschritt und Rückweg](CLUBUNIO-SUPPORT-KB-ACCESS-20261226.md).
Je 14 Anwendungsdateien auf DEV und Stage, keine ClubUnio-Schemaänderung.
Zwei Rollen im gemeinsamen Betreiber-ERP, getrennte Wiki-Leserechte pro
Umgebung. Die Erweiterung für den Erhalt der Kundenzuordnung betrifft nur
das Betreiber-ERP auf dem Pi. Keine Promotion auf PROD oder Vereins-Sites.
Die Bearbeitung ist vorgemerkt. Freigabe, Pilotkunden und durchgehender
Abgleich mit realen Freigabeereignissen stehen aus.

## 26.12.2026 – ERPNext Support und Knowledge Base auf DEV und Stage

Ein gemeinsamer Betreiber-Katalog auf dem Pi mit 13 Kategorien, vier optionalen
Prioritäten und 34 Übersetzungen. Je ClubUnio-Instanz zwei unveröffentlichte
Plattformartikel. Bestehende Tabellen, Vorgaben, Vereinsdaten und PROD bleiben
unverändert. Wiki-Probe isoliert von der ERP-Site und der bisherigen Hilfe.
[Abnahme und Rückweg](CLUBUNIO-SUPPORT-KB-PILOT.md) ·
[Weitere Arbeitspakete](CLUBUNIO-PLATTFORM-VEREINE-PLAN.md).

## 25.12.2026 – Registrierung mit gemeinsamer Familienadresse

DEV, Stage und PROD verwenden den Abgleich aus `dc9f81ad` mit den jeweils
bestehenden Freigaberegeln. Keine Schema- oder Stammdatenmigration.
[Prüfbeleg und Betriebshinweise](CLUBUNIO-FAMILY-LOGIN-20261225.md).

## 24.12.2026 – Getrennte Keycloak-Anmeldeseiten auf Stage

Die Vereinsdomain verwendet jetzt einen eigenen Client. Der zentrale Stage-Client
verwendet wieder das ClubUnio-Design. Keine Datenmigration, keine Änderungen an
DEV oder PROD. [Konfiguration, Prüfergebnis und Rückbau](CLUBUNIO-STAGE-LOGIN-20261224.md).

## 24.12.2026 – Persönliches Profil im Vereinsportal

Stage und PROD haben die im Repository bereits vorhandene GET-Route
`/portal/profile` aus Stand `4725aa65` wieder erhalten. Der Profil-Link im
Kopfbereich hatte beim Rendern der Mitgliederliste einen HTTP 500 ausgelöst.
Routen-Cache neu erstellt und den Zugriff mit und ohne Sitzung geprüft.
Keine Schema- oder Datenmigration. [Release-Beleg](evidence/portal-profile-20261224.json).
Bei einem Rollback die Portalansicht und die Profilroute zusammen prüfen.
Ein isolierter Rückbau der Route würde den Fehler erneut auslösen.

## 24.12.2026 – Keycloak-Einladungen je Verein

Release [d92bf152](CLUBUNIO-KEYCLOAK.md) mit dem [Prüfbeleg](evidence/keycloak-invitations-20261224.json).
DEV und Stage behielten ihre bestehenden Anmelde- und MFA-Abläufe.
PROD verwendet für SV-Sissach-Einladungen den dedizierten Vereinsclient und
das Vereinsrelay. Der zentrale Realm-Absender ist wieder ClubUnio. Keine
ClubUnio-DDL und keine Änderungen an Mitgliedern, Konten oder Einladungsstatus.
Der separate SVS-Dienst bleibt aktiv. Das alte temporäre Rückstellskript
würde ihn abschalten und darf für dieses Verfahren nicht verwendet werden.
Für weitere Vereine den Domain-Service und das Versandprofil gemäss
[Keycloak-Betriebsanleitung](CLUBUNIO-KEYCLOAK.md) bereitstellen.

## Spesenfreigabe vom 18.12.2026

Auf DEV, Stage und PROD ist die [Bestandsregel für die Zahlungsfreigabe](CLUBUNIO-EXPENSE-APPROVAL-20261218.md)
aktiv. Keine Datenmigration nötig. Für den vereinfachten Dialog ist ein
neuer App-Build ab ae4a891 erforderlich.

## Abschluss der laufenden PHPMaker-Migration

ClubUnio PROD ist der führende Datenbestand und die Quelle für Releaseproben.
PHPMaker bleibt als Reserve für fehlende Altdaten verfügbar. Allfällige
Korrekturen erfolgen nach Einzelprüfung in ClubUnio.
[Aktueller PROD-Releaseablauf](CLUBUNIO-PROD-RELEASE-GATE.md).


## Gedruckte SFV-Spielnummer (18.12.2026)

Der alte Parameter OPENAI_EXPENSE_PROMPT ist kein aktiver Providerparameter.
ClubUnio verwendet den strukturierten Prompt in OpenAiExpenseOcrProvider.
Er liest die Paarung, den Spieltyp und den Gegner als Vorschläge. Ein
fixture_hint erteilt keine Berechtigung und kann kein Spiel reservieren.

Für weitere Installationen vor dem Codewechsel Migration 2026_12_18_180000_sfv_printed_match_number
anwenden. Pro Verein den SFV-Spielplan auch für die bereits gespielten
Zeiträume über die bestehende Synchronisation nachziehen. Fehlende Nummern
bleiben leer, es gibt keine rechnerische Umwandlung. Bei der Abnahme die
Suche über Nummer und ID in derselben Mannschaft und Saison vergleichen.
Die App erhält match_number und match_date (Zürich), schreibt ausschliesslich
sfv_match_id. Die Sperre für doppelte Spesen bleibt auf dieser ID.
DEV, Stage und PROD sind mit Backend 47675c37 aktualisiert.
Die fünf betroffenen Laufzeitdateien stimmen überein. Der SFV-Abgleich
ergänzte 124 Nummern auf DEV und 298 von 301 auf PROD. Stage hatte keine
Spiele. Drei nicht mehr gelieferte IDs bleiben offen.
[Releasebeleg und Nachkontrolle](CLUBUNIO-SFV-EXPENSE-20261218.md).
Für die automatische Auswahl ist Mobile ab 5bfc160 erforderlich.

## SFV-Spesenbelege aus E-Mail und OCR (17.12.2026)

Stage und PROD verwenden die vier Runtime-Dateien aus `908ac9a0`.
Der Mailimport erkennt die SFV-Spielnummer und Schiedsrichterquittungen.
Sobald ein zulässiges Spiel eindeutig aufgelöst ist, liefert das Backend
den Gegner und den Spieltyp aus dem SFV-Spielstamm. Die bestehende
teamübergreifende Doppelprüfung bleibt wirksam.

Das PROD-Gate `d367071c67d5423ca00384e6edd0d852` hat das unveränderte
Schema, 293 Erhaltungsprüfungen und null Schreibvorgänge beim ersten
und beim wiederholten Datenabgleich auf der Kopie bestätigt. Der Export
diente dem Kopietest. Auf Stage und PROD stimmen die installierten
Dateihashes überein. Der synthetische Mailbeleg wurde als App-Benutzer
erkannt, die Health-Endpunkte lieferten HTTP 200 und der Belegimport
verlangte weiterhin eine gültige Sitzung. Es wurde kein echter Beleg
hochgeladen und keine Provideranalyse gestartet.

## Probetraining und Einverständnis bei der Mitgliederaufnahme (16.12.2026)

Trainer mit aktiver Zuordnung zur Mannschaft der laufenden Saison können
im App-Aufnahmeprozess direkt das erste Probetraining und die Teilnahme
erfassen. Die Trainerempfehlung ist nach bestätigter Teilnahme verfügbar.
Die App lädt das angepasste Formular vom Server und benötigt dafür kein Update.

Administration und Geschäftsstelle können ein telefonisch, persönlich oder
per E-Mail erhaltenes Einverständnis im Aufnahmeprozess dokumentieren.
Der Nachweis enthält Datum und Kontaktweg. Bei Minderjährigen wird die
bestätigende gesetzliche Vertretung zugeordnet.

Code-Release `3c8b6726` über PROD-Gate
`c67d2ab93dac40898cfaf8ff4bbfff53` mit unverändertem Schema, 293
Erhaltungsprüfungen und null Schreibvorgängen bei der Mergewiederholung.
Die erste Erfassung ist durch den App-API-Test abgedeckt. Auf PROD wurden
die Berechtigung des Trainers und das Einverständnisformular für die
Administration lesend am Fall der Ba-Junioren geprüft.

## Mannschaftszuweisung bei Mitgliederanmeldungen (16.12.2026)

Neue Zuweisungen verwenden aktive Mannschaften der laufenden Saison und die
beim gewählten Team hinterlegte technische Leitung. Die serverseitige
Validierung prüft die Saison und Teamzuordnung erneut. Die Zuweisung
erteilt der technischen Leitung keinen Portalzugang.

Code-Release `0343cdd3` über das PROD-Gate
`cd4ade3175d4464e823ae2cee823125c` mit unverändertem Schema. Die lesende
PROD-Nachprüfung für den SV Sissach ergab 28 wählbare Mannschaften.
Die Ba-Junioren 2026/27 und ihre hinterlegte technische Leitung sind enthalten.
Die Zuweisung für die Ba-Junioren 2025/26 ist ausgeblendet.

## Öffentliche Mitgliederanmeldung auf PROD (16.12.2026)

Das Formular für den SV Sissach zeigt auf PROD den Hinweis zur Prüfung des
Mitgliedsantrags. In Testumgebungen erscheint der Testhinweis. Der
Code-Release `975baffd` passierte das PROD-Gate
`a3f389f75fab42f6b78ddf15de748d3c` mit 293 Erhaltungsprüfungen und
unverändertem Schema. Die produktive Formularseite wurde mit HTTP 200
geprüft. Dabei wurde kein Antrag eingereicht. Bestehende automatische
Zugangseinladungen für Antragsteller sind weiterhin auf Testempfänger begrenzt.

## Vereinsmail über Microsoft 365 (16.12.2026)

Der Microsoft-365-Assistent und die Rotation wurden auf PROD ausgeliefert.
Andere SMTP-Anbieter bleiben über TLS konfigurierbar. Der Code-Release
`942394b8` lief über das PROD-Gate `8fe19eed7a70453bbb72dfad9859944b`
mit 293 Erhaltungsprüfungen, unverändertem Schema und null Schreibvorgängen
im wiederholten Kopiemerge. Der Export diente ausschliesslich der Releaseprobe.
Die Health-Endpunkte der Haupt- und Vereinsdomain antworteten mit HTTP 200.

Das SV-Sissach-Profil ist in Revision 2 für `noreply@svsissach.ch` über
Microsoft Graph aktiv. Graph hat die einzelne Testnachricht
`CU-SVS-M365-20261216-073903` an das Vereins-Adminpostfach zur Verarbeitung
angenommen. [Einrichtung und Rotation](CLUBUNIO-PLATFORM-TENANT-SMTP.md).

## PROD-Mailversand über Exchange Online (15.12.2026)

Website, ClubUnio, Plattform, ERPNext und beide Keycloak-Realms verwenden
das private SMTP-Relay mit Microsoft Graph. Die Exchange-App kann mit
postfachbezogener Berechtigung als `noreply@clubunio.com` senden. Eine Mail
an `info@clubunio.com` wurde laut Exchange zugestellt. Die fünf Systeme
wurden am produktiven Relay geprüft. Die PHPMaker-Releaseprüfung wurde
bei dieser Mailumstellung auf Betreiberanweisung ausgelassen.
[Betriebs- und Release-Nachweis](exchange-graph-relay/README.md).

## Cloudflare Pro und gestufter Origin-Schutz (13.12.2026)

Pro fuer `.com` vom Betreiber aktiviert; `.ch` Free. DEV/Stage mit Proxy,
Full strict, Managed WAF, Cache-Bypass, getrennten Origin-Kennungen und
direktem403 geprueft. Zwei synthetische Store-Logins und Fremdvereinsabwehr
bestanden; unnoetigen Mapping-Zeilenlock ohne Erweiterung der DEV-Rechte
entfernt. PROD-Phase1 ueber Gate293, Schema erhalten, Delta/Wiederholung0Writes.
DNS-Cutover12:30:18 UTC; eigener versiegelter Phase2-Plan erzwingt die alte
TTL1800 plus60 Sekunden Reserve vor der Origin-Sperre. Kein normaler Import,
keine Zahlung, keine gemeinsame Port-/Firewall-Sperre. Private Abschlussbelege
und Rueckweg im [Releasevertrag](CLUBUNIO-CLOUDFLARE-SECURITY-20261213.md).

## MFA bei Keycloak-Einladungen (11.12.2026)

Der Einladungsablauf verlangt die zweite Faktor-Einrichtung rollenabhängig.
Einladungen mit bereits erstelltem Link können im Plattformbereich durch
einen manuell bestätigten Versand erneuert werden. Das Paket benötigt keine
Daten- oder Schemamigration. Der lesende PHPMaker-Export dient dem Kopietest.
[Auslieferung und Betriebsnachweis](CLUBUNIO-MFA-ADMIN-OFFICE-20261211.md).

## KI-Plattformmigration abgeschlossen (11.12.2026)

Auf DEV, Stage und PROD drei additive Migrationen angewandt: acht Tabellen fuer
Richtlinien, Tarife/Abstimmung/Rechnungsvorschau/Entwurfsuebergabe und echte
OpenAI-Monatskosten; zwei nullable Nutzungsspalten. Bestandsfachdaten und
Verbindungskeys/Projekte/Budgets erhalten. PROD bindet den bestaetigten alten
Trainingsindex lokal mit293Dateien, inklusive beabsichtigter Revision/Audit.
Kein Reindex oder Providerwrite. Kopien52/53/57, Gate293/Repeat0 und Live-
Nachkontrollen bestanden. Normalimport bleibt beendet, Ledger61 unveraendert.
Offen: Adminzugang fuer echte Kosten, expliziter CHF-Tarif/FX/ERPNext-Entwurf-
freigabe, aufgefrischtes Stage-Profil3 und persoenliche Browser-/Providerabnahme.
[Migration, exakte Belege und Rueckweg](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md).

## Gesetzliche U18-Vertretungen auf PROD (11.12.2026)

Genehmigte gesetzliche Vertretungen mit verifiziertem persönlichem Zugang
erhalten die fünf Kinderdossierrechte automatisch bis zum 18. Geburtstag.
Code-Release mit 285 Erhaltungsprüfungen, ohne Tabellenmigration.
[Regel, Abnahme und Rückweg](CLUBUNIO-U18-REPRESENTATIVE-ACCESS-20261210.md).


## Mitgliederanmeldungen: Aktions- und Filterdarstellung (10.12.2026)

Reine UI-Promotion: Resource und zwei DE/EN-Sprachkataloge, keine neue DDL,
kein Anmeldestatus-Backfill und keine erneute Aufnahme-/Beitragsverbuchung.
Bestehende Status-/Lookup-IDs, Abschluesse, Verknuepfungen, Rollen und Freitexte
bleiben erhalten. Aufnahmeschritt und Lizenzstatus getrennt vom Anmeldestatus
filtern; Zaehler sind mandantenbezogene Gesamtzahlen. Deaktivierte, noch verwendete
Lookup-Werte bleiben auffindbar. Namensklick und Menue verwenden bestehende Actions.
DEV/Stage je75, PROD74 Kopiechecks; alle358/361/362 Tabellen unveraendert, keine
Provideraufrufe. PROD-Codepromotion ueber Gate285/Repeat0, gleicher Schemahash;
kein Live-Delta und kein Neustart des beendeten Importjobs. Alle drei Instanzen
mit identischen UI-Dateihashes, lesbaren Quellen und erfolgreichen HTTPS-Proben.
Browserabschluss nach Stage-Anmeldung weiterhin offen, siehe
[Releasebeleg](CLUBUNIO-REGISTRATION-LIST-UI-20261210.md).
Keine E-Mails, Pushs, Aktivierungen oder neuen Providerjobs aus diesem Paket.

## SV-Sissach-App auf PROD (10.12.2026)

Mobile-Bootstrap und Apple-/Android-App-Links für `my.svsissach.ch`
produktiv freigegeben. 12 native App-Prüfungen auf der PROD-Kopie;
285 Checks im Importvertrag, gleiches Schema und Wiederholung ohne
Schreibvorgänge. Der native Anmeldepfad erreicht Keycloak über den
richtigen Clubclient. Die Push-Registry für beide Vereinskennungen ist
mit dem wiederverwendeten Firebase-Dienstkonto auf PROD eingerichtet.
Der allgemeine Versand bleibt gesperrt. Beide Review-Konten für den
synthetischen Stage-Mandanten sind aktiv und getestet. Geräte-Login,
iOS-Provisionierung und Push-Zustellung bleiben offene Abnahmen.
[Freigabe und Releasebeleg](CLUBUNIO-SVS-MOBILE-PROD-20261210.md).

## DNS-Wechsel zu Cloudflare bei Namecheap (09.12.2026)

Beide Registrar-Einstellungen auf Custom DNS mit noor/zahir.ns.cloudflare.com gespeichert und nach Neuladen bestätigt. 15/12 Records übernommen, beide Cloudflare-Nameserver inhaltlich geprüft; elf HTTPS-Prüfungen und Mail-TLS erfolgreich. Öffentliche Delegation im ersten Nachweis noch in Verteilung. Ausschliesslich DNS-only; keine App-/DB-Migration oder Proxy-Aktivierung. [Abnahme, Sicherung und Rückweg](CLUBUNIO-CLOUDFLARE-DNS-20261209.md).


## Identitaetskorrekturen auf alle drei Instanzen nachgezogen (09.12.2026)

DEV4, Stage3 und PROD12: aktuelle eindeutige Mitglieder-/Vertreterzuordnung
automatisch; Trainer/TL beim Login frisch pruefen und zurueckstufen. Admin,
Geschaeftsstelle, Clubhaus, Profile und ausdrueckliche Sperren bleiben manuell.
Registrierungsmail mit bestehender Clientcallbackadresse, signierter DE/EN-
App-Fortsetzung und nativem Navigationshandler. Je45 native Checks auf frischen
Kopien,358/361/362 Tabellen erhalten. PROD-Importgate285 Checks, Schema identisch,
Wiederholung0Writes; kein Live-Delta und keine Datenauffrischung.
Stage-Testkonto auf ausdruecklichen Auftrag entfernt, Mitglied1626 erhalten.
Android-Debug31 lokal, iOS-Neubau/Verteilung und Geraeteabnahme noch offen.
[Abnahme und Releasegrenzen](CLUBUNIO-IDENTITY-RETURN-20261209.md).

## Automatische Stage-Zuordnung (09.12.2026)

Stage/SV Sissach3: explizites Automatikflag, eindeutige Zuordnung beim
verifizierten Login, frische Trainer-/TL-Rollen. Unbekannte Angaben erzeugen
kein Konto/Mail. Keine DDL, Bestandsmigration oder Massenaktivierung; manuelle
Sonderrechte/Sperren erhalten.40 native Kopiechecks,361 Tabellen unveraendert,
9 Runtime-Dateien verifiziert. DEV/PROD unveraendert.
[Vertrag und Releasebeleg](CLUBUNIO-AUTOMATIC-IDENTITY-STAGE-20261209.md).

## Stage-SVS-Mitgliedsanmeldung fuer Benutzertest (08.12.2026)

Mandantenzuordnung korrigiert: SV Sissach3 (`sv-sissach-refresh`) statt
historischem SV Sissach(old)1. App-Allowlist gezielt ersetzt, Einstellung110
fuer oeffentliche Mitgliedsanmeldung aktiviert. Keine DDL, Antrags-/Konten-
oder Bestandsmigration. Pilot und andere Einstellungen erhalten, DEV/PROD
unveraendert. Elf HTTP-Pruefungen plus nativer App-Benutzercheck; Benutzertest offen.
[Release und Rueckweg](CLUBUNIO-STAGE-SVS-REGISTRATION-20261208.md).

## SV-Sissach-Empfaenger und Altplanstatus (08.12.2026)

Ohne ermittelbare Vertretung Rechnung an Mitglied: DEV47, Stage44+44 und
PROD39 freigegebene Faelle angewandt, jeweils0 offen; kanonische Entscheidungen
und Originaldaten erhalten. Native training_plans.legacy_source_id als
dauerhaften Uebernahmebeleg verwenden statt geschuetzte Quellzeilen zu aendern.
PROD34 im Archiv, keine erneute Plananlage. Eigene frische Kopien und PROD-
Gate284 Erhaltungschecks; Schema199 und Delta-Basis unveraendert, HTTP200.
[Zaehler, Pruefungen und Bestandsgrenzen](CLUBUNIO-MIGRATION-COMPLETION-20261208.md).

## Zentrale Buchhaltungsreferenzen ausgeliefert (07.12.2026)

DEV, Stage und PROD verwenden die zentrale, mandantengebundene Verwaltung der
bestehenden Bexio-/ERPNext-Anbindungen. PROD migrierte von 192 auf 198 registrierte
Migrationen: acht neue Tabellen mit 125 Spalten; bestehende Schemaobjekte,
Trigger und Funktionen blieben erhalten. Der Releasevertrag bestand 281 native
Erhaltungsprüfungen und die Delta-Wiederholung ohne Schreibvorgänge.

SV Sissach 12: genau eine gültige Bexio-Referenz, deren eigenes Credentialfeld NULL
bleibt. Alle 20 kanonischen Einstellungen und verschlüsselten Werte blieben
bitidentisch; die tatsächliche CLI-Wiederholung meldete changed=0. Der separate
ClubUnio-Plattformdienst ERPNext erhielt keine Vereinszuordnung. Keine
Tokenkopie, erneute Autorisierung oder externe Übertragung wurde ausgelöst.
Simulationen und Zahlungs-Sandbox bleiben auf PROD gesperrt.

Der erste R2-Versuch stoppte vor DDL und Quellcodekopie wegen unterschiedlicher
SQL-Zeilenenden und damit abweichender Prüfsumme; Runtime wurde zurückgesetzt,
das Schema blieb bei 192. Nach geprüfter Wiederherstellung der identischen alten
Importfreigabe (273 Prüfungen, Wiederholung0) bestand R3 den vollständigen Gate.
[Details und Rücknahmevertrag](CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md),
[Releasebeleg](evidence/accounting-platform-20261207/release.json).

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

## Bexio: echte Stage-Abnahme und PROD-Aktivierung (07.12.2026)

- [x] Eigene Stage-OAuth-Verbindung zur Testfirma, synthetischer echter Transfer
  Rechnung13602 zu Bexio20 und vollstaendiger DE/EN-Abgleich ohne zweiten POST.
- [x] Nullable Nullrabatte und implizite CHF-Rundung gegen echte v2-Antwort
  korrigiert; Positions-, Empfaenger- und Betragsabweichungen bleiben gesperrt.
- [x] PROD ausschliesslich SV Sissach12, eigene Verbindung und exaktes Firmenprofil;
  nur einzeln bestaetigte Rechnungsentwuerfe, keine Ausgabe oder Zahlung.
- [x] Genau drei leere Parameter mit Vorherguards und Audit gesetzt: Deutsch,
  BLKB und bestaetigte30 Tage. Keine Bankstammdaten oder anderen Fachdaten ersetzt.
- [x] Schema192 unveraendert; frische PROD-Kopien,273 Erhaltungschecks und
  Wiederholung0Writes. Wrapper aktiviert, alle Kopiedatenbanken entfernt.
- [x] Stage54/PROD55 native Rollbackchecks, fuenf echte lesende Firmenchecks,
  je22 Versandsperrchecks und HTTPS200. Vollstaendige Offline-Grundregression
  2674 Tests/151890 Assertions; exakter abschliessender Push wird erneut geprueft.

Kein Live-Deltaimport oder echter PROD-Rechnungs-POST. Vorherbilder und gezielter
Rueckweg erhalten; Claims/Ledger nie loeschen oder fuer Wiederholung zuruecksetzen.
[Release, Parameter-Rueckweg und Belege](CLUBUNIO-AGENT-BEXIO-PRODUCTION-20261207.md).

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

## Integrationsframework und Zahlungssimulation auf DEV (06.12.2026)

36 Runtime-Dateien und zwei additive Migrationen auf DEV; zentrale Verbindungen
pro Mandant und dauerhafte Simulationsversuche. Verschluesselter Restore mit
350 Tabellen, DDL-Rollbackprobe und 14 native Checks erfolgreich. Nur FC Horizon
DEMO19490 fuer Stripe-Simulation eingerichtet; kein echter Zahlungstransport.
RaiseNow-Hub-Eingaenge samt Signatur und separater Fassade nachgefuehrt,
20 abschliessende native Rollbackchecks bestanden. Bexio-/ERPNext-Bestand erhalten,
Stage/PROD unveraendert. App-Quellstand benoetigt
neuen Build. Configcache-Freischaltung faellt bei Neuaufbau auf aus zurueck.
[Umfang, Tests, Sicherung und Rueckweg](CLUBUNIO-INTEGRATION-PLATFORM-DEV-20261206.md).

## App-only account registration correction: 20261205 (active)

Operator clarification supersedes direct realm self-registration. Keep passkeys,
email verification and existing Keycloak password recovery; register through the
App and explicitly approve inactive accounts/rights in the backend. Adapter,
idempotent claims and native pilot-aware packages active. Stage/PROD copies:
33 checks each,352/353 native tables unchanged, no fixture provider calls/mail.
Existing service credentials authenticated with a read-only lookup; no new grants.
PROD gate e750f1309756482d8f558390f8607a67 activated,273 preservation checks and
repeat0writes, schema192 unchanged. Four live DE/EN frontdoors passed. Wrong FPM
unit stopped the first apply; exact candidate/configuration verified before the
unchanged permit was recovered and the full gate repeated. No live delta.
[Scope, acceptance and bounded recovery](CLUBUNIO-APP-REGISTRATION-CORRECTION-20261205.md).

## Keycloak self-registration and passkeys: 20261205

Historical intermediate state: direct self-registration was subsequently disabled;
the approved App-only process and current acceptance are documented above.

Explicitly approved shared-realm change for Stage/PROD and DEV: identity creation,
verified email and passkeys. No email-based takeover of existing ClubUnio accounts
or automatic member/parent/admin grants. App biometric opt-in remains per device
and origin; no native build or store publication.17 identity preservation checks,
273 PROD import-contract checks, unchanged schema192 and repeat0writes passed.
Stage/PROD login and registration forms verified in DE/EN; no test accounts/mail.
Initial wrong policy-attribute check aborted, exact unchanged import permit
restored after full verification, then corrected policy rehearsed and gated again.
General delivery hold remains active; existing data, factors and rights preserved.
[Release, boundaries, evidence and scoped recovery](CLUBUNIO-IDENTITY-REGISTRATION-PASSKEYS-20261205.md).

## Prelaunch delivery hold and PROD billing checks: 20261204

Central mail/push/Keycloak invitation hold deployed to DEV/Stage/PROD with22
read-only runtime checks each and HTTPS200. No ENV/cache migration or automatic
date activation; earliest manual delivery release10 December2026 after queue review.
PROD receives local contribution/invoice audit, confirmed drafts and an empty
transfer ledger with restricted app grants. Migration192,55 native rollback
checks,273 import-contract preservation checks and repeat0writes passed.
Real PROD Bexio transfers remain disabled. No live source merge or real messages.
Encrypted verified backup, ACL-preserving source variants and exact wrapper pins.
[Delivery hold](CLUBUNIO-MESSAGE-DELIVERY-20261204.md),
[PROD evidence, corrected pre-DDL failure and verified recovery](CLUBUNIO-AGENT-BILLING-PROD-20261204.md).

Direct Apple Wallet and Meta transports are held too; PROD subcontact comparison
now included. Android0.1.0(29) is available to the existing internal group; DEV/Stage
catalogs updated. Public release and active PROD app catalog unchanged.
[Android release evidence](https://github.com/davide-peixoto/clubunio_mobile/blob/main/docs/REGRESSION-ANDROID29-20261204.md).

## Owner ERPNext customer/support: 20261204

Three additive native tables store customer links, Issue links and explicitly
published replies. Existing club tickets, original conversations and historical
Zammad handoff data remain intact. Only approved platform escalations leave the
club boundary. Separate Owner API role excludes finance and reply publication.
Fresh PostgreSQL and native ERPNext restore rehearsals passed. PROD installed via
the SVS wrapper:272 preservation checks, no conflicts/repeat writes, approved
schema migration191. Real API4checks, dedicated worker and HTTPS200 passed.
DEV/Stage not deployed. Release gate,
runtime acceptance and rollback details:
[Owner ERPNext support](CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md).

## Applicant app onboarding: 20261204

Additive `registration_applicant_invitations` and historical process completion
deployed to DEV/Stage/PROD:69/162/96 applications,55/112/73 accepted cases closed.
Original registrations, accounts, rights and documents preserved. No historical
bulk invitation or automatic email linking; no new accounts or delivery.
Process enabled; invitation/message delivery disabled independently. Native
PostgreSQL/copy/replay and PROD gate passed; real controlled invitation and device
acceptance remain pending before any delivery approval.
[Migration, activation and rollback](CLUBUNIO-REGISTRATION-APP-ONBOARDING-20261204.md).

## Restabnahme U18/Finanzfreigabe/Datenschutz: Lauf20261204

Stage:40 native Aufnahme-/Lizenz-/Beitragschecks und26 Datenschutzchecks mit
vollstaendigem Rollback, keine dauerhaften Testdatensaetze oder echter Versand.
Keine DDL, kein Quellimport, kein Runtime-Deployment; DEV/PROD unveraendert.
Elternfreigabe ist keine Mitgliedschaftsfreigabe, geschlossenes Datenschutz-
Supportticket ist keine Kontoloeschung. Diese Grenzen bei Migration beibehalten.
[Fachmatrix, Rollbacknachweis und verbleibende Sicht-/Geraeteabnahme](CLUBUNIO-REMAINING-QA-20261204.md).

## Isolierte Browser-QA-Mandanten: Lauf20261204

Explizit freigegebene synthetische Mandanten auf Stage/PROD, keine DDL und kein
neuer Quellabzug. Privater Backup-/Restore-/Erhaltungstest vor Vorbereitung und
Stilllegung; PROD ueber den verbindlichen Releasegate. Echte Vereine und DEV
unveraendert. Testkonten anschliessend deaktivieren, Sitzungen widerrufen,
temporaere Web-Subject-/Vertreterzuordnung entfernen und Versandreste pruefen.
QA-Historie erhalten, niemals als reale Migrationsdaten weiterverwenden.
[Ergebnisse, offene Abnahmegrenzen, Isolation und Rueckweg](CLUBUNIO-BROWSER-QA-20261204.md).

## Rollen-MFA: Stage-/PROD-Konfigurationsrelease (03.12.2026)

Keine DDL oder Altdatenmigration. Exakte native Portalbedingung und ein
dauerhaftes Rollen-MFA-Flag; Aufnahme-/Datenschutzmigrationen bereits vorhanden.
Stage vor PROD, verschluesselte Rueckwegsicherung, je29 native Checks und
PROD-Gate268 Erhaltungschecks,0Wiederholungsschreibvorgaenge bestanden.
[Instanznachweise, noch offene Abnahmen und Rueckweg](CLUBUNIO-ROLE-MFA-STAGE-PROD-20261203.md).

## Materialhistorie: Mengen erst nach Inventurbestaetigung (03.12.2026)

Eigenstaendiger Read-only-Abgleich auf DEV, Stage und dem datenreicheren PROD.
Historische Unterschrift nicht mit heutigem Bestand gleichsetzen; Testbelege
ausschliessen, offene Quittungen und aktuelle Verwahrung getrennt klaeren.
Private Einzelfallliste erstellt; noch keine Mengenmigration oder Deployments.
[Instanzzahlen, Nachweise und verbindliche Fortsetzung](CLUBUNIO-MATERIAL-HISTORY-20261203.md).

## Vereinsmodule: Designprüfung ohne Migration (01.12.2026)

Reines Zwei-Dateien-Webdelta auf DEV: mobile Planungskonflikte einspaltig und
Cacheversion erhöht. Keine Tabellen, Fachdaten oder Rechte verändert.
Rückweg über native Dateisicherung, keine Datenrückmigration. Stage/PROD unverändert.
[Prüfumfang und Betriebsnachweis](CLUBUNIO-MODULE-DESIGN-REVIEW-20261201.md).

## Keycloak-Einladungen sieben Tage (01.12.2026)

Admin-Aktionslinks im Realm clubunio auf sieben Tage gesetzt; angeforderten
Aktivierungslink erneut versendet. DEV-Gateway auf 604800 Sekunden angepasst,
vier Tests bestanden; keine Datenmigration.
[Selbst erneut senden, Prüfung und Rückweg](CLUBUNIO-KEYCLOAK.md).

## Bexio Stage/PROD schema rollout (30.11.2026)

Both 2026_11_28 contact/import migrations installed as PostgreSQL owner in
clubunio_stage and clubunio_prod. Full encrypted dumps decoded and pg_restore-
validated before DDL. New runtime grants remain SELECT/INSERT/UPDATE and sequence
usage; no role or member reassignment, snapshot change or source data refresh.
Twelve native rollback checks per target. Private configuration/provider selection
preserved. Neither target received DEV secrets or default Bexio user/owner IDs.
Stage has no selected Bexio tenant; PROD lacks independent client configuration.
External execution stays disabled pending configuration/provider acceptance.
Profile-photo approval, campaign scheduling and PROD office fix cff591af retained.

## Bexio member/invoice DEV rollout (29.11.2026)

Both 2026_11_28 migrations applied transactionally to clubunio_dev as postgres;
runtime gets only SELECT/INSERT/UPDATE and sequence usage on the new tables.
Encrypted full DEV dump decoded and pg_restore-readable before DDL. Existing
tenant/member rows were not refreshed or reassigned. Native rollback checks
verify tenant FKs, durable capture, ownership/PDF guards and seasonal history.

DEV-only setting adjustment: existing BEXIO_USER_ID matched to authenticated
sandbox user and its inactive parameter flag enabled; missing BEXIO_OWNER_ID
created from that SAME verified user, encrypted and audited. No role grant.
Live country response uses iso_3166_alpha2; support both this and the documented
iso3166_alpha2, rejecting conflicts and never guessing from a country name.
Source mapping retains clubunio on the Pi; snapshots, Stage and PROD unchanged.
Sandbox invoice assignments that conflict with imported IDs are retained as
attention, not overwritten. See CLUBUNIO-BEXIO-MEMBER-INVOICES.md and evidence.

## Communication regression follow-up (28.11.2026)

Test-only correction for independent UI/chat language policies and provider-bound
AI caches. No DDL, data, credential, consent or runtime migration. Existing
member/invoice release acceptance gates remain unchanged. See
CLUBUNIO-CHAT-TRANSLATION-LANGUAGES.md for synthetic verification.

## Member contacts and invoice mirrors (28.11.2026)

Two additive migrations prepared: encrypted contact operations and
connection-bound invoice import cursor/run/ownership metadata. Member/contact
identity remains based on legacy ID/member number, not remapped native IDs.
Historical invoices have no inferred season. Existing native links and parent
access remain unchanged; no automatic contact mass synchronization on import.
Owner-role DDL and a non-destructive rollback are documented; PostgreSQL/provider
acceptance and per-instance activation are still pending. No live data refreshed.
[Migration, verification and rollback](CLUBUNIO-BEXIO-MEMBER-INVOICES.md).

## Google Drive Backup am 26.11.2026

Zusätzliches verschlüsseltes Offsite-Ziel aktiv; vollständige Wiederherstellung von DEV, Stage, PROD und Keycloak direkt aus Google Drive bestanden. Keine Anwendungs-/Datenmigration. OAuth-Produktionsfreigabe und frische Autorisierung für dauerhaften Betrieb noch offen; Details im [Sicherheitsrelease](CLUBUNIO-SECURITY-RELEASE-20261125.md).


## Releaseabgleich ohne Fachmigration (26.11.2026)

Gemeinsame 32 Runtime-Dateien auf DEV, Stage und PROD nachgefuehrt. Keine
Schema-/Bestands-/Rechteaenderung. Synthetische Abnahme nur mit Rollback und
gesperrtem Versand. Geschuetzte Login-/Azure-/Importvarianten bleiben erhalten.
[Paket, Pruefungen und Rueckweg](CLUBUNIO-ALIGNMENT-20261126.md).

## DEV-PostgreSQL im täglichen Backup (25.11.2026)

`clubunio_dev` zusätzlich in den verschlüsselten Tagesjob aufgenommen; keine Schemaänderung oder DEV-App-Auslieferung. Vier Datenbanken (DEV, Stage, PROD, Keycloak), täglich 01:20 UTC. Wiederherstellung und manuelle externe Kopie siehe [Abnahme](CLUBUNIO-SECURITY-RELEASE-20261125.md).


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

## DEV: Keycloak-Vorlagenkorrektur ohne Fachmigration (25.11.2026)

CSS-v9/JS-v8 und DEV-Theme-Properties aktualisiert; keine Schema-/Datenmigration.
Sicherung vor Änderung vorhanden; Stage-/PROD-Ressourcen unverändert geprüft.
[Abnahmegrenzen und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).


## Keycloak Stage/PROD: Promotion ohne Fachmigration (25.11.2026)

Nur stabiles Theme-CSS und zwei Properties-Dateien geändert. Bestehendes
JS-v6/Branding sowie Client-/Realm-Regeln erhalten; keine Schema-/Datenmigration.
Stabile Themes unabhängig von DEV; Ressourcenzuordnung mit SHA-256 versioniert.
[Abnahme, Sicherung und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Eckenanimation ohne Fachmigration (25.11.2026)

CSS-v7 in zwei DEV-Login-Themes aktiviert; bestehendes v6-JavaScript bleibt.
Keine Daten-, Rechte- oder Schemaänderung. Stage/PROD unverändert.
[Prüfung, Sicherung und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## Clubhaus (24.11.2026, nur DEV)

Sieben additive Tabellen, private PDF-Speicherung und zusätzliche Rechte ohne
bestehende Rollen zu ändern. Owner-Migration nach verschlüsselter Sicherung,
Website-Ausgabe standardmäßig aus. 17 PostgreSQL-Prüfungen mit Rollback.
App-Build/Geräteabnahme und Website-Konsum separat erforderlich.
25.11.: UI-Korrektur `20261125-clubunio-clubhouse-ui-v1` ohne Schema-/Datenänderung;
View-Cache erneuert, Rückweg auf Clubhaus-v2 ohne Datenrücksetzung.
25.11.: Stage/PROD mit sieben additiven Clubhaus-Tabellen und minimalen Runtime-
Rechten migriert; vollständige verschlüsselte Sicherungen isoliert wiederhergestellt.
Je 17 Fach-, acht DE/EN-Render- und sieben HTTPS-Prüfungen bestanden. Keine
Benutzer-/Profilübernahme oder Auffrischung, öffentliche Ausgabe aus, DEV erhalten.
[Fachregeln und Rückweg](CLUBUNIO-CLUBHOUSE.md).

## DEV: SFV-Nachführung ohne Garderobenverlust (24.11.2026)

Release `20261124-clubunio-daily-v2` auf Basis von `daily-v1`; keine Migration.
SFV-Spiel über stabile Zuordnung aktualisieren statt löschen/neu anlegen.
Lokale Garderoben, Seiten, Bemerkungen und Sichtbarkeit bleiben unverändert.
Spiel und Kalenderänderung liegen unter derselben Mandantensperre/Transaktion.
42 lokale Tests / 561 Assertions und 17 native DEV-Prüfungen bestanden;
37 Runtime-Dateien per SHA-256 geprüft. Keine echten Spieldaten für die Abnahme
verändert. Direkter Rückweg auf `daily-v1` ohne Datenrücksetzung.
[Details und fachliche Abgrenzung](CLUBUNIO-DAILY-WORKFLOWS.md).

## DEV: Keycloak-Glasdesign ohne Fachmigration (24.11.2026)

Zwei neue geerbte Login-Themes und ein lokaler React-Build auf dem
Identitätsdienst installiert, drei DEV-Client-Theme-Felder angepasst.
v6 enthält automatische OTP-Bestätigung und hält Login-/OTP-Ladezustände bis
zur Antwort/Weiterleitung aktiv. Paste/Autofill und Mehrfachschutz erhalten. Keine Datenübernahme und keine Schemaänderung.
Stage-/PROD-Themes und Authentifizierungsregeln unverändert. Social Login benötigt Registrierungen;
SSO benötigt gesonderten Flow-/Backend-Release, nicht bloß Tokenweitergabe.
[Abnahme, offene Schritte und Client-Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: vereinfachte Alltagsabläufe einschließlich SFV (24.11.2026)

Release `20261124-clubunio-daily-v1` nutzt die vorhandenen Work-Hub- und
Fachtabellen. Keine Schemaänderung, keine Datenübernahme, kein Owner-Eingriff.
37 Runtime-Dateien per Hash geprüft; atomarer Releasewechsel mit unveränderter
Konfiguration und gemeinsamer privater Ablage. Rückweg auf Work Hub v3 ohne
Datenrücksetzung. Neue Aufgaben und Entwürfe bleiben dort zugänglich.
SFV-API-/Hintergrundabrufvertrag erhalten; automatische Übernahme nur im Backend.
69 lokale Tests / 874 Assertions und 39 isolierte native DEV-Prüfungen bestanden.
[Browserabnahme, offene Kameraprüfung und Betrieb](CLUBUNIO-DAILY-WORKFLOWS.md).

## DEV: additive Alltagspakete (24.11.2026)

`2026_11_24_010000_work_hub` als Owner atomar mit Ledger nur in
`clubunio_dev` angewendet: `workspace_tasks`, `workspace_task_events`,
`chat_mentions`, `workspace_capture_commands`. Zusammengesetzte Mandanten-
Fremdschlüssel, verschlüsselte Aufgabeninhalte und begrenzte App-Rechte.
Keine bestehenden Daten/Profile verändert. Verschlüsselter vollständiger
Owner-Dump zuvor vollständig gelesen. Release `20261124-clubunio-work-hub-v3`;
Rückweg auf persönliche Arbeitsabläufe v4, neue Tabellen/Daten dabei erhalten.
Angemeldete Desktop-/Mobilabnahme erfolgt; v3 korrigiert den Konfliktbutton,
keine weitere Migration. Neue Compilerprüfung verhindert unübersetzte
Blade-Direktiven in Clientaktionen.
[Details und Nachweise](CLUBUNIO-WORK-HUB.md).

## DEV-Browserkorrekturen: persönliche Arbeitsabläufe v4 (24.11.2026)

Aktiv `20261124-clubunio-personal-workflows-v4`, keine zusätzliche Migration.
Neue Seiten im Hauptmenü, Spesen-Schnellaktion auf bestehendes Tabellenformular,
stabiler Favoritenbereich, mobile Umbrüche/Vorschaufokus und sortierte Konflikte.
Chrome/Desktop und responsive Handyansicht abgenommen. Testfavorit und Suche
zurückgesetzt; keine bestehenden Belege, Freigaben, Zahlungen oder Termine
geändert. Der Verlauf enthält weiterhin erlaubte besuchte Dossiers.
Fachlicher Rückweg bleibt `20261124-clubunio-module-workspaces-v1`.
[Abnahme](CLUBUNIO-PERSONAL-WORKFLOWS.md).

## DEV: persönlicher Arbeitsbereich und Freigabezentrale (24.11.2026)

Release `20261124-clubunio-personal-workflows-v1`, Vorgänger/Rollback
`20261124-clubunio-module-workspaces-v1`. Keine Migration. Persönliche Ablage
in bestehender `saved_views`-Tabelle (`workspace/personal`), verschlüsselt,
getrennt nach Benutzer/Verein. Der Vorgänger ignoriert diese zusätzlichen Zeilen.
Neue Filament-Seiten mit aktualisiertem Route-Cache. Keine Bankzahlungen,
Betriebsumstellung oder Stage-/PROD-Änderung. Profil-, Mandanten- und
Versionsgrenzen sowie synthetischer Einzelentscheid auf DEV geprüft.
[Umfang und Rückweg](CLUBUNIO-PERSONAL-WORKFLOWS.md).

## DEV-Designpaket: sechs Arbeitsansichten (24.11.2026)

Release `20261124-clubunio-module-workspaces-v1`; keine DB-Migration und keine
neuen Parameter. Alle sechs Pakete folgen React Ja/Nein und vorhandenen
Mandantenfarben. Serverabnahme in DE/EN und beiden Modi, synthetische
Trainings-/Kampagnendaten zurückgerollt; keine Fachaktionen ausgelöst.
Social-Dateiantworten unterstützen wieder gestreamte Grafikvorschauen.
Rollback: `20261124-clubunio-backend-theme-v5` aktivieren und PHP-FPM neu laden.
Stage/PROD unverändert. [Umfang/Tests](CLUBUNIO-MODULE-WORKSPACES.md).

## Gemeinsames Backend-Theme – 24.11.2026

DEV v5 bindet das bestehende Vereinsdesign an Backend-Komponenten, Dashboard,
Navigation und Planung. Keine neue Konfiguration oder Schema-Migration;
Prüf-Farbwerte zurückgerollt. Stage/PROD unverändert. Spätere Übernahme mit
Design-/Logo-/Rechteprüfung im Zielverein. Rückweg React Nein oder vorige
DEV-Basis `20261124-clubunio-navigation-motion-v3`.
[Umfang und Abnahme](CLUBUNIO-BACKEND-THEME.md).

## Navigationsbewegung – 24.11.2026

DEV: migrationsfreies CSS-/React-Delta auf `20261124-clubunio-navigation-motion-v3`.
Keine Parameter- oder Fachdatenänderung, Stage/PROD unverändert. Rückweg:
React Nein oder vorheriges Release `20261124-clubunio-react-menu-v3`.
[Browserabnahme und Bewegungseinstellung](CLUBUNIO-REACT-UI.md).

## Menübereinigung – 24.11.2026

DEV v3 entfernt die doppelte Suchlupe bei aktivierter React-Menüsuche.
Reines View-/JS-Delta, keine Parameter-, Schema- oder Fachdatenänderung.
Stage/PROD unverändert; vorheriges DEV-Release React-Menü v2 bleibt Rückweg.

## Zentraler React-Parameter und Menü – 24.11.2026

DEV: vorhandene tenant_settings um `general / REACT_ENABLED` für SV Sissach
mit Ja ergänzt und auditiert; keine Schema-Migration. Alte Einzelgates und
Sitzungsschalter abgelöst. Ja/Nein gilt für alle UI-Pakete je Verein; fehlend
bedeutet Nein. Stage/PROD unverändert. Spätere Übernahme benötigt explizite
Parameteranlage im jeweiligen Zielverein und erneute Browserabnahme.
[Bedienung und Rückweg](CLUBUNIO-REACT-UI.md).

## DEV-Planungsoberfläche – 24.11.2026

Teamplanung: reine Oberflächenauslieferung ohne Schema- oder Datenmigration.
DEV-Gate aktiv; Stage/PROD unverändert. Vor einer späteren Übernahme die
DE/EN-, Berechtigungs- und Browserprüfungen im Zielsystem wiederholen.
Klassische Darstellung und Gate bleiben als Rückweg erhalten.
[Release und Abnahme](CLUBUNIO-TEAM-PLANNING-UI.md).

## Veo-Aufnahmeplanung

Additive Migration `2026_11_13_002100_veo_recording_plan.php` für Kamera- und Mannschaftszuordnungen. Rückweg über den vorigen Web-Release mit Erhalt der Konfiguration. [Migration und Abnahme](CLUBUNIO-VEO.md).

## Sichere Anmeldung: Passkey und Authenticator

Additive Migration `2026_11_13_001000_account_security`: drei Tabellen fuer
Anmeldefaktoren und App-Kopplung, ein optionaler Sitzungsnachweis. Kein Backfill
und kein Aendern bestehender Konten. Ablauf, Grenzen und Abnahme:
[Sichere Anmeldung](CLUBUNIO-ACCOUNT-SECURITY.md).
DEV und Stage: Erst-Einrichtung verpflichtend fuer ab dem jeweiligen
Aktivierungszeitpunkt angelegte Konten; kein Reset und kein Import des Altbestands.

## Social Media Ladezeit (13.11.2026)

Nur Code und gebuendelte Browserassets. Keine Schemamigration, kein Import,
kein Backfill. [DEV-Abnahme und Rueckweg](CLUBUNIO-SOCIAL-PERFORMANCE.md).

## Social Media V1 (13.11.2026)

Sechs additive Tabellen fuer Medien, Vorlagenversionen, bestaetigte Resultate,
Beitraege und getrennte Meta-Testzustellungen. Kein Import und keine Aenderung
an Wettkaempfen oder Profilzuordnungen. [Migration und Rueckweg](CLUBUNIO-SOCIAL-STUDIO.md).

## Stage-Erstimport SV Sissach (09.11.2026)

Eigener leerer Zielbestand `clubunio_stage` auf dem VPS. Aktueller lesender
PHPMaker-PROD-Snapshot, gepruefter Aufbau mit neuem Mandanten und bestehenden
Fachimporten in Reihenfolge. Kein Refresh von ClubUnio DEV, kein Cutover und
keine Aktivierung uebernommener Logins oder Provider. Vorgehen, Abnahme,
Wiederanlauf und offene Voraussetzungen: [Stage-Erstimport](CLUBUNIO-STAGE-MIGRATION.md).

10.11.2026: Mandant auf Stage aus demselben verifizierten Snapshot erfolgreich
aufgebaut und nach Commit lesend geprueft. 117 Migrationen, elf Fachimporte,
keine neuen PROD-Abzuege. 14 historische Spesen-/Teamsaison-Konflikte auf Stage
nach Legacy-ID-Abgleich, Rollback-Test und separater Freigabe korrigiert.
Belegsaison und 191 Positionen unveraendert, 0 Restkonflikte. DEV/PROD unveraendert.

## Sportneutrale Anlagen und Trainingszeiten (09.11.2026)

Additive Migration000100 fuer Planungsmodus und Anlagentyp am 09.11.2026
nach verifizierter verschluesselter Sicherung auf ClubUnio DEV angewendet.
Bestehende Vereine bleiben im bisherigen Modus; SV Sissach ist vor Umstellung
geschuetzt, fuenf Datenbestaende blieben unveraendert.
Neue Vereine nutzen Anlagen-ID und aktive Trainingsperiode, auch fuer
Fussball in der Winterhalle. Vorgehen, Pruefung und Rueckweg:
[Sportneutrale Anlagen](CLUBUNIO-SPORT-NEUTRAL-FACILITIES.md). Kein
PHPMaker-/App-Release. Angemeldeter Test mit separatem Verein folgt.

## Mandantenspeicher und Logo-Upload (07.11.2026)

Auf ClubUnio DEV bereitgestellt: Azure Blob, AWS S3, Google Workspace Shared Drive, OneDrive
for Business/SharePoint und privater ClubUnio-Datentraeger pro Verein. Neue
Dokumentreferenzen halten ihr Profil fest; SVS-Bestandsdateien bleiben
unveraendert. Migrationen000100/000200 wurden nach verifizierter verschluesselter
Sicherung atomar auf ClubUnio DEV angewendet; alle Storage-Flags bleiben aus.
Logo-Upload im Vereinsdesign ist aktiv. Echte Providerabnahme,
Betreiberfreigabe und Abrechnung bleiben getrennt. Freigabe- und Rueckweg:
`CLUBUNIO-TENANT-STORAGE.md`. PHPMaker DEV/PROD unveraendert.

## Synthetischer Modellvergleich (06.11.2026)

Reine lokale API-Abnahme ohne Migration oder Deployment: GPT-5.4 mini und
GPT-6.1 Sol auf identischen DE/EN-Backoffice-Faellen, jeweils36 Aufgaben.
Nach dokumentierter Korrektur dreier rein sprachlicher Fehlwertungen beide36/36;
Median2.214s/4.290s, gemessene Usage-KostenUSD0.041271/0.044234 bei starkem Cache.
Keine Mitgliederdaten, Fachaktionen, Rollen- oder Providerflag-Aenderungen.
Bestehendes DEV/PROD und ClubUnio-Laufzeit unveraendert. Rohdaten bleiben privat;
Methode, Grenzen, Pilotkosten und Empfehlung: `CLUBUNIO-ASSISTANT-BENCHMARK.md`.

## Backoffice-Assistent (06.11.2026)

Drei additive Tabellen fuer verschluesselte Gespraeche, Kostenreservierungen und
bestaetigte Aktionen: Migration `2026_11_06_000100_backoffice_assistant`.
Keine Uebernahme alter Chats, keine Anpassung bestehender Benutzerrechte oder
Fachdaten. Nur Admin/Geschaeftsstelle, keine Simulation. Tagesbericht lokal;
externe KI bleibt bis Datenschutzfreigabe deaktiviert. Sieben begrenzte
Fachaktionen nutzen bestehende Services mit Vorschau, Revisionspruefung und
Einmalausfuehrung. Mehrstufige Abfragen bereiten nur einzelne Bestaetigungen vor.
Release-/Backup-/Rueckweg, Datenschutzgrenzen und Abnahme:
`CLUBUNIO-ASSISTANT.md`. PHPMaker DEV/PROD bleiben unveraendert.

ClubUnio-Release `20261106-clubunio-assistant-v1` aktiviert; vorheriges Release
`20261105-clubunio-planning-detail-loading` bleibt fuer Rollback erhalten.
Manifest: `a6e1cbf14bfdb7a00f80a12db2ac0f87f184d01cd0c803dd65efcc1803a3460c`.
Verschluesselte Sicherung vor Migration: `shared/assistant-backups/` mit
Decrypt-/Hash-Pruefung und unveraenderten Eltern-/Berechtigungsdaten.
173 Tests/3155 Assertions, 2806 DE/EN-Schluessel und lesender Servercheck gruen.
Purge-Vorschau: 0; keine Fachbuchungen, kein externer KI-Aufruf. Angemeldete
Desktop-/Mobile-Sichtpruefung wegen abgelaufener Browsersitzung offen.
Live-Provider und vollstaendiger Mehrprozess-Racetest bleiben Aktivierungsgates.

## Drittel und Viertel bei Platzbelegungen (05.11.2026)

Additive Konfiguration von 21 Teilflaechen fuer die drei aktiven SVS-Plaetze,
keine Schema- oder Codeumstellung. Bestehende Belegungen und Halbplatz-Default
unveraendert. Wiederholbarer Helper mit Vorschau, Rollbacktest, verschluesselter
Sicherung, Audit und Dublettenpruefung; bei spaeteren Importen IDs/Referenzen
erhalten. Web/App lesen die DE/EN-Auswahl dynamisch. Nachweis und Rueckweg:
CLUBUNIO-PITCH-FRACTIONS.md. PHPMaker DEV/PROD unveraendert.

## Dashboard fuer offene Reservierungsanfragen (05.11.2026)

Bus- und Platzanfragen lesend im Admin-/Office-Dashboard mit Anzahl,
seitenweiser Liste und Links zur bestehenden Genehmigung. Keine Schema-/
Datenmigration, Importwiederholung, Status- oder Rechteaenderung. Bestehende
Anfragen und Mandantenzuordnung bei spaeteren Uebernahmen erhalten. Rueckweg
per vorherigem Code ohne Datenreset. Nachweise und Release:
CLUBUNIO-DASHBOARD-RESERVATIONS.md. PHPMaker DEV/PROD unveraendert.

## Datumsunabhaengige Platzanfragen (05.11.2026)

Additiver GET-Endpunkt fuer die App-Anfragebox, ohne Datenmigration oder
Rechtezuordnung. Trainer/TL lesen eigene Anfragen ab heute, Admin/Backoffice
auch Historie mit Statusfilter. App nutzt seitenweises Nachladen unabhaengig
vom Kalenderdatum. Bestehende POST-Anfragen und Entscheidungspruefungen bleiben
erhalten; keine Benachrichtigung beim Lesen. Release/Rueckweg und Testnachweise:
CLUBUNIO-PITCH-REQUEST-INBOX-RELEASE.md. PHPMaker DEV/PROD unveraendert.

## App-Anlagenstatus und fixierte Zeitachse (05.11.2026)

Keine Datenmigration, Profilzuordnung oder Importwiederholung. Persoenlicher
Anlagen-Lesezugriff und Modulantwort werden vereinheitlicht; Aenderungsrechte
bleiben separat. App-Einstieg zeigt zuerst Offen/Gesperrt, Kalender/Anfragen oben;
Zeitachse beim horizontalen Scrollen fixiert. App-Commit baae0db braucht ein neues
installiertes Testbuild. ClubUnio-Backenddelta/Rueckweg und Abnahme separat in
CLUBUNIO-FACILITIES-STATUS-RELEASE.md. PHPMaker DEV/PROD bleiben unveraendert.

## Firebase-Credentials vorbereiten (05.11.2026)

Keine DB-/Datenmigration. Externe private Serviceaccountdatei unter /etc/clubunio
und explizite iOS-Appregistry in releaseprivater Konfiguration. Bei Folge-Releases
erhalten, nie importieren oder in Pakete aufnehmen. Zustellung bleibt deaktiviert.
Vorherige Konfiguration privat gesichert; Rueckweg und Abnahmegrenzen:
CLUBUNIO-FIREBASE-CREDENTIALS.md. PHPMaker DEV/PROD unveraendert.

## Platzplanung: Options- und Darstellungsnachlauf (05.11.2026)

Keine Datenmigration oder Importwiederholung. Mannschaftsoptionen benutzen
die bestehende aktuelle Saisonkonfiguration; historische Termine und
Schreibautorisierung unveraendert. Nur ClubUnio-Code/Caches, Native-Pitch-Flag
erhalten, Providerflags geschlossen. Rueckweg ohne Datenreset und Nachweise:
CLUBUNIO-PITCH-USABILITY.md. PHPMaker DEV/PROD unveraendert.

## Native Platzplanungsfreigabe (05.11.2026)

Nur ClubUnio-Releasekonfiguration: Native Pitch aktiviert auf bestehendem
Schema001500-001800 und unveraenderten Berechtigungen. Kein erneuter Import,
keine Halbplatzkorrektur wiederholen, kein Provider-/Push-/Mailenable.
Vorheriger Release behaelt geschlossenen Schalter als Code-/Konfigurationsrueckweg;
zwischenzeitliche Anfragen und Replayledger nie durch einen Rollback loeschen.
[Abnahme und Migrationsgrenzen](CLUBUNIO-NATIVE-PITCH-ACTIVATION.md).

## Halbplatzstandard fuer Trainings (05.11.2026)

Neue Wochenvorlagen/Saisonplanung verwenden halbe Teilflaechen. Freigegebene
Bestandskorrektur fuer SV Sissach:95 platzgebundene Trainings mit A/B-Haelften,
553 fehlende Platzangaben unveraendert. Kein Schema-/Legacy-Import. Vor Apply
Snapshot/verschluesselte Sicherung, Revision und Audit; keine Nachrichten.
Bei spaeteren Importen native Teilflaechen erhalten und nicht durch null aus
Altquellen ersetzen. Korrektur nicht blind erneut ausfuehren. Nachweis/Rueckweg:
[Trainingshaelften](CLUBUNIO-TRAINING-HALVES.md).

## Gemeinsamer App-/Webchat (04.11.2026)

Code-only-Erweiterung auf bestehenden chat_*/mobile_*-Tabellen: keine neue
Migration, keine Nachrichtenkopie und kein Reset bestehender Lesestaende.
Neue Modulfunktionen sind Katalogeintraege; keine bestehenden access_profiles,
Benutzer-/Mandantenzuordnungen oder ENV-/Providerwerte automatisch aendern.
Websession mit festem Kontext-Snapshot, fachliche Chatdienste samt transaktionalem
Push-Ausgang wiederverwenden. Neuer Code kann durch vorherigen Release ersetzt
werden; neu erfasste Nachrichten bleiben dabei erhalten und in der App sichtbar.
Spezifikation/Tests/Rueckweg: [Webchat-Release](CLUBUNIO-WEB-CHAT-RELEASE.md).
PHPMaker DEV/PROD und echte FCM-/Mailzustellung sind nicht Teil dieses Releases.

## Platzbelegung und Trainingsspielanfragen (04.11.2026)

Gezieltes Paket001500-001800: Belegung/Teilflaechen, Ereignisse und DE/EN-Vorlagen,
optionale Wochenvorlagen-Teilflaeche sowie Antrags-Idempotenz. Keine automatische
Bestandszuordnung oder Rechtevergabe. Sicherung, Eltern-/Ledgervergleich und
Code-Rollback mit erhaltener additiver Historie sind verbindlich.
Plan: [Platzplanung](CLUBUNIO-PITCH-PLANNING.md),
[Integrationsstand und offene Abnahme](CLUBUNIO-PITCH-FOLLOWUP.md),
[gezieltes Releaseverfahren](CLUBUNIO-PITCH-RELEASE.md).
Echte Push-Zustellung und angemeldete Sichtpruefung noch nicht abgenommen.

## DE/EN Fachoberflaechen und Sprachvarianten (04.11.2026)

Historische514 Beschriftungen sowie Fachdialoge/Ansichten/Fehlertexte nachgezogen.
Migration001300 fuehrt ausschliesslich mandantenbezogene Lookup-Anzeigetexte ein;
Quell-IDs, Statusregeln und Farben bleiben original. Migration001400 ergaenzt nur
fehlende Nachrichtensprachen und Revisionen, niemals individuelle Bestandstexte.
Verschluesselte Sicherung und unveraenderte Bestandszeilen werden vor/nach dem
gezielten Lauf geprueft. Keine Sammelmigration oder Datenauffrischung.
Rueckweg: vorheriger Code, additive Sprachdaten erhalten. Test-/Release-Nachweis
und Fallbackregeln: CLUBUNIO-LANGUAGE-COMPLETION.md. PHPMaker DEV/PROD unveraendert.

## DE-/EN-Sprachbasis (04.11.2026)

Additive Migration001200: persoenliche bevorzugte Sprache und Vereinssprache,
keine Bestandsrechte/-daten neu importieren. DE bleibt Standard, EN waehlbar.
Kataloge und verbindliche Pflegepruefung fuer aktivierte Sprachen eingefuehrt.
Bestandsuebersetzung noch NICHT vollstaendig: Rueckstand, Tests und Rueckweg
in CLUBUNIO-LANGUAGES.md. Sprachvarianten fuer Fachvorlagen/Lookups separat
migrieren; keine automatische Uebersetzung oder Provideraktionen.

## Parameterbereinigung und App-Profile (03.11.2026)

Gezielte Migrationen000092/000093: gepruefte Altparameter mit verschluesselter
Privatsicherung entfernen, erneuten Legacy-Import dieser Schluessel verhindern,
Modulkatalog und optionale App-Profilzuordnung ergaenzen. Bestehende Rollen und
Benutzerzuordnungen bleiben unveraendert. FCM sowie aktuelle Bexio-/SFV-/KI-Werte
erhalten; keine fremden ausstehenden Migrationen automatisch ausfuehren.
Allowlist, Wiederherstellung und Testgrenzen: CLUBUNIO-PARAMETER-MODERNIZATION.md.

## Verbindlich: Saison-IDs und freigegebene Bestandskorrekturen

Die folgenden Regeln gehoeren zur Datenmigration, nicht nur zum aktuellen
Release. Bestehendes PHPMaker DEV/PROD bleibt bis zu einer separat freigegebenen
Umstellung unveraendert. Keine automatische Auffrischung oder Neuuebernahme.

1. Original-IDs als legacy_id erhalten. Alle season_id-/team_season_id-FKs und
   Lookups auf die mandanteneigenen nativen ClubUnio-IDs aufloesen; niemals die
   Originalzahl ungeprueft in einen neuen Fremdschluessel kopieren.
2. general/SaisonID ist der uebernommene iniParameter-Wert und die massgebliche
   App-Auswahl, kein Datumsfallback: SV Sissach38 -> legacy_id38 -> interne id37
   (2026/2027). Diese interne37 ist kein allgemeiner Migrationsstandard; bei einer
   neuen Zieldatenbank das Mapping neu ermitteln. SFV-Saisonnummern bleiben extern.
3. Nach einer separat freigegebenen Uebernahme den READ-ONLY-Saisonreferenz-Audit
   ausfuehren: direkte FKs, Mandantentrennung, Quellreferenzen, Lookupbezeichnungen
   und abgeleitete Finanz-/Planungsverknuepfungen. Den verwendeten Quell-Snapshot
   und das Ergebnis festhalten; ein alter Snapshot belegt keine spaeteren Live-Daten.
4. Freigegebenes Datenbereinigungsdelta: Bei Original-Spesenbelegen102,133,224,294,
   319,337,369,371,374,375,376,419,420,502 ist die Belegsaison verbindlich richtig.
   Dieselbe Mannschaft muss in dieser Saison zugeordnet sein. Der unveraenderte
   Quell-Snapshot enthaelt die14 alten Widersprueche und darf sie bei einer
   spaeteren Migration nicht wieder einspielen. Ist die Quelle bereits bereinigt,
   nur verifizieren; keine doppelte Korrektur ausfuehren.
5. Vor jeder erforderlichen Wiederanwendung Original-Beleg-ID und TeamID auf das
   neue Ziel abbilden, genau eine passende TeamSaison verlangen, sichern und einen
   Rollbacktest ausfuehren. Das vorhandene Reparaturmanifest enthaelt native IDs
   der aktuellen Datenbank und darf NICHT blind auf eine neue DB angewendet werden.
6. Nur die Verknuepfung sowie Revision/Auditmetadaten aendern. Belegsaison,
   Mitglieder, Betraege, Positionen, Anhaenge, Zahlungs-/Bexio-Daten erhalten;
   keine Nachrichten, Provideraktionen oder echten Zahlungen ausloesen.
7. Abnahme: keine verwaisten/mandantenfremden Saison-FKs, keine unerklaerten
   Mappingabweichungen, keine Beleg-/Teamsaison-Widersprueche der14 Belege.
   Urspruengliche und korrigierte Nachweise getrennt erhalten. Ruecknahme nur
   gezielt nach Freigabe und Ist-Abgleich, nie durch kompletten Finanzdaten-Restore.

Nachweise: [urspruenglicher Audit](CLUBUNIO-SEASON-REFERENCE-AUDIT.md),
[Parameter und Finanzlookups](CLUBUNIO-MOBILE-FINANCE-SEASON.md),
[ausgefuehrte Korrektur mit Sicherung und Rueckweg](CLUBUNIO-EXPENSE-SEASON-CORRECTION.md).
Die Korrektur wurde03.11.2026 nur in ClubUnio ausgefuehrt:14 Auditereignisse,
191 unveraenderte Positionen,0 verbleibende Widersprueche. Urspruengliche und
nachgelagerte aggregierte JSON-Nachweise sind in den verlinkten Protokollen enthalten.

## Chronologischer Nachweis

03.11.2026 retired general parameters: migration000091 removes only general/
SommerWinter and StatusPlatz1/2/3 after verified private encrypted-row/audit
backup. SaisonID, SIGNAGE_PERIOD_ID and actual field availability stay intact.
Foundation import no longer recreates retired keys. Tests and reviewed restore:
CLUBUNIO-RETIRED-GENERAL-PARAMETERS.md. ClubUnio only, no legacy refresh.

03.11.2026 approved historical expense correction: receipt season retained;
fourteen same-team links moved to the corresponding TeamSeason only in ClubUnio.
Encrypted verified backup, revision/audit events;191 lines and financial fields
unchanged. No schema/legacy change. Preserve this approved delta on future imports;
never replay native IDs blindly. CLUBUNIO-EXPENSE-SEASON-CORRECTION.md.

03.11.2026 active training plan: move SIGNAGE_PERIOD_ID to general, preserving
native period ID and audit row. Admin lookup controls training-slot heading and
public signage; preview-only overrides remain isolated. Migration000090 only;
no legacy refresh, rights changes or PHPMaker deployment. See
CLUBUNIO-ACTIVE-TRAINING-PLAN.md for tests and targeted rollback.

03.11.2026 season-reference audit:23 fields/17 import groups/26746 comparisons
match the imported PROD snapshot, including dependent financial lines and451
planning participation pairs. Initial audit made no changes. The14 source financial
season/team inconsistencies were subsequently corrected in ClubUnio after explicit
approval; preserve the approved delta described above, not the obsolete source links.
Reproducible READ ONLY check and evidence: CLUBUNIO-SEASON-REFERENCE-AUDIT.md.

03.11.2026 general-setting lookups: explicit tenant-scoped choices, preserved
season legacy-ID contract, archived field/period settings no longer editable.
No schema/value/enabled changes; usage labels replace misleading active icon.
See CLUBUNIO-SETTING-LOOKUPS.md. No legacy DEV/PROD deployment.

03.11.2026 support acceptance: explicit opt-in for account19/tenant4 only,
audited via existing service. Other grants and all memberships compared unchanged.
Desktop/mobile simulation, blocked route and stop visually verified. Small
responsive support-form correction deployed; no schema/data import or legacy
DEV/PROD change. Details: CLUBUNIO-IMPERSONATION.md.

03.11.2026 App finance season: general/SaisonID replaces calendar selection.
Legacy season reference mapped tenant-locally to native ID; expenses, invoice
lists and dependent lookups share the SQL scope. No parameter/schema/data change.
Read routes only, no parallel expense-upload migration or write rollout.
CLUBUNIO-MOBILE-FINANCE-SEASON.md supersedes date-based selection below.

03.11.2026 personal App API current-season scope: SQL restriction before lists,
counts and direct team/event access. No schema/data/rights migration. Initial dated
selection superseded by general/SaisonID; date alone must not switch the App season.
Web/integration history unchanged. CLUBUNIO-MOBILE-SEASON-SCOPE.md.

03.11.2026 document preview zoom: shared PDF/image toolbar, width/height fit and
in-memory redraw. No database, permission or storage migration. Protected reads
and opt-in registration previews preserved. CLUBUNIO-PREVIEW-ZOOM.md.

26.10.2026 support impersonation: additive migration81 creates grants, bounded
support sessions and audit events. Applied only to shared ClubUnio database;
no grants seeded and no original roles changed. First delivery is read-only Web,
not API/mobile impersonation. Preserve audit tables on rollback. Documentation
and explicit interaction limits: CLUBUNIO-IMPERSONATION.md.

26.10.2026 provider actions: additive migration79 creates encrypted API work and
append-only event evidence; no legacy import, profile grant or configuration
change. Staged requests never call providers in the API idempotency transaction.
Bexio execution requires a real-admin per-item web approval, never a technical
role upgrade. Preserve original token revocations, intent/result encryption keys
and uncertain work on rollback; never reset running work to pending. No new
scheduler. Exact scope and release evidence: CLUBUNIO-API-PROVIDERS.md.
Migration79 applied via the shared ClubUnio journal; seven release gates and
isolated HTTPS staging/replay/status tests passed. Source90dc47f; final Swagger
example follow-up does not require another migration. Preserve the prior
20261026-clubunio-api-providers release and its durable evidence on rollback.

25.10.2026 new independently versioned API: apply additive migration76 only to
ClubUnio (api_only account flag, dedicated integrations/tokens/audit/idempotency).
No default permissions or client tokens are seeded. Sanctum provider discovery
and a fresh route/config/view cache are required for the new release. Preserve
current encryption keys and all revocation/idempotency/audit evidence on rollback;
the web/portal API-only login restriction must remain while service accounts
exist. The old PHPMaker API and all existing app/website consumers stay in place;
future cutovers require explicit client contract tests and their own approval.
API authorization is now in scope; SaaS, operations and app rebuild are not.
Details and exact exposed capabilities: CLUBUNIO-API.md.
26.10.2026: reviewed composite integration/profile FK78 explicitly applied via
the migration journal; no repair/import. Final API119 tests/26,554 assertions
passed. Preserve the exact-domain/token API middleware on every v1 route when
rebuilding route caches. Remaining specialized adapters are explicitly listed in
CLUBUNIO-API-COVERAGE.md; existing clients are not automatically migrated.
Deployed API release and isolated HTTPS QA passed; synthetic tokens revoked and
accounts/profile disabled. Final UI/no-store follow-up needs no schema change.
Keep API-only web login exclusion and composite profile FK on rollback; do not
drop tables or reactivate QA credentials. Existing PHPMaker DEV/PROD unchanged.

25.10.2026 sponsor CHF web boundary: all web monetary fields use amount_chf and
cap_chf; server validates and converts to existing integer amount_cents/cap_cents.
Do NOT multiply or rewrite persisted amounts. Domain/Bexio snapshots unchanged,
no migration, import, profile grant or API rollout. Reopen stale web forms after
deployment. Rollback to sponsor-visual restores cents UI without DB changes.
Exact precision/bounds and web tests: CLUBUNIO-SPONSOR-RUN.md.

25.10.2026 visual follow-up: authenticated document-series/sponsor-run/billing
desktop and390px checks through ClubUnio proxy. Blade-only layout fixes deployed
as20261025-clubunio-sponsor-visual; no schema/import/config/permission changes.
Keep QA evidence and previous release on rollback. No provider writes, resends or
bank payments. Manual PDF inspection by user; browser viewer automation blocked.
See CLUBUNIO-SPONSOR-DOCUMENT-ACCEPTANCE.md for exact coverage and limits.

25.10.2026 live acceptance: additive synthetic QA rows only, no schema change or
legacy import. Private Azure series41/document388 and sandbox RE-00017 remain
traceable; reference QA season/team assignments deactivated and prior sponsor
billing configuration restored. Never migrate QA fixture rows as club business
data or discard immutable evidence in a rollback. Country adapter corrected to
the actual iso_3166_alpha2 provider field. Repeatable CLI opt-in and real-provider
webkernel read tests documented in CLUBUNIO-SPONSOR-DOCUMENT-ACCEPTANCE.md.
Manual authenticated desktop/mobile acceptance subsequently completed as above.

25.10.2026: native document-series and sponsor-run web modules. Additive
ClubUnio-only migrations73/74/75 create immutable template/snapshot evidence,
recipient processing/return provenance, season-based runs/pledges/helper/public
consent history, and individually referenced Bexio billing/audit records.
Apply explicit paths in order; journal protects the shared local/Pi database.
No legacy database refresh/import, default-role grants or existing document moves.
Future source import must map seasons/teams/members first, preserve sponsor
consents/financial references and issued evidence, and separately reconcile remote
IDs before any provider write. Never silently regenerate issued documents.
Code rollback preserves new tables and encryption key; no destructive down.
App API, SaaS, operations and existing PHPMaker DEV/PROD remain out of scope.
See CLUBUNIO-DOCUMENT-SERIES.md, CLUBUNIO-SPONSOR-RUN.md and
CLUBUNIO-SPONSOR-BILLING.md for workflows, tests and live acceptance limits.

23.10.2026: season-planning acceptance completed with synthetic isolated source
and followup seasons, including real browser completion and all25 result links.
Source rows and SVS baseline unchanged; temporary fixture/access cleaned up.
Delta20261023-clubunio-season-planning-acceptance: Page/Blade only, explicit staff
function in drag payload, member ID search and inline final confirmation.
No schema/import/config/permission migration. Preserve existing drafts, encryption
key, revision guards and result history. Do not migrate synthetic QA seasons.
Historical open visual/overall checks are superseded by CLUBUNIO-SEASON-ACCEPTANCE.md.
Real planning still requires user business approval. API/SaaS/operations and
PHPMaker DEV/PROD untouched.

23.10.2026 follow-up: authenticated real drag/drop and filled training-slot
browser checks completed in isolated QA draft136 (now discarded, history kept).
Fix autosave overwriting pending browser fields by retaining the editor document;
storage still validates/normalizes/encrypts and enforces revisions/permissions.
New-plan/discard confirmations are inline instead of native JS. Reopened full slot
verified on desktop/390px. Domain-table counts unchanged; existing draft112 remains
revision22. Delta20261023-clubunio-season-planning-interactions deployed, no schema,
imports, rights changes or binding season creation. Regression tests use rollback.
Legacy DEV/PROD, API/SaaS/operations untouched. CLUBUNIO-SEASON-PLANNING.md.

23.10.2026: Wizard visual QA via authenticated Browser plugin, desktop/390px.
Place the existing authorized page in Sport navigation, load company for member
label/search fallback and constrain pool height. No member exclusion or altered
assignment/age/permission rules, no schema or data import. Existing review tokens
must be refreshed because the facts now include company names. Deploy navigation,
page/service/Blade/CSS together. Post-deploy desktop/mobile display verified after
recovering the browser connection in a fresh tab. Filled-slot and real drag/drop
browser checks remain open; no new draft or season was created during visual QA.
API/SaaS/operations and legacy DEV/PROD unchanged. CLUBUNIO-SEASON-PLANNING.md.

22.10.2026: Correct historical seed71 test expectations to its frozen read-only
grant list, not today's module catalog. Additional regression checks repeated
seeding preserves the complete existing profile and membership, with write,
download/export and transfer still denied. No migration, permissions, runtime
code or deployment change. Browser-driven visual wizard acceptance retried but
blocked by URL-verification safety guard; remains open, not marked passed.
See CLUBUNIO-SEASON-PLANNING.md. API/SaaS/operations and legacy DEV/PROD unchanged.

21.10.2026: Season-planning wizard. Migration72 adds encrypted revisioned plans
and per-item completion mappings only to ClubUnio PostgreSQL. Preserve APP_KEY,
drafts, result mappings and audit history. Do not refresh/import legacy data.
Draft edits never write domain tables. Explicit finish runs existing catalog,
contribution/training and assignment services in one transaction; replay returns
the existing season. No invoices, notifications, provider calls or current-season
setting change. Deploy page/view/CSS/provider/service/catalog changes together.
Retain additive tables on code rollback. Automated transaction/Livewire checks;
authenticated visual/drag-drop and real full-season acceptance remain open.
PHPMaker DEV/PROD, API, SaaS and operations unchanged.
See CLUBUNIO-SEASON-PLANNING.md.

19.10.2026: Read-only finance acceptance checker for known sandbox fixtures;
GS-00005 already allocated in package72. No migration or repeated business
write. Two-target allocation remains a separate manual sandbox acceptance.
See CLUBUNIO-FINANCE-ACCEPTANCE.md.

19.10.2026: Repeated application-lifecycle performance acceptance, plus
synthetic rolled-back save/PDF/history scenarios. CLI tooling/documentation
only; no business behavior, permissions, indexes, schema or data import changed.
Keep record IDs, audit history, error references and fresh operation guards.
Browser end-to-end validation remains explicitly incomplete. Legacy DEV/PROD,
API/SaaS/operations unchanged. See CLUBUNIO-PERFORMANCE-ACCEPTANCE.md.

19.10.2026: Narrow caretaker grants to field_availability.view/update. Deploy
catalog, permissions, facility service and form together. No schema migration.
Old broad facilities grants remain compatible; never re-expand caretaker grants
on rollback. See CLUBUNIO-CARETAKER-SCOPE.md.

18.10.2026: Synchronisation page reads history only for the selected item,
20 entries per separate history page; preserve every historical event/note.
Metadata projection and conditional context payload reads only. Fresh admin
authorization and tenant-scoped parent lookup; no client-supplied selection.
No schema/index/import/settings/retention or sync execution changes. Deploy
page and Blade together; rollback via prior release. API/SaaS/operations and
legacy DEV/PROD unchanged. See CLUBUNIO-SYNC-VIEW-PERFORMANCE.md.

18.10.2026: Seven SV Sissach access profiles created without account assignments.
Tenant-specific setup, not a schema migration or legacy import. Explicit rights,
audited creation, existing profiles never overwritten. Future database moves
must recreate deliberately without automatic account assignment or copied IDs.
See CLUBUNIO-SVS-ACCESS-PROFILES.md.

18.10.2026: Training list metadata projection, scoped read optimization and
one aggregate quota query. No schema/import/configuration/provider contract
change. Preserve owner/shared/team scope, fresh download/edit permissions,
request idempotency/limits/locks, legacy quality gate and audit. PDF content,
SVG safety, disabled remote/PHP/JavaScript and no-store headers unchanged.
Rollback via previous ClubUnio release. API/SaaS/operations and legacy DEV/PROD
unchanged. See CLUBUNIO-TRAINING-PERFORMANCE.md.

18.10.2026: Dossier UI fixes require no database migration or audit rewriting.
Deploy history service/view, relation actions, tab loading attributes and CSS
together. Existing permissions/assignments remain untouched. Rollback via
previous release. See CLUBUNIO-DOSSIER-UI-FIXES.md.

18.10.2026: Series/absence reads optimized without schema or data import.
Preserve unique participation keys, encrypted original participation/comment,
trainer decisions, deadlines and fresh write authorization. No persistent
permission/absence cache. Deploy both planning services together; rollback
via previous release, no database rollback. API/SaaS/operations and legacy
DEV/PROD unchanged. See CLUBUNIO-SERIES-ABSENCE-PERFORMANCE.md.

17.10.2026: Contribution batch preview shares bounded calculation reads within
one run. Single/create previews remain fresh; same results/fingerprints,
locks, rights, idempotency and audit. Preserve historical invoice/player IDs.
No schema/import/Bexio send/payment/API/SaaS/operations or PHPMaker DEV/PROD
change. See CLUBUNIO-CONTRIBUTION-PERFORMANCE.md.

17.10.2026: Named profile acceptance completed with transactional synthetic
accounts and domain records. Read-only office and finance editing tested;
existing rights fingerprints unchanged after rollback. No migration, deployment
or real assignments. See CLUBUNIO-PROFILE-ACCEPTANCE.md for scope and limits.

Manual deployed-browser acceptance followed using two separate synthetic
accounts: rights boundaries passed; invoice/line/expense edits and PDF checked.
Fixtures removed, original rights unchanged. No schema/import changes.
Before final UI sign-off fix nested invoice audit decoding, stale parent/tab
refresh after nested dialogs and the remaining "Edit line" label. No PHPMaker
DEV/PROD changes, no application deployment in this acceptance-only package.

17.10.2026: Season transfer indexes existing assignment collections and batches
member hydration. Bulk confirmation rows locked/read together; per-record
write authorization, validation and audit remain fresh. Preserve HMAC shape,
IDs and inactive records. No schema/import/API/SaaS/operations or PHPMaker
DEV/PROD change. See CLUBUNIO-SEASON-BULK-PERFORMANCE.md.

16.10.2026: Announcement choices now bounded server searches plus selected-ID
labels; status catalog reused per table build only. Existing recipient IDs,
snapshots, token/hash checks and transactional delivery unchanged. No schema,
API/SaaS/operations or legacy DEV/PROD change. Deployment/rollback documented
in CLUBUNIO-ANNOUNCEMENT-PERFORMANCE.md.

16.10.2026: Dynamic access profiles integrated across domain operations and
web actions. Migrations69/70 and activation71 applied on ClubUnio, with71
activated only after the guarded release was live. The
new profile role never inherits office rights; rollback to old code denies
profile access. Seed read-only definitions without assigning existing users.
Permission cache is render-only; mutations always recheck current rights.
No PHPMaker DEV/PROD changes, API/SaaS/operations remain excluded. Details and
verification: CLUBUNIO-DYNAMIC-ROLES.md and PI.md.

16.10.2026: Form lookup projections bounded; member save reads selected
catalog IDs once per table, reuses status/recipient metadata in transaction.
No cross-request lookup/permission cache, schema change or import. Keep
historical field-specific lookup IDs; legacy DEV/PROD and API/SaaS/operations
unchanged. Release and rollback: CLUBUNIO-FORM-PERFORMANCE.md.

16.10.2026: Bexio PDF reads omit local display relations; inline PDF.js viewer
replaces wrapper iframe and releases workers on close/change. Fresh document/
sandbox authorization and downloads preserved; no document cache or DB change.
Deploy Blade partial and versioned assets together; retain current OIDC rotation.
See CLUBUNIO-PDF-PERFORMANCE.md. Legacy DEV/PROD, API/SaaS/operations unchanged.

16.10.2026: Signage display lookups batched per request; bus choice fields
and duplicate loads reduced. Existing read context only for feed presentation;
fresh actions/public opt-in/locks and historical rooms preserved. No schema,
index or data migration, no legacy/API/SaaS/operations change. See
CLUBUNIO-SIGNAGE-BUS-PERFORMANCE.md.

16.10.2026: Report policy tenants eager-loaded in eight list resources;
CSV exports load only required relations/member fields, finance CSV values
prepared before headers. Authorization, filters, ordering, 5000-row guard and
audit retained. No schema/data migration, API/SaaS/operations or legacy changes.
See CLUBUNIO-REPORT-PERFORMANCE.md.

16.10.2026: Expense line button rendering reuses checks only in the existing
read context; registration rows eager-load tenants and attachment previews
load on demand. Fresh write authorization and private Azure reads unchanged.
No schema/data migration or legacy DEV/PROD changes. See
CLUBUNIO-EXPENSE-DOCUMENT-PERFORMANCE.md.

16.10.2026: Remaining DB read roundtrips reduced through existing bounded
backoffice context and SQL subqueries for represented planning members.
Fresh write/portal authorization retained; no schema migration, data refresh
or legacy DEV/PROD deployment. See CLUBUNIO-DB-READ-PERFORMANCE.md.

16.10.2026: Planning/calendar CPU work consolidated with exact time-boundary
reference tests; already authorized team labels reused without granting team
management. No schema/data migration or legacy deployment. Existing deadline,
capacity, privacy and role rules retained. See CLUBUNIO-PLANNING-PERFORMANCE.md.

16.10.2026: Dashboard and invoice detail reads consolidated without changing
roles, mutation checks, balances or membership rules. Member/expense dossiers
profiled as well. No schema migration or legacy DEV/PROD deployment.
See CLUBUNIO-DASHBOARD-DETAIL-PERFORMANCE.md for measurements and tests.

16.10.2026: Filter/search rendering now uses a bounded Livewire permission
snapshot; property changes, actions and nested mounts retain fresh checks.
No schema/data migration or legacy deployment. Filter/search combination and
tenant/role boundaries are regression tested. See CLUBUNIO-PERFORMANCE.md.

Updated 11.10.2026. The user has approved migration of the existing backend,
not just isolated screens. This is a staged implementation, not a completed
replacement. Existing PHPMaker and mobile APIs remain authoritative in PROD.

Priority clarification 11.10.2026: DEV/PROD continue independently long term.
ClubUnio has its own database. API compatibility is NOT a fixed requirement;
API redesign and SaaS productization are deferred until core workflows mature.
The living work order, dashboard/list inventory and migration decisions are in
[CLUBUNIO-ROADMAP.md](CLUBUNIO-ROADMAP.md). No imminent production replacement.

## Current delivery

### Registration review foundation (11.10.2026)

Admin/office can review status/team/TL assignment with audit, optimistic revision
and atomic held communication events. Trial requires a team; TL assignment only
in review. Full acceptance, applicant editing, TL portal and automatic delivery
are NOT complete. See [registration scope and remaining work](CLUBUNIO-REGISTRATIONS.md).

### Member dossiers and finance read models (11.10.2026)

All 13 member detail tables from PMP plus TL are accessible from the member
dossier. New invoice/expense lists and detail pages include nested positions,
status/season filters, active-line totals and expense review indicators.
Family, team, team-season and season master pages include related objects.
Bank IBANs encrypted/masked. New objects currently read-only, no financial
actions, PDFs or external calls. See [relationship coverage and dependencies](CLUBUNIO-MASTER-DETAIL.md).

The old /admin SQL Server pilot was removed on 11.10.2026, locally and in
Pi release 20261011-clubora-03. Only ClubUnio is active; old admin links redirect
there. Legacy invoice PDF routes are removed, not migrated to ClubUnio yet.

### Members, families and catalogs

- Members: list, search plus persistent filters, detail/edit slide-over, creation.
  Company OR first/last names required on server and in UI.
- Full contact projection: street/house number, text postal code, country,
  nationality, gender, birthday, private/business/mobile phones, website,
  pass number, mother/father names and contacts, invoice recipient, exit date,
  honorary/free/supporter/sponsor/Spots flags.
- Countries, genders, recipient definitions and document types are tenant tables
  with maintenance screens. Existing inactive selections remain valid; new
  assignments require active values. Recipient definitions map to the supported
  email fields, not arbitrary columns. Selected recipient must have a valid email.
- Status behavior uses database flags ends_membership/restores_membership rather
  than matching display labels. Entering an exit status sets a missing exit date;
  entering a reentry status clears the exit date. Both flags cannot be true.
- Members get a tenant-local member_number; imported numbers equal legacy IDs.
  New records have NULL legacy_id, and numbers allocate under a tenant lock.
- Families and family memberships support create/edit/deactivation, country,
  discounts and notes, duplicate checks, optimistic concurrency and audit.
  A family membership NEVER grants login or parent-access rights.
- Member archive service exists and is tested, but no deletion/archive button
  is exposed yet. Nothing is physically deleted.
- Source AHV values retained encrypted, excluded from model serialization and
  editing/audit. Source photo fields retained privately, not public URLs.
- 70 document metadata rows imported. NO binary migration, upload or download
  implemented in ClubUnio yet. Existing Azure blobs are neither changed nor deleted.

### Teams and responsibilities

- Team-season combinations can be created and deactivated. Existing team/season
  identity cannot be rewritten because other modules reference the assignment.
- Player, staff and technical-lead assignments: create/edit/deactivate, member
  lookup, season and team filters, tenant checks, duplicate prevention and audit.
- Staff functions are maintained in a tenant-specific lookup table.
- TeamList.PositionsID is an INVOICE POSITION reference, not a sporting position.
  Preserved as legacy_invoice_position_id until the invoice module is migrated.
  A linked player assignment cannot be reassigned to another member/team; it can
  be deactivated. Existing historical duplicates are preserved, not auto-merged.
- These are admin/office maintenance screens. Trainer/TL/player portal policies
  and automatic account-role mapping are NOT implemented by these assignments.

### Audit and safety

- Read-only tenant-scoped change history with actor/time and before/after values.
  Contains personal data; no broad roles or anonymous access. Retention policy
  still required before production. Integration secrets/AHV not included.
- Business mutations live in MemberService, FamilyService, TeamAssignmentService
  and CatalogService. UI maps field errors to modal state paths. Future APIs must
  reuse these services instead of calling Eloquent save directly.
- Composite database foreign keys enforce tenant consistency. Tests exercise
  forged member IDs, lookup IDs, role denial, duplicate assignments, stale forms,
  invoice-reference protection, billing validation and reentry.
- Runtime tables and validation queries are schema-qualified. A transient 42P01
  during concurrent hosted-DB checks prompted removal of the search_path
  dependency. Exact provider pool mode is unconfirmed. Regression test changes
  search_path to public and verifies real member reads/updates and authorization.
- New migrations/importers use only ClubUnio; imports are transactional and marked
  once. Re-running does not overwrite UI edits. Source legacy_prod unchanged.
- Import totals: 2,435 members, 250 countries, 88 families/208 links, 70 documents,
  6,766 player assignments, 460 staff, 29 TL assignments, 8 staff functions.
  Family country names such as Schweiz map explicitly to imported ISO countries.

## Communication and note editing (11.10.2026)

Tenant-specific email/push template editor with preview, language variants,
revision history and restore. Read-only expense notification planning resolves
office/TL recipients for F and owner for other known statuses. Member dossier
notes now support audited create/edit/deactivation with revision checks.
Migration 000006 is additive; seed-message-templates preserves existing edits.
See CLUBUNIO-COMMUNICATION.md for precise coverage and outstanding delivery work.
These templates do not replace PHPMaker production messages yet.

## Still required (not delivered)

11.10.2026: contribution prices/rules, training-time maintenance and an initial
admin dashboard have been added. Migration 000015 and marked snapshot import
are applied to the new ClubUnio DB. See CLUBUNIO-CONTRIBUTIONS-TRAINING.md.
Automatic contribution billing and complete Signage are still pending.

1. Member documents: private Azure read/preview/download implemented in release06.
   Still pending: isolated test uploads, photo handling and write workflows.
2. Identity/access: release07 adds account-member links, reviewed parent/minor
   rules, active-member login and a restricted trainer/TL/member contact portal.
   Still pending: full object permissions, account provisioning, role management,
   app authentication and authorization parity. See CLUBUNIO-ACCESS.md.
3. Registrations: release09 adds encrypted details, review/TL portal,
   Pool/trial/accept/reject, member matching/reactivation and atomic document
   reference transfer. Remaining: public intake, new uploads and mobile API.
   See CLUBUNIO-REGISTRATIONS.md for permissions and delivery restrictions.
4. Expenses: release10 adds audited role-scoped transitions, own/TL
   portal, position editing, laundry defaults/review indicator, bank management,
   attachment reads and fixed-admin mail/private notifications. Remaining: new
   uploads/AI analysis, Bexio bill creation/sync and mobile API. See CLUBUNIO-EXPENSES.md.
5. Invoices: release11 adds member-derived portal visibility, filters
   and active position details. Still required: PDF, invoice creation/editing,
   Bexio creation/status sync, failure/retry/reconciliation and notifications.
   See CLUBUNIO-INVOICES.md; preserve legacy line links.
6. Team planning: events/attendance/deadlines/absences/manual override protection,
   SFV import, training planner, visibility and notification rules.
7. Facilities/bus/signage: bookings/approval/conflicts, field availability,
   competitions/rooms/manual sync and external matches.
8. Messaging/operations: transactional outbox, integration of templates into all
   business handlers, actual email/FCM delivery, persistent notifications,
   scheduled jobs, retry/idempotency/diagnostics, classified settings UI.
9. API parity: route/payload/error/pagination/lookup contract tests against current
   mobile spec. No claim of drop-in app compatibility until these tests pass.
10. Production readiness: least-privilege DB role (current connection is migration
    owner), tenant onboarding/default catalogs, backup/restore drills, audit
    retention and final import/delta plan. SaaS is not production-ready yet.

## Verification and operation

Release06 extends Pi staging with admin-only sample mail and member document reads.
Release07 adds identity mapping and the restricted contact portal (CLUBUNIO-ACCESS.md).
Automated result: 58 tests, 531 assertions, all passed. Local authenticated browser checked template editor,
sample previews and expense notification planning; mobile-width DOM has no
horizontal page overflow. Earlier member dossier/finance checks remain covered.
Login and protected-route
HTTP checks on HTTPS passed; business acceptance remains with the user.
Source snapshot reverified: 84 tables / 49,946 rows unchanged. See PI.md.

Use clubunio:foundation for the reviewed migrations; no default Laravel migration
against the legacy SQL connection. Import commands:
clubunio:import-member-details, clubunio:import-team-assignments.
The already imported snapshot is the source; do not silently refresh it from PROD.
tools/clubunio-module-counts.php prints counts only; tools/clubunio-import.php verify
checks all 84 snapshot tables / 49,946 rows by count/hash.

Authenticated tests use synthetic tenants and rollback. Local and Pi staging share
the NEW ClubUnio database, so real edits in either UI are visible in the other.
Release09/10 extend fixed-admin test email delivery to committed registration
and expense outboxes. No actual-member email delivery, external push, Bexio
writes, Azure writes or mobile endpoint changes.

Release14: additive migration000016 for private encrypted saved list views,
scoped to tenant/account/list. Six admin/office lists support named views and
one default. No legacy data changes; see CLUBUNIO-SAVED-VIEWS.md and PI.md.

25.10.2026 tenant-boundary review: migration77 adds26 composite tenant foreign
keys to existing web relationships after validating current data. Applied only
to shared ClubUnio PostgreSQL, no data rewrite/import, no PHPMaker DEV/PROD change.
Exact opt-in customdomain mapping, host-bound context and request-local branding
are implemented locally; real DNS/TLS/hosts and code deployment remain separate.
Parallel API76 remains a separate acceptance item. Preserve FK security on
rollback. Scope, checks and rollout: CLUBUNIO-TENANT-BOUNDARIES.md.

26.10.2026 API tenant review: additive migration78 prepares a validated composite
FK from api_integrations(tenant_id,access_profile_id) to access_profiles(tenant_id,id).
Follow-up authorized26.10.2026: already installed, batch77; targeted migrate is
a no-op and the metadata audit confirms validated tenant FKs. Do not rerun up().
The constraint test retains its outer rollback. Parallel API76 sources still
require separate integration; this review does not commit that working tree.
No data rewrite/import, no PHPMaker DEV/PROD changes. API domain/token binding
and regression suite accompany this isolated security delta; not a standalone
API release. Rebuild route cache and repeat tests after parallel API completion.
Follow-up complete for the tested local snapshot:119 API tests/26554 assertions
pass with isolated built route cache; the temporary cache was removed. The
schema audit finds no unpaired tenant FK among128 tenant tables. No code
deployment or legacy environment changes were performed by this review.
Review and rollout limits: CLUBUNIO-API-TENANT-BOUNDARIES.md.

26.10.2026 combined tenant/API deployment: release20261026-clubunio-tenant-api,
source a09a197 (completed API cb8d89a plus release gates). Existing migrations
76/77/78 verified, none executed or reversed by this deployment; parallel79
is not shipped. Preserve shared configuration/storage and all audit/token/write
evidence.128 isolated tests/26755 assertions, seven server gates and HTTPS QA
passed. Previous api-v1-final retained; no legacy environment or client cutover.
Exact artifact, checks and rollback: CLUBUNIO-TENANT-API-RELEASE.md.

26.10.2026 platform administration: additive migration80 on shared ClubUnio only
(batch79): tenants.platform_revision, platform_admins, tenant_domains and
platform_changes. No automatic administrator seed, customer-data/lookup copy,
secret migration or refresh. First personal operator explicitly approved and
bootstrapped separately. Release20261026-clubunio-platform overlays21 reviewed
files on impersonation; keeps API/support/current tenant permissions intact.
Never down-migrate platform authority/audit on rollback. Eight gates,60 initial
boundary tests and41 overlapping final integration tests passed. Existing
PHPMaker DEV/PROD, billing and app rebuild untouched. Configuration/limitations:
CLUBUNIO-PLATFORM-ADMINISTRATION.md.

02.11.2026 platform navigation correction: release20261102-clubunio-platform-navigation
overlays only tenant-switcher, brand head and navigation CSS on the previous
platform release. No DB/schema/setting/permission migration. Explicit20px SVG
dimensions and stylesheet version5; caches rebuilt, eight release gates passed.
14 platform tests/106 assertions plus layout regression/5 assertions passed;
authenticated desktop/mobile navigation visually verified. Previous platform
release retained for rollback; legacy DEV/PROD and mobile work unchanged.

02.11.2026 family navigation: standalone family assignment menu hidden only.
Family dossier relation management, direct resource routes, existing permissions
and derived family report preserved. Release20261102-clubunio-family-navigation
overlays one resource file on platform-navigation; no schema/data migration.
Unit regression/5 assertions, eight server gates and authenticated browser
navigation check passed. Previous release retained; legacy DEV/PROD unchanged.

02.11.2026 unified administration: native Filament tables for remaining normal
workspace and specialist administration lists; shared controls and static review
journal styling. No schema/data/profile migration, new dependencies, import or
refresh. Existing write services, revision checks, private fields, domain/tenant
boundaries and portal renderer retained. New read-only table components recheck
current authorization and the session context on follow-up requests. Targeted
release/rollback and acceptance evidence: CLUBUNIO-ADMINISTRATION-UI.md.

Delivered unified UI on20261102-clubunio-administration-ui-responsive (168ff09),
71 runtime files hash-verified. Nine gates passed; private shared state retained.
Authenticated desktop/mobile table and detail navigation checked; responsive
grid follow-up changes presentation only. Immediate rollback administration-ui-final,
full pre-UI rollback family-navigation. No down migration, refreshed database,
provider write or existing DEV/PROD change. Exact test limits and evidence are
recorded in CLUBUNIO-ADMINISTRATION-UI.md; no blanket end-to-end finance claim.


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


## 04.11.2026: priorisierte Mobile-Hauptnavigation

App3792e56:Spesen,Mitglieder,zentraler Chat,Termine,Mehr nach SVS-Vorbild.
Fachmodule nur bei frischem persönlichem Modulrecht; Chat bleibt auch bei
fehlenden Modulen exakt mittig. Spesen/Mitglieder im Hauptbereich mit sichtbarer
Leiste, weitere Funktionen und Profil über Mehr; Posteingang oben. Farben aus
AppBrand/Theme, keine feste Referenzfarbe. Bestehende Screens/Adapter und
Konto-/Mandantenwechsel weiterverwendet.535/535 Fluttertests bestanden,
Analyse ohne Befund; echte Modulwechsel/Rechteentzug und alle8 Kombinationen
bei320px sowie grosse Schrift320/390/1024 geprüft. Reine Appänderung,
keine Backend-/Schema-/DEV-Betriebsänderung. DEV weiterhinfunctional-v2.
Details:CLUBUNIO-MOBILE-PRIMARY-NAVIGATION.md; App:docs/PRIMARY-NAVIGATION.md.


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


## 04.11.2026: Direktchatkontakte mit aktueller Team- und Elternfreigabe

Keine Datenmigration. Bestehende bestätigte Selbst-/Elternlinks und kanonische
Trainerfunktionen bleiben maßgeblich; keine Ableitung aus Eltern-E-Mailadressen.
Neue Rollengrenzen gelten bei Suche, Direktanlage und bestehenden Nachrichten.
Begrenzte serverseitige Namenssuche ersetzt die personenbezogene Abfrageschleife.
DEV20261104-clubunio-direct-contacts-v1 aus956af46; Rollback language-policy-v1.
App640/640, Backend272 Kernelchecks und56/896 Bestandsregression grün.
Abnahme und frische Antwortrechte: MOBILE-DIRECT-CONTACTS.md.


## 04.11.2026: Additiver Delta-Version1-Vertrag und flüchtiger App-Cache

Keine Datenmigration und keine neue Route. Messages/Changes ergänzen persönliche
Scope-/Zeit-/Aktionsmetadaten und expliziten Cursorreset. Alte Apps kompatibel;
neue App löscht RAMdaten beim Konto-/Vereinswechsel und bei Zugriffsentzug.
DEV20261104-clubunio-chat-delta-v1 aus7442f67; Rückweg direct-contacts-v1.
Delta62 Prüfungen plus56/896 Regression und653 App-Tests grün.
Abfrage-/History-/Cachegrenzen: MOBILE-CHAT-DELTA.md.


## 19.11.2026 – My SV Sissach Test

Firebase-Clients für beide Testkennungen erstellt. Markenbuild unterstützt
native Firebase-Konfiguration und signierten iOS-Release 2.0.0 (1) mit
Signaturprüfung. Keine Datenmigration. Mac- und Geräteprüfung übernimmt der
Benutzer. APNs auf ausdrücklichen Wunsch offen. Stage-Anmeldung erstellt eine
Sitzung und widerruft sie anschliessend. Konkrete Appursache noch offen,
redigierter Anmeldecode ergänzt. Prüfungen und offene Abnahme sind in
[SV-Sissach-Testbuild](CLUBUNIO-SVS-TEST-BUILD.md) dokumentiert.


## 19.11.2026 – Platzanfragen aus Kalenderslots

App und Web öffnen in der Tagesansicht eine Anfrage aus einem 30-Minuten-Slot
mit Platz, Datum und Beginn. Die lokale Appvalidierung erlaubt ausstehende
Anfragen bei aktuell gesperrten Plätzen entsprechend dem vorhandenen
Serverablauf. Ein neutraler Hinweis erklärt die Prüfung bei der Freigabe.
DE/EN-Kataloge geprüft. DEV und Stage aktualisiert, Stagecommit 8c45b1e.
Abnahme und Rückweg sind in [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md) dokumentiert.


## 19.11.2026 – Zeitraum im Platzkalender aufziehen

App und Web übernehmen Beginn und Dauer eines aufgezogenen Bereichs. Die
App nutzt Gedrückthalten und Ziehen, das Web Maus- oder Stiftziehen. Vorschau
und 30-Minuten-Raster funktionieren vorwärts und rückwärts. Der Server prüft
die übergebene Dauer. DEV und Stage aktualisiert, Stagecommit ce5f4fd.
Prüfung und Rückweg stehen in [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


## 19.11.2026 – Randscrollen während der Kalendermarkierung

Die Tageskalender scrollen bei der Bereichsauswahl automatisch an beiden
Rändern. Markierung und Dauer folgen dem Scrollen, auch bei stillstehendem
Zeiger. Abbruch, Ansichtswechsel und Hintergrundwechsel beenden die
Frame-Schleife. DEV und Stage aktualisiert, Stagecommit caa3e20. Prüfung und
Rückweg in [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


## Laravel-E-Mail-Themes auf DEV und Stage (19.11.2026)

ClubUnio- und Custom-Domain-Vereinsdesign für App-Kontomails und Kampagnen
aktiviert. DE/EN, HTML/Klartext, Identity-Proofs und die jeweils aktiven
Kampagnenabläufe geprüft. Kein Schemawechsel und kein externer Testversand.
Release, Abnahme und Rückweg stehen in CLUBUNIO-EMAIL-THEME.md.


## 19.11.2026 – Randscrollen beim Verschieben von Belegungen

Bestehende Belegungskarten nutzen in App und Web dieselbe Scrollsteuerung
wie die Bereichsauswahl. Die Zielzeit wird beim Ablegen aus der gescrollten
Spalte berechnet. Dauer, Teilfläche und bisherige Raster werden übernommen.
Abgebrochene Drags räumen die Scrollschleife auf. Auf DEV und Stage
eingespielt, Stage-Fachdelta bc2faab mit Git-Abgleich 99ba847. Tests und
Rückweg in [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


### 19.11.2026: Spielfeldwechsel mit horizontalem Randscrollen

Flutter und Web scrollen beim Verschieben bestehender Belegungen auch links/rechts. Frische Zielgeometrie verhindert Ablage auf veralteten Spielfeldern. DEV und Stage gezielt aktualisiert (Stage `3ac81c0`), keine Schemaänderung. 63 Fluttertests, 18 JS-Fälle, 25 PHP-Webtests und Sprachcheck grün. Native iPhone-Abnahme ausstehend. Details und Rückweg: [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


### 22.11.2026: App-Designmigration

Bestehende Flutter-App verwendet das neue gemeinsame Designsystem in allen Modulen; Home, Chat, Navigation und isolierte Banner gezielt angepasst. Markenfarbe bleibt #164B8A für ClubUnio und konfiguriert für Custom Builds. Keine API-/Berechtigungs-/Datenbankänderung, kein DEV-/Stage-Backenddelta. Figma-Quelle: https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto. Details: https://github.com/davide-peixoto/clubunio_mobile/blob/main/docs/APP-REDESIGN.md. Tests 945 erfolgreich; native iPhone-Sichtabnahme und Store-Veröffentlichung damit nicht ersetzt. Mobile-Commit: `e001eb8` (main synchronisiert).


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


22.11.2026: Auf Benutzerauftrag Apple-Wallet-Zertifikatsvorbereitung für DEV,
Stage und PROD: drei separate Schlüssel/CSRs privat auf VPS, CSR-Signaturen
geprüft, nur öffentliche Anfragen im lokalen Downloads-Ordner bereitgestellt.
Apple-Ausstellung noch offen; keine Wallet-/PROD-Aktivierung.
Ablage und nächste Schritte: [Apple Wallet](CLUBUNIO-APPLE-WALLET.md).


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


23.11.2026: Migration 2026_11_23_000010_parent_access auf DEV/Stage/PROD mit privaten gezielten Backups ausgefuehrt; Consentfelder, private E-Mailproofs und Suchindizes angelegt. Gate erst danach aktiviert. Automatik vertraut keinen Snapshot-Benutzernamen und veraendert keine manuellen Sperren. Zielkonto Stage liefert eigenen Eintrag plus beide freigegebenen Kinder. Details: CLUBUNIO-PARENT-ACCESS.md.


23.11.2026: Nachkorrektur Elternlogins: Vereinsdomain-OIDC-Callback verwendet MemberAccessService::canEnter statt Account::canAccessTenant. Keine DB-Migration oder Kontorollenveraenderung. Stage/DEV/PROD genau eine Zugriffsmethode mit privatem Dateibackup ersetzt, Laufzeitabweichungen erhalten; Rueckweg gesicherte Controllerdatei.


23.11.2026: Explizit autorisierte Einzelkontoaktivierung PROD105/Mandant12: active und portal_enabled aktiviert, vorhandene Keycloak-Identitaet sicher gebunden und bestehende Subject-Allowlist um genau einen Eintrag ergaenzt. Keine Schemaaenderung oder globale Kontomigration. Private Konfigurations-/PG-Sicherung und Audit; gezielter Rueckweg in CLUBUNIO-PARENT-ACCESS.md.


23.11.2026: Anonymer App-Einstieg Neue Mitgliedschaft nur noch in fest mandantengebundenen Custom Builds und bei ausdruecklicher Backendfreigabe sichtbar. Core blendet ihn aus; Anmeldung weiterer Kinder im angemeldeten Vereinskontext bleibt erhalten. Zwei Widgettests und gezielte Analyse erfolgreich; Mobile-Commit f9c278e synchronisiert, iPhone-Neubau erforderlich.


23.11.2026: AdditiveMigration2026_11_23_000160_mobile_keybox_emergency aufDEV/Stage/PROD: verschluesselterNotfallcode, Fehler-/Offenlegungsmetadaten, failedTerminalstatus, partielleScopeUnique. PrivateDatei/Env/PG-Sicherungen vorAenderung, engerSourcepatch erhaelt Laufzeitabweichungen. Notfallflag nachMigration aktiviert; echteProvider-/PIN-Ausgabe bleibt geschlossen.50RollbackChecks jeInstanz, keineechtenProvider-/Hardwareaufrufe. Bericht/Rueckweg: CLUBUNIO-IGLOOHOME-APP.md.


23.11.2026: Migration2026_11_23_000170_chat_translation_languages vorCode aufDEV/Stage/PROD ausgefuehrt. Chat-Zielsprachevarchar20+Formatconstraint stattfixem5erEnum; Backendfreigabebleibtzentral24, UI unveraendertDE/EN. GezielteprivatePreferences-/Migrationsbackups undDateisicherungen, no paidproviderrequests, bestehendeBenutzerpraeferenzenunveraendert. Je47PGChecks/rollback. Rueckweg:Katalogverkleinern, neuegespeicherteCodes/Schemaerweiterungerhalten; Bericht CLUBUNIO-CHAT-TRANSLATION-LANGUAGES.md.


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

## Vorstand-Kennzeichnung - 30.11.2026

`Funktionen.Vorstand` aus vorhandenen PHPMaker-Sicherungsstaenden nach
`club_functions.is_board` uebernommen. Additive Migration 030010 plus getrennte,
hashgebundene Nachmigration: DEV Tenant4, Stage Tenant1/3, PROD Tenant12 je
40 Funktionen (31 Vorstand, neun andere). Mitgliederverknuepfungen, Konten und
Rechte nachweislich unveraendert; wiederholbar ohne Ueberschreiben manueller
Pflege. UI/API/DE/EN und Initialimport angepasst; eingefrorenen Delta-Vertrag
nicht ungeprueft erweitern. Quellen, Backup, Abnahme und Rueckweg:
[Vereinsfunktionen](CLUBUNIO-CLUB-FUNCTION-BOARD.md).

## Keycloak-Administrationsdesign (01.12.2026)

ClubUnio-Admin-Theme auf auth.clubunio.com erweitert: blaue Navigation,
abgerundete Arbeitsbereiche, mobiles Layout und korrigiertes Startseitenlogo.
Keine Datenmigration oder Auth-/Rechteaenderung. Rueckweg und Abnahme:
[Keycloak-Design](CLUBUNIO-KEYCLOAK-ADMIN-DESIGN.md).


## Mobile Mitgliedstatus/-typ (06.12.2026)

Status und Typ in Liste/Dossier, Bearbeitung nur Admin/Geschaeftsstelle mit
frischer API-Rollen-/Katalog-/Versionspruefung. Listenlookups gebuendelt und
mandantengebunden. Keine Migration; Backenddeployment und nativer Build offen.
[Umfang und Abnahme](CLUBUNIO-MOBILE-MEMBER-CLASSIFICATION-20261206.md).


## My Teams: Vereinsreihenfolge (07.12.2026)

Staff Trainer → Assistenten → weitere Funktionen; eigene Teams zuerst, zentrale
manuelle Vereinsreihenfolge mit Automatik. Keine Schemaänderung; Backenddeploy
und nativer Build separat. [Umfang und Prüfung](CLUBUNIO-TEAM-ORDER-20261207.md).


## Mobile Mitglieder / Teamreihenfolge auf Stage und PROD (07.12.2026)

Zwölf gezielte Runtime-Dateien; je21 native Kopiechecks und17 lesende Livechecks,
HTTPS200. PROD-Gate273 Erhaltungschecks, Wiederholung0Writes, Schema192 erhalten.
Keine DDL, Datenmigration oder Änderung vorhandener Vereinsreihenfolgen.
Aktueller nativer Build separat erforderlich, DEV nicht verändert.
[Auslieferung und Abnahme](CLUBUNIO-TEAM-ORDER-20261207.md).
