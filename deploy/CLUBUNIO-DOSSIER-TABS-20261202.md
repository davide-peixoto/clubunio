# Mitgliederdossier: Reiter ohne horizontalen Scrollbalken

Stand 02.12.2026: zuerst DEV, nach ausdruecklicher Freigabe auch Stage und PROD
ausgeliefert. Die folgenden DEV-Details bleiben historische Erstabnahme.

## Stage und PROD nachgezogen

Je drei Dateien mit eigenen nativen Ausgangshashes geprueft und ergaenzt.
Keine blinde DEV-Kopie: die zusaetzlichen Profilfoto-/Reviewaktionen im nativen
ViewMember bleiben bytegleich erhalten. Nur Wrapper, vorhandene Labeluebersetzung,
CSS-Umbruch und Versionsparameter ergaenzt. PHP-Lint und Datei-ACLs geprueft.
`.env`, PostgreSQL-Env, Konfigurationscache und Composer-Lock bytegleich;
keine DB-/Rechte-/Nachrichten-/Provider-/Pool-/Cacheaenderung durch das Deployment.

Stage zuerst angewandt und angemeldet im Browser bestaetigt, danach PROD.
Beide Desktopansichten zeigen20 Reiter in zwei Zeilen mit2198 Pixel Innen-
und Scrollbreite. PROD mobil390 Pixel:209 Pixel verbleibende Reiterbreite,
16 Zeilen, kein seitlicher Reiterueberlauf und alle Buttons im Container.
PROD-Desktop auch visuell kontrolliert; normale Viewportgroesse wiederhergestellt.
Keine Mitgliederdaten geaendert, keine neue umfassende Fach-/Schreibabnahme.

Die CSS-Datei ist auf beiden HTTPS-Origins erreichbar und SHA-256-identisch
mit der freigegebenen Datei. Neuer Cacheparameter und neuer Wrapper sind im
echten PHP-/Browserablauf sichtbar; kein FPM-Neustart erforderlich.
Neun lokale Tests/207 Assertions und DE/EN3076 Schluessel erneut gruen.

Sicherungen mit Originalquellen und Installationsbeleg auf dem VPS:
- `/root/clubunio-releases/dossier-tabs-stage-20261202-1796203114833714781`
- `/root/clubunio-releases/dossier-tabs-prod-20261202-1796203150191643656`

Werkzeug: `deploy/promote-member-dossier-tabs.py stage|prod check|apply`.
Es lehnt unbekannte Ausgangsquellen ab, erhaelt native Headeraktionen/ACLs
und nimmt bei einem Installationsfehler nur eigene unveraenderte Zieldeltas
zurueck. DEV wurde in diesem Nachzug nicht erneut geaendert.
Aggregierte Belege: `deploy/evidence/dossier-tabs-20261202.json`.

Migrationsplan: keine DDL, kein Backfill. Fuer spaetere vollstaendige Releases
den Wrapper und die CSS-Version auch mit den nativen Profilfoto-Erweiterungen
zusammenfuehren. Rueckweg je Instanz ausschliesslich die drei gesicherten Dateien,
inzwischen erfolgte fremde Aenderungen vorher abgleichen; keine DB-Ruecknahme.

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
Bei der DEV-Erstabnahme wurde die gezeigte PROD-Seite nur gelesen; der oben
dokumentierte Nachzug erfolgte erst mit der folgenden ausdruecklichen Freigabe.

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

Migration: keine DDL/Datenmigration. Stage-/PROD-Nachzug nach Freigabe und
erneutem Quellabgleich inzwischen abgeschlossen; nur die drei zusammengehoerigen
Dateien ergaenzt. Fremde Aenderungen bewahren. Rueckweg: genau die drei gesicherten
Dateien unter Beachtung inzwischen erfolgter Aenderungen wiederherstellen;
keine Datenbank- oder Benutzerrechte zuruecksetzen.
