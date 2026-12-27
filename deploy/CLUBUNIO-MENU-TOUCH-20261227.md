# Mobiles Backendmenü vom 27.12.2026

DEV, Stage und PROD haben denselben Stand aus `92f3e4b79e02e937bd55e63cdd54e8ad4ae7ae02`.
Das geöffnete Menü hält vertikale Wischgesten in der Liste. Nach dem Schliessen
scrollt die Seite wieder. Auf dem Handy bleibt der aktive Eintrag
direkt im Menü hervorgehoben. Der animierte Kreis und seine Positionsmessung bleiben auf
den Desktop beschränkt. In der Kopfzeile kann die Suche auf schmalen Geräten
Platz für die Bedienelemente freigeben.

## Umfang und Prüfung

Elf Dateien je Instanz. Drei CSS-Dateien, vier Blade-Vorlagen, das
Navigationsmodul, sein Fallback, das Manifest und die Build-Metadaten.
Die zehn vorhandenen Dateien waren
auf allen Instanzen bytegleich mit den Git-Vorgängern. Das neue Modul kam
zusätzlich hinzu. Die bisherige Moduldatei bleibt für offene Sitzungen verfügbar.

- Je 30 Tests in Chrome und Edge zu Navigation, Touch und Kopfzeile bestanden.
  Der isolierte Kopfzeilentest lädt jetzt das Stylesheet der Sprachwahl.
- Je Instanz vier Blade-Templates kompiliert, DE/EN-Sprachwahl gerendert,
  Modul und zwei Abhängigkeiten geprüft. Fünf öffentliche Dateien per HTTPS
  mit dem Quellcommit verglichen. Login leitet wie zuvor mit HTTP 302 weiter.
- Mit den ausgelieferten Assets jeder Instanz je drei Chromium-Tests im
  isolierten Menüaufbau bestanden. Simulierte Touch-Eingaben bei 320, 390 und
  844 Pixeln prüfen Scrollgrenzen, Links, Untermenü und Schliessen.
  Kein Test an einem physischen Smartphone oder mit angemeldeten Mitgliedern.

## Freigabe und Rückweg

PROD-Release `5fa686232e6d41c9a7ca38b744c16b5d`. Gate v2 mit je neuer Wiederherstellung.
Je 377 Tabellen geprüft, keine geänderten Tabellen, keine DDL, keine
Datenmigration und keine Abweichung bei 16 geschützten Laufzeitdateien.

- `inspect-f1170e73ce1a443ead79902c3e6f5499`
- `check-858ef8edb3154fadb0697fc9ffbc89f6`
- `apply-3ef28e8891d8424cb551550d173d67b1`
- Schema `94d2f77e9cc751cf0ea9644bb0e052565c8fb747534d15629f2f828a98f796f8`
- Versiegelter Plan `fe0d33dc069ddca16177e21d84cfe6c05c1458a946adbc8845012ba92bd0482c`

Private Pakete unter `/root/clubunio-releases/menu-<dev|stage|prod>-5fa686232e6d41c9a7ca38b744c16b5d/`.
Für die Rücknahme zuerst die aktuellen Zielhashes im Manifest prüfen.
Die zehn Vorgänger aus `before/` anhand des Manifests samt Dateirechten
zurückspielen und die vier Views neu kompilieren. Das neue Modul erst nach
Rückkehr zum alten Manifest und Ablauf der Caches entfernen. PROD nur über
einen neuen versiegelten und geprüften Plan zurücksetzen. Kein Datenrestore.
