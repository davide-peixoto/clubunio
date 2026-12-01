# Angemeldete DEV-Browserabnahme: Teilstand und Materialkorrektur (01.12.2026)

**Keine vollstaendige Browserfreigabe.** Angemeldetes Dashboard und Material-
Erfassung auf der DEV-Vereinsdomain geprueft, konkreten Materialdialogfehler
behoben und auf DEV ausgerollt. Clubhaus-/Beitrags-/Owner-Endabnahme noch offen:
wiederholte Chrome-Navigations-/Steuerungszeitueberschreitungen verhindern den
weiteren interaktiven Durchlauf. Stage und PROD unveraendert.

## Beobachteter Browserumfang

Benutzer bestaetigte DEV-Anmeldung und abgeschlossene MFA. Browser zeigt das
persoenliche Dashboard von SV Sissach auf `dev-clubunio.svsissach.ch`, danach
Mannschaftsmaterial mit leerer Liste. Erfassungsdialog mit 423 Team-/Saison-
Optionen, Kategorie/Zustand, Artikelmerkmalen, Menge, Verantwortung und Notiz
geoeffnet. Leeres Speichern durch die Pflichtauswahl abgefangen; abgebrochen,
kein Fachdatenrecord gespeichert. Auswahlwertdialog geoeffnet und visuell
kontrolliert.

Dabei bestaetigt: Zweiter Abbrechen-Button ausserhalb des Dialogs, bei y=16
am oberen Fensterrand. Das verschachtelte Livewire-Formular befand sich im
zusaetzlichen Filament-Action-Formular. Die HTML-Formverschachtelung zerstoert
beim Browserparsen den Modalbaum; der erzeugte Footer landet ausserhalb.
Der innere als Abbrechen beschriftete Button setzte lediglich Felder zurueck.
Der automatische Listen-Leertext zeigte zudem grammatisch falsches Deutsch.

## Gezielte Vier-Dateien-Korrektur

- `TeamMaterialResource`: Nur fuer den eingebetteten Auswahlwertdialog
  `formWrapper(false)` setzen; sein Livewire-Formular bleibt fuer Pflichtfelder
  und Speichern verantwortlich. Filament-Abbrechen schliesst weiterhin den Dialog.
- Lookup-View: Inneres Zuruecksetzen entsprechend benennen und Pfeil-Icon verwenden.
- DE/EN-Kataloge: Zuruecksetzen und expliziter Listen-Leerzustand mit Beschreibung.

Keine Mutation, Berechtigung, Formularvalidierung oder sonstigen Materialpfade
geaendert. Insbesondere keine noch im parallelen Arbeitsbaum befindliche
Bestands-/Inventarverwaltung ausgerollt oder mit diesem Paket mitcommittet.
Die erneute visuelle Browserkontrolle der Korrektur ist wegen der unten
beschriebenen Steuerungsstoerung noch offen; sie wird nicht als bestanden ausgegeben.

Drei gezielte Materialtests mit 64 Assertions erfolgreich: Filament-Aktionen/
Lookup-Livewire, Zugriffsgleichheit und begrenzte Teamabfragen. Nativer Render
nach Auslieferung: 423 Teams in fuenf Abfragen; DE2.374s, EN2.184s, Fixtures
zurueckgerollt. Katalogpruefung mit `php tools/check-translations.php` auf dem
isolierten versionierten Stand a04c5b5a plus den vier eigenen UI-Dateien:
3076 DE/EN-Schluessel erfolgreich, kein Literalrueckstand.

Grenze der breiteren lokalen Checks: Der gesamte parallele Arbeitsbaum enthaelt
unfertige Inventardialoge mit noch unvollstaendig klassifizierten UI-Texten.
Ein zusaetzlicher Material-Servicetest scheitert im parallel bearbeiteten
Receipt-/Mitgliederzugriffspfad an PostgreSQL-Intervallsyntax unter SQLite.
Diese fremden laufenden Aenderungen nicht umgeschrieben oder pauschal mitcommittet.
Ein gruener Gesamttest des gesamten Arbeitsbaums wird nicht behauptet.

## Clubhaus und Betriebsunterbrechungen

Die parallele Trainingsabsage-Auslieferung setzte DEV zeitweise in Wartung;
der Browser zeigte einen Livewire-503-Dialog. Nach Ende dieser Wartung antworten
beide Healthchecks wieder schnell mit HTTP200; FPM aktiv, keine auffaellige
Serverlast oder beobachtete PostgreSQL-Sperre.

Navigationen zum Clubhaus lieferten wiederholt Steuerungs-/Navigationszeitlimits,
und teilweise blieb eine andere bereits geladene Seite sichtbar. Das ist kein
bestaetigter fachlicher Redirectfehler. Ein frischer Materialtab funktionierte
zwischenzeitlich; spaeter scheiterten auch neue Tabs und erneute Steuerungs-
Initialisierung. Eigene temporaere haengende Prueftabs geschlossen; fremde Tabs
und die persoenliche Ausgangssitzung erhalten. Keine Chrome-Sicherheits-/
DNS-/Proxy-Einstellung geaendert.

Getrennter nativer Clubhaus-Test mit synthetischem Actor und Rollback:
Service-Uebersicht0.335s, Management2.981s; kompletter Livewire-Seitenrender
DE7.475s und EN6.808s erfolgreich. Das grenzt den Fehler ein, ersetzt aber
keine Browserabnahme der Reiter/Dialoge. Keine Clubhausrechte oder gemeinsame
Anmelderegel zur Umgehung der Stoerung angepasst.

## Installation, Belege und Rueckweg

Vier Quellen auf dem bestehenden Pi-DEV-Release aktualisiert. Vorherige native
Quellen entsprachen dem geprueften Repository-Stand; Sicherung, Manifest und
Hashpins unter `/root/dev-browser-review-20261201`. Nachher alle vier Quellen
per Hash geprueft, Bladecache kompiliert, FPM-Konfiguration geprueft und geladen.
Env, Configcache und Composer-Lock bytegleich. Keine Migration oder
Benutzer-/Rollen-/Faktoren-/Fachdatenveraenderung. Keine Nachrichten oder Zahlungen.

[Installationsbeleg](evidence/dev-browser-acceptance-20261201/installed.json),
[abschliessende Dateipruefung](evidence/dev-browser-acceptance-20261201/final-source-check.json),
[Pruefumfang und offene Grenzen](evidence/dev-browser-acceptance-20261201/acceptance.json).

Rueckweg: Ausschliesslich diese vier Dateien aus `before/` der genannten
DEV-Sicherung mit erhaltenen Metadaten wiederherstellen, Bladecache erneuern,
FPM laden und Hashes/Health pruefen. Keine Env-/Config-/DB-Ruecknahme erforderlich.

## Fortgesetzte Clubhaus-Browserpruefung

Nach Rueckgabe der Browsersteuerung Clubhaus auf der angemeldeten DEV-Domain
unter `/clubhouse` erreicht. Uebersicht zeigt geschlossenes Clubhaus und keine
publizierten Menues. Dialog Oeffnung erfassen geoeffnet; leeres Absenden wird
am Pflichtfeld Titel abgefangen. Abbrechen schliesst den Dialog ohne Speicherung.
Reiter Oeffnungszeiten geladen: leere Tabelle und keine Ausnahmen; Aktionen
Oeffnung erfassen und Ausnahme erfassen sichtbar.

Beim anschliessenden Oeffnen des Ausnahmedialogs reagierte die Eingabe nicht
zuverlaessig. Frischer DOM-Abgleich zeigte keinen geoeffneten Dialog. Die
native Fokusdiagnose lieferte keine nutzbare Eingabegeometrie; danach fiel
auch die DEV-Tab-Verbindung aus. Erneutes Verbinden desselben vorhandenen Tabs
scheiterte ebenfalls. Der Tab bleibt auf `/clubhouse?tab=hours` erhalten.
Kein bestaetigter neuer Anwendungsfehler, keine weitere Quellenaenderung und
keine Fachdatenmutation. Ein separat sichtbarer Stage-Tab wurde nicht bedient.

Naechster Schritt nach Wiederherstellung einer stabilen Chrome-Steuerung:
Materialkorrektur visuell nachpruefen und restliche Clubhausreiter/-dialoge,
Beitrags-Entscheidungsdialoge sowie DE/EN und mobile Darstellung weiter abnehmen.
Owner liegt auf der separaten DEV-Basisdomain; deren bisheriges Chrome-DNS-
Problem bleibt als eigene Grenze dokumentiert.
