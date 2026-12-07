# Kompakter Website-Relaunch · 07.12.2026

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

Veröffentlichungsbeleg wird nach erfolgreichem Gate/HTTP-Abgleich ergänzt.
