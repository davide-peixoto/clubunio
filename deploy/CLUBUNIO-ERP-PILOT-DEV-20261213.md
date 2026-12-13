# Öffentlicher ERPNext-Pilot auf ClubUnio DEV

## DNS, TLS und Datenbank

- Cloudflare führt `*.clubs.erp-dev.clubunio.com` als DNS-only-CNAME auf
  `vps.clubunio.com`. Die Antworten der autoritativen DNS-Server und die
  öffentliche HTTPS-Verbindung wurden geprüft. Ein unbekannter Club-Host
  im reservierten Namensraum liefert 404.
- Ein separates Let's-Encrypt-Zertifikat für genau diesen Wildcard-Namen
  endet am 13.03.2027. Die Ausstellung verwendete DNS-01 mit einem einzelnen
  temporären TXT-Eintrag. Der Eintrag wurde nach der Ausstellung entfernt.
  Die Verlängerung verwendet ein eigenes Certbot-Verzeichnis. Für die
  automatische Verlängerung fehlt eine auf die Challenge begrenzte
  DNS-Berechtigung oder eine entsprechende DNS-Delegation.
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
dieselbe Connector-Bindung. Der Login bleibt bis zur Client-Bindung
gesperrt. ClubUnio hat die Site keinem bestehenden Verein zugeordnet.
Die temporäre MariaDB-Einstellung für die Installation der synthetischen
Site wurde vor Abschluss auf den dauerhaften Wert zurückgestellt.

`pilot-keycloak-bind.py` wird auf dem Pi als
`/usr/local/libexec/clubunio-erpnext-dev-bind` installiert. Der Prozess liest
`CLUBUNIO_ERP_DEV_KC_CLIENT` und `CLUBUNIO_ERP_DEV_KC_SECRET` aus der
privaten Dienstumgebung. Im bestehenden Realm erstellt er ausschliesslich
`clubunio-erp-dev-<site_uuid>` mit exaktem HTTPS-Callback, PKCE S256, dem
Browserflow des DEV-Vereinsclients und verpflichtendem MFA-ACR
`clubunio-mobile-mfa`. Falls ein Client schon existiert, vergleicht er die
Einstellungen vor der Verwendung. Der bestehende Client
`clubunio-migration-dev` wird bei Admin-Anfragen für Clients mit HTTP 403
abgewiesen. Die Freigabe des Clients und die angemeldete Ende-zu-Ende-Probe
hängen vom unterstützten Keycloak-Administrationszugang ab.

## Abnahme und Rückweg

Für die technische Abnahme werden eine synthetische Vereins-Site, ein
DEV-Testkonto und normale Browsernavigation verwendet. Der erste Absprung
muss ein Konto erstellen. Der zweite muss den bestehenden Keycloak-Cookie
mit MFA übernehmen. Nach Entzug der Vereinsrolle wird derselbe offene
ERPNext-Tab geprüft. Reale Vereinsdaten, Rechnungsversand und Zahlungen
gehören nicht zum Pilot.

Der Rückweg beschränkt sich auf die vier dedizierten Komponenten: den
DEV-Auftrag anhalten, den neuen VPS-VHost entfernen, den SSH-Tunnel
deaktivieren und den eigenen Cloudflare-CNAME nach Abgleich entfernen.
Die Site- und Datenbankvolumes bleiben für die Auswertung erhalten.
Ein bereits registrierter Pilot-Client kann einzeln deaktiviert werden.
