# Mitgliederdossier: Reiter ohne horizontalen Scrollbalken

Stand 02.12.2026, nur DEV ausgeliefert. Stage/PROD unveraendert.

## Aenderung

Die 20 Dossierbereiche lagen in einer ununterbrochenen Filament-Reiterzeile.
Auf der gemeldeten PROD-Seite: 2198 Pixel Innenbreite,2289 Pixel Scrollbreite;
der letzte Bereich war nur durch seitliches Scrollen erreichbar.

ViewMember markiert jetzt ausschliesslich den aeusseren Relation-Container
mit `cu-dossier-relations`. Die direkte Reiterleiste bricht in mehrere Zeilen
um, lange Beschriftungen duerfen umbrechen und alle Schaltflaechen bleiben in
der Containerbreite. Kein blosses Verstecken des Scrollbalkens, kein eigenes
JavaScript, keine Vendor-Aenderung und keine neue Navigation. Die inneren
Stammdaten-/Formularreiter und andere Ressourcen bleiben unveraendert.
Vorhandene Vereinsfarben/aktiver Zustand werden weiter verwendet.

Filament-Key `relationManagerTabs`, URL-Parameter relation, urspruengliche
Reihenfolge, Lazy-Relationen, Rechtefilter und vorhandene Aktionen bleiben
erhalten. Stammdaten nutzt den bereits vorhandenen DE-/EN-Katalogeintrag.
Der Stylesheetparameter steigt auf `dossier-tabs-v5`, damit Browser die neue
Datei laden. Keine neue Sprache oder Lookup-/Berechtigungswerte.

## Pruefung

- Neun gezielte Tests/207 Assertions gruen: MemberDossierTabsTest,
  MemberInvoiceContactUiTest und BackendThemeTest. Key/Auswahl, CSS-Scope,
  DE/EN-Label und vorhandene Dossieraktionen geprueft.
- Sprachpruefung:3076 JSON-Schluessel in DE/EN, kein dokumentierter Literalrest.
- Angemeldeter Chrome auf DEV:20 Reiter,2198 Pixel Innen-/Scrollbreite,
  zwei Zeilen. Bei1280 Pixeln:1099 Pixel Innen-/Scrollbreite, drei Zeilen.
- Mobile390x844:341 Pixel Innen-/Scrollbreite, neun Zeilen/384 Pixel Innenhoehe;
  alle Reiter innerhalb des Containers. Desktop und mobile Darstellung visuell
  kontrolliert. Der normale vertikale Seitenscroll bleibt erhalten.
- Letzten Bereich ueber vorhandenen Reiter erreicht; einmalig aria-selected=true
  und URL relation=18 bestaetigt. Zum Schluss Stammdaten aktiv und Viewport reset.
  Keine Datensaetze erfasst/geaendert. Keine neue vollstaendige Fach-/CRUD-Abnahme.
- Bei wiederholten mobilen Wechseln unspezifische Livewire-Konsolenmeldungen
  beobachtet; diese Pruefung belegt deshalb nicht jeden Fach-Tab-Schreibweg.
  Layout-/Ueberlaufbefund bleibt davon getrennt.

Der erste DEV-Aufruf scheiterte kurzzeitig an Chrome-DNS. Windows-Aufloesung
und HTTP302 bestaetigt, danach derselbe DEV-Tab erfolgreich neu geladen.
Kein DNS-/Proxy-/Authentifizierungswechsel fuer diese Pruefung vorgenommen.
Die vom Benutzer gezeigte PROD-Seite wurde nur gelesen, nicht neu ausgeliefert.

## Deployment und Migration

Enges Drei-Dateien-Delta auf DEV:
`app/ClubUnio/Resources/MemberResource/Pages/ViewMember.php`,
`app/Providers/Filament/ClubUnioPanelProvider.php`, `public/css/svs.css`.
Ausgangshashes stimmen mit den normalisierten Repositoryquellen ueberein.
Release und alle drei Ausgangs-/Zielhashes vor Installation fest geprueft;
PHP-Lint erfolgreich, Zielhashes nachher bestaetigt. Sicherung und Pins:
`/root/member-dossier-tabs-dev-20261202-1796201697`.

`.env`, Konfigurationscache und Composer-Lock bytegleich. Keine Cacheloeschung,
kein Pool-/Worker-Neustart, kein DB-Zugriff/Backfill und keine Rechteaenderung
durch das Deployment. Der Browser bestaetigt neuen Wrapper und CSS-Umbruch.
Werkzeug: `deploy/release-member-dossier-tabs-dev.sh dev`, nur fuer diese
fest gepruefte DEV-Ausgangsversion; unbekannte/veraenderte Versionen ablehnen.

Migration: keine DDL/Datenmigration. Spaeterer Stage-/PROD-Nachzug nur nach
Freigabe und erneutem Quellabgleich; nur diese drei zusammengehoerigen Dateien
uebernehmen. Fremde Aenderungen bewahren. Rueckweg: genau die drei gesicherten
Dateien unter Beachtung inzwischen erfolgter Aenderungen wiederherstellen;
keine Datenbank- oder Benutzerrechte zuruecksetzen.
