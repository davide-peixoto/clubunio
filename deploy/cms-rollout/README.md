# CMS-Freigabe am 25.12.2026

Das technische Paket aus c7152eb63e6de3fbd790a6d70356f9d66859f7f7 ist auf app.clubunio.com aktiviert. Die neuen Pakete der Version 0.1.0 sind direkte Downloads. Kein Eintrag in externen Marktplätzen und keine automatische Installation auf fremden Websites. Die TYPO3-Erweiterung trägt noch die Paketkennzeichnung Beta. Freigabe ausschliesslich für die technische Auslieferung. Keine Vereinsdaten, keine Publikationen, kein Anbieterwechsel und keine Datenmigration.

## Installation und Migrationsplan

Die geprüften CMS-Quellen stammen aus dem separaten Website-Branch. Für eine PROD-Ausgabe integrations/website-embeds/build.py mit Ausgabeordner und --production verwenden. Die Standardausgabe bleibt DEV. Die Freigabe verwendet die Windows-Artefakte des isolierten Prüflaufs. Prüfsummen unter https://app.clubunio.com/downloads/clubunio/SHA256SUMS.

- WordPress über clubunio-embed-wordpress.zip
- Joomla über mod_clubunio_embed.zip
- TYPO3 über clubunio_embed.zip

Der versiegelte Satz enthält die beiden PHP-Klassen, die einzelne Route, zwei Ansichten, die beiden Sprachdateien und die Konfiguration mit einem auf production begrenzten Aktivierungsstandard. Hinzu kommen die drei ZIPs, Prüfsummen, Dateizuordnung und install.py. Jeder Pfad wurde mit doppeltem Unterstrich statt / in das private Releaseverzeichnis verpackt. config/clubunio-website-embeds.php verwendet in diesem Artefakt env('APP_ENV') === 'production' als zweiten Parameter des Enabled-Schalters. Keine .env-Änderung. Der bestehende Cache wurde nur um diesen Schlüssel mit leeren Publikationen ergänzt.

Der erste Installationsversuch wurde wegen wechselnder Laravel-Zufallsnamen gestoppt. API-Datei und beide Caches waren danach bytegleich zum Ausgangsstand. Der korrigierte Vergleich normalisiert nur den 16-stelligen automatisch erzeugten Namenssuffix. Die 774 bestehenden Routen bleiben erhalten, die neue Route clubunio.website.embed ist Nummer 775. Erneutes Inspect, Check und Apply mit je 370 Prüfungen, keinen Tabellenänderungen und keinen Runtime-Abweichungen. Freigabe caf3c2f30d1344539664eadcc7fa68e5 um 22:46 UTC, Planhash 22f8013f8056993cf728ab975820a6211904a5cadf002b211a452bb827e2bcd3.

Alle Downloads ergaben HTTP 200 und waren bytegleich mit den Kandidaten. Unbekannte IDs ergaben auf Deutsch und Englisch HTTP 404. Keine aktiven Publikations-IDs. Für Inhalte müssen Verein, Feed, erlaubte Ursprünge und gegebenenfalls explizite Datensätze separat genehmigt werden. Vor jeder Veröffentlichung die Darstellung am erlaubten Ursprung prüfen.

Rücknahme ausschliesslich über einen neuen geprüften Release. Erst die aktuelle Fassung gegen receipt.json prüfen. Bei unverändertem Stand die gesicherten Fassungen der beiden Caches und der API-Datei mit ursprünglicher Eigentümerschaft und ACL atomar wiederherstellen. Nur exakt unveränderte neue Dateien zurücknehmen. Spätere Änderungen vorher abgleichen. Keine Datenbankrücksetzung.
