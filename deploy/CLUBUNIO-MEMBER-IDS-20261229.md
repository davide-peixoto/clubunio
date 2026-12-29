# Nummern im Mitgliederdossier vom 29.12.2026

In «Bearbeiten» unter «Person» können Berechtigte die SFV-PersonID,
J&S-Nummer und AHV-Nummer ergänzen, ändern und leeren. Die Passnummer bleibt
wie bisher bearbeitbar. Es gelten das Bearbeitungsrecht für Mitglieder und
die bisherigen Leserechte der jeweiligen Nummer. Support-Sitzungen erhalten
keinen Zugriff auf diese Felder. Die Änderung gilt auch für das gemeinsame
Formular aus Mitgliederliste und Kampagnen.

Die Verbandsnummern behalten führende Nullen. Neue Werte werden je Verein
auf Duplikate geprüft. Bei der AHV werden Format und Prüfziffer geprüft.
Die AHV bleibt verschlüsselt. Das Änderungsprotokoll nennt für die drei
Nummern nur die geänderten Felder. Eine unveränderte AHV wird nicht neu
verschlüsselt. Ein veraltetes Formular kann Änderungen nicht überschreiben.

## Auslieferung und Abnahme

Quellcommit `1418d65d99b3fa1d6b1ebd28c10107d69be3c3ff` auf main. Acht PHP-Dateien pro Instanz,
keine DDL, Datenmigration oder Konfigurationsänderung. Die native
Schemaqualifizierung bleibt erhalten. DEV behält die ERPNext-Erweiterungen,
Stage und PROD die Fotoaktionen. Die Manifeste von Stage und PROD sind identisch.

- Isolierter Pre-Push-Lauf für den Code mit 3’110 bestandenen Tests,
  165’578 Assertions und 1’297 vorgesehenen Opt-outs. 3’095 Sprachschlüssel
  auf Deutsch und Englisch geprüft. 14 Tests für den Release-Wrapper bestanden.
- Je Instanz 31 native Prüfungen als App-Benutzer mit PostgreSQL, darunter
  Formularfelder DE/EN, Speichern und erneutes Lesen, führende Nullen,
  Verschlüsselung, Duplikate, ungültige Eingaben, konkurrierende Änderungen,
  Protokollschutz, Zugriffsgrenzen und Leeren. Synthetische Testdaten in
  einer Transaktion zurückgerollt und Entfernung geprüft. Keine Provideraufrufe.
- Der erste DEV-Versuch wurde wegen einer falsch qualifizierten Feldklasse
  im Prüfskript automatisch zurückgerollt. Alle acht Ausgangszustände
  wurden bestätigt. Nach der Korrektur des Prüfskripts wurde das Paket neu
  versiegelt. Der Anwendungscode blieb unverändert.
- Auf DEV, Stage und PROD stimmen die acht Zielhashes mit dem jeweiligen
  Paket überein. HTTPS /up lieferte 200 und /login die erwartete Umleitung 302.

## PROD-Gate und Rückweg

Release `dd96f4dc6e8d40ebbad452c207792727` über Gate v2 mit drei frisch
wiederhergestellten Kopien von ClubUnio PROD. Je 377 Tabellen ohne Änderungen,
keine Abweichungen bei 16 geschützten Laufzeitdateien. Das Gate bestätigte
die Aktivierung und schrieb die neue Baseline nach dem Soll-Ist-Vergleich.

- `inspect-bcd8d600a69043ea82f1d738f60e5122`
- `check-36e6e49ce9a44dd5b78222ce1514040d`
- `apply-63703933d82e46e49545ae4ec4f4ad09`
- Schema `0a3f050c0c016c3a7078998f2489d3558c4869836abdc8b7b5201ee387b8e8ed`
- Plan SHA-256 `d4aca964748895c1f8bb39515137f4ea2bec133453ac000df2eadcb2353f04b5`

Private Pakete liegen unter
`/root/clubunio-releases/member-ids-<dev|stage|prod>-dd96f4dc6e8d40ebbad452c207792727/`.
Für eine Rücknahme zuerst die aktuellen Hashes mit manifest.json abgleichen.
Die sieben Vorversionen aus before/ in umgekehrter Installationsreihenfolge
mit Dateirechten wiederherstellen, die neu hinzugefügte MemberIdentifiers.php
nur bei passendem Hash entfernen und den PHP-Cache aktualisieren. PROD
ausschliesslich über ein neu geprüftes Release. Keine Daten zurücksetzen.
