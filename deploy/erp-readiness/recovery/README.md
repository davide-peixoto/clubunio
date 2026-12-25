# Wiederherstellungsprobe ERPNext Stage 264

Am 25.12.2026 ab ca. 21.25 Uhr MEZ wurde die bestehende Site des FC Auenblick Stage auf dem Stage-Pi lesend gesichert und zweimal in getrennte, kurzlebige Testsysteme zurückgespielt. Die laufende Site und ihre Datenträger wurden nicht überschrieben.

| Kontrolle | Ergebnis |
| --- | --- |
| Logischer MariaDB-Dump, Site-Dateien und öffentliche ClubUnio-App auf dem Pi | 3 Sekunden, insgesamt 1 346 654 Byte komprimiertes SQL und TAR-Dateien |
| Tabellen und Sequenzen | 796 InnoDB-Tabellen, drei leere MyISAM-Tabellen und sechs Sequenzen |
| Datei- und Archivabgleich | TAR-Vergleich am Ursprung und nach Entpacken je Kopie, SHA-256 über alle drei Archive |
| Dateiinhalt | Fünf öffentliche Dateien, keine privaten Uploads vorhanden. Private Verzeichnisse im Sicherungsumfang. |
| Wiederherstellung für Module | 30 Sekunden einschliesslich Prüfung |
| Wiederherstellung für Buchungen | 33 Sekunden einschliesslich Prüfung |
| Integritätsprüfung | Je 799 Tabellen mit OK bei mariadb-check --quick und bytegleicher SQL-Rückexport einschliesslich Sequenzen |
| Frappe | Je eine Company und vier installierte Apps, erfolgreicher Start im Python-Kontext mit eigener DB und eigenem Redis |
| Isolation | Je ein Docker-Netzwerknamespace ohne externe Netzwerkschnittstelle. Nur Loopback. Keine Ports, Webserver, Worker, SSO-Mounts oder externen Netzwerke. Frappe-Mail stumm, Scheduler pausiert, MariaDB-Events aus. |

## Ablauf auf dem Stage-Pi

1. Nur für den vorhandenen 264-Aufbau mit lokalen Docker-Images, root, Bash, zstd, OpenSSL und Python. Keine laufenden anderen qa264-Testkopien. Genügend RAM und freien Platz in /dev/shm prüfen. Während des kurzen Dumps keine Migrationen oder Dateiänderungen einplanen. Für eine spätere Wiederholung sicherstellen, dass die drei nichttransaktionalen Log- und Suchtabellen weiterhin leer sind.
2. Mit `bash backup.sh` ausführen. Das Skript erwartet tmpfs ohne Swap und legt ein neues privates Arbeitsverzeichnis an. Keine Archive oder Konfigurationsdateien herunterladen. Die Sicherung enthält die Site-Konfiguration einschliesslich vertraulicher Schlüssel. Nur die zur Wiederherstellung benötigten Daten bleiben kurzzeitig im RAM. Logs, Sperrdateien, ältere Backups und externe Anmeldedaten aus gesonderten SSO-Mounts bleiben aussen vor.
3. `bash restore.sh` startet zwei voneinander getrennte Kopien mit frischen Datenbankkennwörtern und lokalen Diensten. Die Datenbank jedes Testsystems liegt auf tmpfs. Die App erhält ein schreibgeschütztes Image und die kopierte App. Das Skript prüft beide Kopien vor den fachlichen Tests. Keine produktiven Benutzer anmelden. Die passive App beendet sich nach drei Stunden.
4. Nach Ende beider Tests `bash cleanup.sh` ausführen. Das Skript prüft zuerst DB-Bindungen und Netzwerkzugehörigkeit beider Kopien und entfernt dann genau die Testsysteme und den RAM-Arbeitsordner. Bei einem abgebrochenen oder abgelaufenen Lauf die verbliebenen Ressourcen einzeln anhand von Mounts und Image-IDs kontrollieren. Niemals den Stage-Stack oder dessen Volumes löschen.

## Grenzen

Die Probe misst die lokale Rücksicherung eines kleinen Testvereins auf demselben Host. Sie belegt weder ein dauerhaftes externes Backup noch dessen Verschlüsselung, Aufbewahrungsfrist, ein Wiederanlaufziel bei Hostverlust oder die Wiederherstellung externer Identitätsdienste. Redis-Sitzungen werden bewusst verworfen. Der Datenbank-Snapshot ist transaktional für InnoDB. Dateisystem und Datenbank wurden getrennt aufgenommen. Eine konsistente Vollsicherung unter parallelen Dateischreibvorgängen setzt ein abgestimmtes Sicherungsfenster voraus. Das Verfahren ist nur für diesen Stage-Test bestimmt.
