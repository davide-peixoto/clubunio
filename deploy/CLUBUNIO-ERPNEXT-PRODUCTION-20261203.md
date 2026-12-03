# ERPNext: separate Produktivsoftware auf dem VPS (03.12.2026)

## Auftrag und Grenze

Betreiber hat die DNS-Adresse vorbereitet und die Softwareinstallation
freigegeben. Firmenangaben sind noch in Arbeit und werden spaeter eingerichtet.
Ziel ist `https://erp.clubunio.com`; keine Testgesellschaft uebernehmen und keine
fiktiven Firmenangaben erfinden. Keine Formularumschaltung, Kundendatenmigration,
E-Mail-Freigabe, automatische Fakturierung, Bankanbindung oder Zahlungsaktion.

## Aufbau

Eigener Docker-Compose-Stack `clubunio-erp-prod` unter
`/opt/clubunio-erpnext-prod`, getrennt von RunCloud. Neun dauerhafte Dienste:
Backend, Frontend, Websocket, zwei Queueworker, Scheduler, eigene MariaDB und
zwei Redis-Dienste. Configurator ist ein einmaliger Initialisierungsdienst.
Nur `127.0.0.1:18080` ist auf dem Host veroeffentlicht. Datenbank/Redis sind nur
im eigenen Containernetz erreichbar. Persistente Volumes, keine gemeinsamen
DB-Zugangsdaten mit ClubUnio oder RunCloud. Explizite Speichergrenzen pro Dienst.

Tatsaechlich gepruefte Softwareversionen:

| Komponente | Version |
| --- | --- |
| ERPNext | 16.62.0 |
| Frappe | 16.62.1 |
| Python im ERPNext-Image | 3.14.10 |
| Node im ERPNext-Image | 24.23.0 |
| Separate ERPNext-MariaDB | 11.8.10 |
| Separate Redis-Dienste | 8.6.8 |
| Unveraenderte RunCloud-MariaDB | 11.4.13 |

Images sind vorab ueber Registry-Digests versiegelt, keine `latest`-Tags oder
automatischen Imageupdates. Offizielle Compose-Basis und Lizenz liegen mit
den kleinen Betriebshelfern unter [erpnext-prod](erpnext-prod/README.md).

## Berechtigungen und Einrichtung

Administratorpasswort zufaellig auf dem Server erzeugt, private Dateien mit
Mode0600 unter root-eigenem Mode0700-Verzeichnis. Geschuetzte Uebergabedatei auf
dem Arbeitsplatz: `C:\ClubUnio-Secrets\erpnext\production-admin.json`.
NTFS-Zugriff nur Administrator und SYSTEM; keine Secrets im Repository/Chat.

Oeffentliche Selbstregistrierung deaktiviert. Noch keine Gesellschaft angelegt,
Setup-Wizard nicht abgeschlossen. Das integrierte ERPNext-CRM ist Bestandteil
des Images. Die eigenstaendige Frappe-CRM-App wurde nicht zusaetzlich installiert.
Ausgehende Mails sind stummgeschaltet, Site-Scheduler bleibt pausiert.
Keycloak und `info@clubunio.com` sind im [SSO-Folgepaket](CLUBUNIO-ERPNEXT-KEYCLOAK-20261203.md) eingerichtet. Weitere Vertriebsbenutzer bleiben ein spaeterer Schritt.

## Releaseverfahren und Wiederanlauf

Vor Serveraenderung frische PROD-Kopie, Schema-/Runtimeabgleich und bestehender
SV-Sissach-Importvertrag durch den verbindlichen Wrapper. Keine ClubUnio-DDL,
keine ClubUnio-Runtimeaenderung und kein Live-Deltaimport durch dieses Release.
Die Wiederholung auf der Kopie muss null Writes liefern und die bestehenden
257 Erhaltungspruefungen bestehen. Private Plaene/Belege unter
`/root/clubunio-releases/erpnext-software-20261203/` und den referenzierten
`/root/clubunio-svs-production/release-checks/`-Verzeichnissen.

Erster Zertifikatsversuch scheiterte an Mode0700 des neuen ACME-Verzeichnisses
(umask077). Beim ersten Wiederanlauf zusaetzlich vorhandenes Verzeichnis nicht
akzeptiert. Beide Annahmen im Installer korrigiert: exist_ok und explizite0755
nur fuer den oeffentlichen Challengepfad. Fehlerhafter eigener VHost jeweils
entfernt und nginx-Konfiguration geprueft. Der Wrapper stoppte dabei jeweils
vorsorglich den Importer. Vor Wiederaufnahme wurde ausschliesslich dessen
vorheriger genehmigter Zustand aus dem Wrapperbeleg restauriert, nach exaktem
Abgleich des unveraenderten Importercodes, der ClubUnio-Runtime, des Schemahashs
und der vorherigen Releasefreigabe. Anschliessend neuer vollstaendiger Kopietest.
Keine Guards entfernt, keine ungetesteten Zielhashes aus Live uebernommen.
Nach erfolgreicher Ausstellung war ausserdem eine unmittelbare HTTPS-Probe
zu frueh fuer den asynchronen nginx-Reload und sah noch das Standardzertifikat.
Die ausgestellte Kette separat gegen den System-Truststore erfolgreich geprueft.
Installer wartet nun begrenzt auf eine erfolgreiche oeffentliche HTTPS-Probe;
Zertifikatsvalidierung bleibt durchgehend eingeschaltet.

## Sicherung und offene Fachkonfiguration

Eigener taeglicher Backup-Timer um03:40 Europe/Zurich mit zufaelliger Verzoegerung
bis fuenf Minuten. Datenbank und Dateien ueber nativen Bench-Backup, danach
AES-256-GCM mit authentifizierter Entschluesselungsprobe. Private Archive und
Schluessel unter `/root/clubunio-backups/erpnext-prod`. Automatisches Offsiteziel,
Retention und Recovery-Schluesselverwaltung vor echten Geschaeftsdaten festlegen.

Naechste fachliche Schritte: rechtlicher Firmenname/Adresse und Steuerstatus,
Gesellschaft/CHF, Produkte/Preise, Vertriebsrollen, Angebotsvorlagen DE/EN,
SMTP und spaeter die API-Anbindung von Website und Plattform. Bestehende
ClubUnio-Rechnungsexporte bleiben unveraendert auf ihrer bisherigen Sandbox-
Konfiguration; keine automatische Umstellung auf diese neue Site.

## Technischer Rueckweg

Eigener VHost: `/etc/nginx-rc/conf.d/zz-clubunio-erp-prod.conf`. Fuer einen
Rueckweg nur diesen sichern/entfernen, nginx-Konfiguration pruefen und neu laden.
Eigenen Backup-Timer deaktivieren, eigenen Compose-Stack stoppen. Alle Volumes,
Backups und Schluessel erhalten; kein `down --volumes`. RunCloud-MariaDB,
ClubUnio-Instanzen und gemeinsame Systemdienste nicht pauschal zuruecksetzen.

## Abschliessende Abnahme

Erfolgreich geprueft:

- Oeffentliches HTTPS und deutsche Anmeldeseite im Browser.
- Zertifikats-Erneuerung mit Certbot-Dry-Run erfolgreich simuliert.
- Administratoranmeldung ueber die HTTPS-API; anonyme Leadabfrage abgewiesen.
- Lead, Opportunity, Quotation und Customer ueber authentifizierte REST-API
  erreichbar und leer; Gesellschaftsanzahl0. Kein Setup-Wizard abgeschlossen.
- Neue MariaDB/Redis ohne Hostport; Frontend nur127.0.0.1:18080.
- Alle neun dauerhaften Container aktiv; Backup- und Zertifikat-Timer aktiv.
- Verschluesselte Sicherung entschluesselt und797 Tabellen in eine neue,
  temporaere ERP-Datenbank restauriert; danach nur diese Probe-DB entfernt.
- Einmalige verschluesselte externe Sicherungskopie und Recovery-Schluessel
  im geschuetzten Arbeitsplatzordner `C:\ClubUnio-Secrets\erpnext` abgelegt,
  Cipherhash abgeglichen. Automatisches Offsitebackup bleibt offen.
- PROD-Releasegate aktiviert:257 Erhaltungspruefungen, Wiederholung0Writes,
  ClubUnio-Schema-/Runtime unveraendert und bestehender HTTPS-Health200.
- Python-Helfer kompilierbar; DE/EN-Pruefung3078 Schluessel erfolgreich.

[Maschinenlesbarer Releasebeleg](evidence/erpnext-prod-20261203/release.json).
Firmenassistent und Websiteanbindung bleiben ausdruecklich offen.
