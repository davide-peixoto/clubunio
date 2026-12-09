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
12 Tests / 130 Assertions, DE/EN, wiederholte Bearbeitung, geladene Beziehungen,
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

DEV, Stage und PROD: je 15 Quelldateien installiert und 29 native Checks bestanden.
Alle HTTPS-Healthchecks200. Keine DDL, Datenmigration, Konfigurationsaenderung
oder Bearbeitung realer Mitgliederdaten. Native Erweiterungen (Profilfotoaktionen)
erhalten; ausschliesslich gepruefte Quellbloecke mit Vorherhash ersetzt.
PROD-Gate1aea972a4f874de49767402ea1b40125 erfolgreich aktiviert: frische Kopie,
Schema vor/nach unveraendert (184 Migrationen), SHA256
`a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`,
257 Erhaltungschecks, Merge0/0/Konflikte0, Wiederholung0Writes, keine Runtimeabweichung.

## Historischer Gesamtcheck und anschliessende Bereinigung

**Nachtrag:** Die nachfolgenden126 Testfehler sind inzwischen bereinigt. Windows-
und Linux-Gesamtlauf mit je2299 bestandenen Tests und0Fehlern abgeschlossen.
[Abnahme und CI-Nachweis](CLUBUNIO-SUITE-FIXES-20261203.md). Die folgende Liste
dokumentiert den urspruenglichen Befund.

Die komplette Suite wurde ebenfalls ausgefuehrt: 2171 bestanden,126 fehlgeschlagen,
1295 uebersprungen,142893 Assertions (887.67s). Kein Fehler im neuen
UiRefreshPolicyTest. Die Suite ist insgesamt ausdruecklich NICHT gruen.
Fehler verteilen sich auf21 Klassen: unter anderem fehlende Tabellen/Spalten in
SQLite-Fixtures (z.B. mother_email, tenant_accounts, seasons), veraltete
Aktionslisten ohne SFV-Aktion, Uebersetzungs-/Templateerwartungen, Pitch-Versandmocks,
Keycloak, Mobile-API und Metadaten. Diese Befunde sind noch nicht vollstaendig
klassifiziert oder bereinigt; es wurde kein kompletter fehlerfreier App-Test behauptet.
Die126 Fehler sind keine126 nachgewiesenen Laufzeitfehler. Folgepaket: Fixture-
und Erwartungsabweichungen einzeln reproduzieren, echte Produktfehler getrennt
beheben und danach die gesamte Suite erneut ausfuehren.
Die1295 uebersprungenen Checks gelten nicht als abgenommen.
[Maschinenlesbarer Beleg samt Fehlerklassen](evidence/ui-refresh-validation-20261203.json).

Rueckweg: Owner-Adapter bewahrt die vorherigen Quelldateien und ACLs auf und
stellt sie bei fehlgeschlagener nativer QA automatisch wieder her.
