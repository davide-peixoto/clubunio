# Rollenbezogene MFA: Stage-/PROD-Nachzug 03.12.2026

## Aktueller Auftrag und bereits vorhandene Pakete

Aufnahmeprozess und Kontodatenschutz sind inzwischen durch das parallele,
autorisierte Basisrelease auf DEV, Stage und PROD installiert. Die elf Tabellen
und vier Migrationen auf Stage/PROD nicht erneut anlegen. Native Datenbank-
Lesekontrolle bestaetigt Aufnahmeprozess, Rechnungssnapshots, Loeschantraege
und Chat-Elternfreigaben auf allen drei Instanzen.
[Basisrelease und Nachlaeufe](CLUBUNIO-ADMISSION-PRIVACY-RELEASE-20261203.md).

Dieser Nachzug betrifft nur die noch ausgeschaltete Rollen-MFA-Policy auf
Stage/PROD. DEV bleibt unveraendert. Keine Materialmengen ohne Inventur,
kein App-Build/Store-Upload, keine echten Konten/Benachrichtigungen/Zahlungen.

## Gepruefter enger Delta

Nativer Controller auf Stage/PROD hatte die Mitgliederportal-Verzweigung noch
an neue Einladungen gekoppelt. Bei ausgeschalteten Einladungen fiel ein bereits
verknuepftes Mitglied mit einfachem Login faelschlich in den Backoffice-403.
Nur die Bedingung `webMfa || invites_enabled` wird auf `webMfa || roleMfa`
gebracht. Aktorstatus, bestehende OIDC-Verknuepfung, Vereinsrechte, Subjectbindung,
PKCE, Plattformschutz, freiwillige Faktoren und Rollenpruefung bleiben erhalten.
Das ist bereits die kanonische lokale Bedingung, keine andere Auth-Variante.

Kein ganzer Controller aus DEV kopiert: exakte native Bytes bis auf diese
einzelne Bedingung. Native Konfigurationsquellen und Web-SSO-Nachlaeufe erhalten.
Zusaetzlich ein CLI-QA-Helfer und exakt ein dauerhaftes ENV-/Configcache-Flag:
`CLUBUNIO_ROLE_MFA_ENABLED=true`. Uebrige ENV-Bytes und gecachte Configwerte
unveraendert; kein Cache-Neuaufbau gegen fremde Konfigurationsquellen.

## Abnahme vor Aktivierung

- Vier echte Keycloak-Proben erfolgreich: Vereins-/Plattformclient jeweils
  auf Stage und PROD. Vereinslogin mit Passwort liefert signiertes `acr=1`;
  ausdrueckliche MFA-Anforderung erzwingt Faktoraufnahme und anschliessend OTP.
  Falsches Passwort und falscher OTP-Code abgelehnt; RS256, Issuer, Audience,
  Subject, Nonce, Frische und starke ACR geprueft. Synthetische Identitaeten
  einschliesslich Faktor entfernt; keine Mails.
- Bestehender gemeinsamer `clubunio-web-sso-1h-v2` unveraendert. Keine
  Client-, Realm-, Faktor- oder Rollen-Aenderungen durch die Providerprobe.
- Je29 native Kandidatenchecks auf Stage/PROD erfolgreich, komplette
  Datenbanktransaktion zurueckgerollt. Rollenmaximum ueber Mandanten,
  technische Leitung, freiwillige Faktoren, einfacher Portal-Callback,
  Rollenwechsel, Subjectwechsel und starke Plattform-Middleware eingeschlossen.
  Der native IdP-Austausch ist gestubbt; echte Providerpruefungen separat oben.
- Alte DEV-QA nahm pauschal301 Sekunden als veraltet an. Auf aktuellem SSO
  gilt dessen konfigurierte Maximalfrische; Test nutzt jetzt `maxAge()+1`.
  Produktive Fristen oder Sessionregeln wurden dafuer nicht abgeschwaecht.
-27 lokale PHP-Tests/118 Assertions, acht Offline-Signatur-/TOTP-Tests,
  PHP-Syntax und DE/EN3079 Schluessel erfolgreich.

## Releaseverfahren und Rueckweg

Private Artefakte: `/root/clubunio-releases/role-mfa-stage-prod-20261203`.
Native Quell-/ENV-/Configpins vor und unmittelbar vor Austausch pruefen.
ENV und Configcache vorab verschluesseln und bytegleich entschluesseln;
Datei-ACLs, UID/GID und Modes beim Austausch/Rueckweg erhalten.
Native QA als echter Appbenutzer, zwei HTTPS-PKCE-/Claim-Einstiege und /up
pruefen. Keine gemeinsamen Dienste neu starten; der echte HTTPS-Nachweis
stellt sicher, dass der Webprozess den neuen Configstand verwendet.

Stage zuerst. PROD ausschliesslich ueber den verbindlichen SVS-Releasegate:
frische Kopie, unveraendertes Schema und exakte komplette History-Runtime,
Delta/Wiederholung und Erhaltung lokaler Daten. Ownerkommando braucht das
kurzlebige Wrapper-Ticket; keine direkte Flagaktivierung ausserhalb des Gates.
Keine neue DDL und kein Live-Delta-Import.

Rueckweg nur gegen die ausgelieferten Hashpins: vorherige Controller-/QA-
Dateien sowie verschluesselte ENV-/Cachevorherbilder wiederherstellen.
Flag-aus nutzt die bisherige strengere MFA-Anmeldung, keine Faktoren loeschen.
PROD-Ruecknahme erneut ueber den Releasegate; kein Datenbankrestore.

**Auslieferungsbeleg folgt nach erfolgreichem Stage-/PROD-Lauf.** Diese
Vorabnahme allein behauptet noch keine aktivierten Runtime-Flags oder
persoenliche Browser-/physische App-Abnahme.
