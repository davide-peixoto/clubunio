# Hintergrunddienste des Betreiber-ERP auf dem Test-Pi

26.12.2026 · [Vorbefund und Rollen](../rights.md) · [Prüfprogramm](queue.py)

## Ergebnis

Auf der gemeinsamen DEV-/Stage-Site `erp-dev.clubunio.com` konnte nur das
Backend die MariaDB erreichen. In allen drei weiteren Python-Containern
wurde Fehler 1045 vor der Änderung mit einem Frappe-Verbindungsversuch
reproduziert. Die Site hat ein eigenes Datenbankkonto. Die vorhandene
Backend-Regel galt nur für dessen einzelne Containeradresse.

| Dienst | Adresse im internen Netz | Datenbankrechte |
| --- | --- | --- |
| backend | 172.19.0.8 | unverändert |
| queue-short | 172.19.0.5 | SELECT, INSERT, UPDATE, DELETE |
| queue-long | 172.19.0.7 | SELECT, INSERT, UPDATE, DELETE |
| scheduler | 172.19.0.6 | SELECT für die Prüfung des Site-Zugangs |

Die drei zusätzlichen Hostregeln verwenden das bestehende Site-Konto und
denselben Authentifizierungsnachweis. Jede Regel gilt für eine einzelne
Adresse und die exakte Site-Datenbank. Der Unterstrich im Datenbanknamen ist
als Literal geschützt. Es gibt keine neuen globalen, Schemaänderungs- oder
Weitergaberechte. Keine Container neu gestartet. Die Backend-Rechte wurden
mit dem gesicherten Stand verglichen. PROD und Vereins-Sites blieben unberührt.

Nach Installation und erneut bei der Nachkontrolle gelang in allen vier
Diensten ein SQL-Aufruf über Frappe. In beiden Durchläufen hat das Backend
je einen echten asynchronen Leseauftrag auf `short` und `long` eingereiht.
Geprüft wurde die Rückgabe der Priorität CU-P1 über `frappe.client.get_list`.
Am Ende meldete jeder Worker zwei erfolgreiche Jobs und den Status `idle`.
Die E-Mail-Warteschlange und das Protokoll geplanter Aufgaben waren leer.

## Was läuft und was pausiert bleibt

Die beiden Queue-Worker können explizit eingereihte Aufträge bearbeiten.
Die synchronen REST-Zugriffe und die systemd-Timer
`clubunio-dev-owner-erpnext.timer` auf dem Pi sowie
`clubunio-stage-owner-erpnext.timer` auf dem VPS arbeiten unabhängig vom
Frappe-Scheduler. Beide Timer waren nach der Änderung aktiv.

Auf der Site war `enable_scheduler=1` mit 89 nicht gestoppten Jobtypen
hinterlegt. Wegen des fehlenden Zugangs konnte der Scheduler die Site nicht
regulär bearbeiten. Vor der Freischaltung wurde `pause_scheduler=true` in
der Site-Konfiguration gesetzt, damit keine ungeprüften Aufträge anlaufen.
Der Scheduler-Prozess läuft. Die automatische Frappe-Planung bleibt pausiert.

Vor einem bewussten Wiederanlauf die aktiven Jobtypen, Fälligkeiten,
externen Integrationen, Finanzaktionen und Mailpfade auf einer isolierten
Wiederherstellung prüfen. Nur freigegebene Jobtypen zulassen und die konkret
benötigten Rechte für deren Planung im Test belegen. Nach Freigabe auf dem
Pi die aktuelle Site-Konfiguration separat sichern und ausschliesslich
`pause_scheduler` entfernen. Die erste Ausführung anhand von Scheduled Job Log,
Worker-Ergebnissen und Mailwarteschlange kontrollieren. Bei unerwarteten
Aufträgen die Pause sofort wieder setzen. Bereits eingereihte Arbeit separat
prüfen. Keine pauschale Löschung von Jobs.

## Betrieb und Rückweg

Der private Ordner `/root/clubunio-releases/owner-queue-20261226` enthält
`site.before`, `backend.before` und `record.json` mit Modus 0600.
Die ersten beiden Dateien enthalten vertrauliche Informationen.
Sie bleiben auf dem Pi. Nur das Programm wird versioniert.

Im genannten Ordner als root wurden `python3 queue.py check`,
`python3 queue.py apply` und `python3 queue.py verify` ausgeführt.
Die ersten beiden setzen den ursprünglichen Zustand voraus. Für spätere
Kontrollen mit unveränderter Konfiguration nur `verify` einsetzen.
Beim Containerwechsel, bei Image-Updates und bei einer Passwortrotation
Adressen, Site-Bindung und alle vier Zugänge erneut prüfen. Veraltete Regeln
vor einer Wiederverwendung der betreffenden Adressen abschalten.

Für den unmittelbaren Rückweg bei unverändertem Stand zuerst neue Aufträge
anhalten und die Warteschlangen prüfen. `python3 queue.py rollback` prüft
die gesicherten Hashes, entfernt nur die drei hinzugefügten Hostkonten und
stellt die vorherige Site-Konfiguration wieder her. Damit entfällt der
Datenbankzugang für Worker und Scheduler wieder. Bei Teilinstallation oder
Abweichungen die drei Regeln und die aktuelle Konfiguration einzeln prüfen.
MariaDB-Berechtigungsänderungen sind nicht transaktional. Keine fremden
Konten entfernen oder seitdem geänderte Einstellungen überschreiben.
