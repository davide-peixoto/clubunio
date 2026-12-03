# SV Sissach: Vereins-KI-Freigabe (03.12.2026)

Benutzerfreigabe: Vereins-KI verifizieren und freigeben, auf DEV/Stage/PROD.
Datenschutzbestaetigung und gezielte Aktivierung sind damit beauftragt.
Die Menuebildfunktion ist bereits auf allen drei Instanzen installiert.

## Echte Read-only-Verbindungspruefung

tools/probe-svs-ai-connections.py bootet als App-Benutzer, liest ausschliesslich
SV Sissach und prueft vorhandene Credentials mit GET /v1/models. Keine Bild-
oder Textgenerierung, keine kostenpflichtigen Generierungsauftraege. Ausgaben
enthalten nur Statusflags/HTTPstatus/maschinenlesbaren Fehlercode, keine Keys,
Projekt-IDs oder Providerantworttexte.

| Instanz | Bestand | Ergebnis |
| --- | --- | --- |
| DEV | Key vorhanden, Projekt-ID fehlt, Revision1 | nicht pruefbar |
| Stage | Key und Projekt-ID fehlen, Revision1 | nicht pruefbar |
| PROD | Key und Projekt-ID vorhanden, Revision3 | HTTP401, ip_not_authorized |

Ausgehende IPv4 per HTTPS auf jeweiligem Server ermittelt:
DEV80.219.204.11, Stage/PROD77.90.27.95. Benutzer um Zulassung in OpenAI und
Ergaenzung der fehlenden Projektzugaenge im geschuetzten /ai-settings gebeten.
Getrennte Projekte pro Umgebung gemaess CLUBUNIO-TENANT-AI.md beibehalten;
keine Schluessel zwischen Umgebungen kopiert oder in Chat/Git ausgegeben.

## Noch offen / Migrationsplan

Bis echte Verifikation erfolgreich ist, bleiben enabled/privacy_reviewed/
verified unveraendert false. Budget unveraendert USD30 pro Monat je Instanz.
Keine DB-/Datei-/Konfigurationspromotion durchgefuehrt; kein PROD-Release,
keine Vertragsaktivierung und keine Live-Importwrites. Die Provider-IP-Sperre
wird nicht durch einen Ersatzaufruf von einem anderen Server umgangen.

Nach externer Freigabe: Verbindung je Instanz erneut pruefen, bestehende
TenantAiConfiguration::verify/save mit berechtigtem Account verwenden,
Datenschutzbestaetigung setzen und aktiviert speichern. Aktuelle Revision/
Budget/Projektbindung beibehalten; Nachweis und native Readbacks nachtragen.
PROD-Aenderung zwingend ueber CLUBUNIO-PROD-RELEASE-GATE.md mit frischer
PROD-Kopie, versiegeltem Ownerkommando und Konfigurations-Rueckweg pruefen.
Keine kostenlose Model-Liste als Nachweis einer bezahlten Bildgenerierung
ausgeben; Modellzugriff und erste Generierung gegebenenfalls separat abnehmen.
