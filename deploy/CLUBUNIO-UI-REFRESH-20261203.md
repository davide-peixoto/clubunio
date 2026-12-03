# Aktualisierung nach Bearbeiten — 03.12.2026

## Befund und Korrektur

Nach separaten Service-Schreibvorgaengen konnten Detailseiten ihre vorherige
Modellinstanz weiter anzeigen. Betroffen waren insbesondere Spesen-Kopfaktionen,
Veranstaltungsaktionen und Finanzpositionen in untergeordneten Komponenten.
Alle elf Resource-Detailseiten verwenden jetzt DossierViewRecord: Nach einer
erfolgreichen Aktion wird die berechtigungs- und mandantengefilterte Resource-Abfrage
wiederholt und die bestehende Schema-Modellinstanz aktualisiert. withSum/withCount
bleiben erhalten. Formbasierte Anzeigen werden neu befuellt. Fehlgeschlagene
Validierungen behalten die Eingaben. Finanzpositionen melden Modell und ID an die
passende Elternseite; fremde IDs werden ignoriert und Leserechte erneut geprueft.
EmbeddedFinancialRecord prueft die aktuelle Zuordnung weiterhin aus der Datenbank,
ersetzt dabei aber nicht mehr die Resource-Instanz samt berechneter Summen.

## Pruefung

Quellinventar: 302 PHP-Dateien in Resources, Pages und Livewire-Komponenten;
11 Detailseiten, 61 Ressourcentabellen und weitere Aktionen/Arbeitsbereiche.
Das maschinelle Inventar ist keine individuelle Browserabnahme aller 302 Dateien.
Normale Filament-Tabellen laden nach wiederholter Bearbeitung korrekt nach.
Material-, Clubhaus- und Planungsbereiche haben eigene Aktualisierungswege.

Neue echte Livewire-Interaktionstests mit synthetischen SQLite-Datensaetzen:
11 Tests / 128 Assertions, DE/EN, wiederholte Bearbeitung, geladene Beziehungen,
Titel/Anzeige, Formdaten, Summen, Elternereignisse, eingebettete Dossiers,
veraltete Revision, Validierungsfehler und entzogene Leserechte. Ein Strukturtest
sichert die gemeinsame Basisklasse fuer alle Detailseiten ab.
Gezielte Regression: 84 Tests / 465 Assertions bestanden; 17 explizit aktivierbare
PostgreSQL-Tests uebersprungen und nicht als bestanden gezaehlt.
DE/EN-Katalogpruefung: 3078 Schluessel, keine neuen UI-Texte.
Native QA: synthetisches Mitglied, wiederholte Service-Aenderung und gemeinsamer
Aktionshook, bestehende Anzeigeinstanz und Beziehungen, elf native Seitenklassen;
29 Checks je Instanz, Transaktionsrollback, keine Provideraufrufe.

## Release und Migrationsplan

DEV: 15 Quelldateien installiert, 29 native Checks bestanden. Keine DDL,
Datenmigration, Konfigurationsaenderung oder Bearbeitung realer Mitgliederdaten.
Stage/PROD-Status und abschliessende Regressionsergebnisse werden nach Ausfuehrung
hier ergaenzt. PROD ausschliesslich ueber den verbindlichen Release-Gate.
Rueckweg: Owner-Adapter bewahrt die vorherigen Quelldateien und ACLs auf und
stellt sie bei fehlgeschlagener nativer QA automatisch wieder her.
