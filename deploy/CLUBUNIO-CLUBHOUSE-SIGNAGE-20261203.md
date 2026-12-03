# Clubhaus Signage

## Aktueller Nachzug: Groesse und oeffentliche DEV-Demo (03.12.2026)

Auf ausdruecklichen Benutzerauftrag Vorschau wie bestehende Sport-Signage:
720px Hoehe, maximal80dvh, mindestens540px; mobil weiterhin flexibel.
Sehr flache Browserfenster erhalten kompaktere Abstaende und ohne Foto eine
erreichbare Angebots-/Preisansicht. Stylesheet-Version3 vermeidet Altcache.

Zusaetzlicher Clubhaus-Aktivierungsschalter entfernt. Die bestehende
oeffentliche Signage-Freigabe bleibt der gemeinsame Zugangsschutz; ein alter
`enabled:false`-Wert im Clubhaus-Setting blockiert den Screen nicht mehr.
Entwuerfe bleiben privat, Menuefreigaben weiterhin getrennt nach Ausgabekanal.

SV Sissach DEV/Mandant4: Karten21/22/23 ausdruecklich NUR fuer `signage`
veroeffentlicht (Revision4), insgesamt20 Artikel und vier DEMO-Partnerlogos.
Keine Veroeffentlichung dieser Karten in Web-/App-Kanaelen. Bestandskarte6,
andere Vereinsdaten und Stage/PROD unveraendert. Datenaenderung ueber
`tools/publish-clubhouse-signage-demo-dev.php`: Host-/DB-/Mandantenpruefung,
exakte Hashpins der zuvor vorbereiteten Karten, private Vorherdatei,
Transaktion, native Berechtigungen/Audit und Wiederholungsmarker.
Rueckweg der Demofreigabe: nur Karten21/22/23 ueber Menueverwaltung entziehen;
keine Datenbankwiederherstellung. Keine DDL.

Oeffentlicher Link ohne Anmeldung:
`https://dev.clubunio.ch/signage/sv-sissach?mode=clubhouse&locale=de` (EN:locale=en).
Beide Sprachen HTTPS200 und echter Chrome-Aufruf ohne Login bestaetigt.
Nachzug: sieben Fachtests/40 Assertions, 15 native Rollbackchecks und
Uebersetzungskataloge gruen. Die frueheren Abschnitte mit Schalter AUS und
unveroeffentlichten Demokarten beschreiben den vorherigen Stand.

Nachpruefung: 24 Browserlayouts plus zwei direkte Groessenvergleiche zwischen
Sport- und Clubhaus-Vorschau erfolgreich (1920x1080 und1280x720; identische
berechnete Hoehe). Testassets werden im Browserpruefer direkt aus den lokalen
Originaldateien bedient; kein laufender lokaler HTTP-Server vorausgesetzt.
Playerrotation, Fehlerstand, Wiederaufnahme und Freigabeentzug weiterhin gruen.
Finaler DEV-Quellstand `f8358fa9`; Manifest
`3e111bd699afd823607046ed5221542851f56e9fd82f255283ebc21ca0f3ee5d`,
Dateisicherung `/root/clubhouse-signage-dev-1796332514755182367`.
18 installierte Dateien und unveraenderte geschuetzte Konfiguration exakt
nachgeprueft. Demoveroeffentlichung wiederholt:0Updates, drei Karten erhalten.

## Umfang und Bedienung

Zusaetzlicher Clubhaus-Anzeigemodus entsprechend dem Figma-Mockup:
Tagesangebot mit Foto und Preis, Speisen/Getraenke, heutige freigegebene Spiele
und feste Sponsorenleiste. An spielfreien Tagen groessere zweispaltige Menuekarte.
Grosse Preise, Mengen als Teil des Artikelnamens, ruhiger Seitenwechsel nach
18 Sekunden. Sponsoren proportional und in Originalfarben, vier je Gruppe;
Reihenfolge bleibt ueber Aktualisierungen erhalten. Mobil alle Eintraege untereinander.

Clubhaus > Clubhaus-Bildschirm oeffnet die bestehende Signage-Vorschau im neuen
Modus. Der Link setzt vorhandenes Signage-Leserecht voraus. Dort gibt es
Datumsauswahl, eine nur fuer Menue-Redakteure erlaubte Entwurfsvorschau und
fuer Freigabeberechtigte den Dialog Clubhaus-Bildschirm. Dieser verwaltet
oeffentliche Aktivierung, Tagesangebot aus vorhandenem Artikel, Foto-Bildadresse
und geordnete Sponsoren mit optionaler Datumsbegrenzung. Lokale Bilder unter
/images/ oder /brand/ sowie HTTPS-Adressen ohne Zugangsdaten/Parameter verwenden.
Bei fehlendem/ausverkauftem Angebot entfaellt die Angebotsflaeche; Logos haben
einen lesbaren Namensersatz bei Ladefehlern.

Oeffentlicher Player: `/signage/{slug}?mode=clubhouse&locale=de` bzw. `en`.
Auf verifizierter Vereinsdomain auch `/signage?mode=clubhouse&locale=de`.
Bestehende oeffentliche Signage-Freigabe UND neuer Clubhaus-Schalter erforderlich.
Anzeigen verwenden das aktivierte Vereinsdesign (bestehender REACT_ENABLED-
Parameter); sonst ClubUnio-Blau und Original-ClubUnio-Logo. Farben/Logo stammen
aus den bestehenden Vereinsdesigneinstellungen.

## Daten, Freigabe und Sprache

Neuer Kanal `signage` neben `web`/`app`; bestehende Karten werden nicht
automatisch umgehaengt oder veroeffentlicht. Nur gueltige veroeffentlichte
Snapshots dieses Kanals werden oeffentlich gelesen. Bearbeitung bleibt Entwurf
bis zur erneuten Freigabe. `sold_out` blendet Artikel nach Freigabe aus.
Ein Foto ist eine bewusst gepflegte Bildadresse, kein automatischer KI-Aufruf.
Das Demo-Foto stammt aus dem freigegebenen Figma-Konzept, keine echten Speisenfotos
werden behauptet. Beispiel-Allergene bleiben vor Betriebsnutzung zu pruefen.

Strukturierte v1-Menues erhalten optionale `title_en` und `category` je Abschnitt,
`name_en`, `description_en`, `allergens_en`, `dietary_en`, `sold_out` je Artikel.
Keine Versions-/Schemaaenderung. Fehlende EN-Strings fallen auf DE zurueck;
EN-Listen duerfen explizit leer sein. Alte v1-Payloads bleiben bei leeren neuen
Formularfeldern stabil. Freitexte werden niemals automatisch uebersetzt.
UI und Barrierefreiheitsbeschriftungen in DE/EN; Platzhalterpruefung ueber
`php tools/check-translations.php`.

Spiele verwenden dieselbe mandantengebundene, aktive, fuer Signage freigegebene
datierte Quelle wie bestehende Signage. Es werden keine fiktiven Resultate oder
Live-Scores erzeugt. Absagen/Verschiebungen folgen der bestehenden Projektion.
Oeffentlicher Tag und Uhr verwenden die Clubhaus-Zeitzone. Oeffnungszeiten
stammen aus dem vorhandenen Kalender einschliesslich Ausnahmen.

## Technik, Migration und Rueckweg

Keine DDL/keine neue Tabelle. Ein explizit gespeicherter verschluesselter
Tenant-Settingwert `SIGNAGE_CLUBHOUSE_CONFIG` im Bereich `signage` enthaelt
Aktivierung, Tagesangebotsreferenz, Foto und Sponsoren. `menus.publish` prueft
Schreibzugriffe frisch, Mandantensperre und Versionshash schuetzen Parallelitaet;
`setting_changes` protokolliert Aenderungen. Entwurfsvorschau erfordert
`menus.write`; URL-/Livewire-Manipulation umgeht diese Rechte nicht.

Oeffentlicher Player laedt alle 60 Sekunden neu, ohne Livewire-Verwaltungssession.
Bei temporaerem Fehler bleibt der letzte Stand samt Aktualitaetswarnung sichtbar.
401/403/404 entziehen die Anzeige durch Neuladen. Keine Ausgabecaches fuer
private Menueentwuerfe. Saison-/Spiel-/Mitglieder-/Finanzdaten werden nicht geaendert.

DEV-Nachzug nur ueber expliziten Datei-Manifest-Installer mit SHA-256-Pins,
Abgleich der nativen Quelle, Sicherung und Rueckweg; native Aenderungen werden
per geprueftem Dreiwegabgleich erhalten. `.env`, Konfigurationscache und
Composer-Lock bleiben gepinnt und unveraendert. Bei Fehler automatische
Dateiruecknahme. Keine Stage-/PROD-Promotion dieses Pakets. Fuer spaetere PROD-
Promotion bleibt der verbindliche PROD-Release-Gate-Ablauf erforderlich.

Rueckweg: Clubhaus-Schalter deaktivieren; traditionelle Signage bleibt bestehen.
Dateisicherung des DEV-Installers zurueckspielen und Viewcache/FPM erneuern.
Neue JSON-Sprachfelder und unveroeffentlichte DEMO-Karten erhalten, kein Down,
kein Restore laufender Vereinsdaten. Die private DEMO-Vorherdatei dokumentiert
gezielte Ruecknahme der drei Testkarten und des neuen Settings.

## Pruefstand

Lokale Fachtests: 56 Tests / 344 Assertions bestanden. Native DEV-Abnahme:
15 PostgreSQL-Pruefungen mit vollstaendigem Rollback; Bestandsmenues und
Einstellungen erhalten. Authentifizierte Livewire-Komponenten mit fluechtiger
CLI-Sitzung DE/EN nativ gerendert: jeweils 20 Artikel und vier DEMO-Sponsoren,
3,350 bzw. 3,024 Sekunden. Kein dauerhafter Login und kein Provideraufruf.
Statische Browserabnahme: 24 Layouts
DE/EN, ClubUnio/Verein, TV1920/1280 und Mobil390, leere und lange Spiellisten;
keine abgeschnittenen Zeilen oder horizontalen Ueberlaeufe. Echte Player-Timer:
Rotation, Netzfehler, Wiederaufnahme und Freigabeentzug erfolgreich.
Belege lokal unter `storage/app/private/clubhouse-signage-qa/` (nicht committen).

## DEV-Auslieferung und Demodaten

Runtime-Quellcommit `a2235420`, 18 gezielte Dateien auf bestehendem DEV-Release
`/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1` installiert.
Dateisicherung `/root/clubhouse-signage-dev-1796329330508704347`, SHA-gepinntes
Manifest `18371f0418ac1938f8976fa96139c85dd4fc30abbdd8da28eed5016b9035ea0c`.
Bekannte native Git-Quellen aller acht geaenderten Bestandsdateien identifiziert;
keine fremden Runtime-Aenderungen oder Konfiguration ueberschrieben.
Viewcache und FPM erneuert. Kein Schema-/Datenbankrefresh und keine Stage-/
PROD-Aenderung.

SV Sissach DEV/Mandant4: nur DEMO-Karten21/22/23 (20 Positionen) von Revision1
auf Revision2 ergaenzt: getrennte EN-Artikelnamen/Allergen-/Ernaehrungslisten
und Kategorien. Eigene Menueentwuerfe bleiben ohne Kanaele/Publikation.
Neues Setting ausschliesslich fuer diesen DEV-Verein: Tagesangebot
Bratwurst/Pommes CHF14.50, Demo-Foto, vier klar bezeichnete DEMO-Partner mit
ClubUnio-Platzhalterlogo. Oeffentliche Aktivierung bleibt AUS.
Bestandskarte6 unveraendert. Vorbereitung wiederholt:0 neue Karten/0 Updates.
Private Vorherdatei und Wiederholungsmarker unter
`storage/app/private/clubhouse-signage-demo-20261203.json[.before]` auf DEV.

HTTPS: Player-CSS200, Player-JS200, bisherige Signage200, gesperrter
Clubhaus-Player404 wie vorgesehen. Echter Chrome-Einstieg erreicht den
regulaeren Keycloak-Login; keine angemeldete interaktive Abnahme behauptet.
Interner Einstieg nach Anmeldung und Vereinsauswahl SV Sissach:
`/signage-preview?displayMode=clubhouse&previewDrafts=1`.
Echte Sponsorenlogos und oeffentliche Kartenfreigabe werden bewusst gepflegt;
DEMO-Logos behaupten keine tatsaechlichen Sponsoringvertraege.
