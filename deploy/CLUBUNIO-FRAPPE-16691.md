# ClubUnio am 30.12.2026 – Stilllegung und abgeschlossene ERP-Migration

## Stillgelegte Dienste auf dem Pi

Auf Betreiberauftrag sind LibreChat 0.8.9, n8n 2.50.22 und ihre jeweils
eigenen Datenbankcontainer MongoDB 8.0.40 und PostgreSQL 16.16 ausser Betrieb.
Die vier Container sind erhalten und haben die Neustartregel `no`.
In beiden Compose-Projekten liegen die betroffenen Dienste im inaktiven
Profil `retired`. Es gab keine weiteren Clients der Datenbanken. Die drei
Workflows waren deaktiviert. Ollama und MCP bleiben aktiv. Das Monitoring
erwartet die vier stillgelegten Dienste ausgeschaltet. Die Kontrolle ergab
46 andere laufende Container auf dem Pi und neun auf dem VPS.

Die private Sicherung auf dem Pi unter
`/root/clubunio-releases/cu-301226-1445/` umfasst Konfiguration, Images,
Dateien, Volumes und logische Datenbankexporte. Verzeichnis nur für root,
keine Kopie ins Repository. In einem internen Docker-Netz wurden beide
Exporte vor dem Abschalten wiederhergestellt und die Anwendungen gestartet.
Bei n8n stimmten die Prüfsummen der Workflows und des Zugangsdatenbestands
sowie der Migrationsstand überein. Bei LibreChat stimmten die Dokumentzahlen
in 75 Collections überein. Die anonymen Zugriffsprüfungen waren erfolgreich.
Die kalten Sicherungen wurden nach dem Stoppen mit den Volumes verglichen.
Die ursprünglichen Volumes bleiben erhalten.

Vor einer gesondert angeordneten Reaktivierung die Dateien gegen
`backup-checksums.json` prüfen, zuerst eine isolierte Wiederherstellung
mit den zugehörigen Zugangsdaten und aufgearbeiteten Sicherheitsbefunden
testen. Die kalten Sicherungen nie über bestehende Volumes schreiben.
Die aktuellen MCP- und Ollama-Einstellungen unverändert lassen. Zuerst
die betreffenden Datenbanken, dann einzeln die zugehörigen Anwendungen
aktivieren. Vor der externen Erreichbarkeit Zugriffsschutz, Dateibestand,
Anmeldung und Workflow-Status prüfen. Keine automatische Reaktivierung.

## Live-Abnahme am 30.12.2026

Auf ausdrücklichen Betreiberauftrag wurde der Lauf einmalig vorgezogen.
Die Freigabe ist vollständig verbraucht und aus beiden Patchaufträgen
entfernt. Der normale Termin bleibt 03:00 Uhr Europe/Zurich. Hostneustarts
und weitere Migrationen benötigen weiterhin eine separate Freigabe.

Alle zehn Sites laufen mit Frappe 16.69.1 und pypdf 7.4.2. Auf den acht
ERP-Sites ist ERPNext 16.64.2 aktiv. Das Wiki bleibt bei 3.7.0. Auf beiden
Hosts wurden die Kopieproben mit frischen Daten und die Wiederherstellung
der Site-Archive vor dem Live-Wechsel wiederholt. Nach dem Stoppen der
betroffenen Anwendungen wurden pro Site ein abschliessender SQL-Export
und pro Gruppe ein Site-Archiv mit den zugehörigen Konfigurationen erstellt.
Die Datenbankcontainer, insbesondere die beiden QA-Datenbanken, blieben
aktiv. Der allgemeine Scheduler-Status wurde beibehalten.

| Gruppe in Ausführungsreihenfolge | Sites | geprüfte Tabellen pro Site | bestätigte API-Geheimnisse | laufende App-Container |
| --- | ---: | ---: | ---: | ---: |
| ERP DEV | 1 | 32 | 3 | 6 |
| ERP-Pilot | 2 | 32 | 2 | 3 |
| Wiki DEV und Stage | 2 | 13 | 0 | 5 |
| QA 960126 und 960127 | 2 | 32 | 2 | 2 |
| Stage 253 | 1 | 32 | 0 | 3 |
| Stage 264 | 1 | 32 | 1 | 3 |
| ERP PROD | 1 | 32 | 1 | 6 |

Je Site genau ein Eintrag für `hash_user_api_secrets`, alle neun
ursprünglichen Werte über `check_api_secret` bestätigt. Keine Rotation
und kein verschlüsselter Altwert. Die geprüften Fachbestände, Benutzer,
Berechtigungen und Dateien blieben erhalten. Es traten nur die unten
beschriebenen technischen Änderungen auf. Die PDF-Rundläufe in Deutsch
und Englisch bestanden auch live. Schweizer QR-Rechnungen, Zahlungssperren
und synthetische Support-Vorgänge wurden nur auf der Kopie getestet.

### PROD-Beleg und Rückweg

- Quellstand `b52a8ba071efe83711f2da5d6cd131acc6e93541`
- Release `74d5428143bb42bcb07082b41c48e417`
- SHA-256 des versiegelten Plans `72a81ffb5ece656c0943073a7264e81c85c0248480f2abf236388c19489017cb`
- SHA-256 des unveränderten ClubUnio-Schemas `0a3f050c0c016c3a7078998f2489d3558c4869836abdc8b7b5201ee387b8e8ed`

Der Wrapper führte inspect, check und apply aus. Check und apply bestätigten
je 377 native Prüfungen. Keine Änderungen an geprüften ClubUnio-Tabellen
oder den 16 geschützten Runtime-Pfaden. Der Plan band die ERP-Probe,
Sicherung, Kandidaten und die SSO-Prüfung an das Owner-Kommando.
Die ERP-Migration betraf die separate MariaDB. Kein Hostneustart.

Private Belege und Rückweg auf jedem Host unter
`/root/clubunio-releases/cu-301226-1523/`. Dort liegen die geprüften
Image-Archive, die vorherigen Operatoren und Konfigurationen, pro Gruppe
`live-*/rollback.json`, SQL-Exporte, Site-Archiv und Abnahme. Alte Container
mit Suffix `-before-16691` sind gestoppt und ohne automatischen Neustart.
Bei einer Störung zuerst Schreibzugriffe sperren und den aktuellen Stand
sichern. Die früheren Versionen mit passender Datenbank, Site-Dateien
und Operatoren isoliert prüfen. Nach der Wiedereröffnung keine früheren
Exporte über neue Schreibvorgänge spielen. Kein isolierter Image-Rückwechsel.

### Betriebsprüfung und Besonderheiten

Die [beiden separaten Pi-Timer](owner-support-pilot/jobs89/README.md)
prüften zunächst noch die frühere Image-ID. Die nachgezogene Korrektur
bestand am 30.12. um 17:39 Uhr die Live-Prüfung. Diese Timer bei künftigen
Imagewechseln zusammen mit den Workern prüfen.

- DEV-Scheduler und Socket.IO reagierten zunächst nicht auf das reguläre
  Stoppsignal. Die Vorprüfungen stellten den Ausgangszustand vor jedem
  erneuten Anlauf wieder her. Nur der inaktive Scheduler wurde mit SIGINT
  beendet. Bei Socket.IO wurde nach dem Stoppen des Frontends geprüft,
  dass keine Clients mehr verbunden waren. Die DEV-Adressen blieben gleich.
- Die DEV- und PROD-Queues, Scheduler und Backends erreichten Datenbank
  und Redis. ERP-Ping, Socket.IO und Login funktionierten. Die vier
  Wiki-Lese- und Bearbeitungsdienste öffneten ihre Sockets. Die beiden
  QA-Module ohne Versionsattribut erlauben kein vollständiges `bench version`.
  Der Versionsnachweis erfolgte durch die installierten Python-Module.
- Die Prüfsummen des Stage-Bundles und die Operatorvorlage stimmen mit
  Stage 253 überein. Stage 264 behält die abweichenden Leserechte. Der
  Identitätsabgleich traf einmal auf den gestoppten Container und bestand
  den nächsten regulären Lauf. Die gesonderte Rollenprüfung und der
  Cache-Test bestätigten Web 0/1 und Operator 14/15. Die synthetische
  Belegprobe auf Stage 253 verwendet den geschützten Provisionierungsstand.
- Die beiden Stage-Gateways erreichen über `/login` per HTTPS den Status
  200. Bei Stage 253 verweist `/` wie zuvor auf HTTP-Port 8080.
  Bis zur getrennten Korrektur [direkt anmelden](https://sv-sissach-erp-pilot-stage.clubunio.com/login).
  Die Frontdoor-Container von Pilot und Stage verwenden den Log-Treiber
  `none`. Für sie wurden Nginx-Konfiguration, Hostjournal, Neustartzähler
  und interne HTTP-Ziele geprüft. Es gibt dort keine Docker-Zugriffslogs.
- Auf PROD prüft [check-public-sso.py](erpnext-prod/check-public-sso.py)
  den öffentlichen Keycloak-Pfad für DE und EN, den MFA-Parameter, das
  Callback-Ziel, den Reset-Link, den gesperrten Passwortzugang (HTTP 404),
  die Benutzerzuordnung und die Rollen. Der ältere Login-Test mit direkter
  Passwortanmeldung passt nur zur früheren Konfiguration. Keine persönliche
  MFA-Sitzung und kein Versand einer Passwort-Reset-Mail.
- Die Operatoren und die Wiederherstellungsprüfung sind auf das laufende
  MariaDB-Image gebunden. Die isolierten Tests für ERP, Registrierung, Stage
  und Sicherungen sowie der CRM-Wiederanlauf bestanden. Nach dem Wechsel
  liefen auf dem Pi 46 und auf dem VPS neun Container. Keine fehlgeschlagene
  Systemeinheit. LibreChat, n8n und ihre Datenbanken blieben gestoppt.

[Herstelleränderung der Benutzer-API](https://github.com/frappe/frappe/pull/50024)
und [pypdf-Sicherheitshinweis](https://github.com/advisories/GHSA-vxwm-8m4v-3m2w).
Die Schweizer Erweiterungen blieben erhalten. pypdf nicht unabhängig von Frappe überschreiben.

## Aktivierte Images

Basis `frappe/erpnext@sha256:fe348cace65fb7d28a0b774d7df57007cec03d2ab3056ffd6c9907af00fb7de6`.
Private Build-Dateien und nach Rolle getrennte Image-Nachweise liegen je
Host unter `/root/clubunio-releases/cu-301226-1445/`. Vor Verwendung den
lokalen Image-Digest und die installierten App-Versionen abgleichen.

| Einsatz | Image-ID ohne Präfix sha256 |
| --- | --- |
| Pi DEV mit Owner-Erweiterung | `0e47b0d121a3755cef61bdd26b6fb6bf02650a7f6ae79d0ae66021e7faf048f4` |
| Pi Pilot, QA und Stage | `719b8776927168223d83d3e3e42e7253411abe7ea410c1f682354f94c6553b31` |
| Pi Wiki | `cb237117517a8f8699394da67d024e5c973adc52c242f37d4e79dcdd63d3d5e7` |
| VPS ERP PROD | `2a708debe69d63932f5217b8a9c63172f8e59b46312128be587cf1b9ef7576e0` |

## Kopieproben am 30.12.2026

Alle zehn Sites aus acht Anwendungscontainern wurden vorab aus ihren
Datenbanken in temporäre, intern vernetzte MariaDB- und Redis-Container
übernommen. Eigene App-Container verwendeten die Site-Konfiguration für
die Kopie mit gesperrtem Mailversand und Scheduler. Die Probe verwendete
keinen bestehenden Datenbankendpunkt als Migrationsziel.

| Kopie | geprüfte API-Geheimnisse | Ergebnis |
| --- | --- | --- |
| DEV | 3 | bestanden |
| ERP-Pilot, zwei Sites | 2 | bestanden |
| Wiki, zwei Sites | 0 | bestanden |
| QA 960126 und 960127 | 2 | bestanden |
| Stage 253 und 264 | 1 | bestanden |
| ERP PROD | 1 | bestanden |

Die neun vorhandenen Geheimnisse wurden nach der Migration mit der
neuen Frappe-Funktion validiert. Keine neuen Schlüssel für Live-Benutzer.
Keine genutzten Flow-Agenten, Sitzungen oder Flow-Tools vom Typ Server.
Alle 25 vorherigen Toolnamen blieben je Site erhalten. Der Vergleich ergab
technische Löschvermerke und neu angelegte Workspace-Rollenzuordnungen
mit gleicher Wirkung. Im Wiki wurde je Site nur das Feld creation einer
Rolle neu geschrieben. Namen und Rechte blieben gleich. Kein Verlust
von Bestandskommentaren. PDF-Schreib- und Lesetest auf jeder Kopie.
Auf der PROD-Kopie zusätzlich DE/EN-QR-PDFs einschliesslich Textextraktion,
Schweizer Zahlungssperren, Keycloak-Zuordnung, Support-REST mit synthetischen
Daten und bestehendem API-Zugang, Rechte und Wiederholbarkeit geprüft.
Die temporären Container und Netze wurden entfernt. Keine echte Anmeldung
mit persönlicher MFA. Vorabprobe und Live-Freigabe getrennt nachweisen.

## Abnahmekriterien für den Wartungslauf

1. Exklusive Sperre, keine parallelen Sicherungen oder Releases. Den aktuellen
   Stand von main und alle Instanzen prüfen. Pro Site frische Sicherung von
   Datenbank, Site-Verzeichnis samt Verschlüsselungsschlüssel, Konfiguration,
   Images und Operatoren erstellen und isoliert wiederherstellen. Flüchtige
   QA-Datenbanken nicht stoppen. Bestehende Rückfallcontainer nicht starten.
2. Zuerst DEV, dann die beiden ERP-Pilotsites, Wiki DEV und Stage, QA 960126
   und 960127, ERP Stage 253 und 264, zuletzt ERP PROD. Pro Site auf einer
   isolierten Kopie mit eigener MariaDB und Redis testen. Mailversand und
   Scheduler gesperrt halten. Die produktiven Worker vor der jeweiligen
   Aktivierung kontrolliert anhalten und das bisherige Scheduler-Verhalten
   anschliessend wiederherstellen. Images und Assets konsistent wechseln.
   Keine Änderung an RunCloud.
3. Vorher alle Benutzer-API-Schlüssel auf Lesbarkeit und hinterher über
   `frappe.utils.password.check_api_secret` gegen das ursprüngliche Geheimnis
   prüfen. Keine Rotation bestehender Zugangsdaten. Kein verbleibender
   verschlüsselter Altwert. Bei fehlenden Zugangsdaten oder abweichenden
   Rollen stoppen. Die Unterstützung für die ältere API dient dem Betrieb
   vor der Migration. Auf der neuen Version kein Rückfall auf das Auslesen.
4. Die laufenden Operatoren je Umgebung separat mit ihren lokal gültigen
   Rechten prüfen. Die Änderung an `deploy/erp-master/permissions.py` gezielt
   übernehmen. Insbesondere Stage 253 als Quelle des Onboarding-Bundles
   und die abweichende Leseregel für 264 erhalten. Die von der Aktivierung
   betroffenen Prüfsummen in Bundle, Operator und Imagebindungen vor dem
   Umschalten gemeinsam prüfen und dokumentieren. Keine fremden Änderungen
   überschreiben. Die früheren Owner-Installations- und DDL-Pläne nicht
   erneut ausführen.
5. `bench --site SITE migrate` ohne übersprungene Patches auf der Kopie.
   Vorher prüfen, dass keine Server-Tools oder genutzten Flow-Daten von den
   neuen Patches betroffen sind. Bestandszeilen vergleichen. Zulässig sind
   technische Löschvermerke für Property Setter, Desktop Icon und Navbar Item
   sowie neue Zeilen-IDs für unveränderte Workspace-Rollen. Bei Wiki ist zusätzlich nur der beobachtete technische
   Erstellungszeitpunkt einer Rolle zulässig. Vorhandene
   Kommentare, Rechte pro Objekt und Benutzer, Integrationen und Fachbestände
   müssen erhalten bleiben. PDF-Einlesen, deutsche und englische QR-Rechnungen,
   gesperrte Zahlungen, API-Rollen, MFA, Passwort-Reset, SSO, Wiki, Worker,
   Socket.IO, ERP-Ping sowie Logprüfung einbeziehen.
6. Vor PROD zusätzlich [Release-Gate](CLUBUNIO-PROD-RELEASE-GATE.md) mit
   neuem versiegeltem Plan, inspect, check und apply auf frischen Kopien.
   Der ClubUnio-Datenbankstand darf sich dadurch nicht ändern. Die separate
   ERP-Migration im geprüften Owner-Kommando an die ERP-Kopieprobe binden.
   Bei Fehlern die nächste Stufe sperren. Ein Image-Rückwechsel allein macht
   die geänderte Speicherung der API-Schlüssel nicht rückgängig. Den zuvor
   geprüften gemeinsamen Rückweg für Datenbank, Site, Apps und Konfiguration
   vor Wiederaufnahme des Schreibbetriebs benutzen. Bei bereits erfolgten
   neuen Schreibzugriffen keine Sicherung über neuere Daten spielen.
7. Nach jedem Schritt Live-Version, API-Erreichbarkeit, HTTPS, Rechte,
   Dateien und Betriebsprotokolle prüfen. Abschliessend Releasebeleg und
   Migrationsplan aktualisieren, vollständig testen und synchronisieren.
