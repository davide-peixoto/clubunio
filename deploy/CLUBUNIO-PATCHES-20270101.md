# Wartung am 1. Januar 2027 um 03:00 Uhr

## Zwischenstand um 03:18 Uhr Schweizer Zeit

**Rollout nach DEV angehalten.** Auf dem Pi wurden `composer.lock` und
`vendor` ausgetauscht. Die letzte Rückmeldung bestätigte den lokalen Test.
Die externe Abnahme fehlt. Stage und PROD auf dem VPS verwenden weiterhin
die vorherigen Pakete. Für PROD wurde keine Freigabe ausgeführt.
Es gab keine Migration, keinen Eingriff in Fachinformationen, keine
Änderung an RunCloud und keinen durch die Wartung ausgelösten Hostneustart.

## Geprüfte Änderungen

Der Quellstand `15c730270e08d7dbc6fb5a52a86e4676a5d54d15` aktualisiert
17 Symfony-Laufzeitpakete und das Entwicklungswerkzeug symfony/yaml
auf [7.4.28](https://github.com/symfony/symfony/releases/tag/v7.4.28),
das AWS SDK für PHP von 3.416.1 auf
[3.416.2](https://github.com/aws/aws-sdk-php/releases/tag/3.416.2)
und OpenSpout von 4.33.2 auf 4.33.3. Letzteres behebt
[GHSA-2fvc-2hc6-3v92](https://github.com/openspout/openspout/security/advisories/GHSA-2fvc-2hc6-3v92)
beim Lesen von XLSX-Dateien. Das zusätzliche WebAuthn-Paket 2.2.0 bleibt
im separaten VPS-Paketsatz erhalten.

- Isolierter Hook mit 3’095 Übersetzungsschlüsseln DE/EN, 3’112 bestandenen
  Tests, 165’622 Assertions und 1’297 im Offline-Modus übersprungenen Tests.
  Beide GitHub-Prüfungen zum Quellstand erfolgreich.
- Zwei Composer-Audits und Plattformprüfungen erfolgreich. Sicherungen der
  drei Paketstände vorab extrahiert und mit den Originalen verglichen.
- DEV meldete nach der Aktivierung 24 erfolgreiche Prüfungen je Laufzeitkonto,
  darunter PostgreSQL im Lesemodus und eine XLSX-Schreib- und Leseprobe.
  Vier lokale HTTP-Prüfungen für Status, Login-Weiterleitung und Assets bestanden.
- Für die fünf Frappe-Echtzeitdienste wurden getrennte Images mit
  [ws 8.23.4](https://github.com/websockets/ws/releases/tag/8.23.4) auf
  ARM64 und AMD64 isoliert geprüft. Socket.IO-Verbindungsaufbau und
  Ereignisbestätigung bestanden. Kein Wechsel der laufenden Container.
  Andere Versionsbindungen bleiben erhalten.

## Ausfall und weitere Abnahme

Die unabhängigen VPS-Prüfungen von DEV und der ERP-Anbindung von Stage
waren um 03:13 Uhr erfolgreich. Der Paketwechsel begann um 03:14:01 Uhr.
Die nächste öffentliche DEV-Prüfung startete um 03:14:20 Uhr und schlug
fehl. Auch die Stage-Verbindung zum ERP auf dem Pi fiel aus. SSH und
direktes HTTP im lokalen Netz liefen in Zeitüberschreitungen. Um 03:17 Uhr
antworteten die öffentlichen Adressen von DEV und ERP DEV mit HTTP 502.
Die zeitliche Abfolge allein belegt keine technische Ursache. Der Pi war
für die abschliessende Protokoll- und Integritätsprüfung unerreichbar.
Stage und PROD lieferten am Statusendpunkt HTTP 200, die Anmelderouten
HTTP 302. ERP PROD beantwortete die Ping-Anfrage erfolgreich.

1. Vor Ort Netzwerk, Stromversorgung und Konsole prüfen. Vor einem Neustart
   separat die Freigabe einholen. Bei wiederhergestelltem Zugriff Bootzeit,
   Kernel, Speicher, Datenträger, Tunnel, Container und Dienstprotokolle
   ab 03:13 Uhr prüfen. Stillgelegte Dienste ausgeschaltet lassen.
2. Im privaten Releaseverzeichnis des Pi für `patch-01a2cef9-010127` die
   DEV-Marker, Paketprüfsummen und den aktiven Stand mit dem Manifest
   vergleichen. Keine blinde Wiederholung. Bei bestätigtem Paketfehler
   den geprüften vorherigen Stand von `vendor` und `composer.lock`
   gemeinsam wiederherstellen und die Prüfungen wiederholen.
3. Externe DEV-Abnahme und Stage-ERP-Verbindung nachweisen. Vor einer
   Fortsetzung die Sicherungen erneuern und die Abhängigkeiten erneut
   prüfen. Reguläre Updates nur im nächsten 03:00-Lauf, nach DEV und Stage
   mit [versiegeltem PROD-Gate](CLUBUNIO-PROD-RELEASE-GATE.md). Für die
   Echtzeitdienste einen eigenen Releaseplan und Rückweg verwenden.
