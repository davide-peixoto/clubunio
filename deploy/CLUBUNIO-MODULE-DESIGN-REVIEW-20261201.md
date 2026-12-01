# Designprüfung der neuen Vereinsmodule

Stand: 01.12.2026, DEV. Bezug: zentrales Vereinsdesign/React-Parameter und
bestehende ClubUnio-Komponenten. Keine neue Designvariante eingeführt.

## Ergebnis

Die geprüften Vereinsmodule verwenden die gemeinsame Seitenleiste, Schriften,
Karten, abgerundeten Felder, Formulardialoge und Vereinsfarben. SV Sissach zeigt
die roten Vereinsakzente; SFV-Seite bestätigt im Browser `--cu-brand-text:
#cf1032` und die gemeinsame transparente Kartenfläche. Clubhaus bindet seine
Farben an dieselben Variablen. Die Layoutkorrektur fügt keine feste Farbe hinzu.

| Bereich | Prüfung |
| --- | --- |
| Mein Verein | Desktop: Tagescockpit, Konfliktliste, Freigabekarten und Schnellaktionen passen zum gemeinsamen Design. |
| Teamaufgaben | Desktop und 390 × 844: Boardspalten, mobile Einspaltigkeit und Hauptaktion konsistent; leeres Board. |
| Benachrichtigungen | Mobile Ansicht und Leerzustand mit gemeinsamem Kopf und Schnellaktionen. |
| Geführte Erfassung | Mobile Mitglieds-/Spesenmaske, native Wizard-Felder, Belegbereich und Vereinsakzente. Kein Datensatz gespeichert. |
| Freigabezentrale | Mobile Warteschlange mit lesbaren Einträgen und Aktionen; keine Freigabe ausgelöst. |
| Planungskonflikte | Mobile Abweichung gefunden und korrigiert; vorher zwei schmale Textkarten pro Zeile, jetzt eine. |
| SFV-Wettkämpfe | Desktop-DOM und berechnete Vereinsfarben geprüft; Zeitraum, Tabelle und Aktionen vorhanden, kein horizontaler Seitenüberlauf. Kein Abgleich ausgelöst. |
| Objektsuche | Desktop-DOM, Suchfeld/Hauptaktion und Leerzustand geprüft. |
| Clubhaus | Übersicht auf dem Handy, DE/EN, Hell/Dunkel und Öffnungszeiten geprüft. |
| Clubhaus-Anfragen | Desktop-Liste und seitlicher Ressourcendialog mit nativen Feldern/Schaltern visuell geprüft, ohne Speichern. |

## Korrektur und Nachweis

`public/css/clubunio-workflows.css`: Unter 768 Pixeln nutzt nur das Raster mit
direkten Konfliktkarten eine Spalte. Kompakte Freigabe-/Modulkacheln und die
Desktop-Aufteilung bleiben erhalten. Der Cacheparameter in
`resources/views/clubunio/workspace/tools.blade.php` steigt von 2 auf 3.

Nach Auslieferung bestätigt der angemeldete Browser bei 390 Pixeln zwei
aufeinanderfolgende Karten mit jeweils 358 Pixeln Breite und x=16; die
Rasterspalte beträgt 358 Pixel, kein horizontaler Dokumentüberlauf.
Vorher-/Nachher-Screenshots lokal im Arbeitsartefaktordner
`module-design-20261201` vorhanden und visuell kontrolliert.

Lokale Blade-Kompilierung und Übersetzungsprüfung erfolgreich: 3076 JSON-
Schlüssel DE/EN, keine offenen dokumentierten Literaltexte. Auf DEV beide
Runtime-Dateien per SHA-256 geprüft, Blade-Cache erneuert, FPM graceful neu
geladen und `/up` erfolgreich. `.env`, Konfigurationscache und Composer-Lock
vorher/nachher bytegleich. Keine Migration, Rechteänderung oder Fachdatenänderung.

## Prüfgrenzen

Keine vollständige erneute Fachabnahme oder echte Handy-/Kameraprüfung.
DE/EN und Dark Mode wurden am Clubhaus exemplarisch betrachtet; nicht jeder
Dialog jedes Moduls wurde in allen Kombinationen durchlaufen. Der zentrale
React-Parameter und fremde Mandanteneinstellungen wurden nicht verändert.
Die Navigation zur Materialverwaltung und eine breitere Owner-Sichtprüfung
sind wegen zeitweiser Chrome-Verbindungsprobleme nicht abgeschlossen; dafür
wird keine Sichtabnahme behauptet. Die normale Viewportgröße ist wiederhergestellt.

## Auslieferung und Rückweg

Gezieltes Zwei-Dateien-Delta auf DEV unter
`/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1`.
Native Ausgangshashes gegen die normalisierten Repositoryquellen geprüft.
Sicherung und Konfigurationspins auf dem Pi unter `/root/module-design-20261201`;
Folgehashes in `deploy/module-design.manifest`. Andere parallele Änderungen
nicht mit ausgeliefert. Stage und PROD unverändert.

Rückweg: ausschließlich die beiden gesicherten Dateien auf denselben nativen
Release zurückkopieren, Viewcache erneuern und PHP-FPM laden. Keine
Datenrücksetzung nötig.
