# Produktübersicht im ClubUnio-Betreiberportal

**Ergänzung vom 01.01.2027** · Für Pendenzen auf PROD gilt neu der
[Ablauf mit ERPNext Projects](owner-projects/ROLLOUT.md). Das verknüpfte
Board erlaubt Änderungen. Die nachfolgende Beschreibung dokumentiert
den ursprünglichen Lesestand.

Stand 01.01.2027 · Code `d8740aad` · [Produktübersicht öffnen](https://app.clubunio.com/platform/product)

## Auf dem Handy

Mit dem Plattformkonto anmelden. Falls die Anmeldung zur Vereinsliste führt,
das Menü oben links öffnen und **Produktübersicht** auswählen. Bei aktiver
Sitzung funktioniert der Direktlink. Die vier Bereiche sind schreibgeschützt.

- **Pendenzen** zeigt zuerst offene Einträge nach Priorität. Zum Öffnen auf
  den Titel tippen. Die Detailansicht enthält Zuständigkeit, aktuellen Stand,
  nächsten Schritt, Modulverweise und Links zu den Quellgesprächen. Die
  Chatlinks setzen eine App voraus, die `codex://` öffnet, sowie die
  entsprechende Gesprächsberechtigung. Auf Geräten ohne diese App bleiben
  der Gesprächstitel und die Pendenz-ID sichtbar.
- **Module** zeigt für jedes Modul seine Funktionen mit Entwicklungsstand
  und Geltungsbereich. Über die Modulkarte lassen sich die zugehörigen
  Pendenzen einschliesslich erledigter Punkte öffnen. Die Angaben stammen
  aus Produktroadmap und Funktionskatalog. Der Katalogstand hat ein eigenes
  Datum. Die Anzeige ist keine Live-Prüfung von Releases.
- **Roadmap** bündelt die Schwerpunkte, vier Etappen mit Abnahmekriterien
  und Wiedervorlagen. Die Verweise öffnen die passenden Module und Aufgaben.
- **Lizenzen** liest bei jedem Aufruf Paket, Mitgliederzahl, Paketgrenze,
  ERP-Freischaltung und verfügbare Vertragsdaten je Verein. Die Übersicht
  ordnet die vereinbarten Kennungen `members` und `teams` den Modulen 2 und 10
  zu. Weitere Kürzel bleiben sichtbar und werden keinem Modul zugerechnet.
  Ein vereinbartes Modul belegt für sich allein keine technische Freischaltung.

Nur aktive Plattformadministratoren mit zugelassener Sitzung haben Zugriff.
Die bestehende Plattformanmeldung und die Vereinsrechte bleiben unverändert.
Bedienelemente sind auf Deutsch und Englisch verfügbar. Die redaktionellen
Inhalte der Planung erscheinen in der Originalsprache.

## Pflege und Schutz

Der bestehende Chatabgleich läuft um 07.00 und 18.00 Uhr in der Schweiz.
Nach erfolgreicher Prüfung der Planung führt er vom lokalen Projektordner
`py -3 tools/publish-product-plan.py` aus. Die stündliche Sicherheitsüberwachung
ist unabhängig davon. Ein älterer Chatabgleich wird nach 24 Stunden markiert.

Der Abgleich nutzt die lokale Pendenzenliste und den Zeitpunkt der letzten
Prüfung sowie [Produktroadmap](CLUBUNIO-PRODUKTROADMAP.md) und
[Funktionskatalog](CLUBUNIO-FUNKTIONSKATALOG.md). Der Transport prüft den
SSH-Hostschlüssel und vergleicht den SHA-256 des gespeicherten Inhalts.
Der CLI-Import läuft unter dem Benutzer der Anwendung. Er prüft die Tabellen,
IDs, Chatverweise und den Zeitstempel, sperrt parallele Schreibvorgänge und
ersetzt die private Datei `storage/clubunio-product/plan.json` atomar.
Fehlt eine bisherige Pendenz oder ein Modul, wird der Import abgelehnt.
Abgeschlossene Einträge bleiben daher mit Status Erledigt erhalten.
Zugangsdaten, Planungsdateien und Gesprächsinhalte gehören nicht ins Git.

## Migration, Abnahme und Rückweg

Die Auslieferung ergänzt die geschützte GET-Route und den Menüpunkt.
Sie benötigt keine Datenbankmigration, neue Rolle, App-Version oder
Vertragsänderung. DEV und Stage enthalten Testpendenzen. Nur PROD erhält
die echte Liste. Die Installation vergleicht alle bestehenden Routen mit dem
vorigen Stand. Bei automatisch erzeugten Namen wird nur das zufällige
Laravel-Suffix normalisiert. Vor der Freigabe wurden die vorhandenen
instanzspezifischen Anpassungen in Layout und Routen beibehalten.

- Offline-Prüfung mit 3067 bestandenen und 1297 übersprungenen Tests. Sprachprüfung mit 3093 Schlüsseln in beiden
  Katalogen. Browserprüfung bei 320, 375, 390 und 1410 Pixeln.
  GitHub bestätigte [Regression](https://github.com/davide-peixoto/clubunio/actions/runs/53152620373),
  [Betreiberportal](https://github.com/davide-peixoto/clubunio/actions/runs/53152620292) und
  [KI-Plattform](https://github.com/davide-peixoto/clubunio/actions/runs/53152620352).
- Native schreibgeschützte Prüfung aller vier Ansichten in beiden Sprachen
  auf DEV, Stage und PROD. DEV und Stage lehnten fehlerhaftes JSON,
  veraltete Daten, eine fehlende Pendenz und einen manipulierten Chatlink
  ab. Der gespeicherte Stand blieb jeweils bytegleich.
- PROD-Gate `1afdcd1714d5435da8227eeb46a4d09e` mit 377 nativen Prüfungen je
  Kopie, identischem Schema und unveränderten Bestandstabellen.
  Plan SHA-256 `7d419829a6f8e563fa209aa9c318401190fa2f7248d8713366687caf7a0bc875`.
  Aktivierung `apply-51384d75b20344af8a63c0b7bd9321be`.
- HTTPS ohne Anmeldung führt zum Plattformlogin. Der direkte Abruf der
  privaten Datei ergibt auf PROD 404, auf DEV und Stage 403. Der CLI-Import
  ist auf allen drei Instanzen über HTTPS unerreichbar (404).
- Rückweg über einen erneut versiegelten und geprüften Plan. Zuerst die
  Übertragung aussetzen. Layout, Routendatei und Routencache aus
  `/root/clubunio-releases/product-prod-d8740aad8-r3/before/` anhand des
  Manifests wiederherstellen. Nur die hinzugefügten Dateien nach Hashabgleich
  entfernen. Den privaten Datenstand geschützt aufbewahren. Vor einem
  späteren Rückweg zwischenzeitliche Änderungen gesondert berücksichtigen.
