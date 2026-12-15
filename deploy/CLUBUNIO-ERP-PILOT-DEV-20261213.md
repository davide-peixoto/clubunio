# Öffentlicher ERPNext-Pilot auf ClubUnio DEV

## DNS, TLS und Datenbank

- Cloudflare führt `*.clubs.erp-dev.clubunio.com` als DNS-only-CNAME auf
  `vps.clubunio.com`. Die Antworten der autoritativen DNS-Server und die
  öffentliche HTTPS-Verbindung wurden geprüft. Ein unbekannter Club-Host
  im reservierten Namensraum liefert 404.
- Ein separates Let's-Encrypt-Zertifikat für genau diesen Wildcard-Namen
  endet am 13.03.2027 um 12:57:47 UTC. Die Ausstellung verwendete DNS-01 mit
  einem einzelnen temporären TXT-Eintrag. Der Eintrag wurde nach der
  Ausstellung entfernt.
- Der VPS hat einen separaten HTTPS-VHost für die generierten Site-Namen.
  Der Pi erreicht den VHost über einen auf den Loopback-Port 19086 begrenzten
  Rückwärtstunnel. Der SSH-Key kann weder einen Shellbefehl starten noch
  bestehende Tunnelports belegen.
- Compose-Projekt `clubunio-erp-pilot-dev` auf dem Pi. Der gepinnte
  ERPNext/ONFUSE-Build, MariaDB, Redis und der Webserver haben eigene
  Ressourcen. Die bestehenden ERPNext-Dienste nutzen ihre bisherigen
  Hosts und Datenbanken.
- Das ClubUnio-DEV-Release `20261213-clubunio-erpnext-pilot` ist aktiv.
  Auf dem DEV-PostgreSQL wurden vier additive Migrationen nach verifizierter
  Sicherung angewandt. Die Auslieferungsprobe verglich 767 bestehende
  Routen und bestätigte die drei zusätzlichen ERPNext-Routen. Die
  bestehende TLS-Bindung des PostgreSQL-Tunnels wurde erhalten.

### Automatische Zertifikatserneuerung

Die lesende Abnahme vom 16.12.2026 bestätigte das Wildcard-Zertifikat auf dem
VPS und beim öffentlichen SNI-Aufruf mit TLS 1.3. Die registrierte DEV-Site
antwortete mit `pong`, ein unbekannter Host mit HTTP 404.

Der DEV-Zertifikatssatz `clubunio-erp-pilot-dev` liegt in
`/etc/letsencrypt-clubunio-erp-pilot-dev`. Der konfigurierte manuelle
DNS-01-Hook legt die Challenge lokal ab und wartet auf Bedienereingriff.
Der Standardtimer ruft Certbot im Standardverzeichnis auf. Der DEV-Satz
braucht einen eigenen Erneuerungslauf mit expliziten Verzeichnissen.
[Certbot-Dokumentation](https://eff-certbot.readthedocs.io/en/stable/using.html#renewing-certificates)

Cloudflare bestätigte am exakten Namen
`_acme-challenge.clubs.erp-dev.clubunio.com` einen leeren Recordbestand.
Die Betriebsfreigabe braucht einen autorisierten DEV-DNS-Dienst und die
Delegation ausschliesslich dieses Namens. Der Erneuerungsdienst muss den
TXT-Wert der jeweiligen Challenge veröffentlichen und nach der Validierung
gezielt entfernen können. Zugangsdaten sollen auf diesen Challenge-Namen
oder eine ausschliesslich dafür verwendete Zone begrenzt sein. Cloudflare
`DNS Write` für `clubunio.com` würde die gesamte gemeinsam genutzte Zone
freigeben. Eine separat verwaltete Cloudflare-Subzone benötigt Enterprise.
[DNS-01-Delegation](https://letsencrypt.org/docs/challenge-types/#dns-01-challenge) ·
[Cloudflare-Tokenrechte](https://developers.cloudflare.com/fundamentals/api/reference/template/) ·
[Cloudflare-Subzonen](https://developers.cloudflare.com/dns/zone-setups/subdomain-setup/setup/)

Der DEV-VHost `/etc/nginx-rc/conf.d/clubunio-erp-pilot-dev.conf` lädt die
PEM-Dateien über feste Pfade. Auf dem VPS bedient der gemeinsame Dienst
`nginx-rc.service` den öffentlichen Port 443 mit einem einzigen
Masterprozess. Der vorhandene VHost hat keine separat neu ladbare
systemd-Einheit. Eine automatische Aktivierung benötigt daher eine
freigegebene TLS-Terminierung für DEV oder eine ausdrückliche Freigabe des
gemeinsamen Reloads. [NGINX-Prozesssteuerung](https://nginx.org/en/docs/control.html)

Sobald beide Betriebsfreigaben vorliegen, den Certbot-Staginglauf für
genau diesen Zertifikatssatz prüfen. Zur Abnahme gehören die autoritative
TXT-Auflösung und das anschliessende Entfernen des Challenge-Werts, die
erneuerte Wildcard per öffentlichem SNI und der HTTPS-Ping der DEV-Site.

## Bereitstellung und Login

Die Paketdateien liegen auf dem Pi in
`/opt/clubunio-erp-pilot-dev/package`. `operator-secrets` enthält die
privaten Provisionierungsanfragen und Connector-Vorlagen. `sso` enthält die
einzelnen SSO-Bindungen. Die Verzeichnisse gehören dem DEV-Betreiber und
haben Modus 0700.

Der DEV-Operator verarbeitet den im Vereinserstellungsablauf erfassten
Vereinsnamen, die Schweizer Adresse, die Sprache und das Geschäftsjahr.
Der identische Auftrag verwendet dieselbe Site-ID. Der Worker aktiviert den
Anbieter erst nach Site-Bindung und authentifizierter Gesundheitsprüfung.
Der installierte Timer verarbeitet die DEV-Warteschlange. Die native
PostgreSQL-Probe prüfte Erstanlage des Auftrags, Fehler bei der
Keycloak-Bindung, Wiederholung und Aktivierung mit synthetischem
Keycloak-/Connector-Transport. Vereins- und Benutzerzeilen der Probe
wurden zurückgerollt.

Im separaten ERP-Pool wurde `ClubUnio DEV Pilot` mit dem Schweizer
Template eingerichtet. Der Aufruf über öffentliches TLS liefert
`pong`, ein unbekannter Site-Name liefert 404. Die Wiederholung des
identischen Auftrags erhielt denselben Provisionierungsstand und
dieselbe Connector-Bindung. Die Site hat seit dem 14.12.2026 eine eigene
Keycloak-Client-Bindung. ClubUnio hat sie keinem bestehenden Verein zugeordnet.
Die temporäre MariaDB-Einstellung für die Installation der synthetischen
Site wurde vor Abschluss auf den dauerhaften Wert zurückgestellt.

`pilot-keycloak-bind.py` wird auf dem Pi als
`/usr/local/libexec/clubunio-erpnext-dev-bind` installiert. Der Prozess liest
`CLUBUNIO_ERP_DEV_KC_INITIAL_ACCESS_TOKEN` aus
`/opt/clubunio-erp-pilot-dev/operator.env` (Modus 0600). Am 14.12.2026 wurde
ein Initial Access Token für 30 Tage und zehn Client-Registrierungen
ausgestellt. Der Aufruf der Admin-API mit diesem Token wurde abgewiesen.
Für die Erneuerung stellt ein Realm-Admin ein neues Token aus und ersetzt
es in der privaten Dienstumgebung. Die nächste Dienstinstanz liest es
beim Start ein.

Der Binder akzeptiert UUIDv4-Sites im reservierten DEV-Namensraum und
registriert `clubunio-erp-dev-<site_uuid>` mit exaktem HTTPS-Callback,
PKCE S256, dem Browserflow des DEV-Vereinsclients und verpflichtendem
MFA-ACR `clubunio-mobile-mfa`. Er prüft die zurückgelieferte Konfiguration
vor der Speicherung. Bestehende lokale Bindungen mit Modus 0600 können
ohne Token wiederverwendet werden. Ein bereits belegter Clientname ohne
lokale Bindung stoppt die Aktivierung. In diesem Fall prüft ein Realm-Admin
den exakten Client anhand der Site-ID und gibt nach der gezielten
Bereinigung einen erneuten Auftrag frei. Das lokal erzeugte Client-Secret
bleibt im privaten Verzeichnis `sso`. Die Legacy-Registrierungs-API
ist in Keycloak 26.8.2 als veraltet markiert. Vor einem Keycloak-Upgrade
den unterstützten Nachfolgepfad und die DEV-Registrierung erneut prüfen.
[Keycloak Client Registration](https://www.keycloak.org/securing-apps/client-registration) ·
[Keycloak 26.8.2 Upgrade Guide](https://www.keycloak.org/docs/26.8.2/upgrading/)

## Abnahme und Rückweg

Die zweite native Probe vom 14.12.2026 verwendete den synthetischen Verein
`ClubUnio DEV Auto Site QA` und die Site-ID
`93af16e9-3059-4456-84da-e3ee02324794`. Der begrenzte Token registrierte
den Client beim bestehenden Keycloak. Ein zweiter Binder-Aufruf verwendete
dieselbe Bindung ohne Token. Die Vereinsanlage schrieb einen Auftrag in
die native DEV-Datenbank. Während der Ersteinrichtung auf dem Pi blieb
die Buchhaltung des Vereins inaktiv. Nach dem HTTPS- und Connector-Check
schloss der systemd-Worker den Auftrag ab und aktivierte ERPNext. Der
erneute Aufruf liess den Auftrag unverändert abgeschlossen. Keycloak
akzeptierte den OIDC-Aufruf der neuen Site mit exaktem Callback, PKCE
und MFA-ACR. Die beiden synthetischen Benutzerkonten wurden deaktiviert
und ihre Plattform- und Vereinsrollen entfernt. Site und technischer
Nachweis bleiben für DEV erhalten.

Das Finanz-Delta vom 14.12.2026 ergänzte das aktive ClubUnio-DEV-Release
`20261214-clubunio-erpnext-dev-finance` ohne neue Datenbankmigration.
Die bestehende PostgreSQL-TLS-Verbindung und der Routensatz wurden vor
dem Wechsel der Release-Verknüpfung geprüft. Der private Beleg-Upload
benötigt die aktualisierten Frappe-Module und beide DEV-Proxys. Für
einen Rückweg des Finanz-Deltas zuerst auf
`20261213-clubunio-erpnext-pilot` zurückschalten und PHP-FPM neu laden.
Danach die gesicherten Module und DEV-Proxy-Dateien wiederherstellen und
die öffentlichen Gesundheitsendpunkte prüfen. Der Keycloak-Binder kann
unabhängig davon aktualisiert werden.

Die HTTPS-Abnahme vom 14.12.2026 verwendete ein synthetisches Konto, die
öffentlichen DEV-Endpunkte und eine gemeinsame Cookie-Sitzung. Nach
Passwort und TOTP auf ClubUnio DEV erreichte der Absprung ERPNext ohne
zweite Anmeldung. ERPNext prüfte den signierten MFA-ACR und legte das
persönliche Site-Konto an. Nach Wechsel von Admin zu Mitglied erhielt
die vorhandene ERPNext-Sitzung beim nächsten Zugriff HTTP 403 und
anschliessend HTTP 401. Die Autorisierung blieb bei HTTP 403 und der
erneute ClubUnio-Absprung führte zur Anmeldung. Die Testidentitäten und
Site-Zuordnungen wurden entfernt oder deaktiviert. Der Pilot-Client und
die technischen Auditdaten bleiben erhalten.

Der Rückweg beschränkt sich auf die vier dedizierten Komponenten: den
DEV-Auftrag anhalten, den neuen VPS-VHost entfernen, den SSH-Tunnel
deaktivieren und den eigenen Cloudflare-CNAME nach Abgleich entfernen.
Die Site- und Datenbankvolumes bleiben für die Auswertung erhalten.
Ein bereits registrierter Pilot-Client kann einzeln deaktiviert werden.
