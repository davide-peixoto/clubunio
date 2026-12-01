# Owner-Plattform: ClubUnio-Redesign (01.12.2026)

Auf DEV unter [Plattform](https://dev.clubunio.ch/platform/owner) aktiviert und
im angemeldeten Chrome auf Desktop und bei 390 × 844 Pixeln abgenommen.
Gemeinsamer Entwurf mit drei Agenten fuer Einrichtung/Migration,
Abrechnung/Betrieb/SMTP sowie Support/Benutzer; Shell, Integration und Rollout
zentral zusammengefuehrt.

## Bedienung und Gestaltung

Die bisher uebereinander liegenden Navigationsleisten sind durch eine feste
Hauptnavigation ersetzt: Uebersicht, Vereine, Abrechnung, Betrieb, Support und
Plattformbenutzer. Profil, Sprache und Abmelden liegen zusammen im Kontomenue.
Die Gestaltung folgt den vorhandenen blue-v1-Markenfarben (#164B8A/#48A9E8),
Wortmarken und Glass-Dashboard-Komponenten: blaue Navigation, ruhige helle
Flaechen, gerundete Karten, klare Typografie und dezente reduzierte Bewegung.
Keine fremden Designbibliotheken oder externen Schrift-/Trackingdienste.

Vereine erscheinen als durchsuchbare Karten mit Mitgliedern, Vereinsbenutzern,
Lizenz und Syncereignissen. Neuer Verein und persoenliches Administratorkonto
sind getrennte Dialoge. Das persoenliche Konto bleibt am bisherigen Endpoint
ohne automatische Plattformrechte; Plattformbenutzer bleiben separat.

Das Vereinscockpit zeigt zuerst Kennzahlen und vier naechste Aufgaben.
Einzelne Arbeitsbereiche trennen Uebersicht, Verein/Design, Domains/Speicher,
Vereinsbenutzer und Protokoll. Links mit `?section=` funktionieren auch ohne
JavaScript, alte Anker werden weiterhin aufgeloest. Speichern fuehrt wieder in
den betroffenen Bereich. Fehler waehlen den richtigen Bereich, oeffnen das
betroffene Formular und erhalten nichtgeheime Eingaben. Vereinsbenutzer lassen
sich innerhalb der bereits geladenen Zuordnungen lokal filtern; die bisherige
serverseitige Begrenzung bleibt bestehen.

Support ist eine kompakte Aktion am Vereinskopf. Der native Dialog fragt Grund
und Zugriffsart ab; Vollzugriff und lesende Benutzerdiagnose, Audit und Rueckkehr
bleiben fachlich unveraendert. Es gibt keinen neuen Supporttimer. Bestehende
Plattformsitzungs- und Authentifizierungsregeln gelten weiterhin.

Einrichtung zeigt sechs Schritte und einen gespeicherten Fortschritt.
Migration ist ein eigener aufklappbarer Arbeitsbereich mit XLSX-Vorlagen,
Dateipruefung und Freigabe; Mapping, KI und Verlauf bleiben bei Bedarf erreichbar.
Abrechnung und SMTP zeigen Zusammenfassungen vor der Bearbeitung. Neue
Konfigurationen und Fehler oeffnen die passenden Formulare. Betriebsnachweise
stehen vor der aufklappbaren Erfassung. Keine Fachlogik fuer Preise, Import,
Versand oder Berechtigungen ersetzt.

## Technik und Barrierefreiheit

`platform/layout.blade.php` und `clubunio-owner.css` bilden die gemeinsame Shell.
Das vorhandene React-Dashboard bleibt mit serverseitigem Fallback erhalten.
`resources/js/platform-workspace.mjs` ergaenzt native Dialoge, Bereichswechsel,
lokale Tabellenfilter und mobile Navigation; gebuendelt durch `npm run build:owner`.
Blade-POSTs, CSRF, Revisionen und serverseitige Autorisierung bleiben massgebend.

Dialoge nutzen `showModal()`, Escape, beschriftete Schliessen-Aktionen und
Fokusrueckgabe. Geschlossene mobile Navigation ist `inert`; geoeffnete Navigation
begrenzt den Tastaturfokus und sperrt den Seitenhintergrund. Groessenwechsel
setzt den Menuezustand zurueck. Sichtbare Fokusmarkierung, Sprunglink,
Bewegungsreduktion und No-JS-Formularfallback sind vorhanden. DE/EN-Kataloge und
Platzhalter werden durch den bestehenden Uebersetzungschecker geprueft.

## DEV-Rollout, Migration und Rueckweg

32 gezielte Runtime-Dateien auf dem bestehenden Pi-Release
`/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1`, danach sechs
gepruefte Verfeinerungen aus der echten Browserabnahme. Native Varianten vorab
gegen den Git-Ausgangsstand zusammengefuehrt. Quellen und Hashes vor jedem
Schreibschritt gepinnt; atomarer Dateiaustausch mit vorheriger Sicherung und
automatischem Quellrueckweg bei Fehlern. Views neu gebaut und FPM neu geladen.

**Keine Datenbankmigration erforderlich.** Bestehende Owner-Tabellen, Daten und
Integrationen bleiben auf ihrem bisherigen Stand. Keine Datenauffrischung,
keine neuen Rechte, keine echten Zahlungen oder Providerauftraege. Stage und
PROD nicht angefasst. Env, Konfigurations- und Routencache sowie native
Authentifizierung/OwnerSupport per Hash unveraendert geprueft.

Private Sicherungen auf Pi:
`/root/clubunio-platform-redesign-20261201/` und dessen `refinement-1/`.
Jeweils `before/`, `before.json`, gepinnte Baseline, Kandidat, Manifest und
`complete.json`. Keine Secrets, Backups, Cachedateien oder Browser-Kontaktdaten
im Repository.

Rueckweg: zuerst aktuellen Releasepfad und finale Dateihashes gegen den Beleg
pruefen und neuere fremde Aenderungen gesondert zusammenfuehren. Unter kurzer
DEV-Wartung zuerst die sechs Dateien der Verfeinerung, danach die 32 Dateien
der Ausgangsinstallation anhand `before.json` wiederherstellen, inklusive
Besitzer/Modi; zuvor nicht vorhandene Dateien entfernen. Views neu bauen, FPM
laden, Wartung beenden. Keine DB-Rueckmigration und kein pauschaler Git-Reset.
Werkzeuge: `tools/package-platform-redesign.py` und
`deploy/install-platform-redesign-dev.py`; absichtlich gegen blindes erneutes
Verwenden einer bestehenden Baseline gesperrt.

## Abnahme

- Lokal **76 Tests / 579 Assertions**, ohne Skip; isolierte Fach-, HTTP-,
  Darstellungs- und Navigationstests. DE/EN:3076 JSON-Schluessel plus
  PHP-Kataloge/Platzhalter, keine offenen Literaltexte.
- GitHub-CI fuer Quellcommit `048f11d7`: **79 Tests / 625 Assertions**, ohne Skip,
  inklusive drei PostgreSQL-Faellen. React-Build reproduzierbar, Uebersetzungen,
  Routen-Cache und synthetische Vorschauen erfolgreich.
  [Erfolgreicher Lauf46610176015](https://github.com/davide-peixoto/clubunio/actions/runs/46610176015).
- Zweimal zwoelf native DE/EN-Renderpruefungen nach Installation/Verfeinerung,
  jeweils mit zurueckgerollten synthetischen Daten und gesperrten Fremdrequests.
- Angemeldetes Chrome: React-Kennzahlen, Vereinskarten, Anlagedialog,
  Bereichswechsel, Supportdialog/Abbruch/Fokusrueckgabe, Einrichtung/Migration,
  Vertrag, SMTP, Betrieb, Abrechnungsuebersicht, Plattformbenutzer und Support.
- Mobil bei 390 × 844: keine horizontale Seitenueberbreite, Navigation und
  Hintergrundsperre, Escape/Rueckkehr, Desktopzustand nach Groessenwechsel.
  Viewport danach zurueckgesetzt. Keine echten Geschaeftsformulare abgesendet.
- Voruebergehender Chrome-DNS-Fehler waehrend der Abnahme; danach oeffentliche
  Erreichbarkeit und angemeldete Ansichten erneut erfolgreich geprueft.

Nichtgeheime Abschlussbelege:
[Release](evidence/platform-redesign-dev-20261201/release.json),
[Runtime-Dateihashes](evidence/platform-redesign-dev-20261201/runtime-manifest.json).
Die CI `Platform owner checks` enthaelt auch die neuen Darstellungsfaelle.
