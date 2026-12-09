# Kompakter Website-Relaunch · 07.12.2026

## App-Vorschau: Startseite

Die dritte sichtbare Vorschau verwendet die bestehende anonymisierte Aufnahme
`/images/marketing/clubunio-app-demo.png` (961x1637) statt der App-Teamplanung.
Sie zeigt den Funktionsumfang mit Schnellaktionen, Mitgliedern, Teamplanung und
Pendenzen. Drei Vorschauen und bestehende Lightbox bleiben erhalten. Die
Aufnahme ist deutsch; der englische Bildtitel kennzeichnet diesen dokumentierten
Fallback ausdrücklich als „German demo view“. Keine künstlich übersetzte App-UI.

Gezielte Abnahme:24 Sprach-/Marketing-/CRM-Tests,67176 Assertions grün;
Home-Screen und Rückkehr aus der Lightbox in Chrome visuell geprüft. Das Paket
enthält nur Root/DE/EN-HTML; zehn bestehende Dateien inklusive Formulartechnik,
Datenschutzseiten, CSS und Home-Bild sind byte-/ACL-geschützt. Release-ID
`5691beda28fe48ccb2ea2ae67df8471d`; Plan und tatsächliche Prüfnachweise unter
`/root/clubunio-releases/website-app-home-20261207/` (`plan.json`, `apply.json`,
`deployed.json`, `public-check.json`). Quellenabgleich auf
`codex/website-app-home-20261207` nach vollständigem Pre-push-Gesamtlauf.

## Ergänzung: drei sichtbare Produkteinblicke

Auf Wunsch stehen direkt unter dem Einstieg drei ausgewählte bestehende
Demoaufnahmen: Web-Dashboard, Web-Teamplanung und App-Teamplanung. Desktop:
eine kompakte Reihe; Mobil: seitliches Scrollen mit Einrastpunkten. Alle Bilder
bleiben unverzerrt und öffnen sich in der bestehenden Lightbox. Keine zusätzliche
lange Funktionsbeschreibung. Bestehende DE/EN-Bildbeschriftungen wiederverwendet.

Codecommit `7ed440d41e5248c113a85f3a4ff796a3fee47a11`. Gezielte Sprach-,
Marketing- und CRM-Prüfung:24 Tests/67159 Assertions bestanden. Chrome-Abnahme:
drei geladene Bilder, mobile Reihe horizontal scrollbar ohne Seitenüberbreite,
Dashboard-/App-Lightbox sowie Escape/Fokusrückgabe geprüft. Vier öffentliche
Dateien im Paket (Root/DE/EN und Stylesheet); acht bestehende Formular-,
Datenschutz- und JavaScript-Dateien sind per Byte-/ACL-Abgleich geschützt.

Der zusätzliche Upload folgt ebenfalls dem verbindlichen Release-Gate.
Plan und tatsächliche Abnahmeprotokolle liegen privat unter
`/root/clubunio-releases/website-shots-20261207/` (`plan.json`, `apply.json`,
`deployed.json`, `public-check.json`). Release-ID:
`b578d772fdda4497ae9233e00f88f010`. Gesamttest vor dem Push über den unveränderten
Pre-push-Hook; Quellenabgleich auf `codex/website-previews-20261207`.

## Umfang

Die eigenständige Marketing-Webapp `unio` erhält einen kompakten DE/EN-Auftritt.
Vier interaktive Themenwelten ersetzen die lange Modulliste und die doppelte
Screenshotgalerie. Kundennutzen steht im Vordergrund; technische Abläufe,
Roadmap und öffentliche Pilot-/Entwicklungsankündigungen werden nicht gezeigt.
App und KI bleiben ausdrücklich sichtbar. Keine Behauptung einer erfolgten
Store-Veröffentlichung oder produktiver Onlinezahlungen.

Editierbare Desktop-/Mobilkonzepte im bestehenden Figma-Dokument:
[Website · Relaunch 2026-12](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=58-2506).
Bestehende Brand-Komponente/Farbvariablen wiederverwendet; ergänzende Web-Tokens,
Button-/Themenkomponenten und semantische Text-/Layoutschichten. Keine gerasterte
Gesamtseite als Umsetzung. Bestehende echte Demoaufnahmen öffnen auf Wunsch in
einer Lightbox; keine vermeintlich neuen App-Screenshots erzeugt.

## Bestehender Anfragevertrag

Das Formular bleibt serverseitig vorhanden, ohne JavaScript bedienbar und über
ein `details`-Element aufklappbar. Paketwahl setzt weiterhin `kind`/`plan`;
`request_id`, sämtliche Feldnamen, Grenzen und DE/EN-Interessenwerte bleiben
erhalten. Rückmeldungen nach POST und statischem Redirect öffnen das Formular.
CAPTCHA/Consent, Versand und ERPNext-Outbox werden nicht ersetzt.

Beim statischen Deployment sind ausdrücklich geschützt: `inquiry.php`,
`website-crm.php`, `inquiry-options.php`, `js/clubunio-website-crm.js`,
`js/clubunio-site-integrations.js`, beide Datenschutzseiten sowie private
Konfiguration, Outbox und Bridge. Aus dem Export wird nur die geprüfte
öffentliche HTML/CSS/JS-Auswahl installiert, niemals dessen PHP-Handler.
Siehe [bestehender CRM-Vertrag](CLUBUNIO-WEBSITE-CRM-20261203.md).

## Prüfung und Release

- Lokal: 9 Marketing-/CRM-Tests, 139 Assertions; Sprachenprüfung grün.
- Chrome: Desktop und 390-px-Mobilansicht, keine horizontale Überbreite;
  Tastaturwechsel, öffentliche Signage-Lightbox, Angebotswahl und englische
  Redirect-Bestätigung geprüft. Keine echte Kundenanfrage versendet.
- Bewegung pausierbar; reduzierte Bewegung respektiert. Ohne JavaScript bleiben
  Themen und Formular zugänglich. Native `dialog`-Lightbox mit Escape/Fokusrückgabe.
- Vor Veröffentlichung: vollständige isolierte Offline-Suite und verbindlicher
  PROD-Release-Gate mit frischer Kopie. Dateiaustausch erhält benannte ACLs;
  Lesbarkeit als FPM-/Nginx-Benutzer, HTTPS und geschützte Hashes nachweisen.

## Veröffentlichungsbeleg

Veröffentlicht am07.12.2026 um20:10 Uhr (Europe/Zurich) über den geprüften
Wrapper. Codecommit `31c99b461eb99b43ba228a29af963c50ce3a4868`, Release
`f0cfb52e5f33488ea98546d204cebe16`. Private Belege:
`/root/clubunio-releases/website-relaunch-20261207/` und
`/root/clubunio-svs-production/release-checks/f0cfb52e5f33488ea98546d204cebe16/apply-942c32354334469caa2818b209312325/proof.json`.

- Vollständige isolierte Offline-Prüfung: 2799 bestanden/154128 Assertions,
  1296 vorgesehene native Opt-in-Fälle deaktiviert; Dauer668,56s. Übersetzungen:
  3092 Schlüssel DE/EN. Zusätzlich24 gezielte UI-/Sprach-/CRM-Tests grün.
- Gate:273 native Datenerhaltungsprüfungen, Wiederholung0Writes, keine
  Runtime-Abweichungen und kein Live-Fachimport. Schemahash unverändert:
  `2c27ea69429a43833bbc55b8cbdf1f4f7aa6a91d3efdc58630016c7c183865f1`.
- Genau5 öffentliche Dateien installiert: Root/DE/EN, neues Stylesheet und
  Marketing-JavaScript. Bestehende benannte ACLs erhalten; neue öffentliche
  CSS-Datei für FPM/Nginx lesbar. Alle3 PHP-Intake-Dateien als FPM-Benutzer
  gelintet; CRM-Timer aktiv und letzter Dienstlauf erfolgreich.
- Geschützte7 Dateien inklusive beider Datenschutzseiten byte- und ACL-identisch.
  Private Outbox/Bridge und SMTP-/Google-Konfiguration nicht verändert.
- HTTPS: Root, beide Sprachrouten, beide Datenschutzrouten, alle5 deployten
  Dateien und20 verlinkte Demo-Bilder samt Favicon geprüft. Öffentliche Bytes
  passen zum geprüften Paket. Live-Chrome: Themenwechsel und Angebotsformular
  mit vorausgewählter Anfrageart funktionieren; keine echte Anfrage versendet.
- Textumfang von1851 auf753 Wörter einschliesslich aufklappbarer Inhalte
  reduziert (rund59%). Ausführliche technische Modulbeschreibungen entfallen.
- Rückweg: private Vorherbilder unter `before/` plus `preflight-before/`, jeweils
  Metadaten/ACLs. Auch ein späterer Rückweg wird über den verbindlichen Wrapper
  geprüft; keine manuelle Umgehung der Release-/Delta-Guards.
