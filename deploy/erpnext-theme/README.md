# ERPNext Desk auf Stage · 25.12.2026

Nur Pilot 253, sv-sissach-erp-pilot-stage.clubunio.com. Erste Designprobe.
Keine Schema-, Rollen-, SSO- oder Buchhaltungsänderung. Keine Freigabe für PROD.

## Installation und Migration

Im Webcontainer der Pilot-Site sv-sissach-erp-pilot.stage.clubunio.com
unter public/files der Site desk.css als clubunio-desk-v4.css und
public/brand/blue-v1/clubunio-symbol.svg als clubunio-symbol-v1.svg
ablegen. Zusätzlich aus public/brand/blue-v1 die Dateien
clubunio-logo-horizontal.svg und clubunio-logo-horizontal-white.svg
als clubunio-horizontal-v3.svg und clubunio-white-v3.svg bereitstellen.
Frappe 16 bindet über die Site-Option app_include_css die Liste
["/files/clubunio-desk-v4.css"] ein. Zuvor war diese Option nicht gesetzt.
Anschliessend Site-Cache leeren. Bei Folgeversionen neue Dateinamen verwenden.
Beim Neuaufbau Dateien und Site-Option gemeinsam wiederherstellen.
Rückbau durch Entfernen dieses Listeneintrags, Leeren des Site-Caches
und anschliessendes Entfernen der vier Pilotdateien.

## Prüfung

Frappe erzeugte den erwarteten Link. Alle vier Dateien intern per HTTP mit
identischen SHA-256-Werten geprüft. Das Gateway verweigert anonyme Abrufe
mit 403. Lokaler Chrome-Test mit vereinfachtem Markup für beide Farbmodi
und SVG bestanden. Keine neuen Texte. Im angemeldeten deutschen Edge-Desktop war die erste Fassung aktiv,
aber das App-Logo sitzt im Dock und das Symbol der Seitenleiste ist dort
ausgeblendet. Ab v3 zeigt das angeheftete Dock das U neben dem Schriftzug.
Die App-Auswahl hat ab v4 ein eigenes Logo in der Kopfzeile.
Nach einem Versionswechsel den lokalen Konfigurationscache der Webworker
ablaufen lassen und die effektive Hintergrundgrafik in Edge prüfen.
Mobilansicht, Englisch und dunkles Design im angemeldeten Desk bleiben offen.
