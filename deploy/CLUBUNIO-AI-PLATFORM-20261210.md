# KI-Plattform: Funktionen, Migration und Abrechnung

## Auftrag und Stand

Benutzerfreigabe10.12.2026: vollstaendig implementieren und nach erfolgreicher
Abnahme DEV, Stage und PROD sequenziell aktualisieren. Bestehende Einstellungen
erhalten; alten SV-Sissach-Index ausschliesslich PROD uebernehmen. Keine
Wiederaufnahme des beendeten normalen PHPMaker-Abgleichs.

Am11.12.2026 auf DEV, Stage und PROD sequenziell angewandt: Quellcommit2d5b54cd,
Vollsuite3001Tests/157892Assertions, drei GitHub-Checks erfolgreich; native
Kopien52/53/57 und PROD-Gate293. Bestehender PROD-Index mit293Dateien tatsaechlich
gebunden, Kostentimer Stage/PROD aktiv. Echte Organisationskosten brauchen noch
den Adminzugang; persoenliche Browserabnahme bleibt offen.
[Exakter Releasebeleg, Erhaltung und Einrichtungsgrenzen](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md).

## Design und CI/CD

[Figma: Plattform Desktop](https://www.figma.com/design/RCrPY3wLXsRdiuG1POlulJ?node-id=2-2)
und [Vereinsrechte Mobil](https://www.figma.com/design/RCrPY3wLXsRdiuG1POlulJ?node-id=2-21).
Inter, ClubUnio-Blau, helle Karten, klare Freigabe-/Kostenhierarchie, mobile
Formulare und lokal horizontal scrollende Tabellen. Beispielwerte in Figma
sind synthetische Designwerte, keine Livekosten. Keine Personendaten in Figma.

Backend-Gesamtlauf und Uebersetzungspruefung vor jedem Push bleiben verbindlich.
Zusaetzlich `.github/workflows/ai-platform.yml`: KI-/Rollen-/Abrechnungsregression,
echte synthetische Blade-Exporte DE/EN, Headless-Chrome bei390/1440Pixel,
Seitenueberlauf und Formularlabels; Screenshots/Belege als CI-Artefakte.
Figma-Dokument ist eine referenzierte Designquelle, kein Produktionszugang und
keine Laufzeitabhaengigkeit der Anwendung.

## Funktionen und Freigaben

Zwoelf fachliche Kennungen: expense_ocr, training_plan, assistant,
chat_translate, chat_correct, chat_friendly, chat_shorten, chat_check,
clubhouse_menu_import, clubhouse_menu_image, support_help, import_mapping.
Zusaetzlich knowledge_manage fuer Wissensspeicher-/Dokumentverwaltung.

Plattform: `/platform/ai`, Freigabe/Datenschutz je Funktion, Vereinsprojekte,
Monatskosten und Abrechnungslinks. Vereinsadmin: `/ai-settings`, je Funktion
gesperrt, bisherige Rechte, alle fachlich Berechtigten oder ausgewaehlte Rollen.
Import-Mapping bleibt Plattformrecht. KI-Rechte erweitern keine Fachrechte.
Aktive Konten, Mitgliedschaft, aktuelle Rollen, Kontext/Impersonation werden
serverseitig vor Ausfuehrung erneut geprueft; auch Cache und Hintergrundarbeit.
Technische/providerbezogene Notstopps bleiben wirksam.

Additive Migration: bestehende Profile/Keys/Fingerprints/Budgets/Stores unveraendert.
Fehlende Policyzeile bedeutet bisheriger Betrieb, keine neue Freigabe. Erst
explizite Speicherung aktiviert eine neue Regel; Revisionen verhindern verlorene
Aenderungen. Keine neuen externen Projekte oder bezahlten Aufrufe durch Migration.

## Kosten und Rechnungen

Ergaenzende Benutzerfreigabe11.12.2026: tatsaechliche OpenAI-Kosten per API
abrufen; Standard200%Zuschlag, pro Verein einstellbar.200%Zuschlag bedeutet
Kosten x3. Kein angenommener USD/CHF-Kurs: Umrechnung bleibt explizit versioniert.

`PlatformOpenAiCosts` verwendet ausschliesslich lesende Organisationsendpunkte
und einen separaten verschluesselten Admin-Zugang. Projektzugehoerigkeit wird vor
dem Kostenabruf geprueft. Keine Nutzung eines Vereinsschluessels als Ersatz.
Belegte Schnittstellen: [Costs API](https://developers.openai.com/api/reference/resources/admin/subresources/organization/subresources/usage/methods/costs)
und [Admin-Zugaenge](https://developers.openai.com/api/docs/guides/admin-apis).
Aktueller Bestand enthaelt keinen solchen Admin-Zugang; die Plattform bietet
die sichere Eingabe. Schluessel niemals im Chat oder Repository hinterlegen.

Neue Migration230300 ergaenzt zwei Tabellen fuer Zugang und unveraenderliche
Kostenstaende. Zusammen mit den beiden bisherigen Migrationen sind es acht neue
Tabellen und zwei nullable Nutzungsattribute. Kostenwerte werden aus originalen
JSON-Zahlen ohne Float-Zwischenschritt uebernommen; Gutschriften bleiben erhalten,
die Gesamtsumme wird erst danach einmal auf Mikro-USD gerundet. Wiederholte
identische Abfragen erzeugen keine doppelten Staende; nach zwischenzeitlich
anderem Anbieterstand wird eine neue Beobachtung festgehalten.

Laufende Monate sind vorlaeufig und nicht abrechenbar. Der bestehende
Anwendungs-Scheduler liest um03:40Europe/Zurich aktuelle und vorherige Monatsstaende;
fehlender/deaktivierter Zugang erzeugt keinen Anbieteraufruf. DEV nutzt seinen
bestehenden Anwendungs-Scheduler; Stage/PROD erhalten ausschliesslich fuer diesen
lesenden Befehl einen separaten Timer. Kein allgemeiner Scheduler und keine
PHPMaker-Konfiguration werden aktiviert. API-Kosten sind projektbezogen; die Fachfunktions-
Aufteilung aus Tokens bleibt ausdruecklich geschaetzt. Bei gemeinsamem Projekt
erfolgt keine behauptete exakte Umgebungsaufteilung anhand von Token-Schaetzungen.

Pro Verein ein dediziertes Anbieterprojekt; bestehender eigener Zugang oder
ClubUnio-Bereitstellung bleibt erhalten. Plattform hinterlegt manuell angelegte
Projekte/Schluessel. Kein globaler Zugang als stiller Ersatz.

Neue Aufrufe speichern Funktionskennung und Akteur, keine Prompts/Inhalte fuer
Abrechnung. Alte Zeilen bleiben als nicht zugeordnete Altnutzung erkennbar.
Token-/Bild-/Suchkosten sind Schaetzungen; laufende Speicherbelegung ist keine
Monatsrechnung. Reservierungen/unklare Aufrufe werden separat ausgewiesen.

Tarifversionen enthalten expliziten Aufschlag, Inklusivbetrag, CHF/USD-Umrechnung
und Kursquelle. Keine geratenen produktiven Preise. Monatsabschluss erst nach
Monatsende mit Anbieterbeleg/SHA256, exaktem Satz abgeschlossener verwalteter
Aufrufe, getrennten Speicherkosten und bestaetigter Umgebungszuordnung. SVS nutzt
genehmigt dasselbe Anbieterprojekt in mehreren Umgebungen: dessen Rechnung darf
nicht je Umgebung vollstaendig weiterverrechnet werden.

Vorschauen sind unveraenderlich, Eigenschluessel und unsichere Reserven bleiben
von automatischer Weiterverrechnung ausgeschlossen. ERPNext nur Operatorzugang,
Kunde und Umgebung gebunden, ausschliesslich docstatus0-Entwurf. Kein Versand,
keine Buchung, Zahlung oder blind wiederholter POST nach unklarer Antwort.
ERPNext-Entwurfsuebertragung bleibt ohne explizite Konfiguration deaktiviert;
Verkaufstarife und Kursquelle muessen vor erster Verrechnung gesetzt werden.
DEV/Stage bleiben an der Pi-Testanbindung, PROD am freigegebenen Operator-ERP.

Azure-Altnutzung ohne Bereitstellungsnachweis wird separat als nicht automatisch
verrechenbar ausgewiesen. Globale oeffentliche FAQ-Hilfe bleibt Plattformaufwand.

## Alter SV-Sissach-Wissensspeicher

Read-only bestaetigt:293/293 Dateien abgeschlossen,0fehlgeschlagen/laufend,
1.998.934Byte. Aktueller PROD-Projektzugang kann bestehenden Index lesen und der
Schluessel stimmt mit der autorisierten Quelle ueberein. Keine neue Indexierung,
kein Datei-Upload, kein Remote-Delete oder Aendern fremder Metadaten.
`TenantAiLegacyStoreMigration` prueft Herkunftshash, Projektzugriff, Dateizaehler,
Mandantenbindung und Revision; wiederholbarer lokaler Eintrag mit Audit.
Private IDs/Schluessel bleiben ausserhalb des Repositorys.

## Releasefolge

Frische native DEV-Kopie mit exakter DDL/Runtime, Erhalt aller Bestandstabellen,
Fach-/Rollen-/HTTP-/DE/EN-Pruefung; danach DEV anwenden und pruefen. Dasselbe fuer
Stage. PROD mit frischer Kopie und Rueckroll-/Wiederholungstest der Indexuebernahme,
exaktem Schema und Runtime im verpflichtenden PROD-Release-Gate versiegeln.
Anwendung nur ueber Owner-Wrapper; Betrieb mit tatsaechlichem App-Benutzer und
ACL/HTTPS pruefen. Normalen PHPMaker-Importer gestoppt lassen.
