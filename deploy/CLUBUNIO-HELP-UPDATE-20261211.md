# Hilfe-Inhaltspflege für App und Web, 11.12.2026

## Ergebnis und Umfang

44 App- und 77 Web-Anleitungen jeweils Deutsch/Englisch, insgesamt 121 Themen
mit 242 Sprachfassungen. Gegenüber dem vorigen Katalog: 10 neue App- und
17 neue Web-Themen. Zehn vorhandene PHP-Sprachdateien werden aktualisiert:
`lang/{de,en}/support.php`, `support-app-guides.php`, `support-app-extra.php`,
`support-web-guides.php` und `support-web-extra.php`.

Die vorhandenen IDs und Such-/Darstellungswege bleiben erhalten. Kein neuer
FAQ-Antworttyp, keine automatische KI-Anfrage und keine Datenmigration. Inhalte
beschreiben Bedienung und Voraussetzungen; öffentliche Hilfe erteilt keine
Berechtigung. Historische Migrationsergebnisse oder einzelne Vereinsfreigaben
werden nicht als pauschal gültige Bedienvoraussetzung festgeschrieben.

## Fachliche Quellen

| Bedienungsbereich | Massgeblicher Repositorynachweis |
| --- | --- |
| KI-Funktionsrechte, Projekte/Speicher, Istkosten/Tarif | CLUBUNIO-AI-PLATFORM-20261210.md; CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md |
| Gesetzliche U18-Vertretung, einzelne Fachrechte, kanonische Dossiers | CLUBUNIO-U18-REPRESENTATIVE-ACCESS-20261210.md; CLUBUNIO-MOBILE-REPRESENTATIVE-ACCESS-20261211.md |
| Registrierung und App-Fortsetzung | CLUBUNIO-IDENTITY-RETURN-20261209.md; CLUBUNIO-APP-REGISTRATION-CORRECTION-20261205.md |
| Aufnahme, Lizenz, Eintrittsbeitrag | CLUBUNIO-ADMISSIONS-20261203.md; CLUBUNIO-REGISTRATION-LIST-UI-20261210.md; CLUBUNIO-REGISTRATION-COMPLETION-20261206.md |
| Datenschutzantrag, Kinderchat unter 13 | CLUBUNIO-ACCOUNT-PRIVACY-20261203.md |
| Geteilte Belege und vereinsweite SFV-Dublettenprüfung | CLUBUNIO-EXPENSE-SHARING-20261207.md |
| Spielübernahme bis Saisonende, getrenntes Trainingsfenster | CLUBUNIO-SFV-SEASON-AUTOMATION-20261207.md |
| Buchhaltung, einzelner Bexio-Entwurf, Originalrechnungen | CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md; CLUBUNIO-AGENT-BEXIO-PRODUCTION-20261207.md; CLUBUNIO-PROD-BEXIO-ORPHAN-HISTORY-20261211.md |
| Zahlungs-Sandbox und Routinggrenzen | CLUBUNIO-PAYMENT-SANDBOX-20261207.md; CLUBUNIO-INTEGRATION-PLATFORM-PLAN.md |
| Menübild, Entwurf/Publikation, Signage-Kanal | CLUBUNIO-CLUBHOUSE-MENU-IMAGES-20261203.md; CLUBUNIO-CLUBHOUSE-SIGNAGE-20261203.md |

Die überholte E-Mail-only-Elternregel wurde auch im FAQ-Kurztext ersetzt, weil
SupportKnowledge diesen Text der strukturierten Anleitung voranstellt und die
kuratierte Supportantwort ihn ebenfalls verwendet. Rechnungsempfängerwahl,
Kontaktpflege und Loginfreigabe bleiben getrennt. Unter 13 erforderliche
Kinderchat-Zustimmung wird nicht mit der U18-Dossierregel verwechselt.

Eine bloss lokal aktivierte Person ist kein automatisch eingeladenes Konto;
Modul- und Chat-Testfreigaben gelten weiter. Ein Rücksprung aus Registrierung
oder Checkout ist kein Identitäts-/Zahlungsnachweis. KI-Tokenschätzungen werden
nicht als tatsächliche Organisationskosten oder final versandte Rechnung
dargestellt. Reale Zahlungen oder neue Funktionsfreigaben sind kein Teil hiervon.

## Medien und Prüfung

Mit `python tools/build-support-media.py --output public/support-media --images-only`
242 Übersichten ohne Layoutüberlauf reproduziert. DE-Web-KI-Verwaltung und
EN-App-Teilen-Assistent visuell geprüft. Inventar der 68 betroffenen Bilder:
`CLUBUNIO-WIKI-EXTENSION-20261211-MANIFEST.json` mit PNG-SHA256 und Quellenhash.
Bestehende Bildschirmfotos bleiben erhalten. Videos weiterhin pausiert.
Generierte PNG-Dateien sind reproduzierbare Releaseartefakte und werden nicht
in Git eingecheckt.

Sprachprüfung: `php tools/check-translations.php`; vollständige Offline-Suite
einschliesslich bestehender SupportKnowledge-/SupportHelpCatalog-Tests über
`python tools/pre-push-checks.py` im verbindlichen Pre-Push-Hook. Der finale
Commit wird in isoliertem Worktree mit öffentlicher `.env.example`, eigenen
Dependencies, SQLite-In-Memory und ausgeschalteten nativen Opt-ins geprüft.
Die Gesamtsuite ersetzt keine spätere Instanz-/Provider-/Geräteabnahme.
Nach erfolgreichem Push ist der neue GitHub-Status zu kontrollieren.

## Auslieferungs- und Rückwegplan

Dieser Auftrag aktualisiert die Help-Dateien im Repository; es erfolgt hier
keine Auslieferung auf DEV, Stage oder PROD. Beim späteren Release die zehn
Katalogdateien und die 68 PNG-Dateien gemeinsam gegen die geprüften nativen
Vorherstände übernehmen, fremde Änderungen und ACL erhalten. PHP-Laufzeitcache
gemäss Zielbetrieb erneuern. Suche, FAQ, App-/Web-Katalog, DE/EN-HTML und alle
Bildhashes nativ und über HTTPS prüfen; erwartet werden 44/77 Themen je Sprache.
Keine DDL, Daten-/Kontoänderung, neue Providerjobs oder Versandfreigabe.

PROD einschliesslich dieses Text-/Mediendeltas ausschliesslich über den
aktuellen verbindlichen Release-Gate mit frischer Kopie und exaktem Schema- und
Runtimevertrag. Den beendeten Normalimport nicht reaktivieren. Historische
Deployskripte mit alten 34/60-Zählungen sind kein Prüfnachweis für dieses Paket.
Rückweg ausschliesslich aus den gezielten Katalog-/Bildvorherständen des neuen
Releases; neue Medien nur anhand Inventar entfernen, keine Fachdaten zurücksetzen.

Die Inhalte werden vom bestehenden Backendkatalog geliefert. Diese reine
Inhaltspflege erfordert keinen neuen nativen Code. Die beschriebenen neueren
App-Funktionen selbst können weiterhin einen passenden Build und separate
Geräteabnahme benötigen; das Hilfe-Update erfüllt diese Voraussetzungen nicht.
