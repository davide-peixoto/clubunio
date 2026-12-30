# Betreiber-ERP · geprüfte Hintergrundaufgaben auf DEV und Stage

26.12.2026 · [Einzelprüfung aller 89 Methoden](matrix.md) · [Voraussetzungen der Hintergrunddienste](../queue-fix/README.md)

## 30.12.2026 um 17:39 Uhr – Freigabe für Frappe 16.69.1

Nach der [Frappe-Migration](../../CLUBUNIO-FRAPPE-16691.md) erwarteten
Timer und Wiederherstellungsprobe noch das vorherige Image. Die Prüfung
stoppte `preferences` um 16:17 und 17:17 Uhr vor der Ausführung.
`counts` verwendet dieselbe Prüfung und war erst am Folgetag wieder fällig.
Auf Betreiberauftrag wurde die Korrektur einmalig vorgezogen.

- Beide Skripte verwenden jetzt die geprüfte DEV-Image-ID
  `sha256:0e47b0d121a3755cef61bdd26b6fb6bf02650a7f6ae79d0ae66021e7faf048f4`.
  Die isolierte Probe verwendet die MariaDB- und Redis-Digests des Pi.
- Eine frische, verschlüsselte Sicherung der DEV-Site wurde in einem
  internen Docker-Netz wiederhergestellt. Alle 91 Zeitpläne und die
  Quelltext-Hashes der beiden Methoden stimmten überein. Beide Methoden
  bestanden je zwei Durchläufe mit Testdaten. Ein unbekannter Auftrag
  wurde abgewiesen. Die anderen 89 Methoden bleiben gesperrt.
- Bei pausierten Einzeltimern wurden Runner, Restore-Skript, Inventar und
  Beleg gemeinsam erneuert. Die systemd-Units, `execute.py`, `native.py`
  und die allgemeine Scheduler-Pause blieben unverändert.
- Die beiden Einzelläufe auf dem Pi endeten mit Exit-Code 0. Das Journal
  bestätigte `counts OK` um 17:39:45 und `preferences OK` um 17:39:49 CET.
  Alle 31 Einstellungsdatensätze blieben erhalten. Beide Cachewerte stimmten
  mit der Datenbank überein. Mailwarteschlange und Schedulerprotokoll blieben
  leer. Beide Timer waren aktiv und für den Systemstart eingerichtet.
  Alle 46 laufenden Container behielten ihre IDs. DEV, Stage, ERP-Ping
  und Socket.IO antworteten über HTTPS mit Status 200.

Der private Beleg und die Vorversionen liegen auf dem Pi unter
`/root/clubunio-releases/cu-301226-1737-owner-jobs/`. Bei einem Rückwechsel
die Einzeltimer anhalten und die vier zusammengehörigen Dateien aus
`before/` wiederherstellen. Der alte Beleg sperrt das neue Image.
Erst mit passendem Restore-Beleg die Timer wieder aktivieren.
Keine Einstellungsdaten zurückspielen.

Bei jedem Wechsel des ERP-DEV-Images die beiden Image-Bindungen und die
Restore-Abhängigkeiten vorab abgleichen. Im Verzeichnis `jobs89` mit
Python 3.11+ und `cryptography` zuerst `python3 -B -m unittest test_timer`
ausführen. Auf dem Pi eine neue Sicherung isoliert prüfen, die Zeitpläne
abgleichen und den neuen Beleg zusammen mit dem Runner übernehmen.
Anschliessend `timer.py verify`, beide Einzelläufe und das Journal prüfen.
Ein laufender Container allein belegt die Funktion der Timer nicht.

## Frühere Prüfung vom 30.12.2026 vor Frappe 16.69.1

Die Positivliste bleibt auf counts und preferences beschränkt. Der neue
Restore prüft Anzahl, Eindeutigkeit und den SHA-256 der vollständigen
Zuordnung von Methoden zu Frequenz und Cron-Ausdruck. 91 Registrierungen,
davon 89 gesperrt. Die bisherige Matrix dokumentiert den 26.12.
87 Methoden einschliesslich der beiden erlaubten haben unveränderte Takte.
Entfallen sind rename_gle_sle_docs und repost_incorrect_valuation_entries.

| Neue Methode | Takt | Grund der Sperre |
| --- | --- | --- |
| erpnext.stock.stock_ledger_audit.audit_stock_ledger_entries | Weekly | Lagerprüfungen einreihen |
| frappe.flow.knowledge.ingest.sync_due_sources | Daily | Quellen importieren |
| frappe.flow.triggers.dispatch_scheduled | 0/5 * * * * | Flows auslösen |
| frappe.integrations.frappe_providers.trial_feedback.retry_pending_feedback | Hourly | Externe Zustellung wiederholen |

Alle vier blieben im Restore und im Betrieb gesperrt. Der neue Nachweis
stammt aus einer frischen verschlüsselten Sicherung. Die beiden zugelassenen
Methoden bestanden je zwei Testläufe mit unveränderten Quelltextprüfungen
sowie die anschliessenden systemd-Einzelläufe. [Wartungsbeleg](../../CLUBUNIO-HOSTS-20261230.md).

## Historischer Stand vom 26.12.2026

Die gemeinsame Test-Site `erp-dev.clubunio.com` nutzt je einen eigenen
systemd-Timer für zwei native Frappe-Methoden. Die übrigen 87 bleiben gesperrt.
`pause_scheduler=true` und alle 89 Registrierungen bleiben unverändert.
Ein allgemeiner Start würde laut Fälligkeitsprüfung sämtliche Jobtypen
berücksichtigen. Die beiden Timer arbeiten unabhängig von den vorhandenen
ClubUnio-Synchronisationen. Die Ausführung erfolgt im Backend mit eigenem
Frappe-Kontext ohne zusätzlichen Scheduler- oder Datenbankzugang.

| Timer | Ortszeit Europe/Zurich | Aufgabe |
| --- | --- | --- |
| `clubunio-owner-safe-counts.timer` | täglich 05:41 | Zwischengespeicherte Anzeigezähler verwerfen, damit die nächste Abfrage sie neu berechnet. Die Nachrichten bleiben erhalten. |
| `clubunio-owner-safe-preferences.timer` | stündlich zur Minute 17 | Lokale Ansichtseinstellungen aus Redis per Insert oder Update nach `__UserSettings` übernehmen. |

Der [Runner](timer.py) prüft Pi, Container, Netzwerkadresse, Volume, das im
Restore geprüfte Image und die [Ausführungsdatei](execute.py). Diese prüft
zusätzlich Site, Scheduler-Pause, installierte Apps, Notification-Hooks,
Jobtyp, Originalfrequenz und Quelltext-Hash der freigegebenen Methode.
Ein aktives ERP-Mailkonto oder eine befüllte Mailwarteschlange sperrt die
Ausführung. Bei Änderungen den Grund prüfen und vor einer Freigabe auf
einer neuen Wiederherstellung testen.

## Nachweise

1. Im privaten Pi-Ordner `/root/clubunio-releases/owner-jobs89-20261226`
   wurde mit [pi-backup.py](../../owner-support-test/pi-backup.py) eine
   neue verschlüsselte Sicherung erstellt. [restore.py](restore.py)
   prüfte und entschlüsselte sie und lud die Daten in eine eigene temporäre
   MariaDB mit separatem Redis und einem extern isolierten Docker-Netz.
   Keine geteilten Site-Volumes. Die temporären Dienste wurden entfernt.
2. [native.py](native.py) erfasste auf dieser Kopie Methoden, Takte, Fälligkeit
   und direkte Aufrufe per Quelltextanalyse. Alle 89 Einträge waren fällig.
   Die 87 zurückgestellten Methoden wurden nicht ausgeführt. Beide erlaubten
   Methoden bestanden je zwei Durchläufe mit synthetischen Cachewerten.
   Geprüft wurden Invalidierung, genau ein gespeicherter Einstellungsdatensatz,
   Ablehnung eines unbekannten Auftrags und leere Mail- und Schedulerprotokolle.
3. Auf dem Pi bestand die Prüfung der Unit-Dateien. Der Installer startete
   beide Services einzeln, danach aktivierte er die Timer. Das Journal belegt
   `counts OK` um 12:03:07 und `preferences OK` um 12:03:08 CET.
   Nach der Übernahme von neun vorhandenen Cacheeinträgen enthielt
   `__UserSettings` neun Zeilen. Die Mailwarteschlange und Scheduled Job Log
   blieben leer. Beide Timer waren aktiv und für den Systemstart eingerichtet.
   Die ersten regulären Zeitpunkte nach der Einrichtung waren 12:17 CET
   und 05:41 CET am Folgetag. Es gab keinen Containerneustart.

## Kontrolle und Rückweg

Im privaten Einsatzordner wurden `python3 pi-backup.py`, `python3 restore.py`
und einmalig `python3 timer.py install` ausgeführt. Sicherungen, Laufzeitbelege,
Analyseergebnis und Schlüssel bleiben ausschliesslich auf dem Pi. Für Kontrollen
`python3 timer.py verify` und
`journalctl -u clubunio-owner-safe-counts.service -u clubunio-owner-safe-preferences.service`
verwenden. Bei inaktiven Einmal-Diensten kann systemd den Status bereits
verworfen haben. Den letzten tatsächlichen Erfolg im Journal prüfen.

Bei unveränderten Units deaktiviert und entfernt `python3 timer.py remove`
ausschliesslich diese beiden Timer und Dienste. Bereits synchronisierte
Benutzereinstellungen bleiben erhalten. Bei einem künftigen Wechsel zum
allgemeinen Scheduler vorher die Einzeltimer stoppen und alle übrigen
Methoden separat absichern. Ein Entfernen von `pause_scheduler` allein würde
die Positivliste umgehen.
