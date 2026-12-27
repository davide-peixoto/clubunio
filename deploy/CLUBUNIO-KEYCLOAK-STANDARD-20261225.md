# Keycloak-Standardanmeldung mit Vereinsdesign · 25.12.2026

## Aktive Auswahl im Realm `clubunio`

Unter **Clients → Client auswählen → Settings → Login theme** lässt sich das Design pro Einstieg ändern. Die Auswahl gilt auch für die OTP-Maske. Die jeweilige Domain wählt weiterhin den passenden Client. Neue Sitzungen über den Einstieg der Anwendung starten. Eine aktive SSO-Sitzung kann das Formular überspringen.

| Client mit Suffix dev, stage oder prod | Standard | Alternative auf DEV | Alternative auf Stage und PROD |
| --- | --- | --- | --- |
| clubunio-platform-* | clubunio-standard | clubunio-glass-dev | clubunio-glass |
| clubunio-verein-* | clubunio-standard | clubunio-glass-dev | clubunio-glass |
| clubunio-sv-sissach-* | sv-sissach-standard | sv-sissach-glass-dev | sv-sissach-glass |

Für PROD auch bei einem Wechsel zurück den versiegelten Releaseweg verwenden. Die Tabelle ersetzt die frühere Theme-Auswahl aus dem [Stand vom 24.12.](CLUBUNIO-STAGE-LOGIN-20261224.md). Beide Glassy-Varianten bleiben pro Marke vollständig installiert.

## Gestaltung und Bedienung

Keycloak rendert die originalen Formulare aus dem installierten Parent `keycloak`. Die Themes unter [keycloak/themes](keycloak/themes) erben die helle, zentrierte Maske von `clubunio` bzw. `sv-sissach`. Das SVS-Theme übernimmt das Wappen und verwendet Vereinsrot für Akzente und Aktionen. Das Favicon bleibt das ClubUnio-Signet. Bei einer Neuinstallation die beiden Standard-Verzeichnisse und die zusätzliche Datei `clubunio/login/resources/js/clubunio-otp-v1.js` zusammen mit den vorhandenen Parents übernehmen.

Das einzige OTP-Eingabefeld unterstützt Einfügen und den Keycloak-Autofill-Hinweis. Das Skript der Standard-Themes sendet über das native Formular nach sechs Ziffern ab. Bei Änderung der sechsstelligen TOTP-Richtlinie die Länge im Skript anpassen und erneut testen. Ohne Skript steht der normale Anmeldebutton zur Verfügung. Die Navigation nach der Registrierung bleibt erhalten. Keine Änderungen an Flows, Rollen, Sitzungsrichtlinien, Identitätsanbietern, Admin-, Konto- oder Mail-Themes.

## Release und Rückweg

1. Die drei DEV-Zuordnungen auf einer temporären Kopie der Theme-Attribute in beide Richtungen testen. Nach Installation der Ressourcen bei gestopptem Keycloak [standard-login-dev.sql](keycloak/standard-login-dev.sql) mit `psql -X -v ON_ERROR_STOP=1 -v revert=false -d keycloak` ausführen. Zum Zurückwechseln auf DEV `revert=true` verwenden. Dienst anschliessend starten und Discovery prüfen.
2. Für Stage und PROD die sechs Zuordnungen mit [promote-keycloak-standard.py](promote-keycloak-standard.py) und dem geprüften Manifest der Theme-Dateien auf einer temporären Kopie testen. Der Modus `probe` prüft den Hin- und Rückweg. Die Aktivierung `promote` und die Rücknahme `restore` erfordern jeweils einen eigenen [versiegelten Releaseplan](CLUBUNIO-PROD-RELEASE-GATE.md). Der Helfer erwartet den SHA-256 von `themes.json` als zweites Argument. Das Manifest enthält relative Ressourcenpfade unter `/opt/keycloak/themes` mit ihren SHA-256-Werten.
3. Beim Umschalten wird der gemeinsame Keycloak-Dienst kurz angehalten. Das Kommando prüft die erwarteten Zuordnungen, ändert ausschliesslich sechs Werte von `login_theme` in einer Transaktion und prüft Discovery und Zielzustand. Bei einem Fehler nach dem Wechsel stellt es die vorherigen Werte wieder her. Die Themes bleiben verfügbar. Keine Migration der ClubUnio-Datenbank.

Release `5108db3a52ed47738032a4726af75d65` zu Commit `4d59faa2`. Private Pläne und Sicherungen liegen unter `/root/clubunio-releases/keycloak-standard-stable-20261225/` und `/root/clubunio-releases/keycloak-standard-dev-20261225/`. 370 Prüfungen je PROD-Kopie, keine Schema- oder Fachdatendifferenzen. [Prüfbeleg](evidence/keycloak-standard-20261225/checks.json).

## Abnahme

- Vor der Promotion alle drei DEV-Clients per HTTPS auf Deutsch und Englisch geprüft. Chrome zeigt beim Einstieg über die zentrale Domain und die SVS-Domain das jeweilige Logo, E-Mail, Passwort, Passkey-Link sowie Facebook, Google und Microsoft.
- Nach dem Wechsel alle neun Clients in beiden Sprachen direkt am Keycloak-Endpunkt mit registriertem Callback und PKCE geprüft. Keine Weiterleitung zum Callback bei diesen Formularprüfungen. Ressourcen inklusive Logo und Favicon mit den Projektdateien verglichen.
- Zehn synthetische OTP-Fälle einschliesslich führender Null, Einfügen, Korrektur und manuellem Absenden. Kein vollständiger Login mit echten Zugangsdaten oder MFA. Im separaten DEV-Aufruf mit bestehender Plattform-SSO-Sitzung war der Portalzugriff mit HTTP 403 gesperrt. Die lesende Prüfung bestätigte die fehlende Vereinsberechtigung. Keine Freischaltung vorgenommen.
