# Web-SSO mit einer Stunde Inaktivitaet

Ausgeliefert am 02.12.2026 auf DEV, Stage und PROD. Der erste Entwurf vom
01.12.2026 mit einer absoluten Stundenbegrenzung ist durch die ausdrueckliche
Benutzerkorrektur ersetzt: aktive Nutzung verlaengert die Sitzung.

## Verhalten

- Gemeinsamer Keycloak-Realm `clubunio` auf `auth.clubunio.com`; sieben
  Vereins-/Plattformclients verwenden `clubunio-web-sso-1h-v2`.
- Regulaere Web-Anmeldung erzwingt weder `max_age=0` noch prompt=login.
  Pro Instanz bleibt ein eigener Authorization-Code-PKCE-Ablauf mit eigenem
  Client, Callback, Nonce und Token. App-Cookies bleiben hostgebunden.
- Eine Stunde **Inaktivitaet** beendet die lokale Web-Sitzung. Interaktionen
  wie Klick, Tasteneingabe, Touch oder Scrollen melden sich hoechstens einmal
  pro Minute; versteckte Tabs und reine Hintergrundabfragen zaehlen nicht.
- Bei aktiver Nutzung erneuert das Backend hoechstens alle fuenf Minuten die
  Keycloak-Sitzung. Refresh-Tokens bleiben verschluesselt in der serverseitigen
  Sitzung; kein Refresh-Token in JavaScript, URLs, Browser-Cookies oder Git.
- Signatur/RS256, Issuer, Subject, Audience/AZP, Zeit und urspruengliche ACR
  werden beim Refresh kontrolliert. Ein optional vorhandener Nonce muss passen;
  Keycloak laesst ihn in echten Refresh-ID-Tokens weg. Fehler verlaengern die
  Sitzung nicht. Logout-/Sperr-/Rollenpruefungen bleiben erhalten.
- Einladungen, mobile Bindung, Rollen-Step-up und Plattformmigration verlangen
  weiterhin eine frische Anmeldung (`max_age=0`, Nachweis maximal fuenf Minuten).

Die **separate bestehende Keycloak-Gesamtgrenze von zehn Stunden** bleibt
bestehen. Sie ist keine Stunden-Inaktivitaetsfrist; eine unbegrenzt lange
Sitzung wurde nicht eingerichtet. Auch bei fortlaufender Nutzung kann nach
zehn Stunden eine erneute Anmeldung erforderlich werden.

## Keycloak-Konfiguration und Rueckweg

Realm: SSO Session Idle=3600s, SSO Session Max=36000s. Die kurzzeitig auf 3600s
reduzierte Max-Frist wurde nach der Benutzerkorrektur zurueckgesetzt.
Client Session Idle/Max erben die Realmwerte. Access-Token-Laufzeiten wurden
nicht verlaengert. LoA1/LoA2-Max-Age=36000s entspricht der Gesamtgrenze.

Flow v2 nach offiziellem Step-up-Aufbau:

1. Cookie, Alternative.
2. Auth-Unterflow, Alternative; darin LoA1 Conditional mit Required-LoA-
   Bedingung und Required Username Password Form; danach LoA2 Conditional
   mit Required-LoA-Bedingung und Required OTP Form.

ACR `clubunio-mobile-mfa` ist LoA2. Plattformclients haben denselben Wert als
Default- und Minimum-ACR; Minimum verlangt den ACR-Namen, nicht die Zahl 2.
Damit bleibt MFA auch ohne expliziten ACR-Parameter obligatorisch.

| Clients | Vorheriger Browser-Flow |
| --- | --- |
| clubunio-verein-dev, clubunio-sv-sissach-dev | clubunio-verein-dev-stepup-v3 |
| clubunio-platform-dev, clubunio-platform-stage, clubunio-platform-prod | clubunio-verein-dev-mfa |
| clubunio-verein-stage, clubunio-verein-prod | clubunio-verein-dev-mfa |

Die drei Plattformclients hatten vorher leere Default-/Minimum-ACR-Werte.
Die alten Flows bleiben erhalten. `clubunio-web-sso-1h-v1` ist ein ungebundener,
verworfener Strukturentwurf und darf nicht aktiviert werden. Keine globale
Browser-Bindung und keine Aenderung am master-Realm.

## Auslieferung und Migration

13 zusammengehoerende Laufzeitdateien je Instanz. `CLUBUNIO_WEB_SSO_ENABLED=true`
steht dauerhaft in der jeweiligen Env; Cache enthaelt ausschliesslich das neue
SSO-Flag und session.lifetime=60 als gezielte Aenderung. Datenbank, SMTP,
Provider-Credentials, Rollen-MFA-Flag und Composer-Lock blieben erhalten.
Ohne SSO-Flag bleibt der alte Vertrag aktiv. Keine Datenmigration/DDL.

Werkzeuge: `package-web-sso.py`, `install-web-sso.py`, `check-web-sso-native.py`
und `check-web-sso-provider.py`. Native Varianten werden zusammengefuehrt,
Ausgangshashes und Payloadpin vor Installation geprueft. Env/Config-Sicherungen
AES-256-CBC/PBKDF2, Entschluesselung bytegleich nachgewiesen. Sicherungen nur
rootgeschuetzt auf dem jeweiligen Server unter
`/root/clubunio-releases/web-sso-{dev,stage,prod}-20261202`.

Vollstaendiger Rueckweg: den jeweils **ersten vollstaendigen** before-Ordner mit
`sources`, `.env.enc` und `bootstrap_cache_config.php.enc` verwenden; spaetere
Ordner enthalten bereits SSO-Zwischenstaende. Env/Cache mit der darin liegenden
rollback.key entschluesseln, Quellen aus sources wiederherstellen, damals neue
Dateien aus dem Payloadmanifest entfernen, Dateieigentuemer erhalten, Route-/
Viewcache erneuern und FPM sanft laden. Obige Client-Flows und Plattform-ACR
zuruecksetzen. Nicht nur das Flag deaktivieren: Flow und Backend gemeinsam
zuruecknehmen. Keine globale Datenbankruecknahme.

Stage-Zusammenfuehrung: native Portal-Sitzungsfelder/Linkzuordnung erhalten und
vervollstaendigt. Ein rekursiver Middleware-Helfer im Nachlauf wurde sofort
korrigiert und die native Abnahme komplett wiederholt; finale Variante gruen.
Ein vorheriger PHP-Lintabbruch nahm keine Laufzeitaenderung vor.

## Pruefbelege und Grenzen

- 36 lokale Tests / 213 Assertions: SecurityHardening, RoleMfaPolicy,
  CodeExchange/Refresh, MobileAssurance und PlatformAdminKeycloakLink.
- Je 34 native Pruefungen auf DEV/Stage/PROD, echte PostgreSQL-Transaktionen
  vollstaendig zurueckgerollt. Callback-Austausch dort gestubbt; keine Provider-
  oder E-Mail-Aufrufe aus diesen Fixtures.
- Separater echter Keycloak-Test: Passwort+OTP, signierte Tokens, Wechsel
  durch alle sieben Clients ohne Passwort/OTP, Refresh mit gleicher Identitaet
  und MFA, Plattform-MFA ohne ACR-Claim, erzwungene Reauthentifizierung und
  zentraler Logout erfolgreich. Wegwerf-IdP-Konto anschliessend entfernt.
- Sieben echte Webeinstiege: richtiger Client/Callback, PKCE S256 und keine
  erzwungene Neuanmeldung. Cookieattribute und Sitzungskonfiguration aller
  Instanzen separat gelesen. DE/EN: 3076 Schluessel geprueft.

Belege: [evidence/web-sso-20261202](evidence/web-sso-20261202).
Der Ablauf einer Stunde wurde mit kontrollierten alten Zeitstempeln geprueft,
nicht durch eine reale Stunde Warten. Persoenlicher Browserwechsel mit einem
bestehenden Vereinskonto und der sichtbare Heartbeat-Langzeittest bleiben eine
zusaetzliche Benutzerabnahme; keine Behauptung einer absolvierten Langzeitmessung.

Google/Facebook-/Apple-Einrichtung ist ein separater offener Arbeitsstrang;
dieser SSO-Release behauptet keine abgeschlossene Social-Login-Abnahme.

Quelle: [Keycloak Step-up-Flow](https://www.keycloak.org/docs/latest/server_admin/index.html#_step-up-flow).
