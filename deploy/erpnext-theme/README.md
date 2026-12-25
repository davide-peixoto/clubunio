# ERPNext Desk auf Stage · 25.12.2026

Nur Pilot 253, sv-sissach-erp-pilot-stage.clubunio.com. Erste Designprobe.
Keine Schema-, Rollen-, SSO- oder Buchhaltungsänderung. Keine Freigabe für PROD.

## Installation und Migration

Im Webcontainer der Pilot-Site sv-sissach-erp-pilot.stage.clubunio.com
unter public/files der Site desk.css als clubunio-desk-v1.css und
public/brand/blue-v1/clubunio-symbol.svg als clubunio-symbol-v1.svg
ablegen. Frappe 16 bindet über die Site-Option app_include_css die Liste
["/files/clubunio-desk-v1.css"] ein. Zuvor war diese Option nicht gesetzt.
Anschliessend Site-Cache leeren. Bei Folgeversionen neue Dateinamen verwenden.
Beim Neuaufbau Dateien und Site-Option gemeinsam wiederherstellen.
Rückbau durch Entfernen dieses Listeneintrags, Leeren des Site-Caches
und anschliessendes Entfernen der beiden Pilotdateien.

## Prüfung

Frappe erzeugte den erwarteten Link. Beide Dateien intern per HTTP mit
identischen SHA-256-Werten geprüft. Das Gateway verweigert anonyme Abrufe
mit 403. Lokaler Chrome-Test mit vereinfachtem Markup für beide Farbmodi
und SVG bestanden. Keine neuen Texte. Ausstehend sind die visuelle Abnahme
im angemeldeten Desk auf Desktop und Mobilgerät in DE/EN sowie die Prüfung
der Sidebar bei wechselndem Arbeitsbereich. Login, PDF und Mail unverändert.
