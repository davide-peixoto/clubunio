# Wartung vom 30.12.2026 nach der Mittagsfreigabe

## 01.01.2027 – [Keycloak-Mailversand](CLUBUNIO-KEYCLOAK-MAIL-20270101.md)

Bei jedem Keycloak-Update den Provider explizit mit
`--spi-email-template--provider=clubunio` auswählen. Vor und nach dem Wechsel
`tools/keycloak-mail-smoke.py` mit dem jeweiligen optimierten Build ausführen.
Alle zwölf isolierten Mailtests müssen bestehen. Automatischer Echtversand
an Benutzer ist ausgeschlossen.

## Geltende Regeln

Die stündliche Prüfung wertet Meldungen gegen den tatsächlichen Bestand aus.
Der erste Lauf ab 06:00 Uhr prüft zusätzlich täglich den gesamten Bestand.
Massgeblich ist Europe/Zurich. Kritische, bestätigte Treffer werden bei
Erkennung bearbeitet. Kompatible stabile Patches laufen sonst um 03:00 Uhr.
Die vorgezogene Installation am 30.12. war eine einmalige Ausnahme.

Für einen geprüften Patch sind nötige Dienst- und Containerneustarts erlaubt.
Jeder Hostneustart und jede Migration, einschliesslich automatischer
Startmigrationen, erfordert eine eigene Freigabe. Das gilt auch im Notfall.
Bei unbekanntem Migrationspfad anhalten und melden. Isolierte Proben,
Sicherung, Rückweg, Funktionsprüfung und PROD-Gate bleiben verbindlich.

## Pi und ERP Stage

- Microsoft ODBC 18.7.2.1-1 für ARM64 nach ausdrücklicher Lizenzannahme.
  Vorversion und neues Paket gegen den Paketindex geprüft, beide Bibliotheken
  isoliert geladen, nach Installation Registrierung und Integrität geprüft.
- LibreChat 0.8.9 mit Node.js 24.24.0 auf ARM64. Lokales Image aus dem
  unveränderten LibreChat-Image und der Node-Binärdatei aus dem offiziellen
  Alpine-Image. Node-ABI 137 und Binärhash geprüft. MongoDB isoliert
  wiederhergestellt und 75 Collections nach Anzahl verglichen. HTTP 200
  für Konfiguration und 401 für nicht angemeldete Benutzer.
- n8n 2.50.22. PostgreSQL-Kopie mit abgeschottetem Netz getestet. Alle
  drei Workflows, der Zugangsdaten-Eintrag und 392 Migrationseinträge
  abgeglichen. Keine aktiven Workflows. Editor und Readiness erfolgreich,
  geschützte Workflow-API ohne Anmeldung 401.
- Compose erstellte die beiden Container zunächst ohne laufenden Prozess.
  Nach kurzer Unterbrechung beide gezielt gestartet und abgenommen.
- ERP Stage 253 auf cloudflared 2026.12.2. Neuen Connector vor dem
  Abschalten des bisherigen verbunden. Verbindung und Login-Weiterleitung
  geprüft. Startskript auf den geprüften Digest gesetzt.

## PROD

Beide versiegelten Pläne liefen mit inspect, check und apply über den
Wrapper auf jeweils frischen ClubUnio-Kopien. Je 377 native Prüfungen,
keine Abweichung bei Schema, geschützten Tabellen oder Laufzeitdateien.
Ausgangspunkt war `645ae162966e09d41886ee6d5ba50f0b7157f6cc`.

| Release | Geprüfter Umfang |
| --- | --- |
| `e768784e7c234c1a877cdb5567923218` | ERP MariaDB 11.8.10, aktualisiertes Basisimage, amd64. Physische Sicherung isoliert wiederhergestellt, 810 Tabellen und Spaltenmetadaten verglichen, Tabellen geprüft. Kein Upgrade beim Start. |
| `ccb7d05a94e04582aa4f06d817ad26a7` | cloudflared 2026.12.2, Herstellerhash der amd64-Binärdatei geprüft, Dienst und Tunnelverbindung bestätigt. |

Der Datenbankcontainer verwendet weiterhin das bestehende Volume. MariaDB
weicht wegen der Kernel-Einstellung für io_uring auf libaio aus. ERP-Ping,
Socket.IO und Login antworteten. Keine Fehler der ERP-Worker in der
abschliessenden Stichprobe. Auf dem Pi und VPS liefen wieder 50 bzw. 9
Container bei unveränderten Boot-IDs. Login und /up auf DEV, Stage und
PROD sowie OIDC, MCP und der PROD-Kostentimer wurden geprüft.

Für den Rückweg die gesicherten Compose-Dateien und bisherigen Images
verwenden. Beim Tunnel auf dem Pi den vorigen Connector nur bei Bedarf
reaktivieren. Auf dem VPS das bisherige Binary bzw. den alten Image-Digest
über einen geprüften Rückweg verwenden. Die Datenbank bei intaktem
Volume nicht zurücksetzen. Keine Wiederherstellung über Live-Daten.

## Reproduzierbarkeit

Die lokale Ableitung für LibreChat heisst
`clubunio-local/librechat:0.8.9-node24.24.0-arm64`. Auf ARM64 aus den
festen Quellen ohne weitere Installationen bauen und vor Aktivierung
den Node-Binärhash sowie die Laufzeit prüfen.

```dockerfile
FROM node@sha256:0a86784c21bbebb1d901d01fcfb06659da580c0d7e81a712d93e4fa2fb3a89f0 AS runtime
FROM ghcr.io/librechat-ai/librechat@sha256:4a3967a47031c1fdba8302a6a341be7671101e40b617f7934ba25aac69fcea2b
COPY --from=runtime /usr/local/bin/node /usr/local/bin/node
ENV NODE_VERSION=24.24.0
```

- n8n 2.50.22 auf ARM64 `n8nio/n8n@sha256:a5f07a6d11c071294a9b54e1401e9247b603bf554b077b14b78c13c49445f25b`
- Stage-Tunnel `cloudflare/cloudflared@sha256:1984c699f48667554b8249e4f4953bf3d217ec20a9f6974a3770fb79712087e4`
- ERP-Datenbank gemäss [Imagebindung](erpnext-prod/images.expected.json)
- PROD-Tunnel SHA-256 `758796d8fdea3c095a6899865e50a7a80b99d12d63a6e0e881ac14dcb1da51c2`

## Verbleibende Einschränkungen

Für die npm-Befunde in LibreChat und n8n bleiben kompatible Korrekturen
offen. Der LibreChat-Scheduler war bereits vor dem Update blockiert.
RAG ist nicht eingerichtet. Die n8n-Instanz hat keinen internen Python-Runner.
Kein vorhandener Workflow verlangt Python. Keine produktiven Workflows,
echten Zahlungen oder persönlichen MFA-Anmeldungen als Test ausgelöst.
Frappe und pypdf bleiben bis zur gesonderten Migrationsfreigabe offen.
Für nginx-rc fehlt der unterstützte RunCloud-Patch oder Backport-Nachweis.
