# SV Sissach: Vereins-KI-Freigabe (03.12.2026)

## Fortsetzung 04.12.2026 (Europe/Zurich)

Benutzer hat ausdruecklich dasselbe PROD-Projekt und denselben PROD-Key fuer
DEV/Stage freigegeben und die externe IP-Freigabe bestaetigt. Dies ersetzt fuer
SV Sissach die bisherige Vorgabe getrennter Projekte pro Umgebung.

Echter PROD-GET /v1/models nun HTTP200, Bildmodell gpt-image-2.5-flare vorhanden.
Credentials ausschliesslich im Arbeitsspeicher ueber SSH transportiert, auf
jedem Ziel mit dessen Laravel-Schluessel verschluesselt versiegelt; kein Key in
Dateiargumenten/Logs/Git/Chat. DEV und Stage erfolgreich mit dem bestehenden
TenantAiConfiguration-Service verifiziert und aktiviert (Revision3).
Datenschutzfreigabe true, Monatsbudget unveraendert USD30 je Instanz; die
ClubUnio-Zaehler gelten je Instanz, OpenAI rechnet das gemeinsame Projekt ab.
Erneute echte Readbacks auf beiden Zielen HTTP200 inkl. gelistetem Bildmodell.
Keine Bild-/Textgenerierung, keine neuen Usage-Zeilen. Andere Vereinsverbindungen
und geschuetzte Runtime-/Konfigurationsdateien unveraendert. Rollbackprobe vor
Aktivierung je Ziel erfolgreich; verschluesselter Before-Key im root-privaten
connection-before-ENV.json der Releaseakte, kein unverschluesselter Key-Export.

Releaseakte je Ziel /root/clubunio-releases/svs-ai-activation-20261203/ENV/:
activate.php, owner.py, manifest.json (verschluesseltes Credentialpaket),
test-ENV.json und apply-ENV.json. PROD-Kopieprobe erfolgreich: Revision5,
enabled/verified/privacy_reviewed true, Budget USD30, andere Verbindungen und
Usage unveraendert, Transaktionsrollback und Loeschung der eigenen Kopie.
Null bezahlte Generierungen. PROD anschliessend erfolgreich aktiviert (Revision5).
Die ersten Kopieproben scheiterten an der absichtlich auf PROD beschraenkten
Runtime-DB-Rolle bzw. dem TLS-Zielnamen; keine Liveaenderung. Die erfolgreiche
Probe muss current_database() explizit binden und verwendet die vorhandenen
root-privaten Lab-Zugangsdaten ausschliesslich fuer die neue lokale Kopie.
PHP laeuft weiter als nativer App-Benutzer. Keine Aenderung an pg_hba, TLS,
Live-DB-Rollen oder Live-Konfiguration; lokaler Loopback nur fuer die Kopie.
Vor der Liveaktivierung blieb PROD deaktiviert/Revision3.

Abschluss04.12.2026 um00:21Uhr Europe/Zurich: alle drei Verbindungen aktiv,
verifiziert und mit Datenschutzfreigabe. Echte GET /v1/models je HTTP200 und
Bildmodell gelistet. Gesonderter Vergleich bestaetigt identisches Projekt und
identischen Key auf DEV/Stage/PROD, ohne Werte/Fingerprints auszugeben.
Oeffentliche Screens DE/EN HTTP200, keine kostenpflichtige Bildgenerierung.

PROD-Release70fe309ce8b9461585bbabe70875d436 aktiviert; finale Inspektion
inspect-55e1ca7e1bbf4187afa9d38d8fcb0f41 und Apply
apply-4731b4af5e364534ab0f7b79dcf4440c unter
/root/clubunio-svs-production/release-checks/RELEASE/.
268 native Erhaltungschecks,0 Konflikte, Wiederholung0Writes; Schema unveraendert
cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc,
keine Runtime-Baselineabweichung, kein Live-Delta-Import. Kopie3 Inserts/98 Updates.
Plan fe3b8d11f4c27d6beac590e409f179ee1b1a742094a3434e990d12d61ce82477,
Quellstand7ccf3de9. Versiegeltes PROD-Paket
b02b986bb4afc0799abd5f29043d471c6a7006c4d2c83eba8ec96d674d903e9f.
[Sanitisierter Releasebeleg](evidence/svs-ai-activation-20261204.json).

Rueckweg: Bei Bedarf Vereins-KI zuerst ueber berechtigten Service deaktivieren;
Credential-/Privacy-Ruecknahme aus root-privatem Before-Datensatz separat unter
Revision-/Tenantpruefung. Keine KI-Nutzungs-/Auditdaten pauschal entfernen.
PROD-Ruecknahme erneut durch den verbindlichen Release-Gate pruefen.

Die folgende Ausgangspruefung beschreibt den inzwischen behobenen Blocker.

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
