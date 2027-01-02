# ClubUnio-Wartung vom 2. Januar 2027

## Stand nach dem Rückweg auf DEV

Der Lauf um 03:00 Uhr Schweizer Zeit endete nach einem fehlgeschlagenen
Containerwechsel auf ERP DEV. Der WebSocket-Dienst läuft wieder mit
`ws 8.23.1`. Auf DEV wurde die Sperrdatei für die Frontend-Abhängigkeiten
aktualisiert. Stage und PROD blieben unverändert. Es gab keine Migration,
keinen Hostneustart und keinen Eingriff in RunCloud. Das PROD-Gate wurde
lokal getestet. Auf dem VPS fand keine PROD-Freigabe statt.

| Paket | DEV | Stage und PROD |
| --- | --- | --- |
| Symfony HTTP Kernel | 7.4.28 | 7.4.27 |
| AWS SDK PHP | 3.416.2 | 3.416.1 |
| OpenSpout | 4.33.3 | 4.33.2 |
| lru-cache im npm-Lock | 11.6.9 | 11.6.8 |
| ws für Frappe Echtzeit | 8.23.1 nach Rückweg | 8.23.1 |
| libtirpc-common und libtirpc3t64 | 1.3.4+ds-1.1build1 | 1.3.4+ds-1.1build1 |

## Prüfungen

- Die [DEV-Aktualisierung vom 1. Januar](CLUBUNIO-PATCHES-20270101.md)
  wurde nachträglich abgenommen. Live-Paketbaum, Composer-Lock, Prüfmarker
  und Rücksicherung stimmen mit dem Beleg überein. Der Routencache änderte
  sich bei einer späteren Produktfreigabe. Kein erneuter Composer-Wechsel
  auf DEV. Neue Stage- und PROD-Paketsicherungen wurden zur Probe entpackt
  und verglichen. WebAuthn 2.2.0 bleibt auf dem VPS erhalten.
- Quellstand `d3f2f6bf8b8c38e5b4a03b04733ba1a13356490b` aktualisiert
  [lru-cache](https://www.npmjs.com/package/lru-cache/v/11.6.9) über
  Fabric und jsdom. Nur ein Eintrag in package-lock.json änderte sich.
  Zwei isolierte Builds ergaben 17 identische Dateien. Kein Austausch der
  ausgelieferten Assets. Auf den Zielsystemen ist kein node_modules installiert.
- Der isolierte Hook prüfte 3’095 Schlüssel auf Deutsch und Englisch.
  3’112 Tests mit 165’622 Assertions bestanden, 1’297 im Offline-Modus
  übersprungen. [GitHub-Prüfung](https://github.com/davide-peixoto/clubunio/actions/runs/53234117551)
  erfolgreich. Beide Composer-Audits der Kandidaten, beide npm-Audits und
  14 lokale Gate-Tests bestanden. Auf DEV bestanden 24 Prüfungen je
  Laufzeitkonto mit PostgreSQL-Leseprobe und XLSX-Rundlauf sowie vier HTTP-Tests.
- Die beiden flüchtigen QA-Datenbanken wurden verschlüsselt gesichert und
  in getrennten, netzisolierten MariaDB-Instanzen wiederhergestellt. Alle
  803 und 2’397 Tabellenprüfsummen stimmten überein. Die temporären Kopien
  und Schlüssel wurden nach der Prüfung entfernt.

## ERP DEV und Wiederherstellung

Die neuen Images mit [ws 8.23.4](https://github.com/websockets/ws/releases/tag/8.23.4)
bestanden den isolierten Socket.IO-Verbindungsaufbau und die Ereignisbestätigung
auf ARM64 und AMD64. Die gesicherten OCI-Images wurden einschliesslich der
einzelnen Schichten geprüft.

Um 03:13 Uhr beendete Docker den vorherigen DEV-Container nach zehn Sekunden
Wartezeit. Bei zwölf Prüfversuchen zwischen 03:13:15 und 03:13:37 meldete
Docker den neuen Container als nicht laufend. Der öffentliche Socket.IO-Test
ergab vorübergehend HTTP 502. Die Compose-Datei wurde automatisch aus der
Sicherung wiederhergestellt. Der bisherige Container wurde um 03:13:40 neu
erstellt. Der lokale Handshake und der externe Test mit HTTP 200 bestanden.
Die Ursache ist offen. Isolierte Tests mit dem tatsächlichen Frappe-Startskript,
separatem Redis und beiden Image-Varianten sowie ein eigener Compose-Wechsel
konnten das Verhalten nicht reproduzieren.

Um 03:20 Uhr bestand auf dem Pi zusätzlich der isolierte Wechsel von
8.23.1 auf 8.23.4 und zurück. Dazu dienten ein internes Testnetz, ein
eigener Redis, synthetische Einstellungen und ein neues Testvolume.
Mit `--wait --wait-timeout 20` meldete Compose alle drei Starts als
erfolgreich. Jeweils danach wurden Image, Laufzustand und WebSocket-Handshake
geprüft. Container, Volume und Testnetz wurden wieder entfernt.
Dieser Test klärt die Ursache auf DEV noch nicht. Für den nächsten
Versuch die Startprüfung und die getrennte Handshake-Prüfung beibehalten,
vor dem Rückweg die Zustandsdaten sichern und keine Nutzdaten protokollieren.

Bei der Nachkontrolle waren 46 Container auf dem Pi und neun auf dem VPS
aktiv. Alle fünf internen Handshakes und elf Redis-Pings bestanden. DEV,
Stage und PROD lieferten HTTP 200, die Weiterleitungen führten zur
Keycloak-Anmeldeseite. OIDC-Metadaten, ERP-Pings, öffentliche Socket.IO-Tests,
Worker, ERP-Jobs, MCP und Ollama waren verfügbar. Die OpenAI-Kostentimer
waren aktiv, die letzten Läufe erfolgreich. Die vier stillgelegten
Container blieben aus. Der Pi lief über WLAN. eth0 meldete kein Trägersignal.

## Nächster Wartungslauf

1. Den Containerwechsel mit gleicher Compose-Version und denselben Optionen
   isoliert nachstellen. Vor einem Rückweg den Docker-Zustand mit Startzeit,
   Exit-Code, Fehlerklasse und Compose-Status erfassen. Einen nicht gestarteten
   Container von einem abgebrochenen Prozess unterscheiden. Keine blinde
   Wiederholung auf DEV. Erst nach erfolgreicher DEV-Abnahme weitergehen.
2. Vor dem nächsten 03:00-Lauf die ausstehenden Pakete separat bewerten.
   Für Stage und PROD bleiben unter anderem die
   [OpenSpout-Korrektur](https://github.com/openspout/openspout/security/advisories/GHSA-2fvc-2hc6-3v92)
   und der Frontend-Lock offen. Sicherungen erneuern, Stage prüfen und vor PROD
   [inspect, check und apply](CLUBUNIO-PROD-RELEASE-GATE.md) durchführen.
   Der aktuelle PROD-Stand mit den getrennten Produktänderungen bleibt geschützt.
3. [USN-9941-1](https://ubuntu.com/security/notices/USN-9941-1) wurde für
   beide Hosts mit APT simuliert. Alte und neue Bibliotheken bestanden den
   isolierten Ladetest. Postfix nutzt die Bibliothek auf dem VPS. Vor der
   Aktivierung Mailverkehr und Rückweg erneut prüfen. Kein Dienstwechsel erfolgt.
4. Für die [kritische orjson-Lücke](https://github.com/advisories/GHSA-x24x-6cph-g679)
   war auch in 3.13.0 keine Korrektur ausgewiesen. Frappe nutzt 3.11.9.
   Weiter stündlich prüfen. Der Hoster muss den Patchstand von nginx-rc bestätigen.
