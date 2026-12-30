# ClubUnio am 30.12.2026 – Stilllegung und Vorbereitung der ERP-Migration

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

## Einmalige Migrationsfreigabe

Am 30.12. freigegeben für den regulären Lauf um 03:00 Uhr Europe/Zurich.
Der erste vorgesehene Termin ist der 31.12.2026. Gegenstand ist nur der
Wechsel von Frappe 16.68.0 auf 16.69.1 und pypdf 6.21.4 auf 7.4.2 samt
zugehörigen Frappe-Patches. Das geprüfte offizielle Basisimage enthält auch
ERPNext 16.64.2. Keine Hostneustarts und keine weiteren Fachmigrationen.
Bisher keine Live-Aktivierung. Nach Erfolg je Site vermerken und die
Freigabe nach dem letzten erfolgreichen Wechsel schliessen.

[Herstelleränderung der Benutzer-API](https://github.com/frappe/frappe/pull/50024)
und [pypdf-Sicherheitshinweis](https://github.com/advisories/GHSA-vxwm-8m4v-3m2w).
Ziel ist ein einziger geprüfter Wechsel mit den jeweils vorhandenen Schweizer
Erweiterungen. pypdf nicht unabhängig von Frappe überschreiben.

## Verifizierte Kandidaten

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
