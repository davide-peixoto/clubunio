# Betreiber-ERP auf dem Test-Pi · cu_owner_issue 1.0.0

26.12.2026 · [Supportrechte und Grenzen](../rights.md)

Die Erweiterung ist für die gemeinsame Site `erp-dev.clubunio.com` aktiv.
Sie korrigiert die Kundenbindung ausschliesslich für neue Issues der
beiden technischen Schnittstellen. [Bindungsprüfung](app/cu_owner_issue/binding.py)
und [Dokumentereignisse](app/cu_owner_issue/hooks.py) ändern weder ERPNext
noch die API-Rechte. Kein Einsatz auf Vereins-Sites oder PROD.

## Abnahme

* Frappe 16.56.0, ERPNext 16.55.0 und ERPNextSwiss 1.34.1.
* Basis `clubunio-erp-dev:v16`,
  `sha256:21f0bb2bae99bcd44e43a23ae35e8867b9ec047aecbf9425c2cb53d5372f13bc`.
* Ziel `clubunio-erp-dev:issue-1.0.0`,
  `sha256:768bac87428c5c54b290afde087fee889b1da432c34f3440febe72fe32a9f045`.
* Verschlüsselte Sicherung vor Umstellung,
  `sha256:84a4c6fc402f35322c9a0b25a5850d5d1f650a1a92ba3d34b2036f0a688b28e5`.
* Isolierter Restore mit eigener Datenbank, Redis und internem Netz.
  [REST-Tests](native.py) für DEV und Stage mit identischer lokaler Ticket-ID,
  erneutem Lesen des Kunden und Ablehnung von unpassender Vereinsreferenz,
  URL, Umgebung, Antwortanlage und Zahlung. Kein Mailversand.
* Der erste Wechsel wurde automatisch zurückgenommen und der alte Stand
  verifiziert. Der Installationsprozess hatte die Hooks bereits vor dem
  Installieren zwischengespeichert. Die [Site-Prüfung](site.py) öffnet
  seither nach der Änderung einen frischen Frappe-Kontext. Installation,
  Prüfung, Entfernung, erneute Installation und erneute Prüfung liefen
  damit auf dem Restore erfolgreich.
* Zweiter Wechsel in 37 Sekunden einschliesslich Pings über alle vier
  Python-Dienste. Das ist die Dauer der Umstellung, keine gemessene
  Ausfallzeit. Backend, beide Queues und Scheduler behielten ihre Adressen.
  Datenbank, Redis, Websocket und Frontend liefen durch. Der Konfigurator
  verwendet bei der nächsten Ausführung ebenfalls das neue Image.
* Beide Hooks je einmal registriert. Daten- und Rechteabgleich, öffentlicher
  Ping und acht GET-Prüfungen über die beiden Laravel-Clients erfolgreich.
  Auf dem verbundenen System null Issues, Antworten und Mails in der Queue.
  Keine Testfälle angelegt. Der bereits vorher verweigerte Datenbankzugriff
  aus `queue-short` bleibt bestehen (MariaDB 1045).

## Betrieb und Rückweg

Der [Runner](release.py) ist an den privaten Pi-Ordner
`/root/clubunio-releases/owner-issue-app-20261226` gebunden.
Die gesicherte Konfiguration und die Prüfbelege bleiben dort.
Für die unmittelbare Nachkontrolle im Einsatzordner
`python3 release.py verify` ausführen. Der Vergleich setzt unveränderte
Fachbestände seit der Installation voraus.

Für eine Wiederholung einen eigenen privaten Release-Ordner und neue
Version anlegen, die Bindungen in den Skripten entsprechend prüfen.
Nur Dockerfile, app und cu_owner_issue.pth in den Build-Kontext aufnehmen.
Die [Pi-Sicherung](../../owner-support-test/pi-backup.py) als
`python3 pi-backup.py` vor der Erstinstallation im Einsatzordner erstellen.
Anschliessend `python3 probe.py`, `python3 release.py check`,
`python3 release.py apply` und `python3 release.py verify`.
Die Probe benötigt den gesicherten Stand ohne die App.

Für einen unmittelbaren Rückweg bei unverändertem Konfigurationsstand
`python3 release.py rollback` ausführen. Der Runner entfernt die App aus
der Site-Registrierung, stellt App-Listen und Compose-Override wieder her
und wechselt die Python-Dienste einzeln zurück. Er ersetzt keine Datenbank.
Bei zwischenzeitlichen Änderungen zuerst die Konfiguration mit `before/`
abgleichen und die Rücknahme gezielt anpassen. Nach der Rücknahme die
Eskalation sperren, bis die Kundenbindung erneut geprüft ist.
