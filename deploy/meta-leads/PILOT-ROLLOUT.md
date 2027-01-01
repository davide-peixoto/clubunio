# Pilotformular im bestehenden CRM-Import – 01.01.2027

## Umfang und Migrationsplan

Der bestehende Import wird in-place erweitert. Seite `1519240217937708`,
Demoformular `1172330568829986` und dessen Feldzuordnung bleiben erhalten.
Hinzu kommt ausschliesslich Pilotformular `921305237728072`.
Die bestehende Page-Berechtigung wird weiterverwendet; keine neuen Scopes.
Meta bestätigt das aktive Pilotformular mit folgenden Schlüsseln:
`wie_heisst_euer_verein?`, `e-mail-adresse`, `vollständiger_name`.
Telefon und Funktion werden hier nicht abgefragt und bleiben bei neuen Leads leer.

`config.verified.json` enthält zwei getrennte Feldzuordnungen. Das alte
Einformularformat bleibt lesbar. Endpunkte und Datensätze sind auf die beiden
freigegebenen IDs beschränkt. Jede Formularabfrage hat eigene Pagination und
Fehlerauswertung. Ein Providerfehler bei einem Formular verhindert den Abruf
des anderen nicht, sofern das gemeinsame Laufzeitlimit noch reicht.

Die Kennung des alten Formulars bleibt bytegleich. Neue Kennungen enthalten
die tatsächliche Formular-ID; auch gleiche numerische Lead-IDs verschiedener
Formulare sind getrennt. Vorhandene verschlüsselte Pending-Dateien und
Zustellbelege bleiben gültig. Keine Schlüsselrotation, Datenbankmigration,
Kontaktbereinigung oder Neuverknüpfung. Bei gleicher E-Mail wird der vorhandene
Kontakt um eine eindeutig identifizierte Notiz ergänzt; Stammdaten, Quelle,
Telefon und `Do Not Contact` werden nicht überschrieben. Pilotnotizen sind
in Deutsch und Englisch als Pilotanfragen bezeichnet.

## Freigabe und Abnahme

1. Offline-Suite auf Linux: beide Formulare, alte Pending-Dateien/Belege,
   Idempotenz, Berechtigungsgrenzen, Fehlerisolation, verschlüsselte Sicherung.
2. Frische verschlüsselte ERP-PROD-Sicherung in isolierter nativer ERP-Kopie
   wiederherstellen. Neue Pilotanfrage, Wiederholung und Wiederverwendung eines
   Demo-Kontakts prüfen; ursprüngliche Leads/Notizen und elf geschützte
   Geschäfts-/Mailtabellen unverändert nachweisen. Keine Testleads in Meta/PROD.
3. Artefakte, native Belege und Zielhashes versiegeln. ClubUnio-PROD-Gate
   `inspect`, `check`, `apply` mit frischer ClubUnio-PROD-Kopie ausführen.
4. `update_pilot.py` prüft den vorherigen Runtime-Stand, stoppt kurz den Timer,
   übernimmt die bestehende Sperre und sichert die auszutauschenden Dateien.
   Bei offenen Pending-Dateien erfolgt keine Umstellung ohne vorherige Klärung.
   Nur Bridge, Modell, Intake, Notiztexte und Konfiguration werden ersetzt.
5. Beide echten Formularendpunkte abfragen, Wiederholung ohne neue Zustellung,
   bestehende CRM-Daten und Belege prüfen. Erweiterte verschlüsselte Sicherung
   erzeugen, Inhalt gegen installierte Dateien und alte Schlüssel abgleichen.
   Den unveränderten Fünf-Minuten-Timer wieder starten.

## Rückweg

Vor einem Fehler wird die Installation nicht verändert. Bei einem Fehler
während der Umstellung restauriert das Owner-Kommando die gesicherten fünf
Code-/Konfigurationsdateien und startet den bisherigen Timer wieder.
Queue, Schlüssel, Zustellbelege und bereits geschriebene CRM-Daten werden
niemals gelöscht. Eine spätere Rücknahme benötigt einen neuen versiegelten
Gate-Plan; bereits gespeicherte Pilot-Pending-Dateien müssen weiterhin mit
dem Zweiformular-Modell bearbeitet werden können. Bei Gate-Nachprüfungsfehlern
den privaten Beleg auswerten und keine Baseline manuell umschreiben.

## Ergebnis

Aktiv seit 01.01.2027, ca. 13:38 Uhr Europe/Zurich. Gate-Release
`49fe4a313b724c1c81bf95ee0c7ea9a7`, Code-Commit `1ee8d312`.
`inspect`, `check`, `apply` bestanden; keine Schema-/Bestandsdatenänderung.
[Maschinenlesbarer Releasebeleg](pilot-release-proof.json).

15 Offline-Tests auf Linux bestanden. Native ERP-Kopie aus frischer Sicherung:
Pilotfälle DE/EN, neue Anfrage, Wiederholung und Demo-Kontakt-Wiederverwendung
bestanden; drei ursprüngliche Leads, fünf ursprüngliche Notizen und elf
Geschäfts-/Mailtabellen erhalten. Keine Testanfrage in Meta oder PROD erzeugt.

Live: Demoformular zweimal mit je zwei bereits verarbeiteten Anfragen gelesen,
Pilotformular zweimal erfolgreich mit null Anfragen gelesen. Keine neue
CRM-Zustellung oder Dublette. Drei vorhandene CRM-Kontakte und Notizinhalte
unverändert, zwei Zustellbelege unverändert. Telefon, Status, Quelle und
Stammdaten erhalten. Privater Zugang und Queue-Schlüssel unverändert.
Neue Laufzeit bytegenau gegen die versiegelten Artefakte geprüft.
Erweitertes verschlüsseltes Archiv erzeugt und dessen Laufzeit/Schlüssel
gegen die installierten Dateien geprüft. Timer aktiv und aktiviert,
Gesundheitscheck ohne Fehler oder offene Zustellungen.

Die erste Live-Probe hat den gestoppten Timer im vorhandenen
`ExecStartPost`-Gesundheitscheck erkannt; die automatische Code-Rücknahme
funktionierte. Die korrigierte Reihenfolge startet den Timer vor der
Service-Abnahme. Der anschliessende neue Gate-Lauf ist vollständig bestanden.
