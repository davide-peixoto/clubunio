# PROD-Kundendomain: my.svsissach.ch (10.12.2026)

Nachtrag: Die Kundendomain verwendet inzwischen den eigenen Client mit
SV-Sissach-Design. Die unten beschriebene erste OIDC-Anbindung wurde gezielt
weitergefuehrt; zentrale ClubUnio-Clients bleiben bestehen.
[Nachfolgender Designrelease und Abnahme](CLUBUNIO-SVS-DOMAIN-LOGIN-20261210.md).

## DNS und bestehende PROD-Instanz

`app.clubunio.com` bleibt die zentrale produktive ClubUnio-Instanz mit derselben
Datenbank. `my.svsissach.ch` bindet ausschliesslich SV Sissach12 an diese Instanz.
`customers.clubunio.com` ist das gemeinsame technische Cloudflare-CNAME-Ziel,
keine weitere App oder Datenbank. Die Kundenadresse bleibt im Browser erhalten.

Cloudflare for SaaS wurde durch den Betreiber freigegeben; die erstmalige
Zahlungs-/Vertragsfreischaltung hat er selbst abgeschlossen. Kunden behalten
Nameserver und DNS-Verwaltung, einschliesslich ihrer Mailrecords. Der Kunde hat
folgende Eintraege selbst gesetzt:

| Typ | Name unter svsissach.ch | Zweck/Ziel |
| --- | --- | --- |
| CNAME | my | customers.clubunio.com |
| TXT | _cf-custom-hostname.my | Individueller Besitznachweis aus privatem Beleg |
| CNAME | _acme-challenge.my | Individuelles delegiertes Cloudflare-DCV-Ziel |

Alle vier autoritativen Microsoft-Nameserver und der oeffentliche Resolver
bestaetigen das Traffic-Ziel; beobachtete TTL1800Sekunden. Einzelne lokale
Resolver hatten noch das vorherige CNAME-Ziel im Cache. Keine weitere
DNS-Aenderung erforderlich. Besitznachweis und delegierten DCV-CNAME bestehen
lassen; keine zusaetzlichen TXT-DCV-Werte neben dem delegierten CNAME anlegen.
DCV ermoeglicht automatische Edge-Zertifikatserneuerung ohne weitere Kundeneintraege.

## Cloudflare und Origin

Custom Hostname und Zertifikat sind aktiv, Mindest-TLS1.2, TLS1.3 aktiviert.
Fallback-Origin `customers.clubunio.com` aktiv, als proxied Tunnel-CNAME angelegt.
Tunnel `clubunio-prod-custom-domains` gesund mit vier Verbindungen. Nur der exakte
Custom Host wird an `https://127.0.0.1:443` weitergeleitet; sonst404.
Origin-SNI `app.clubunio.com`, Zertifikatspruefung aktiv (`noTLSVerify=false`).
Die Zoneneinstellung bleibt `full`; keinen zonenweiten `strict`-Betrieb behaupten.

Offizielle cloudflared-Version2026.12.0, SHA256 gegen GitHub-Release geprueft.
Eigener gehaerteter systemd-Dienst mit DynamicUser und LoadCredential; Token
root-privat. Keine neuen eingehenden Firewallports oder fachlichen Providerjobs.

## Anwendung und Anmeldung

Release `313d527d3dbd467da9be74e4d8274920` ergaenzt nur Domain-/OIDC-Zuordnung und
technisches CNAME-Ziel; sonstige Konfiguration, Secrets, Versand-/Jobschalter
bewahrt. Aktivierung durch vorhandenen PlatformAdministrationService mit
Revision-CAS und Audit; keine direkten Live-SQL-Schreiboperationen.

Bestehender Keycloak-Client `clubunio-verein-prod`: genau Callback
`https://my.svsissach.ch/vereinslogin/oidc/callback`, Logout-Rueckweg
`https://my.svsissach.ch/` und Web-Origin `https://my.svsissach.ch` ergaenzt.
Zuerst isolierte Keycloak-Kopie, danach authentifizierte Admin-Oberflaeche und
exakter semantischer Vergleich mit dem Kandidaten. Bestehende App-URLs,
Clientsecret, PKCE S256, MFA, Rollen und Konten erhalten.

Hostbindungsrelease `ca9ffe79e27b47ca83ba8663a894817d` ergaenzt ausschliesslich
`server_name my.svsissach.ch;` im vorhandenen RunCloud-Include
`/etc/nginx-rc/extra.d/ClubUnioProd.location.main-before.custom-domains.conf`.
Generierte RunCloud-Konfiguration erhalten. Nginx-Konfigurationstest, Reload,
begrenztes Warten auf neue Worker, genaue Vereinsmarke und zentrale `/up`-Probe.
Der konfigurierte Signage-Titel lautet `Sportverein Sissach`; Freitext erhalten.

## Pruefungen und Releasevertrag

- Erste frische PROD-Kopie:8 Domainchecks,362 Tabellenfingerprints identisch.
- Exakter Konfigurationskandidat:40 native Domain-/OIDC-/Servicechecks,
  alle362 Tabellen nach Rollback unveraendert; Kopie entfernt.
- Keycloak-Kopie:19 geschuetzte Vergleiche, kein Identitaetsserver gestartet,
  keine Tokens oder E-Mails erzeugt.
- Routing:5 isolierte Nginx-Pruefungen und lesende Probe der echten App ueber
  separaten Loopback-Listener.
- Echter Deploymenthelfer im isolierten Dateifixture: alte Worker bis zum
  anschliessenden Erfolg sowie begrenzter Fehler mit eigenem Alias-Rollback.
- Angewandte PROD-Promotionen durch verbindlichen Wrapper mit frischer Kopie,
  285 nativen Erhaltungschecks, Delta-/Wiederholungspruefung und0Repeat-Writes.

Schema199Migrationen, SHA256
`2b17f9e420616e62670e71ccde40970255fed74ed25fdc6ed698c7810c0054cf`,
alle16 Importer-Runtimehashes und Ledger59 erhalten. Kein Live-Delta durch die
Releases. Keine Fachdatenauffrischung; DEV/Stage, Pi, Rollen und Mail erhalten.

## Abgebrochene Hostbindungsversuche

`c0f23184425447d0a61f0ba8fc47a3b5`: unmittelbare Probe traf alte Nginx-Worker;
ausserdem war die erwartete Kurzbezeichnung falsch. Eigener Alias entfernt und
Nginx erneut geladen. `03eb346e663f460c80b3b80548cb9f1a`: fehlende Python-Imports
im Deploymenthelfer; ebenfalls eigener Alias entfernt. Keine generierten
Konfigurationen oder Fachdaten zurueckgesetzt. Der korrigierte dritte Kandidat
prueft beide Ausfuehrungszweige seines tatsaechlichen Helfers vor der Versiegelung.

Das Gate sperrte nach jedem fehlgeschlagenen Ownerkommando den Import.
Wiederhergestellt wurde ausschliesslich das bytegleiche bereits gepruefte
Permit des erfolgreichen Domainreleases313d527d unter exklusiver Zyklussperre:
2450 Releasefiles,16 Runtimefiles, Schema, Ledger59, Konfigurations-/Umgebungshashes
und Alias-Rollback kontrolliert. Kein neuer ungepruefter Vertrag, kein
Baseline-Reset und kein abgeschalteter Guard.

## TLS-Schluesselvorfall und kontrollierter Austausch

Ein zu breiter lesender Dateiaufruf gab versehentlich den bisherigen privaten
TLS-Schluessel fuer app.clubunio.com in eine Werkzeugausgabe aus. Der Fehler
wurde mitgeteilt. Keine Schluesselinhalte, privaten Konfigurationen oder Dumps
in Git aufnehmen. Neues oeffentlich vertrauenswuerdiges Zertifikat mit neuem
Schluessel per ACME-Webroot vorbereitet und durch Release
`28583acce6db4068a1e2c2a4d7801bc2` installiert:285 native Checks,
Wiederholung0Writes, Schema/Runtime unveraendert. Rechte und ACLs erhalten,
Nginx geprueft und neu geladen, ausgeliefertes Zertifikat bytegenau verifiziert.
Altes Zertifikat wegen Schluesselkompromittierung bei der CA widerrufen;
alte TLS-Vorherbilder niemals wieder aktivieren.

Die Verwaltung der naechsten RunCloud-Erneuerung bleibt separat abzugleichen;
die private Certbot-Vorbereitung ist kein neu installierter Erneuerungsdienst.
Cloudflare-Edge-Zertifikate besitzen dagegen bereits die delegierte DCV.
[Sanitisierter TLS-Releasebeleg](evidence/prod-custom-domain-tls-20261210.json).

## Oeffentliche Abnahme und verbleibende Betriebspruefungen

Hostbindung und oeffentliche HTTP-/Browserabnahme bestanden. Login leitet mit
korrektem Custom-Domain-Callback und PKCE S256 zu Keycloak; Loginformular,
Passkey und Passwort-Reset im Browser sichtbar. Signage `/signage` HTTP200
mit Sissacher Trainingsplan, `no-store` und Cloudflare-Status DYNAMIC. Sichere
hostgebundene Cookies, ignorierte fremde Mandantenparameter und Plattform404
auf der Kundendomain geprueft. Zentrale App `/up` und kanonische Signage200,
zentraler Kurzalias `/signage` weiterhin404. HTTP-Login leitet auf HTTPS um.
Browser zeigt den bestehenden TEST-Hinweis der Signage; diesen Betriebsparameter
nicht durch die Domainfreischaltung geaendert.

Letztes Gate aktiviert,285 Erhaltungschecks, Wiederholung0Writes, kein
Runtime-Drift; Importpermit an genau diesen erfolgreichen Releasebeleg gebunden.
[Sanitisierter Gesamtbeleg](evidence/prod-custom-domain-20261210.json).
Ein echter Benutzerlogin einschliesslich MFA ist separat zu bestaetigen.
Kein generisches SaaS-Kundenonboarding als fertig ausweisen.

Private Belege: `/root/clubunio-releases/custom-domain-20261210` und
`storage/app/private/prod-migration/custom-domain-20261210`.
Dokumentations-Sync nur mit vollstaendiger isolierter Offline-Suite fuer den
exakten neuen Commit und anschliessender Kontrolle seines GitHub-Status.
