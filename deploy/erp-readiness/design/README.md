# ERPNext Stage · Sprach- und Designprüfung, 25.12.2026

## Sprachkatalog

`de.json` enthält 151 Paare. Der Schlüssel ist der englische Frappe-Quelltext. Ein Doppelpunkt trennt bei Bedarf den Kontext. Beispiel ist `Minutes:Quality Meeting` für das Sitzungsprotokoll. Der englische Originaltext bleibt der Fallback. Bereits vorhandene Einträge und Freitexte werden nicht automatisch ersetzt. Die ersten 31 Begriffe stammen aus dem Rollenpilot. Hinzu kamen 120 Einträge unter anderem für Projekte, Lager, Verkauf, Einkauf, Fertigung, Auswertungen und Schweizer Buchhaltung.

Im Webcontainer aus dem Verzeichnis `frappe-bench/sites` mit dem Python der Bench ausführen. Der erste Befehl ergänzt fehlende Übersetzungen, der zweite prüft nur. Die Pfade zeigen auf die separat bereitgestellten Dateien in diesem Ordner. Für den zweiten Stage-Piloten 264 statt 253 übergeben. Das Skript prüft Site und Stage-Mandant vor jeder Änderung.

```sh
../env/bin/python /tmp/catalogue.py 253 /tmp/de.json --apply
../env/bin/python /tmp/catalogue.py 253 /tmp/de.json
```

Bei fehlenden Katalogeinträgen bricht die Prüfung ab. Zum Rückbau nur die tatsächlich neu angelegten Einträge nach Abgleich mit der zuvor gesicherten Liste und dem aktuellen Übersetzungswert zurücknehmen. Keine zwischenzeitlich überarbeiteten Texte oder pauschal den Katalog löschen. Auf 253 sind die 120 Ergänzungen die Differenz zwischen `de.json` und dem Dictionary `labels` aus `deploy/erp-stage-roles/setup.py`. Bei einer Wiederherstellung den Übersetzungs- und Boot-Cache dieser Site leeren.

Ergebnis der technischen Prüfung auf den Stage-Sites 253 und 264

- 577 unterschiedliche Menü-, Workspace-, Diagramm- und Berichtsschlüssel sowie 4’052 (253) bzw. 4’055 (264) sichtbare Feldkontexte der über die Seitenleisten erreichbaren Dokumenttypen geprüft. Die bekannten Begriffe CAMT, Design, QR-IBAN (Bexio), Revision und frappectl blieben unverändert. Kein weiterer fehlender Wörterbucheintrag in diesem Prüfumfang.
- Alle 151 Einträge mit englischem Fallback geprüft. Die Prüfung nach dem Import ergab keinen fehlenden Eintrag. Die Wiederholung des ersten Imports mit 126 Schlüsseln war ohne Änderung. Für den zweiten Testverein kam der zusätzliche Begriff ClubUnio QR Reference hinzu. Vorhandene deutsche Übersetzungen und der englische Katalog blieben unverändert.
- Auf beiden Sites kamen zuletzt 16 Schlüssel für die dynamischen Menüs hinzu. Der Sprachtest wertet 310 unterschiedliche wörtliche Frappe-Übersetzungsaufrufe aus 26 Dateien für Seitenleiste, mobile Profilansicht, Benachrichtigungen, Tastatur, persönliche Einstellungen und Werkzeugleiste aus. Alle haben einen deutschen Katalogeintrag bis auf den Produktnamen Flow. `My Settings` ergibt `Meine Einstellungen`, `View Full Profile` ergibt `Vollständiges Profil anzeigen`. Ein neuer Seitenaufruf holt die aktualisierten Übersetzungen.
- Die Prüfung setzt nur im lokalen Prüfprozess die Sprache des gerade geladenen Katalogs. Frappe bestimmt Ländernamen anhand dieser Laufzeitsprache. Es wurde kein Benutzerprofil geändert und keine neue Anmeldung erzeugt.
- Die Prüfung deckt keine beliebigen Freitexte, sämtliche Laufzeitmeldungen oder von Fachbenutzern erstellte Berichte ab. Ein Katalogtreffer allein belegt weder die sprachliche Qualität noch die Verwendung jeder Beschriftung im Frontend.

## Gestaltung

`py deploy/erp-readiness/design/browser.py` lädt per SSH ausschliesslich die auf Stage 253 installierten Frappe-, Report- und ERPNext-Styles sowie deren Asset-Index. Der Test rendert die isolierte HTML-Fixture lokal mit Chrome in einem temporären Profil. Die Browserseite hat keinen Datenzugriff auf eine Instanz. Das Layout verwendet die Klassen aus den Frappe-16-Komponenten für Dock, Seitenkopf, Seitenleiste und mobiles Navigationsmenü.

- 48 von 48 Kombinationen bestanden. Getestet wurden Deutsch und Englisch, hell und dunkel sowie 320, 360, 390, 430, 640, 767, 768, 820, 1’024, 1’280, 1’440 und 1’792 CSS-Pixel.
- Geprüft wurden die Logoauswahl, der Wechsel zur mobilen Navigation, lange Modulbezeichnungen, Platz für den Seitentitel und die Hauptaktion, Mindesthöhe der mobilen Menüzeilen, Textkontrast und Erhalt des Warnstils.
- Stage 253 lieferte die CSS-Datei intern bytegleich aus. Der von Frappe gerenderte Link verweist auf `/files/clubunio-desk-v5.css`. SHA-256 des CSS mit LF-Zeilenenden ist `8a58e64e6fd3402b68d8e0310a8ab677cb82827ad1ce53e9d7e06cb53274e95d`.
- Die Fixture ist kein angemeldeter Ende-zu-Ende-Test auf einem Mobilgerät. Die aktuelle Rolle, dynamische Formulare, JavaScript-Verhalten und die reale Bildschirmtastatur sind separat zu prüfen.
