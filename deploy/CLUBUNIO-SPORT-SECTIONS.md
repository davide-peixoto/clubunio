# Sportanlage und Chatübersetzung – 30.11.2026

## Bedienung

Ein gemeinsamer App-Menüpunkt **Sportanlage** (bestehender technischer Schlüssel
`Platzverfugbarkeit`) führt zu zwei deutlich beschrifteten Bereichen:

- **Anlagenstatus**: aktuelle Verfügbarkeit/Sperrungen.
- **Platzreservationen**: Kalender und Reservationsliste mit den bestehenden
  Anfragen, genehmigten/abgelehnten/stornierten Einträgen gemäss Leseberechtigung.

Der Pendenzen-Einstieg öffnet weiterhin direkt die ausstehenden Anfragen.
Die beiden Bereiche werden bei fehlender Freigabe nicht angeboten. Sind beide
gesperrt, entfällt auch der gemeinsame Menüpunkt. Keine zusätzlichen Abfragen
der ausgeblendeten Bereiche. Die Reservationsansicht bleibt auch bei einem
Fehler in der Statusansicht unabhängig verwendbar und umgekehrt.

Backend **App → App-Modulfreigaben** enthält jetzt die übergeordnete Freigabe
Sportanlage sowie **Sportanlage – Anlagenstatus**, **Sportanlage –
Platzreservationen** und **Chatübersetzung**. Aus/Testbetrieb/Ein, Rollen,
Profile, Testkonten, Begründung, Audit und Versionsprüfung gelten gleich.
Sportanlage und bisherige App-Profile bleiben die zusätzliche gemeinsame Grenze.
Die Teilfreigaben ändern keine Fachberechtigungen und erzeugen keine zusätzlichen
Hauptmenüpunkte.

Die Chatübersetzung kann separat vom Chat abgeschaltet werden. API-Einstellungen
liefern `translation_available`; bei Aus wird die wirksame persönliche Einstellung
als deaktiviert zurückgegeben, ihre gespeicherte Sprache und Zustimmung bleiben
erhalten. Die App blendet die normale Übersetzungsaktion aus und deaktiviert die
Sprachsteuerung. Direkte Übersetzungsaufrufe und Änderungen der Übersetzungs-
einstellungen werden serverseitig gesperrt, bevor ein KI-Anbieter aufgerufen wird.
App-Sprache und andere Chatfunktionen sind davon unabhängig.

## Migration und Auslieferung

`2026_11_30_011000_mobile_section_releases` ergänzt die vier Freigabezeilen pro
Verein mit **Ein**, ohne vorhandene Einträge zu überschreiben. Dies erhält die
bisherige Verfügbarkeit; der PROD-Chatpilot Admin/Backoffice bleibt unverändert.
Neue Einschränkungen kann der Administrator anschliessend gezielt setzen.
Keine Schemaänderung oder neue fachliche Berechtigung.

DEV, Stage und PROD wurden mit einem überprüften Paket von acht Quell-Deltas
und genau dieser Migration aktualisiert. Native Instanzvarianten wurden mit
Patch-Fuzz null erhalten. Keine fremden parallelen Entwicklungsänderungen
ausgerollt. Der Helfer `deploy/deploy-sport-sections.py` erstellt vor den DB-
Ergänzungen einen verschlüsselten Dump mit Entschlüsselungs-/pg_restore-Prüfung;
er sichert und prüft Quellhashes, erhält Besitzer/ACL und lädt FPM/aktive
Pushworker neu. Nachweise, Ausgangsdateien und SQL liegen root-privat unter
`/root/clubunio-releases/sport-sections-20261130/{dev,stage,prod}/{db,source}`.

Rückweg: betroffene Freigabe auf Aus; vorhandene Fach-/Chatfreigaben beibehalten.
Ein vollständiger Quell-Rückweg würde die neuen Teilsperren aufheben und erfordert
vorher eine passende Wartungssperre. Kein Tabellen-/Historien-Drop.

## Abnahme

- Vier gezielte Backendtests, 26 Assertions: unabhängige Teilsperren, direkte
  Mobile-/Teamkalenderaufrufe, Erhalt bestehender Policies bei Migration,
  Übersetzungssperre ohne Chatentzug, unveränderte persönliche Sprache sowie
  Rollen-/Audit-/Versionsprüfung erfolgreich.
- 29 Fluttertests für Sportanlage, Kalender, Reservationsliste, Chatsprachwahl
  und zentrale Übersetzungssperre erfolgreich. Wegen paralleler, unvollständiger
  App-Arbeiten in einem isolierten Checkout des freigegebenen Standes mit genau
  diesem Paket geprüft. Parallele Dateien unverändert erhalten.
- Scoped Dart-Analyse ohne Befund. App: 2253 Texte in fünf lokalen Katalogen,
  Backend: DE/EN-Katalogprüfung erfolgreich. Keine Übersetzungs-API für UI-Texte.
- Native Register-/Policy-/DE/EN-Prüfung auf allen Instanzen erfolgreich;
  HTTPS-Gesundheit 200. Keine echte Übersetzung, Reservation oder Push erzeugt.

Neuer Core-/Vereins-App-Build nötig für neue Beschriftung und Gliederung.
Bestehende Builds erhalten die neuen Serversperren bereits; physische Geräte-
und Browser-Sichtprüfung sowie Store-Upload sind nicht Teil dieses Pakets.
