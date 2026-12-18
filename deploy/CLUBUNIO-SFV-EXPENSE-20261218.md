# SFV-Spielnummern und Beleganalyse vom 18.12.2026

## Bereitstellung

Backend 47675c37 auf DEV, Stage und PROD. Migration
`2026_12_18_180000_sfv_printed_match_number` jeweils einmal registriert.
Die fünf PHP-Dateien für Spielplan, Suche, Mail, Azure und OpenAI haben
auf allen Instanzen identische Prüfsummen. Alle drei /up-Endpunkte
antworteten nach dem Rollout mit HTTP 200.

Das PROD-Gate `dd4f23d1761b57b8fae91e8e6f9ba278` hat inspect, check und
apply auf frischen Kopien abgeschlossen. 369 Prüfungen der bestehenden
Daten bestanden, keine Abweichung in den bisherigen Spalten. Neu sind
die nullable Spielnummer mit Positivprüfung, der Vereinsindex und der
Migrationseintrag. Die Aktivierung wurde nach dem Live-Abgleich bestätigt.
Schema SHA-256 `b59e3723491dc81f3f47c43b6ef095e40530235ebb5a7f7d0f351e290f2681e7`.
Bei Fehlern die gesicherten PHP-Vorgänger über ein geprüftes Folgepaket
zurückspielen. Die additive Spalte kann erhalten bleiben.

## Bestandsabgleich

Die Nummer stammt aus matchNumber des SFV-Spielplans 2026/27.
Aktualisiert wurde nur match_number bei passendem Verein, Saison und
match_id. Termine, Zuordnungen, Spesen und bestehende Sperren blieben erhalten.

- DEV hat 124 von 124 Sissacher Spielen ergänzt. Vier vereinsfremde
  Testdatensätze ohne SFV-Anbindung blieben unverändert.
- Stage hatte null Spielplaneinträge und keine aktive Vereinsanbindung.
  Keine Produktivdaten übertragen.
- PROD hat 298 eindeutige Nummern zu 301 Spielen. Für die April-Spiele
  4421719, 4421723 und 4421728 fehlte die ID im Saisonabruf und im
  separaten Abruf März bis Mai 2027. Nummern bleiben NULL. Bei erneutem
  Auftauchen derselben ID ergänzt die reguläre Synchronisation den Wert.
  Keine Zuordnung anhand ähnlicher Mannschaftsnamen.

## Abnahme

Auf PROD wurde der freigegebene Originalbeleg einmal über den
mandantenspezifischen KI-Dienst erneut analysiert. Die Suche im
berechtigten Spesenkontext lieferte über Spielnummer und interne ID
denselben freien Treffer. Datum, CHF-Betrag, Schiedsrichterkategorie,
Auswärtsgegner und Meisterschaft stimmten. Die Beschreibung enthielt
die Paarung. Keine Position angelegt und kein Beleg ins Repository kopiert.

Flutter ab 5bfc160 übernimmt den Treffer vor Freigabe des Formulars.
Der Gerätetest mit neuem Build und die Store-Uploads sind separat.
