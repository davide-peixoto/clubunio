# ClubUnio am 30.12.2026 um 03:00 Uhr Schweizer Zeit

Beide Hosts liefen nach je einem Neustart mit neuer Boot-ID. Archive, Paketlisten,
Konfigurationen und Rollback-Bestand wurden vorab geprüft. Keine Paketentfernung,
keine Distributionsumstellung. Die Paketinstallation unterdrückte vorzeitige
Dienstneustarts. Keine weiteren Host- oder Dienstneustarts freigegeben.

| Host | Pakete und Kernel | Abnahme |
| --- | --- | --- |
| Pi | 52 Updates, 6.8.0-1068-raspi, Docker 29.10.2 | 50 Container einschliesslich 18 manueller Instanzen, beide QA-DBs aus dem RAM wiederhergestellt und abgeglichen, Backend 960127 aktiv |
| VPS | 19 Updates, 6.8.0-163-generic, Node 24.24.0, MariaDB 11.4.14 | Alle 9 ERP-Container, PostgreSQL, PHP, nginx, Keycloak und pgAdmin aktiv. Die zuvor laufenden manuellen PHP-Pools wurden wieder gestartet. |

Der [widerrufene Redis-Schlüssel](https://redis.io/docs/latest/operate/oss_and_stack/install/install-stack/apt/)
wurde auf dem VPS nach Prüfung des Herstellerfingerabdrucks und der
InRelease-Signatur ersetzt. APT aktualisierte den Index fehlerfrei.
Redis-Server und -Tools 8.10.5, Hostdienst weiterhin deaktiviert und inaktiv.
Die elf aktiven Redis-Container antworteten mit PONG. Auf dem Pi steht
msodbcsql18 18.7.2.1 wegen der ungeklärten Lizenzbestätigung aus.

Login-Weiterleitungen und /up auf DEV, Stage und PROD endeten mit HTTP 200.
ERP-Ping, Socket.IO, OIDC, MCP, LibreChat, n8n und pgAdmin antworteten.
Die Rollenprüfungen auf Stage und der DEV-ERP-Abgleich waren im Hochlauf
kurzzeitig fehlgeschlagen und liefen regulär wieder erfolgreich. Beide Hosts
ohne fehlgeschlagene Units. Der PROD-Kostentimer ist aktiv.

## ERP DEV und Stage

Vor dem Neustart die neun Adressen im internen DEV-Netz fest zugeordnet.
Backend .8, kurze Queue .5, lange Queue .7, Scheduler .6. Alle vier DB-Zugriffe,
unveränderte Grants und beide lesenden Queue-Aufträge geprüft.
Der allgemeine Scheduler bleibt pausiert. Die historische queue.py ist an
das alte Image und den damaligen Konfigurationshash gebunden. Der erneute
Abgleich hat das neue Image per Digest, den alten Sollhash und als einzige
zusätzliche Konfiguration den von Frappe generierten Flow-Schlüssel geprüft.
Alte Rollback-Dateien unverändert lassen. Die [beiden sicheren Aufgaben](owner-support-pilot/jobs89/README.md)
wurden nach erfolgreichem Restore wieder freigegeben.

## Reguläre Patchrunde

Die Lockfiles für DEV und VPS enthalten ausschliesslich zwei neue Paketstände,
league/commonmark 2.12.2 und sabre/uri 3.1.4. Auf dem VPS bleibt lbuchs/webauthn
2.2.0 erhalten. Beide Audits ohne Treffer. Die Aktivierung erfordert den
isolierten Gesamttest, die gestaffelte Abnahme und das PROD-Gate.
