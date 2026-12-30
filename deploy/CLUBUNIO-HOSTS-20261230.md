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
2.2.0 erhalten. Beide Audits ohne Treffer.

## Freigabe und Abnahme

Quellcommit `284550f3cb5202d93efa880ca85df66803fe595c`. Die vollständige
isolierte Offline-Regression bestand mit 3.112 Tests und 165.622 Assertions.
Im Offline-Profil blieben 1.297 Opt-in-Tests deaktiviert. DE und EN stimmten
in 3.095 Schlüsseln überein. Beide GitHub-Workflows und alle 14 lokalen
Tests des Release-Gates bestanden.

Die beiden Pakete wurden auf DEV, Stage und PROD in dieser Reihenfolge
aktiviert. Jeweils sieben Bibliotheksprüfungen mit dem bisherigen und dem
neuen Stand, 18 native Prüfungen einschliesslich lesender PostgreSQL-Transaktion
und vier Webprüfungen. DEV startete als admin und www-data. HTTPS für
/up und /login mit Weiterleitungen auf allen drei Instanzen erfolgreich.
Keine zusätzlichen Neustarts oder Cache-Neubauten.

Die drei frischen Wiederherstellungen für PROD prüften je 377 Tabellen.
Keine DDL, keine geänderten Bestandstabellen, alle 16 geschützten
Laufzeitdateien unverändert. Die Aktivierung über den Wrapper aktualisierte
die Baseline auf den Quellcommit.

- Release `30decc81bc694746ab82c33f0a42cb53`
- `inspect-a5f910fa85514332be0e3a3cf2619b99`
- `check-81af5f0ea48b4b01a7f2252026a6bac2`
- `apply-1cb4eab9770e45cfa22e0675cd049fed`
- Schema SHA-256 `0a3f050c0c016c3a7078998f2489d3558c4869836abdc8b7b5201ee387b8e8ed`
- Plan SHA-256 `667061a797aa8f0b723863dade7bfc7e540887ca960ebdb6b57abfd380480c4e`

Die bisherigen vendor-Verzeichnisse und Lockfiles liegen nach dem atomaren
Tausch im privaten Releaseordner `clubunio-20261230-0300-a8f21bca9` unter der
jeweiligen Umgebung in candidate. Vor einem Rückweg die Manifeste und die
Hashwerte beider Seiten prüfen und einen neuen versiegelten Plan verwenden.
Keine alte Freigabe erneut verwenden.

## Weitere Kontrollen

Beide ERP-Queues, Backend und Scheduler auf Pi und VPS sowie die ERP-Piloten
und beide Wiki-Sites konnten im Lesemodus auf ihre Datenbanken zugreifen.
Die ERP-Rollenprüfungen und die regulären Abgleiche liefen nach dem
Hochlauf wieder erfolgreich. Stichprobe nach dem Neustart um 03:28 Uhr
auf dem VPS mit sechs fehlgeschlagenen und null erfolgreichen SSH-Anmeldungen
per Passwort. In den geprüften Zugriffen keine auffälligen Livewire-POSTs.
Das schliesst frühere Zugriffe nicht aus.

Der reguläre Kostenabruf auf PROD endete um 03:40:07 Uhr Schweizer Zeit
(02:40:07 WET) mit zwei erfolgreichen Abrufen und null Fehlern. Der Timer
blieb aktiv.

Für die beiden Tunnel-Updates und die Node-Laufzeit in LibreChat sind
gesonderte Neustartfreigaben erforderlich. Das neue MariaDB-Image für
ERP-PROD hat bei gleicher Version einen anderen Digest. Vor einer
Freigabe die Paketunterschiede und die Wiederherstellung isoliert prüfen.
Die einmalige Hostfreigabe ist ausgeschöpft.
