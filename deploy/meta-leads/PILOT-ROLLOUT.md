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

Vorbereitung: 15 Offline-Tests bestanden; reale Formularmetadaten geprüft.
Native Abnahme und Live-Auslieferung werden im Releasebeleg ergänzt.
