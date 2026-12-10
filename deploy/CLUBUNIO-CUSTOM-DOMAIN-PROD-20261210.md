# PROD-Kundendomain: my.svsissach.ch (10.12.2026)

## Freigabe und DNS-Verantwortung

Der Betreiber hat Cloudflare for SaaS fuer produktive ClubUnio-Kundendomains
freigegeben und die erstmalige Zahlungs-/Vertragsfreischaltung selbst abgeschlossen.
Cloudflare bestaetigt das aktivierte Produkt. Keine Uebernahme der Kundenzone,
kein Nameserverwechsel und keine Verwaltung von Microsoft-365-Mailrecords.
Der Kunde setzt nur die ihm mitgeteilten einzelnen DNS-Eintraege selbst.

## Vorbereiteter Stand

`my.svsissach.ch` wurde als exakter Custom Hostname in der ClubUnio-Zone angelegt,
mit TXT-Zertifikatsvalidierung, TLS mindestens1.2 und TLS1.3 aktiviert.
Die API liefert den Besitznachweis unter `_cf-custom-hostname.my` und den
dauerhaften CNAME fuer delegierte Zertifikatsvalidierung unter `_acme-challenge.my`.
Konkrete Werte stehen im privaten Vorbereitungsbeleg und wurden dem Betreiber
mitgeteilt. Delegierte DCV ermoeglicht spaetere Zertifikatserneuerung ohne
regelmaessig neue Kundeneintraege. Keine zusaetzlichen TXT-DCV-Werte am gleichen
Namen neben dem delegierten CNAME anlegen.

Wichtig: Der eigentliche Traffic-Eintrag `my` bleibt vorerst unveraendert.
Zum Zeitpunkt der Vorbereitung zeigt er weiterhin auf45.58.159.19; die
autoritativen Nameserver liegen bei Microsoft. `customers.clubunio.com` ist
lediglich das geplante gemeinsame CNAME-Ziel und noch kein freigegebenes Liveziel.
Cloudflare meldet Hostname/Zertifikat ausstehend; der Fallback-Origin fehlt noch.
Weder vollstaendige Anbindung noch erfolgreiche HTTPS-/Login-Abnahme behaupten.

## Frische native PROD-Kopie

Neues privates PROD-Backup und vollstaendiger Restore auf eigener isolierter DB.
Acht native Pruefungen mit unveraenderter tatsaechlicher PROD-Runtime bestanden:
unvollstaendige Domainverifikation wird durch DB-Constraint bzw. Resolver
abgewiesen, vollstaendige Verifikation bindet nur SV Sissach12, fremde
Mandantenparameter aendern diese Bindung nicht, zentrale und unbekannte Hosts
behalten ihren bisherigen Kontext. Die simulierte Verifikation wird vollstaendig
zurueckgerollt. Alle362 Tabellenfingerprints identisch; Kopie-DB entfernt.
Keine Provider-/Mailaktion und keine produktive Domainaktivierung.

Die erste Verbindung zur Kopie wurde wie vorgesehen durch pg_hba abgewiesen.
Der erfolgreiche Test verwendet eine nur auf die frische Kopie, bestehende
App-Rolle und127.0.0.1 begrenzte SSL-/SCRAM-Regel; danach exakt entfernt und
PostgreSQL-Konfiguration neu geladen. Bestehende Live-Zugriffsregeln erhalten.
Ungueltige Kombinationen der Verifikationsflags werden vom vorhandenen
DB-Constraint verhindert und im Test als Abweisung geprueft, ohne ihn zu lockern.

## TLS-Schluesselvorfall und kontrollierter Austausch

Ein zu breiter lesender Dateiaufruf gab versehentlich den privaten bestehenden
TLS-Schluessel fuer app.clubunio.com in eine Werkzeugausgabe aus. Keine
Schluesselinhalte, privaten Konfigurationen oder Dumps in Git aufnehmen.
Ein neues oeffentlich vertrauenswuerdiges Zertifikat mit neu erzeugtem Schluessel
wurde per ACME-Webroot vorbereitet und ueber das verbindliche PROD-Release-Gate
installiert. Release `28583acce6db4068a1e2c2a4d7801bc2`:285 native Checks,
Wiederholung0Writes, kein Live-Delta, kein Runtime-Drift und Schemahash
`2b17f9e420616e62670e71ccde40970255fed74ed25fdc6ed698c7810c0054cf`
unveraendert. Nginx-Konfiguration geprueft und schonend neu geladen; HTTPS `/up`
erfolgreich. Das oeffentlich ausgelieferte neue Zertifikat wurde bytegenau
nachgeprueft; anschliessend das alte Zertifikat wegen Schluesselkompromittierung
bei der CA widerrufen. Alte TLS-Vorherbilder niemals wieder aktivieren.
Die Verwaltung der naechsten RunCloud-Erneuerung bleibt separat abzugleichen;
die private Certbot-Vorbereitung ist kein neu installierter Erneuerungsdienst.
Keine Domainaktivierung, Fachdatenaenderung oder Live-Delta durch diesen Austausch.

Ein erster inspect-Aufruf stoppte an zu offenen Dateimodi des Windows-
Quellexports. Ausschliesslich die eigene frisch exportierte Snapshotkopie unter
dem neuen runs-Verzeichnis wurde auf root-private Datei-/Verzeichnismodi gesetzt;
Inhalte, Guard und bestehende Releases unveraendert. Danach inspect, exakter
Schemaabgleich und apply mit erneuter vollstaendiger Kopiepruefung bestanden.

[Sanitisierter Releasebeleg](evidence/prod-custom-domain-tls-20261210.json).
Vor Sync wird der neue Dokumentationscommit durch die vollstaendige isolierte
Offline-Suite des verpflichtenden pre-push-Hooks geprueft.

Private Vorbereitung/Kopie-/TLS-Belege:
`/root/clubunio-releases/custom-domain-20261210` bzw.
`storage/app/private/prod-migration/custom-domain-20261210`.

## Verbleibende Abnahme vor Traffic-Umschaltung

- Kunde setzt Besitz-TXT und delegierten DCV-CNAME; oeffentlich nachpruefen.
- Gemeinsamen Fallback/Traffic-Ziel, Origin-Zertifikate und strikte TLS-Pruefung
  konfigurieren und mit tatsaechlichem Custom Host/SNI testen. Die Zone stand
  bei Vorbereitung auf `full`; keinen erfolgreichen `strict`-Betrieb behaupten.
- Exakte Domain-/Origin-/OIDC-Konfiguration zuerst auf frischer PROD-Kopie
  pruefen und produktiv ausschliesslich ueber den Release-Wrapper anwenden.
- Erst danach eigentlichen Kunden-CNAME freigeben; Login, Mandantenisolation,
  Signage unter `/signage` und geeignete Cache-Regeln Ende zu Ende pruefen.
- DEV/Stage, Kundennameserver, Mailkonfiguration und bestehende Fachbearbeitung
  bleiben erhalten. Kein generisches SaaS-Onboarding als fertig ausweisen.
