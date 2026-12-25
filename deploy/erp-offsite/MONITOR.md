# Überwachung und Wiederanlauf der ClubUnio-Sicherungen

## Betriebsplan

Die lokale Überwachung läuft alle 15 Minuten zu den Minuten 07, 22, 37 und 52 UTC. Sie prüft die vier vorhandenen Zeitpläne, den ERP-Offsite-Dienst und den Timer für die Wiederherstellungsprobe. Fehler der Kernjobs führen zu einem fehlgeschlagenen Dienst. Die getrennte Warnung legacy_borg bleibt sichtbar, solange der Altjob keine erfolgreiche Sicherung belegt. Der private Status backup-health.json und das systemd-Journal enthalten keine Kundendaten. Eine Warnung im Journal allein garantiert keine Zustellung an eine Person.

Die wöchentliche Probe ist sonntags um 05:30 UTC vorgesehen. Sie lädt alle zehn Teile der ClubUnio-Sicherung aus Google Drive, gleicht sie gegen das lokale Manifest ab und entschlüsselt sie. Die vier Datenbanken werden nacheinander in einem neuen PostgreSQL-16-Cluster über einen privaten Unix-Socket wiederhergestellt. Die Rollen werden geprüft, aber nicht eingespielt. Die Archive werden vollständig im Speicher gelesen. Für ERP erfolgt der Import je Site in eine netzwerklose temporäre MariaDB mit einer Obergrenze von 600 MiB für das Datenverzeichnis. Bei geändertem Image oder grösseren Datenbeständen die Dimensionierung und die Versionsbindung vor einer Anpassung prüfen. Der Probelauf ersetzt keinen Wiederanlauf auf einem anderen physischen Host.

Der Aufbewahrungsplan markiert alle Sicherungen der letzten 30 Tage, jeweils den jüngsten Stand der letzten 12 belegten Kalenderwochen und der letzten 12 belegten Kalendermonate als Mindestbestand. Andere Stände werden zur Prüfung gezählt. Weder lokal noch auf Drive löscht der neue Dienst Archive. Die bestehende lokale CRM-Frist von 30 Tagen bleibt unverändert. Der Dienst warnt bei weniger als 5 GiB freiem Platz am lokalen Sicherungsziel.

## Installation und Rückweg

Nur als versiegeltes Backup-Release auf dem VPS mit installiertem ERP-Offsite-Paket. Gemäss CLUBUNIO-PROD-RELEASE-GATE.md die drei Skripte backup_health.py, backup_postgres_probe.py und backup_erp_probe.py sowie die vier Units clubunio-backup-health und clubunio-backup-rehearsal und install_monitor.py versiegeln. Das Owner-Kommando startet install_monitor.py mit /usr/bin/python3. Keine DDL, keine fachlichen Änderungen und keine geänderten Runtime-Hashes. Die Installation erfordert die erfolgreichen Erstprüfungen der Drive-Datenbanken und der ERP-Archive. Bei Fehlschlag nur neue Timer deaktivieren, laufende Rückleseprüfungen beenden lassen und nur die geprüften neuen Unit-Dateien und drei Skripte zurücknehmen. Den bisherigen Backupbetrieb und die Archive erhalten.

Nach Hostverlust zuerst getrennte Schlüssel und ein unabhängiges Drive-Lesekonto bereitstellen, Versionen und Hashes prüfen und die Daten in einer isolierten Umgebung ohne Versand rekonstruieren. Vor Umschalten Identitäten, Dateizugriffe, Mandanten und Salden prüfen. Eine Wiederherstellung von Vereinsdaten in PROD oder die Aktivierung eines Anbieters ist kein Teil dieser Prüfung.
