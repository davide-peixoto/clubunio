# ClubUnio DNS Wechsel zu Cloudflare am 9 Dezember 2026

Die Nameserver von `clubunio.com` und `clubunio.ch` wurden auf ausdrücklichen
Benutzerauftrag bei Namecheap auf Cloudflare umgestellt. Beide Einstellungen
wurden nach dem Speichern durch erneutes Laden der Domainverwaltung bestätigt.
Die Cloudflare-Zonen verwenden den Tarif Free Website und ausschliesslich
DNS-only-Einträge. Der Web-Proxy und damit der vorgeschaltete WAF-Schutz sind
noch nicht aktiviert.

## Nameserver und Übernahme

| Einstellung | Wert |
| --- | --- |
| Bisheriger DNS-Modus bei Namecheap | Namecheap PremiumDNS |
| Neuer DNS-Modus bei Namecheap | Custom DNS |
| Neuer Nameserver 1 | `noor.ns.cloudflare.com` |
| Neuer Nameserver 2 | `zahir.ns.cloudflare.com` |
| Bisherige Nameserver für einen Rückweg | `pdns1.registrar-servers.com`, `pdns2.registrar-servers.com` |

Die Domainregistrierungen, Verlängerungen und bestehenden PremiumDNS-Abos
bleiben bei Namecheap. Es wurde kein kostenpflichtiger Cloudflare-Tarif gebucht
und kein bestehendes Abonnement gekündigt.

Der Namecheap-Bestand wurde in Advanced DNS mit vollständig aufgeklappten
Hostlisten und separaten Mailtabellen erfasst. Die fünf automatisch erzeugten
MX-Einträge von `.ch` wurden zusätzlich aus dem öffentlichen DNS übernommen.

| Zone | A | CNAME | TXT | MX | SRV | Gesamt |
| --- | ---: | ---: | ---: | ---: | ---: | ---: |
| `clubunio.com` | 5 | 5 | 3 | 1 | 1 | 15 |
| `clubunio.ch` | 3 | 3 | 1 | 5 | 0 | 12 |

Die Wildcards und expliziten VPS-Adressen bleiben erhalten. `dev` und `erp-dev`
zeigen weiterhin per CNAME auf `peixoto.cloud`. Der bestehende SMTP-/IMAP-Anbieter
bleibt `mail7.servidormail.eu`; SPF, DKIM, DMARC und Autodiscover wurden ohne
inhaltliche Korrektur übernommen. Auf `.ch` waren keine E-Mail-Weiterleitungsziele
eingerichtet. Eine bloss kopierte MX-Konfiguration ist keine Zusage für eine
Namecheap-Weiterleitungsfunktion nach Wechsel des DNS-Anbieters.

DNSSEC war vor dem Wechsel auf beiden Domains ausgeschaltet. Eine spätere
Aktivierung erfordert eine abgestimmte DS-Eintragung bei Namecheap.

## Abnahme und Verteilungsstatus

Der [erste Nachweis nach der Speicherung](evidence/cloudflare-dns-20261209/cutover-check.json)
enthält den UTC-Prüfzeitpunkt und trennt die gespeicherte Registrar-Einstellung
von der öffentlichen Delegation. In diesem ersten Nachweis lief die Verteilung
noch: Die beiden TLD-Abfragen und die Resolver `1.1.1.1`, `8.8.8.8` und `9.9.9.9`
lieferten noch die bisherigen Nameserver. Das ist kein Beleg einer bereits
vollständig abgeschlossenen öffentlichen Umschaltung.

Auf **beiden neuen Cloudflare-Nameservern** wurden sämtliche 27 Records in
jeweils 23 Abfragegruppen inhaltlich geprüft, einschliesslich TXT-Zeichenketten,
DKIM-Aufteilung, SRV-Priorität/Gewicht/Port und MX-Prioritäten. Wildcards wurden
mit synthetischen DNS-Namen geprüft; es gab dafür keine HTTP-Aufrufe.

Elf HTTPS-Prüfungen bestanden vor und nach der Speicherung mit gültigen
Zertifikaten und HTTP 200: beide Websites mit/ohne `www`, PROD-/Stage-/DEV-Health,
DEV-Weiterleitung von `.com` nach `.ch`, Keycloak-OIDC-Discovery sowie ERP und
ERP-DEV. Der OIDC-Issuer bleibt `https://auth.clubunio.com/realms/clubunio`.
Die Prüfungen ersetzen keine angemeldete fachliche Ende-zu-Ende-Abnahme.

IMAPS auf Port 993 und SMTP-STARTTLS auf Port 587 waren mit gültigen
Serverzertifikaten erreichbar. Es wurde weder eine Mailkonto-Anmeldung versucht
noch eine Nachricht versendet; eine echte Versand-/Empfangsabnahme ist damit
nicht nachgewiesen. Die bestehende ClubUnio-Versandsperre bleibt erhalten.

Dieser Auftrag ändert die DNS-Delegation, nicht Anwendungscode, ENV, Datenbanken
oder den SV-Sissach-Importvertrag. Für den Dokumentations-Push gilt unverändert
der vollständige isolierte Offline-Test über `.githooks/pre-push` und
`tools/pre-push-checks.py`; anschliessend ist die neue GitHub-CI zu kontrollieren.

## Sicherung und Rückweg

Vollständiger erfasster DNS-Plan, Registrar-Vorherstand und private Prüfprotokolle:
`C:\SVS-Private\clubunio-security-20261125\codex-cloudflare-setup`.
Diese Sicherung enthält keine für diesen Auftrag benötigten Passwörter oder
API-Token. Der Git-Nachweis enthält nur bereinigte technische Prüfergebnisse.

Ein Rückweg führt bei Namecheap zum ursprünglichen Modus **Namecheap PremiumDNS**.
Vorher den dortigen Altbestand gegen den gesicherten DNS-Plan prüfen; bei Bedarf
gezielt wiederherstellen. Anschliessend Delegation, Mail-Records und HTTPS erneut
prüfen. Nicht lediglich alte Nameserver als Custom DNS eintragen und eine
automatische Reaktivierung des ursprünglichen DNS-Dienstes voraussetzen.

## Getrennte nächste Schritte

Zuerst die öffentliche Delegation und den Cloudflare-Status Active bestätigen.
Danach den Proxy zunächst auf Stage mit Full strict, korrektem Proxyvertrauen
und ungecacheten privaten Antworten prüfen. Web-/Mobile-Login, MFA, zentraler
Logout und Provider-Rückmeldungen müssen dabei erhalten bleiben. Änderungen
an PROD-Runtime oder -Konfiguration folgen dem verbindlichen PROD-Releasegate.

Die gewünschte Weiterleitung von `clubunio.ch` und `www.clubunio.ch` nach `.com`
ist in diesem DNS-only-Schritt noch nicht eingerichtet. DEV-/ERP-DEV-Hostnamen
sind davon auszunehmen. Ebenso wurde Cloudflare for SaaS/Custom Hostnames
noch nicht aktiviert.
