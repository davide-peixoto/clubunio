# Isolierte ERPNext-Produktivsoftware

Produktiver CH-Nachzug vom03.12.2026: Swiss Accounting Software0.0.6 im
getesteten abgeleiteten Image auf allen sieben Appdiensten. Zahlungsautomatisierung
gesperrt; Gesellschaft/Fachdaten erhalten. Das urspruengliche `images.expected.json`
beschreibt die Erstinstallation; der aktuelle App-Imagehash steht im
[CH-Releasebeleg](../CLUBUNIO-ERPNEXT-SWISS-20261203.md).

Ziel: `erp.clubunio.com` auf dem vorhandenen VPS. RunCloud-MariaDB und
ClubUnio-Fachdaten bleiben unveraendert. Bestehende ERP-Gesellschaft/Fachdaten
erhalten. Keine zusaetzlichen Geschaeftsdaten, SMTP-Verbindung oder
Website-/ClubUnio-API-Anbindung ohne entsprechenden Einrichtungsauftrag anlegen.

## Quellen und Versionsbindung

Die drei `upstream-*.yaml` stammen unveraendert aus dem offiziellen
[frappe_docker](https://github.com/frappe/frappe_docker) Commit
`6876402a61a9dc100ce57a1dfaa187817e819a08`. Lizenz: `UPSTREAM-LICENSE`.
`production.yaml` ergaenzt Ressourcengrenzen, einen ausschliesslich lokalen
Frontendport und den festen Site-Namen. `images.expected.json` bindet die
vorab aufgeloesten Registry-Digests fuer ERPNext16.62.0, MariaDB11.8 und Redis8.6.
Kein automatischer Image-Nachzug. Die tatsaechlichen Runtimeversionen stehen
im Releasebeleg nach der Abnahme.

## Installation

`install.py` ist ein einmaliger, root-eigener Deploymentbefehl. Er verlangt
ein gueltiges Ticket des bestehenden PROD-Release-Wrappers. Erst den
SV-Sissach-Importvertrag auf einer frischen PROD-Kopie pruefen, exaktes
unveraendertes ClubUnio-Schema und Runtime pinnen, alle Artefakte versiegeln,
dann den Installer durch `apply` starten. Siehe
[verbindliches Gate](../CLUBUNIO-PROD-RELEASE-GATE.md).

Private Installation: `/opt/clubunio-erpnext-prod` mit Mode0700. Passwoerter
entstehen auf dem Server; `.env`, `credentials.json`, Site-Konfigurationen und
Logs bleiben privat und gehoeren niemals ins Repository. Administratorzugang
nur ueber einen geschuetzten Kanal uebergeben. Der Setup-Wizard bleibt offen,
bis die rechtlichen Firmenangaben vorliegen. ERPNext bringt sein integriertes
CRM mit; die eigenstaendige Frappe-CRM-App ist kein Teil dieses Images.

## Betrieb und Rueckweg

- Ausschliesslich `127.0.0.1:18080` ist auf dem Host veroeffentlicht.
  Die ERPNext-MariaDB und Redis haben keine veroeffentlichten Hostports.
- Eigener root-verwalteter Nginx-VHost, getrennt von generierten RunCloud-Dateien.
  HTTPS-Zertifikat durch Certbot; Erneuerung mit geprueftem nginx-Reload.
- Die Hintergrunddienste sind vorhanden; Site-Scheduler und ausgehende Mails
  bleiben bis zur fachlichen Einrichtung pausiert.
- `compose-command.json` enthaelt das Argumentarray fuer den exakten Stack.
  Bei Operatorbefehlen alle dort verzeichneten Compose-/Lockdateien verwenden.
  Niemals `down --volumes` fuer einen technischen Rueckweg einsetzen.
- Taegliche verschluesselte Sicherung durch `backup.py` und den eigenen
  `clubunio-erpnext-backup.timer`. AES-256-GCM, Schluessel und Archive root-privat
  unter `/root/clubunio-backups/erpnext-prod`. Offsite-Sicherung und die getrennte
  Verwahrung des Recovery-Schluessels sind vor echten Geschaeftsdaten zu ergaenzen.
- Rueckweg: eigenen VHost sichern/entfernen, `nginx-rc -t`, nginx neu laden;
  nur den eigenen Compose-Stack stoppen und eigenen Backup-Timer deaktivieren.
  Volumes, Schluessel und Backups erhalten. Docker nicht deinstallieren,
  keine bestehenden RunCloud-Dienste/Firewallregeln pauschal zuruecksetzen.

Ein Upgrade ist ein eigener Release: Backup und Restoreprobe, Erweiterungs-
kompatibilitaet, neue Image-Digests, Kopietest und erneut das PROD-Releasegate.
Keine Migrationsprobe oder Major-Aktualisierung direkt auf den produktiven Daten.
