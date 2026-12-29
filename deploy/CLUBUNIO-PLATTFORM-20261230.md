# Plattformwartung vom 30.12.2026

Ergänzung zum [Livewire-Release vom 29.12.](CLUBUNIO-PATCHES-20261229.md).
Der Stand betrifft die aktiven ClubUnio-Dienste. Hostpakete und Neustart folgen im separaten Wartungsfenster. Keine Zahlungen und keine Übernahme von Altdaten.

## OpenAI-Kosten

Die beiden Korrekturen in `3fce2cd5` und `0819cdae` laufen auf DEV, Stage und PROD.
Die Hashes des ausgelieferten Dienstes stimmen auf allen drei Instanzen überein.

- Geldbeträge mit vielen Nachkommastellen und wissenschaftlich dargestellte Nullwerte führten zum Abbruch. Dezimalwerte werden vor der abschliessenden Rundung präzise addiert.
- Der Anbieter lieferte für den laufenden Dezember erst 28 ganze Tage. Nur ein lückenloser Zeitraum ab Monatsbeginn darf als vorläufig gespeichert werden. Tatsächliches und angefordertes Ende bleiben unterscheidbar. Fehlende Tage werden nicht mit null aufgefüllt. Abgeschlossene Monate benötigen weiterhin vollständige Abdeckung. Vorläufige Daten sind für die Verrechnung gesperrt.
- Die Leseprobe für November und Dezember war erfolgreich. Der reguläre Dienst auf PROD wechselte von zwei Fehlern auf zwei erfolgreiche Abrufe ohne Fehler. Der tägliche Timer bleibt bestehen. Keine Zugangsdaten geändert.

## Geprüfte Versionen

| Dienst | Stand | Nachweis |
| --- | --- | --- |
| [Keycloak](https://github.com/keycloak/keycloak/releases/tag/26.8.4) | 26.8.4 | VPS mit wiederhergestellter PostgreSQL-Kopie, Vergleich der Bestandszahlen und OIDC. Pi-Pilot mit bestehender H2-Datenbank und OIDC. |
| [Redis](https://github.com/redis/redis/releases/tag/8.6.10) | 8.6.10 | Neun Instanzen auf dem Pi und zwei im ERP-PROD. RDB vor dem Wechsel, Versionsabfrage und PONG. |
| ERPNext und Frappe | 16.64.1 und 16.68.0 | ERP-PROD, DEV und die laufenden Pi-Piloten. Schweizer Erweiterung 0.0.6 auf PROD. Bestehende Erweiterungen der Piloten beibehalten. |
| MariaDB in den ERP- und Wiki-Containern | 11.8.10 | Acht Pi-Datenbanken und die bereits aktuelle ERP-PROD-Datenbank. Zwei Testdatenbanken bleiben auf tmpfs. |
| Frappe Wiki | 3.7.0 | Aktualisiertes Frappe, beide Sites sowie Reader und Editor. |
| LibreChat, MongoDB und Ollama | 0.8.9, 8.0.40 und 0.40.26 | HTTP-Health, MongoDB-Ping aus LibreChat, Modellliste und Versionsendpunkt. |
| AI-MCP | Node 24.24.0, SDK 1.32.3, Zod 4.6.7 | Anwendungscode verglichen, Healthcheck bestanden. Das npm-Audit der produktiven Abhängigkeiten meldete vor dem Update 14 Treffer und danach 0. |
| n8n und PostgreSQL-Container | 2.50.21 und 16.16 | Stabile n8n-2er-Linie, Readiness und Vergleich der Anzahl von Workflows und Zugangsdaten. PostgreSQL auch beim Website-Pilot. |
| pgAdmin | 9.20 | SQLite-Kopie, Konten und Servereinträge verglichen, Abhängigkeiten und Ping geprüft. |

## Ablauf und Releasebelege

Alle erfolgreichen PROD-Freigaben hatten 377 native Prüfungen im ClubUnio-Gate, unverändertes ClubUnio-Schema, keine geänderten ClubUnio-Tabellen und keine Abweichungen der überwachten Laufzeitdateien. ERPNext verwendet eine eigene Datenbank. Die privaten Nachweise bleiben auf dem jeweiligen Host.

| Release-ID | Ergebnis |
| --- | --- |
| `30dec62eab944aa2b7cc540e753c47b6` | Kostenabruf, Keycloak und Redis aktiviert |
| `30dec65ecc57491f9f46a6aa1235b10a` | ERP-Kopie und Freigabeprüfung bestanden. Aktivierung nach dem Imagewechsel beim HTTPS-Test angehalten. |
| `30deca7144ca4433b96dd7039855cf87` | ERP-Verbindung korrigiert. HTTPS, SSO und Backup erfolgreich. |
| `30decd3bea5a477fbc6eda3dde416621` | pgAdmin aktiviert |
| `30decd3bea5a477fbc6eda3dde416622` | ERP-Worker und Startkonfiguration aktualisiert, Compose geprüft |

Die isolierte ERP-Kopie durchlief zwei Migrationen. Identitäten und Geschäftsdaten blieben erhalten. Die Prüfungen umfassten die gesperrten Zahlungswege und deutsch- und englischsprachige QR-PDFs. Vor und nach dem Wechsel wurde ERP-PROD gesichert.

**ERP-Unterbrechung.** Nach der Migration startete Socket.IO ohne die vom neuen Image verlangte Backend-Adresse nicht. Das Frontend lieferte zeitweise 502. Der Korrekturplan setzte `webserver_host=backend` und `webserver_port=8000` auf PROD. Der Konfigurator setzt beide Werte auch bei einer neuen Installation. Login, Ping und Socket.IO-Handshake lieferten danach HTTP 200, anonymer Lead-Zugriff 403. Der einmalige Konfigurator darf beendet sein. Backend, Frontend, WebSocket, Scheduler und beide Queues müssen laufen.

Auf dem Pi blieben die DB-Berechtigungen unverändert. Für ERP-DEV die interne Zuordnung der Container zu den bestehenden, adressgebundenen Rechten kontrollieren. Migrationen benötigen einen dafür berechtigten Prozess. Bei den beiden geschützten Stage-Piloten führen die Login-Weiterleitungen bis zur Keycloak-Anmeldung. Ein direkter anonymer Ping von aussen wird dort abgewiesen. Ein persönlicher Login mit MFA war nicht Teil der Prüfung.

## Tests und Betrieb

Für den zweiten Kostenfix bestanden 3’112 Offline-Tests mit 165’622 Assertions. 1’297 native oder optionale Tests waren im Offline-Profil deaktiviert. Die drei GitHub-Prüfungen für beide Code-Commits waren grün. Zusätzlich bestanden 27 lokale Tests für Gate, Laufzeitpromotion, ERP und Keycloak. Die Sicherungskopien, privaten Betriebsprotokolle und Secrets gehören nicht ins Repository.

Bei der ergänzenden einstündigen Protokollstichprobe auf dem VPS gab es fehlgeschlagene SSH-Passwortversuche und keine erfolgreiche SSH-Passwortanmeldung. Keycloak protokollierte unter anderem ungültige Anfragen, Token und unbekannte Benutzer. Die Stichprobe und die [vorherige Protokollprüfung](CLUBUNIO-PATCHES-20261229.md) liefern keinen bestätigten Missbrauch. Sie schliessen einen früheren Zugriff nicht aus.

**Hostwartung.** Einmalig am 30.12. um 03:00 Uhr Europe/Zurich, zuerst Pi, dann VPS. Für die zwei flüchtigen QA-Datenbanken ist vor dem Pi-Neustart die RAM-Sicherung des Wartungsprozesses erforderlich. Nach der neuen Boot-ID Wiederherstellung prüfen. Gestoppte Rückfallcontainer mit Suffix `-before-30dec` nicht starten. Laufende Dienste und manuell gestartete Container mit dem Ausgangsbestand vergleichen. Danach auch ERP-Synchronisation, Socket.IO, Keycloak, Datenbanken, pgAdmin, KI-Dienste und OpenAI-Timer prüfen. Die Ausführung und das Ergebnis der Hostwartung stehen separat aus.
