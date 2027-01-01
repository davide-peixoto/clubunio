# ClubUnio: fortlaufender Aufbau- und Migrationsplan

## Pendenzen in ERPNext Projects (01.01.2027)

[Board und Ablauf des Chatabgleichs](owner-projects/ROLLOUT.md) für aktive
Plattformadministratoren. Bearbeitung, Kanban, Abnahmen, Termine, Sprints
und Zielreleases sind im Betreiberportal auf PROD verfügbar.

## Produktübersicht im Betreiberportal (01.01.2027)

Auf PROD können aktive Plattformadministratoren Pendenzen, Module,
Entwicklungsstand, Roadmap und Lizenzen auf dem Handy einsehen.
[Bedienung, Datenquellen und Releaseprüfung](CLUBUNIO-PRODUCT-20270101.md)

## Betreiber-Vertrieb vom Lead bis zur Bestätigung aktiv (01.01.2027)

Nur `erp.clubunio.com`, Gesellschaft `Clubunio`: eigene Vertriebsvorgänge,
Aufgaben, Pipeline, 18 DE/EN-Mails, Angebots-PDF und interne Jahrespreisliste.
Persönliche Versandfreigabe; keine automatische Rechnung oder Zahlung.
Frische native ERP-Kopie, Datenerhaltung, verschlüsselte Sicherung und
versiegeltes PROD-Gate geprüft. Drei bestehende Leads und fünf Notizen
erhalten; beide Meta-Formulare und Website-Import weiter aktiv.
Bookings ab 04.01.2027, Terminübernahme ins ERP vorerst manuell. Grafisches
Bookings-Branding durch Microsoft blockiert; Text-CI öffentlich aktualisiert.
[Release-/Migrationsplan und Rückweg](owner-sales/ROLLOUT.md).

## My SV Sissach – Update-Hinweis auf PROD (01.01.2027)

iOS und Android verweisen auf 2.0.2 (58). Keine Datenmigration.
ClubUnio wartet auf den Firmeneintrag und die Produktionsfreigabe.
[Releasebeleg und Tests](CLUBUNIO-SVS-UPDATE-58-20270101.md)

## Pilotformular im CRM-Import ausgeliefert (01.01.2027)

Zusätzlich zum Demoformular wird das neue Pilotformular alle fünf Minuten
abgerufen. Alte Importkennungen und bestehende Kontakte/Notizen erhalten;
getrennte Feldzuordnungen und DE/EN-Pilotnotizen. 15 Offline-Checks,
isolierte native ERP-Kopie und Live-Wiederholung bestanden. Gate-Release
`49fe4a313b724c1c81bf95ee0c7ea9a7`, keine Schema-/Vereinsdatenmigration.
[Migrationsplan, Beleg, Sicherung und Rückweg](meta-leads/PILOT-ROLLOUT.md).

## Meta-Demo-Anfragen im Betreiber-CRM ausgeliefert (31.12.2026)

Auf die eigene Seite und das Demo-Formular begrenzter Import alle fünf Minuten.
Zwei vorhandene Kontakte wiederverwendet; 13 Offline-Checks, native ERP-Kopie
und PROD-Gate bestanden. Keine PostgreSQL-DDL oder Vereinsdatenmigration.
Verschlüsselte lokale und Offsite-Sicherung sowie Token-Erneuerungsprüfung.
[Release, Bestandsabnahme und Rückweg](meta-leads/README.md).


## 31.12.2026 – [Mitglieder im eigenen Ressort](CLUBUNIO-LEAD-DIRECTORY-20261231.md)

DEV, Stage und PROD zeigen technischen Leitern in der App auch Spieler und
Staff ihrer aktuellen Mannschaften. Bestehende Dossierrechte bleiben
unverändert. Keine Datenmigration. PROD-Gate `87058ccf69fe4f9e8a9b939804d27a51`.

## 30.12.2026 – [Spielerrechnungen im Ressort](CLUBUNIO-LEAD-INVOICES-20261230.md)

DEV, Stage und PROD aktualisiert. Technische Leiter können in der bestehenden
App Rechnungen der aktuellen Saison für Spieler im eigenen Ressort lesen.
Keine Zahlungsrechte und keine Datenmigration. PROD-Gate `ea3659e868074e679032df3a7706c45a`.

## Website: Vereinsgrössen und Angebotsformular (26.12.2026)

DE/EN-Angebote und Formular berücksichtigen bis 50, 150, 500 und 1’000
Mitglieder. Standardumfang und individuelle Erweiterungen klarer beschrieben;
Signage-Hardware und externe Gebühren ausgewiesen. Keine öffentlichen Preise.
Bestehender Anfrageversand, CRM, Spamprüfung und Rechtsseiten erhalten.
[Umsetzung und Releasebeleg](CLUBUNIO-WEBSITE-OFFER-20261226.md).

**Produktplanung vom 28.12.2026** · [Roadmap und 29 Modulkonzepte](CLUBUNIO-PRODUKTROADMAP.md)
· [Filter- und Druckansicht](CLUBUNIO-PRODUKTROADMAP.html)

Die vier Etappen ordnen die bestehenden Arbeitspakete nach Vereinsablauf.
Die Modulkonzepte beschreiben Funktionsumfang, Rollen, Abhängigkeiten und
Abnahme. Zum ERPNext-Pilot gilt der aktualisierte Stage-Stand im Produktplan.
Die folgenden Einträge dokumentieren Fachaufträge und Releasehistorie.

## Plattformmandant und Vereine · Support, Wissen, Studio und Shop (26.12.2026)

[Umsetzungsplan mit Verantwortlichkeiten und Abnahmekriterien](CLUBUNIO-PLATTFORM-VEREINE-PLAN.md) ·
[Einrichtung und Prüfergebnisse auf DEV und Stage](CLUBUNIO-SUPPORT-KB-PILOT.md)

Die ersten zwei Arbeitspakete starten parallel zum Finanzpilot. Die Kästchen gelten
für die vollständige Abnahme beider Umgebungen. Betreiber-ERP und Vereinsbuchhaltung
bleiben getrennt. Für den Support braucht der Verein kein eigenes ERP.

- [x] **Erster Einrichtungsschritt.** Beide Betreiber-APIs lesend geprüft, gemeinsamen
  ERP-Katalog mit 13 Kategorien und vier Prioritäten ergänzt und je Instanz
  zwei interne Artikelentwürfe (DE/EN) mit Sichtprüfung hinterlegt.
- [x] **Zweiter Einrichtungsschritt.** [Fallrechte, Dashboard und interne SLA-Ziele](CLUBUNIO-SUPPORT-KB-ACCESS-20261226.md)
  auf DEV und Stage eingerichtet. Beide Wiki-Bestände über die bestehende
  Keycloak-Plattformanmeldung lesbar. Bearbeitung vorgemerkt, Freigabe offen.
- [x] **Dritter Einrichtungsschritt.** [SV Sissach auf DEV und Stage](CLUBUNIO-SUPPORT-SVS-20261226.md)
  mit getrennten Betreiberkunden verbunden. Je ein Testfall wurde eskaliert,
  von getrennten Testpersonen beantwortet und freigegeben, in der Geschäftsstelle
  geprüft und abgeschlossen. Die beiden Worker verarbeiten
  Aufträge. Die Plattformredaktion kann Wiki-Entwürfe in DE und EN speichern.
- [ ] **SUP-01/02 · ERPNext Support.** Persönliche Supportrolle, Stellvertretung
  und Antwortvorlagen einrichten. Rechte für Bearbeitung und Veröffentlichung trennen.
  Den Ablauf mit den persönlich zugeordneten Konten abnehmen.
- [ ] **KB-01/02 · Knowledge Base.** Frappe Wiki als zentrale Redaktion prüfen.
  Interne und freigegebene Anleitungen mit getrennten Rechten in DE/EN erproben.
- [ ] **SUP-03/04 · Servicequalität.** Reaktionszeiten mit echten Freigabeereignissen
  im Test abgleichen. Zuweisungsregeln und Support-Dashboard abnehmen.
- [ ] **KB-03/04 · Veröffentlichung.** Bestehende Hilfe schrittweise anbinden,
  Entzug und Ausfall prüfen. Erst danach Quellen für den KI-Assistenten freigeben.
- [ ] **LC-01–03 · Low-Code und No-Code.** Intern mit Onboarding beginnen.
  Vereinsvorlagen für Formulare, Genehmigungen und Auswertungen unter dem
  Arbeitstitel «ClubUnio Studio» mit zwei getrennten Vereinen prüfen.
- [ ] **SHOP-01–03 · Vereinsshop.** Frappe Webshop auf DEV erproben, SV Sissach
  auf Stage als Pilot vorsehen. Freigabe je Verein erst nach Abnahme von Lager,
  Kasse, Zahlweg und Rückgabe mit ERP P8, B4 und Integration P1–P6.
- [ ] **SHOP-04 · Betreiber-Shop.** Später separat über Leistungen, Abonnemente,
  Zusatzmodule und deren Freischaltung entscheiden.

## Ausbau für Vereine und ihre Partner (28.12.2026)

Die Vorschläge aus dem Vergleich mit Fairgate und ClubDesk erweitern bestehende Pakete.
Die verlinkten Konzepte enthalten Funktionsumfang und Abnahmefälle. Alle Erweiterungen sind geplant.

| Etappe | Arbeitspakete | Ergänzung |
| --- | --- | --- |
| 1 | ERP P4–P7, F2, Integration P1–P6 | [Abacus und Infoniqa](CLUBUNIO-PRODUKTROADMAP.md#modul-4) und [eBill mit Versandalternativen](CLUBUNIO-PRODUKTROADMAP.md#modul-5) vorbereiten. Bestehendes CAMT verwenden. |
| 2 | A2, A1, Q4, KI-04 | [Kalenderabos](CLUBUNIO-PRODUKTROADMAP.md#modul-15) vorziehen und [DE/EN-Dokumentvorlagen](CLUBUNIO-PRODUKTROADMAP.md#modul-16) abnehmen. |
| 2–3 | B3, S3, H1, M3, W3 | [Öffentliche Reservationen und Zutritt](CLUBUNIO-PRODUKTROADMAP.md#modul-12) sowie [QR-Ticketverkauf](CLUBUNIO-PRODUKTROADMAP.md#modul-14) erst nach Zahlwegabnahme kostenpflichtig freigeben. |
| 3 | Integration P3–P6, F2, SHOP-03 | [Spenden und Zahlungsabgleich](CLUBUNIO-PRODUKTROADMAP.md#modul-19) auf der vorhandenen PROD-Infrastruktur aufbauen. Livefreigabe je Zahlart bleibt offen. |
| 3 | B1/B2, W1–W4, LC-02/03 | [Sponsoring und Werbeflächen](CLUBUNIO-PRODUKTROADMAP.md#modul-20) mit CRM, ERP und [Website-Baukasten](CLUBUNIO-PRODUKTROADMAP.md#modul-22) ergänzen. CMS-Pakete weiterführen. |
| 4 | Q1/Q3, LC-01, B4 | [Einrichtungsprofile](CLUBUNIO-PRODUKTROADMAP.md#modul-25) und [Kursnachweise](CLUBUNIO-PRODUKTROADMAP.md#modul-26) mit dem gemeinsamen Lizenzregister prüfen. |

## Modul 28 · [Verbandsanbindungen, Lizenzen und Qualifikationen](CLUBUNIO-PRODUKTROADMAP.md#modul-28)

Vereine und ihre Partner bleiben die Zielgruppe. Keine zentrale Dachverbandsverwaltung. VA-01–04 mit S1–S3 und JS-03 in Etappe 2, VA-05/06 mit F1/F2 und B1 in Etappe 3.

- [ ] **VA-01 · Partner und Mandat.** V3 M1 B1 · Verein, Regional- oder Landesverband und Partner mit externer Kennung verbinden. Funktionen, Delegierte, Laufzeit, Zweck, Datenfelder und Widerruf je Beziehung festlegen.
- [ ] **VA-02 · Lizenzen und Qualifikationen.** S1 M1 JS-03 · Ein gemeinsames Register für Spieler- und Trainerlizenzen, Diplome, Anerkennungen und Weiterbildung mit Quelle, Beleg, Gültigkeit und Prüfstatus nutzen. Module 10, 26 und 27 referenzieren denselben Nachweis.
- [ ] **VA-03 · Fristen und Verlängerung.** V1 A2 KI-04 · Ablauf etwa 60 Tage vorher melden, fehlende Belege anfordern und Verlängerung verfolgen. KI darf einen Erinnerungstext entwerfen.
- [ ] **VA-04 · Meldungen und Spielpläne.** S2 S3 A2 · Bestehende SFV-Spielpläne nutzen. Meldelisten, Resultate und Mutationen mit Vorschau, Differenzen und Quittung je Verband über freigegebene Formate oder Schnittstellen austauschen.
- [ ] **VA-05 · Beiträge und Abrechnung.** F1 F2 · Mitgliedschaft, Saison, Lizenzgebühren und Verbandsbeiträge je Team abstimmen. Eingangsrechnung und Kostenstelle in ERPNext zuordnen.
- [ ] **VA-06 · Partneraustausch.** B1 A1 V3 · Freigegebene Dokumente, Nachrichten und aggregierte Saisonberichte über das Partnerportal teilen. Frappe Insights optional prüfen.

## Modul 29 · [ClubUnio Automation mit Frappe Flow](CLUBUNIO-PRODUKTROADMAP.md#modul-29)

KI-01–10 und Studio LC-01–03 wiederverwenden. Ollama lokal, OpenAI nur bei expliziter Freigabe. Keine automatische Ausweichroute aus dem Lokalmodus.

- [ ] **FLOW-01 · Bestand prüfen.** Etappe 1 · KI-01 LC-01. Je Site Frappe-Version, Verfügbarkeit von Frappe Flow (Beta), Automation Flow, ERPNext Workflows und gemeinsamem Flow-Server erfassen.
- [ ] **FLOW-02 · Lokaler DEV-Pilot.** Etappe 1 · KI-02/03. Ollama über kompatiblen Endpunkt mit synthetischen DE/EN-Fällen testen.
- [ ] **FLOW-03 · Hybride KI.** Etappe 1 · KI-01/06/07. Bestehendes ClubUnio-Gateway erzwingen.
- [ ] **FLOW-04 · Mandanten und Rollen.** Etappe 1 · V3 Q2 KB-03/04. Quellen vor Abruf nach Verein und Rolle filtern.
- [ ] **FLOW-05 · Kontrollierte Werkzeuge.** Etappe 1 · KI-08/09. Nur benannte ClubUnio-API-Aktionen mit validierten Parametern, Mandat und eindeutiger Vorgangs-ID zulassen.
- [ ] **FLOW-06 · Finanzen und Rechnungen.** Etappe 2 · F1 F2 M3. Fehlende Belege und Abweichungen erklären, Beitragsrechnung entwerfen, bei Budgetüberschreitung zweite Freigabe verlangen.
- [ ] **FLOW-07 · Visueller Editor.** Etappe 2 · LC-01–03. In ClubUnio Studio Auslöser, Zeitplan, Bedingungen, Rollen, mehrstufige Freigaben, Fristen und Fehlerpfad konfigurieren.
- [ ] **FLOW-08 · Vereinsvorlagen.** Etappe 2 · M1–M3 V2 V3. Aufnahme mit Begrüssungs- und Beitragsentwurf, Austritt mit Materialrückgabe und Rechteprüfung sowie überfällige Beschlüsse mit Wiedervorlage abbilden.
- [ ] **FLOW-09 · Partner und Beschaffung.** Etappe 3 · B1–B3 ERP P8. Sponsorvertrag 90 Tage vor Ende vorlegen.
- [ ] **FLOW-10 · Sport, Vorstand und J+S.** Etappe 3 · S1–S3 V2 VA-03 JS-07/10. Bei Spielverschiebung Platz, Bus und Kamera prüfen, bei Lizenzablauf erinnern und offene Beschlüsse zusammenfassen.
- [ ] **FLOW-11 · Betrieb und Qualität.** Ab Etappe 1 · KI-07 Q2. Laufprotokoll ohne Personendaten mit Vorlage, Version, Ergebnis, Freigabe, Laufzeit, Kosten und Fehlergrund führen.
- [ ] **FLOW-12 · Pilot und Freigabe.** Etappe 3, Ausbau in 4 · KI-10 Q2 Q3. Nach DEV zwei isolierte Stage-Vereine, manipulierte Eingaben, Ausfall, Wiederanlauf und Doppelereignis prüfen.

## Modul 27 · J+S und NDS

[Modulkonzept mit Prüffällen](CLUBUNIO-PRODUKTROADMAP.md#modul-27) ·
[BASPO-Anfrage und Entscheidungsweg](CLUBUNIO-JS-BASPO-ANFRAGE.md)

- [x] **JS-11 · Datenrichtungen geklärt.** BASPO, Ticket JS-106084 vom 28.12.2026. Die Standard-API liefert ausschliesslich Daten aus der NDS zur Kaderbildung für J+S- und esa-Partnerorganisationen mit gültigem Vertrag. Rückfragen zu direkter Partnerschaft, Dienstleisterrolle, Vereinsautorisierung, künftiger Jugendausbildung und Pilotprojekten versandt. Antwort darauf ausstehend.
- [ ] **JS-11 · Nachverfolgung.** Zulassung und Dienstleisterrolle nach schriftlicher Antwort bewerten. CSV unabhängig umsetzen.
- [ ] **JS-01 · Personen.** M1/M2 mit NDS-Identifikation und eigener Exportberechtigung verbinden.
- [ ] **JS-02 · Kurse und Lager.** S1 mit Angeboten, Nutzergruppe, Zeiträumen und führendem System verknüpfen.
- [ ] **JS-03 · Leitende.** Anerkennungen, Fortbildungen und Fristen an Vereinsfunktionen binden.
- [ ] **JS-04 · Aktivitäten.** S1/S2 für Training, Trainingstag und Wettkampf mit Absagen und Verschiebungen nutzen.
- [ ] **JS-05 · Anwesenheiten.** Effektive Präsenz von Leitenden und Teilnehmenden separat bestätigen.
- [ ] **JS-06 · CSV.** Offizielle Vorlagen für Personen, Kursaktivitäten und AWK in dieser Reihenfolge prüfen. Kaderbildung separat behandeln.
- [ ] **JS-07 · Abschluss.** Keine parallele Pflege. Ersetzende Importe nur vollständig und nach Abschluss vorbereiten. Vorschau, Warnung, Coach-Freigabe, geschützter Download und manuelle Importbestätigung vorsehen.
- [ ] **JS-08 · Cockpit.** V1 um Vollständigkeit, Anerkennungen und Exportstatus ergänzen.
- [ ] **JS-09 · Förderbeiträge.** Prognose, Zusprache und Zahlung über F1/F2 und ERPNext-CAMT getrennt auswerten.
- [ ] **JS-10 · Reglementshilfe.** KI-05/06 mit Quellen ohne Personendaten einsetzen.
- [ ] **JS-12 · API gesperrt.** Nur optionaler Lesezugriff auf die Kaderbildung nach schriftlicher Zulassung, gültigem Vertrag und geklärtem Mandat. Umfang, Widerruf und Wiederholung in der Abnahmeumgebung testen. Keine API für Jugendausbildung und keine Schreibzugriffe auf die NDS. Der Coach lädt die offiziellen CSV-Dateien manuell in der NDS hoch.

JS-01 bis JS-08 gehören zur zweiten Etappe. JS-09/10 folgen nach fachlicher Abnahme. Keine Aktivierung oder NDS-Datenübertragung.

## Keycloak-Standardmaske mit Vereinsdesign (25.12.2026)

Alle neun Login-Clients auf DEV, Stage und PROD nutzen die helle Keycloak-Maske mit ClubUnio- oder SV-Sissach-Design. Glassy bleibt je Client auswählbar. 18 DE/EN-Formularprüfungen, keine Fachmigration. [Release, Abnahme und Rückweg](CLUBUNIO-KEYCLOAK-STANDARD-20261225.md).

## Keycloak-Favicon ClubUnio (25.12.2026)

ClubUnio-Signet im gemeinsamen Login-Parent ausgeliefert; sechs geerbte
Login-URLs oeffentlich SHA-geprueft. PROD-Gate370 Checks, kein Schema-/
Datenwechsel oder Neustart; gezielte Gzip-Iconcaches erneuert.
[Abnahme, Release und Rueckweg](CLUBUNIO-KEYCLOAK-FAVICON-20261225.md).

## Vereinsalltag, ERP und hybride KI (25.12.2026)

Diese Ergänzung konkretisiert die [Pakete aus dem CluFo-Vergleich](#lücken-aus-dem-clufo-vergleich-24122026).
ERP P0–P8, Integration P0–P6 und Website W1–W4 behalten Reihenfolge,
Freigaben und Abnahmekriterien. Die Kürzel unten kennzeichnen zusätzliche
Aufgaben innerhalb dieser Arbeiten. Der [Funktionskatalog](CLUBUNIO-FUNKTIONSKATALOG.md)
trennt produktive Funktionen, Pilot, Betreiberwerkzeuge und Optionen.

### Reihenfolge und Zuständigkeiten

| Etappe | Ergebnis für den Verein | Voraussetzungen |
| --- | --- | --- |
| 1 · Grundlagen | Finanzpilot, Cockpit, Mitgliederdaten und lokaler KI-Vergleich | ERP P0–P7 fortführen. V1, M1, Q1 und KI-01 bis KI-03 können parallel mit Testdaten starten. |
| 2 · Ehrenamt und Sport | Mitgliederprozesse, Helferkonto, Saisonwechsel, Vorstand und mobile Schnellaktionen | M2–M3, V2–V3, H1, S1–S3 und A1 auf Rollen, Terminen und Freigaben aufbauen. KI-04 bis KI-07 getrennt prüfen. |
| 3 · Einnahmen und Kommunikation | Sponsoring, CMS, Onlinezahlungen, Clubhaus, Budget und Assistenten | B1–B3, F1–F2, A2 und KI-08 bis KI-09 je freigegebener Schnittstelle abnehmen. Keine Abhängigkeit der Kernabläufe von KI. |
| 4 · Ausbau nach Bedarf | Shop, Portal, Ausbildung, weitere Sprachen und skalierbarer Betrieb | B4, A3, Q2–Q4 und KI-10 anhand von Pilotbedarf, Kosten und Betriebsabnahme entscheiden. |

Die Etappen geben die empfohlene Reihenfolge der Erweiterungen an.
Laufende Pilot-, Sprach-, Qualitäts- und Integrationsarbeiten laufen weiter.

### Vereinsführung und Administration

- [ ] **V1 · Vereinscockpit und Frühwarnungen.** [Mein Verein und Freigabezentrale](CLUBUNIO-PERSONAL-WORKFLOWS.md)
  mit Dashboard und [Arbeitsliste](CLUBUNIO-WORK-HUB.md) verbinden. Pro Rolle
  fehlende Trainer, ablaufende Qualifikationen und Verträge, offene Beiträge,
  Spesen, unbesetzte Schichten und Platzkonflikte anzeigen. Jede Zahl führt
  zur gleich gefilterten, berechtigten Liste mit Datenstand und Zuständigkeit.
  Schwellen je Verein pflegen und doppelte Erinnerungen verhindern.
- [ ] **V2 · Vorstand, Jahresplan und Generalversammlung.** Wiederkehrende
  Pflichten, Einladungen, Traktanden, Anwesenheit und Protokolle verbinden.
  Aus einem Beschluss eine Pendenz mit Frist, Zuständigkeit und Nachweis bilden.
  Stimmrecht und Quorum nach Vereinsreglement prüfen. Offene und geheime
  Abstimmungen getrennt abnehmen, Doppelstimmen ausschliessen und das
  Ergebnis ohne Offenlegung geheimer Einzelstimmen protokollieren.
- [ ] **V3 · Stellvertretung und Amtsübergabe.** Dauer und Umfang je Aufgabe
  festlegen. Übergabemappe mit offenen Beschlüssen, Dokumentlinks, Terminen
  und Verträgen erzeugen. Bei Widerruf oder Fristende auch Sitzungen,
  Hintergrundaufträge und verknüpfte Systeme prüfen. Kein Zugang über
  frühere Rollen oder fremde Dossiers. Änderungen nachvollziehbar halten.

### Aufnahme, Familie und Mitgliedschaft

- [ ] **M1 · Datenqualität und Warteliste.** Bestehende Dublettenprüfung,
  Warteliste und Probetrainings um Vollständigkeit pro Dossier, jährliche
  Datenbestätigung, Fristen und Nachfassen bei Trainern und Interessenten
  ergänzen. Bei freien Plätzen passende Kandidaten mit nachvollziehbarer
  Reihenfolge vorschlagen. Zwei Zusagen dürfen keinen Platz doppelt belegen.
- [ ] **M2 · Eintritt bis Austritt.** Dokumente, Einwilligungen, Aufnahme,
  Teamzuordnung, Willkommensnachricht und Beitrag verknüpfen. Pausen,
  Wiedereintritt und Kündigung mit Stichtag vorsehen. Bei Austritt
  Material, Schlüssel, offene Beträge und Zugriffsende abarbeiten.
  Wiederholung erzeugt keine zweite Rechnung oder Nachricht. U18-Rechte
  und mehrere gesetzliche Vertretungen in jedem Übergang prüfen.
- [ ] **M3 · Familien und Bindung.** Familienrabatte und Sammelrechnung
  über Beitragsregeln und ERP P4 abbilden. Bei getrennten Zahlungspflichten
  getrennt abrechnen. Empfänger, Einzelsummen, Rundung und Gutschrift prüfen.
  Jubiläen und Ehrungen vorbereiten, freiwillige Austrittsgründe nur
  ausreichend aggregiert nach Saison, Altersgruppe und Mannschaft auswerten.

### Sport und Ehrenamt

- [ ] **S1 · Saisonwechsel.** Den [Saisonassistenten](CLUBUNIO-SEASON-PLANNING.md)
  erweitern. Kader über mehrere Saisons, Alterswechsel, Teamkapazität,
  Trainerverfügbarkeit und Diplomablauf prüfen. Plätze, Garderoben und
  Material vorschlagen, Beiträge und Mannschaftsbudgets als Vorschau zeigen.
  Änderungen und Konflikte vor Bestätigung darstellen. Erst danach Eltern
  und Mitglieder informieren. Probelauf und Wiederholung ohne Doppelanlagen.
- [ ] **S2 · Sportliche Entwicklung.** Entwicklungsziele, Gespräche und
  Trainerbeurteilungen mit eigenen Leserechten und Aufbewahrungsfristen
  führen. Aus [Teamplanung](CLUBUNIO-TEAM-PLANNING.md) und SFV-Daten
  Aufgebot, Positionen, Einsatzminuten, Spielstatistik und Schiedsrichter-
  zuteilung ableiten. Verschiebung, Absage und Korrektur nachvollziehen.
  Interne Beurteilungen aus öffentlichen Spielberichten ausschliessen.
- [ ] **S3 · Auswärtsfahrten.** Treffpunkt und Abfahrtszeit vorschlagen,
  Busse und Fahrgemeinschaften mit Fahrerzusage und freien Plätzen verbinden.
  Bei Ausfall neu zuteilen. U18-Freigaben, Sichtbarkeit der Treffpunkte,
  Absage und Benachrichtigung nur betroffener Personen prüfen.
- [ ] **H1 · Persönliches Helferkonto.** Das bestehende Paket Helfereinsätze
  um Sollstunden je Person oder Familie, QR-An- und Abmeldung, Ersatzsuche,
  Schichttausch, Einsatzfreigabe und dokumentierte Stundenübertragung
  ergänzen. Jahresauszug, Dank und Anerkennungen vorbereiten. Ersatzbeitrag
  nur gemäss Reglement und nach Freigabe an die Beitragsverwaltung übergeben.
  Doppel-Scan, vergessene Abmeldung, Familienwechsel und Korrektur testen.
  Die Schichtplanung berücksichtigt Qualifikation, Verfügbarkeit und
  Überschneidungen regelbasiert und bleibt manuell korrigierbar.

### Finanzen, Sponsoring und ERP-Erweiterungen

- [ ] **F1 · Mannschaftskasse und Budget.** ERP P4/P6 um Team- und
  Anlasssicht mit Kostenstelle, Budget, Istwert, offenen Verpflichtungen
  und verfügbarem Rest ergänzen. Vor Spesenfreigabe warnen. Testfall
  mit CHF 5’000 Budget, CHF 3’550 gebucht und CHF 300 offen ergibt CHF 1’150
  verfügbar. Beim Buchen der CHF 300 bleibt der Rest unverändert.
  Trainer sehen nur eigene Teams. Revision kann zum Beleg springen.
- [ ] **F2 · Kassierabläufe.** CAMT bleibt in ERPNext. Die bestehende
  ONFUSE-Zuordnung aus ERP P0/P4/P5 mit Korrektur, Doppelimport und
  Mahnstopp nach Zahlung abnehmen. Überfälligkeit, Rabatte, Fälligkeiten
  und Vorjahresvergleich im Fachsystem berechnen. Keine KI-Buchung.
  TWINT, Karten, Spenden und Erstattungen bleiben bei Integration P3–P6.
- [ ] **B1 · Sponsorenportal.** Das Sponsoringpaket mit Frappe CRM und
  ERPNext um getrennte Partnerzugänge für Verträge, Rechnungen, Logos,
  Werbeflächen, Leistungsnachweise, Reichweite, Einladungen und Verlängerungen
  ergänzen. Ein Sponsor kann weder andere Partner noch interne Gesprächsnotizen
  sehen. Betreiber-CRM bleibt separat. Angebotsdaten bis zur Rechnung prüfen.
- [ ] **B2 · Veröffentlichung.** Eine Freigabe mit Gültigkeit und erlaubten
  Kanälen für W1–W4, App, Signage, Spielankündigungen, Mannschaftsseiten,
  Matchprogramme und Social-Media-Vorlagen verwenden. Nach Ablauf oder
  Widerruf dynamische Anzeigen und Cache entfernen, geplante Beiträge stoppen
  und bereits verteilte Medien zur manuellen Nachbearbeitung ausweisen.
- [ ] **B3 · Clubhaus und Infrastruktur.** ERP P8 mit Einkauf, Lieferanten,
  Lager, POS, Clubhausbestellung, Gutschein und Turnierprojekt verbinden.
  Materialausgabe vom Verkauf trennen. Schichtabschluss, Retouren,
  Nachbestellung und Projektergebnis abstimmen. Fahrzeuge und Geräte über
  ERPNext Assets mit Wartungsfristen, Ausfallzeiten und Kosten führen.
- [ ] **B4 · Zusatz-Apps nach Bedarf.** Frappe Webshop für Fanartikel mit
  Bestand, Abholung, Versand und Rückgabe testen. Frappe Learning für
  Trainerausbildung, Wiki für Handbücher, Insights für fehlende Auswertungen
  und HR für Angestellte prüfen. Je App vorhandene Funktionen, führendes
  System, Rechte, Lizenz, Kompatibilität, Betriebskosten und Rückweg dokumentieren.
  Schweizer Lohnabrechnung und freiwillige Helferstunden getrennt beurteilen.

### Mobile App und Kommunikation

- [ ] **A1 · Alltag.** [App](CLUBUNIO-MOBILE.md) um rollenbezogene Startseite,
  Pendenzen, Schnellaktionen und Familienübersicht aller berechtigten Kinder
  erweitern. Vereinswechsel mit eigener Auswahl und getrenntem Cache prüfen.
  Ausgewählte Termine befristet offline anzeigen. Bei Abmeldung löschen,
  nach Rechteentzug bei nächster Verbindung sperren. Widgets ohne sensible
  Details auf dem Sperrbildschirm testen.
- [ ] **A2 · Kalender und Aktionen.** [ICS-Export](CLUBUNIO-CALENDAR.md) um
  widerrufbare Abonnements für Apple, Google und Outlook ergänzen. Verschiebung,
  Zeitzone, Absage und Widerruf prüfen. Fahrgemeinschaft, Helferkonto,
  Teambudget, Mitgliedervorteile, Gutscheine und Clubhausbestellung an
  S3, H1, F1 und B3 anbinden. Rechte bei jeder Aktion neu prüfen.
- [ ] **A3 · Matchcenter und Shop.** Spielstand, Ereignisse, Korrektur und
  Spielende aus bestätigten Angaben übernehmen. Bei Netzausfall letzten
  Datenstand zeigen. Für öffentliche Anzeige Publikationsrechte prüfen.
  Shop und Partnerportal über B1/B4 anbinden. App-Build und Verteilung
  gesondert je Plattform und Verein abnehmen.

### Hybride KI mit Ollama und OpenAI

Grundlage sind die [13 KI-Berechtigungsbereiche](CLUBUNIO-AI-PLATFORM-20261210.md),
der [Assistent](CLUBUNIO-ASSISTANT.md), die [Modellregeln](CLUBUNIO-OPENAI-MODELS.md)
und der [bestehende Vergleichstest](CLUBUNIO-ASSISTANT-BENCHMARK.md).
Das KI-Labor ist ein Versuchsaufbau. Es gibt keine Freigabe für Vereinsdaten
im Labor, einen produktiven Ollama-Dienst oder neue externe Aufrufe.

- [ ] **KI-01 · Gemeinsame Schnittstelle.** Bestehende OpenAI-Aufrufe
  einschliesslich Chat, Belegen, Training, Support, Bildern und Wissenssuche
  inventarisieren. Über das bestehende Gateway je Aufgabe Fähigkeiten,
  Modellversion, Eingabegrenze, Zeitlimit, Ergebnisformat, Fehler und Verbrauch
  vereinheitlichen. Bestehende Freigaben, Kostenlimits und Notstopps erhalten.
  Vertragsprüfungen mit simulierten Antworten beider Anbieter durchführen.
- [ ] **KI-02 · Ollama in DEV erproben.** Nur synthetische Daten verwenden.
  Lokale Modelle Qwen 3.5, Gemma 4 und TranslateGemma getrennt prüfen.
  Keine öffentliche Ollama-Schnittstelle. Bei getrennten Rechnern zuerst
  geschützten, authentifizierten Zugriff entwerfen. Cloudzugriff unterbinden.
  Kaltstart, GPU-Speicher, Parallelbetrieb, Kontextüberlauf, Abbruch und
  Dienststillstand testen. Vor KI-06 nur isolierte Tests ohne Vereinsverkehr.
- [ ] **KI-03 · Qualität vergleichen.** Pro Aufgabe dieselben synthetischen
  DE/EN-Fälle und erwarteten Ergebnisse für beide Anbieter versionieren.
  Namen, Uhrzeiten, Treffpunkte, Beträge, Formate und Quellen prüfen.
  Mehrdeutige Importfelder technisch sperren. Regeln und Synonyme zuerst,
  KI nur für ungeklärte Vorschläge. Testgrenzen vorab je Aufgabe festlegen.
  Reale Providervergleiche separat von der vollständigen Offline-Suite halten.
- [ ] **KI-04 · Textfunktionen.** Übersetzung, Korrektur, Kürzen,
  Tonfall, E-Mail-, Newsletter-, Protokoll- und Social-Media-Entwürfe
  lokal vergleichen. Platzhalter und Zahlen erhalten, Original und Vorschau
  nebeneinander zeigen. Bei Ausfall Original erhalten. Keine automatische
  Änderung gespeicherter Freitexte, Veröffentlichung oder Zustellung.
- [ ] **KI-05 · Vereinswissen und RAG.** Lokale Texteinbettungen und Suche
  für Statuten, Spesenregeln, Trainingsunterlagen, Ausbildung, Protokolle,
  Sponsoring, Wiki und Hilfe erproben. Zugriffsrechte vor Suche und Ausgabe
  prüfen. Quelle, Version und Fundstelle anzeigen, bei fehlendem Beleg
  Rückfrage stellen. Dokumente als Daten behandeln. Löschung, Rechteentzug,
  veraltete Fassungen und Trennung zweier Vereine inklusive Cache testen.
- [ ] **KI-06 · Auswahl und Datenschutz.** Pro Verein, Funktion, Rolle und
  Datenkategorie die Modi aus, nur lokal, nur OpenAI oder hybrid vorsehen.
  Plattformvorgaben, Fachrechte, Anbieterfreigabe und Monatslimit vor jedem
  Aufruf prüfen, auch bei Wiederholung und Hintergrundaufträgen. Im lokalen
  Modus dürfen weder Texte noch Einbettungen, Werkzeuge oder Protokolle an
  externe KI-Dienste gehen. Ausfalltest muss null externe Aufrufe ergeben.
  Hybrid darf nur ausdrücklich zugelassene Aufgaben und minimierte Daten
  weitergeben. Bei fehlender Erlaubnis abbrechen und manuelle Arbeit anbieten.
- [ ] **KI-07 · Messung und Kosten.** Je Funktion und Modell Trefferquote,
  manuelle Korrekturen, Antwortzeit inklusive 95. Perzentil, Ausfallquote
  und Kosten je akzeptiertem Ergebnis vergleichen. Lokalen Strom, Hardware
  und Betreuung separat von OpenAI-Istkosten ausweisen. Keine Doppelverrechnung.
  70–80 % lokale Bearbeitung einfacher Anfragen als Hypothese messen.
  Nur Aufgaben mit bestandener Qualitäts- und Rechteprüfung umstellen.
- [ ] **KI-08 · Rollenassistenten.** Präsident für Monatsberichte und
  Sitzungen, Kassier für Finanzabweichungen, Sportchef für Kader und
  Trainerbedarf, Trainer für Trainings und Präsenz, Sekretariat für Anfragen
  und Dokumente, Sponsoring für Angebote, Clubhaus für Menüs und Einkauf,
  Platzwart für Konflikte sowie Marketing für Spielberichte vorsehen.
  Support und Trainingsplanung mit Quellen testen. Für OCR, Rechnungsanalyse,
  Bildgenerierung und komplexe Aufgaben zunächst freigegebene OpenAI-Wege
  beibehalten. Bei lokaler Vorgabe bleiben nicht verfügbare Aufgaben gesperrt.
- [ ] **KI-09 · Kontrollierte Werkzeuge.** Berechtigte Leseaktionen über
  ClubUnio-API und ERP-Verträge anbieten. Fragen nach offenen Beiträgen,
  Teamkosten, Vorjahresvergleich, auslaufenden Sponsorenverträgen und freien
  Bussen gegen bekannte Ergebnisse testen. Fachsysteme berechnen Beträge,
  Zuteilungen und Konflikte. KI erläutert Ergebnisse mit Stichtag und Beleg.
  Keine freien Datenbankbefehle oder eigenständigen Buchungen. Änderungen
  nur als Vorschlag mit bewusster Bestätigung und erneuter Rechteprüfung
  im Fachprozess. Entzogene Rollen und fremde Vereine müssen scheitern.
- [ ] **KI-10 · Betriebsentscheid.** Erst nach KI-03, KI-06 und KI-07
  getrennten Serverbetrieb, Kapazität, Warteschlangen, Überwachung, Updates,
  Löschung, Wiederanlauf und Rückkehr zur bisherigen Konfiguration prüfen.
  Private, Hybrid und Premium als mögliche Angebote kalkulieren. Hostingort
  und Datenwege belegen, Schweizer Hosting nur nach nachgewiesener Einrichtung
  ausweisen. Keine automatische Anbieterumschaltung bei Störungen.

### Qualität, Betrieb und Einführung

- [ ] **Q1 · Bedienung und Leistung.** [Bestehende Messungen](CLUBUNIO-PERFORMANCE-ACCEPTANCE.md)
  je Kernablauf um Klickzahl, Ladezeit, langsame Abfragen und Fehlerquote
  ergänzen. Rollenmenüs, Schnellaktionen, Tabellen, Filter, Exporte und
  kontextbezogene Hilfe vereinheitlichen. Desktop und Mobilgerät mit
  Tastatur, Fokusführung, Vergrösserung und Screenreader prüfen.
- [ ] **Q2 · Zuverlässigkeit.** Warteschlangen, fehlgeschlagene Integrationen
  und Datenqualität je Verein anzeigen. Wiederholung ohne Doppelverarbeitung
  prüfen. Wiederherstellung eines einzelnen Vereins mit Dokumenten, Rechten,
  ERP und Suchindex isoliert nachweisen. [API](CLUBUNIO-API.md) versionieren,
  ältere App-Versionen testen und durchgängige Tests über Anmeldung, Team,
  Beiträge, Spesen, Kasse und Auswertungen ergänzen.
- [ ] **Q3 · Einführung.** [Bestehendes Einrichtungscockpit](CLUBUNIO-PLATFORM-ONBOARDING.md)
  um geführte Schritte für Vereinsdaten, Design, Rollen, Import, Mannschaften,
  Finanzen, Integrationen, App und Abnahme ergänzen. Fortschritt speichern.
  Unterbrechung, Wiederaufnahme, Datenvorschau und Rückweg am Demo-Verein
  testen. Angebotsvergleich und Preisbeispiele aus Integration P0/P5 fortführen.
- [ ] **Q4 · Sprachen und Angebot.** Alle Pakete für aktivierte Sprachen
  einschliesslich DE/EN, App, Hilfen, Hinweise, Exporte und Vorlagen abnehmen.
  FR und IT über den [Sprachplan](CLUBUNIO-LANGUAGES.md) vorbereiten.
  Leistungen für Administration, Sport, Finanzen, Geschäftsbetrieb,
  Kommunikation und KI im Katalog je Freigabestand ausweisen.

Pro Teilabnahme Umgebung, Testbeleg, Zuständigkeit, Grenzen, Datenmigration
und Rückweg in Roadmap und Katalog nachführen. Diese Planung aktiviert keine
Dienste, produktiven Modellaufrufe, Zahlungen, Store-Releases, SaaS-Angebote
oder Betriebswechsel. Für spätere PROD-Releases gilt das [Release-Gate](CLUBUNIO-PROD-RELEASE-GATE.md).

## Website: Figma-Refresh veröffentlicht (24.12.2026)

Kompakter DE/EN-Auftritt mit grossen echten Web-/App-Aufnahmen, Lightbox,
Themenwechsel und SV-Sissach-Geschichte. ERP- und Website-/CMS-Angebotsumfang
aufklappbar ergänzt, ohne internen ERP-Produktnamen oder Entwicklungsstatus.
Formular, Versand, CRM-Übergabe, Datenschutz und Bilder erhalten.
CRM-Übergabe auch mit echtem Browser und Zustellbeleg geprüft; gezielte
RunCloud-Pfadkorrektur für die vorhandene private Outbox über das PROD-Gate.
[Umsetzung, Abnahme und Migrationsvertrag](CLUBUNIO-WEBSITE-REFRESH-20261224.md).

## Lücken aus dem CluFo-Vergleich (24.12.2026)

Grundlage sind der [Funktionskatalog mit Vergleich](CLUBUNIO-FUNKTIONSKATALOG.md)
und die [Filteransicht](CLUBUNIO-FUNKTIONSKATALOG.html). Die Reihenfolge unten
ist ein Vorschlag. Die Kennungen ERP P0–P8 betreffen die Vereinsbuchhaltung,
Integration P0–P6 die [Anbieteranbindung](CLUBUNIO-INTEGRATION-PLATFORM-PLAN.md)
und W1–W4 die Website. Bestehende Arbeitspakete behalten ihre Abnahmekriterien.
Eine ERP-Funktion gilt erst nach Abnahme im Vereinskontext als verfügbar.

### 1. Bestehende Pakete abschliessen

- [ ] **ERP P0–P4 und P7 · Vereinszugang.** Den Stage-Pilot mit Kontenplan
  und Leserollen weiterführen. Persönlichen Keycloak-Zugang, Rollenentzug,
  Mandantentrennung und Wiederherstellung prüfen. Betreiber-CRM und
  Vereinsdaten getrennt halten. Anfangssalden vor Buchungsfreigabe abstimmen.
- [ ] **ERP P0/P4/P5 · Bankabgleich.** [CAMT ist in ERPNext vorhanden](CLUBUNIO-ERPNEXT.md).
  Die synthetische CAMT.053-Vorschau mit ERPNextSwiss hat die QR-Referenz
  gefunden. Beim Wechsel auf [ONFUSE](CLUBUNIO-ERPNEXT-SWISS-20261203.md)
  die abweichenden Referenzfelder zuordnen. Bestehende und neue QR-Belege,
  Teilzahlung, Überzahlung, unbekannte Referenz und wiederholten Import auf
  Testdaten prüfen. Offene Posten und Hauptbuch müssen übereinstimmen.
  Keine zweite Importlogik in ClubUnio. Zahlungssperren bleiben aktiv.
- [ ] **ERP P4–P8 · Kassier und Revision.** Beiträge, Spesen, Mahnungen,
  Gutschriften und Stornos bis zum Saldo verfolgen. Für eine Mannschaft
  und einen Anlass Kostenstelle, Budget und Istwerte abgleichen. Bilanz,
  Erfolgsrechnung und Belegzugriff mit Leserechten prüfen. Anlagen,
  Abschreibungen, Abgrenzung und Jahresabschluss über P8 abnehmen.
  Vor einem bexio-Wechsel müssen Eröffnung und offene Posten ohne
  ungeklärte Differenz reproduzierbar sein.
- [ ] **Integration P3–P6 · TWINT, Karten und Spenden.** Auf der
  [Zahlungs-Sandbox](CLUBUNIO-PAYMENT-SANDBOX-20261207.md) aufbauen.
  RaiseNow für Spenden sowie verfügbare TWINT- und Kartenwege je Vertrag
  testen. Beiträge, Sponsorenlauf, Gönnerzahlungen und Buchungen je Zweck
  zuordnen. Abbruch, doppelte Meldung, Erstattung und deaktivierte Zahlart
  prüfen. Providerbestätigung und Bankabgleich getrennt ausweisen.
- [ ] **Website W1–W4 · Publikation.** Vor Umsetzung CMS-Vorschau in Figma
  prüfen. W1 nutzt [Teams und Trainings](CLUBUNIO-WEBSITE-TEAMS.md) sowie
  [Organisation](CLUBUNIO-WEBSITE-ORGANISATION.md) für freigegebene Inhalte.
  Spielplan, Platzstatus und Kalender einbetten. W2 im Pilot-CMS installieren
  und aktualisieren. W3 für WordPress, Joomla und TYPO3 einschliesslich
  Mitgliedschaft und Probetraining abnehmen. W4 um Agenda, Sponsoren und
  Sponsorenlauf ergänzen. Nach Widerruf müssen auch Cache und Widgets die
  Veröffentlichung beenden.

### 2. Fehlende Vereinsabläufe ergänzen

- [ ] **Helfereinsätze.** [Sponsorenlauf](CLUBUNIO-SPONSOR-RUN.md),
  Teamaufgaben und [Termin-Push](CLUBUNIO-TEAM-PLANNING-PUSH-20261222.md)
  wiederverwenden. Schichten mit Mindestbesetzung, Qualifikation und
  Verfügbarkeit ausschreiben. Selbstanmeldung, Tausch, Ersatz, Erinnerungen
  und Einsatzhistorie unterstützen. Automatische Vorschläge müssen
  Doppelbelegungen verhindern, Engpässe anzeigen und manuell änderbar sein.
  Frappe-HR-Schichten nur für passende Personalprozesse prüfen.
- [ ] **Sponsoring und Gönner.** [Frappe CRM](https://docs.frappe.io/crm/erpnext)
  für Kontakte, Verkaufschancen und Wiedervorlagen mit ERPNext-Offerten
  und Rechnungen verbinden. Vor der Wahl den [angekündigten Wegfall des
  alten CRM](https://docs.frappe.io/erpnext/crm) berücksichtigen.
  Vereinsspezifisch Pakete, Werbeflächen, Laufzeiten, Gegenleistungen,
  Nachweise, Verlängerung und Partnerbericht ergänzen. Einen Vertrag von
  der Akquise bis zur Rechnung und der befristeten W4-Anzeige durchspielen.
- [ ] **Formulare und externe Buchungen.** Bestehende Anmeldung,
  Clubhaus- und Platzreservation nutzen. Frappe Web Forms auf Eignung für
  frei definierbare Felder, Bestellungen, Umfragen und anonymes Feedback
  prüfen. Link, QR-Code und W1-Einbettung vorsehen. Gleichzeitige externe
  Buchungen dürfen Kapazitäten nicht überschreiten. Zahlungsabbruch muss
  Reserven freigeben. Anonyme Antworten ohne Kontoverknüpfung testen.
- [ ] **Aufnahme und Kommunikation.** Importvorschau mit Dublettenprüfung,
  geführte Einrichtung und Export von Mitgliedern, Teams und Finanzdaten
  am Beispielverein testen. Nach Aufnahme regelbasierte Teamvorschläge
  und einmalige Willkommensnachrichten über bestehende Kampagnen ergänzen.
  Newsletter, Social-Media-Freigabe und Terminversand je Kanal prüfen.
  Optionale KI-Entwürfe für Anlässe, Beiträge und Sponsorenangebote in die
  [KI-Rechteverwaltung](CLUBUNIO-AI-PLATFORM-20261210.md) einordnen.
  Veröffentlichung erst nach menschlicher Freigabe.

### 3. ERP-Ausbau und Marktzugang

- [ ] **ERP P8 · Clubhaus und Verkauf.** [ERPNext POS](https://docs.frappe.io/erpnext/point-of-sale)
  mit Einkauf, Lager und Projektkosten für einen Turniertag erproben.
  Wareneingang, Verkauf, Storno, Inventurdifferenz und Kassenabschluss
  gegen den Anlassbericht prüfen. Materialausleihe getrennt führen.
  Terminalanbindung und Frappe Webshop bei Bedarf separat bewerten.
- [ ] **ERP P8 · Weitere Erweiterungen.** Wartungsintervalle und
  Zustandsberichte für Inventar mit ERPNext Assets prüfen. Projektzeiten
  und Anlassrechnung zunächst mit ERP-Standardberichten abnehmen.
  Frappe Insights nur für verbleibende Berichtslücken evaluieren.
  Vor jeder Zusatz-App Bedarf, v16-Kompatibilität, Lizenz, Rollen,
  Datenhoheit, Upgrade und Rückweg dokumentieren.
- [ ] **Sprachen.** Nach [Sprachplan](CLUBUNIO-LANGUAGES.md) FR und IT
  für Web, App, CMS, Belege, Vorlagen und dynamische Inhalte vorbereiten.
  Fallback, Platzhalter und Kernabläufe pro Sprache testen. DE/EN bleiben
  bis zur jeweiligen Abnahme aktiv. Keine automatische Freitextübersetzung.
- [ ] **Angebot und Einstieg.** Integration P0/P5 um transparente
  Paketleistungen, Preisbeispiele und Gesamtkosten für kleine und grosse
  Vereine ergänzen. Geführte Demo mit synthetischen Daten und Rücksetzung
  testen. Gratiszugang und Selbstregistrierung für Vereine separat bewerten.
  Hostingregion, Sicherungen, Anbieter, Export und App-Verfügbarkeit je
  Angebot ausweisen. [My SV Sissach](CLUBUNIO-SVS-PROD-GOLIVE-20261222.md)
  belegt den Store-Zugang für diesen Verein.

Für jede Abnahme Ergebnis, Umgebung, Rollen, DE/EN, offene Grenzen und
Rückweg im Funktionskatalog nachführen. Diese Planung erteilt keine Freigabe
für SaaS, Store-Veröffentlichungen, neue Liveanbieter, Betriebswechsel,
Datenmigrationen oder PROD-Releases. Keine echten Bankzahlungen.

## Social-Media-Impressum und Datenschutz (22.12.2026)

DE/EN-Impressum und Datenschutz mit bestätigtem Einzelfirmennamen und Social-
Media-Abschnitt über das PROD-Gate veröffentlicht und öffentlich geprüft.
Facebook-Rechtsangaben gespeichert; Instagram-Profil-Link in der App noch offen.
[Umfang und Status](CLUBUNIO-SOCIAL-LEGAL-20261222.md).

## Website: Vereinsfinanzen im Überblick (22.12.2026)

DE/EN-Marketing mit Beiträgen, QR-Rechnungen, Kontaktabgleich, Spesenfreigaben,
Buchhaltungsübergabe, Zahlstatus und Finanzexporten unter der Marke ClubUnio.
Kompakte aufklappbare Übersicht; Cloudflare-Text auf aktiven Schutz aktualisiert.
Formular und CRM-Übergabe bleiben erhalten.
[Umfang, Quellen und Releasevertrag](CLUBUNIO-WEBSITE-FINANCE-20261222.md).

## 20.12.2026 - SV Sissach, Spesen und Dokumentenspeicher

DEV, Stage und PROD verwenden die Korrektur fff5c52b. Auf PROD ist das
bereits migrierte private Azure-Profil aktiv. DEV und Stage verwenden
getrennten verwalteten Speicher. Kein Neuimport und keine Nachbuchung.
Releasebeleg und Abnahme siehe CLUBUNIO-EXPENSE-LAUNDRY-20261220.md.

## Bexio-Kontakte und Igloo beim SV Sissach

- Bexio-Kontakte werden zuerst einmalig abgeglichen. Anschliessend übernimmt
  ein mandantenspezifischer PROD-Timer Änderungen von ClubUnio nach Bexio.
  [Betriebsablauf und Prüfung](CLUBUNIO-PROD-BEXIO-CONTACT-SYNC.md).
- Der Betreiber hat die Durchführung der Igloo-Tests bestätigt.

## PROD-Releaseprüfung mit ClubUnio-Daten

Die Releaseprüfung und die Planerstellung verwenden ClubUnio PROD als
Datenquelle. PHPMaker dient bei Bedarf zum gezielten Nachschlagen im Altbestand.
[Verbindlicher Releaseablauf](CLUBUNIO-PROD-RELEASE-GATE.md).


## Web-Social-Login auf PROD (14.12.2026)

Microsoft, Google und Facebook gelten fuer Plattform und Vereinswebzugang
(einschliesslich Custom-Domain) ohne zusaetzliche ClubUnio-MFA. Eigener
Social-Sitzungsbeleg; Passwort- und native App-MFA bleiben erhalten.
Bestehende Plattformidentitaet exakt dem bereits berechtigten Vereinskonto
zugeordnet, keine neue Rolle. PROD-Gate mit frischer Kopie, 84 native
Loginpruefungen und vollstaendige Offline-/CI-Pruefung bestanden.
Echte Provideranmeldung nach Auslieferung durch den Benutzer noch offen.
[Policy, Releasebelege und Rueckweg](CLUBUNIO-WEB-SOCIAL-POLICY-20261214.md).

## Rollenbasierte MFA bei Anmeldung und Einladung (11.12.2026)

Vereinsadmins und Geschäftsstelle müssen einen zweiten Faktor einrichten.
Die Regel gilt für Web-/App-Login und Keycloak-Einladungen. Plattformadmins
und bereits eingerichtete Faktoren behalten ihren Schutz. Alte Einladungslinks
werden beim manuell bestätigten Versand durch neue Links ersetzt.
[Regel und PROD-Abnahme](CLUBUNIO-MFA-ADMIN-OFFICE-20261211.md).

## Hilfe nach jüngsten Funktionen nachführen (11.12.2026)

- [x] Seit dem Hilfe-Stand vom 03.12. ausgelieferte Entwicklungen abgeglichen:
  KI-Plattform, Aufnahme/Eintrittsbeiträge, Vertretungszugriff, Spesen teilen,
  SFV-Status, Buchhaltung, Zahlungs-Sandbox und Clubhaus-Signage.
- [x] 10 neue App-/17 neue Web-Themen DE/EN; insgesamt 44 App-/77 Web-Anleitungen.
  Bestehende Eltern-/Vertreter-/Anmeldetexte einschliesslich FAQ korrigiert.
- [x] 242 Schrittübersichten reproduziert, 68 neue/geänderte Bilder inventarisiert;
  DE/EN-Stichproben visuell geprüft. Videos bleiben pausiert.
- Vollständiger isolierter Repositorytest vor Push über den verbindlichen Hook;
  danach den GitHub-Status genau des gepushten Commits prüfen.
- [ ] Späteres Help-Release mit den zehn Katalogen und dem Medieninventar prüfen
  und separat ausliefern; PROD ausschliesslich über das verbindliche Release-Gate.
  Dieser Auftrag ändert keine Liveinstanz und aktiviert keine Funktion.
[Quellen, Bedienungsumfang und Auslieferungsplan](CLUBUNIO-HELP-UPDATE-20261211.md).

## Website: Sicherheit und neue Funktionen (11.12.2026)

Kompakte DE/EN-Startseite mit Familienzugriffen, geteilten Spesenbelegen, KI und
Vereinsdomain. Eigener Sicherheitsbereich mit Web-MFA, Zugriffsrechten und
Datensicherung; Cloudflare ausdrücklich zum öffentlichen GoLive. Formular und
ERPNext-Übergabe bleiben erhalten. [Umfang und Releasevertrag](CLUBUNIO-WEBSITE-SECURITY-20261211.md).


## PROD: Chat-Testbetrieb für SV Sissach (11.12.2026)

Chat ist wieder auf Admin und Geschäftsstelle beschränkt. Die Modulfreigabe
wurde über das PROD-Release-Gate angewandt und für 80 aktive Konten live
geprüft. [Ursache, Abnahme und Grenzen](CLUBUNIO-PROD-TESTSTART-20261210.md#chat-testbetrieb-wiederhergestellt-11122026).

## SV Sissach: 69 lokale Konten für die Einladungswahl aktiviert (11.12.2026)

PROD-Aktivierung der lokalen Konten über den Release-Gate. Bestehende
Rollen und Portalrechte erhalten. Kein Live-Import, kein Keycloak-Konto
angelegt und keine Aktivierungs-E-Mail versendet.
[Freigabe und Abnahme](CLUBUNIO-SVS-LOCAL-ACCOUNT-ACTIVATION-20261211.md).

## PROD: fehlende zweite Elternkontakte ergänzt (11.12.2026)

Alle 2454 SV-Sissach-Mitglieder geprüft und 348 eindeutige Elternbeziehungen
ergänzt (126 Mütter, 222 Väter). Zuerst auf frischer PROD-Kopie getestet, dann
über das versiegelte Release-Gate angewandt und als echter App-Benutzer live
nachgeprüft. Beide gemeldeten Kinder haben Mutter und Vater im Dossier.
Bestehende Vertreter, Zugriffsrechte und Rechnungsempfänger erhalten.
Zwölf unbenannte Elternangaben und sieben fehlerhafte Kontaktfelder brauchen
noch manuelle Quelldatenkorrektur; Normalimport bleibt beendet.
[Abgleich, Erhaltung und Grenzen](CLUBUNIO-PROD-PARENT-CONTACT-COMPLETION-20261211.md).


## Gesetzliche Vertretungen in der App (11.12.2026)

Die kanonische Mitglieder-API ist auf DEV, Stage und PROD aktiv. Pro Umgebung
wurden fünf Mitgliederprojektionen live geprüft. Der PROD-Release erfolgte über
das Release-Gate, ohne Datenmigration. Die Geräteabnahme steht noch aus.
[Berechtigungen und Auslieferungsbeleg](CLUBUNIO-MOBILE-REPRESENTATIVE-ACCESS-20261211.md)

## KI-Plattform: sequenziell ausgeliefert (11.12.2026)

- [x] 13 KI-Funktionsbereiche, zentrale Plattformfreigabe und Vereins-/Rollenrichtlinien.
- [x] 62 gepruefte Laufzeitdateien, drei additive Migrationen, vorhandene Keys/Projekte/Budgets erhalten.
- [x] Vollsuite3001Tests/157892Assertions und drei neue GitHub-Checks erfolgreich.
- [x] DEV/Stage/PROD Kopiechecks52/53/57; DDL und reale App-Anwendung sequenziell nachgeprueft.
- [x] PROD-Gate293, Wiederholung0, Live-Delta0, Aktivierung und Cleanup nachgewiesen.
- [x] Bestehenden PROD-Trainingsindex mit293Dateien lokal gebunden, kein Upload/Reindex/Remote-Write.
- [x] Kostendienst Stage/PROD03:40Zurich aktiv; DEV-Scheduler erhalten, normaler Import bleibt beendet.
- [x] Nginx-Leseberechtigung nur fuer neues CSS korrigiert und als eigenes PROD-Artifact versiegelt.
- [ ] Organisations-Adminschluessel in Plattform einrichten; echte Kosten-API-Abnahme.
- [ ] Versionierten Vereins-/CHF-Tarif mit belegtem FX-Kurs und gegebenenfalls ERPNext-Entwurfversand konfigurieren.
- [ ] Aufgefrischtes Stage-Profil3 separat konfigurieren; vorhandenes Profil1 erhalten.
- [ ] Persoenliche authentifizierte Browserabnahme und reale bezahlte KI-Abnahme getrennt durchfuehren.

[Tatsaechliche Anwendung, Erhaltung und Grenzen](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md).

## PROD: alle 3362 Bexio-Rechnungen zugeordnet und live geprueft (11.12.2026)

Auch die letzten zwei Rechnungen mit geloeschtem Stammkontakt anhand der
authentifizierten Originalempfaenger eindeutig zugeordnet. Auf frischer PROD-Kopie
geprueft, ueber das Release-Gate tatsaechlich angewandt und beide PDFs live gelesen.
Alle 3362 Belege: 0 Status-/Betraegdifferenzen und 0 offene Rechnungs-Importfaelle.
Keine unbekannte Kontaktnummer erfunden, keine vorhandenen Rechnungen ueberschrieben.
[PROD-Abnahme und verbleibende benoetigte Angaben](CLUBUNIO-PROD-BEXIO-ORPHAN-HISTORY-20261211.md).

## Gesetzliche U18-Vertretungen auf PROD (11.12.2026)

Genehmigte gesetzliche Vertretungen mit verifiziertem persönlichem Zugang
erhalten die fünf Kinderdossierrechte automatisch bis zum 18. Geburtstag.
Code-Release mit 285 Erhaltungsprüfungen, ohne Tabellenmigration.
[Regel, Abnahme und Rückweg](CLUBUNIO-U18-REPRESENTATIVE-ACCESS-20261210.md).


## PROD: weitere Daten-Nacharbeit angewandt (10.12.2026)

- [x]12 weitere Elternbeziehungen freigegeben,1 falschen Tippfehler-Login deaktiviert.
- [x] Zwei historische Kontakte bereits persoenlich abgedeckt; Alban/Gmail-Kindersicht bestaetigt.
- [x]6 eindeutige Bexio-Identitaetsbindungen,6 neue Rechnungen,1 vorhandenes Original erhalten.
- [x]7 Kategorien/2 Saisons ergaenzt,3360 Bindungen finanziell geprueft: Status0/Betrag0unklar.
- [x]16 offiziell noch unterminierte SFV-Spiele ohne falsche Platzbelegung;1130 Aussentrainingsvorkommen/0 Ueberlappung.
- [x] Kopie19478/354 andere Tabellen erhalten; Gate285/Repeat0 und30 echte PROD-App-Benutzerchecks.
- [ ] Fuer3 Familien eindeutigen Eltern-Login festlegen;6 Beziehungsangaben auf4 Kinder verteilt.
- [x]2 geloeschte Bexio-Kontakte ueber signierte Originalrechnungsidentitaet geloest; keine offenen Rechnungs-Importfaelle. Historisch fehlende Perioden/Mischleistungen erhalten.
- [ ] Physischer Igloo-PIN-/Schlosstest durch Betreiber.

Tatsaechlich auf clubunio_prod angewandt; keine Wiederaufnahme des PHPMaker-Abgleichs.
[Details und Nachweise](CLUBUNIO-PROD-DATA-COMPLETION-20261210.md).

## PROD: Igloo und Eltern-Loginabgleich (10.12.2026)

- [x] Drei Igloo-Geraete aus autorisiertem PHPMaker-Bestand verschluesselt uebernommen.
- [x] OAuth/Geraete200 und drei exakte Anbieterzuordnungen nachgewiesen.
- [x]323 initiale eindeutige gesetzliche Elternbeziehungen ueber bestehenden Dienst vorbereitet.
- [x] Kopie358 Checks/356 unveraenderte Tabellen; Release-Gate vor echter PROD-Anwendung.
- [x] Als tatsaechlicher PROD-App-Benutzer nachgelesen: drei Boxen,323 Beziehungen, zwei Gmail-Kinder.
- [x]20 ehemalige Restzeilen einzeln abgeglichen;12 korrigiert,2 abgedeckt,6 benoetigen Angaben (siehe Folgeabgleich).
- [ ] Physischer Igloo-PIN-/Schlosstest; bisher keine PIN erzeugt.

Kein normaler PHPMaker-Delta-Lauf, keine automatische Kontoaktivierung.
[Umfang und Belege](CLUBUNIO-PROD-IGLOO-PARENTS-20261210.md).

## Anmeldungsaktionen und Prozessfilter (10.12.2026)

- [x] Zeilenaktionen auf Aufnahme-Hauptaktion und thematisch getrenntes Menue reduziert.
- [x] Einstellungen zusammengefasst, Formularlink dezent, Namensklick auf bestehende Details.
- [x] Sichtbare Prozess-/Lizenzfilter mit DE/EN-Lookups und vereinsbezogenen Gesamtzahlen.
- [x] 17 Offline-Regressionen/232 Assertions, Gruppenrechte und Namensklick nachgewiesen.
- [x] DEV/Stage je75 native Kopiechecks;358/361 Tabellen und Aktionssichtbarkeit erhalten.
- [x] PROD74 Kopiechecks/362 Tabellen, Gate285 Checks und Wiederholung0Writes; HTTPS bestanden.
- [ ] Angemeldete Desktop-/Mobile-Abnahme nach Rueckgabe der Stage-Browsersitzung.

Vor Push vollstaendiger isolierter Gesamtlauf, danach neue GitHub-Checks pruefen.
[Vertrag und Releasebelege](CLUBUNIO-REGISTRATION-LIST-UI-20261210.md).

## PROD: Elternsicht getrennt von Rechnungsempfaengermigration (10.12.2026)

- [x] Fehlende persoenliche Kindersicht auf importiertefalse-Loginrechte eingegrenzt.
- [x] Zwei bestaetigte Vaterbeziehungen nach Kopie23/Gate285 korrigiert.
- [x] Zwoelf PROD-App-Benutzerchecks: beide Kinder in Liste/Teamprojektion/Dossier.
- [x] Rolle, Mitglieder-/Rechnungsempfaengerdaten und andere Rechte erhalten.
- [x]343 initiale Vertretungszeilen gesondert abgeglichen; aktuelle Restangaben im Folgeabgleich benannt.
- [ ] Bei kommenden Testpersonen Elternrechte zusaetzlich zur Keycloak-Einladung pruefen.

Die fruehere Liste0offen betraf Rechnungsempfaenger, keinen vollstaendigen
Eltern-Loginabschluss. [Nachweis und Grenzen](CLUBUNIO-PARENT-LOGIN-PROD-20261210.md).

## PROD-Teststart (10.12.2026)

- [x] Alban/Kiona und beide angeforderten Davide-Konten aktiv und wirksam berechtigt.
- [x] Plattform-Keycloak-Einladungen und allgemeine Vorstartsperre gezielt freigegeben.
- [x] Chat-Pilot aufgehoben; keine Einladung oder Benachrichtigung verschickt.
- [x] Kopie17 Checks/362 Tabellen, exakter Chatpfad360 andere Tabellen erhalten.
- [x] Gate285/Repeat0, frischer Quellvergleich0Delta, kein Live-Import.
- [x] Rechnungsempfaenger-/Anmeldungsreview0 offen,34 Planlinks,0 Aussentrainingskonflikte.
- [x] Keycloak-Service, SMTP-TLS/Auth, Bexio-JSON/PDF und beide PROD-Urspruenge geprueft.
- [ ] Weitere Testpersonen nach Betreiberliste aktivieren; persoenliche Geraeteabnahme.
- [x] Igloo:3 persoenliche Boxen/Grants und Betriebsfreigaben angewandt; Hardwaretest separat offen.
- [x] Sieben Scheinueberlappungspaare aus16 SFV-Datumsplatzhaltern behoben; offizielle Anspielzeiten bleiben unveroeffentlicht.
- [x] Sechs von acht Bexio-Faellen eindeutig zugeordnet;2 fehlende Kontakte und13 historische Informationsluecken separat benannt.
- [ ] Oeffentliche Selbst-/Vereinsregistrierung auf Kundendomain separat abnehmen.

Hallentermine/Platzsperren erhalten; alte Elternkandidaten nicht pauschal freigegeben.
Der regelmaessige PHPMaker-Abgleich bleibt beendet.
[Pruefung und verbleibende Grenzen](CLUBUNIO-PROD-TESTSTART-20261210.md).

## PROD: authentifizierter Aufruf nach Login (10.12.2026)

- [x] 500 auf frischer PROD-Kopie durch originale Sitzungs-Middleware reproduziert.
- [x] Sicheren Ursprung vor beiden Guards initialisiert; native Haertungen erhalten.
- [x] 24 authentifizierte Kopiechecks, echter Kernel200,362 Tabellen unveraendert.
- [x] Sechs Offline-Regressionen und reproduzierbarer nativer Adapter dokumentiert.
- [x] PROD-Gate285, Wiederholung0Writes, Konfiguration/Secrets/Fachdaten erhalten.
- [x] Oeffentliche Gesundheits-/Signage-/Loginpruefungen und Browser-Anmeldeseite.

[Abnahme und Releasebeleg](CLUBUNIO-POSTLOGIN-500-PROD-20261210.md).

## SV-Sissach-Anmeldedesign auf PROD (10.12.2026)

- [x] Enger eigener OIDC-Client fuer my.svsissach.ch mit stabilem Vereinsdesign.
- [x] Keycloak-Kopie22 geschuetzte Vergleiche und ausdruecklich freigegebener UI-Import.
- [x] Zwei frische PROD-Kopien je71 Checks/362 Tabellen erhalten; eigenes Clientsecret.
- [x] Backchannel-Allowlist, PKCE/MFA-Bindung und zentrale Clientauswahl geprueft.
- [x] PROD-Wrapper285 Erhaltungschecks, Wiederholung0Writes, kein Live-Delta.
- [x] 27 oeffentliche DE/EN-, Reset-, Callback-/Secret-/PKCE- und Signagepruefungen.
- [x] Browser zeigt Vereinslogo/rote Akzente auf Login und Passwort-Reset-Seite.

[Zuordnung und Releasebeleg](CLUBUNIO-SVS-DOMAIN-LOGIN-20261210.md).

## PROD-Kundendomains (10.12.2026)

- [x] Cloudflare for SaaS freigeschaltet; Kundennameserver bleiben bestehen.
- [x] Kunden-TXT, delegierte DCV und CNAME auf customers.clubunio.com bestaetigt.
- [x] Hostname/Zertifikat/Fallback aktiv; verifizierter Origin-TLS-Tunnel gesund.
- [x] Exakte PROD-Konfiguration auf frischer Kopie:40 Checks,362 Tabellen erhalten.
- [x] Keycloak-Kopie19 geschuetzte Vergleiche; exakt ergaenzte Domain-Rueckwege.
- [x] Hostbindung mit Routing-/Owner-Fixture; PROD-Gate285 und Repeat0Writes.
- [x] Oeffentliche Login-/Signage-, Cache-/Cookie-/Isolations- und Browserpruefung.
- [ ] Persoenlicher Benutzerlogin einschliesslich MFA auf neuer Kundendomain.
- [ ] RunCloud-Erneuerungsverwaltung fuer ersetztes Origin-Zertifikat abgleichen.

[Abnahme und Betriebsstand](CLUBUNIO-CUSTOM-DOMAIN-PROD-20261210.md).

## main-Promotion auf alle Instanzen (09.12.2026)

- [x] main-Anwendungsstand0ae9a22f mit nativen Erweiterungen auf DEV/Stage/PROD.
- [x] Vite reproduzierbar gebaut, Manifest/Assets ausgeliefert;50 DEV-Hilfebilder ergaenzt.
- [x] Native Kopien82/84/84 Checks und358/361/362 Tabellen unveraendert.
- [x] PROD inspect/versiegeltes apply,285 Erhaltungspruefungen und Wiederholung0Writes.
- [x] Alle16 tatsaechlichen Importer-Runtimehashes geprueft; Importfreigabe aktiv.
- [x] Keine DDL, Datenauffrischung oder ERP-Umschaltung; DEV/Stage bleiben am Pi.
- [x] DEV/Stage/PROD: HTTPS, Sprachen, App-Rueckweg, Build-Dateien und je196 Bildhashes.

Releaseabschluss per Commit&Sync: vollstaendiger isolierter Gesamtlauf vor dem
Push und anschliessende Kontrolle der neuen GitHub-Checks bleiben verbindlich.

[Abnahme und Belege](CLUBUNIO-MAIN-PROMOTION-20261209.md).

## Registrierung, automatische Zuordnung und App-Rueckweg (09.12.2026)

- [x] Automatik auf DEV4, Stage3 und PROD12, manuelle Sonderrechte/Sperren erhalten.
- [x] Rueckweg ueber bestehenden Clientcallback und signierte DE/EN-Fortsetzung.
- [x] Je45 native Kopiechecks und PROD-Importgate285 Checks/Wiederholung0Writes.
- [x] Echter HTTPS-Rueckweg, Signaturabwehr und unbekannte Registrierung geprueft.
- [x] Keycloak-Erfolgsseite nach eigenem PROD-Gate ausgeliefert, drei Assets geprueft.
- [x] App-Handler,1502 Fluttertests und signierter Android-Corebuild0.1.0(31).
- [x] Beide Repositories auf main, exakte GitHub-Checks gruen; Android31 intern bei Google Play.
- [ ] iOS-Neubau/Signierung/Verteilung am Mac und physische Ende-zu-Ende-Abnahme.

[Vertrag, Belege und Grenzen](CLUBUNIO-IDENTITY-RETURN-20261209.md).

## Weitere PROD-Rechnungszuordnungen abgeschlossen (09.12.2026)

65 Kategorien,38 Saisonzuordnungen und7 Beitragsmarkierungen auf101 Rechnungen
ergaenzt. Nur bereits bestaetigte lokale Originalmetadaten mit exakten Quellhashes;
keine Preis-, Zahlstatus- oder Saldoaenderung. Alle19 vorherigen Betragskorrekturen
erhalten. Frische PROD-Kopien, Delta-Erhaltung, Wiederholung0Writes,285 native
Checks je Release und369 Fachfingerprints bestanden. Aktive Mitglieder- und
Registrierungs-Migrationslisten0offen.13 uneindeutige Altbelege und8 externe
Faelle getrennt dokumentiert; Bexio lieferte eine HTML-Wartungsseite statt JSON.
[Abnahme und genaue Restliste](CLUBUNIO-INVOICE-PENDING-20261209.md).

## Automatische Identitaetszuordnung Stage (09.12.2026)

- [x] Unbekannte/mehrdeutige Mitgliedsangaben vor Konto-/Mailanlage abweisen.
- [x] Eindeutige bestaetigte Mitglieds-/Elternzuordnung beim Login aktivieren.
- [x] Trainer und technische Leiter beim Login ableiten und zurueckstufen.
- [x] Admin, Geschaeftsstelle, Clubhaus, Profile und explizite Sperren erhalten.
- [x] Stage-Pilotgrenzen gezielt erweitern; Callback, Token und SVS-Kontext geprueft.
- [x] 40 native Checks,361 Tabellen erhalten,50 gezielte Tests/263 Assertions.
- [x] Server-Rueckweg und nativen App-Handler ergaenzt; iOS-Verteilung separat offen.

Nur Stage/SV Sissach3. [Freigabevertrag, Abnahme und Rueckweg](CLUBUNIO-AUTOMATIC-IDENTITY-STAGE-20261209.md).

## PROD-Rechnungen: 20 Betraege und307 Kalenderbeitraege nachgeprueft (08.12.2026)

19 eindeutige Preis-/Rabattabweichungen aus Bexio-Originalpositionen korrigiert;
ein Storno war bereits richtig und wird korrekt verglichen. Alle307 Passivbeitraege
als Kalenderjahre bestaetigt, keine kuenstliche Fussballsaison-Zuordnung.
Frische PROD-Kopien, Delta-Erhaltung, atomarer finanzieller Konfliktschutz und
Wiederholung0Writes bestanden;285 native Releasechecks und366 Fachfingerprints.
PROD angewandt, zwei Original-PDFs HTTP200, Importfreigabe aktiv, kein Live-Delta.
[Abnahme und verbleibende Altperiode](CLUBUNIO-INVOICE-FOLLOWUP-20261208.md).

## Importierte PROD-Rechnungen (08.12.2026)

Auf PROD9'602 Kategorien, 2'379 Saisons und 416 Bexio-Verknuepfungen ergaenzt;
3'353 Dokumentstatus gesetzt und die Zahlungs-/Dashboardanzeige abgeglichen.
Beide betroffenen Original-PDFs wieder HTTP200. Betragsabweichungen und unklare
Perioden bleiben erhalten. Frische Kopien, Delta-Erhaltung, Wiederholung0Writes,
285 native Releasechecks und365 Fachdatenerhaltungsfingerprints bestanden.
Der freigegebene enge Audit-Fix ist aktiv. [Abnahme und Grenzen](CLUBUNIO-INVOICE-RECONCILIATION-20261208.md).

## SV-Sissach-Anmeldetest auf Stage (08.12.2026)

- [x] Falsche historische Auswahl korrigiert: aktueller SV Sissach3 statt old1.
- [x] Konto-/Mitgliedsanmeldung fuer aktuellen Verein und Webparameter110 aktiv.
- [x] Native App-Benutzerpruefung und elf HTTP-Pruefungen DE/EN erfolgreich.
- [x] Keine Schema-/Fachdatenmigration; DEV und PROD unveraendert.
- [ ] Benutzer testet den vollstaendigen Prozess mit eigenen Stage-Eingaben.

[Freigabe, Testzugang und Rueckweg](CLUBUNIO-STAGE-SVS-REGISTRATION-20261208.md).

## SV-Sissach-Migrationsabschluss (08.12.2026)

Empfaenger-Fallback fuer offene Faelle ohne ermittelbare Vertretung auf DEV,
Stage und PROD angewandt; jeweils0 offene Mitgliederfaelle. Native Altplan-
Gegenverweise fuer Modell und automatische Kandidatenplanung beruecksichtigt;
PROD34 im Archiv, keine historischen Trigger umgangen oder Daten aufgefrischt.
Frische Kopien, PROD-Gate284 Checks und HTTP200 erfolgreich.
[Abnahme, Zaehler und verbleibender DEV-Bestand](CLUBUNIO-MIGRATION-COMPLETION-20261208.md).

## Spesen teilen auf DEV, Stage und PROD (08.12.2026)

Teilen-Wizard für E-Mail-Inhalte, PDF und Bilder sowie vereinsweite eindeutige
Schiedsrichter-/Dresswäschepositionen pro SFV-Spiel implementiert und auf allen
drei Backend-Instanzen ausgerollt. Vorhandene zentrale OpenAI-Verbindung
angeschlossen; vollständige Backendprüfung und native Kopieprüfungen grün.
[Vertrag, Tests, Migration und Releasegrenzen](CLUBUNIO-EXPENSE-SHARING-20261207.md).
App-Integration auf dem aktuellen Branch erhält den ergänzten Geräteschutz;
Neubuild und signierte iOS-Geräteabnahme bleiben separat am Mac.
PROD-Storekatalog unverändert.

## Zentrale Buchhaltung auf DEV, Stage und PROD abgenommen (07.12.2026)

Die Plattformverwaltung übernimmt bestehende Bexio-/ERPNext-Anbindungen als
kanonische Referenzen, ohne Zugangsdaten zu kopieren oder erneut zu autorisieren.
PROD: SV Sissach (Mandant 12) mit genau einer gültigen Bexio-Referenz; alle 20
bestehenden Einstellungen samt verschlüsselten Werten unverändert. Die tatsächliche
CLI-Wiederholung änderte nichts. ClubUnio-eigenes ERPNext bleibt separat im
Plattformkontext; die Anzeige bestätigt lokale Konfiguration, keine Liveverbindung.

DEV 24 und Stage 22 native Prüfungen, PROD 24 native Prüfungen sowie die deutschen
und englischen Verwaltungsansichten (HTTP 200) bestanden. Stage/PROD bestanden
zusätzlich je acht HTTP-Prüfungen mit den erwarteten Erfolgs- und Sperrantworten.
Auf PROD sind Simulationen und Zahlungs-Sandbox weiterhin aus; keine Bankzahlung,
Tokenkopie oder externe Buchhaltungsübertragung gehörte zu dieser Abnahme.
[Vertrag und Releaseverlauf](CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md),
[bereinigter Releasebeleg](evidence/accounting-platform-20261207/release.json).

## Marketing-Webseite verdichtet und veröffentlicht (07.12.2026)

Screenshot-Nachtrag: drei kompakte Vorschauen für Web-Dashboard, Web-Teamplanung
und App-Startseite mit Schnellaktionen/Pendenzen; bestehende Lightbox und Anfrageverarbeitung erhalten.
[Zusätzlicher Releasebeleg](CLUBUNIO-WEBSITE-RELAUNCH-20261207.md).

DE/EN-Relaunch auf der separaten Webapp `unio`: vier Themenwelten,
Produkteinblicke auf Wunsch, App/KI und persönliches Angebot. Editierbare
Desktop-/Mobilkonzepte in Figma; rund60% weniger Text. Anfragevertrag samt
ERPNext, CAPTCHA und SMTP erhalten.273 native Gate-Prüfungen und öffentliche
Abnahme grün; keine Daten-/Schemaänderung und kein Live-Import.
[Releasebeleg und Rückweg](CLUBUNIO-WEBSITE-RELAUNCH-20261207.md).

## Zahlungsanbieter-Sandbox auf DEV und Stage (07.12.2026)

Stripe, SumUp und Worldline Saferpay: zentrale mandantengebundene Konfiguration,
dauerhafte Webhooks, App-Rücksprung und Provider-Abgleich. Echte Sandbox-E2E auf
DEV bestanden; DEV und Stage jeweils 50 native und 7 öffentliche HTTP-Prüfungen
grün. Vollständige isolierte Backend-Prüfung: 2797 Tests/154276 Assertions;
mobile Prüfung: 1460 Tests, Analyse und Sprachen grün. Stage: 80 Dateien,
6 additive Migrationen/8 Tabellen, Worker aktiv; alle bestehenden Mandanten
für Onlinezahlungen weiterhin aus, keine DEV-Zugangsdaten oder Daten übernommen.
Payrexx zurückgestellt. GitHub-Testalarm als synthetische Fixture geklärt;
QA-Signaturwert jetzt pro Lauf zufällig. Geräte-E2E des letzten App-Artefakts
bleibt offen. [Vertrag und Releasebeleg](CLUBUNIO-PAYMENT-SANDBOX-20261207.md).

## Kompakte Integrationsverwaltung (07.12.2026, DEV)

Vier Zahlungszuordnungen als kurze aufklappbare Zeilen; Zahlungsanbieter und
Buchhaltung getrennt. Formulare, Testwerkzeuge und bestehende Sandbox-Konfiguration
werden erst beim Bearbeiten sichtbar. Fehler oeffnen passende Bereiche, Sandbox-
und Simulationseingaben bleiben getrennt; Passwortfelder werden nie vorbefuellt.
14 UI-Tests/743 Assertions, DE/EN und27 native lesende Renderchecks erfolgreich.
Kombinierte UI-/Saferpay-Regression21Tests/929Assertions: spezifische Formular-,
CSRF-, Szenario- und Disclosurepruefung ersetzt den alten Kartenklassen-Check.
Tastaturfokus innerhalb der aufklappbaren Zeilen gezeichnet, damit der Rahmen
durch die abgerundete Begrenzung nicht abgeschnitten wird.
Sieben Runtime-Dateien, CSS200 mit passendem Hash; Konfiguration, Routen und
bestehende Sandbox-Transporte unveraendert. Keine Daten-/Zahlungsaktionen.
Browser-Sichtpruefung wegen Debugger-/Eingabegeometriefehler offen. Eigenstaendige
CLI-Sandboxfixture liegt ausserhalb des UI-Deltas; ihr Vor-/Nachhash ist beobachtet.
Isolierter Gesamtlauf vor Push und exakte GitHub-Commitpruefung bleiben verbindlich.
[Abnahme und Runtime-Pins](evidence/payment-routing-dev-20261207/compact-ui.json).

## Sichtbarer Integrationseinstieg beim Verein (07.12.2026)

DEV-Vereinsansicht: Integrationen als direkter Reiter nach Allgemein und als
Schnellzugriff in der Uebersicht. Der bisherige einzelne Link oberhalb der Reiter
war kein Menueintrag. Vorhandene Plattformrechte und DEV-Funktionsfreigabe bleiben
Voraussetzung; keine Zahlungs-, Datenbank- oder Konfigurationsaenderung.
26 gezielte Tests/249 Assertions, Sprachpruefung und12 native DE/EN-Renderchecks
inklusive React-Protokoll bestanden. Zwei Runtime-Dateien, Quellabweichungen vor
Auslieferung geprueft; native Layout-Ergaenzung erhalten. Die vollstaendige
isolierte Regression vor Push und GitHub-Pruefung bleiben verbindlich.
[Beleg](evidence/payment-routing-dev-20261207/navigation.json).

Nachpruefung: gemeinsamer Formularhelfer initialisiert auch React-Seitenwechsel;
Aus/Standard leert und deaktiviert die bisherige Verbindung. Acht Frontendtests
inklusive React-Lifecycle und Submit, reproduzierbarer Owner-Build und3092 DE/EN-
Schluessel erfolgreich. Zwei JS-Assets auf DEV, erneut12 native Renderchecks und
HTTP200 mit Manifesthash; Konfiguration und Routencache per Hash unveraendert.
Unabhaengiges Review ohne offene Befunde; keine Daten-/Zahlungsaktionen. Der
Frontendtest und der Helper-Pfad sind in Owner-CI eingebunden.
[Formularabnahme](evidence/payment-routing-dev-20261207/navigation-spa.json).

## Zahlungsrouting je Verwendungszweck (07.12.2026, DEV)

Verbindliche Vorgabe fuer die Integrationsentwicklung: je Mandant und Umgebung
Onlinezahlung und Zahlungsanbieter fuer Mitgliederbeitraege, allgemeine Rechnungen
und Sponsorenlauf unabhaengig einstellen. Explizites aus hat Vorrang vor Standards;
kein automatischer Ersatzanbieter. Buchhaltungsrouting bleibt separat. Neue
Zahlungsversuche frieren Zweck, Policy-Revision und konkrete Verbindung ein;
Bestandseingaenge bleiben nach einer Umstellung zuordenbar.

- [x] Architektur, zentrale Konfiguration, Migration und Abnahmematrix ergaenzt.
- [x] Zweck-Policies und gemeinsamen Resolver additiv implementieren; heutige
  Auswahl der ersten bereiten Simulationsverbindung kontrolliert ersetzen.
- [x] Zentrale DE/EN-Verwaltung und App-Rechnungssimulation anbinden; getrennte
  Freigaben, Standardvererbung, Konten-/Anbieterwechsel und Isolation testen.
- [x] Gemeinsamen Guard fuer spaetere Public-/Worker-Zahlungsaktionen vorbereiten;
  69 gezielte Tests/515 Assertions und kombinierte native DEV-Abnahme120 erfolgreich.
- [ ] Neue Sponsorenlauf-/Public-/Transportworker und getrennte Anbieterabnahmen.

DEV-Simulation; keine echte Zahlungs-, Versand- oder Betriebsfreigabe. Weitere
Zahlungsfunktionen und Zahlungsartenfilter sind separat umzusetzen und abzunehmen.
[Verbindlicher Vertrag](CLUBUNIO-INTEGRATION-PLATFORM-PLAN.md#31-verbindliches-routing-je-verwendungszweck).

## Bexio: echter Stage-Test und PROD-Freigabe (07.12.2026)

Eigene Stage-Verbindung und echter Testtransfer mit Empfaenger-, Positions-,
Steuer-, Rundungs- und Betragsabgleich DE/EN erfolgreich: lokale Rechnung13602
zu Bexio20, kein zweiter POST. PROD nur fuer SV Sissach12 und die fest gebundene
Bexio-Firma freigegeben; bestaetigte Einzelanlage als Entwurf, keine Ausgabe,
Nachricht oder Zahlung. Deutsch, BLKB und30 Tage wie bestaetigt gesetzt.
2674 Offline-Tests/151890 Assertions, Stage54 und PROD55 native Rollbackchecks,
fuenf echte lesende Firmen-/Verbindungschecks, je22 Versandsperrchecks und
PROD-Gate273 Erhaltungschecks mit Wiederholung0Writes erfolgreich. Schema192
unveraendert; drei gezielte Parameterwerte, keine Fachdatenpromotion.
[Abnahme, Firmenbindung und Rueckweg](CLUBUNIO-AGENT-BEXIO-PRODUCTION-20261207.md).


## Saisonweite SFV-Teamautomatik (07.12.2026)

Bekannte SFV-Spiele bis Saisonende, Trainings weiterhin56Tage. App mit
SFV-Status und geschuetztem manuellem Restablauf. Backend auf DEV, Stage und
PROD mit je20 nativen Checks und PROD-Gate ausgerollt;27 zusaetzliche Termine,
Wiederholung0Neuanlagen. Neuer App-Build fuer die Darstellung erforderlich. [Vertrag und Abnahme](CLUBUNIO-SFV-SEASON-AUTOMATION-20261207.md).

## Zahlungskonten und dauerhafter Ereigniseingang (07.12.2026)

Drei neue Tabellen verbinden Anbieter-Konten, Zahlungsvorgaenge und verschluesselte
Ereignishinweise. Stripe/Payrexx mit Lease-Fencing, Dublettenschutz, begrenzten
Wiederholungen und auditiertem Replay. App-Rechnungsversuche werden bei konfiguriertem
Konto atomar zugeordnet; deaktivierte Konten sperren Button und POST.
123 gezielte Tests/1085 Assertions; nach nativer Rechtekorrektur 28/265 erneut geprueft.
21 Runtime-Dateien und drei additive Tabellen auf DEV, 55 native Rollbackchecks.
Keine echten Zahlungen oder Anbieter-HTTP-Aufrufe. Gesamtlauf und exakte GitHub-
Commitpruefung bleiben vor/nach jeder Synchronisation verbindlich.
[Umfang, Abnahme und Transportgrenzen](CLUBUNIO-PAYMENT-EVENTS-DEV-20261207.md).

## Abgeschlossene App-Anmeldungen optional (06.12.2026)

SQL-Filter vor Zaehlern/Pagination und expliziter Einschluss bei der App-Suche.
Kein Loeschen oder Aendern der Aufnahme-/Detailrechte. [Vertrag und Abnahme](CLUBUNIO-REGISTRATION-COMPLETION-20261206.md).


## Worldline Saferpay nach Dokumentationsabgleich (06.12.2026)

ReturnUrl-Objekt korrigiert, kurze Anbieterreferenzen und kontextgebundene IDs.
Sieben synthetische Initialize-/Assert-/Capture-Ablaufe zentral in DE/EN;
71 gezielte Tests/718 Assertions und 39 native DEV-Rollbackchecks erfolgreich.
11 Runtime-Dateien ohne DDL ausgeliefert. Nur FC Horizon DEMO19490: Saferpay12
bereit; App-Auswahl bleibt Stripe. Keine echten Zahlungen oder Rechnungsbuchungen.
Stage/PROD unveraendert. Der komplette isolierte Gesamtlauf bleibt vor jedem Push
verbindlich; der GitHub-Status ist fuer die jeweils gepushte Commit-ID zu pruefen.
[Dokumentationsabgleich, Abnahme und offene Anbieterpruefungen](CLUBUNIO-SAFERPAY-DEV-20261206.md).

## RaiseNow Initialisierung und Tokenverwaltung (06.12.2026)

- [x] Synthetischer Initialisierungsvertrag nach aktueller OpenAPI, Account-/Profilbindung und vier Szenarien.
- [x] Offline-OAuth mit verschluesseltem, isoliertem Cache und begrenzter konkurrierender Erneuerung.
- [x] Zentraler DEV-Simulator, DE/EN und 61 gezielte Tests/402 Assertions erfolgreich.
- [x] Native DEV-Auslieferung: 11 Dateien, keine DDL, 28 Rollbackchecks und FC-Horizon-Simulation.
- [ ] Vollstaendigen isolierten Gesamtlauf und GitHub-Status fuer neuen Commit abnehmen.
- [ ] Produktive Zugaenge, Webhook-Inbox und Abgleich/Backoff separat umsetzen und abnehmen.

[Umfang, Grenzen und Abnahme](CLUBUNIO-RAISENOW-INITIALIZATION-DEV-20261206.md).

## Integrationsplattform und Adapter Startpaket (06.12.2026)

- [x] Architektur- und Umsetzungsplan fuer gemeinsame Integrationsgrundlage dokumentiert.
- [x] Bexio-/ERPNext-Bestand, fuenf geplante Zahlungsadapter und Salesgrenzen eingeordnet.
- [x] RaiseNow als ersten Zahlungsadapter priorisiert; bestehender Einsatz bei SV Sissach beruecksichtigt.
- [x] Fokus auf technische Entwicklung ohne Anbieter-Testzugaenge und zentrale Plattformverwaltung je Mandant festgelegt.
- [x] Technische Grundlage mit zentralen Verbindungen und persistenten Simulationsversuchen implementiert.
- [x] Bexio-/ERPNext-Bruecken sowie vier Zahlungsadapter mit dokumentierten Offlinevertraegen implementiert.
- [x] App-Aktion Jetzt zahlen und Figma-Komponentenabgleich vorbereitet; RaiseNow-Hub-Eingangsvertrag und HMAC offline geprueft.
- [x] Native DEV-Auslieferung: 36 Dateien, zwei Migrationen, Restore350 Tabellen und 14 Rollbackchecks; RaiseNow-Nachabnahme20 Checks.
- [ ] Abschliessende Gesamtpruefungen und GitHub-Status nach Commit-Synchronisation abnehmen.
- [ ] P0: Bestandsmatrix, RaiseNow-Vertrags-/Kostenpruefung und Produktkarten DE/EN ausarbeiten, Anbieterzugaenge klaeren.
- [ ] P1 bis P5: Framework, Adapter, Vertrags-/Sandboxpruefungen und Demo umsetzen.
- [ ] P6: Separat freigegebenen Pilot und Bestandsmigration abnehmen.

DEV-Implementierung im beschriebenen Simulationsumfang abgenommen; Gesamtlauf offen.
[Implementierung und aktueller Abnahmestand](CLUBUNIO-INTEGRATION-PLATFORM-DEV-20261206.md).
SV-Sissach-Kundenstart bleibt unabhaengig;
60 Prozent Vereinsabdeckung ist eine zu validierende Vertriebshypothese.
[Umfang, Pakete, Abnahme und Migration](CLUBUNIO-INTEGRATION-PLATFORM-PLAN.md).

## Mobiler MFA-Uebergang ohne zweites Passwort (05.12.2026)

Die Web-Korrektur03.12. liess mobile Pairings noch aus. Auch diese Fortsetzung
nutzt jetzt den gerade verifizierten ersten Faktor; initialer App-Einstieg,
MFA, Frische, Identitaets- und Geraetebindung bleiben erhalten.
[Ursache, Abnahme und Auslieferungsstand](CLUBUNIO-MOBILE-MFA-STEPUP-20261205.md).

## Praezisierung App-Kontoerstellung (05.12.2026)

- [x] App-Adapter fuer neue Keycloak-Identitaeten und inaktive Backend-Freigabe vorbereitet.
- [x] Vorhandene Benutzer, Rechte und lokale OIDC-only-Passwortsperren erhalten.
- [x] 91 Backendtests, Keycloak-Kopie und vollstaendige Flutter-Pruefungen bestanden.
- [x] Native Stage-/PROD-Kopien je32 Checks,352/353 Tabellen und Versand0 geprueft.
- [x] Master-Admin-Anmeldung und direkte Realm-Selbstregistrierung aus, Passkeys/Reset erhalten.
- [x] Abschliessende Stage-/PROD-Kopien je33 Checks mit tatsaechlicher Servicekonfiguration.
- [x] PROD-Gate e750f1309756482d8f558390f8607a67 aktiviert,273 Checks und0 Wiederholwrites.
- [x] Stage-/PROD-App-Flags gezielt freigegeben, vier echte DE/EN-Einstiegsproben200.
- [x] Falschen FPM-Dienstnamen korrigiert, Teilstand exakt geprueft statt Daten zurueckzusetzen.

Native Biometrie bleibt pro Geraet; der neue Einrichtungshinweis kommt erst mit
einem spaeteren nativen Build. Vollstaendige Offline-Pruefung vor jedem Push bleibt Pflicht.

[Umfang und Abnahmegrenzen](CLUBUNIO-APP-REGISTRATION-CORRECTION-20261205.md).

## Kontoerstellung und Passkeys im gemeinsamen Realm (05.12.2026)

Historischer Zwischenschritt: direkte Selbstregistrierung danach wieder aus,
aktueller App-Ablauf und abschliessende Abnahme stehen oben.

- [x] Explizite Realmfreigabe einschliesslich DEV, E-Mail-Bestaetigung bleibt Pflicht.
- [x] Neue Konten ohne automatische Vereins-/Dossier-/Adminrechte; keine Faktoren kopieren.
- [x]17 native Identitaetschecks und vier Offline-Schutztests, fuenf App-Biometriefaelle.
- [x] PROD-Gate273 Erhaltungschecks, Schema192 erhalten, Wiederholung0Writes, kein Live-Delta.
- [x] Stage/PROD in DE/EN: Registrierung und Passkey-Autofill sichtbar, HTTP200.
- [x] Engen Pruefhelferfehler separat korrigiert und Abnahme vollstaendig wiederholt.

Allgemeiner Versand bleibt gesperrt. Benutzer richten ihren Passkey selbst ein;
App-Biometrie braucht eigenen Geraeteprompt im Profil. Keine Store-/App-Auslieferung.
[Migrationsgrenzen, Abnahme und Rueckweg](CLUBUNIO-IDENTITY-REGISTRATION-PASSKEYS-20261205.md).

## Owner-ERPNext DEV/Stage am Pi abgeschlossen (04.12.2026)

- [x] Beide Owner-Kunden-/Supportinterfaces ausschliesslich an ERPNext Pi angebunden.
- [x] Getrennte API-Konten, Namespaces und begrenzte Synchronisationsdienste aktiv.
- [x] Additive Migration, 345/348 Erhaltungspruefungen, je 15 native und vier API-Checks.
- [x] Sicherungen verifiziert und Wiederherstellung geprobt; keine Altdaten exportiert.
- [x] PROD-Dateien/-Konfiguration unveraendert; keine Finanz- oder Nachrichtenfreigabe.

[Release, Migrationsbelege und Wiederanlauf](CLUBUNIO-OWNER-ERPNEXT-PI-20261204.md).

## Abschluss ohne Versand bis PROD (04.12.2026)

- [x] Zentrale Mail-/Push-/Keycloak-Sperre auf allen Instanzen, je22 native Checks.
- [x] Keine Datumsautomatik; Freigabe fruehestens10.12., vorher Outbox pruefen.
- [x] Lokale Rechnungspruefung und persistente Transferbelege auf PROD,
  Migration192,55 native Checks, Gate273 Erhaltungschecks, Wiederholung0Writes.
- [x] Quellvarianten, Fach-/Rechnungshistorie und bestehende Konfiguration erhalten.
- [ ] Echte Stage-Testverbindung/Transferabnahme und spaetere produktive Bexio-Freigabe.

[Versand](CLUBUNIO-MESSAGE-DELIVERY-20261204.md),
[Migration, Sicherung, Abnahme und Wiederanlauf](CLUBUNIO-AGENT-BILLING-PROD-20261204.md).

Direkte Apple-Wallet-/Meta-Transporte ebenfalls gesperrt; PROD-Unterkontakt-
pruefung nachgezogen. Android0.1.0(29) intern verfuegbar, DEV/Stage-Katalog29.
Kein oeffentlicher App-Release oder PROD-Updatebanner.
[Android-Abnahme und Testzugang](https://github.com/davide-peixoto/clubunio_mobile/blob/main/docs/REGRESSION-ANDROID29-20261204.md).

## Bexio-Rechnungsagent DEV/Stage (04.12.2026)

- [x] Bestaetigter Transfer, vor POST dauerhaft gespeicherter eindeutiger Claim.
- [x] Empfaenger samt Rechnungsanschrift, alle Positionen, Steuer/Waehrung/Betrag pruefen.
- [x] Unklare Ergebnisse nur lesend klaeren; Audit, Providerwechselsperre und PROD-Grenze.
- [x] Additive Ledger-Migration, minimale Rechte und je54 native Rollbackchecks.
- [ ] Eigene Stage-Bexio-Verbindung und kontrollierter echter Test-POST.
- [ ] Echte Vereinsbuchhaltung/PROD separat freigeben und durch Release-Gate pruefen.

[Abnahme, Grenzen und Rueckweg](CLUBUNIO-AGENT-BEXIO-20261204.md).

## Owner-Kundenstamm und ERPNext-Support (04.12.2026)

- [x] Aktiven Zammad-Handoff durch ERPNext-Issues ersetzen; historische Daten erhalten.
- [x] Eigenes Owner-Kundencockpit, eindeutige Referenzen und bestaetigte Zuordnung.
- [x] Nur freigegebene Eskalationen exportieren; Antworten explizit veroeffentlichen.
- [x] DE/EN, Dublettenschutz, Finanzrechte gesperrt, lokale/native Kopietests.
- [x] PROD: Gate272 Erhaltungschecks, Wiederholung0Writes, echte API4Checks, HTTPS200.
- [ ] DEV/Stage separat mit eigener Konfiguration nachziehen.

Details: [ERPNext Owner-Support](CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md).

## Rechnungsagent: erster lokaler Ausbau (04.12.2026)

- [x] Saisonwahl, paginierte Pruefung aktiver Saisonspieler und Ausnahmeklassifikation.
- [x] Einzelbestaetigte Beitragsentwuerfe mit Zustandspruefung und Dublettenschutz.
- [x] Bestehender Bexio-Status-/Betragscheck mit ausdruecklich begrenztem Pruefumfang.
- [x] DEV/Stage bereitgestellt:je40 native Rollbackchecks, Testdaten0, Versand0,
  Health200; Konfiguration und PROD-Dateien erhalten. Kein PROD-Release.
- [ ] Produktiver Bexio-Transfer und vollstaendiger Empfaenger-/Positionsabgleich.
- [ ] Dauerhafte Auftraege, Hintergrundueberwachung und Planungskorrekturen.

[Stand, Grenzen und Migration](CLUBUNIO-AGENT-BILLING-20261204.md).

## Anmeldungsprozess und App-Statuszugang (04.12.2026)

Zugangseinladungen, Vertreterfreigabe, OIDC und Status-only Web/App installiert.
DEV/Stage/PROD69/162/96 Bestandsantraege uebernommen;55/112/73 akzeptierte Faelle
historisch abgeschlossen. Keine automatischen Mitglieder-/Elternrechte,
E-Mail-Konto-Uebernahme oder neuen Konten. Prozess aktiv, Versand getrennt aus.
Native24/37/24 Checks,122 lokale Tests und PROD-Gate269 Erhaltungschecks erfolgreich.
[Release und Rueckweg](CLUBUNIO-REGISTRATION-PROCESS-PROMOTION-20261204.md).
[Migration, Sicherheitsgrenzen und offene Abnahme](CLUBUNIO-REGISTRATION-APP-ONBOARDING-20261204.md).

## Restabnahme mit isolierten Stage-Daten

- [x] U18-Aufnahme mit gesetzlicher Vertretung und negativen Consentfaellen.
- [x] Lizenznachweise, Saisonbeitrag, Freigaben und idempotenter Rechnungsentwurf.
- [x] Datenschutz: Elternfreigabe/Widerruf, Mandantengrenzen, Office-Ticketabschluss.
- [x]35/26 native Stage-Checks, vollstaendiger Rollback, Versand0; alte QA-Konten gesperrt.
- [x] Lokale Regressionen und DE/EN-Formular-Markuppruefung erweitert.
- [ ] Mobile Browser-Sichtpruefung nach Entsperren des Windows-Desktops.
- [ ] Echte App-Bedienung auf iOS-/Android-Testgeraeten gemeinsam abnehmen.

Kein Runtime-Deployment erforderlich; DEV/PROD unveraendert.
[Ergebnisse und genaue Abnahmegrenzen](CLUBUNIO-REMAINING-QA-20261204.md).

## PROD-Delta: lokale Aenderungen und Vertreter schuetzen (04.12.2026)

- [x] Native Tabellen, lokale Zeilen und additive Felder im Import vor Commit pruefen.
- [x] Alte Eltern-/Empfaengermutationen kanonischer Dossiers zur Pruefung stoppen;
  Vertreter-/Rechnungsmigration nicht erneut ausfuehren, keine Rechte aktivieren.
- [x]128 Fachtests/1034 Assertions,16 Wrappertests und DE/EN3079 Schluessel.
- [x] Frische PROD-Kopien, Wiederholung0Writes, Konflikt-/Triggerrollback;
 348 interne und268 Release-Erhaltungschecks,95 Integrationstabellen.
- [x] Wrapper/Importer separat gegated aktiviert; Live-Baseline/Ledger, zehn
  native Bereiche und private App-Konfiguration unveraendert, HTTPS200.

Kein Live-Delta gestartet;12-Stunden-Takt und Mapping-/Baselineversion bleiben.
[Abnahme, neue Migrationsregeln und Rueckweg](CLUBUNIO-DELTA-PRESERVATION-20261204.md).

## Vertreter-Tab: Renderfehler auf PROD beheben (04.12.2026)

- [x] Null-Query im PROD-Log und neuem Regressionstest reproduziert;
  Filament-Injektionsparameter korrigiert, bestehende Beziehung/Scope erhalten.
- [x]64 Tests/408 Assertions und DE/EN erfolgreich; sechs bestehende native
  Opt-in-Checks uebersprungen. Keine neuen UI-Texte.
- [x] Frische PROD-Kopie und native Liveabnahme mit je13 READ-ONLY-Checks:
  befuellte/leere Dossiers in DE/EN vollstaendig gerendert, Fremdmandant gesperrt.
- [x] PROD-Gate268 Erhaltungschecks, Wiederholung0Writes, Schema/Runtime
  unveraendert. Eine native Datei mit erhaltenen ACLs, Bootstrap als Runtime-
  Benutzer und HTTPS200; keine Daten-/Rechte-/Konfigurationsmigration.
[Nachweise und Rueckweg](CLUBUNIO-REPRESENTATIVE-TAB-20261204.md).

## SV Sissach Vereins-KI auf allen Instanzen freigegeben (04.12.2026)

DEV/Stage/PROD verifiziert und aktiviert, Datenschutz bestaetigt; auf expliziten
Benutzerwunsch identisches PROD-Projekt und gleicher Key, je USD30 Monatsbudget.
Echte Verbindungen HTTP200 samt Bildmodell; keine kostenpflichtigen Testbilder.
PROD-Gate268 Erhaltungschecks, Wiederholung0Writes, Schema/Runtime unveraendert.
[Abnahme, Ausnahme und Rueckweg](CLUBUNIO-SVS-AI-ACTIVATION-20261203.md).

## Mitgliederdubletten auf PROD zusammengefuehrt (04.12.2026)

3909 auf4816 und4771 auf4794:13 Rechnungen, fuenf Bexio-Verknuepfungen und alle
gefundenen Abhaengigkeiten erhalten; Altzeilen entfernt. Alte Import-/Bexio-
Identitaeten bleiben am Ziel erhalten.36 Tests/618 Assertions, je15 native
Pruefungen, PROD-Gate268 Erhaltungschecks und Delta-Wiederholung0Writes gruen.
Schema188 unveraendert, HTTPS200; DEV/Stage unveraendert.
[Merge, Historie und Rueckweg](CLUBUNIO-MEMBER-MERGE-20261203.md).

## Browserabnahme Stage/PROD: sichere Teilpruefung (03.12.2026)

Datenschutzseiten DE/EN auf beiden Zielen sichtbar geprueft; anonymes
Aufnahme-Backoffice fuehrt zum richtigen Keycloak-Client mit PKCE. Keine
realen Daten/Benachrichtigungen veraendert. PROD hat keine Testkonten;
Freigabe fuer isolierten QA-Mandanten steht aus. Angemeldete Aufnahme-,
Datenschutz-Schreib- und MFA-Abnahme ausdruecklich noch nicht abgeschlossen.
[Pruefmatrix, Zugangsblocker und sicherer Folgeablauf](CLUBUNIO-BROWSER-ACCEPTANCE-STAGE-PROD-20261203.md).

## Rechnung an Mitglied selbst auf allen Instanzen (03.12.2026)

Altersunabhaengige Auswahl und Standard fuer leere Formulare auf DEV/Stage/PROD.
Je25 native Checks, PROD-Kopie/Datenerhaltung und Wiederholung0Writes erfolgreich.
Android27 signiert/validiert, kein Store-Upload; iOS-Neubuild am Mac offen.
[Release und Abnahme](CLUBUNIO-BILLING-SELF-20261203.md).

## Bestaetigte Verbandszuordnungen auf PROD (03.12.2026)

16 direkt bestaetigte Dossiers um53 Felder korrigiert/ergaenzt; erneuter
Abgleich0Writes. PROD-Gate268 Checks, separate Daten-/Deltawiederholung0Writes,
346 andere Tabellen erhalten, verschluesselte Sicherung und HTTPS200.
Zwei bestaetigte Dubletten-Merges am04.12.2026 abgeschlossen;
vier unbekannte Quellzuordnungen offen. DEV/Stage und Original-XLS unveraendert.
[Umfang, Kopieabnahme und Merge-Pendenzen](CLUBUNIO-ASSOCIATION-REVIEWED-20261203.md).

## KI-Menuebilder im Clubhaus (03.12.2026)

Manuelle Bilderstellung mit privater Vorschau, Uebernehmen/Verwerfen und
Veroeffentlichung ueber den Menue-Snapshot. Vereins-KI samt Budget/Freigabe
erforderlich; keine automatische Generierung oder Wiederholung. DEV/Stage/PROD
installiert, PROD-Gate268 Erhaltungschecks und0 Wiederholwrites.
Lokal61 Tests/373 Assertions, DE/EN3079 Keys;
je26 native Rollbackchecks ohne kostenpflichtige Provideraufrufe. Keine DDL,
Demo-Inhalte nur DEV/Stage. [Bedienung und Releasebeleg](CLUBUNIO-CLUBHOUSE-MENU-IMAGES-20261203.md).

## Vollstaendige AHV in berechtigten Dossiers (03.12.2026)

DEV/Stage/PROD: eigene und berechtigt zugeordnete Dossiers zeigen die volle AHV
im Web und in der vorhandenen App. Eltern-/Teamrechte werden frisch geprueft;
fremde Dossiers und Kontaktlisten geben keine AHV aus. Speicherung verschluesselt.
Je25 native Pruefungen, vier lokale Tests/elf Assertions, DE/EN3079 Schluessel,
PROD-Gate268 Erhaltungschecks und HTTPS200. Kein Schema-/Live-Datenimport;
Pruef-XLS und manuelle Zuordnungsfaelle unveraendert.
[Zugriff, Abnahme und Rueckweg](CLUBUNIO-MEMBER-AHV-20261203.md).

## Rollen-MFA auf Stage und PROD aktiviert (03.12.2026)

Vier echte Keycloak-Proben und je29 native Rollbackchecks erfolgreich.
Bereits verknuepfte Mitglieder koennen auch bei deaktivierten Einladungen
ins Portal; Admin/Office/TL und Plattform weiterhin zwingend mit MFA.
PROD-Gate268 Erhaltungschecks, Wiederholung0Writes, Schema unveraendert;
HTTPS200 und alle drei Policyflags true. DEV unveraendert. Aufnahme und
Datenschutz waren bereits vollstaendig ausgerollt, nicht erneut migriert.
[Releasebeleg, Abnahmegrenzen und Rueckweg](CLUBUNIO-ROLE-MFA-STAGE-PROD-20261203.md).

## Clubhaus Signage auf Stage/PROD (03.12.2026)

- [x] Funktion DE/EN mit exakt geprueften Dateien auf Stage und PROD uebernommen.
- [x] Stage:3 Demokarten/20 Artikel/4 Demo-Sponsoren; bestehende Inhalte erhalten.
- [x] PROD:keine Demokarten, Demo-Sponsoren oder Demo-Foto installiert.
- [x] Je15 native Rollbackchecks,56 Fachtests/345 Assertions, HTTPS/Health200.
- [x] PROD mit frischer Kopie,268 Erhaltungschecks, Wiederholung0Writes und
  exaktem Schema-/Runtime-Abgleich durch den verbindlichen Wrapper aktiviert.

Keine DDL, keine Live-Delta-Schreibzugriffe. DEV-Demo bleibt erhalten.
[Freigabe, Migration und Rueckweg](CLUBUNIO-CLUBHOUSE-SIGNAGE-PROMOTION-20261203.md).

## Provider-Nachabnahme erfolgreich (03.12.2026)

Vier echte Providerchecks erfolgreich:42 Azure- und31 native DEV-Assertions.
Keine neue Rechnung/Versand/Zahlung, keine Runtime-Promotion. Chrome-Datenschutz
DE/EN sichtbar; interaktive DEV-Abnahme wartet auf Login/MFA.
[Nachweis und Grenzen](CLUBUNIO-PROVIDER-BROWSER-ACCEPTANCE-20261203.md).

## Passwort vor MFA nur einmal (03.12.2026)

Web-Rollen-Step-up verwendet die bestehende Fuenf-Minuten-Frische statt
max_age=0; Konto-/Subjectbindung und MFA bleiben zwingend. Fehler mit echtem
DEV-Provider reproduziert, korrigierter MFA-Abschluss signiert geprueft.
DEV/Stage/PROD je22 native Checks; PROD-Gate268 Erhaltungschecks bestanden.
[Abnahme, Release und Rueckweg](CLUBUNIO-MFA-STEPUP-20261203.md).

## Migrierte Ba-Absagen in der Platzplanung (03.12.2026)

- [x] Ursache nachgewiesen: Absagestatus vorhanden, datierte Platzfreigaben
  fehlen; geschuetzte Altlinks liefern keinen automatischen Herkunftsnachweis.
- [x] Bestaetigte fuenf Dezembervorkommen explizit ueber regulaeren Planner
  abgesagt, Wochenzeiten/Mannschaftstermine/geschuetzte Quelllinks erhalten.
- [x] Frische Kopie:346 andere Tabellen unveraendert, Wiederholung0Writes,
  automatische Ba-Planung erzeugt nichts neu; alte Meldungen nicht veroeffentlicht.
- [x]68 Regressionstests/716 Assertions, DE/EN und PROD-Gate268 Erhaltungschecks;
  nativer Livekalender/Signage-Projektion ohne die Belegungen, HTTPS200.

Kein allgemeines Raten historischer Links, keine Schema-/Mapper-/Baseline-
aenderung und kein Delta-Livemerge. DEV/Stage unveraendert.
[Genauer Umfang, Sicherungen und Rueckweg](CLUBUNIO-BA-TRAINING-CANCELLATIONS-20261203.md).

## Clubhaus Signage auf DEV (03.12.2026)

- [x] TV-Modus mit Tagesangebot, Preisen, Tagesspielen und Sponsorenrotation.
- [x] ClubUnio-/aktiviertes Vereinsdesign und DE/EN-Menuevarianten.
- [x] Eigener Signage-Kanal, Publikationssnapshots und geschuetzte Entwurfsvorschau.
- [x] 20 SV-Sissach-Demoartikel, Tagesangebot und vier DEMO-Logos intern vorbereitet.
- [x] 56 Fachtests, 15 native Rollbackchecks, 24 Browserlayouts und HTTPS geprueft.
- [ ] Angemeldete interaktive Vereinsabnahme und echte Sponsorlogos.
- [ ] Bewusste Karten-/Bildschirmfreigabe; Stage/PROD-Promotion separat.

Keine DDL, Bestandsdaten erhalten; oeffentlicher DEV-Clubhaus-Schalter aus.
[Release, Daten und Rueckweg](CLUBUNIO-CLUBHOUSE-SIGNAGE-20261203.md).

## Aufnahme und Kontodatenschutz ausgeliefert (03.12.2026)

DEV186, Stage187, PROD188 Migrationen; je53 native Rollbackchecks erfolgreich.
PROD-Gate268 Datenerhaltungschecks, Kopiedelta konfliktfrei/Wiederholung0Writes;
kein Live-Import, Health und DE/EN-Datenschutzseiten200. Chrome-Endabnahme wegen
DNS-Fehler separat offen. Android26 lokal signiert/validiert; Geraeteabnahme offen. Keine automatische
Altantragsuebernahme oder Storeveroeffentlichung. [Releasebeleg](CLUBUNIO-ADMISSION-PRIVACY-RELEASE-20261203.md).

## Clubhaus-Demokarten SV Sissach auf DEV (03.12.2026)

Drei unveroeffentlichte DEMO-Karten mit 20 Positionen fuer Softdrinks, Biere
und kleine Clubhauskueche angelegt; DE/EN, Beispielpreise und Mengen gepflegt.
Bestandskarte erhalten, Wiederholung ohne neue Datensaetze, keine DDL oder
Stage-/PROD-Aenderung. Strukturierte Sprachvarianten fuer Signage noch offen.
[Daten, Pruefung und Rueckweg](CLUBUNIO-CLUBHOUSE-DEMO-20261203.md).

## Eindeutige Verbandsdaten auf PROD uebernommen (03.12.2026)

Nach ausdruecklicher Freigabe81 Dossiers um216 Angaben korrigiert/ergaenzt,
darunter zehn Geburtsdaten,78 PersonIDs und eine fehlende eigene E-Mail.
Bestehende E-Mails, Namen, Adressen und Nominierungen erhalten. Kopieabnahme
mit Datenwiederholung0Writes und erhaltenen Korrekturen nach Delta-Merge.
PROD-Gate257 Erhaltungschecks gruen, Schema/Runtime unveraendert, HTTPS200;
DEV/Stage unveraendert.22 Quellfaelle und gezielte Kennnummernausnahmen offen.
[Freigabe, Abnahme und Rueckweg](CLUBUNIO-ASSOCIATION-AUTHORISED-20261203.md).

## Gesamtcheck bereinigt und in CI abgesichert (03.12.2026)

Alle126 zuvor fehlgeschlagenen Tests bereinigt. Vollstaendige Suite auf Windows
und Linux:je2299 bestanden,0Fehler;1295 Opt-in-Checks weiterhin uebersprungen.
Gesamte Regression jetzt automatisch in CI, separater Plattform-/PostgreSQL-Lauf
ebenfalls gruen. DEV/Stage/PROD mit je17 nativen Rollbackchecks, PROD-Gate mit257
Erhaltungschecks bestanden; keine Datenmigration, alle Healthchecks200.
[Ursachen, Abnahme, CI und Rueckweg](CLUBUNIO-SUITE-FIXES-20261203.md).

## Mitgliederdossier nach Speichern aktuell (03.12.2026)

Nach erfolgreicher Bearbeitung werden die bestehende Seiteninstanz und geladene
Beziehungen erneuert: Stammdaten, Titel, Kontaktlinks und Status-/Typbezeichnungen
zeigen sofort den gespeicherten Stand. DEV/Stage/PROD mit je17 nativen
Rollbackchecks,71 Tests/437 Assertions und DE/EN geprueft. PROD-Gate mit257
Erhaltungspruefungen,0 Importaenderungen, Schema unveraendert; HTTPS200.
[Ursache, Abnahme und Rueckweg](CLUBUNIO-MEMBER-VIEW-REFRESH-20261203.md).

## Rechnung an Mitglied nach Geburtsdatum-Korrektur (03.12.2026)

Empfaengerauswahl beruecksichtigt jetzt das aktuelle Geburtsdatum und die Firma
im Bearbeitungsentwurf. Volljaehrige koennen sofort Mitglied selbst waehlen;
vorhandene Nominierungen bleiben explizit. DEV/Stage/PROD mit je18 nativen
Rollbackpruefungen,69 Tests/419 Assertions und DE/EN geprueft. PROD durch
Release-Gate mit257 Erhaltungschecks,0 Importaenderungen und unveraendertem
Schema ausgeliefert. [Ursache, Abnahme und Rueckweg](CLUBUNIO-MEMBER-BILLING-DRAFT-20261203.md).

## Historische Materialdaten abgeglichen (03.12.2026)

DEV/Stage/PROD separat lesend geprueft, 40 PDF-Varianten hashverifiziert.
PROD: zwoelf bestaetigte historische Uebergaben, sechs offene Quittungen und
ein Nichtmaterial-Testbeleg; DEV nur ein Testbeleg, Stage keine Altquittung.
Keine heutigen Bestaende ohne Inventurbestaetigung erfunden. Private Fallliste
erstellt; Bestandsbuchung bleibt bis zur Verbleib-/Zustandsklaerung offen.
[Nachweise, Fortsetzung und Rueckweg](CLUBUNIO-MATERIAL-HISTORY-20261203.md).

## Websiteanfragen im ERPNext-CRM (03.12.2026)

Formularanfragen werden verschluesselt zwischengespeichert und automatisch als
Lead/Anfragenotiz uebernommen. Dedupe, Wiederholungen und DE/EN geprueft;
vorhandene Leadangaben/Status erhalten. Private Bridge ohne ERP-Webzugangsdaten.
[Abnahme, Sicherung und Rueckweg](CLUBUNIO-WEBSITE-CRM-20261203.md).

## Gefuehrte Aufnahme (03.12.2026)

Web/App-Fachablauf mit Trainerfeedback, BO-Aufnahme, Lizenzsperre und separatem
Beitragsentscheid umgesetzt; additive DEV-Migration nach Restore-/Rollbackprobe.
Keine automatische Uebernahme offener Altfalle, keine Ruecksetzung abgeschlossener
Aufnahmen/Rechnungen. Weitere PROD-Nachlaeufe nur ueber den verbindlichen
SVS-Release-Gate. Basis inzwischen separat auf Stage/PROD
ausgeliefert. DEV-Verwaltungsabnahme im integrierten Browser: Erwachsenenaufnahme,
U18-Einverstaendnis, Lizenz,50%-Entscheid und Warteliste. Drei weitere Dialog-/
Performance-/Tab-Korrekturen nur DEV,74 Tests/537 Assertions und26 native Checks.
Volle TL-/U18-Aufnahme-/Geraeteabnahme und Folgepromotion weiter offen.
Separater TL-Testzugang im DEV-Demo angelegt: aktuelle Fachzuordnung und acht
Zugriffschecks geprueft; normale MFA-Ersteinrichtung und TL-Browserabnahme offen.
DEV-Altdatenprobe14 Aufnahmen/55 unveraenderte
historische Annahmen, Wiederholung0Writes, vollstaendiger Rollback; noch keine
dauerhafte Uebernahme. Zielbezogene Promotionhelfer vorbereitet/offline geprueft,
native Stage-/PROD-Kopieabnahme weiterhin vor jedem Einsatz erforderlich. Alte
Plaene vor dem inzwischen installierten Aufnahmeschema nicht wiederverwenden.
[Schritte, Nachweise und Rueckweg](CLUBUNIO-ADMISSIONS-20261203.md).

## ERP-Anmeldung mit ClubUnio beschriftet (03.12.2026)

Button DE/EN: «Anmelden mit ClubUnio» / «Login with ClubUnio».
Nur Anzeigename angepasst; Provider-ID, Callback, MFA und Zugangsdaten erhalten.
[Abnahme und Release](CLUBUNIO-ERPNEXT-KEYCLOAK-20261203.md#anzeigename-clubunio-03122026).

## ERPNext: Schweizer Paket produktiv (03.12.2026)

Swiss Accounting Software0.0.6 nach nativer Kopieabnahme und PROD-Gate installiert.
Manuelle CH-QR-Werkzeuge mit109 DE/EN-Texten; Zahlungsautomatisierung hart gesperrt.
36 Regressionstests, QR-PDFs DE/EN, HTTP403-Sperre und Restore von805 Tabellen
erfolgreich. Vorhandene Gesellschaft und Fachdaten erhalten; ERP-Mail/Scheduler pausiert.
[Release, Abnahme und Rueckweg](CLUBUNIO-ERPNEXT-SWISS-20261203.md).

## ERPNext mit Keycloak und persoenlichem Administrator (03.12.2026)

Nativer Keycloak-Login und `info@clubunio.com` als System-/Vertriebsadministrator
mit44 Verwaltungsrollen aktiviert. Eigener OIDC-Client, exakter HTTPS-Callback,
Plattform-MFA-ACR und gesperrtes Social-Signup. Kopie-/HTTP-Pruefungen und
PROD-Gate257 Erhaltungspruefungen erfolgreich; Sicherung mit797 Tabellen restauriert.
Firmenassistent offen, keine Website-/SMTP-Umschaltung.
[Einrichtung, Abnahme und Rueckweg](CLUBUNIO-ERPNEXT-KEYCLOAK-20261203.md).

## ERPNext-Produktivsoftware bereitgestellt (03.12.2026)

Eigener ERPNext16.62.0/Frappe16.62.1-Stack auf `erp.clubunio.com`, separate
MariaDB11.8.10 und Redis8.6.8; RunCloud-MariaDB11.4.13 unveraendert. HTTPS,
Administratorlogin, leere CRM-APIs und797 Tabellen per Restore geprueft.
PROD-Gate257 Erhaltungspruefungen, Wiederholung0Writes; ClubUnio unveraendert.
Firmenassistent bleibt offen; SMTP/Scheduler pausiert und Website nicht umgestellt.
[Release, offene Einrichtung und Rueckweg](CLUBUNIO-ERPNEXT-PRODUCTION-20261203.md).

## Alte migrierte Rechnungen aus Standardansicht nehmen (03.12.2026)

- [x] Betreiber erweitert Freigabe auf alle alten Backend-Rechnungen: positive
  Migrations-ID, beendete eigene Saison, keine Bexio-ID/-Importprovenienz.
- [x] Ansichtsfilter statt Loeschung/Quellflag: Backend/Dossiers, Portal und
  App-Standardliste; Archivfilter beziehungsweise App-Historie bleiben erhalten.
- [x] Finanzuebersichten angepasst; keine Rechte-, Betrag-, Saldo-, Positions-,
  Baseline- oder Provideraktion. Aktuelle und Bexio-Rechnungen bleiben sichtbar.
- [x]58 Tests/851 Assertions, DE/EN und native READ-ONLY-PROD-Kopie:6'360 von
  9'735 aktiven Belegen archiviert,3'375 sichtbar, mit Archivfilter alle erreichbar.
- [x] PROD-Gate257 Erhaltungspruefungen, Wiederholung0 Writes; verlorene Datei-
  ACLs separat ueber Gate restauriert und Deploy-Helfer gehaertet. Bootstrap
  als App-Benutzer, HTTPS200 und Browserfilter3'375/9'735/3'375 erfolgreich.
[Umfang, Release und Rueckweg](CLUBUNIO-LEGACY-INVOICE-ARCHIVE-20261203.md).

## Hilfebibliothek App/Web erweitern (03.12.2026)

- [x] Neue Einstellungen und Abläufe anhand des aktuellen Fachstands ergänzt:
  34 App-/60 Web-Anleitungen jeweils DE/EN, stabile bestehende Themen-IDs.
- [x] Modulfreigaben, Material, Clubhaus, Trainingsänderungen, Vertretungen,
  Check-in, Support/Updates und neue Verwaltungsabläufe mit konkreten Schritten.
- [x] Bestehende Chat-/Materialrückgabeanleitung angepasst; Bildübersichten lokal
  reproduziert, Übersetzungen und bestehende Hilfekatalogtests geprüft.
- [x] Auf Benutzerauftrag Stage/PROD gezielt ausgeliefert: je 62 Dateien,
  766 native und 69 HTTPS-Prüfungen inklusive aller 56 Bildhashes erfolgreich.
- [x] PROD-Gate: frische Kopien, exaktes Schema/Runtime, 257 Erhaltungsprüfungen,
  konfliktfreies Kopiedelta, Wiederholung 0 Writes; Importvertrag gebunden.
- DEV bleibt gemäss gewähltem Zielumfang unverändert. Geräteprüfung der Hilfe
  bei der nächsten regulären App-Abnahme; kein neuer Build für diese Inhalte.
[Releasebeleg und Rückweg](CLUBUNIO-HELP-LIBRARY-RELEASE-20261203.md).
[Inhalt, Quellen, Prüfungen und Migrationsweg](CLUBUNIO-WIKI.md).

## App-Anmeldung Stage/PROD reparieren (02.12.2026)

- [x]404 auf beiden Instanzen reproduziert: mobile Anmeldung faelschlich am
  Einladungsschalter gekoppelt, dazu alter nativer Pairing-Browserstart.
- [x] Bestehende Identitaeten getrennt von neuen Einladungen, Sicherheitsregeln
  erhalten;39 Tests/224 Assertions und beide nativen Kopie-Logins erfolgreich.
- [x] Stage gezielt installiert und echter HTTPS-Einstieg bis Keycloak geprueft.
- [x] PROD-Gate erfolgreich:257 Erhaltungspruefungen, konfliktfreies
  Kopiedelta/Wiederholung0 Writes; drei Dateien gezielt installiert und
  echter HTTPS-Einstieg bis Keycloak200/302, Health beider Instanzen200.
- [ ] Benutzer bestaetigt die erneute echte iPhone-Anmeldung/Rueckkehr.
[Ursache, Nachweise und Rueckweg](CLUBUNIO-MOBILE-LOGIN-REPAIR-20261202.md).

## SV Sissach: PROD-Startpaket (02.12.2026)

- [x] SMTP-Werte aus freigegebener PHPMaker-Konfiguration verschluesselt
  eingetragen; Versand deaktiviert, keine Testmail/Einladung.
- [x] Kiona Degen und Alban Zeqiri aktiviert und mit bestehenden Keycloak-
  Identitaeten als Vereinsadmins verknuepft; keine Plattformadmin-Rollen.
- [x]28 Mannschaften automatische Termine,374 neu/14 vorhandene geschuetzt;
  Wiederholung0 Aenderungen, Aussenplaetze konfliktfrei, Hallen unveraendert.
- [x] SFV alle sechs Stunden und stille Terminplanung alle15 Minuten;
  beide PROD-Probelaufe erfolgreich. Kopie/Release-Gate/Sicherung geprueft.
- [x] Custom Domain my.svsissach.ch inaktiv und kontextgebundenen /signage-
  Alias vorbereitet; bisherige zentrale Signage-Adresse weiter erreichbar.
- [ ] Spaeter DNS/TLS/RunCloud und Custom-Origin-OIDC pruefen, Domain nativ
  verifizieren und aktivieren; aktuell weiterhin altes Backend an dieser Domain.
- [ ] Albans E-Mail-Verifikation abschliessen; SMTP-Versand bei Bedarf separat
  aktivieren und echten Versand pruefen. Bexio-Prueffaelle siehe unten.
[Betriebsnachweise, Sicherungen und Rueckweg](CLUBUNIO-SVS-PROD-STARTUP-20261202.md).

## Einmaliger Bexio-Historienabgleich PROD (02.12.2026)

- [x] Eigene OAuth-Verbindung und Firma Sportverein Sissach bestaetigt.
- [x]3'361 Rechnungen lesend erfasst, auf PROD-Kopie importiert und wiederholt;
  2'937 neue Spiegel via Release-Gate nach PROD uebernommen, Browser geprueft.
- [ ]424 Prueffaelle fachlich klaeren:416 bestehende Bindungen,6 Mitglieder-
  zuordnungen,2 nicht erreichbare Kontakte;13 nicht gefundene Altverweise erhalten.
- [ ] Einzelne vorhandene Originalpositionen-Dialoglabels auf native UTF-8-
  Auslieferung pruefen; Quellfreitexte unveraendert lassen.
[Ergebnis und Sicherungen](CLUBUNIO-BEXIO-HISTORY-PROD-20261202.md).

## Lieferantenbranding und Store-Reviewvorbereitung (02.12.2026)

- [x] Mobile: globale U-/Powered-by-Signatur, Badge auf Vereinsicons und native
  Startbildsignatur; Core/SVS-Test Android lokal gebaut. DE/EN-Storeentwuerfe,
  Screenshotplan und reproduzierbare lokale Grafikexporte vorbereitet.
- [x] Stage: isolierter synthetischer Demoverein184 mit zwei reservierten,
  deaktivierten Reviewkonten, Team/Trainings und eigener privater Ablage;
  Isolation und Wiederholung nativ geprueft. Keine PROD-/Storeaenderung.
- [ ] Keycloak-Zugang/Verknuepfung, Aktivierung und echte iOS-/Android-Reviewlogins;
  passender separater Reviewweg fuer feste Vereinsbuilds, neue Screenshots und
  gemeinsame Storepflege. Keine funktionierenden Reviewlogins behaupten.
[Nachweis und offene Schritte](CLUBUNIO-STORE-REVIEW-PREPARATION-20261202.md).

## PROD: Owner-Support bis zur Bexio-Verbindung (02.12.2026)

- [x] Fehlende Middleware-Einbindung gezielt installiert, native Loginpolicy erhalten.
- [x] Frische PROD-Kopie und Release-Gate:257 Erhaltungspruefungen,
  Merge/Wiederholung0Writes; echter Browser erreicht Bexio-Seite im Supportmodus.
- [x] Betreiber hat Bexio-OAuth abgeschlossen; einmaliger historischer
  Rechnungsabgleich erfolgt, Details und verbleibende Prueffaelle oben.
[Nachweis und Rueckweg](CLUBUNIO-OWNER-PROD-WIRING-20261202.md).

## Freigabezentrale: Kontext statt blossen IDs (02.12.2026)

- [x] Alle vier vorhandenen Queues mit fachlichen Angaben und identischer
  Vorschau, gebuendelten eigenen Lookups, DE/EN und klaren Historienluecken.
- [x] DEV/Stage/PROD sieben Dateien installiert, keine DDL oder Datenaenderung;
  Freigabe-/Rechte-/Revisionslogik erhalten.22 Tests/241 Assertions, native
  READ-ONLY-Abnahmen und PROD-Desktop/Mobile ohne Ueberlauf.
- [ ] Altbeleg602 gegebenenfalls separat auf Positionsvollstaendigkeit pruefen;
  keine aktiven Positionen und kein belegter Ersteller vorhanden, nicht geraten.
[Umfang, Abnahmegrenzen, Sicherungen und Rueckweg](CLUBUNIO-APPROVAL-CONTEXT-20261202.md).

## Verbandsdaten ergaenzt und SFV-Dossier angebunden (02.12.2026)

PROD489 Dossiers um1301 fehlende Werte ergaenzt:488 PersonIDs,159 Passnummern,
121 J&S-Nummern,216 verschluesselte AHV und weitere fehlende Angaben.
Keine Bestandswerte oder Adressen ersetzt. DEV/Stage nur Schema/Code und
synthetische QA;0 weitere automatische Schreibkandidaten.102 Verbandsfaelle
zur manuellen Pruefung,42 bisherige Vertreter-Pendenzen unveraendert.
SFV-Clubdaten/Fotoproxy implementiert;7 SFV-Einstellungen aus PHPMaker-PROD
verschluesselt uebernommen. Bestehende SFV-API200, neue Clubrouten404;
SFV-Staging lehnt bestehende Zugangsdaten mit401 ab. Providerfreigabe offen. [Details, Sicherungen und Rueckweg](CLUBUNIO-ASSOCIATION-SYNC-20261202.md).

## Zwei bestaetigte Organisationen zugeordnet (02.12.2026)

PROD: Firma ClubUnio-ID4452 und Verband Mitgliedsnummer918 (ClubUnio-ID3333)
als Organisation erfasst und Rechnung an Mitglied gesetzt. Urspruengliche
Namen/Kontakte erhalten,42 Mitglieder-Migrationsfaelle verbleiben.
[Identitaetspruefung, Sicherung und Rueckweg](CLUBUNIO-CONFIRMED-ORGANISATIONS-20261202.md).

## Restfaelle geprueft und weitere Zuordnungen erledigt (02.12.2026)

PROD3 weitere Mitglieder ueber vollstaendigen Elternkontakt trotz unvollstaendiger
zweiter Elternangabe zugeordnet; Originale erhalten. Verbleibenden Anmeldungs-
Migrationsfall ebenfalls erledigt. Jetzt44 Mitgliederfaelle und0 Anmeldungs-
Reviews:32 ohne Geburtsdatum,12 Minderjaehrige ohne nutzbaren Elternkontakt.
129 Tests/791 Assertions und je48 native Rollbackchecks; DEV/Stage/PROD
gesichert nachgezogen. [Analyse, Details und Rueckweg](CLUBUNIO-REMAINING-REVIEWS-20261202.md).

## Anmeldungsformular und Katalogreferenzen (02.12.2026)

- [x] Bearbeiten sichtbar, Land/Nationalitaet komplett durchsuchbar;
  akzeptierte Anmeldungen und bestehende Rechte bleiben geschuetzt.
- [x] Vier Dateien auf DEV/Stage/PROD, DE/EN,41 Formtests/330 Assertions,
  je19 native Rollbackchecks und Stage-/PROD-Browserpruefung.
- [x] Folgepaket: Originalkataloge gefunden und95 PROD-/81 Stage-Refresh-
  Anmeldungen eindeutig ueber Codes/ISO3 korrigiert; darin die22 offenen Faelle.
  Kein manuelles Neuerfassen noetig, gueltige Auswahl/sonstige Daten erhalten.
  Backup/Restoreprobe, Idempotenz,49 Tests/340 Assertions und PROD-Browser gruen.
- [ ] Separate Import-Releasekorrektur vorbereitet, aber nicht aktiviert:
  eingebettete IDs umsetzen, bisherigen Quell-HMAC-Vertrag erhalten; bestehende
  Gesamtrehearsal und Betriebsfreigabe vor erneutem Import durchlaufen.
- [ ] DEV-Browserabnahme nach Behebung der DNS-Erreichbarkeit wiederholen.
[Auswahlregeln, Migrationspruefung und Rueckweg](CLUBUNIO-REGISTRATION-FORM-20261202.md).
[Originalwerte, Datenreparatur und Import-Nachlauf](CLUBUNIO-REGISTRATION-LOOKUP-RECOVERY-20261202.md).

## Sponsorstatus oder Mitgliederart ebenfalls Eigenempfaenger (02.12.2026)

DEV/Stage/PROD je39 weitere offene Sponsorfaelle auf Rechnung an Mitglied
gesetzt. PROD86→47 offene Mitgliederfaelle;1 Anmeldung separat unveraendert.
Status- und Artkatalog sauber getrennt, Verstorben nicht als Sponsor erkannt.
121 Tests/705 Assertions, je44 native Rollbackchecks und frische Restorepruefung.
[Regel, Zaehler und Rueckweg](CLUBUNIO-SPONSOR-REVIEW-RULES-20261202.md).

## Lieferanten und Eltern-Fallback nachgezogen (02.12.2026)

Status oder Mitgliederart Lieferant wie Firma behandeln; bisherige Mutter-/
Vaterdaten fuer Mitglieder und Anmeldungen nutzen: alte Rechnungsauswahl,
sonst Vater, dann Mutter. DEV/Stage/PROD gesichert und nachgezogen. PROD3 weitere
Lieferanten,8 Mitgliederfaelle und21 Anmeldungen zugeordnet;86 Mitgliederfaelle
und1 Anmeldung verbleiben. Keine manuelle Wahl ueberschrieben, keine Logins.
[Regeln, Tests, Zaehler und Rueckweg](CLUBUNIO-PARENT-RECIPIENT-RULES-20261202.md).

## Offene Bestandsfaelle nach freigegebenen Regeln reduziert (02.12.2026)

Firmen und belegbar Volljaehrige in offenen Mitgliederfaellen gezielt auf
Rechnung an Mitglied gesetzt; Inaktive aus der offenen Nacharbeit genommen.
PROD1036→97 offene Mitgliederfaelle;22 Anmeldungen separat unveraendert.
Keine Daten ergaenzt oder manuellen Zuordnungen ueberschrieben. DEV/Stage/PROD
gesichert, angewandt und geprueft;117 Tests/684 Assertions, je25 native Checks.
[Regeln, Bestandszahlen, Sicherungen und Rueckweg](CLUBUNIO-BILLING-REVIEW-RULES-20261202.md).

## Migrationsfaelle zur manuellen Bearbeitung (02.12.2026)

Arbeitsliste fuer Mitglieder und Anmeldungen auf DEV/Stage/PROD bereitgestellt:
Pruefgruende, Suche, Bearbeitungsstand und direkte bestehende Bearbeitungswege.
Manuelle Korrekturen erhalten, kein erneuter Backfill.115 Tests/665 Assertions
und je16 native Rollbackchecks gruen. Bestehende Browserabnahme vom Benutzer
bestaetigt; neue Liste technisch geprueft.
[Bedienung, Berechtigungen, Sicherungen und Grenzen](CLUBUNIO-MIGRATION-REVIEW-LIST-20261202.md).

## Mitgliederdossier: Reiterumbruch auf DEV/Stage/PROD (02.12.2026)

- [x] Aeussere Dossierreiter mehrzeilig statt horizontalem Scrollbalken;
  bestehende Auswahl, Links, Berechtigungen und Vereinsdesign erhalten.
- [x] Neun Tests/207 Assertions, DE/EN-Pruefung und angemeldeter Browser auf
  Desktop/1280 Pixeln/Mobile390 Pixeln; kein seitlicher Reiterueberlauf.
- [x] Drei Dateien gezielt auf DEV, Env-/Cache-/Lockbytes unveraendert.
- [x] Stage/PROD nach Freigabe gezielt ergaenzt; native Profilfoto-Aktionen,
  ACLs und Konfigurationen erhalten. Browser-/HTTPS-Hashpruefung erfolgreich.
  Keine Datenmigration, kein Pool-/Cachewechsel erforderlich.
[Nachweis, Pruefgrenzen und Rueckweg](CLUBUNIO-DOSSIER-TABS-20261202.md).

## Keycloak-Designkorrektur abgeschlossen (02.12.2026)

DEV zuerst, danach Stage/PROD: kontrastreiche Meldungen, Glass-Buttons und
mobile Verknuepfungsseiten. DE/EN-Vorschau und echte Fehlerseiten geprueft.
Keine Authentifizierungslogik oder Migration geaendert.
[Abnahme und Rueckweg](CLUBUNIO-KEYCLOAK-FEEDBACK-20261202.md).

## SSO und Inaktivitaetsfrist ausgeliefert (02.12.2026)

- [x] DEV, Stage und PROD: gemeinsamer Cookie-/LoA-Flow, PKCE und MFA erhalten.
- [x] Eine Stunde Inaktivitaet; Interaktion verlaengert lokale und IdP-Sitzung.
- [x] Je 34 native Rollbackchecks, echter SSO-/Refresh-/Logouttest fuer sieben
  Clients, 36 lokale Tests/213 Assertions und DE/EN-Katalog geprueft.
- [ ] Persoenlicher Browser-/Heartbeat-Langzeittest mit bestehendem Vereinskonto.

Bisherige separate Keycloak-Gesamtgrenze zehn Stunden; keine DDL.
[Fristen, Sicherungen und Rueckweg](CLUBUNIO-WEB-SSO-20261201.md).

## App-Profil: Umgebungswechsel (02.12.2026)

- [x] Admin/Geschaeftsstelle im aktiven Verein: serverseitige, domainbegrenzte Capability.
- [x] Profil-Einstieg mit frischer Rollenpruefung und bestehenden Core-/Markenzielen.
- [x] Sitzungen bleiben je Origin getrennt gespeichert; keine vorherige Abmeldung.
- [x] DEV/Stage/PROD gezielt ausgerollt und rein lesend geprueft; bestehende Authvarianten erhalten.
- [ ] Neuer App-Build und physische Abnahme mit je eigener Zielsitzung.
[Vertrag und Rueckweg](CLUBUNIO-PROFILE-ENVIRONMENT-SWITCH.md).

## Stage-/PROD-Nachzug und Mitgliederanmeldungen (02.12.2026)

DEV-Abschluss geprueft; Stage17 und PROD21 Migrationen sowie die offenen
Backendpakete installiert und nativ geprueft. Mitglieder/Anmeldungen auf
gesetzliche Vertretung vorbereitet, eindeutige Faelle migriert; fachliche
Reviewfaelle bleiben offen. Formulare DE/EN angepasst, keine neuen Loginrechte.
[Bestandszahlen, Pruefungen, Sicherungen und verbleibende Abnahmen](CLUBUNIO-PENDING-PROMOTION-20261202.md).
Fruehere DEV-only-/PROD-unveraendert-Abschnitte sind historische Staende.

## App-Trainingswiederherstellung auf DEV (02.12.2026)

Einzeltermin-Restore mit Revision, Update-/Restore-Rechten und Platzkonflikt-
pruefung auf DEV aktiv; Pushwarnung nutzt aktuelle Anbindung. 41 native
Controllerchecks plus 24 Regressionchecks mit Rollback, 77 PHP- und 41 Fluttertests
gruen. Android-SVS-Testkandidat2.0.0+3 lokal; Geraete-/Browserabnahme pendent.
Stage/PROD unveraendert. [Vertrag, Migration und Rueckweg](CLUBUNIO-MOBILE-TRAINING-RESTORE.md).

## Gemeinsame Materialverwaltung auf DEV und Stage (01.12.2026)

- [x] Bestand, persoenliche/Mannschaftsuebergaben, Dresssaetze, Aufdrucke,
  gemeinsame Quittungen, Rueckgabe, Inventur und Saisonabschluss integriert.
- [x] Je 37 Dateien auf DEV und Stage installiert; vorher verschluesselte
  Sicherungen mit echtem Restore und DDL-Rollback geprueft. Aeltere Stage-
  Material-ABI/Konstanten eng begrenzt angepasst, keine pauschale Uebernahme.
- [x] Abschliessend je 101 native Checks inklusive echtem PDF und DE/EN-Seitenrender gruen;
  synthetische Testdaten zurueckgerollt, keine externen Aufrufe. 86 gezielte
  Backendtests/764 Assertions und 76 Fluttertests erfolgreich.
- [x] Historische Nachweise gestagt: ein DEV-Prueffall, Stage ohne Quellzeilen;
  vier DEV-Testmandanten ohne Chief unveraendert ausgelassen.
- [ ] Materialchef muss Anfangsbestaende fachlich abgleichen; keine erfundenen
  Mengen oder nachtraeglichen Empfangsbestaetigungen.
- [x] Begrenzte DEV-Browsersichtpruefung: Materialseite, neue Reiter und
  Dressliste entsprechen dem Vereinsdesign. Kein Nachweis aller Schreibwege.
- [x] DEV/Stage angemeldet auch bei 390 Pixeln geprueft; Stage-Formular ohne
  Buchung abgebrochen. Hilfe-Launcher verdeckt offene Materialdialoge nicht mehr.
- [x] Gemischte Zustaende desselben Dressartikels atomar auf einem Beleg;
  doppelte Bestandszeilen blockiert, auf PostgreSQL mit Rollback geprueft.
- [x] Menuezuordnung unter Sport als gezielten Nachlauf ausgeliefert, native
  DE/EN-Rendertests erfolgreich. Dresssatzdialog auf DEV ohne Speichern geprueft.
- [ ] Vollstaendige Browser-/Rollenabnahme und physische App-/iOS-Abnahme offen.

Android-Debug `0.1.0+21` (`com.my.clubunio.core`) lokal gebaut, kein Eintrag im
Updatekatalog und keine Store-Veroeffentlichung. PROD unveraendert.
[Fachumfang, Migration, Nachweise und Rueckweg](CLUBUNIO-MATERIAL-INVENTORY.md).

## DEV-Browserabnahme: Materialdialog korrigiert, Gesamtpruefung offen (01.12.2026)

Angemeldetes Dashboard und Material-Erfassungsdialog geprueft. Verschachtelte
Formulare im Auswahlwertdialog behoben, Zuruecksetzen klar benannt und DE/EN-
Leertext korrigiert; vier Dateien auf DEV, Konfiguration unveraendert.
Drei gezielte Tests/64 Assertions und native DE/EN-Renders gruen. Wiederholte
Chrome-Steuerungszeitlimits verhindern die vollstaendige Clubhaus-/Beitrags-/
Owner-Abnahme; keine Gesamtfreigabe. Stage/PROD unveraendert.
[Pruefumfang, Belege und Rueckweg](CLUBUNIO-DEV-BROWSER-ACCEPTANCE-20261201.md).


## Trainingsabsage und Platzfreigabe (01.12.2026)

- [x] Nachlauf22:43 UTC: eigene DEV-iPhone-Bindung vorhanden, exakt ein
  Einzelkonto-Testauftrag vom regulaeren Worker mit provider_accepted beendet.
  Kein erneuter Versand; Benutzer bestaetigt Empfang/Oeffnen. Trainingstrigger
  und getrennte Vordergrund-/Hintergrundabnahme offen.
- [x] Gemeldete leere App-Navigation nach Push im Mobile-Quellcode behoben:
  nur fehlendes Vereinsmenue laden,58 gezielte Fluttertests erfolgreich.
- [ ] Neuen nativen App-Build bereitstellen und Pushnavigation ohne Home
  physisch pruefen; kein Backenddeployment oder Updatekatalogwechsel dafuer.
- [ ] Isoliertes Browsertraining1411 vorbereitet, automatische Folgeerzeugung
  aus; nach erneuter DEV-Anmeldung Absage/Restore pruefen und Fixture mit dem
  dokumentierten retire-Werkzeug deaktivieren. Keine echten Teams/Rechte geaendert.
- [x] Lokaler gemeinsamer Schreibweg: verknuepften Trainingstermin absagen oder
  entfernen und ausschliesslich dessen datierte Teilflaechenbelegung freigeben.
- [x] Ausdrueckliche Wiederherstellung mit Herkunfts-/Revisionsnachweis und
  frischer Konfliktpruefung; keine Uebernahme inzwischen belegter Slots.
- [x] Bestehender Audit-/Nachrichtenweg, keine Absage-E-Mail oder neue Rechte.
- [x] Gezielt auf DEV ausgerollt: 71 native Kandidatenchecks, 24 Runtimechecks,
  Hash-/Konfigurationsnachweis und HTTP200/302/401; alle Testdaten zurueckgerollt.
- [x] Performance-Folgepaket auf DEV: frische Rechte-/Rollenabfragen und
  Benachrichtigungslesen gebuendelt, keine neue Berechtigungscache-Lebensdauer.
  Keycloak-Trainerabsage nativ 13,506 auf 5,542 Sekunden, 253 auf 108 Abfragen;
  synthetischer Rollbackvergleich, kein HTTP-/Lastbenchmark.
- [x] 234 lokale Tests/3104 Assertions (neun native Tests ausgelassen),
  24 bestehende Nachrichtenfaelle, 88 native Kandidaten- und 24 Runtimechecks.
  Keine DDL oder Rollen-/Konfigurationsaenderung; nativen Hash-/HTTP-Nachweis erneuert.
- [x] Native Controller-Teilabnahme: 23 Checks mit Rollback; App absagen,
  im Web wiederherstellen und aktuelles Mobile-DTO erneut laden.
- [ ] Direkte App-Wiederherstellung ergaenzen: explizite Capability/Operation,
  vorhandene Restore-/Update-Rechte und Konfliktvertrag; neuer nativer Build.
- [ ] Veraltete pushWarning-Abfrage auf neue Pushanbindung nachziehen.
- [ ] Angemeldete Web-/App-/Trainingstrigger-Abnahme und reale Mehrbenutzerlatenz
  separat; eigene Push-Transportprobe inzwischen bestaetigt, Navigation noch
  mit korrigiertem nativen Build abzunehmen.
- Stage/PROD unveraendert; eigener Rollout und Abnahme nur nach Freigabe.

Keine neue DDL oder automatische Altbestandskorrektur.
[Vertrag, Abnahme und Migrationsweg](CLUBUNIO-TEAM-TRAINING-CANCELLATIONS.md).
[Konkrete Teilabnahme und Fortsetzung](CLUBUNIO-TRAINING-ACCEPTANCE-20261201.md).

Spaetere Stage-/PROD-Uebernahme nur nach Freigabe: vollstaendiges aktuelles
Vertreter-/Planungs-/Nachrichtenschema voraussetzen, vier Performance-Services
gemeinsam gegen native Varianten abgleichen, Rechte-/Konflikt-/Sprachtests
wiederholen. Keine Rechte, Mitgliedschaften, Vorlagen oder alten Absagen migrieren.
Rueckweg nur die zusammengehoerigen Servicequellen; datierte Ausnahmen und
Verlauf/Nachrichten erhalten. Diese Ziele wurden jetzt nicht angefasst.

## DEV-Abschluss der technischen Pendenzen (01.12.2026)

- [x] Folgeauftrag: Keycloak-Adminanmeldung bestaetigt; ungebundenen DEV-
  Stufenflow mit explizitem LoA1 vor LoA2 angelegt und strukturell geprueft.
- [x] Beide DEV-Clientoverrides nach ausdruecklicher Freigabe umgestellt;
  Passwort-/OTP-/ACR-Abnahme fuer beide Clients bestanden, Stage/PROD unveraendert.
- [x] Native Auth-Dateivarianten vollstaendig abgeglichen; neun Dateien und
  Sitzungsmiddleware mit abschliessend 29 nativen Rollbackchecks/55 Regressionstests geprueft.
- [x] DEV-Plattformclient um obligatorischen OTP-Flow/ACR-Mapping ergaenzt,
  echten Providertest bestanden und App-Policy auf DEV dauerhaft aktiviert.
  Quellen/Env/Configcache gezielt geprueft, erster Rueckweg praktisch getestet.
  [Paket, Nachweise und konkreter Abschluss](CLUBUNIO-ROLE-MFA-APP-DEV-20261201.md).
  [Aktueller MFA-Nachtrag](CLUBUNIO-ROLE-MFA-DEV-20261201.md).

- [x] Beitragsentscheidungen: verschluesselte Vollsicherung/322-Tabellen-Restore,
  native DDL-Probe, additive Migration und 17 Quellen auf DEV; Remotepfad aus.
- [x] Native Entscheidungs-/Journal-/Rechte-/DEEN-Abnahme mit 21 Checks und Rollback.
- [x] Clubhaus-Commitluecke behoben: Eventverzeichnis fuer Runtime betretbar,
  echte Klassenaufloesung im Workercheck und unabhaengiger Mehrprozess-Kapazitaetstest.
- [x] Teamautomatik: native SFV-/Quellenkonflikt-/Revisionsabnahme, paralleles
  Opt-in in isolierter QA-Datenbank mit echtem Sperrnachweis.
- [x] Material-504 behoben: gebuendelte Teamwahl mit gleichen Zugriffsgrenzen,
  12 Tests/143 Assertions, native 423-Team-Auswahl mit fuenf Abfragen und DE/EN-Renders.
- [x] Owner: 26 Folgepaketchecks, 16 Renders und 41 relationale Importchecks erneut gruen.
- [x] Heutige PostgreSQL-/Google-Drive-/Sicherheitsdienste und Pi-Dienststatus geprueft.
- [x] Android-Testkandidaten Core 0.1.0+21 und SVS 2.0.0+2 mit Firebase gebaut;
  Kennung/Version im fertigen APK geprueft. 130 Fluttertests gruen.
- [x] 219 aktuelle Rechnungsempfaengerfaelle nach Gruenden rein lesend aufgeteilt;
  keine fachlichen Daten erraten oder historische Ledger veraendert.
- [x] MFA-Provider: LoA1 vor LoA2 auf beiden DEV-Clients aktiv; echte Passwort-/
  Faktor-/Signaturabnahme erfolgreich. Rollenbezogene App-Policy auf DEV aktiv.
- [ ] Angemeldete Browserendabnahme von Beitraegen, Ownerfolgepaket, Material und
  allen Clubhausdialogen nach stabiler DNS-Aufloesung bzw. erneuter Anmeldung.
- [ ] Fachliche Rechnungsempfaenger-/Bexiozuordnungen, echte Providerzugriffe,
  native iOS-/Android-Geraete-/Push-/Walletabnahme und nutzbarer Testverteilungslink.
- [ ] Koordinierte gemeinsame VPS-Wartung, Hetznerfreigabe und Backup-Betriebsprozesse.

Kein Stage-/PROD-Rollout, keine Storeaktion oder externen Bexio-Schreibtests.
Dieser aktuelle Abschluss praezisiert die historischen offenen Eintraege unten.
[Details, Migration und Rueckweg](CLUBUNIO-DEV-CLOSURE-20261201.md).

## Designprüfung neuer Vereinsmodule (01.12.2026)

- [x] Arbeitsmodule und Clubhaus mit gemeinsamen Karten, Dialogen und Vereinsfarben vergleichen.
- [x] Mobile Konfliktkarten auf eine Spalte korrigieren und auf DEV nachweisen.
- [x] DE/EN, Blade-Cache und unveränderte Konfiguration prüfen.
- [ ] Erweiterte Material-/Owner-Sichtprüfung nach stabiler Browserverbindung abschließen.

[Prüfumfang, Nachweise und Grenzen](CLUBUNIO-MODULE-DESIGN-REVIEW-20261201.md).

## Clubhaus: Anfragen als gemeinsamer Reiter (01.12.2026)

- [x] Gemeinsame Clubhaus-Maske in Backoffice/Portal, keine doppelte Navigation.
- [x] Liste/Kalender/Details im Reiter mit dem bestehenden ClubUnio-Design.
- [x] Alte Direktlinks weitergeleitet, request-ID und Tab-URLs bleiben erhalten.
- [x] Reine Anfragen-Benutzer ohne private Managementdaten; Rechteentzug und
  Fremdmandanten getestet. Keine neuen Berechtigungen oder Datenmigration.
- [x] Gezielt auf DEV ausgerollt, native DE/EN-Page und Installationscheck gruen.
- [ ] Angemeldete Desktop-/Mobile-Abnahme des integrierten Hubs: Browser parallel
  von anderem Chat belegt, separater Tab mit Timeout gescheitert.

Stage/PROD unveraendert. Hub-Registrierung und zugehoerige Webdateien bei weiteren
Releases gemeinsam deployen. [Nachweise und Rueckweg](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md).

## Clubhaus-Anfragen: einheitliches DEV-Webdesign (01.12.2026)

- [x] Rohformulare durch native Filament-Schemas ersetzt; seitliche Dialoge,
  Status-Badges, Such-/Filterleiste und konsistente Aktionsbestaetigung.
- [x] Kalender und Erfassung auf Desktop/Mobile geprueft; Rechte unveraendert.
- [x] DE/EN, 27 Tests / 248 Assertions, nativer DEV-Rendertest ohne Versand.
- [x] Zusaetzliche angemeldete Desktop-Sichtpruefung des Ressourcendialogs;
  vollstaendige interaktive Sprach-/Mobilendabnahme bleibt separat offen.

Keine Datenmigration. CSS/Teilansichten/Workspace als gemeinsame Webdateien
ausliefern, Livewire-Alias beibehalten. Nur DEV; Stage/PROD unveraendert.
[Details und Rueckweg](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md).

## Clubhaus-Anfragen: DEV-Renderkorrektur (01.12.2026)

- [x] Fehlende benannte Livewire-Komponente im Provider registriert.
- [x] Tests verwenden den echten Blade-Alias statt nur die PHP-Klasse.
- [x] Nativer DEV-Seitentest DE/EN mit vollstaendigem Rollback und ohne Versand.
- [x] Installationscheck um zwingende Webkomponenten-Aufloesung ergaenzt.
- [ ] Separater Stage-Nachzug; Stage/PROD hier unveraendert.

Keine Datenmigration oder Rechteanpassung. Die Providerregistrierung ist Teil
des Installationsstandes, nicht durch Cache-Leeren ersetzbar.
[Nachweis und Rueckweg](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md).

## Keycloak-Einladungen sieben Tage (01.12.2026)

Admin-Aktionslinks im Realm clubunio auf sieben Tage gesetzt; angeforderten
Aktivierungslink erneut versendet. DEV-Gateway auf 604800 Sekunden angepasst,
vier Tests bestanden; keine Datenmigration.
[Selbst erneut senden, Prüfung und Rückweg](CLUBUNIO-KEYCLOAK.md).

## Beitragsentscheidungen (01.12.2026)

- [x] Einzel-/Saisonlauf: expliziter Dialog mit Mannschaften, Hauptteam,
  Ausnahmen und Vergleich zum bestehenden Beitrag lokal implementiert.
- [x] Auswahl erst bei Bestaetigung speichern; stale Quellen, fremde Mandanten,
  widerrufene Rechte und Simulationen sperren Aenderungen.
- [x] Lokale Entwurfsanpassung ueber bestehenden Rechnungsworkflow.
- [x] Getrennter Sandbox-Aenderungsauftrag mit Before-/After-Nachweisen,
  unklarem Ergebnis ohne blinde Wiederholung und lesendem Ergebnisabgleich.
- [x] Neue additive Journal-DDL nativ pruefen, verschluesselt sichern, auf
  vollstaendigem Restore erproben und gezielt auf DEV ausliefern.
- [ ] Angemeldete Desktop-/Mobilabnahme und separat freigegebener echter
  Sandbox-Providerlauf; keine Bestandsbuchungen als Testdaten benutzen.

Seit DEV-Abschluss oben auf DEV installiert; Remote-Feature aus. Stage/PROD
und echte externe Aenderungsauftraege bleiben unveraendert/gesperrt.
[Fachvertrag und Migrationsplan](CLUBUNIO-CONTRIBUTION-DECISIONS.md).

## Support-Timeout auf DEV (01.12.2026)

Support-Rechte pro GET gebuendelt, Materialnavigation mit fruehem Abbruch.
Nativer DEV-Kernel: 2,724s statt 44,214s; Dashboard und Mitglieder im
angemeldeten Chrome bestaetigt. Keine DDL oder neue Rechte.
[Ursache, Tests und Rueckweg](CLUBUNIO-SUPPORT-TIMEOUT-20261201.md).

## App-Versionspflege als Buildpflicht (01.12.2026)

- [x] Agentenregel und Checkliste im Apprepo: Core/Vereinsbuild und iOS/Android getrennt.
- [x] DEV/Stage nach Bereitstellung; PROD ausschliesslich nach bestaetigtem Livegang.
- [x] Kandidaten, fehlende Links und Live-Nachweise als verbindlicher Buildabschluss.
- Keine technischen Build-/Storehooks, Releaseeintraege oder Betriebsfreigaben geaendert.
[Vertrag und Agentenablauf](CLUBUNIO-SUPPORT-DIAGNOSTICS-UPDATES.md#verbindliche-pflege-im-buildauftrag-01122026).

## Clubhaus: Dokumente und Reservationen (01.12.2026)

- [x] Private Originale, begrenzte PDF/DOCX/JPEG/PNG-Aufbereitung und strukturierter,
  manuell gepruefter Speisekartenentwurf; unveraenderliche Publikationssnapshots.
- [x] Anfragen/Reservationen, Statuslookups, Ressourcen, Kapazitaet, Sperren,
  Sonderoeffnungen, Konversation, Zustaendigkeit und Portal-/App-Zugriff.
- [x] Oeffentliches, mandantengebundenes Formular mit separatem Opt-in, CSRF,
  Honeypot, Formularschluessel und Empfangsbestaetigung ohne verbindliche Buchung.
- [x] Rechte getrennt von Menuepublikation, dauerhafte Ereignis-/Benachrichtigungsqueue,
  IDs-only Push mit ausdruecklichem Device-Kompatibilitaetsnachweis und Widerrufspruefung.
- [x] Drei exakte Owner-Migrationen, verschluesselte und verifizierte Sicherungen,
  DEV vor Stage, native Testdaten jeweils vollstaendig zurueckgerollt.
- [x] Instanzgebundene Clubhaus-Timer; allgemeine Scheduler/Versandfreigaben nicht aktiviert.
- [ ] Mandanteneigene KI-Freigabe/Zugangsdaten und beschreibbares privates Stage-
  Azure-Profil einrichten, danach echter Provider-Ende-zu-Ende-Test.
- [ ] Neuer App-Build und physische iOS-/Android-Abnahme einschliesslich Push.
- [ ] Separat freigegebener PROD-Rollout. PROD in diesem Paket unveraendert.

Der Neuaufbau muss Migrationen 010010/010020/010030 vom 01.12.2026 und die neuen
Storage-/Pushkind-Checks einschliessen. Keine Altdateien oeffentlich machen,
kein automatisches Kopieren von PROD-Schluesseln oder Veroeffentlichen alter Menues.
[Migration, Rueckweg und offene Grenzen](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md).

## Owner-Plattform (01.12.2026)

- [x] React-Kennzahlen, Quellen/Zeitraum, Support-/Sync-/KI-/Vertragsuebersicht.
- [x] Vereinscockpit und fortsetzbarer Einrichtungsablauf mit echten Nachweisen.
- [x] XLSX/CSV, verschluesselte Importvorschau, Fehlerdatei und idempotenter Abschluss.
- [x] Opt-in-KI fuer Spaltennamen ueber bestehende Vereinsbudgets und Datenschutzgates.
- [x] Versionierte Subscriptions, Rechnungsvorschauen und manueller Zahlungsstatus.
- [x] Verschluesseltes Vereins-SMTP mit TLS-/DNS-Schutz und bestehenden Versandgates.
- [x] Owner-Vollzugriff ohne festen Timer; echte Zielrechte in lesender Benutzerdiagnose.
- [x] Getrenntes Actor-Auditregister statt persistenter Vereinsrechte fuer Owner.
- [x] Betriebsnachweise/Kosten nach Instanz/Verein; abgelaufene Nachweise markieren.
- [x] DE/EN, isolierte Fach-/HTTP-Tests und lokale Desktop-/Mobil-Sichtpruefung.
- [x] CI mit frischem PostgreSQL-Service und gezielter nativer Migrationspruefung.
- [x] GitHub-Lauf46536576805:50 Tests/349 Assertions, alle drei nativen Faelle
  ohne Skip, Migrationen/Actor-FKs und echter Mitgliederimport erfolgreich.
- [x] Kontrolliertes DEV-Release:83 Dateien, fuenf Migrationen, verschluesselte
  Vollwiederherstellung,86 native Runtime-/Renderpruefungen; Rechte/Config erhalten.
- [x] ClubUnio-Redesign mit Seitenleiste, Vereinskarten, getrennten Bereichen und nativen Dialogen.
- [x] Angemeldete DEV-Desktop-/Mobilabnahme (390 × 844) des Redesigns; zwoelf native DE/EN-Renders je Auslieferung.
- [x] Redesign-CI:79 Tests/625 Assertions ohne Skip, React-Build reproduzierbar, DE/EN gruen.
  [Bedienung, Migration und Rueckweg](CLUBUNIO-PLATFORM-REDESIGN.md).
- [ ] Stage/PROD separat promovieren und abnehmen; keine pauschale Freigabe.
- [ ] Echte Domains/SMTP-Verbindungen nur mit eigener Einrichtung/Providerabnahme.
- [x] Folgepaket auf DEV: zusammenhaengende React-App, echtes Linux/FPM/DB/Queue-Monitoring,
  unabhaengige signierte VPS-Proben, Alarm-/Entwarnungsinbox und dedizierte Timer.
- [x] Relationale Mannschafts-/Vertretungsimporte mit aufgeloesten externen IDs,
  U18-Fachpruefung, Idempotenz und Gesamtrollback; keine Bestandsueberschreibung.
- [x] Gefuehrte Domain-/Provider-Einrichtung und reale SVS-DNS/TLS/Instanzpruefung.
- [x] 56 Quellen, zwei gezielte Migrationen, 314 Tabellen vollstaendig wiederhergestellt,
  83 native Pruefungen und CI: 130 Tests/1068 Assertions ohne Skip.
- [ ] Reale SMTP-/OpenAI-Abnahme nach geschuetzter Zugangseinrichtung/Freigabe.
- [ ] DNS-Automationsabnahme fuer passende API-Zone/Gatewaykonfiguration;
  SVS-Microsoft365-DNS bleibt ohne Providerwechsel manuell gefuehrt.
- [ ] Angemeldete Live-Chrome-Abnahme des Folgepakets nach Aufloesung des DNS-Fehlers.
- Vorerst ausgeschlossen: automatische Fakturierung, Zahlungsabgleich, Mahnwesen,
  Zahlungsanbieter und nicht ausgewaehlte Finanzhistorienmigration.
[Umfang, Abnahme und Rueckweg des Folgepakets](CLUBUNIO-PLATFORM-COMPLETION.md).

[Umfang, Quellen, Grenzen, Abnahme und Rueckweg](CLUBUNIO-OWNER-COCKPIT.md).
[DEV-Release, Sicherung und Runtime-Nachweise](CLUBUNIO-OWNER-DEV-20261201.md).

## Supportdiagnose und App-Updatehinweis (30.11.2026)

- [x] CI-Ticketansicht, Diagnoseoption und geschuetzter Anhang mit App-/Geraetekontext.
- [x] DEV/Stage: verschluesselter Anhang und servergebundene Identitaet mit Rollback geprueft.
- [x] Versionskatalog und schlichter paketgebundener Appbanner implementiert.
- [ ] Neuer nativer Build/Geraeteabnahme, reale Releaseversionen und Links pflegen.
- [x] PROD-Ergaenzung ausgerollt; verschluesselter Diagnoseanhang mit Rollback geprueft.
[Details](CLUBUNIO-SUPPORT-DIAGNOSTICS-UPDATES.md).

## Vorstand-Kennzeichnung (30.11.2026)

- [x] PHPMaker-Flag J/N anhand vorhandener Sicherungen und Legacy-IDs geprueft.
- [x] Boolean-Klassifikation, Pflege/Filter, API/OpenAPI und DE/EN ergaenzt.
- [x] DEV zuerst, danach Stage Tenant1/3 und PROD Tenant12: je 40 Funktionen,
  31 Vorstand/neun andere, Audit/Revision und idempotente Marker.
- [x] Verschluesselte Sicherungen geprueft; je 17 native Tests, Rechte/Links erhalten.
- [x] Erstimport angepasst und Migrations-/Rueckweg dokumentiert.
- [ ] Getrennten, eingefrorenen SVS-Delta-Vertrag erst in einer spaeteren
  isoliert geprueften Programmversion um das native Feld erweitern.

[Quellen, Abnahme und Migrationsvertrag](CLUBUNIO-CLUB-FUNCTION-BOARD.md).

## DEV-Datenbanklatenz (30.11.2026)

- [x] Pi bleibt DEV-Laufzeit; bestehender privater VPS-DB-Tunnel und TLS erhalten.
- [x] FPM-Verbindungen nur fuer exakte DEV-DB wiederverwenden; kompletter
  Sessionreset, Schemawahl beim Verbindungsstart, native Parameterbindung.
- [x] Echte FPM-Requests mit identischen Dashboard-Werten, 403-Negativtests,
  Transaktions-/TEMP-/Sessionreset und begrenztem Verbindungsbudget geprueft.
- [x] Private Sicherung, Env-/Cache-Opt-in und Rueckweg; keine SQL-/Datenmigration.
- [x] Stage/PROD, Rollen und bestehende Fachpakete unveraendert.
- [ ] Weitere fachliche Rundlaeufe nur anhand konkreter Requests optimieren;
  verbleibende Pi/VPS-Netzwerklatenz nicht mit mehr RAM verwechseln.

[Messung, Deployment und Rueckweg](CLUBUNIO-DEV-DATABASE-PERFORMANCE.md).

## Neue Vereinsanforderungen auf DEV (30.11.2026)

- [x] Fachpakete, Sicherheitsregeln und Migrationsgrenzen dokumentiert.
- [x] Vertretermodell, Anmeldepflicht U18 und verifizierte Kinderzuordnung lokal.
- [x] Rollenbezogene MFA lokal; geschuetzte effektive Rollen konto-weit pruefen.
- [x] Spesenfilter Person/Mannschaft, feste und eigene Gruppenchats auf DEV.
- [x] Veranstaltungsalter/-Mannschaften und Beitragsmodell je Verein/Saison auf DEV.
- [x] Mannschaftsmaterial ohne Lager und automatische Teamplanung auf DEV.
- [x] DE/EN, Fach-/Vertragstests, native DDL-QA und sieben DEV-Migrationen.
- [ ] MFA-Providerfluss LoA1/LoA2 korrigieren und separat abnehmen; DEV-Policy aus.
- [x] Kanonische Rechnungsempfaengerwahl in Wizard/Mitglied/Anmeldung/Annahme
  auf DEV fuer Mandant4 aktiviert; DDL und Bestandsmigration gesichert ausgefuehrt.
- [x] Vier abweichende DEV-Adapter gezielt zusammengefuehrt; vorhandene
  Admin-/Identitaetsguards und Benutzerzuordnungen erhalten.
- [x] 2440 Mitglieder geprueft: 1369 uebernommen, 1071 Review, kein Konflikt;
  getrenntes Verify erzeugt keine weiteren Aenderungen oder Ledger.
- [x] Vollstaendige native Empfaenger-/Snapshotpruefung nach Aktivierung:
  1369 gueltig, 1071 erwartungsgemaess gesperrt, null Abweichungen/Versandversuche.
- [x] DEV-Folgekorrektur: Verstorben beendet Mitgliedschaft; 32 explizit
  freigegebene Firmen ohne DOB als Eigenempfaenger nominiert. Alte Ledger,
  Personendaten und Berechtigungen erhalten; frische Vorschau ohne Aenderung.
- [ ] Uebrige Bestands-Reviews fachlich klaeren: 1039 global noch legacy,
  davon 219 im aktuellen Status-/Austrittsfilter. 1071 urspruengliche Review-
  Ledger bleiben als Historie erhalten; kein Fallback und keine Daten erfinden.
- [x] Eigener Migrationsablauf fuer Stage/PROD dokumentiert; dort keine
  Ausfuehrung, keine DEV-IDs oder deaktivierten DEV-MFA-Einstellungen kopieren.
- [ ] Private API, native Signier-Endstrecke und realer persoenlicher
  OIDC-/Vertreter-Login weiter separat abnehmen; keine echten Testsendungen.
- [ ] Angemeldete Browserabnahme; Chrome konnte DEV beim Release nicht aufloesen.
- [ ] App-Neubau, physisches Geraet und gezielt freigegebene Push-Abnahme.
- [ ] Automatik: echte Filament-Roundtrips/Parallelitaet und Quellenkonflikte pruefen.

Automatik im Scheduler alle 15 Minuten, aber alle bestehenden Mannschaften
weiterhin ohne Opt-in. Keine realen Termine, Rechnungen oder Gruppen durch die
Releasepruefung erzeugt; Stage/PROD und vorhandene Benutzerzuordnungen unveraendert.

[Verbindlicher Paketplan](CLUBUNIO-CLUB-REQUIREMENTS-20261130.md).
[Rechnungsempfaenger-Folgepaket](CLUBUNIO-REPRESENTATIVE-BILLING.md).

## Bexio-Code auf Stage und PROD (30.11.2026)

- [x] Je 41 Laufzeitdateien mit erhaltener Profilfoto-/Scheduler-Variante.
- [x] Parallele PROD-Rechnungsrechtekorrektur cff591af erhalten.
- [x] Verschluesselte Sicherungen, beide Owner-Migrationen, minimale Runtime-Rechte.
- [x] Je zwoelf native PostgreSQL-Pruefungen mit vollstaendigem Fixture-Rollback.
- [x] Health=200, Login/Bexio-Seite=302, Mobile-Kontext ohne Token=401.
- [ ] Stage: Bexio bei Bedarf als Anbieter separat einrichten.
- [ ] PROD: unabhaengige Bexio-Clientkonfiguration/Verbindung vervollstaendigen.
- [ ] Erst nach Verbindung und Fachabnahme externe Worker freischalten.

Keine DEV-Secrets kopiert, keine externen Bexio-Auftraege, Mails oder Zahlungen.
[Auslieferung und Rueckweg](CLUBUNIO-BEXIO-MEMBER-INVOICES.md).

## Bexio-DEV-Abnahme und Auslieferung (29.11.2026)

- [x] Bestehenden Pi-Release mit 41 Dateihashes vor/nach Auslieferung abgeglichen.
- [x] DEV verschluesselt gesichert, beide Migrationen als Owner ausgefuehrt.
- [x] Zwoelf native PostgreSQL-Pruefungen ohne externe Effekte zurueckgerollt.
- [x] Live-Sandbox-Identitaet, Benutzer und Laendermapping geprueft/korrigiert.
- [x] Kontakt-/Importworker aktiviert, begrenzten Nur-Lese-Import ausgefuehrt.
- [x] Health 200, Login/Bexio-Seite 302, Rechnungs-API ohne Token 401.
- [ ] Bestehende Sandbox-Kontakt-/Mitgliederkonflikte fachlich zuordnen.
- [ ] Echten Kontakt-POST in kontrolliertem Sandbox-Test und Geraete-/Browser-
  Abnahme abschliessen; keine Stage-/PROD-Aktivierung aus dieser DEV-Freigabe.

[Release, Migration, Rueckweg und Grenzen](CLUBUNIO-BEXIO-MEMBER-INVOICES.md).

## Kommunikations-Regressionspruefung (28.11.2026)

Drei veraltete KI-/Sprachtesterwartungen an die bereits freigegebene Trennung
von UI/Chat-Sprachen und Provider-Caches angepasst, Gegenpruefungen ergaenzt.
Keine Runtime-, Daten- oder Rechtemigration und kein Deployment.
[Pruefregeln](CLUBUNIO-CHAT-TRANSLATION-LANGUAGES.md).

## Bexio-Kontakte und Rechnungshistorie (28.11.2026)

- [x] Mitglied als Kontaktinhaber; Elternauswahl nur fuer Rechnungs-E-Mail.
- [x] Dauerhafte Kontaktauftraege, unklare Ergebnisse ohne Doppel-POST klaeren.
- [x] Verbindungsgebundene Rechnungsspiegel, native Links erhalten, Restbetraege.
- [x] Web-Quellansicht/Attention-Liste und App-Archiv mit bestehenden Rechten.
- [x] Additive Migrationen, Offline-Owner-DDL und Rueckweg vorbereitet.
- [ ] PostgreSQL-/Provider-Abnahme und Aktivierung je Zielinstanz.
- [ ] Angemeldete Browser- und native Geraeteabnahme des neuen Gesamtstands.

Kein Live-Abzug, Deployment oder echter Versand in diesem Entwicklungsschritt.
[Migrationsablauf und Grenzen](CLUBUNIO-BEXIO-MEMBER-INVOICES.md).

## Releaseabgleich DEV/Stage/PROD (26.11.2026)

Gemeinsamen React-/Dashboard-/Assistentenstand nachgefuehrt, Sicherheits- und
Instanzvarianten erhalten. 119 lokale Tests, 19 native Pruefungen je VPS-Ziel;
keine Datenmigration oder echten Sendungen. Kein pauschaler Git-Checkout.
[Abnahme, Branch-Abgleich und Rueckweg](CLUBUNIO-ALIGNMENT-20261126.md).

## Sicherheitsrelease Stage/PROD und VPS (25.11.2026)

MFA, zentraler Sitzungswiderruf, Malwareprüfung und getrennte Runtime-/DB-Rechte sind aktiv und geprüft. Verschlüsselte Sicherungen wurden wiederhergestellt und extern manuell kopiert. Automatisches Hetzner-Backup und geplante VPS-Wartung bleiben offen; keine pauschale Go-live-Freigabe. DEV-App unverändert.
[Abnahme, Migration, Rückweg und offene Punkte](CLUBUNIO-SECURITY-RELEASE-20261125.md).


## Keycloak: freigegebener Stand auf Stage/PROD (25.11.2026)

CSS-v10/JS-v8 aus DEV übernommen: Ecken bleiben während der Eingabe sichtbar
und verschwinden erst nach Kontakt beim Absenden. Zehn DE/EN-Anmeldeseiten,
elf Serverhashes und Browseransichten geprüft. Keine Datenmigration.
[Abnahme, Sicherung und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Glasecken während der Eingabe sichtbar (25.11.2026)

Öffnung von der Mitte nach außen; Ecken bleiben bis zum Absenden sichtbar.
Nur beim Absenden Kontakt und Ausblendung. CSS-v10/JS-v8 auf DEV geprüft,
keine Datenmigration; Stage/PROD unverändert.
[Prüfung und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Keycloak-Bewegungsablauf nach Vorlagen (25.11.2026)

- [x] Ausschnitt/Glasecken, Öffnungsrichtung und Kontaktabschluss korrigiert.
- [x] OTP-Zusammenführung, Paste/Automatik und anhaltenden Prüfstatus geprüft.
- [x] Desktop-Mitte, Mobil und DE/EN geprüft; Rückweg dokumentiert.
- [ ] Betreiber-Sichtprüfung auf DEV vor erneuter Stage-/PROD-Promotion.

[Abnahmegrenzen](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).


## Keycloak: stabile Themes auf Stage/PROD (25.11.2026)

- [x] DEV-geprüftes CSS-v7 in ClubUnio-/SV-Sissach-Themes übernommen.
- [x] Vier bestehende Stage-/PROD-Clientzuordnungen erhalten; keine DEV-Vererbung.
- [x] Elf Ressourcenhashes und zehn DE/EN-Login-/Assetabläufe geprüft.
- [x] Browseransichten Stage/PROD und Rückweg dokumentiert.

[Abnahme und Grenzen](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: Abschluss der Eckenanimation (25.11.2026)

- [x] Login-/OTP-Ecken nach 0,62 s Annäherung in 0,14 s ausblenden.
- [x] Prüfstatus, automatische OTP-Bestätigung und native POSTs erhalten.
- [x] Verzögerte Antwort und reduzierte Bewegung synthetisch geprüft.

[Prüfung und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## Clubhaus (24.11.2026, DEV)

- [x] Einzel-/Serienöffnungen, Tagesausnahmen und Zeitfenster.
- [x] Menükarten DE/EN/PDF, Gültigkeit, Entwurf und getrennte Freigabe.
- [x] Additive Rechte ohne bestehende Profilzuordnungen zu ändern.
- [x] App-API/Swagger und native Pflege im neuen App-Design.
- [x] Website-Feed mit ausdrücklicher Freigabe je Verein.
- [x] DEV-Migration und isolierte PostgreSQL-/lokale Fachtests.
- [x] Zeitfenster-Beschriftung DE/EN und stabile Navigationsanimation auf DEV geprüft.
- [x] Clubhaus auf Stage/PROD übernommen; Sicherung/Restore, Rechte und DE/EN geprüft.
- [x] Website-Einbindung und grundsaetzliche App-Funktion vom Benutzer am 30.11. bestaetigt.
- [ ] Physische Datei-/PDF-Abnahme; Upload setzt gespeicherte Speisekarte und
  Menue-Pflegerecht voraus. Sichtbare Upload-Beschriftung fuer Folge-Appbuild.
- [ ] Oeffentliche Freigabe bleibt je Verein ausdruecklich zu konfigurieren;
  keine pauschale Freigabe anderer Mandanten aus der Website-Bestaetigung ableiten.

[Umfang, Migration und Abnahme](CLUBUNIO-CLUBHOUSE.md).

## DEV: automatische SFV-Verschiebungen mit Garderobenerhalt (24.11.2026)

- [x] Datum, Anspielzeit und zugeordnetes Spielfeld automatisch vom SFV übernehmen.
- [x] Bestehenden Wettkampf und verknüpften Mannschaftstermin gemeinsam ändern.
- [x] Garderoben, Garderobenseiten, Bemerkungen und lokale Sichtbarkeit erhalten.
- [x] Sync-Aufträge ohne Browser-Sitzung, Wiederholung und Fehler-Rollback prüfen.

Release `20261124-clubunio-daily-v2`; 42 lokale Tests / 561 Assertions und
17 native DEV-Prüfungen bestanden. 36 externe DB-Tests lokal übersprungen.
Keine neuen Abrufintervalle, keine Schemaänderung, kein API-Rechteausbau.
[Grenzen, Konfliktverhalten und Rückweg](CLUBUNIO-DAILY-WORKFLOWS.md).

## DEV: Keycloak-Design und Social-/SSO-Vorbereitung (24.11.2026)

- [x] Eigene Glas-Themes für ClubUnio und SV Sissach auf drei DEV-Clients aktiviert.
- [x] v4: Videoanimationen, Bewegungsschalter DE/EN und sichtbare native OTP-Eingabe.
- [x] Desktop/Mobil, Paste und Tool-Füllung mit/ohne Input-Ereignis geprüft.
- [x] Betreiber bestätigt Paste und Anmeldung; angemeldetes Vereinsportal beobachtet.
- [x] v5: OTP nach letzter Ziffer automatisch bestätigen; Paste/Autofill und
  Sperre gegen doppelte Übermittlung mit synthetischen Browsertests geprüft.
- [x] v6: Login-/OTP-Ladezustand bis zur Antwort; verzögerte native POST-Antworten
  und fortlaufende Animationen mit synthetischen Browsertests geprüft.
- [ ] Google/Microsoft/Facebook registrieren, Apple-Broker prüfen und Social Login
  mit sicherem Account-Linking sowie erhaltenem MFA-Niveau abnehmen.
- [ ] Eigenen Step-up-/Cookie-Flow und abgestimmte Web-SSO-Frist zuerst auf DEV
  abnehmen; gemeinsamen bisherigen Flow und mobile Frischeanforderung erhalten.

[Konfiguration, SSO-Befund und Rückweg](CLUBUNIO-KEYCLOAK-GLASS-SOCIAL-SSO.md).

## DEV: sechs einfache Alltagsabläufe (24.11.2026)

- [x] SFV: interaktiver Abgleich mit atomarer eindeutiger Übernahme und Prüffällen.
- [x] Mein Verein: eigene fällige Aufgaben, bestehende Freigaben und Wochenkonflikte.
- [x] Aufgabenboard: Drag-and-drop, mobile Statusauswahl und Revisionsschutz.
- [x] Planung: freie Alternativen für einzelne Mannschaftstermine und Busse.
- [x] Meldungen: berechtigter Gruppenzähler, Details, Lesestatus und Direktlinks.
- [x] Mobile Spesen: optionaler geprüfter Beleg gemeinsam mit Entwurf gespeichert.
- [ ] Browser-Belegvorschau nach Freigabe lokaler Dateien in Chrome und Kamera
  auf physischem Handy abnehmen; native Scanner-/Ablageprüfungen bestanden.

Release `20261124-clubunio-daily-v1`; keine weitere Migration. 69 lokale Tests,
874 Assertions, 39 native DEV-Prüfungen. Browser Desktop/390 × 844, DE/EN,
dunkles Design und getrennte React-/bisherige Mandantenansichten geprüft.
[Fachverhalten, Grenzen und Rückweg](CLUBUNIO-DAILY-WORKFLOWS.md).

## Sechs Alltagspakete: Work Hub (24.11.2026)

Benachrichtigungszentrale/Erwähnungen, Objektsuche, Vorschläge bei
Anlagenkonflikten, drei Erfassungsassistenten und Teamaufgaben auf DEV.
Zentrale Mandantenfarben, DE/EN, Tastatur, reduzierte Bewegung und begrenzte
Ladelisten. Vier additive Tabellen als DEV-Owner migriert; Bestandsdaten und
Profile erhalten. 27 lokale Tests / 513 Assertions, 15 isolierte Chrome-Tests,
45 DEV-Prüfungen und 15 bestehende Fachchecks erfolgreich. Chrome/Desktop
und responsive Handyansicht abgenommen; Livewire-Konfliktbutton korrigiert
und als `20261124-clubunio-work-hub-v3` veröffentlicht.
[Stand und Grenzen](CLUBUNIO-WORK-HUB.md).

## Browserabnahme: persönliche Arbeitsabläufe (24.11.2026)

Chrome/Desktop und responsive 390 × 844 erfolgreich: alle sechs Bereiche,
DE/EN, Dark Mode, Tastaturmenü, mobile Navigation und Vorschau. Menüzuordnung,
Spesenformular-Link, offener Favoritenbereich, Textumbrüche, Vorschaufokus und
chronologische Konfliktsortierung korrigiert. 30 Tests / 438 Assertions sowie
15 erneut ausgeführte DEV-Fachchecks erfolgreich. Fachdaten unverändert.
[Details](CLUBUNIO-PERSONAL-WORKFLOWS.md).

## DEV umgesetzt: sechs persönliche Arbeitsabläufe (24.11.2026)

Rollenabhängiger Arbeitsbereich, Freigabezentrale mit Vorschau/Einzelentscheid,
Mitglieder-Zeitleiste, Wochen-Konfliktübersicht, mobile Schnellaktionen und
persönliche Favoriten/Verlauf/Listenansichten umgesetzt. Vorhandene Rechte und
Fachservices, zentrale Gestaltung und DE/EN. 29 lokale Tests (430 Assertions)
und 27 DEV-Prüfungen inklusive echter eingeschränkter Profilrechte und einer
zurückgerollten synthetischen Ablehnung erfolgreich.
[Stand und Bedienung](CLUBUNIO-PERSONAL-WORKFLOWS.md).

## DEV umgesetzt: modulspezifische Arbeitsansichten (24.11.2026)

Alle sechs empfohlenen Pakete umgesetzt: Trainingskarten/Saisonfortschritt,
Mitgliederdossierkopf, Finanzkennzahlen, Kampagnenphasen/Social-Karten und
Tageskalender, Chatfilter/Arbeitskorb sowie Synchronisationsstatus/Verlauf.
Zentraler React-Parameter, bestehende Mandantenfarben, DE/EN, mobile Darstellung.
Abnahme: 18 PHP-Tests (323 Assertions), sechs Node-Tests, 48 DEV-Renders plus
zwölf Fixture-Renders; Browser Desktop/390px, Dark Mode und Sprachen geprüft.
Details: [Arbeitsansichten](CLUBUNIO-MODULE-WORKSPACES.md).

## Konsistentes Backend und Mandantenfarben – 24.11.2026

Gemeinsame Theme-Schicht für die passenden Vereinsbackend-Komponenten auf DEV
abgeschlossen. Vorhandenes Vereinsdesign als einzige Quelle für Farben und
Logo; zentrale Domain und Mandantenwechsel berücksichtigt. 23 Tests/332
Assertions, 14 DEV-Renderprüfungen und Browserabnahme erfolgreich.
[Umfang und Folgebetrieb](CLUBUNIO-BACKEND-THEME.md).

## V35-inspirierte Navigation – 24.11.2026

Chrome-Videoreferenz angesehen und Bewegungsprinzip auf DEV übernommen:
schwebende Icon-Leiste, gleitende Markierung, Hover-/Fokusbeschriftungen,
progressive Seitenwechsel und ausdrückliche Bewegungseinstellung.
Bisherige Links/Rechte und zentrale React-Steuerung erhalten.
[Abnahme](CLUBUNIO-REACT-UI.md).

## React-Steuerung und Menüpaket – 24.11.2026

Zentraler Vereinsparameter ersetzt die einzelnen Designschalter. Menüpaket
mit CI-Seitenleiste und React-Suchpalette auf DEV abgeschlossen; DE/EN,
Tastatur, mobile Breiten und globaler Ja/Nein-Wechsel im Browser geprüft.
21 Tests/111 Assertions und 24 DEV-Renderprüfungen erfolgreich.
[Stand](CLUBUNIO-REACT-UI.md). Nächstes mögliches Paket: Trainingsplanung.

## DEV-Teamplanung – 24.11.2026

Terminliste und Kalender im neuen CI-Design mit mobiler Agenda und klassischem
Rückweg auf DEV ausgeliefert. 15 lokale Tests, 12 Read-only-DEV-Renderprüfungen
und Browserabnahme erfolgreich. Mobile Abnahme der Anlagenplanung abgeschlossen.
[Details](CLUBUNIO-TEAM-PLANNING-UI.md). Nächste mögliche Objekte: Menü und
Trainingsplanung; diese Änderung erweitert nur Terminliste und Teamkalender.

## Interaktive DEV-Anlagenplanung – 24.11.2026

Neue Tages-/Wochen-/Monatsplanung in ClubUnio-Farben mit Anlagen-, Status-
und Konfliktfiltern, Zeitauswahl, Verschiebevorschlägen und mobiler Liste.
Bisherige Ansicht bleibt umschaltbar. Bestehende Rechte und Bestätigungen,
keine Migration oder Stage-/PROD-Änderung.
[Bedienung, Abnahme und Rückweg](CLUBUNIO-FACILITY-UI.md).

## DEV-Dashboard: Begrüssung und Animationen – 24.11.2026

Doppelte Begrüssung entfernt; V42-inspirierte Titel-, Karten-, Kennzahl- und
Diagrammanimationen ergänzt. Eigener DE/EN-Animationsschalter berücksichtigt
die beim ersten Aufruf geltende Bewegungseinstellung. DEV und Browserprüfung
erfolgreich; klassischer Rückweg bleibt erhalten.
[Abnahme und Migrationsstand](CLUBUNIO-DASHBOARD-DESIGN.md).

## DEV-Dashboard: CI und V42-Grafiken – 23.11.2026

ClubUnio-Blau/Hellblau und neue React-Balken-/Donutdiagramme auf DEV aktiv.
Echte Daten und bestehende Rechte, Datentabellen als Fallback; klassisches
Design jederzeit auswählbar. 16 Tests/66 Assertions und 9 Diagrammszenarien
erfolgreich. [Stand und Rückweg](CLUBUNIO-DASHBOARD-DESIGN.md).

## Umschaltbares DEV-Dashboard – 23.11.2026

Glasdesign mit jederzeit erreichbarem bisherigen Design auf DEV aktiviert.
React-Begrüssung, bestehende Filament-Kennzahlen und Rechte, DE/EN; keine
Migration. Stage/PROD unverändert. 13 Tests/53 Assertions sowie beide Designs
serverseitig geprüft; visuelle Browserabnahme offen.
[Umfang, Abnahme und Rückweg](CLUBUNIO-DASHBOARD-DESIGN.md).

## Veo-Aufnahmeplanung

ClubUnio erstellt einen Wochenplan für fest montierte Kameras anhand von SFV-Spielen und bestätigten Platzzuteilungen. Kameras werden je Platz und Aufnahmen je Saisonmannschaft konfiguriert. [Bedienung und Abnahme](CLUBUNIO-VEO.md).

## Geplante Social-Media-Beiträge (13.11.2026)

Tägliche Spieltagsposts und nächtliche SFV-Resultate nach Mannschaft,
Vorlagenversion und Kanälen. Auf DEV mit Entwurfsfallback, getrenntem
Testversand und Ausführungsprotokoll. [Stand und Migration](CLUBUNIO-SOCIAL-JOBS.md).

## Social Media V1 (13.11.2026)

Webredaktion mit Vorlageneditor, Medienbibliothek, Spieltags- und Resultatgrafiken
sowie Freigabe. Meta ist auf ausdruecklich konfigurierte DEV-Testziele begrenzt.
Naechste Ausbauschritte: Redaktionskalender, Terminierung und nachgewiesener
SFV-Resultatrueckfluss. [Bedienung und Migration](CLUBUNIO-SOCIAL-STUDIO.md).

## Geplant: Materialrückgabe V1 (10.11.2026)

Grundlage sind die bestehenden Materialquittungen unter Dokumente. Berechtigte
Mitarbeitende buchen die physische Rückgabe je Position einer ausgestellten
oder bestätigten Quittung. Jede Buchung erfasst Menge, Datum, Rückgabezustand
und das erfassende Konto. Ein optionaler Solltermin je Position dient der
Rückgabeplanung. Ausgestellte Quittungen und Empfangsbestätigungen bleiben als
Nachweis erhalten. Rückgaben werden separat protokolliert.

- Teilrückgaben können mehrfach erfasst werden, auch mit unterschiedlichem
  Zustand je Teilmenge. Die offene Menge ergibt sich aus der ausgegebenen
  Menge abzüglich der erfassten Rückgaben. Die Summe darf die ausgegebene
  Menge auch bei gleichzeitiger Erfassung nicht überschreiten.
- Die mandantenbezogene Übersicht zeigt Mitglied, Quittung, Materialposition,
  ausgegebene und offene Menge sowie den Solltermin. Sie lässt sich nach
  Mitglied und überfälligen Rückgaben filtern. Vollständig zurückgegebene
  Positionen bleiben im Verlauf nachvollziehbar.
- V1 umfasst die Webverwaltung mit Berechtigungsprüfung und DE/EN-Oberfläche.
  Inventarbestand, QR-Etiketten und automatische Erinnerungen sind späterer
  Ausbau.

Abnahme mit einer bestehenden Quittung über fünf Stück: Zwei werden intakt
zurückgegeben, eines beschädigt. Die Übersicht zeigt zwei offene Stück.
Nach Rückgabe der letzten zwei Stück verschwindet die Position aus der
offenen Liste. Rückgabeverlauf und ursprüngliche Quittung bleiben einsehbar.
[Grundlage: Dokumentenserien und Materialquittungen](CLUBUNIO-DOCUMENT-SERIES.md).

## Sportneutrale Anlagen (09.11.2026)

Anlagen mit Typ, Anfangsstatus und optionalen Teilflaechen; Trainings binden
Anlage und Periode statt fester Platzvarianten. Fussball-Winterhalle und
gemeinsame Nutzung mehrerer Teams geprueft. SV Sissach bleibt unveraendert.
Auf ClubUnio DEV ausgerollt und Migration angewendet. Angemeldete
Testvereinsabnahme, Sportartenwahl und Verbandsadapter folgen getrennt.
[Bedienung und Migration](CLUBUNIO-SPORT-NEUTRAL-FACILITIES.md).

## Mandantenspeicher und Vereinslogos (07.11.2026)

Anbieteradapter fuer Azure Blob, AWS S3, Google Workspace Shared Drive,
OneDrive for Business/SharePoint und privaten ClubUnio-Speicher. Speicherziel
und Berechtigungen bleiben mandantenbezogen; historische Dateien behalten ihre
Referenz. Auf ClubUnio DEV bereitgestellt, Logo-Upload aktiv, zwei additive
Migrationen angewendet. Keine externe Aktivierung und keine Abrechnung.
Anleitung: CLUBUNIO-TENANT-STORAGE.md.

## Modellabnahme mit synthetischen Daten (06.11.2026)

72 gewertete Backoffice-Aufgaben ueber die echte OpenAI-API verglichen:
mini/Sol nach inhaltlicher Nachpruefung je36/36, keine beobachteten
Sicherheitsverstoesse. Mini schneller; kein nachgewiesener fachlicher Sol-Vorteil
in diesem kleinen Sample. Cacheeffekte und abweichende Heuristikwerte separat
dokumentiert. Kein Modellwechsel, Deployment oder Freischalten echter Daten.
`CLUBUNIO-ASSISTANT-BENCHMARK.md`; schwierige Langkontextfaelle und Live-/Race-
Abnahme bleiben eigenstaendige Folgeschritte.

## Backoffice-Assistent (06.11.2026)

Umsetzung der drei Pakete Tagesbericht/Fachabfragen, bestaetigte Fachaktionen
und begrenzte mehrstufige Vorbereitung. Normale ClubUnio-Weboberflaeche DE/EN,
mandanten- und benutzerbezogene Historie, Budgetreservierung und Fehlernachweis.
Externe KI bleibt gesperrt, bis Anbietervereinbarung, Verarbeitung und
Aufbewahrung geprueft sind. Keine autonomen Zahlungen oder Rechteaenderungen.
Live-KI-Abnahme und zusaetzliche Fachaktionen sind getrennte Folgeschritte;
Stand und Abnahmeprotokoll in `CLUBUNIO-ASSISTANT.md`.

Auf ClubUnio ausgerollt; 173 Tests/3155 Assertions und lesender Servergate gruen.
Offen: angemeldete visuelle Abnahme, Mehrprozess-Racetest und ausdrueckliche
Datenschutz-/Providerfreigabe. Keine automatische Aktivierung externer KI.

## Drittel und Viertel auf Sportplaetzen (05.11.2026)

Fuer die drei aktiven SVS-Plaetze sind Drittel A-C und Viertel A-D in DE/EN
ergaenzt. Bestehende Halbplaetze/Belegungen bleiben erhalten. Web und App
uebernehmen die dynamische Auswahl, geometrische Konfliktpruefung getestet.
20 Tests/312 Assertions und lesender Servercheck erfolgreich; Webauswahl
angemeldet geprueft. Physischer App-Test offen. CLUBUNIO-PITCH-FRACTIONS.md.

## Reservierungsanfragen im Dashboard (05.11.2026)

Bus-/Platzanfragen mit Gesamtzahl und direktem Genehmigungslink fuer
Geschaeftsstelle/Admin. Mandantentrennung, Rechte, Konflikt-/Revisionspruefungen
bleiben erhalten; keine Nachrichten beim Lesen. Begrenzte Listen mit Blaettern,
DE/EN und Tests. Kein Schema-/Legacy-Eingriff. CLUBUNIO-DASHBOARD-RESERVATIONS.md.

## Anfragebox unabhaengig vom Kalendertag (05.11.2026)

Eigene aktuelle Trainer-/TL-Anfragen und vollstaendige Admin-/Backoffice-Liste
mit Statusfilter. Eigener paginierter API-Leseweg, keine Kalenderbereichsgrenze,
keine wiederholten Konfliktberechnungen je Datum.72 Fluttertests/Analyse und
Sprachpruefung erfolgreich; physischer Test mit aktualisiertem Build bleibt offen.
Release-/Backendabnahme: CLUBUNIO-PITCH-REQUEST-INBOX-RELEASE.md.

## App-Anlagenstatus zuerst (05.11.2026)

Bestehende Offen/Gesperrt-Ansicht als Standard im App-Modul, persoenlicher
Trainer-Lesezugriff korrigiert, Zeitachse beim Scrollen fixiert. Team-/Pushziele
bleiben im datierten Kalender.56 Fluttertests und Analyse erfolgreich;
installiertes natives Testbuild weiterhin noetig. Keine neue Rechtezuordnung,
kein PHPMaker-Eingriff. CLUBUNIO-FACILITIES-STATUS-RELEASE.md.

## Firebase-Zugang vorbereitet (05.11.2026)

Serviceaccount privat auf ClubUnio installiert, iOS-Registry hinterlegt und
echte Google-OAuth-Anmeldung erfolgreich. Versandflags bleiben false;
eigenes Konto hat noch keine iOS-Geraetebindung. Kein FCM-Versand oder
Geraetenachweis. Naechster Schritt: eingegrenzte persoenliche Geraeteabnahme.
CLUBUNIO-FIREBASE-CREDENTIALS.md; PHPMaker DEV/PROD unveraendert.

## Platzplanung: Bedienungsnachlauf (05.11.2026)

Saisonbezogene Teamoptionen, kompakte parallele Tagesplantafel und mobile
Sprachkopfzeile umgesetzt.120 gezielte Tests/1047 Assertions erfolgreich;
DE/EN und angemeldete Websicht geprueft. Native Geraete-/Pushabnahme weiter
offen, keine echten Nachrichten oder Terminmutationen. Bestehende Rechte und
PHPMaker DEV/PROD unveraendert. CLUBUNIO-PITCH-USABILITY.md.

## Native Platzplanung und Sichtpruefung (05.11.2026)

App-Freigabeschalter auf ClubUnio aktiviert; neue App bietet die Platzplanung,
alte Clients behalten Anlagenstatus. Bestehende Rechte und PHPMaker unveraendert.
Angemeldete DE/EN-Desktop-/Mobil-Websicht nachgeholt; historische Mannschafts-
auswahl, breite Tagesplantafel und enge mobile Kopfzeile als Befunde offen.
Native Geraeteabnahme, FCM/APNs und Testmail weiterhin offen; kein echter Versand.
[Freigabe, Tests und Rueckweg](CLUBUNIO-NATIVE-PITCH-ACTIVATION.md).

## Halbplatzstandard (05.11.2026)

Training standardmaessig halber Platz, automatische A/B-Verteilung.95 bestehende
SV-Sissach-Trainings nach privater Sicherung zugeordnet;553 ohne Platz unveraendert.
ClubUnio-Release aktiviert; Konflikte/Sperren bleiben sichtbar und wirksam.
Keine automatische Platzfreigabe, keine PHPMaker-/Rechteaenderung.
[Nachweis und Migrationspfad](CLUBUNIO-TRAINING-HALVES.md).

## Neue Anforderung: Webchat (04.11.2026)

Chat mit fachlicher App-Paritaet in der normalen ClubUnio-Shell, gemeinsamer
Datenbasis und Pushweg; komfortabler Admin-/Backofficeversand mit Vorschau.
Gezielte Kommunikationsrechte statt globaler Adminfreigabe oder Einblick in
fremde Direktchats. Webpaket auf ClubUnio aktiviert und technisch geprueft; keine
automatische Profilzuordnung oder Aktivierung externer Dienste.
Funktionsmatrix: [Webchat](CLUBUNIO-WEB-CHAT.md),
[aktueller Abnahme-/Releasestand](CLUBUNIO-WEB-CHAT-RELEASE.md).

## Aufgenommene Pendenzen Platzplanung (04.11.2026)

- [x] Angemeldete DE/EN-Desktop-/Mobil-Websicht05.11.2026 nachgeholt; Befunde siehe Freigabeprotokoll.
- [x] Native Platzplanungsfreigabe05.11.2026 auf ClubUnio aktiviert.
- [ ] Echte native App-/Geraeteabnahme durchfuehren.
- [ ] Firebase/FCM/APNs konfigurieren, eigene Geraetebindung und isolierten Push testen.
- [ ] Testmail fuer neue Anfragen pruefen; keine E-Mail bei blossen Status-/Platzwechseln.
- [ ] Sieben mehrdeutige SFV-Zuordnungen pruefen; erst neue Vorschau bestaetigen, kein blindes Apply.
- [ ] Teilflaechen/Trainingszuordnungen, bestehende Sperren und Konflikte fachlich pruefen.
- [ ] Saisonbezogene Mannschaftsauswahl und Bezeichnungen in der Plantafel optimieren.
- [ ] Einmaligen Datenbankfehler im Plattform-Releasegate bei Wiederholung mit sicheren Diagnosen untersuchen.

Webrelease aktiv; Status, Nachweise und Migrationsgrenzen:
[Platzplanungs-Nachlauf](CLUBUNIO-PITCH-FOLLOWUP.md). Keine automatische
Aenderung von Bestandszuordnungen, Benutzerrechten oder PHPMaker DEV/PROD.

## DE/EN Fachoberflaechen (04.11.2026)

514 Bestandslabels, Fachdialoge, Lookup-Anzeigevarianten und Empfaengersprachen
nachgezogen. Katalogpruefung ohne historische Ausnahmen; kundeneigene Freitexte
bleiben original. Migration, Abnahme und Release: CLUBUNIO-LANGUAGE-COMPLETION.md.

## Saisonreferenzen gegen Migrationsbestand geprueft (03.11.2026)

23 Saisonfelder,17 Importzuordnungen/26746 Vergleiche und451 Planungsteilnahmen
ohne Mappingfehler.37 Saisonlabels und aktuelle Parameteraufloesung korrekt.
14 urspruengliche Beleg-/Teamsaison-Widersprueche nach Benutzerfreigabe nur in
ClubUnio korrigiert,191 Positionen unveraendert. Verbindliche Schritte fuer
spaetere Uebernahmen: CLUBUNIO-MIGRATION.md. Audit und Korrekturprotokoll:
CLUBUNIO-SEASON-REFERENCE-AUDIT.md und CLUBUNIO-EXPENSE-SEASON-CORRECTION.md.

## App-API auf aktuelle Saison begrenzen (03.11.2026)

Zentraler SQL-Scope fuer Teamplanung und Finanzen ueber general/SaisonID,
nicht ueber Kalenderdatum. Spesen-/Rechnungslisten und zugehoerige Lookups;
Rechte/Webhistorie erhalten, keine Datenmigration. CLUBUNIO-MOBILE-FINANCE-SEASON.md.

## Dokumentvorschau mit Zoom (03.11.2026)

PDFs/Bilder: Vergroessern, Verkleinern, Prozentwahl, Breiten-/Hoehenanpassung.
Gemeinsame Vorschau fuer Rechnungen, Dokumente und opt-in Anmeldeanhaenge.
Keine Daten-/Rechtemigration; CLUBUNIO-PREVIEW-ZOOM.md.

## Persoenlicher Benutzerzugriff im Mitgliederdossier (03.11.2026)

Eigener Tab fuer explizite Selbst-/Elternzuordnungen, Wirksamkeitsanzeige und
vorhandene Pruef-/Benutzereditoren. Keine Rollenauflistung statt Elternzugriff;
Trainer als Elternteil bleibt sichtbar. Bestehende Rechte/Services unveraendert,
keine DB-Migration. CLUBUNIO-MEMBER-PERSONAL-ACCESS.md.

## Kompakte Navigation und Dashboard (02.11.2026)

Suchfeld nur ueber Lupe, Desktop-Menuebreite per ziehbarem Rand mit bestehender
Benutzerspeicherung. Dashboard nur persoenliche Begruessung statt Profilkarte;
Abmeldung im Profilmenue. Keine DB-/Daten-/Rechte-Migration. Details:
CLUBUNIO-COMPACT-SHELL.md.

## Aufklappbare Fachnavigation (02.11.2026)

Saisons/Rechnungen mit unabhaengigen Pfeilbuttons und weiterhin direkten
Seitenlinks. Finanzkorrekturen/Beitragsberechnung unter Rechnungen;
Altplanuebernahme in Einstellungen. Quittungen und Adressliste fuer Massenversand
statt technischer Altbezeichnungen. Keine Daten-/Rechtemigration oder Import.
Details und Abnahme: CLUBUNIO-NAVIGATION-CLEANUP.md.

Mobile Sichtabnahme390px/320px abgeschlossen: Pfeile, Suche, Zielseiten und
Umbruch bestaetigt. Keine Code-/DB-Korrektur notwendig; nur Doku-Nachlauf.

## Saison-Untermenues (02.11.2026)

Saisonplanung, Mannschaften pro Saison, Spieler-, Staff- und TL-Zuordnungen sowie
Trainingszeiten unter Saisons gebuendelt. Bestehende direkte URLs, berechtigte
Unterbereiche ohne Saisonrecht und Menuesuche bleiben erhalten. Operative
Planung/Wettkaempfe/Trainingsplaene bleiben eigenstaendig. Keine DB-Migration,
Rechteerweiterung oder Datenuebernahme. CLUBUNIO-SEASON-NAVIGATION.md.

## Absenzen durch Mannschaftsverantwortliche (02.11.2026)

Trainer und technische Leiter duerfen Absenzen der aktiven Mitglieder ihrer
zugeordneten Teams erfassen/bearbeiten. Admin/Geschaeftsstelle auch ohne eigene
Mitgliedsverknuepfung fuer alle aktiven Vereinsmitglieder. Native Seitendialoge,
begrenzte Mitgliedersuche und frische serverseitige Pruefung beim Speichern.
Keine erweiterten Loeschrechte; Fristsperren, Revision, Audit und Datenschutz
erhalten. Keine DB-Migration oder Profil-/Datenuebernahme. Gezielter ClubUnio-
Release, PHPMaker DEV/PROD unveraendert. Details: CLUBUNIO-ABSENCE-MANAGEMENT.md.

## App-Kommunikation (02.11.2026, Entwicklungsstand)

Persoenlicher Login, saisongebundene Chats, Ankuendigungen, Umfragen,
Planungsadapter, Bexio-bestaetigte private Rechnungshinweise und KI-Adapter
lokal implementiert. Folgepaket: Bearbeiten/Loeschen, Gruppenmoderation,
Direktkontaktsperren, Mute, Empfaengervorschau, Aenderungscursor, private
Bild-/PDF-Quarantaene mit zwingendem Scanner und persistente Sprachwahl.
Migrationen82/83 vorbereitet, nicht angewendet; Modul/KI/Uploads aus.
36 Tests/343 Assertions,13 neue und10 bestehende Transportchecks bestanden.
Noch kein Abschluss P0-P6: Push/WebSocket, fachlicher Mitgliedschaftsabgleich,
Retention und Geraeteabnahme offen. DEV-Loginpfad live404; Deployment fehlt.
Details: CLUBUNIO-COMMUNICATION-API.md, CLUBUNIO-COMMUNICATION-AI.md und
CLUBUNIO-COMMUNICATION-PACKAGE2.md; App-Abnahme im mobilen Repository.

## Benutzersimulation (26.10.2026)

Additive Migration81 und persoenlich freizuschaltender Nur-Lesen-Supportmodus.
Kein bestehendes Konto automatisch freigeschaltet, keine Rechteveraenderung.
Web-Allowlist, feste Vereinsgrenze, eigenes Passwort, Supportgrund,15-Minuten-
Limit und Originaladmin-Protokoll. App/API-Simulation und interaktive Livewire-
Bedienung noch nicht enthalten. Details/Abnahme: CLUBUNIO-IMPERSONATION.md.

## API-Fachaktionen Bexio, SFV und KI (26.10.2026)

Durable verschluesselte API-Auftraege/Ergebnisse mit additiver Migration79.
Lokales Einreichen mit Idempotenz, explizite Ausfuehrung ausserhalb SQL-Transaktion,
keine automatische Wiederholung unklarer Provider-/KI-Aufrufe. Bexio bleibt
Admin-only mit objektbezogener Web-Freigabe und beiden Identitaeten im Journal.
SFV-Quelllesezugriff, Abruf, gepruefte Wettkampf-/Teamplanung-Uebernahme sowie
KI-Erstellung/Pruefung und privates Trainings-PDF. Bestehende Scopes, Fachrechte,
Fristen, Qualitaetsgates und Garderoben bleiben erhalten. Keine Profilvergabe,
Bankzahlung, API-Clientumstellung oder Aenderung an PHPMaker DEV/PROD.
Details und Abnahme: CLUBUNIO-API-PROVIDERS.md.
Deployment erfolgreich,214 Regressionstests plus70 ueberlappende gezielte
Abschlusspruefungen gruen. HTTPS-Einreichen/Wiederholung/Status mit isoliertem
QA-Verein geprueft, Testzugriffe deaktiviert. Swagger1.1.0 und Verwaltungsansicht
angemeldet geprueft; keine echten Provider-Schreibtests oder Zahlungen.

## Eigene API-Plattform (25.10.2026)

API-Aufbau ausdruecklich freigegeben; neuer unabhaengiger v1-Vertrag mit
technischen Integrationen, bestehenden Rechteprofilen und eingeschraenkten
Scopes. Admin-only Tokenverwaltung/Swagger/OpenAPI, lesende Webseite-DTOs,
explizite Fachadapter, private Dateizugriffe und bestehende Upload-Wiederaufnahme.
Migration76 additiv nur ClubUnio, keine bestehenden Rechte erweitert oder
Client-Tokens automatisch angelegt. FK78 fuer die Profil-/Vereinsgrenze gezielt
angewendet. Finale API-Gruppe119 Tests/26,554 Assertions gruen; reale HTTPS-
Abnahme mit isoliertem QA-Verein und angemeldete Swagger-/Verwaltungspruefung
erfolgreich. Release20261026-clubunio-api-v1-final ergaenzt responsive Scope-
Auswahl und no-store fuer Tokenantworten. Abdeckungsmatrix benennt bewusst
offene Spezialadapter, keine pauschale Vollabnahme aller Webfunktionen.
App-Neubau folgt separat; SaaS/Betrieb und PHPMaker DEV/PROD
bleiben unveraendert. Siehe CLUBUNIO-API.md.

## Gezielte Bexio-Gutschriftzuordnung (25.10.2026)

Offizielle Doku und Sandbox-Oberflaeche bestaetigen unter Verkauf > Mehr >
Zahlungen erfassen (Manuell) ein Betragsfeld plus Zielrechnungs-Auswahl
pro Gutschrift. Abschluss26.10.2026: GS-00007 mit10 auf RE-00015 (Payment36)
und20 auf RE-00016 (Payment37) verrechnet; ClubUnio-Salden10/5,
Kundenguthaben110 Rest0, Korrektur427 confirmed. Nachweise in
CLUBUNIO-FINANCE-ACCEPTANCE.md. Kein automatischer API-Schreibweg daraus
ableiten. Keine Runtime-/Schema-/Datenmigration und kein Deployment noetig;
bestehende Buchungen sowie PHPMaker DEV/PROD unveraendert.

## Sponsorenlauf in CHF (25.10.2026)

Betragseingaben und Anzeigen durchgehend CHF: Verwaltung, Mitgliederportal und
oeffentliche Webzusage. Serveradapter rechnet exakt in interne Ganzzahl-Rappen,
Punkt/Komma und maximal zwei Nachkommastellen, optionale Obergrenze bleibt null.
Keine Umrechnung bestehender DB-Werte, keine Schema-/Rechte-/App-API-Aenderung,
kein Bexio-Versand oder Bankzahlung. CLUBUNIO-SPONSOR-RUN.md. Release
20261025-clubunio-sponsor-chf, Rueckweg sponsor-visual; Legacy DEV/PROD unveraendert.

## Sichtabnahme Dokumentenserien/Sponsorenlauf (25.10.2026)

Angemeldete Chrome-Pruefung ueber ClubUnio/Pi-Proxy abgeschlossen: Historie,
Vorlageneditor ohne Speichern, private Serie41, Anlass/Teilnehmer134 und
Abrechnung42 am Desktop sowie390px. Layoutluecken/Checkboxbreite korrigiert,
breite Tabellen innen scrollbar und Statusbeschriftungen nicht abgeschnitten.
Reines Blade-Delta deployed, keine Schema-/Rechte-/Fachaenderung oder externer
Schreibaufruf. Testdaten unveraendert; PDF vom Benutzer selbst geprueft, weil
dessen Viewer-Erweiterung die Browsersteuerung blockierte. Genaue Testgrenzen:
CLUBUNIO-SPONSOR-DOCUMENT-ACCEPTANCE.md. API/SaaS/Betrieb/Legacy unveraendert.

## Azure-/Bexio-Live-Abnahme (25.10.2026)

Dokumentserie41 mit neuem privatem Azure-PDF erfolgreich, identische SHA256 beim
direkten Ruecklesen und geschuetzten Webabruf, anonym404, keine Duplikate.
Sponsorenlauf134 mit synthetischen Daten, fuenf Runden und CHF3.00-Obergrenze;
Bexio RE-00017 angelegt/ausgestellt, Testversand an Admin bestaetigt, Status
Versendet zurueckgelesen. Keine echte Zahlung. Laenderfeld im Adapter korrigiert
(`iso_3166_alpha2`), Testdouble nach realem Vertrag nachgezogen. Vorherige
Versandkonfiguration wiederhergestellt, QA-Referenzsaison/Teamzuordnungen inaktiv.
Originalbestand unveraendert; immutable QA-Evidenz erhalten. Drei Live-Webkernel-
Tests/27 Assertions sowie14 Provider-/Billing-Tests/73 Assertions bestanden.
Manuelle angemeldete Desktop-/Mobilpruefung anschliessend durchgefuehrt, siehe oben.
CLUBUNIO-SPONSOR-DOCUMENT-ACCEPTANCE.md. Kein API-/SaaS-/Betriebs- oder Legacy-Delta.

## Dokumentenserien und Sponsorenlauf (25.10.2026)

Zwei Legacy-Erweiterungen als native ClubUnio-Webmodule umgesetzt. Serien mit
unveraenderlichen Vorlagenversionen/Empfaengersnapshots, frischer Vorschau,
wiederaufnehmbarer privater PDF-Ablage und getrennten geprueften Rueckgaben.
Sponsorenlauf mit Saison-/Teambezug, Teilnehmerbestand, Helferrechten, Runden-
Freigabe, geschuetzten Zusagen und widerrufbaren Aliaslinks. Oeffentliche Zusagen
bleiben bis bewusster Admin-Aktivierung gesperrt; Testmail nur an Admin.
Einzelabrechnung mit expliziten Buchhaltungszuordnungen, fixer Sandbox-Pruefung,
durabler Ausfuehrungsabsicht und Sync-Auftraegen ohne blinde Schreibwiederholung.
Migrationen73/74/75 ausschliesslich ClubUnio; keine Legacy-Datenuebernahme,
kein Refresh und keine neue Rechtevorlage. Vorlagen/Belege bei Rollback erhalten.
Details, Abnahmegrenzen und offene Live-Pruefungen in CLUBUNIO-DOCUMENT-SERIES.md,
CLUBUNIO-SPONSOR-RUN.md und CLUBUNIO-SPONSOR-BILLING.md.
App-API, SaaS, Betrieb und bestehendes PHPMaker DEV/PROD unveraendert.

## Saisonplanung fachlich-technisch abgenommen (23.10.2026)

Gesamtablauf einschliesslich verbindlichem Browserabschluss nur mit isolierten
Testdaten durchgefuehrt: drei Teams, drei Preise/Regeln, elf Zuordnungen, drei
Trainingszeiten; alle25 Ergebnisverknuepfungen korrekt. Quellsaetze und echter
Vereinsbestand unveraendert; temporaere QA-Daten/Zuordnung entfernt. Staff-/TL-
Drag nun visuell bestaetigt. Staff-Funktionsuebergabe beim Drag und Mitglied-ID-
Suche korrigiert; Abschluss mit expliziter Seitenbestaetigung. ClubUnio deployed,
keine Migration oder Rechteerweiterung. Technische Restabnahme des Wizards erledigt;
Freigabe eines echten Vereinsplans bleibt Aufgabe der Verantwortlichen.
CLUBUNIO-SEASON-ACCEPTANCE.md. API/SaaS/Betrieb/PHPMaker DEV/PROD unveraendert.

## Wizard-Interaktionen abgeschlossen (23.10.2026)

Echtes Drag-and-drop aus Pool und zwischen Mannschaften geprueft. Voll befuellte
Trainingszeit nach Neuladen erhalten; schneller Autosave ueberschreibt keine
laufenden Eingaben mehr. Neue Planung/Verwerfen mit Seitenbestaetigung, Verwerfen
im Browser erfolgreich. QA136 verworfen, Entwurf112 unveraendert, keine Saison
verbindlich angelegt und keine Fachtabellen befuellt. Desktop/390px geprueft.
Korrektur auf ClubUnio deployed; keine Migration oder Rechteaenderung.
Automatisierte Tests decken zusaetzlich Spieler/Staff/TL-Verschieben und alle
Trainingszeitfelder ab. Vollstaendige Fachabnahme bleibt davon getrennt.
API/SaaS/Betrieb und PHPMaker DEV/PROD bleiben ausgeschlossen.
CLUBUNIO-SEASON-PLANNING.md.

## Wizard-Sichtpruefung und Anzeige (23.10.2026)

Browser-Plugin erlaubt angemeldete Desktop-/390px-Sichtpruefung. Kein verbindlicher
Abschluss. Korrekturen: Navigation unter Sport, Firmen-/ID-Fallback statt leerer
Mitgliederzeilen samt Suche, begrenzter Pool-Scrollbereich fuer schmale Ansichten.
Keine Rechte-/Schema-/Fachregel-Aenderung. Korrekturen deployed und nach Verbindungs-
abbruch in frischem angemeldetem Tab visuell bestaetigt, Desktop/390px ohne
horizontalen Ueberlauf. Gefuellte Trainingszeiten und echtes Drag-and-drop noch
offen. CLUBUNIO-SEASON-PLANNING.md. PHPMaker DEV/PROD unveraendert.

## Profil-Seed-Regression und Wizard-Sichtpruefung (22.10.2026)

Seed71-Test prueft seine eingefrorene Rechtevorlage statt heutiger Modulvorlage.
Zusaetzlicher Test schuetzt vorhandene Profile und Benutzerzuordnungen vor
Ueberschreiben/Rechteerweiterung. Nur Tests/Doku; keine Migration, Rechteaenderung
oder neuer Runtime-Release. Wizard-Sichtpruefung erneut durch Browsersteuerung
wegen nicht zuverlaessig feststellbarer URL blockiert und weiterhin offen.
Alle30 Profil-/Wizard-Tests mit220 Assertions erfolgreich, ohne Testausschluss.
Details: CLUBUNIO-SEASON-PLANNING.md. API/SaaS/Betrieb/PHPMaker DEV/PROD unveraendert.

## Saisonplanungs-Wizard (21.10.2026)

Sieben Webschritte mit verschluesselten, versionierten Entwuerfen; Saisonvorlage,
Mannschaften, neue Beitraege/Regeln, Spielerpool mit Vorschlaegen/Drag-and-drop,
Staff/TL, Trainingszeiten und frischer Abschlusspruefung. Erst bestaetigter
Abschluss erstellt alle Objekte gemeinsam ueber bestehende Fachservices.
Rollback bei Fehlern und idempotenter Wiederholungsabschluss; keine Rechnungen,
Nachrichten oder Umstellung der aktuellen Saison. Migration72 nur in ClubUnio:
season_plans/season_plan_results. Kein Bestandsimport/PHPMaker-Eingriff.
Angemeldete visuelle/fachliche Gesamtplan-Abnahme bleibt offen; Computersteuerung
hat Browserzugriff sicherheitsbedingt beendet. CLUBUNIO-SEASON-PLANNING.md.
API, SaaS und Betrieb weiterhin ausgeschlossen.

## Zwei-Zielrechnungen-Sandbox vorbereitet (19.10.2026)

Neue synthetische Rechnungen RE-00014/15/16 und lokale Korrektur427,
ohne alte Belege zu veraendern, E-Mails oder Zahlungen auszuloesen.
Manuell eine neue GS30 erstellen, zuerst10 auf RE-00015, nach Pruefung20
auf RE-00016. Provider- und lokaler Zwei-Schritt-Nachweis bleiben offen.
Details: CLUBUNIO-FINANCE-ACCEPTANCE.md. Keine Schema-/Runtimeaenderung;
Fixtures nicht produktiv migrieren. PHPMaker DEV/PROD unveraendert.
Zwischenpruefung: gemeldete CHF10-Verrechnung auf RE-00015 im direkten
Providerabruf noch nicht sichtbar (Rest20, keine Verrechnungsnachweise).
GS-Nummer/Firma klaeren, zweite Teilverrechnung noch nicht freigegeben.

## Finanz-Abnahmeabgleich (19.10.2026)

GS-00004/RE-00009 und GS-00005/RE-00013 erneut lesend live bestaetigt;
veraltete Offen-Vermerke berichtigt. Naechste Fachabnahme: ein Guthaben auf
zwei Zielrechnungen verteilen. Keine erneute Anlage bestehender Gutschriften,
keine Schema-/Runtimeaenderung. CLUBUNIO-FINANCE-ACCEPTANCE.md.

## Performance-Gesamtmessung (19.10.2026)

Zwoelf Web-Lifecycle-Szenarien je dreimal gemessen; synthetisches Speichern,
Trainings-PDF/Kopie und grosse Historie separat mit Rollback. Wiederholbare
CLI-Suite mit Median/Spannweite, Abfragen/DB-Zeit, ohne Identitaetsausgabe.
Kein weiterer belegter Fachcode-Engpass; keine Rechte-/Cache-/Schemaaenderung.
Browser-Ende-zu-Ende-Abnahme bleibt offen, Steuerung aus Sicherheitsgruenden
beendet. Messwerte/Grenzen: CLUBUNIO-PERFORMANCE-ACCEPTANCE.md.

## Platzwart-Einschraenkung (19.10.2026)

Eigenes Modul fuer Platzverfuegbarkeit/Bemerkungen, keine Status-Wertetabelle.
Bestehende breite Anlagenrechte anderer Profile erhalten. Profilupdate ohne
Benutzerzuordnung oder Schemamigration. CLUBUNIO-CARETAKER-SCOPE.md.

## Synchronisations-/Protokollperformance (18.10.2026)

Uebersicht ohne vorab geladene Verlaufseintraege; pro geoeffnetem Auftrag
20 Eintraege, aeltere ueber separate Pagination vollstaendig erreichbar.
Listenprojektion ohne technische Tokens und ohne ungenutzte Payloads.
Frische Admin-/Vereinspruefung beim Oeffnen und Blaettern. Keine Historie
geloescht, keine Aenderung der Sync-Ausfuehrung oder Rechte. Keine Migration.
CLUBUNIO-SYNC-VIEW-PERFORMANCE.md.

## Vorbereitete SVS-Profile (18.10.2026)

Sieben Verwaltungsprofile inklusive Platzwart angelegt, ohne Benutzerzuordnung.
Bestehende Rechte unveraendert; keine Schema- oder Anwendungsmigration.
Definition, Pruefung und Migrationshinweise: CLUBUNIO-SVS-ACCESS-PROFILES.md.

## Trainingsplan-Performance (18.10.2026)

Planliste nur mit sichtbaren Metadaten statt vollstaendigen Plan-JSONs;
Teamlabels einmal indizieren. Unbeschraenkte Fachleserechte brauchen keine
ungenutzte Teamliste beim Detail-/PDF-Zugriff. Frische Rechte und Trainer-
Teamscopes bleiben erhalten. KI-/Kopierlimits unter gleichem Lock gemeinsam
zaehlen. Keine KI-Vertrags-/Qualitaets- oder Datenbankaenderung.
CLUBUNIO-TRAINING-PERFORMANCE.md.

## Dossierdialoge (18.10.2026)

Drei Browser-Abnahmebefunde korrigiert: verschachtelte Rechnungs-Audits,
explizite Tabellenaktualisierung beim Positionsdialogschluss und Ladezustand
der Relation-Tabs; deutsche Positions-/Verlaufsbeschriftungen. Keine Migration
oder Benutzerrechteaenderung. CLUBUNIO-DOSSIER-UI-FIXES.md.

## Serien-/Absenzperformance (18.10.2026)

Kapazitaet im SQL zaehlen statt Teilnehmerdaten zu laden. Absenzperioden
innerhalb eines gesperrten Schreibvorgangs einmal lesen; Terminabgleich nur
fuer das betroffene Mitglied. Serienvorschau verwendet unveraenderliche
Datumswerte erneut. Rechte, Fristsperren, Revisionen und Audit erhalten.
Keine Migration. CLUBUNIO-SERIES-ABSENCE-PERFORMANCE.md.

## Beitrags-/Entwurfsperformance (17.10.2026)

25er-Stapelvorschau mit gebuendelter Saison-/Regel-/Preis-/Familien-/Positions-
Grundlage und gemeinsamer Ergebnisberechnung. Einzelentwurf weiterhin frisch
unter bestehenden Locks, Spieler-Verknuepfungen einmal lesen. Rechte, Rappen,
Fingerprints und Audit erhalten. Kein Bexio-Versand, keine Migration.
CLUBUNIO-CONTRIBUTION-PERFORMANCE.md.

## Profilabnahme (17.10.2026)

Geschaeftsstelle nur lesen und Finanzen bearbeiten automatisiert abgenommen:
6 Tests/564 Assertions inklusive Ressourcen-/Untertabellenpruefung. Testdaten
zurueckgerollt, bestehende Rechte per Fingerprint unveraendert. Keine Migration,
kein Deployment, keine Benutzerumstellung. Details: CLUBUNIO-PROFILE-ACCEPTANCE.md.

Manueller Browserdurchlauf auf dev.clubunio.ch mit zwei separaten Testkonten
ebenfalls erfolgt: Rechtegrenzen, Rechnungs-/Positions-/Spesenbearbeitung und
PDF bestaetigt, Testdaten anschliessend entfernt. Offen aus der UI-Abnahme:
Rechnungsverlauf entpackt after_value.invoice nicht, Elternzeile/Tab nach
verschachtelten Dialogen nicht frisch, Positionsaktion "Edit line" unuebersetzt.
Keine pauschale Vollabnahme aller Dialoge; Details und Bildbelege im Testbericht.

## Saison-/Mehrfachaktionsperformance (17.10.2026)

Saisonvorschau mit gruppierten Zuordnungen, gemeinsam geladenen Mitgliedern
und passenden Zielteams. Auswahl-Select nur ID/Label; Snapshot-Lock-Reads
fuer Mehrfachaktionen gebuendelt. Frische Schreibrechte, Versionen, HMAC und
Audit unveraendert. Keine Migration. CLUBUNIO-SEASON-BULK-PERFORMANCE.md.

## Rundnachrichten-Performance (16.10.2026)

Benutzer-/Mannschaftsauswahl mit Serversuche statt voller Listen,50 Treffer
und separate Labels fuer bis500 gewaehlte IDs. Statuskatalog je Tabellenaufbau
statt je Zeile; frische Empfaenger-/Versandpruefung und atomare Zustellung
unveraendert. Keine Migration. CLUBUNIO-ANNOUNCEMENT-PERFORMANCE.md.

## Formular-/Lookupperformance (16.10.2026)

Mitgliederauswahl mit begrenzten Anzeigespalten; Spesen-Bankkontoauswahl ohne
Leerabfrage und mit schmaler Projektion. Lookuppruefung beim Mitgliedersave
pro Tabelle gebuendelt, Status-/Empfaengerdaten im selben Save wiederverwendet.
Frische Rechte, Feldabhaengigkeiten, Version/Audit erhalten; keine Migration.
Details und Testgrenzen: CLUBUNIO-FORM-PERFORMANCE.md.

## PDF-/Vorschauperformance (16.10.2026)

Bexio-PDF ohne unbenutzte lokale Relationen, PDF.js direkt im Vorschaufenster
statt zusaetzlicher Viewer-HTML-Anfrage. Worker-/Canvas-Cleanup bei Schliessen
und Dokumentwechsel. Frische Dokument-/Sandboxpruefung und Downloads erhalten,
kein Dokumentcache, keine Migration. Details: CLUBUNIO-PDF-PERFORMANCE.md.

## Signage-/Anlagen-/Busperformance (16.10.2026)

Signage-Lookups innerhalb eines Requests gesammelt, Design-/Periodenwerte
pro Aufbau wiederverwendet. Bus-Neuanlage ohne doppelte Teamliste und mit
minimalen Mitgliederauswahlfeldern; Labels per ID statt wiederholter Suche.
Frische Aktionsrechte, oeffentliche Freigaben und historische Garderoben
erhalten. Keine Migration. Details: CLUBUNIO-SIGNAGE-BUS-PERFORMANCE.md.

## Dynamische Rollen (16.10.2026)

Modul-/Funktionsprofile mit Nur-Lesen-Vorlage, Admin-Editor, Benutzerzuordnung,
Revision und Audit. Arbeitsbereichszugang getrennt von konkreten Fachrechten.
Explizite Pruefungen in Fachservices, Policies, Webaufrufen, Untertabellen,
Livewire-Aktionen, Downloads, Exporten und Versand. Bestehende Portalfilter
bleiben erhalten; Profile erhalten keine Portalrolle und keine impliziten
Office-Rechte. Ein Rechteentzug gilt auch fuer bereits geoeffnete Dialoge.
Migrationen69/70 plus Aktivierung71; keine bestehenden Konten umstellen.
Gesamtpruefung bestanden und auf ClubUnio bereitgestellt; Abschlussstand in PI.md. Details und
Zugriffsgrenzen: CLUBUNIO-DYNAMIC-ROLES.md. PHPMaker DEV/PROD unveraendert.

## Dossier-Auswahlaktionen (16.10.2026)

Mehrfachstatus fuer Funktionen/Sponsoring/Veranstaltungen im Mitgliederdossier;
gezielte Mannschaftsauswahl bei Saisonuebernahme. Gleiche Fachservices,
Mandantenbindung, Revisionen, Audit und atomare Konfliktbehandlung. Keine
Schema-/Datenmigration; PHPMaker DEV/PROD unveraendert. Details in
CLUBUNIO-DOSSIER-COMFORT.md.

## Listen-/Exportperformance (16.10.2026)

Vereinsrelation fuer acht Auswertungsressourcen gesammelt laden; CSV-Exporte
ohne reine Anzeige-Relationen und mit begrenzter Feldauswahl. Finanz-CSV vor
Header-Versand aufbereitet. Rechte, Filter/Sortierung, 5000er-Grenze, Maskierung
und Audit erhalten; keine Migration. Details: CLUBUNIO-REPORT-PERFORMANCE.md.

## Dossier-Komfortfunktionen (16.10.2026)

Atomare Mehrfachaktionen fuer Zuordnungen, lesender Aenderungsverlauf und
Saisonuebernahme mit signierter Vorschau/Dublettenpruefung. Keine DB-Migration;
vorhandene Objekt-IDs/Auditdaten bleiben bei spaeterer Migration erhalten.
Details und Grenzen: CLUBUNIO-DOSSIER-COMFORT.md. PHPMaker DEV/PROD unveraendert.

## Spesen-/Dokumentperformance (16.10.2026)

Anmeldeliste ohne Mandantenabfrage pro Zeile, Spesenpositionsbuttons mit
begrenztem Render-Lesecheck und Anhangvorschau erst auf Abruf. Fachaktionen,
Azure-Sicherheitsgrenzen und Fehlerreferenzen unveraendert. Keine Migration
und kein PHPMaker DEV/PROD-Eingriff. Details:
[Spesen und Dokumente](CLUBUNIO-EXPENSE-DOCUMENT-PERFORMANCE.md).

## Verbleibende DB-Leseabfragen (16.10.2026)

Menue-/Seitensichtbarkeit und bestaetigter Backoffice-Leseeinstieg nutzen den
vorhandenen Requestkontext. Admin/Office und Mandanten weiterhin getrennt;
Schreibaktionen und Portalrollen bleiben frisch. Team-/Einladungsfilter als
SQL-Unterabfragen statt vorab geladener ID-Listen. Keine DB-Migration.
Tests und Messungen: CLUBUNIO-DB-READ-PERFORMANCE.md.
PHPMaker DEV/PROD, API und SaaS unveraendert.

## Untertabellen: restliche Aktionen (16.10.2026)

Wiederherstellen fuer Zuordnungen, direkte Aktivstatusaktionen, sichere
Positionskopien und Schluesselrueckgabe. Bestehende Fachservices und Sperren
erhalten; keine DB-Migration. Details: CLUBUNIO-RELATION-ACTIONS.md.
PHPMaker DEV/PROD unveraendert; API/SaaS/Betrieb nicht erweitert.

## Teamplanung- und Kalenderperformance (16.10.2026)

Wiederholte Datumsumwandlungen fuer Konflikte/Tageszellen gebuendelt,
bereits autorisierte Teamlabels wiederverwendet. Sichtbarkeits-, Rollen-,
Einladungs- und Fristsperren unveraendert, kein Rechtecache. Referenztests
einschliesslich Mikrosekunden und Zeitumstellung sowie Portal-Entzugstest.
Keine Datenmigration. Details: CLUBUNIO-PLANNING-PERFORMANCE.md.
PHPMaker DEV/PROD, API und SaaS unveraendert.

## Dashboard- und Detailperformance (16.10.2026)

Kennzahlen, Statusdiagramme und Rechnungsdetail-Summen mit gebuendelten
Abfragen; fachlich unpassende Bexio-Aktionen kurzgeschlossen, ohne Rechte
zu cachen. Mitglieder-/Spesendetails und Dossier-Untertabellen mitgeprueft.
Frische Rollen-/Schreibpruefungen, Betrags- und Austrittsregeln erhalten.
Keine Datenmigration. Details: CLUBUNIO-DASHBOARD-DETAIL-PERFORMANCE.md.
PHPMaker DEV/PROD, API und SaaS unveraendert.

## Dossier-Kopien und Aktivstatus (16.10.2026)

Funktionen, Sponsoring und Veranstaltungszuordnungen: direkte Kopier-,
Deaktivierungs- und Wiederherstellungsaktionen. Versionsschutz und Audit
ueber bestehenden Fachservice. Keine DB-Migration. Details:
CLUBUNIO-DOSSIER-LIFECYCLE.md. PHPMaker DEV/PROD unveraendert.

## Filter-/Suchperformance mit frischen Aktionsrechten (16.10.2026)

Livewire-Darstellung buendelt wiederholte Mandantenpruefungen nur waehrend
des Renderns. Eingaben, Aktionen und verschachtelte Mounts bleiben frisch;
kein Rechtecache zwischen Anfragen. Filter plus Suche, Mandantentrennung,
Rollenentzug und Ausnahme-Cleanup getestet. Keine Datenmigration; bestehende
Import-/Fachregeln bleiben unveraendert. Details: CLUBUNIO-PERFORMANCE.md.
Nur ClubUnio; PHPMaker DEV/PROD, API und SaaS unveraendert.

## Weitere Dossierdialoge (16.10.2026)

Familienzuordnungen in beide Richtungen, Anmeldungspruefung im Dossier und
eingebettete Guthaben-/Gutschrift-/Rueckerstattungsseiten ergaenzt.
Bestehende Fachservices, Rechte und Nachweisregeln bleiben massgeblich.
Keine Schema-/Datenmigration. Details: CLUBUNIO-DOSSIER-DIALOGS.md.
PHPMaker DEV/PROD unveraendert; API, SaaS und Betrieb ausgeschlossen.

## Mitglieder-/Mannschaftsdossiers: Finanzdialoge (16.10.2026)

Rechnungen und Spesen direkt bearbeiten, Positionen im rechten Dialog.
Neue Belege im Mitgliederdossier; neue Spesen auch bei Mannschaften.
Mannschaftsrechnungen nur ueber explizite Beitragspositionszuordnung.
Keine DB-Migration; Zuordnungen beim spaeteren Import erhalten.
Details: CLUBUNIO-DOSSIER-FINANCE.md. PHPMaker DEV/PROD unveraendert.

## Saison: Rechnungen und Spesen direkt bearbeiten (16.10.2026)

Belegkopf/Neuanlage und wiederverwendete Positionsmanager im Saison-Dialog;
interne Rechnungsfreigabe/Storno/PDF sowie Spesenstatus ohne Menuewechsel.
Serverseitige Saisonbindung und unveraenderte Fach-/Revisionssperren.
Keine DB-Migration. Details und Grenzen: CLUBUNIO-SEASON-FINANCE.md.
PHPMaker DEV/PROD, API, SaaS und Betrieb unveraendert.

## Performance73: Abfragen statt mehr RAM (16.10.2026)

Messungen zeigen wiederholte Mandanten-/Rollenpruefungen als Hauptanteil der
Seitenwartezeit. Rechtekontext nur waehrend eines GET, erneute Pruefung bei
jedem Request/Write, Tenant-Beziehungen gebuendelt. Keine Ergebnis-/Rechtecaches
ueber Requests hinweg und keine DB-Migration. ClubUnio-FPM-Pool mit zwei warmen
Prozessen, maximal acht parallelen Anfragen statt vier; Speicher pro Request
bleibt256M. Pruefungen, Vergleichswerte und Ruecknahme: CLUBUNIO-PERFORMANCE.md.
PHPMaker DEV/PROD, API und SaaS bleiben unveraendert.

## Navigation: angemeldete Sichtpruefung (16.10.2026)

Desktop/Mobile-Stichprobe abgeschlossen, Suchtreffer in eingeklappten
Menuegruppen korrigiert. Details: CLUBUNIO-NAVIGATION.md.
Reines JS/CSS/View-Delta, keine Datenmigration oder Berechtigungsaenderung.
PHPMaker DEV/PROD, API, SaaS und Betrieb unveraendert.

## Gezielter Betriebsschutz Nginx (16.10.2026)

Auf ausdruecklichen Benutzerauftrag nach dem Adress-/Startausfall:
Systemd-Wiederanlaufregel fuer bestehenden Pi-Nginx, zehn Sekunden Pause,
keine dauerhafte Startversuchssperre. Keine neue Netzwerk-/Proxyfreigabe und
keine DB-/Appmigration. Isolierter Nginx-Test statt echter Netzunterbrechung.
Versionierte Quelle, Installer, Tests und Ruecknahme:
CLUBUNIO-NGINX-RECOVERY.md. Andere Betriebs-/API-/SaaS-Pakete bleiben geparkt;
PHPMaker DEV/PROD und aktueller ClubUnio-Anwendungsrelease unveraendert.

## Eigener lokaler Projektordner (16.10.2026)

ClubUnio liegt jetzt physisch unter C:\ClubUnio mit unveraendertem eigenem
Git-Repository. Alter SVS-Pfad bleibt Junction, PHPMaker-Quellpfade fuer reine
CLI-Migration explizit getrennt. Kein DB-/Servermigrationsschritt, kein neues
Deployment. Details: CLUBUNIO-LOCAL-WORKSPACE.md. Neue Arbeiten nur im eigenen
Arbeitsordner, keine weiteren Projektkopien erstellen.

## Fachpaket72: Geschuetzte Dokumentuploads

Additive eigene Migration68: verschluesselte Binaer-/Metadaten, SHA256 und
unveraenderlicher Azure-Zielpfad in document_uploads; echte NULL-Akteure fuer
oeffentliche Anmeldungen im Syncjournal. Mitglieder-/Anmelde-/Spesenanhaenge
erst nach bestaetigter Uebertragung publizieren, Timeout mit gleichem Pfad
lesend aufloesen; kein blindes Neuhochladen. Zentrale manuelle Azure-Pruefqueue,
frische Quellrechte, Speicherlimits, Freigabesperre bei offenen Dateien.
Keine Altdateimigration/-loeschung. Ruecknahme behaelt Staging und APP_KEY.
Details/Migrationsschritte: CLUBUNIO-DOCUMENT-UPLOADS.md. API, SaaS, Betrieb
und PHPMaker DEV/PROD unveraendert. GS-00005 mit RE-00013 auf Kontakt3 im
Providerweb verrechnet und in ClubUnio bestaetigt:10.00 Guthaben verbraucht,
Rechnung20.00/offen10.00. OriginalRE-00006 unveraendert. Keine Bankzahlung.

## Aufgabenorientiertes Menue (16.10.2026)

Dashboard vor Mitglieder/Sport/Finanzen/Anlagen & Kommunikation/Auswertungen.
Stammdaten und Konfigurationen hinter einer gegliederten, durchsuchbaren
Einstellungen-Uebersicht statt Einzelpunkten in der Hauptnavigation.
Nur bereits autorisierte Links werden umgeordnet, alle Direktlinks bleiben.
Kein DB-Migrationsschritt. Details und Pruefungen: CLUBUNIO-NAVIGATION.md.

## Navigation und Dossierbearbeitung (16.10.2026)

Menuesuche, benutzerbezogene Desktopbreite, Fachicons und gegliedertes
Mitgliederdossier. Saison-/Mannschafts-/Mitgliederzuordnungen, Beitragsregeln
und Trainingszeiten direkt im Dossier pflegen; passende Hauptlisten mit
Kopieren/Deaktivieren. Historie und Fachvalidierung bleiben erhalten.
Keine DB-Migration. Finanzbearbeitung aus Saison ist inzwischen separat
ergänzt: CLUBUNIO-SEASON-FINANCE.md. Umfang: CLUBUNIO-WORKSPACE-EDITING.md.
PHPMaker DEV/PROD und API/SaaS bleiben unveraendert.

## Fachpaket71: Synchronisation und normale Bexio-Bedienung

Eigene additive Migration67 speichert mandantengebundene Syncauftraege und
unveraenderliche Ereignisse. Bexio-Uebertragung/-Aktionen/-Status/Katalog und
SFV-Abruf werden vor externem Zugriff erfasst; KI-Fehler werden zur Pruefung
gesichert. Bestehende Fehlerjournale koennen ohne externe Writes uebernommen
werden. Nur Adminwiederholung mit Lease/Revision und unveraenderter Verbindung;
unklare Bexio-Writes nur abgleichen, nie blind erneut senden. Manueller Abschluss
ist kein Synchronisationsnachweis. Normale Rechnungsaktionen am Objekt,
technische Testseiten nicht mehr in der Navigation. Azure-Upload-Staging und
weitere externe Versandadapter sind ein gesonderter Ausbau, kein stiller
Fallback. Kein neuer Cron/Worker. Details: CLUBUNIO-SYNCHRONISATION.md.
GS-00005 in Bexio mit10.00 inkl.0.75 MWST bestaetigt, noch unverrechnet.
PHPMaker DEV/PROD, API, SaaS und Betrieb unveraendert.

## Fachpaket69: Uebrige Verwaltungswege

Bexio-Verbindung in Filament-Layout, zentraler Mandant und stale-tab-geschuetzter
Verbindungsstart; Dokumentrouten ohne Vereinskennung. Kein DB-Schritt, keine
Neuverbindung. Oeffentliche Signage/Anmeldung und eingeschraenktes Portal bleiben
bewusst getrennt. PDF-Drawer bleibt rahmenlos. Details: CLUBUNIO-WORKSPACE.md.
Nur ClubUnio; bestehendes DEV/PROD und API/SaaS unveraendert.

## Fachpaket68: Einheitliche Bus- und Planungsverwaltung

Bus, Teamtermine, Absenzen, SFV und Trainingsplaene nutzen die gemeinsame
Filament-Navigation mit aktivem Sitzungsmandanten statt Vereinskennung in URLs.
Teamkalender bleibt in der Teamplanung; optionale Busbelegung dort bleibt.
Vorhandene Fachservices und eingeschraenkte Portalwege werden nicht ersetzt.
Formularnachweis mit Mandantenrevision, alte Verwaltungslinks nur bei passendem
Kontext, keine Weiterleitung alter Schreibaktionen. Auch Routencache und
Livewire-Folgeaufrufe erhalten den Kontext. Keine DB-Migration oder Datenkopie.
Spaetere Portal-/App-Migration gesondert planen, nicht mit dieser Umstellung
vermischen. Details und Rollback: CLUBUNIO-WORKSPACE.md.
PHPMaker DEV/PROD, API, SaaS und Betriebsautomatisierung bleiben unveraendert.

## Fachpaket67: Teilkorrekturen / Kundenguthaben / Web-Fachabgleich

Neue eigene Migration66: Kundenguthaben und unveraenderliches Verrechnungsjournal.
Adminregistrierung aus freigegebener Originalkorrektur mit manueller
Steuer-/Betragsattestation; providerbestaetigte Zuordnung auf mehrere Rechnungen
des gleichen verifizierten Rechnungsempfaengers. Rest und Nachweise im
Mitgliederdossier und auf Zielrechnungen; kein freies Geld-/Rueckerstattungskonto.
PMP-Matrix fortgeschrieben und Metadatencheck konsistent. Stammdatenpflege
prueft nun auch den Benutzer-Aktivstatus frisch. Keine Rueckmigration.
Live-Steuerfall18/RE-00006 bleibt bis manuell neu angelegter GS offen;
RE-00009/GS-00004 lesend bestaetigt. Details/Grenzen:CLUBUNIO-CUSTOMER-CREDITS.md.
API/SaaS/Betrieb und PHPMaker DEV/PROD bleiben unveraendert.

## Fachpaket66: Vereinsbezogenes Signage

Kompakte TV-Ansicht nach SVS-Referenz, gemeinsame Vorschau/oeffentliche Anzeige.
Vier mandantengebundene Designsettings, Admin-Dialog mit Audit/Versionsschutz.
Eigene additive Migration65; keine Fachdatenmigration. Standardperiode initial
erste aktive, explizite Pflege statt behaupteter automatischer Winterumschaltung.
Details: CLUBUNIO-SIGNAGE-DESIGN.md. API/SaaS/Betrieb und PHPMaker unveraendert.

## Fachpaket65: Oeffentliche Signage und Testanmeldung

Defekten Livewire-Alias der Signage-Vorschau explizit registriert. Neue Webseiten
/signage/sv-sissach und /join/sv-sissach, Links in Vorschau/Anmeldeliste. Nur
heutige freigegebene Spiele, keine Mitglieder-/Anmeldedaten im Display.
Anonyme Neuanmeldung mit Vereinslookups, privatem Azure-Upload, Einwilligung,
CSRF/Session/Throttle/Honeypot und UUID-Doppelschutz; kein oeffentlicher Editweg.
Additive eigene Migration64 plus explizite Publikationssettings. Outbound aus,
Testkennzeichnung bleibt; vor spaeterem Ersatz der bestehenden Anmeldung
Datenschutz/Dokumentpflicht/Versand fachlich abnehmen. Keine Altuebernahme.
Details: CLUBUNIO-PUBLIC-WEB.md. API/SaaS/Betrieb/PHPMaker DEV/PROD unveraendert.

## Fachpaket64: Direkte Rechnungsuebertragung in die Sandbox

Admin-Button bei intern freigegebenen neuen Rechnungen, explizite Bestaetigung,
separate generische Testkontakte fuer weitere Mitglieder. Importierte
Kontakt-IDs/Altbelege bleiben unveraendert. Nur SVS Api Test, Entwurf ohne
E-Mail/Bankzahlung. Additive eigene Migration63 fuer Empfaengerregistry und
Versandpruefungszuordnung; keine Bestandsmigration. Timeoutabgleich nur lesend,
keine blinde Wiederholung. Nachgewiesen mit synthetischer Rechnung9298 /
RE-00010 CHF1.00. Ruecksprung belaesst Nachweise im additiven Schema.
Details: CLUBUNIO-INVOICE-TRANSFER.md. API/SaaS/Betrieb/PHPMaker DEV/PROD ausgenommen.

## Fachpaket63: Bexio-Gutschriften eindeutig abgleichen

RE-00009/GS-00004 live lesend bestaetigt und lokal abgeglichen: CHF10.05
Gutschrift, keine Geldzahlung, Rest0. Lokaler Gutschriftsnachweis107; Wiederholung
ohne neue Belege/Revision. Gutschriftnummer, Provider-ID, Eintrag, Betrag und
urspruengliche Rechnung statt alleiniger Gesamtsaldo-Pruefung. Webauswahl der
verrechneten GS-Nummern und sichtbarer Nachweis, keine freie Referenzbehauptung.
Kein Schemaeingriff. Alter TestGS-00002 bleibt unveraendert; eigenstaendiges
Kundenguthaben ohne Verrechnung und Mehrrechnungsverteilung weiterhin separat.
Details: CLUBUNIO-CREDIT-ALLOCATION.md. Kein API/SaaS/Betrieb/PHPMaker-DEV/PROD.

## Fachpaket62: Materialuebergaben und historische Uebernahme

Web-Entwurf, Materialpositionen, Bereitstellung, Selbst-/Eltern-Empfangsbestaetigung,
geschuetztes PDF, Revision/Audit, unveraenderliche bestaetigte Nachweise.
Mitgliederdossier/Portal und eigener Statuslookup; keine qualifizierte Signatur.
Additive eigene Migration61/62; eine historische unterschriebene Quittung mit
beiden Azure-Originalen per Hash geprueft archiviert. Weitere18 Trainingsplaene
eindeutig zugeordnet und privat archiviert, elf Quellen weiter zu klaeren;
Qualitaetssperren bleiben. GS-00002 gemeldet, Bexio6 Rueckfluss noch0:
keine blinde Bestaetigung. Details: CLUBUNIO-MATERIAL-RECEIPTS.md.
Keine App-API, SaaS, Betriebsumstellung oder PHPMaker-DEV-/PROD-Aenderung.

## Fachpaket61: Ankuendigungen und Rundnachrichten

Webentwuerfe mit Benutzer-/Rollen-/Mannschafts-/Gesamtauswahl, Vorschau und
bestaetigte interne Veroeffentlichung. Berechtigte Eltern, Deduplizierung,
Empfaenger-/Textsnapshot, Revision/Audit, Rueckzug und Portalansichten.
Eigene additive Migration60 (Brandingrelease60 hatte keine Migration).
Keine Altnachrichten importiert, keine externen Rundmails/FCM, keine neuen Jobs.
Details: CLUBUNIO-ANNOUNCEMENTS.md. API/SaaS/Betrieb und PHPMaker DEV/PROD bleiben
ausgenommen; Quittungs-Fachvertrag sowie Hardware-/Sandbox-Fachabnahmen offen.

## Blaue Identitaet, Release60

15.10.2026: Verbundenes U als SVG, Verwaltung/Portal/Login/Favicon und
Markenaktionen blau. Semantische Statusfarben unveraendert. Keine Migration;
Ruecksprung59 moeglich. Details: CLUBUNIO-BLUE-BRAND.md.

## Fachpaket59: Mitgliederantraege und allgemeine Dokumentpflege

Eigener Web-Antrags-/Pruefweg, verschluesselte Snapshots, aktuelle Eltern-/
Identitaetsrechte, Konflikt-/Doppelantragsschutz, Revision/Audit. Allgemeine
Mitgliederdokumente auf privatem Azure mit UUIDs und expliziter Portal-Freigabe;
Upload/Aktivpflege in Liste und Mitgliederdossier. Interne Notifications,
kein echter Versand. Migration59 nur eigeneDB; keine Altantraege automatisch
importiert, keine Bestandsdateien verschoben oder oeffentlich freigegeben.
Details: CLUBUNIO-MEMBER-CHANGES-DOCUMENTS.md. Offen: redaktionelle Ankuendigungen,
Quittungs-Fachvertrag und bestehende manuelle Hardware-/Sandbox-Abnahmen.
API/SaaS/Betrieb und PHPMaker DEV/PROD bleiben ausgenommen.

## Fachpaket58: PMP-Fachabgleich und gezielte Dossierluecken

104 Objekte/814 Felder/31 Beziehungen/218 Eventreferenzen inventarisiert,
ohne Zugangsdaten oder Codeexport. Vollstaendige Objektzuordnung in
CLUBUNIO-PMP-COVERAGE.md; kein automatisches Vollstaendigkeitsversprechen.
Vereinsfunktionen/Qualifikationen/Veranstaltungen pflegbar, Dossierpflege fuer
Funktionen mit Mehrfachqualifikation, Schluessel, Sponsoring und Gaeste ergaenzt.
Saisondossier um Beitragsregeln erweitert; Lookup-Display2-Export korrigiert.
Eigene Migration58 nur Revisionsfelder; keine Bestandsdaten neu zugeordnet.
Weiter offen: eigene Web-Aenderungsantraege, allgemeine Mitglieder-Uploadpflege,
redaktionelle Ankuendigungen und Quittungs-Fachvertrag sowie Benutzerabnahme.
Details: CLUBUNIO-PMP-ACCEPTANCE.md. Alte Offen-Vermerke unten sind Historie.
API/SaaS/Betrieb und PHPMaker DEV/PROD unveraendert.

## Fachpaket57: Mitgliederanmeldungen und Wiedereintritt

Webworkflow samt TL/Pool/Probetraining/Annahme/Ablehnung, Dublettenpruefung,
Wiedereintritt auf vorhandener Mitglied-ID, atomarer Mannschaftsuebernahme und
Elternvorschlaegen ohne automatische Berechtigungsfreigabe vervollstaendigt.
Private UUID-Azure-Uploads, Dokumentverwaltung, Vorlagen/Protokoll und gezielter
Testmailversand nur an admin@svsissach.ch. Eigene additive Migration57.
Keine Bestands-Annahme oder Rueckmigration nach PHPMaker. Spaeteren neuen
Produktionssnapshot, fachliche Abnahme und Cutover separat planen.
Details: [Anmeldungen und Wiedereintritt](CLUBUNIO-REGISTRATION-COMPLETION.md).
DEV/PROD, App-API, SaaS und Betrieb unveraendert.

## Fachpaket56: Altplaene, Schluesselbox-Simulation, Instagram

Eigene Migrationen55/56. 41 Quellen geprueft, ein Plan privat archiviert,
29 gueltige Plaene warten auf Mannschaftszuordnung; elf Quellen ausgeschlossen.
18 Altplaene benoetigen aktuelle Qualitaetspruefung. Keine Original-SVG-Ausfuehrung.
Instagram live acht Beitraege; Schluesselbox nur nichtphysische Simulation.
Echter Hardwareadapter und manueller Bexio-Teilgutschrifttest bleiben offen.
Details: [Fachpaket56](CLUBUNIO-TRAINING-KEYBOX-INSTAGRAM.md).
PHPMaker DEV/PROD unveraendert; API/SaaS/Betrieb weiterhin ausgenommen.

## Fachpaket55: Gutschriften und Rueckerstattungen im Web

Eigene Rechnungen: Teil-/Vollgutschriften, Originalpreis-/Steuersnapshots,
Freigabe, manuelle Bexio-Zuordnung mit technischer Gesamtbetragspruefung,
Rueckerstattungsvormerkung und synthetische manuelle Nachweise ohne Banktransfer.
Listen/Statuslookups/Ansichten/Dossiers/Dashboard, Summe/Revision/UUID/Audit.
Live Storno-Gutschrift33 zugeordnet; Bexio7 Eingang10+5, Zahlungsliste15 und
Guthaben5 lesend bestaetigt. Lokaler Testnachweis5, keine echte Rueckzahlung.
Neue Teilgutschrift10 mit Steuer lokal freigegeben; manuelle Bexio-Anlage noch
offen, da kein API-Anlage-Endpunkt. Nicht als automatischen Kreditadapter werten.
Migration52/53/54 eigeneDB; PHPMaker DEV/PROD, API/SaaS/Betrieb unveraendert.
Details und Abnahmegrenzen: CLUBUNIO-CREDITS-REFUNDS.md. Danach Altplan-
Konvertierung/Zuordnungen, Bus-Keybox und Instagram-Fachabnahme separat.

## Verwaltungs-URLs und Mandantenwahl

14.10.2026 Release54: Verwaltung ohne /clubunio/{slug}, automatische
Mandantenwahl, Dropdown bei mehreren Berechtigungen. Filament-Scoping
erhalten; Schutz alter Browser-Tabs und CSRF-Formulare beim Wechsel.
Keine DB-Migration. Standalone Portal-/Dokument-/Kalenderlinks kompatibel.
Tests/Framework-Upgrade-Hinweise: CLUBUNIO-TENANT-NAVIGATION.md.

## Zentraler Bexio-Callback

14.10.2026: ClubUnio-Bexio nach /integrations/bexio umgestellt. Callback
ohne Mandantenslug, serverseitiger benutzergebundener Einmalkontext und
erneute Rechtepruefung. APP_URL dev.clubunio.ch. Keine DB-Migration,
PHPMaker unveraendert. Restliche mandantenlose Webnavigation bleibt offen.
Details und Testgrenzen: CLUBUNIO-BEXIO-DOMAIN.md.

## Domainwechsel: Infrastruktur vorbereitet, Routing offen

14.10.2026: Pi erlaubt dev.clubunio.ch, .com wird weitergeleitet. Proxy/TLS
getestet; oeffentliche DNS-Eintraege fehlen noch. Keine DB-Umbenennung.
Naechster Anwendungsschritt: mandantenlose Webpfade mit autorisiertem
Mandantenwechsel und Schutz alter Livewire-/Browserkontexte. Filament-
Scoping bleibt zwingend erhalten. Noch NICHT umgesetzt. Migrationsfolge,
Abnahmetests und Custom-Domain-Zielbild siehe CLUBUNIO-DOMAINS.md.

## Paket52: freie Rechnungen und Steuer-/Rundungsabgleich

Manuelle Webrechnungen fuer Bussen, Dressbezug, Merchandising und weitere
Leistungen; Kategorien pflegbar, gespeicherte Ansichten/Filter erhalten.
Explizite Steuerbehandlung, unveraenderliche Positionssnapshots, CHF-Rundung,
integrierter PDF-/Portal-/Dashboard-/CSV-/Status-/Zahlungsabgleich umgesetzt.
Live gemischter Beleg8440/Bexio6 CHF40.25 bisBezahlt/Rest0; drei weitere
Rundungs-/exempt-Belege angenommen. Keine echten Zahlungen/Emails.
Eigene Migration50/51; Altbetraege nicht umgerechnet. Details und Grenzen:
CLUBUNIO-GENERAL-INVOICES.md. API/SaaS/Betrieb bleiben ausgeklammert.
Eigenstaendige Gutschriften/Rueckerstattungsprozess bleiben noch offen.

## Paket51: Katalogverwaltung und Artikelzuordnung

Artikel-/Steuerkatalog atomar aus bestaetigter Sandbox, lokale Labels und
Aktivierung, Such-/Statusfilter, Gueltigkeitsdaten, Rollen/Revisionsschutz.
Artikel in Rechnungspositionen mit aktuellem Providercheck, Preise/Rabatte
bleiben individuell. Synthetischer Testartikel1 und Rechnung8371/Bexio5
CHF10 live angenommen, Wiederholung ohne Duplikate. Migration48/49 eigeneDB.
Details CLUBUNIO-BEXIO-CATALOG.md. Steuerpflichtige Rechnungen bleiben
gesperrt: Steuersnapshots, Rundung und Finanzabgleich bilden naechsten Schritt.
PHPMaker DEV/PROD, API, SaaS und Betriebsentwicklung unveraendert.

## Paket49 Teil1: PDF-Vorschau

14.10.2026: lokale PDF.js-Vorschau mit Seitenwechsel/Zoom/Download ersetzt
Browser-PDF-Plugin im Rechnungs-SlideOver. Keine DB-Migration erforderlich.
Authentifizierung und Dokumentberechtigungen bleiben. Desktop/Mobiltest mit
synthetischem PDF bestanden; Live-Dossierabnahme angemeldet noch offen.
Artikel-/Steuersonderfaelle nur katalogseitig geprueft, NICHT abgeschlossen;
steuerpflichtiger Versand bleibt gesperrt. Details CLUBUNIO-PDF-PREVIEW.md.
API/SaaS/Betrieb und PHPMaker DEV/PROD unveraendert.

## Paket48: Zahlungen, Finanzabgleich und Spesen bis Bezahlt

14.10.2026: Rechnung7765/Bexio3 live mit Teilzahlung10 und Restzahlung10
bis9/Bezahlt getestet. Spesen1114 live BOOKED -> MANUAL -> PAID, lokal B,
Rest0 und ein Nachrichtenereignis. Keine Bankuebermittlung.
Finanzstand/Gutschriften/Restbetrag auditiert, Vorschau vor Uebernahme frisch
pruefen; offene Listen/Dashboard/CSV nutzen den Rest. Gutschrift33 aus Storno
der Rechnung7950 live abgeglichen; unabhaengige Gutschriftanlage weiter offen.
Migration47 auf eigener gemeinsamer DB; keine neuen ini-Parameter/Jobs.
Details CLUBUNIO-FINANCIAL-SANDBOX.md, Test-/Deploymentnachweis PI.md.
Naechste Fachabnahme: Artikel-/Steuersonderfaelle und unabhaengige Gutschrift.
API/SaaS/Betrieb und PHPMaker DEV/PROD weiterhin ausgeklammert.


## Paket47: Elternrechnung bis QR-PDF und Stornierung

14.10.2026: Elternempfaenger, sichtbare CHF-Rabatte, lokale Freigabe,
echte Bexio-Freigabe, QR-PDF und Stornierung mit Statusrueckfluss umgesetzt.
Sandbox-Rechnung7950/Bexio4 CHF33 erfolgreich von Entwurf ueber8 nach19,
Rechnung/Positionen/lokaler Workflow storniert. Keine Zahlung oder Mail.
Migration45 Aktionsjournal;46 fehlender Positionslookup P. Eigene ClubUnio-DB.
Details und Webablauf: CLUBUNIO-INVOICE-SANDBOX.md. Deploymentnachweis: PI.md.
Die historischen Offenpunkte unten sind nicht der aktuelle Gesamtstand.
Weiter offen: Zahlungs-/Teilzahlungs-/Gutschriftabnahme, Bill-Freigabe und
Zahlungsauftrag, steuerpflichtige Sonderfaelle. API/SaaS/Betrieb bleiben geparkt.


## Sandbox-Abnahme begonnen 14.10.2026

Bexio-Sandbox SVS Api Test ist verbunden. HTTP-Lesetests lokal/Pi, OpenID-Refresh,
3 synthetische Kontakte und1 steuerbefreiter Entwurf samt PDF erfolgreich.
Wiederholung ohne doppelte Anlage. Details CLUBUNIO-BEXIO-SANDBOX.md.
Damit ist "auf Sandbox warten" erledigt, nicht die gesamte Bexio-Fachabnahme.
Offen: isolierte lokale Sandbox-Testdaten/IDs, echter geschuetzter Schreibadapter,
Lieferantenbeleg/Upload/Freigabe/Zahlung/Abgleich. Kein PROD-ID-Recycling.

## Fachpaket43: Altlisten-Abgleich

14.10.2026: Schluesselliste und Spots-Versandliste im Web, Suche/Filter,
persoenliche Ansichten und auditiertes CSV. Migration40/41 eigene ClubUnio-DB,
Status-Spotsregel pflegbar. Exakte Regeln/Unterschiede zum Alt-SQL stehen in
CLUBUNIO-LEGACY-REPORTS.md. Dies schliesst den technischen Altlisten-Abgleich aus42;
fachliche Anwenderabnahme bleibt offen. Training-Snapshot:31 erfolgreiche Plaene,
davon30 ohne TeamSaison, weitere10 Auditfehler/Zwischenstaende. Kein Import geraten.
Naechstes Fachpaket: bestaetigte Altplan-Konvertierung mit Besitzer-/Teamzuordnung.
Bexio bis Sandbox unveraendert. API/SaaS/Betrieb und PHPMaker DEV/PROD ausgenommen.
Test- und Deploymentnachweis siehe PI.md.

## Fachpaket42: Web-Abschlussrunde Listen, Signage, Bus, Training

14.10.2026: aktuelle Abdeckungsmatrix und verbleibende Grenzen stehen in
CLUBUNIO-WEB-COMPLETION.md. Historische Offen-Vermerke unten nicht isoliert lesen.
Neu: Mitgliederlisten-CSV, separate Spieler-Elternkontaktliste, Bankadress-
Abgleich/Editor/Export, angemeldetes Signage-Vollbild und Admin-Instagram-Schalter,
auditierte historische Buszuordnung, KI-Planarchiv/Wiederherstellung/private Kopie.
Migration000039 auf eigener gemeinsamer ClubUnio-DB ausgefuehrt, 2838 Banken mit
importiertem Domizil.14 unvollstaendige Buszuordnungen bewusst nicht geraten.

Vor Cutover: Altplan-Konvertierung (41 Auditzeilen sind nicht41 fertige Plaene),
Spots-Familien-/Schluessellisten-Detailabgleich, Bus-Keybox-Integration/Widerruf,
Instagram-Livetest und fachliche Benutzerabnahme. Oeffentlicher Kioskbetrieb,
API und SaaS bleiben ausgeklammert. Bexio bis Sandbox unveraendert.
Deploymentnachweis/Tests siehe PI.md; kein pauschaler Vollstaendigkeitsabschluss.

## Fachpaket41: Bexio-Testablauf und Finanzkorrekturen

Lokal/Pi als20261013-clubora-41 aktiv, Ruecksprung40.63 gezielte Tests mit359
Assertions erfolgreich, HTTP200/302 und Dienste geprueft. Visuelle Pruefung
wegen CDP-Timeout nicht moeglich. Kein Gesamttest, kein echter Bexio-Schreibtest.

13.10.2026: zusammenhaengende Simulation von Anhang-Upload/UUIDs/Dokumentanlage,
persistentem Schrittjournal, Wiederholungsschutz und expliziter Testklaerung.
Migration000038 auf eigener ClubUnio-DB: nur technische Testtabellen erweitert.
Finanzen: manuelle Entwurfspositionen wiederherstellen, stornierte eigene
Rechnungen archivieren/wiederherstellen; Historie/Teamverknuepfungen erhalten.
Centgenaue Konsistenzpruefung bei Freigabe und frische Kontoberechtigung.

Migrationsschritt:000038 anwenden, neuen Code ausliefern; keine Bestandsdaten-
oder Dateimigration, keine neuen ini-Parameter. Vor Rollback auf40 neue running-
Testlaeufe klaeren. API/SaaS/Betrieb und PHPMaker DEV/PROD bleiben unveraendert.
Echter Versand technisch gesperrt. Details:CLUBUNIO-BEXIO-DISPATCH.md und
CLUBUNIO-INVOICES.md. Deployment-/Testnachweis in PI.md.

Weiter offen, nicht als abgeschlossen behandeln: echter Bexio-Schreibadapter
und Remote-Abgleich, Bill-Freigabe/Zahlungsdaten/-auftrag, fachliche Steuerfaelle,
QR-/Zahlungsrechnung und Ersatzlauf stornierter Beitraege. Reale Buchungen und
Benachrichtigungen bleiben bis separater Freigabe verboten.

## Fachpaket40: Spesenanhaenge in der Bexio-Versandpruefung

Lokal/Pi als20261013-clubora-40 aktiv, Ruecksprung39 erhalten.
45 gezielte Tests/162 Assertions erfolgreich, HTTP200/302,Dienste aktiv.
Visuelle Pruefung wegen Browser-Timeout nicht moeglich; kein Gesamttest.

Azure-Inhaltspruefung, Pflichtbelege, Dateitypen/Groessen, Deduplizierung und
Checksumme in Fingerprint-Version4. Azure-Reads ohne neue Datenbanksperren;
danach erneuter Fach-/Rechte-/Zuordnungsvergleich. Web:Anzahl/Groesse.
Migration37 additiv, keine Dateimigration oder neue Parameter. Grenzen und
Migrationshinweise: CLUBUNIO-BEXIO-DISPATCH.md; Deployment/Tests: PI.md.
Noch kein Upload an Bexio, keine Datei-UUIDs oder echten Buchungen.
API/SaaS/Betrieb und PHPMaker DEV/PROD bleiben ausgeschlossen.

## Fachpaket39: Bexio-Rechnungsempfaenger

Lokal/Pi als20261013-clubora-39 bereitgestellt, Ruecksprung38 erhalten.
HTTP200/302, Dienste aktiv; Migration36 erfolgreich angewendet.

Explizite Mutter-/Vater-Kontaktzuordnung in Mitgliederliste und Dossier,
separat vom Mitglieds-/Spesenlieferantenkontakt. Identitaetsbindung,
Revisionsschutz und datensparsames Audit; keine automatische Remote-Zuordnung.
Migration36 additiv auf eigener ClubUnio-DB, keine Bestandskontakte veraendert.
31 gezielte Tests/99 Assertions erfolgreich, inklusive Webaktion.
Browserpruefung wegen Verbindungs-Timeout nicht moeglich, kein Gesamttest.
Deploymentabschluss siehe PI.md. Details CLUBUNIO-BEXIO-DISPATCH.md.
Noch offen: Anhaenge/Zahlungsdaten, weitere Steuermodelle, echter Transport
und Abgleich unklarer Ausgaenge. API/SaaS/Betrieb/PHPMaker ausgeschlossen.

## Fachpaket38: Bexio-Payload-Aufbereitung

Lokal/Pi bereitgestellt als20261013-clubora-38, Ruecksprung37a erhalten.
29 gezielte Tests/149 Assertions erfolgreich, Migration35 angewendet,
HTTP200/302, Dienste aktiv. Kein Gesamttest oder echter Provider-Schreibtest.

Rechnungen/Spesen werden nach lokaler Fachpruefung in vorbereitete Provider-
Anfragen ueberfuehrt. Keine HTTP-Aufrufe oder Originaldokument-Aenderungen.
Pflichtparameter, Empfaenger, Adresse, Positionsgrenzen und Mapping geprueft;
Konfiguration fliesst in Fingerprint-Version2 ein. Details/Grenzen siehe
CLUBUNIO-BEXIO-DISPATCH.md. Migration35 ergaenzt nur fehlende leere Einstellungen.
Auslieferung/Pruefergebnis siehe PI.md. Vor echtem Versand fehlen Transport,
Provider-Abnahme, weitere Empfaenger-/Steuerfaelle, Anhaenge und Zahlungsdaten.
API/SaaS/Betrieb und PHPMaker DEV/PROD bleiben ausgeschlossen.

## Fachpaket37: Bexio-Versandpruefung (Simulation)

Lokal/Pi bereitgestellt als20261013-clubora-37a,vorheriger Fachstand36 erhalten.
21 Tests/120 Assertions und Nachtest10/37 nach Seitenregistrierung erfolgreich.
HTTP200/302 und Dienste geprueft. Kein Gesamttest/visueller Browsertest.

Web-Vorschau fuer freigegebene eigene Rechnungen/Z-Spesen, lokale Validierung,
Fingerprint/Frist/Erstellerbindung, atomare Testlaeufe und Wiederholungsschutz.
Annahme/Ablehnung/Unklar simuliert, keine HTTP-Schreibaufrufe oder Status/ID-
Aenderungen an Dokumenten. Migration34 nur eigene ClubUnio-DB.
Noch KEIN fertiger Versandadapter: Provider-Payload/Empfaenger/Steuerparameter,
HTTP-Transport und Abgleich unklarer realer Ausgaenge bleiben offen.
Details CLUBUNIO-BEXIO-DISPATCH.md; Deploymentabschluss PI.md.
API/SaaS/Betrieb und PHPMaker DEV/PROD ausgeschlossen; echte Writes gesperrt.

## Fachpaket36: Speziallisten-Exporte

Lokal/Pi bereitgestellt als20261012-clubora-36,Ruecksprung35.
10 gezielte Tests/137 Assertions erfolgreich,HTTP200/302 und Dienste geprueft.
Kein Gesamttest oder manueller Export echter Personendaten.

CSV fuer Mitglieder ohne Mannschaft und Passivmitglieder; Saison/Suche/Filter/
Sortierung und persoenliche Ansichten werden erhalten. Erneute fachliche und
Rollenpruefung vor Download, feste sparsame Spalten,5000-Zeilen-Limit und Audit.
Keine Migration/Parameter; Details CLUBUNIO-REPORTS.md, Deploymentabschluss PI.md.
API/SaaS/Betrieb und PHPMaker DEV/PROD unveraendert ausgeschlossen.
Weitere Altlisten/Bankadress-Abgleich,Anlagen-Fachprozesse,ausgehende Bexio-
Vorgaenge und Fachabnahme bleiben offen; Instagram-Freischaltung separat.

## Fachpaket35: Wetter und Instagram

Lokal/Pi bereitgestellt als20261012-clubora-35, Ruecksprung34 erhalten.
Migration33 abgeschlossen.37 gezielte Tests/332 Assertions erfolgreich;
Desktop/Mobil lokal, angemeldete Pi-Anzeige und Wetterabruf erfolgreich,
HTTP200/302,Dienste aktiv. Kein Gesamttest aller Testsuiten; Versand aus.
Signage-Vorschau mit isoliertem Nachladen, Cache/Fehlerpause, sichtbarer Aktualitaet,
validierten Daten und ohne Secrets im Browser/Log. Vier Wetterparameter additiv,
kein Cronjob. Wetter live erfolgreich, Instagram implementiert und automatisiert
getestet, bleibt aber deaktiviert: Aktivierung und echter Feed-Test noch offen.
Details: CLUBUNIO-SIGNAGE-FEEDS.md; Test-/Deploymentabschluss PI.md.
Oeffentlicher Displaybetrieb, weitere Anlagenprozesse, ausgehende Bexio-Vorgaenge,
Speziallisten und Fachabnahme bleiben separate Themen. API/SaaS/Betrieb und
PHPMaker DEV/PROD weiterhin ausgeschlossen. Historische Abschnitte bleiben erhalten.

## Fachpaket34: Vereinsstamm und Signage-Logos

Lokal/Pi bereitgestellt als20261012-clubora-34, Ruecksprung33 erhalten.
28 gezielte Tests/289 Assertions erfolgreich. Desktop/Mobil lokal und angemeldete
Vereinsliste auf Pi geprueft, HTTPS200/302 und Dienste aktiv. Kein Gesamttestlauf.

Vereine/Logos verwaltbar, Gastgeber/Gast-Vereinsauswahl statt freier Nummer,
Prueffilter und persoenliche Ansichten, feste SFV-Logoquelle mit Platzhalter.
Keine Aenderung an Mannschaftsnamen, Garderoben oder Match-ID durch Auswahl.
Migration32 und einmaliger Import in eigener ClubUnio-DB:1447 Vereine;
Konflikte3108/3120/3538 bewusst zur Fachklaerung offen. Keine Wettkaempfe migriert
oder automatisch mit Vereinen verknuepft. Detail: CLUBUNIO-FOOTBALL-CLUBS.md.
Test-/Deploymentabschluss PI.md. Weitere Pakete: Instagram/Wetter, weitere
Anlagen-Fachprozesse, ausgehende Bexio-Vorgaenge, Speziallisten und Fachabnahme.
API/SaaS/Betrieb und PHPMaker DEV/PROD bleiben ausgeschlossen.

## Fachpaket33: Benutzerverwaltung und SFV-Sammelpruefung

Lokal/Pi bereitgestellt als20261012-clubora-33, Ruecksprung32 erhalten.
Regression der beiden Fachtestsuiten:151 Tests/1487 Assertions; anschliessend
8 gezielte Tests/62 Assertions fuer letzte Ergaenzungen erfolgreich.
Desktop/Mobil lokal sowie HTTPS200/302 und aktive Dienste nach Deployment
geprueft. Keine realen Konten oder Wettkaempfe beim Funktionstest veraendert.

Verwaltung -> Benutzer und Rollen: Admin-only Kontenanlage/Bearbeitung,
Aktivierung, Rollen-/Portalvergabe und Passwortsetzen. Passwortfreies Audit,
Revisionsschutz, letzter-Admin-Schutz und Mandantentrennung. Rollen-Lookup
account_roles; keine frei editierbare Rechteengine. Migration31 additiv auf
eigener ClubUnio-DB, keine bestehenden Benutzerrollen/Aktivflags geaendert.
Benutzerzuordnungen zu Mitgliedern/Kindern bleiben separate Maske.
Details/Restpunkte CLUBUNIO-ACCOUNTS.md.

SFV: Zeitraum-Sammelvorschau mit Konfliktliste, atomare bestaetigte Uebernahme,
Signage-Ausblendvorschlaege fuer abgesagte/wegverlegte verknuepfte Spiele.
Keine automatische Wiederanzeige, keine Loeschung, Garderoben bleiben erhalten.
Details CLUBUNIO-FACILITIES.md, Test-/Deploymentabschluss PI.md.
Offen bleiben Logo-/Instagram-/Wetterintegration, weitere Anlagen-Fachprozesse,
ausgehende Bexio-Vorgaenge, restliche Speziallisten und fachliche Abnahme.
API/SaaS/Betrieb und PHPMaker DEV/PROD weiterhin ausgeschlossen.

## Fachpaket32: SFV nach Wettkaempfe

Lokal/Pi bereitgestellt als20261012-clubora-32, Ruecksprung31.16 Tests/139
Assertions erfolgreich; echter SFV-Abruf und Vorschau lokal erfolgreich.
Keine realen Wettkaempfe beim Test veraendert. HTTPS200/302,Dienste aktiv.

Web-Vorschau und bestaetigte Einzeluebernahme mit bestehender SFV-Verbindung,
Spielort-/Spielfeldzuordnung, revisionsgesicherter Verknuepfung, Dublettenschutz
und Audit. Manuelle Garderoben/Seiten/Bemerkungen/Kategorien/Vereinsnummern und
Sichtbarkeit bleiben erhalten. Migration30 ergaenzt getrennte SFV-Teamnamen;
auf eigener ClubUnio-DB ausgefuehrt. Bestehenden SFV-Cache danach neu abrufen.
Details/Grenzen: CLUBUNIO-FACILITIES.md. Deployment-/Testabschluss siehe PI.md.
API, SaaS, Betrieb/Cutover und PHPMaker DEV/PROD bleiben ausgeschlossen.
Offen: abgesagte/wegverlegte Spiele automatisch behandeln, Massenuebernahme,
Vereinslogo-Zuordnung, Instagram/Wetter und restliche Anlagen-Fachprozesse.

Historischer Stand32: Verwaltung -> Benutzerzuordnungen verwaltete nur
Konto-/Mitglied-/Elternverknuepfungen. Vollstaendige Benutzerkonten- und Rollen-
verwaltung wurde in Folgepaket33 ergaenzt (oben); keine automatische
Rechteerweiterung. Rollenvergabe nur Admin, mit Audit und Schutz des letzten
Admins planen. Nicht mit der vorhandenen Zuordnungsmaske gleichsetzen.

## Fachpaket31: Listenexporte

Release20261012-clubora-31 lokal/Pi aktiv, Ruecksprung30. Tests10/135 erfolgreich,
HTTPS-Login/CSS200 und Listenschutz302. Keine echte Exportdatei in der
Browserpruefung erzeugt; Downloads mit isolierten Testdaten automatisiert geprueft.

Spieler/Staff/Familien/Bankkonten: gefilterter und sortierter CSV-Export fuer
Admin/Office, zusaetzlicher Mandantenschutz, maskierte IBAN, Formelneutralisierung,
5000-Zeilen-Limit und metadatenarmes Export-Audit. Keine Schemamigration.
Bestehende persoenliche Ansichten bleiben wirksam. Spalten sind fest definiert.
Details CLUBUNIO-REPORTS.md; Test-/Deploymentabschluss PI.md.
Weitere Speziallisten/Bankadress-Abgleich und Fachabnahme bleiben offen.
API/SaaS/Betrieb unveraendert ausgenommen, keine PHPMaker-DEV/PROD-Aenderung.

## Aktuelles Fachpaket: Busreservierungen

Release30 lokal/Pi aktiv: auditierte Umbuchungen, interne Aenderungs-/Stornonachrichten,
optionale Busanzeige im Kalender samt ICS und geschuetzte Keybox-Zeitfenstervorschau.
Keine physische Codeausgabe; Provider-/Widerrufsprozess bleibt offen.
Keine neue Schemamigration; fehlende Nachrichtenvorlagen additiv seeden.
Tests19/254 erfolgreich; HTTPS-/Dienstpruefungen erfolgreich, Ruecksprung29.
Test-/Deploymentnachweis in PI.md, Fachdetails CLUBUNIO-BUS-RESERVATIONS.md.

12.10.2026: Web-Anfrage, Genehmigung/Ablehnung/Storno, Rollen-/Team-/Mitgliederschutz,
Konfliktpruefung, Revision/Audit, interne Benachrichtigungen und Auswahlpflege.
Migration29 additiv in ClubUnio ausgefuehrt, 1 Bus/18 Reservationen aus bestehendem
legacy_prod-Snapshot; 14 ohne vollstaendige Zuordnung bewusst unveraendert.
Details und verbleibende Bus-Themen: CLUBUNIO-BUS-RESERVATIONS.md.
Release29 lokal und auf ClubUnio Pi bereitgestellt, Ruecksprung28 behalten.
Gesamtregression175 Tests/1661 Assertions erfolgreich. Desktop-/Mobilmasken
lokal angemeldet geprueft, ohne reale Schreibaktion. HTTPS-Login/CSS200,
Busseiten ohne Anmeldung302; FPM/Scheduler aktiv. PHPMaker DEV/PROD unveraendert.
API, SaaS und Betrieb/Cutover weiterhin ausgenommen. Naechste Fachschritte:
Echte Bus-Keybox-Ausgabe, weiterer Anlagen-/Signage-Ausbau, verbleibende
Fachlisten sowie ausgehende Bexio-Prozesse ohne echten externen Schreibbetrieb.

## Vorheriges Fachpaket: Finanzeditoren, Exporte und Signage

Fortsetzung 12.10.2026: Mapping-/Positionsstatus-Editor, auditierte Entfernung
manueller Entwurfspositionen und gefilterte Finanz-CSV-Exporte umgesetzt.
Keine neue DB-Migration. Details: CLUBUNIO-FINANCE-EDITORS-EXPORTS.md.
Release28 auf ClubUnio-Pi bereitgestellt; Regression127/1248, finaler Nachlauf4/62.
Naechster groesserer Ausbau: Busreservierungen/Anlagen und restliche Fachlisten.
Ausgehende Bexio-Prozesse bleiben ebenfalls offen, nicht durch Mapping ersetzt.
Signage-Vorschau aktualisiert minuetlich, Heute-Modus mit Schweizer Tageswechsel
und Erhalt manuell gewaehlter Vorschau-Daten; kein oeffentlicher Displaybetrieb.

Generelle Entwicklungsfreigabe bestaetigt: Fachpakete ohne erneute Einzelabfrage
umsetzen und testen. API und Betrieb/Cutover bleiben ausgenommen, ebenso SaaS.
Keine echten Bexio-Schreiboperationen oder Mitgliedernachrichten ohne separate
Freigabe. Testserver-Deployment bedeutet keine Produktiv-Betriebsfreigabe.
Offene Pakete nicht pauschal als abgeschlossen markieren.

12.10.2026: Release27 mit lesender Vorschau und bestaetigter lokaler Uebernahme
fuer Rechnungen/Positionen und bezahlte Spesen. Migration28 additiv ausgefuehrt.
Eigene OpenID-Verbindung, Audit, Zehn-Minuten-Ablauf und Wiederholungsschutz.
Details und offene Bexio-Schreibprozesse: CLUBUNIO-BEXIO-RECONCILIATION.md.
API/SaaS, automatischer Abgleich und physischer Push bleiben ausgenommen.

## Vorheriges Fachpaket: KI-Trainingsplanung

12.10.2026: Web-Erstellung, Bearbeitung, Teamfreigabe, explizit bestaetigte
KI-Pruefung und PDF mit sicheren schematischen Positionsgrafiken umgesetzt.
Migration27 nur ClubUnio; bestehende OpenAI-Konfiguration/Vector Store verwendet.
32 Tests/305 Assertions erfolgreich; neutraler echter OpenAI-Test mit vier
Uebungen erfolgreich. Desktop/Mobil-Erfassung geprueft, fachliche/PDF-Abnahme
und historischer Planimport offen. Details: CLUBUNIO-TRAINING-PLANS.md.

Die beauftragte Reihenfolge bleibt: KI-Trainingsplanung, Bexio-Fachprozesse,
Finanzen, Signage, Bus/Anlagen, Listen/Bedienung. Dieses erste Paket schliesst
die restlichen Fachpakete nicht ab. API/SaaS bleiben geparkt.

Stand 12.10.2026. Verbindliche Richtungsentscheidung des Auftraggebers:

- PHPMaker DEV und PROD bleiben eigenstaendig im Betrieb, auf absehbare Zeit.
- ClubUnio wird parallel mit eigener PostgreSQL-Datenbank entwickelt. Kein
  automatischer Rueckabgleich und keine stillschweigende Umschaltung der App.
- API-Design wird spaeter entschieden: kompatibel, angepasst oder neu. Eine
  koordinierte App-Pause/Store-Veroeffentlichung ist moeglich, kein Versprechen
  eines sofortigen Ersatzes ohne App-Anpassungen.
- SaaS-Produktisierung und mobile API haben vorerst letzte Prioritaet. Vorhandene
  Mandantentrennung bleibt verbindlich; Sicherheit wird nicht aufgeschoben.
- Vor jedem Paket Ist-Zustand, fachliche Regeln, Import, Tests und offene Punkte
  dokumentieren. Produktivmigration erst nach separater Entscheidung und Abnahme.

## Arbeitsfolge

### Bexio OpenID und INI-Bereinigung 12.10.2026

Release25: OpenID-Verbindung via Jumbojett, Admin-Consent mit State/Nonce/PKCE,
automatische atomare Tokenrotation und ein PDF-Retry bei401. Alte kopierte
Tokens/Endpunkt/Cron-Parameter werden durch Migration26 aus den aktiven ClubUnio-
Settings entfernt, vorher privat verschluesselt gesichert. Client-Konfiguration
und fachliche Bexio-Einstellungen bleiben erhalten. Details und Migrationsfolge:
CLUBUNIO-BEXIO-OIDC.md. Benutzer hat Pi-Callback freigegeben; Consent erfolgreich.
PDF6790 lokal/Pi200, eigener Refresh auf Pi und PDF danach ebenfalls erfolgreich.
Regression115/1165 und fokussiert9/96 bestanden. Kein PHPMaker-Eingriff,
keine externen Rechnungs-/Spesenschreibvorgaenge.
API/SaaS unveraendert. SFV-Pagination lokal ebenfalls korrigiert, Bestandteil25.

### Kalender-Webpaket 12.10.2026

Release24: Monats-/Wochenkalender, Mannschafts-Wochenmatrix, kombinierbare
Saison/Team/Art/Status/Suchfilter und geschuetzter manueller ICS-Export.
Direktlinks zu Teamterminen; Ueberschneidungen nur fuer lesbare aktive Termine
derselben TeamSaison. Mehrtagestermine/DST und Einzeleinladungen beruecksichtigt.
Keine Datenmigration; neue Composer-Lock-Abhaengigkeiten fuer standardkonforme
ICS-Dateien. Details/Abnahmegrenzen: CLUBUNIO-CALENDAR.md. Kalenderabo und
Kalenderclient-spezifische Importpruefungen nicht mit manueller ICS-Datei
gleichsetzen. Naechstes Fachpaket: KI-Trainingsplanung im Web. API/SaaS bleiben
geparkt; PHPMaker DEV/PROD und App nicht umgestellt.

### SFV / Gastspieler / Serien 12.10.2026

Webpaket Release23: lesender SFV-Liveimport mit bestaetigter Termin-Uebernahme,
Revisions-/Dublettenschutz; Gastspieler und zusaetzliche Mitgliedereinladungen;
Serien-Massenbearbeitung mit Vorschau, Konfliktschutz und geschuetzten Ausnahmen.
Migration24/25 nur neue ClubUnio-DB. Bestehende17 Serientermine und7 SFV-Referenzen
abgebildet, historische externe Teilnehmer erhalten nur Einzelevent-Zugriff.
Live-SFV-Lesetest63 Spiele, keine realen Teilnahmen/Termine geaendert. Lesende
SFV-Konfiguration aktiviert, andere Integrationen/PHPMaker bleiben unveraendert.
Details und Rechte: CLUBUNIO-TEAM-PLANNING.md. Naechste Abnahme: Trainerrollen,
aktuelle Saison-Zuordnung, bewusstes Absagen/Verlegen aus SFV und Serien-Ausnahmen.
Vor spaeterem Cutover aktuellen Bestand erneut abgleichen, Gaeste/Einladungen,
SFV- und Serien-IDs sowie Zeitsemantik pruefen; keine automatische PROD-Neukopie.
Kalenderexport/KI-Fachfunktionen bleiben offen. API und SaaS bleiben geparkt.
Release23 auf Pi aktiviert, vorher22. HTTPS/Anmeldung/Zugriffsschutz/Scheduler
und echter SFV-Abruf vom Pi erfolgreich geprueft. Fachliche Benutzerabnahme
bleibt vor einem spaeteren Cutover obligatorisch; keine App-Umschaltung.

### Teamplanung-Webpaket 12.10.2026

Teamtermine/Teilnahmen/Anwesenheit und eigene/Eltern-Absenzen sind als neues
Webmodul implementiert. Import nur aus vorhandenem legacy_prod; Migration22/23
auf neuer ClubUnio-DB. Rechte, Fristen, Revisionsschutz, Absenzherkunft und
Wiederherstellung sind zentrale Service-Logik. Wiederholte Einzeltermine,
editierbare Auswahlwerte, Statusfarben und interne Erinnerungen vorhanden.
Details, Tests, Importgrenzen und Cutover-Pruefpunkte: CLUBUNIO-TEAM-PLANNING.md.
SFV-Liveimport, Gastspieler/Einladungen und Serien-Massenbearbeitung sind im
Folgepaket23 ergaenzt. KI bleibt offen. API/SaaS und Cutover nicht im Umfang.

### Gesamtfolge

1. Bestehende Dashboards und Fachlisten uebernehmen, Filter/Lookups und Details
   abgleichen. Zentrale Farblogik fuer gleiche Werte, Text bleibt immer sichtbar.
2. Anlagen, Wettkaempfe, Trainingszeiten, Garderoben und Signage vervollstaendigen.
3. Beitragsberechnung, Rechnungsworkflow/PDF und Bexio-Prozesse vervollstaendigen.
4. Dokumente/Uploads, Anmeldungen, Spesen und Benachrichtigungsablaeufe abschliessen.
5. Teamplanung, Absenzen, SFV und KI-Trainingsplanung fachlich migrieren.
6. Fachliche Abnahme, Fehlerfaelle, Rollen, Betrieb/Backup und Wiederherstellung.
7. Erst danach API-Entscheidung/App-Integration und SaaS-Produktisierung planen.

## Dashboard-Abgleich

Quelle: application/controllers/DashboardController.php sowie Dashboard2.

| Inhalt | Stand ClubUnio |
| --- | --- |
| Mitglieder aktiv, Anmeldungen in Pruefung, Spesen F/Z | Grundkennzahlen vorhanden |
| Mitglieder nach Status | Neu, ohne archivierte Mitglieder |
| Spesen nach Status | Neu, aktive Belege |
| Mitglieder Altersgruppen | Aktive Mitglieder, vollendetes Alter, unbekannte Daten separat |
| Neue Mitglieder 12 Monate / monatlich | Release17: recorded_at aus ErfasstAm, zwoelf Kalendermonate, unbekannte Quelldaten nicht als Import-Neuzugang zaehlen |
| Offene Rechnungen und offener Betrag | Vorhanden, aktive Positionen O, Direktlink zur Fachliste; alte Null/Brutto-Regel beibehalten |
| Rechnungen nach Saison/Status | Release17: Positionsbasierte Aggregation inkl. Ohne Position/Teilweise, aktive Zeilen und Null-Brutto-Regel des Altbestands |
| Spesen Saisonbetraege | Diagramm ueber alle Saisons, nur aktive Belege/Positionen; aktueller Saisonfokus noch offen |
| Tabellen offene Rechnungen/Spesen, Direktaufrufe | Release17: paginierte Dashboardtabellen, offene Positionen bzw. Spesen F/Z, Direktlinks |

## Fachlisten-Abgleich

Quellen: alte Liste*-Modelle/Controller und PMP-Views. Neue Tabellenlisten allein
ersetzen diese fachlichen Auswertungen nicht.

| Bisherige Liste | Stand |
| --- | --- |
| Ehrenmitglieder, Freimitglieder, Supporter, Sponsoren, Spots | Erste lesende Mitgliederlisten mit entsprechenden Flags, Suche und Filtern |
| Offene Beitraege, Spieler ohne Beitrag, zur Bezahlung | Offene Rechnungen und Z-Spesen als Fachlisten; Spieler ohne Beitragsposition filterbar. Beitrags-spezifische Rechnungsauswertung/Exporte offen |
| Mitglieder ohne Team, Passivmitglieder | Paket16: eigene lesende Listen, saisonbezogene Teampruefung, Mitgliederarten konfigurierbar; Details CLUBUNIO-REPORTS.md |
| Spielerliste, Saison-Spielerliste, TeamStaff Saison | Lesende Spieler-/Stafflisten mit Saison/Mannschaft/Suche und eigenen gespeicherten Ansichten |
| Familien mit Kindern, Bankkonten Staff | Paket18: lesende Listen, Filter/persoenliche Ansichten, Dossierlinks; IBAN maskiert, optionaler Staff-Saisonfilter. Vollstaendige Bankadressfelder/Exporte weiterhin offen |
| Spezialfelder/Joins/Exporte aller Altlisten | Abgleich und Abnahme offen |

## Bedienung

- Erste Status-Tabs mit Gesamtzahlen bei Anmeldungen und Spesen vorhanden.
  Zahlen sind mandantenweite Status-Gesamtzahlen vor zusaetzlicher Suche/Filtern.
- Zentrale Farbfunktion fuer Status und erste Lookup-Anzeigen in Filament sowie
  Diagrammen. Gleiche normalisierte Bezeichnung = gleiche Farbe; technische Codes
  aus verschiedenen Objekten werden nicht faelschlich gleichgesetzt.
- Release17: Farben als bearbeitbare Datenbank-Konfiguration; gleiche Bezeichnung
  in Backoffice-Listen/Details/Diagrammen/Tabs/Signage gleich. Portal-Abgleich offen.
- Release14: benannte persoenliche Filteransichten fuer sechs Verwaltungslisten,
  Standard setzen/entfernen, umbenennen/loeschen. Direkte URL-Auswahl hat Vorrang
  vor automatischem Standard; explizites Laden danach moeglich. Suche, Sortierung,
  Filter, Tabs und umschaltbare Spalten enthalten. Keine Rechteerweiterung;
  veraltete Lookups werden abgewiesen. Details: CLUBUNIO-SAVED-VIEWS.md.
- Weitere Listen und Portalansichten erhalten diese Funktion nach Fachabgleich.

## Migrationsjournal

Paket20 lokal/Pi bereitgestellt als20261012-clubora-20, Rollback19. Migration21.
Gesamttest120/1176 und abschliessender Finanztest13/148 bestanden; lokale PDF und
angemeldetes Seitenpanel visuell geprueft, HTTPS/Anmeldeschutz auf Pi geprueft.
Interne Rechnungsbearbeitung/Freigabe/Storno, paginierter
Saison-Beitragslauf und PDF-Vorschau. Bexio-PDF liest unabhaengig vom Aktiv-Schalter;
Live-Zugang aktuell401, gueltige ClubUnio-Zugangsdaten noch erforderlich.
Details/Grenzen: CLUBUNIO-INVOICES.md. Kein produktiver Bexio-Schreibbetrieb.

Paket19 lokal/Pi bereitgestellt: Beitragsvorschau und bestaetigte einzelne Rechnungsentwuerfe,
Familienrabatt/Befreiung, Eindeutigkeitspruefung, Dublettenschutz und Audit.
Release20261012-clubora-19, Rollback18, keine Migration. Gesamttest116/1129;
abschliessend vier fokussierte Tests/31 Assertions bestanden. Angemeldete lokale
Vorschau visuell geprueft, ohne echte Rechnung zu erstellen. HTTPS/Login geprueft.
Details CLUBUNIO-CONTRIBUTIONS-TRAINING.md. Kein abgeschlossener Finanzworkflow:
Massenlauf, Freigabe/PDF/Bexio und die weiteren Fachpakete bleiben offen.

Paket18: Familien-/Bankkontenberichte gemaess bisherigen PMP-Views, keine neue
Migration. Technische Beschreibung und verbleibende Detailabweichungen unter
CLUBUNIO-REPORTS.md. Gesamtauftrag und groessere Fachmodule weiterhin offen.
Lokal/Pi bereitgestellt als 20261012-clubora-18, Rollback17. 112 Tests/1098
Assertions bestanden; HTTPS-Anmeldung und Schutzredirects geprueft. Visuelle
Abnahme nach Anmeldung offen. PHPMaker DEV/PROD unveraendert.

Release17: Anlagen/Wettkaempfe/Garderoben/Signage-Meldungen und interne Vorschau,
zentrale editierbare Farben sowie weitere Original-Dashboards. Migration18-20.
Lokal/Pi bereitgestellt, 107 Tests/1019 Assertions und abschliessender Filtertest
(23 Assertions) bestanden. HTTPS/Assets/Anmeldeschutz geprueft; visuelle Abnahme
nach erneuter Anmeldung offen. Current20261012-clubora-17, Rollback16.
Details und Grenzen: CLUBUNIO-FACILITIES.md. Live-SFV, oeffentliche Signage,
Busreservierungsworkflow, Portal-Farben und weitere Fachpakete NICHT abgeschlossen.
Gesamtauftrag bleibt offen; API/SaaS weiterhin bewusst ausgenommen.

Release16 lokal/Pi: Mitglieder ohne Mannschaft und Passivmitglieder, Migration17
fuer konfigurierbare Mitgliederarten-Merkmale. Saisonbezogene Suche/Filter und
persoenliche Ansichten. 97 Tests / 922 Assertions bestanden, HTTP/Deployment
geprueft. Visuelle Fachabnahme nach erneuter Anmeldung noch offen. Kein PHPMaker-
Eingriff; Familien-/Banklisten, restliche Dashboards und weitere Fachmodule offen.

Release12: Migration000015, Preise/Regeln/Trainingszeiten importiert, Grunddashboard.
Release13 lokal/Pi: erste Mitgliederlisten, zwei Statusdiagramme, zentrale Farben
und Status-Tabs. 86 Tests/799 Assertions bestanden. Keine DB-Migration,
keine Nachrichtenzustellung oder externen Writes.
Weitere Details/Tests/Serverstand werden in PI.md fortgeschrieben.

12.10.2026: Gesamtauftrag fuer alle Fachmodule bestaetigt, API und SaaS explizit
ausgenommen. Weiterarbeit ohne erneute Einzel-Freigabe der Entwicklung; kein
Produktiv-Cutover und keine Freigabe echten externen Nachrichten-/Zahlungsversands.
Fachlisten/Dashboard-Paket siehe CLUBUNIO-REPORTS.md. Der Gesamtauftrag bleibt offen.
Release15 auf Pi bereitgestellt: 93 Tests / 884 Assertions bestanden,
HTTPS und Konfiguration geprueft. Keine DB-Migration. Visuelle Browserabnahme
wegen abgelaufener Sitzung/Browsersteuerungsfehler noch offen.

Release14 lokal/Pi: persoenliche Ansichten in sechs Listen; Migration000016
auf neuer gemeinsamer DB. 90 Tests/857 Assertions bestanden. Browserdialog,
HTTPS und Konfiguration geprueft. Keine Aenderung am laufenden PHPMaker-System.
# 14.10.2026: Sandbox-Web-Testdaten

Lokale Fixture-Registrierung (Migration42), drei synthetische Mitglieder und
Rechnung7640 mit Position/PDF sind angelegt. Keine echten Datensaetze umgeschrieben.
Importierte Bexio-IDs sind im Sandbox-PDF und Statusabgleich gesperrt, um zufaellige
ID-Kollisionen auszuschliessen. Details: CLUBUNIO-BEXIO-SANDBOX.md.
Weiter offen: native Entwuerfe und geschuetzter Live-Webversand, Artikel/Bills/
Anhaenge, Zahlungs-/QR-Faelle und Timeout-Reconciliation. Kein Abschluss des
Bexio-/Finanzpakets. API/SaaS/Betrieb und PHPMaker DEV/PROD unveraendert.

# 14.10.2026: Echter Sandbox-Webversand

Admin-Testbereich mit nativen Testbelegen, echtem Invoice-/Bill-/PDF-Transport,
Journal und gesperrter Wiederholung bei unbekanntem Ausgang. Migration43 additiv.
Rechnung7688/Bexio2 live erfolgreich. Spesen1083 vor Bill-Anlage bei PDF-Upload403
gestoppt: Scope file und neue Benutzerautorisierung noetig. Danach verifizierte
Neuverknuepfung und kontrollierte Freigabe des eindeutig abgelehnten Uploads.
36 Tests/239 Assertions erfolgreich. Details CLUBUNIO-BEXIO-SANDBOX.md.
Spesen-Liveabnahme bleibt offen; kein allgemeiner Echtdatenversand oder Zahlung.
DEV/PROD und API/SaaS/Betrieb unveraendert.

# Sandbox-Nachtest 14.10.2026

Release45: Benutzer-Reconnect mit file-Scope abgeschlossen. Testspesen1083 samt
synthetischem PDF in SVS Api Test angelegt und verified/accepted; Rechnung7688
ebenfalls accepted. Rueckpruefung auf reales amount_calc-Feld korrigiert, CHF
und automatische Berechnung geprueft. Vorhandenen Beleg nur abgeglichen, kein
Duplikat. Gezielte Regression9/42, Pi-Patch/FPM-Reload erledigt. Keine weitere
DB-Migration, keine Zahlung/Mail, PHPMaker DEV/PROD unveraendert. Allgemeiner
Versand/Steuerfaelle/Zahlung bleiben ausserhalb dieser Sandbox-Testfreigabe.

# Allgemeiner Sandbox-Webversand 14.10.2026, Release46

Migration44: mehrere eindeutige Sandbox-Testbelege je Art, Verknuepfung zur
allgemeinen Versandpruefung und persistierte Datei-UUIDs. Admin-Webaktion nutzt
normale Payload-/Freigabe-/Azure-Pruefungen. Statusrueckfluss nur fuer registrierte
accepted-Testbelege, Originalimporte bleiben gesperrt. Rechnung7765/Bexio3 und
Spesen1114/Bill ebb98b7c-ac67-4ce0-bda4-b0e598c8a708 live erfolgreich (jeCHF20).
Rechnungsstatus7 uebernommen, SpesenDRAFT korrekt ohne Bezahlt-Markierung.
PAID wird automatisiert getestet, keine echte Zahlung. Details/Restpunkte und
Ruecksprunggrenzen: CLUBUNIO-GENERAL-SANDBOX.md. PHPMaker DEV/PROD,API,SaaS,Betrieb
unveraendert; keine Produktivfreigabe behaupten.

# ClubUnio: Namenswechsel 14.10.2026

Release50: technische Code-/Datei-/Konfigurationsnamen auf ClubUnio umgestellt.
Kein Schemawechsel und keine neue Datenmigration. Physische DB, Callback,
historische Identitaeten und Betriebsnamen bleiben getrennte Folgeschritte.
Nach Guardwechsel neu anmelden. Pruefgrenzen: CLUBUNIO-REBRAND.md.

Produktname und Verwaltungszugang werden auf ClubUnio umgestellt.
Keine Datenmigration; technische Kompatibilitaetskennungen bleiben erhalten.
Details und Grenzen: [CLUBUNIO-REBRAND.md](CLUBUNIO-REBRAND.md).

## Mandantentrennung und Vereinsdomains (25.10.2026)

Web-/DB-Grenzpruefung,26 zusaetzliche Tenant-FKs (Migration77) auf ClubUnio,
exakte Domainzuordnung ohne Rechtevergabe und vereinsbezogener Login mit Logo/
Farbe vorbereitet. Keine realen Domains, DNS/TLS oder Code-Deployment geaendert.
Mehrvereinsauswahl bleibt zentral; Customdomain ist an einen Verein gebunden.
Parallel entstehende API76 separat abnehmen; keine pauschale Kunden-/SaaS-Freigabe.
Pruefmatrix, Wiederholung und Grenzen: CLUBUNIO-TENANT-BOUNDARIES.md.

## API-Mandantengrenzen (26.10.2026)

Separates Sicherheitsdelta fuer die parallel entwickelte API: Domain-/Tokenverein
vor jedem Controller abgleichen, unbekannte Hosts ablehnen; Migration78 fuer den
zusammengesetzten Profil-FK vorbereitet. API-Basisarbeitsstand bewusst nicht
mitcommitten. Neue Grenztests und vorhandene Fachregressionen gemeinsam pruefen.
Nachlauf26.10.: Migration78 bereits installiert (Batch77), Schemaaudit ohne
ungesicherte Tenant-FK-Paare. Kein Deployment in diesem Nachlauf.
119 API-Tests/26554 Assertions inklusive Swagger-/Admin-UI und aufgebautem
Routecache erfolgreich. Finale API-Integration bleibt separat; Wiederholung
bei weiteren parallelen Aenderungen erforderlich. Abos, Abrechnung
und bestehendes DEV/PROD unveraendert. CLUBUNIO-API-TENANT-BOUNDARIES.md.

## Gemeinsame Web-/API-Freigabe (26.10.2026)

Abgeschlossene API cb8d89a mit gepruefter Web-Mandantentrennung auf ClubUnio
zusammengefuehrt: Release20261026-clubunio-tenant-api, Quellrevision a09a197.
128 Tests/26755 Assertions isoliert erfolgreich; sieben Servergates, echtes
HTTPS-QA und1220 Dateihashes bestaetigt. Noch keine realen Vereinsdomains.
Weitere parallele Provider-API79 ausgeschlossen und separat abzunehmen.
Bestehendes DEV/PROD, App-Neubau, SaaS und Bankzahlungen unveraendert.
Migrations-/Rollbacknachweis: CLUBUNIO-TENANT-API-RELEASE.md.

## Plattformverwaltung (26.10.2026)

Separate zentrale Verwaltung unter /platform: Vereine, Domains, Vereinsdesign,
persoenliche Konten und Vereinszuordnungen, mit globaler separat freigegebener
Rolle statt einer Superadmin-Ausnahme in Fachdaten. Migration80 installiert;
initiales Konto nach ausdruecklicher Bestaetigung freigeschaltet. Normale
Vereinsadmins duerfen Plattformkonten auch nicht per Kennwortreset uebernehmen.
Domains erst nach Besitz-/DNS-/TLS-Pruefvermerken aktiv; keine echte Domain neu
aufgeschaltet. Release20261026-clubunio-platform auf impersonation, acht Gates
und21 Quellhashes geprueft.60 Grenztests plus41 ueberlappende finale Integrations-
tests gruen. Angemeldete Browser-Sichtpruefung nach erneuter Anmeldung offen.
Keine Abos/SaaS-Abrechnung, App-Neubau oder PHPMaker-DEV-/PROD-Aenderung.
Details und Grenzen: CLUBUNIO-PLATFORM-ADMINISTRATION.md.

## Flutter-App-Uebernahme gestartet (26.10.2026)

Weiterentwicklung der vorhandenen SVS-Flutter-App vom Benutzer freigegeben.
Lokale Source-/Testuebernahme mit Hashmanifest, frische native App-Kennungen,
erste lokale Designvorschau und v1-Terminleseadapter. Persoenlicher App-Login,
Eltern-/Trainerkontext und vollstaendige Prozessanbindung noch offen. Keine
Umstellung der SVS-App, kein Deployment/Store-Build oder Schemaeingriff.
Details und Abnahmegrenzen: CLUBUNIO-MOBILE.md.

## Eigenes Flutter-Repository (27.10.2026)

App-Quellen unter C:\ClubUnio\mobile werden auf Benutzerauftrag separat in
https://github.com/davide-peixoto/clubunio_mobile.git versioniert. Backend
ignoriert /mobile/, App-Doku/Audit sind dort eigenstaendig enthalten.
Keine Server-/Schema-/Store-Aenderung. Details: CLUBUNIO-MOBILE.md.

## DEV-Kommunikation aktiviert (02.11.2026)

Release20261102-clubunio-mobile-communication aktiviert; additive Migrationen82/83
nach isoliertem PG18-Backup-Restore und DDL-Rollback erfolgreich angewendet.
Kommunikation/gescannte Uploads aktiv,421 TeamSaisons provisioniert; KI mangels
DEV-Providerkey weiterhin aus. Elf Gates und29 Tests/287 Assertions erfolgreich.
HTTPS context401/session422 statt404, Weblogin200. Echte persoenliche App-Abnahme
und KI-Realaufruf offen. Details/Rueckweg: CLUBUNIO-MOBILE-DEV-DEPLOYMENT.md.


## Mobile: bestehende SVS-Accountmasken (03.11.2026)

Bestehende Login-/Profil-/Passwortmasken und Modul-Drawer mit persoenlichen
ClubUnio-Adaptern verbunden. Neues eigenes Profil, Passwortwechsel mit
Sitzungswiderruf und berechtigungsabhaengiger Modulkatalog. Noch offene
Fachmodule im Menue deaktiviert, keine Behauptung einer Gesamtmigration.
Release20261103-clubunio-mobile-account-shell auf member-access ausgeliefert;
keine Migration, Env/Storage und parallele Aenderungen erhalten. Zwoelf Gates,
sechs Dateihashes,38 Tests/369 Assertions und synthetischer PG-Kernelablauf
mit Rollback erfolgreich. HTTPS profile/modules/password401, Weblogin200.
Details und offene Schritte: CLUBUNIO-MOBILE-ACCOUNT-SHELL.md.


## Alle Appmodule: gemessene API-Performance (04.11.2026)

DEV aktiv:20261104-clubunio-mobile-modules-performance-v1 ausacfda56.
17 committete Dateien,15 bekannte Git/SHA-Baselines,2 neue vorab abwesend;
alle Gates vor atomarem Wechsel/FPMreload bestanden. Env/Composer/Schema/
Providerflags unveraendert. Rollback:20261104-clubunio-mobile-performance-v1.
Gemeinsame Fakten nur in exakt einem authentifizierten GET, kein TTL-/Cross-
Requestcache, keine Wiederverwendung bei Writes/Locks/Reauth. Planung/MyTeams/
Dossier/Training/Anmeldungen/Dokumente/Sponsor/Notifications lesend gebuendelt;
Anlagen/Bus/Profil/Keybox/Challenge geprueft, bestehende Fachablaufe erhalten.

500 App-Tests gruen, Analyse ohne Befund; Shared47/744, ModulePermission13/80,
Planung22 unterschiedliche PG-Faelle, MyTeams3/54+Members6/125 und weitere
Module6/204 plus bestehende Fachregressionen gruen. Ausschliesslich synthetische
Rollbackfixtures; kein Import/Refresh, Provideraufruf oder echte Bankzahlung.

Vorher/nachher mit vorhandenen DEV-Daten und synthetischen Rollen, je2 warme
Kernelaufrufe: Planung20 14.6s→0.78s (608/609→29/30SQL), TL-Modulmenue5.9s→0.73s
(241→26SQL), TL-Spesen19 1.8s→0.63s (73→22SQL), Adminspesen61 0.82s→0.54s.
Datensatzanzahlen erhalten. Keine FPM-/Internet-/iPhone-Renderingzeit enthalten.
Numerischer Server-Timing-Anteil jetzt optional im privaten redigierten SDK-
Diagnosering; keine Headertexte/URLs/IDs/Token exportiert. HTTPSnachlauf200/
401/503 korrekt,17Hashes erneut bestaetigt, PHP-FPM aktiv. iOS-Simulator selbst
hier nicht gemessen. Details:PERFORMANCE-MODULES-RELEASE.md und
PERFORMANCE-API-MEASUREMENTS.md; App:mobile/docs/PERFORMANCE-ALL-MODULES.md.


## 04.11.2026: Mobile Funktionsparität, Rechte und Chat auf DEV

Aktiv: 20261104-clubunio-mobile-functional-v2 (Runtime9cf83de, Produktc7de5b4),
App546844e. 21 committete Runtime-/Gate-/Schema-Dateien mit exakten Git-/SHA-
Baselines und Nachprüfung, PHP-FPM aktiv. Alle DEV-Gates inklusive neuer Chat-
HTTP-Prüfung grün. V1-Staging blieb wegen MailFake-Prüfskriptfehler inaktiv;
1100 war bereits additiv angewendet. V2 prüfte das Schema ausschliesslich lesend
gegen die private verschlüsselte V1-Sicherung; keine erneute Anwendung.
Runtime-Rollback:20261104-clubunio-mobile-modules-performance-v1.

525 Fluttertests grün, Analyse ohne Befund; Kommunikation46/710;
PG Mitglieder/MyTeams12/254, Einstieg3/49, Bus2/57, Keybox6/122, Challenge4/134.
Trainerverzeichnis privat, frische Dossiers mit Ausweis/Rechnungen/Antrag,
verantwortliche Probetrainings, Busleerlisten und Profil-/Keyboxeinstiege
korrigiert. ChatPlus mit Bild/Datei/Termin/Poll, Emoji-Reaktionen und Opt-in-
Übersetzungseinstellungen; Posteingang oben, Chat fest mittig, MyTeams unten.

Genau zwei bestehende Elternvorschläge und SV-Sissach-Challenge nach getrennten
expliziten Benutzerbestätigungen auf DEV gesichert/auditiert freigegeben;
Trainerrolle, andere Konten und App-Modulprofile unverändert. Nachprüfung am
betroffenen Konto: exakt drei persönliche Mitglieder, drei Rechnungs-/Ausweis-
Endpunkte200 und frische Dossierfähigkeiten; Bus/MyTeams200, Challenge sichtbar,
Keybox-Einstieg vorhanden. Temporäre Prüfsitzung vollständig zurückgerollt.
HTTPS200/401/503 korrekt. Keine Provider-/PHPMaker-/PROD-/SaaS-/Storeumstellung.
Übersetzungsanbieter weiterhin aus; Keyboxen nicht eingerichtet, physische
Ausgabe geschlossen. Windowsprüfungen ersetzen keinen nativen iPhone-Lauf.
Details:CLUBUNIO-MOBILE-FUNCTIONAL-PARITY.md.


## 04.11.2026: priorisierte Mobile-Hauptnavigation

App3792e56:Spesen,Mitglieder,zentraler Chat,Termine,Mehr nach SVS-Vorbild.
Fachmodule nur bei frischem persönlichem Modulrecht; Chat bleibt auch bei
fehlenden Modulen exakt mittig. Spesen/Mitglieder im Hauptbereich mit sichtbarer
Leiste, weitere Funktionen und Profil über Mehr; Posteingang oben. Farben aus
AppBrand/Theme, keine feste Referenzfarbe. Bestehende Screens/Adapter und
Konto-/Mandantenwechsel weiterverwendet.535/535 Fluttertests bestanden,
Analyse ohne Befund; echte Modulwechsel/Rechteentzug und alle8 Kombinationen
bei320px sowie grosse Schrift320/390/1024 geprüft. Reine Appänderung,
keine Backend-/Schema-/DEV-Betriebsänderung. DEV weiterhinfunctional-v2.
Details:CLUBUNIO-MOBILE-PRIMARY-NAVIGATION.md; App:docs/PRIMARY-NAVIGATION.md.


## 04.11.2026: Teamgebundene Dossiers und einheitliche App-Navigation

Aktiv auf DEV:20261104-clubunio-mobile-team-access-v2, Runtime59cb059,
Produkt056fc93; Appbe6bec5.7 committete Dateien mit bekannten Git-/rohen SHA-
Baselines; nach Aktivierung alle7Hashes erneut bestätigt, PHP-FPM aktiv.
Rollback:20261104-clubunio-mobile-functional-v2. Schema,Umgebung,Composer,
Betriebs-/Providerflags und PHPMaker unverändert.

Trainer/Assistenztrainer benötigen echte aktive Funktion im konkreten aktuellen
Team; Helfer/Coach/fehlende Funktionen erteilen keine Trainerdossiers oder
Anträge. Eltern sehen im Team nur Spielernamen und Staffkontakte, persönliche
Kinderdossiers separat vollständig. team_id separat validierte Query, Antrag
statt Direktänderung, erneute Rechteprüfung bei Verwaltungsfreigabe. Kein neues
Finanz-/Dokument-/Ausweis-/Prüfrecht aus der Trainerrolle. Mitglieder öffnen
direkt ohne zusätzliche Aufklapp-/Linkstufe. Einheitliches Menü/Profil; obere
Leiste Heute,Profil,Posteingang,Menü,Abmelden, genau eine eigene Abmeldung.

550/550 App-Tests und Analyse grün; Kommunikation47/721, PG-Team-/Member-
Regression16/360 plus Common-Änderungsabläufe3/22; Roster23/23SQL konstant.
Alle bisherigen DEV-Gates plus neue60 HTTP-Prüfungen bestanden und Fixtures
zurückgerollt. V1-Staging blieb wegen eines Testdatenfehlers (insertGetId auf
Composite-Key-Modulkatalog) inaktiv/erhalten; V2 enthält die korrigierte Probe.

Lesender Nachlauf am betroffenen Konto:3 eigene/vertretbare Mitglieder,2 volle
Kinderdossiers, echte Trainerdetails/Optionen;2 Elternteams mit24 namensreinen
Spielern und2 Staffkontakt-GETs, genau eine aktuelle Sitzung. Keine echten
Änderungsanträge angelegt, temporäre Sitzung zurückgerollt. HTTPS200/401,
keine Provideraufrufe/Importe/Bankzahlungen. Native iPhone-Abnahme nicht behauptet;
Mac-App muss den synchronisierten Stand neu bauen.
Details:MOBILE-TEAM-MEMBER-ACCESS.md; App:docs/MEMBERS-PROFILE-RELEASE.md.


## 04.11.2026: Chatentwurf, Kamera und Reaktionspersonen

DEV aktiv: `/var/www/svs-laravel/releases/20261104-clubunio-chat-composer-v1`,
Backendruntime `e894d6b`, App `32ecc4f`. Rückfall: vorheriges
`20261104-clubunio-mobile-team-access-v2`. Nur drei Runtimequellen und ein
neues Gate bereitgestellt; keine Schema-, ENV-, Composer- oder Provideränderung.
Alle bisherigen Gates sowie das neue Gate mit29 HTTP-/Privatheitsprüfungen
ausgeführt; synthetische Daten zurückgerollt. Rohdatei-SHAs vor/nach Aktivierung,
HTTPS200/401 und aktive FPM-Verknüpfung geprüft.

Termin wird vor dem Senden im Entwurf angezeigt und mit dem bearbeitbaren Text
als eine Nachricht gesendet. Kamerabutton mit kontrollierter Bildübernahme und
bestehendem Upload-/Scanablauf. Blasen bis80% verfügbarer Chatbreite, eigene und
fremde Nachrichten verschieden ausgerichtet/eingefärbt. Langes Drücken öffnet
Aktionen/Emoji-Auswahl; vorhandene Reaktion zeigt Namen statt sie umzuschalten.
Namenliste frisch autorisiert und paginiert, nur bei Bedarf, keine neuen
Namensabfragen im laufenden Polling.569/569 Fluttertests, Analyse ohne Befund;
Backend Kommunikation49/768, PG-Probe1/3 plus29 Kernelprüfungen grün.
Keine echten Vereinsnachrichten oder Provideraktionen für die Abnahme.
Mac nach Pull neu bauen; echte iPhone-Kameraaufnahme bleibt separat zu prüfen.
Details: deploy/MOBILE-CHAT-COMPOSER.md, App docs/CHAT-FEATURES.md und CHAT-CAMERA.md.


## 04.11.2026: zentrale Sprachfreigabe der App

Aktiv auf DEV:20261104-clubunio-language-policy-v1; Runtime6ee1afa,
Paket-/Basisprüfung2f35e8c. Rollback:20261104-clubunio-language-autoswitch.
App81b097e synchronisiert. Einzige Freigabequelle bleibt
config/clubunio-languages.php über LanguagePreferences::enabled(), unverändert
DE/EN. Fünf lokale Appkataloge sind Fähigkeiten, keine eigenständige Freigabe.
Context/Profil/Chat-Präferenzen liefern language_policy+wirksame Sprache.
Fehlende/ungültige/leere Policy sperrt Auswahl/Save. Gesperrte Altwerte nur
wirksam aufgelöst, keine GET-Mutation; keine Chat-Zustimmung für Ersatzsprache.
API validiert Freigabe frisch beim Schreiben und vor KI-/Providerarbeit.

617/617 App-Tests grün, Analyse und1917/5-Katalog-/AST-Prüfung sauber.
Backend58/820 plus28 echte PostgreSQL-/Kernelprüfungen; alle DEV-Gates bestanden,
Fixtures zurückgerollt, Rohdatei-SHAs und PHP-FPM/HTTPS200/401 bestätigt.
Sieben gezielte Dateien aus Gitblobs bereitgestellt, parallele Webänderungen
über aktuelle Basiskopie erhalten. Keine neue Sprach-/Providerfreigabe,
Schema-/ENV-/Composeränderung, echten Nachrichten oder Bankzahlungen.
Mac-App vollständig neu bauen; Doku:MOBILE-LANGUAGE-POLICY.md und App docs/I18N.md.


## 04.11.2026: Sofortiger Direktchateinstieg und rollenabhängige Kontaktsuche

Spieler eigene Mannschaften; Eltern ausschließlich Kinderteamstaff; Trainer
kanonische eigene Trainer-/Assistenztrainerteams samt bestätigten Spielereltern,
zusätzlich vereinsweite Teamstaffs und eigener Kinderstaff. TL/Admin/Office alle
aktiven persönlichen Vereinschatkonten. Gerichtet suchen, bestehende berechtigte
Zweierchats beantworten; Rechtewiderruf/Blockierung bleiben frisch.
DEV direct-contacts-v1 aus956af46 aktiv,272 Serverchecks und640 App-Tests grün.
Keine Schema-/Provider-/PHPMaker-Umstellung. MOBILE-DIRECT-CONTACTS.md.


## 04.11.2026: RAMchatcache und echtes Delta im normalen Aktualisierungstakt

App zeigt gelesene Listen/Nachrichten aus begrenztem sitzungsgebundenem RAMstand;
frische persönliche Delta-Metadaten statt wiederholter50er-Nachrichtenprojektion.
Rejoin, Cursorreset und verspätete Mutationen abgesichert; keine Dateipersistenz.
DEV chat-delta-v1 aus7442f67 aktiv, Delta62+alle Bestandsgates bestanden.
App660f0d9 mit653 Tests grün. MOBILE-CHAT-DELTA.md.


## 05.11.2026: Explizite Admin-Genehmigung trotz aktuellem Platzstatus

Aktiv DEV20261105-clubunio-pitch-admin-status-override, Rueckweg dashboard-reservations-v2.
Runtime b416136, lesender Gatefix5a04213; App b9e38dd. Nur ausdruecklicher Admin
mit Update-Recht darf aktuellen Anlagenstatus fuer genau eine Genehmigung
uebergehen; Belegungs-/Sperrzeitkonflikte und Revision bleiben geprueft.
Auditflag, kein Status-/Schema-/Providerwechsel, keine echte Anfrage genehmigt.
53 Backendtests/824 Assertions und64 App-Tests erfolgreich; Code-/i18n-Pruefung
sauber. Vier Dateihashes und Konfigurationsgleichheit geprueft, FPM aktiv,
HTTPSup200/context401. CLUBUNIO-PITCH-ADMIN-STATUS-OVERRIDE.md.


## 05.11.2026: Chatbilder vor Upload und Speicherung komprimiert

DEV aktiv20261105-clubunio-chat-image-compression, Basis pitch-admin-status-override.
Runtime bd6a414, App5157a59. Lange Seite1600px, Ziel350KiB, hart512KiB;
Alpha/Ausrichtung erhalten, Metadaten entfernt, PDFs unverändert.
42 App-Tests und69 Backendtests/1052Assertions grün; PG-Fixtures zurückgerollt,
Analyse und1997/5-i18n-Prüfung sauber. Drei Rohdateihashes/Baseline und vollständige
Konfiguration geprüft; synthetisches Servergate118819->30690Bytes/Alphaerhalt,
FPM aktiv, HTTPSup200/context401. Keine Migration/Provider-/PHPMakeränderung.
Bestehende Bilder nicht verändert. Rückbau nach neuen Uploads benötigt weiterhin
den neuen Dateinamensleser/Replaypfad. CLUBUNIO-CHAT-IMAGE-COMPRESSION.md.


## 05.11.2026: Persönliches iOS-Push auf DEV freigeschaltet

Auf ausdrücklichen Auftrag beide Pushflags true; vorhandene iOS-Core-Registry
und übrige Konfiguration byte-/arraygeprüft erhalten. www-data-Capability true,
unsupported Clients weiter false. Neuer Minutentimer/oneshotwww-data-Worker,
max10 Einträge und kein Parallellauf. Vorher0 Geräte/Bindungen/Outbox, erster
Lauf erfolgreich0 verarbeitet, kein künstlicher Testversand. FPM aktiv,
HTTPSup200/context401. Kein Runtime-/DB-/PHPMakerwechsel, noch keine physische
FCM-/APNs-Zustellungsabnahme. CLUBUNIO-DEV-PUSH-ACTIVATION.md.


## 05.11.2026: Teamplanungsliste trotz Push wieder schnell

DEV aktiv20261105-clubunio-planning-push-list aus938d386, Basis chat-image-compression.
Eager Aufgebotsempfänger-/Pushfingerprints aus Listen/Heute entfernt, Detail-/
Versandprüfung unverändert. Gleiche2Termine25.328s/906SQL→1.322s/46SQL;
Servergate Kandidat1326ms/47SQL und vor Aktivierung1180ms/47SQL,0Snapshots.
Pushflags/Registry und kompletter Konfigurationsstand erhalten, Versandtimer/FPM
aktiv, Health200/context401.52 Backendtests/963Assertions und25 Fluttertests
bestanden. Keine Migration, echten Nachrichten oder Appbuildänderung.
MOBILE-PLANNING-PUSH-LOADING.md.


## 05.11.2026: Geteilte Teamtermine schnell öffnen

DEV aktiv20261105-clubunio-planning-detail-loading, Runtime64d01be.
Optionaler leichter Detailabruf ohne vorgezogene Push-Empfängerprojektion;
frische Rechte/Roster bleiben, bisherige Clients erhalten weiter volle Details.
Flutter öffnet Terminroute sofort, 1Detailabruf, explizite Pushvorbereitung mit
Aufgebotsvergleich/Bestätigung. Vergleich12.973s→1.155s; Releasegate679ms/26SQL,
22Personen/0Snapshots. Pushflags/Registry unverändert, Timer/FPMaktiv, Health200.
52Backendtests/990Assertions und45Flutterregressionen grün, extra UI-Fall ergänzt.
Keine Migration. MOBILE-PLANNING-DETAIL-LOADING.md; neuer Flutterstand nötig.


## 05.11.2026: Interaktive Erste Schritte und Support-Mail

Rollen-/modulabhängige aufklappbare Checkliste, direkte Aktionen und ausdrücklich
markierter Fortschritt. Lokale Speicherung jeOrigin/Benutzer/Mandant, begrenztes
Warten auf Gerätespeicher, Fehler sichtbar, keine automatischen Fachdatenänderungen.
Supportformular bereitet Mail an info@clubunio.ch mit Benutzer-/Vereins-/Geräteinfos
und begrenztem bereinigtem Diagnoseanhang vor; Benutzer sendet im Mailprogramm.
Fehlende native Anhangsunterstützung bietet Share-Fallback. Allgemeinen
Aktualisieren-Menüeintrag entfernt; gezieltes Refresh bleibt erhalten.

53 gezielte Fluttertests grün (20Guide/33Support-Navigation-Layout), Codeanalyse
sauber,2020Texte in5lokalenSprachkatalogen/i18n-Prüfung erfolgreich. Neue native
Mail-/Geräteplugins: vollständiger Appneubau erforderlich, physischer Mailversand
offen. Kein Backend-/DB-Vertrag geändert, kein DEV-Release notwendig.
CLUBUNIO-MOBILE-GUIDANCE-SUPPORT.md; Appdoku docs/GETTING-STARTED-SUPPORT.md.


## 05.11.2026: Posteingang akzeptiert Platzbelegungsziele

Appfehler «Unbekanntes Benachrichtigungsziel» für bestehende pitch_planning-
Mitteilungen reproduziert/behoben. Posteingang und Push verwenden dieselbe
strikte Zielzuordnung; Mandanten-/Objektprüfungen bleiben.30Flutterfälle grün,
Analyse sauber. Kein Backend-/DB-/DEV-Wechsel; aktueller Appbuild erforderlich.
CLUBUNIO-PITCH-NOTIFICATIONS.md; App docs/PERSONAL-NOTIFICATIONS.md.


## 06.11.2026: Chatversand ohne Push-Timeout

DEV aktiv20261106-clubunio-chat-send-push-candidates, Runtimefae451d,
Basisassistant-v1 unverändert erhalten. Sendeversuch499 bei bereits gespeicherter
Nachricht: Pushfanout prüfte36Konten/2024SQL/55.199s auch ohne Gerät. Jetzt aktive
Bindingkandidaten zuerst, danach frische Objekt-/Mute-/Leave-/Revoke-Rechte.
Lesendes Gate31ms/1SQL; Teiloperation, keine neueNachricht/Pushqueue für Abnahme.
55Backendtests/1019Assertions und27Fluttertests grün,2806DE/EN-Schlüssel geprüft.
KompletteConfig/Assistant-/Pushflags/Registry/ENV/Composer erhalten, FPM/Timeraktiv,
Health200/context401. Keine Migration/Appcodeänderung/neuerBuild erforderlich.
MOBILE-CHAT-SEND-PERFORMANCE.md.


## 06.11.2026: Chat mit dauerhafter Pushqueue und Timeout-Abgleich

DEV aktiv20261106-clubunio-chat-async-locks, Runtimefd2e181; vorherasync-send
31e25fd mit genauadditiverMigration200. Nachricht+Pushintentatomar, Workerfanout
undProviderhintergründig. OwnclientUUIDGET striktlesend, keineWiederbeitritte.
SharedSend-/Providerlocks kompatibel, UUIDadvisory+Chatsperre gegenDoppelversand,
Widerrufeweiterexklusiv. PG2-Verbindungscheck22msShared, Exclusiveblockiert,
UUIDserialisiert; keineFachnachricht/Push erzeugt.77Backendtests/1416Assertions
und830Appfällegrün, Analyse/I18n2029/5App und2806DE/ENBackend sauber.
KompletteConfig/Registry/Flags/ENV/Composererhalten, FPM/Timeraktiv, Health200.
AppzeigtsofortPending, sichereverschlüsselteWiederaufnahme/Timeoutlookup,
keinAutoReplaybei404, alterBody/UUIDbeiRetry. NeuerAppstandfürUIerforderlich.
MOBILE-CHAT-ASYNC-SEND.md / App CHAT-RELIABLE-SEND.md.

## 06.11.2026: Chat ohne blockierten Composer und mit Wischantworten

DEV aktiv: 20261106-clubunio-chat-interaction, Runtime d887662, Basis async-locks.
Genau die additive Replymigration000300 atomar mit Ledger angewendet; nullable
Referenz, Tenant-FK/Ordnungscheck/Index, frische Chat-/Joinfloorprüfung und gebündelte
Livezitate. Edit/Delete aktualisiert Antwortzitate auch im Delta. 80 Backendtests
mit1453Assertions grün. Beide lesenden DEV-Gates erfolgreich: 81SQL,2224 beziehungsweise
2201ms CLI-Lookup; keine Sendezeitmessung. Vollständige Konfiguration einschließlich
Registry, Push-/Assistantflags, ENV und Composer erhalten. FPM und Pushtimer aktiv,
Worker erfolgreich, Health200/context401. Keine Testnachricht erzeugt.
App: getrennte Sendeversuche, sofort freies Feld, optimistische Reaktionen mit Status,
Antwort per Wischgeste. Abschließende Appprüfungen in MOBILE-CHAT-INTERACTION.md.

App-Gesamtsuite mit 855 Fällen und anschließend 46 gezielte Regressionen nach der
letzten Sitzungsablaufkorrektur grün. Neun Dateien ohne Analysebefund; 2042 Texte
in fünf Appkatalogen und 2806 Backendschlüssel DE/EN geprüft. Aktueller Appstand nötig.

## 06.11.2026: Persönliche Chat-Lesemarkierungen

DEV aktiv: 20261106-clubunio-chat-readers-i18n, Runtime67ee58e, Basisreaders/be81c6c.
Autorengebundener rein lesender GET mit frischen Leserrechten und Joinfloor;
minimale Namenliste, begrenztes Paging und bestehende Cursor statt Lesezeit.
App-Langdruckaktion nur für eigene gespeicherte Nachrichten, Abruf auf Nachfrage.
84 Backendtests/2382Assertions, abschließend vier Leserfälle/929Assertions und
40 Appregressionen grün. Analyse sauber, 2046Texte/5Appkataloge und2806DE/EN geprüft.
Beide Rollouts ohne Migration, komplette Config/Registry/Flags/ENV/Composer erhalten.
Lesende Gates erfolgreich, final149SQL/3741 beziehungsweise3624msCLI, keine
Testnachricht/Push erzeugt. FPM/Timer aktiv, Worker erfolgreich, Health200/context401.
CHAT-READ-RECEIPTS.md; aktueller Appstand erforderlich.

## 06.11.2026: Posteingang schneller als gelesen markieren

DEV aktiv: 20261106-clubunio-notifications-read-all, Runtime05ad543, Basisreaders-i18n.
Historische Nachprüfung entfernt, Ziele einmal je gesperrter Rechteprojektion
geprüft und Marker gebündelt. Frame endet vor Writes; übrige POSTs ohne Rechtecache.
Stichtag, Sourcebindung und frische Session-/Mandantenrechte bleiben erhalten.
Baseline: bereits24 von26 Prüfungen40.160s/1489SQL. Voller korrigierter Controller:
26 Marker und20 beobachtete ACKs,130SQL/3572ms beziehungsweise3558ms in beiden Gates.
Sämtliche Testmarker und synthetische Sitzung nachweislich zurückgerollt.
93 Backendtests/2521Assertions, drei PG-Fälle/44Assertions und33 Appfälle grün.
Analyse und2052/5App- sowie2806DE/EN-Katalogprüfung sauber. Keine Migration,
vollständige Config/Registry/Flags/ENV/Composer erhalten. FPM/Timer aktiv,
Worker erfolgreich, Health200/context401. Doku MOBILE-NOTIFICATIONS-READ-ALL.md.
App übernimmt ACK ohne Folgeabrufe; Netzwerkfehler erhalten die Liste. Neuer Appstand nötig.

## 06.11.2026: Performance-Abgleich häufiger Appabläufe

DEV aktiv20261106-clubunio-mobile-hotpaths aus85378af, Basisnotifications-read-all.
Planningrechte der Inbox gebündelt, akzeptierte Direktchatnamen gemeinsam geladen;
Chat-GETs mit Provider-Sharedlock kompatibel und Rechte nach Sperrerwerb frisch.
Echte Zweiverbindungsprüfung: Liste/Detail laden, exklusive Rollenwrites blockiert.
Gleiche Inbox26/Page20 von3926ms/138SQL auf766ms/26SQL, Read-all26 von3558ms/130SQL
auf1185ms/40SQL. Chatliste7/Direct0 von749ms/23SQL auf759ms/26SQL; zusätzliche
frische Prüfung bewusst, kein erfundener warmer Geschwindigkeitsgewinn.
Alle Gate-Sitzungen/Marker-/Metadatenwrites zurückgerollt, keine Provideraktionen.
97 Backendtests/2555Assertions, fünf PG-Fälle/103Assertions und gesamte894Appfälle
grün. Zwölf Dartdateien analysefrei,2052/5App- und2806DE/EN-Katalogprüfung sauber.
Keine Migration, komplette Config/Registry/Flags/ENV/Composer erhalten; Diensteaktiv,
Worker erfolgreich, Health200/context401. PERFORMANCE-HOTPATH-AUDIT.md und
App PERFORMANCE-UX-AUDIT.md. Neuer Appstand erforderlich, native Messgrenzen dokumentiert.


## 06.11.2026: Chatpush mit Vorschau und kurzem Versandintervall

DEV aktiv: 20261106-clubunio-push-preview, Basis mobile-hotpaths. Bisher zwei
Chatpushs mit 35,5s Mittel/48s Maximum bis Providerannahme, keine Gerätezeit.
Timerwartezeit von 60s auf 2s nach Abschluss, Genauigkeit 1s; Journal bestätigt
nun etwa 3s für leere Zyklen. Bis 100 Outboxeinträge, Versand unmittelbar je
Fanout. Kurzvorschau Absender80/Text180 erst nach frischen Quell-/Empfängerrechten
und Joinfloor; Routing bleibt IDs, andere Pusharten generisch. DE/EN-Systemtexte,
Freitext unverändert. Firebase/APNs erhalten den Kurztext; OS-Vorschau wirkt.
87 lokale Regressionen/2367 Assertions plus 18 PG-Pushfälle/219 Assertions grün;
Sprachprüfung2806 DE/EN plus PHP-Gruppen. PG-Fixtures zurückgerollt, Provider gefälscht.
Keine Migration/Appänderung, gesamte Config/Registry/Flags/ENV/Composer erhalten.
FPM/Timer aktiv, Worker success/Exit0, Health200/context401. Physische Ankunft noch
nicht neu gemessen. MOBILE-PUSH-PREVIEW-LATENCY.md; Manifest
1f56877364ae8196a1efbeff4aead1947145ffb71639e364a6be7e91d9d8b7dd.


## 07.11.2026: Verbleibende iPhone-Pushwartezeit reduziert

DEV aktiv: 20261107-clubunio-push-worker, Basis push-preview. Benutzer misst
10–12s bis iPhone; letzte zwei Pushs zuvor bereits 8/9s bis Firebase-Annahme.
Dauerhafter einzelner Worker mit 250ms Ruhepause, maximal 300s je Prozesslauf,
systemd-Neustart; Timer deaktiviert und als Rollbackunit erhalten. Neue Request-
kontexte je Zyklus, keine übernommenen Saison-/Rechtefakten. Fachsammlung weiter
alle zwei Sekunden nach Abschluss; Chat zuerst. Quell-/Empfängerprüfung jeweils
lokaler frischer Leserahmen, keine allgemeine Rechtecachefreigabe. Ziel65SQL/1702ms
auf47SQL/1255ms, Quelle37SQL/901ms auf12SQL/329ms im inaktiven Lesegate.
98 lokale Fälle/2481 Assertions plus18 PG-Pushfälle/219 Assertions grün;
Sprachprüfung2806 DE/EN plus PHP-Gruppen erfolgreich. Keine Migration/Appänderung.
Komplette Config/Registry/Flags/ENV/Composer erhalten. FPM und Worker aktiv,
Worker enabled/running ohne Restartschleife, Timer disabled/inactive,
Health200/context401. Keine Testnachricht/Providerzustellung erzeugt. Neue
physische iPhone-Ankunft noch nicht gemessen. MOBILE-PUSH-RESIDENT-WORKER.md.
Manifest cbbe1480e8b7217efaf5bbb622b44490720c4ee3ca7a8488cca1df83d3fb471d.


## 07.11.2026: Chatpush-Empfängerprüfung an echte Sitzung gebunden

DEV aktiv: 20261107-clubunio-push-bound, Basis push-worker. Letzte zwei neuen
Pushs vor diesem Release jeweils5s bis Firebase, nicht bis zum iPhone gemessen.
Privater CLI-Chatadapter liest die reale aktive Empfängersitzung frisch und
verwendet den bestehenden Leserahmen nur während eines Zielrechtechecks;
endet vor Writes/Quellprüfung/Provider, nächste Auslieferung wieder frisch.
HTTP-Aufrufe und Nicht-Chatziele unverändert. Ziel47SQL/1084ms auf11SQL/268ms
im Lesegate; Aktivierung11SQL/295ms. Keine TTL-/Prozess-Rechtecacheablage.
104 lokale Fälle/2593 Assertions plus18 PG-Fälle/219 Assertions grün;
Sprachprüfung2806 DE/EN plus PHP-Gruppen erfolgreich. Keine Migration/Appänderung.
Komplette Config/Registry/Flags/ENV/Composer erhalten. FPM und Worker aktiv,
keine Restartschleife, Health200/context401. Neue physische Pushzeit noch offen;
APNs-Best-Effort ausdrücklich dokumentiert. MOBILE-PUSH-BOUND-PROOF.md.
Manifest217585196c29b306be750ac1bb36d8393e1b1368fc6b56c9ca639e6418229a19.


## 09.11.2026: Akzeptierte Probetrainings aus My Teams ausblenden

Die Teamdetails und die separate teambezogene Liste blenden Anmeldungen mit
`workflow_key=accepted` aus. Die Filterung erfolgt mandantenbezogen in der
Abfrage und unabhängig von der Anzeigesprache. Im Modul Anmeldungen bleiben
Liste und Detail verfügbar. Die Mannschaftsliste zeigt übernommene Mitglieder.

DEV-Release `20261109-clubunio-my-teams-trial`, Basis `20261107-clubunio-tenant-storage`.
Zwei PostgreSQL-Tests mit 57 Assertions bestanden. DE/EN-Sprachprüfung grün.
Health200/context401 und FPM/Pushdienst aktiv. Keine Migration und kein App-Build erforderlich.


## 10.11.2026 – Mobile-Umgebungen und Status der Mitgliedsanmeldung

Die App bietet Dev und Stage im Startscreen an. Prod wird per bestätigter
Build-Origin ergänzt. Sitzung und lokaler Speicher sind je Origin getrennt.
Mitgliedsanträge können über die bestehende E-Mail-Bestätigung ein neues
Konto erhalten. Der eigene Status ist bereits vor der Vereinsfreigabe sichtbar.
Die additive Migration ergänzt die Nachweisverknüpfung. Stage-Betrieb getrennt
im Branch `stage`. Siehe [Umgebungswahl und Mitgliedsanmeldung](CLUBUNIO-MOBILE-MEMBERSHIP-TRACKING.md).


## 11.11.2026 – Gültiger Trainingsplan in My Teams

Teamdetails und Trainingsliste verwenden die zentral eingestellte aktive
Trainingsperiode. Sommer- und Winterzeiten werden anhand der Perioden-ID
gefiltert. Fehlt eine gültige aktive Periode, bleibt die Liste leer. Die
Platzverfügbarkeit wird weiterhin berücksichtigt. Drei PostgreSQL-Tests mit
70 Assertions und die DE/EN-Sprachprüfung sind grün.


## 19.11.2026 – Vereinsbuild und Stage-Anmeldung

My SV Sissach Test hat eigene iOS-/Android-Firebase-Registrierungen und einen
vorbereiteten signierten Mac-Buildpfad für 2.0.0 (1). Native Geräteabnahme
übernimmt der Benutzer. APNs bleibt auf seinen Wunsch offen. Die gemeldete
Stage-Anmeldung scheitert nach der Sitzungsausgabe. Ein redigierter
Diagnosecode grenzt den betroffenen Appschritt ein. Details und Abnahmestand
stehen im [SV-Sissach-Testbuild](CLUBUNIO-SVS-TEST-BUILD.md).


## 19.11.2026 – Direkte Slotauswahl für Platzanfragen

Die Tageskalender in App und Web übernehmen bei Klick auf einen Slot Datum,
Beginn und Spielfeld ins Anfrageformular. Der aktuelle Anlagenstatus wird
als Hinweis zur anschliessenden Freigabe erklärt. Auf DEV und Stage verfügbar.
Prüfung und Stand in [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


## 19.11.2026 – Bereichsauswahl im Tageskalender

Mehrere Zeitfelder lassen sich in App und Web als Zeitraum auswählen. Das
Anfrageformular übernimmt Beginn und Dauer. Vorschau, Abbruch und einfache
Klicks sind geprüft. Auf DEV und Stage ausgerollt. Stand und Abnahme in
[Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


## 19.11.2026 – Automatisches Scrollen im Tageskalender

Die Bereichsauswahl in App und Web scrollt am oberen und unteren Rand
weiter und übernimmt die erweiterte Dauer. Stationäres Randhalten und
Abbruch sind geprüft. Auf DEV und Stage ausgerollt. Abnahme und
Bedienung in [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


## Keycloak-E-Mail-Theme auf DEV und Stage (19.11.2026)

Gemeinsames E-Mail-Theme und Provider mit SV-Sissach-Zuordnung für DEV und
Stage aktiviert. Acht isolierte vollständige Passwortabläufe bestanden.
Beide Umgebungen nach Dienstneustart über HTTPS geprüft. Rückweg und
Nachweise stehen in deploy/CLUBUNIO-KEYCLOAK.md. Kein Laravel-Schemamigrationsschritt.


## Laravel-E-Mail-Themes auf DEV und Stage (19.11.2026)

ClubUnio- und Custom-Domain-Vereinsdesign für App-Kontomails und Kampagnen
aktiviert. DE/EN, HTML/Klartext, Identity-Proofs und die jeweils aktiven
Kampagnenabläufe geprüft. Kein Schemawechsel und kein externer Testversand.
Release, Abnahme und Rückweg stehen in CLUBUNIO-EMAIL-THEME.md.


## 19.11.2026 – Bestehende Belegungen mit Randscrollen verschieben

App und Web scrollen nun auch beim Ziehen vorhandener Belegungskarten.
Korrekte Zielzeit, Dauer, Teilfläche, Platzwechsel und Abbruch sind geprüft.
Auf DEV und Stage ausgerollt. Details und Abnahme in
[Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


### 19.11.2026: Kalender – horizontaler Randlauf erledigt

Bestehende Belegungen lassen sich in App und Web durch Randscrollen auf weitere Spielfelder ziehen, auch diagonal. Frisches Ziel beim Ablegen, Dauerübernahme und Abbruch geprüft. DEV/Stage ausgerollt; iPhone-Abnahme auf Benutzer-Mac offen. Siehe [Kalenderslots](CLUBUNIO-PITCH-SLOTS.md).


### 22.11.2026: Appweites Designsystem und Figma

Freigegebenen Home-/Chat-Entwurf in das gemeinsame Flutter-Theme übernommen: Karten, Eingaben, Aktionen, Dialoge, Tabs und Navigation gelten für alle bestehenden Module. Home und Chat separat überarbeitet; SVS-Abläufe, persönliche Rechte und Markenbuilds bleiben erhalten. Bearbeitbare Figma-Datei: https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto. Fünf Prüfrahmen und gemeinsame Komponenten/Variablen; keine vollständige Einzelzeichnung jeder Fachmaske behauptet. 945 App-Tests grün, 26 gezielte Nachprüfungen und Dartanalyse/i18n grün. Modulmatrix und offene native Sichtabnahme im Mobile-Repo unter docs/APP-REDESIGN.md. Reine Appänderung, kein Backendrelease. Mobile-Commit: `e001eb8` (main synchronisiert).


22.11.2026: App-Design wird je Fachmodul weitergezogen. Erstes Paket Spesen
(Übersicht, Detail, Erfassung, Positionen, Bankkonten, Anhänge) implementiert.
44 gezielte Fluttertests und Analyse/i18n grün; Figma um fünf bearbeitbare
Spesenreferenzen ergänzt. Native iPhone-Abnahme offen. Nächster Modulumbau:
Mitglieder. Details im Mobile-Repository docs/EXPENSES-REDESIGN.md und
docs/APP-REDESIGN.md. Keine Backendänderung oder Deployment notwendig.


## 22.11.2026: Alle weiteren Appmodule im neuen Design

Vier parallele Gruppen haben die konkreten Mobilemasken für Mitglieder/Teams,
Anmeldungen/Dokumente, Planung/Platz/Bus/Training, Profil/Login/Support sowie
Chat/Challenge/Sponsorenlauf überarbeitet. 45 bestehende Präsentationsdateien
und drei lokale Kompositionsbausteine; SVS-Abläufe, persönliche Rechte,
Custom-Build-/Mandanten-/Sprachfreigaben und APIbudgets bleiben erhalten.
Mobile `main` synchronisiert: `769bf3d`. Vollsuite 965 Tests grün, nach letzten
Reviewkorrekturen 40 gezielte Tests grün; Analyse und i18n (2124 Texte) grün.
13 zusätzliche bearbeitbare Figma-Referenzen, 19 echte Flutter-Prüfbilder.
Aktuelle Matrix/Prüfgrenzen im Mobile-Repo docs/APP-MODULE-REDESIGN.md. Native
iPhone-/Providerabnahme bleibt offen. Reines Appdelta, kein Backenddeployment.


## 22.11.2026 - Mobile: Ausweiskarte und Kalender abgeschlossen

Mobile main `53f17c3` (synchronisiert): tatsächliche Mitgliederausweiskarte
mit lokalem Markenlogo und abgesichertem PNG-Export neu gestaltet;
Platzstatuskarten nutzen volle Breite. Echte Monatsraster für Teamplanung
(kompakte Agenda bleibt Standard) und Bus, neues Platz-Tagesraster inklusive
Auswahl/Verschieben. Zivile Datumsberechnung gegen DST-Lücken/Duplikate geprüft.
Profil im bestehenden neuen Design zusätzlich geprüft. Lokale Monats-/Tageswahl
verursacht keine zusätzlichen API-Abfragen; Rollen-/Mandantenschutz bleibt.
1011/1011 Flutter-Tests bestanden, Analyse ohne Befund, 2129 vollständige lokale
Meldungen; zentrale Backend-Sprachfreigabe unverändert. Figma nun 28 Prüfansichten.
Details und visuelle Nachweise: mobile/docs/REDESIGN-CARD-CALENDARS.md.
Native iPhone-/Android-Abnahme auf Benutzergerät bleibt offen. Kein Backenddelta
und kein Backenddeployment für diese Darstellungsänderung erforderlich.


## 22.11.2026 - Mobile: iPhone-Rueckmeldungen korrigiert

Profil-/Login-/Sprachkarten und Mitgliederdossier vereinheitlicht; Teamplanung
mit korrigierten Tab-Symbolen, Markenfarben und Teilnehmerdarstellung.
Mobile-Quellcommit `9c4ffb4` baut auf dem erhaltenen iOS-Buildcommit `e842ff9` auf.
Pruefung und native Grenzen im Mobile-Repo docs/PROFILE-MEMBERS-PLANNING-FIXES.md.

Serverursachen behoben: Stage-Ausweisfreigabe war deaktiviert, jetzt aktiviert;
DEV bereits aktiv. Bestehende Mitgliederdokument-PDFs verwenden reine Vorschau
statt strenger Quittungsnormalisierung. Upload-/Scan-/Signaturregeln erhalten.
Zwei-Dateien-Delta auf DEV/Stage nach Baselineabgleich, kein Schemawechsel,
keine neuen Testdateien oder Konten und kein PROD-Eingriff. Acht Stage-Dateien
inklusive zweier bisheriger422-Faelle jetzt200 mit passendem Hash; Ausweis auch
fuer Elternprofil bestaetigt. Sechs PDFtests/31 Assertions und DE/EN-Pruefung gruen.
Bereitstellung/Rueckweg: CLUBUNIO-MOBILE-DOCUMENT-PREVIEW.md.


## 22.11.2026 - Vereinsausweis, Live-QR und Apple Wallet

Mobile main `48f498f`: Ausweis immer mit autoritativem Vereinslogo/-farbe,
unabhaengig vom App-Theme; echter QR in Ansicht/PNG und nativer PassKit-Dialog.
1046 App-Tests bestanden, separate Bildaufnahme bestanden, Analyse/i18n2138 gruen.
Backend: explizite Ausweisfreigabe je Mitgliederstatus, private Tokenausgabe mit
Widerruf/Neuausgabe, oeffentliche statusfrische QR-Pruefung in DE/EN ohne Login.
Kein Geburtsdatum/Kontakt/AHV im oeffentlichen Nachweis. Apple-Wallet-Ausgabe,
signierter Pass, Updateprotokoll und begrenzter Zertifikats-Push vorbereitet.
21 Backendtests/154 Assertions plus echte PG-Rueckrollpruefung auf DEV/Stage
erfolgreich. Zwei additive Migrationen und gezieltes Dateidelta auf DEV/Stage
bereitgestellt; QR-Pruefung aktiviert, Apple Wallet ohne Pass-Type-Zertifikat
bewusst deaktiviert, keine echten Apple-Pushes. Konkreter Stage-Refresh-Ausweis
mit rotem Logo/gueltigem Status und seinem oeffentlichen HTTPS-Ziel geprueft.
Keine Kontorechte geaendert, kein Datenimport, kein PROD-/Store-Eingriff.
Betrieb, Sicherungen und Rueckweg: CLUBUNIO-MEMBER-CARD-VERIFICATION.md.
Ausstehende Zertifikatseinrichtung mit Anleitung: CLUBUNIO-APPLE-WALLET.md.
Native iPhone-/Swift-/Wallet-Updateabnahme nach Einrichtung auf Benutzer-Mac.


## Event-QR-Check-in (22.11.2026)

Event-Zeitfenster, druckbarer QR-Aushang und ausdrückliche eigene
Anwesenheitsbestätigung in der App auf DEV/Stage bereitgestellt. RSVP bleibt
getrennt; Wiederholungen/Timeout-Abgleich ohne doppelte Anwesenheit. Additive
Migration `2026_11_22_000120_event_checkin` nach privater Sicherung gezielt auf
beiden Instanzen angewandt; synthetische PostgreSQL-Abnahme zurückgerollt.
Backend 28 Tests/162 Assertions, Mobile 1061 Tests erfolgreich, Analyse sauber.
Mobile-Commit `a0596e9` auf main synchronisiert. Öffentliche Association-Dateien
auf allen vier Hosts geprüft. Neuer nativer Build und Geräteabnahme erforderlich;
Android-Signierfingerabdruck laut Benutzer noch nicht vorhanden.
[Bedienung, Deployment, Rückweg und native Einrichtung](CLUBUNIO-EVENT-CHECKIN-RELEASE.md).


## Apple Wallet aktiviert (22.11.2026)

Echte Apple-Zertifikate auf DEV/Stage und nach zusätzlicher ausdrücklicher
Benutzerfreigabe auch PROD eingerichtet. PROD-Ausweis-/Walletdelta gezielt
samt Migrationen000100/000110 und Sicherung ergänzt, kein Datenimport.
Signaturen, PostgreSQL-Fachabläufe und HTTPS auf allen Instanzen geprüft;
Testdaten zurückgerollt. Minutenupdates eingerichtet und Lauf nachgewiesen.
Zertifikatsablauf22.12.2027. Physische iPhone-Abnahme und echte APNs-Zustellung
noch offen; Google Wallet folgt separat.
[Betrieb und Rückweg](CLUBUNIO-APPLE-WALLET.md).


## Google-Wallet-/PROD-Push-Konten (22.11.2026)

Bestehendes Cloud-Projekt clubunio-e8d01 und Aussteller3388000000023233410.
Wallet DEV als vorhanden bestätigt, Wallet Stage/PROD und eigenes PROD-Push-Konto
in Chrome erstellt. Wallet- und FCM-API bereits aktiviert. Keine Schlüssel
erzeugt und kein Serverbetrieb aktiviert. FCM-Rollenspeicherung wartet auf
explizite Bestätigung, Wallet-Developerzuordnung und Integration noch offen.
[Einrichtung und nächste Schritte](CLUBUNIO-GOOGLE-WALLET.md).


## Google-Wallet-Zugänge und PROD-Push eingerichtet (22.11.2026)

FCM-Rolle nach Benutzerbestätigung erteilt, drei Walletkonten als Developer
im Aussteller3388000000023233410 bestätigt. Vier getrennte Schlüssel privat
erzeugt/abgelegt; Wallet-OAuth und Lesezugriff auf DEV/Stage/PRODHTTP200,
FCM-PROD-Prüfung nur validate_onlyHTTP200, keine Zustellung. Core-PROD-Push
für iOS/Android sowie erforderlicher authentifizierter Mobile-Zugang aktiviert;
residenter runcloud-Worker eingerichtet und geprüft. Vorher0 Geräte/0 Outbox.
Bestehende produktive Plattformpräfixe erhalten, gezielt im Source nachgeführt
und gegen interne Präfixe als Clientkennung abgesichert.14Tests/35Assertions.
Google-Wallet-Fachintegration/Publishing und echte Gerätezustellung noch offen.
[Betrieb, private Ablage und Rückwege](CLUBUNIO-GOOGLE-WALLET.md).


22.11.2026: Google Wallet Backend/Flutter implementiert und auf DEV/Stage/PROD
aktiviert: Vereinsbranding, stabile umgebungsgetrennte Objekte, verschluesselte
Projektion, idempotenter API-Abgleich, Hintergrund-Statusupdates und bestehende
QR-Livepruefung. 33 Backendtests/200 Assertions, 20 Mobiletests (1 Capture-Skip),
echte PG-Rollback- und synthetische Google-Providerpruefungen alle drei Umgebungen
erfolgreich. Publishing access in Google-Konsole weiterhin1/2; Freigabe und
Android-Geraeteabnahme offen. Details: deploy/CLUBUNIO-GOOGLE-WALLET.md.


22.11.2026: Google-Wallet-Publishingantrag nach Benutzerbestaetigung ueber offiziellen Google-Support eingereicht (Request-Button ohne Wirkung). Submitted bestaetigt, Rueckmeldung laut Dialog bis36 Stunden per E-Mail; Publishingfreigabe noch ausstehend. Details: deploy/CLUBUNIO-GOOGLE-WALLET.md.


22.11.2026: iOS-Signierung geprueft: Core Associated Domains/Push/Wallet vorhanden; fehlende SVS-Test-App-ID mit diesen Capabilities registriert. Benutzer waehlt aktuelle Geraete-/Entwicklungsprofile durch automatische Xcode-Signierung am Mac. Strikter Nachweis der signierten Domains im Markenwerkzeug; Anleitung und offener Geraetest siehe deploy/CLUBUNIO-APPLE-WALLET.md und mobile/docs/IOS-DEVICE-SIGNING.md. Parallel bestaetigter IPA-Export des alten Core-Build15 ersetzt keinen aktuellen PROD-Neubau.


22.11.2026: Stage-Walletfehler auf FPM-open_basedir eingegrenzt; CLI hatte private Dateien lesen koennen, Webprozess nicht. Nur umgebungseigene Apple-/Google-Wallet-Ordner in Stage-/PROD-Pools ergaenzt, Konfiguration geprueft/graceful reloaded. FPM-Freigaben true und synthetischer PKPass in beiden Pools erfolgreich; Doku: deploy/CLUBUNIO-WALLET-RUNTIME.md.


23.11.2026: Elternzugriff fuer unter18 nach verifiziertem Login und offizieller Elternadresse automatisiert; ab18 explizite Spieler-/Office-Freigabe. Profilverwaltung in Mobile, zentrale Berechtigungspruefung und Audit, Rollout DEV/Stage/PROD. iPhone-Abnahme neuer Profilseite bleibt offen. Details: CLUBUNIO-PARENT-ACCESS.md.


23.11.2026: HTTP403 beim Eltern-/Trainerlogin auf Vereinsdomains korrigiert: OIDC-Callback prueft konkreten MemberAccess statt Backoffice-Modulzugang. Stage/DEV/PROD gezielt aktualisiert,7 Login-Regressionspruefungen/36 Assertions gruen. Keine Rechteaufwertung; Benutzer kann ohne App-Neubau erneut anmelden. Details: CLUBUNIO-PARENT-ACCESS.md.


23.11.2026: Nach expliziter Freigabe PROD-Gmailkonto105/Mandant12 gezielt aktiviert, bestehende Trainerrolle erhalten, verifizierte vorhandene Keycloak-Identitaet verknuepft und nur dieses Subject zur bestehenden PROD-Allowlist hinzugefuegt. Globale Einladungen bleiben aus. Dry-run/Rollback und frische Zugangspruefung erfolgreich,10Loginregressionen/54Assertions; iPhone-Neuanmeldung offen. Details: CLUBUNIO-PARENT-ACCESS.md.


23.11.2026: Anonymer App-Einstieg Neue Mitgliedschaft nur noch in fest mandantengebundenen Custom Builds und bei ausdruecklicher Backendfreigabe sichtbar. Core blendet ihn aus; Anmeldung weiterer Kinder im angemeldeten Vereinskontext bleibt erhalten. Zwei Widgettests und gezielte Analyse erfolgreich; Mobile-Commit f9c278e synchronisiert, iPhone-Neubau erforderlich.


23.11.2026: Igloohome App/Backend inklNotfallfunktion nachSVS-Ablaufen umgesetzt und DEV/Stage/PROD bereitgestellt.50PGChecks jeUmgebung,21AppTests; Auth/Rechte/Scopes/Idempotenz geprueft. Mehrbenutzerkonflikt und statischer Widerruf nachKontosperre behoben; bestaetigte physischeCodeaenderung inVerwaltung. EchteOAuthzugangsdaten, GeraeteIDs,3Boxzuordnungen/Notfallcodes und Hardwareabnahme offen. Details: CLUBUNIO-IGLOOHOME-APP.md.


23.11.2026: Chatuebersetzung vonUI-Sprachfreigabe getrennt:24Ziele fuerOpenAI mitlokalisiertenNamen undRTL-Ausgabe. App-OberflaecheweiterDE/EN, ausdruecklicheZustimmung/Datenschutz/Kostenkontrolle erhalten. DEV/Stage/PROD je47synthetischePGChecks,41AppTests; Migration170 undCodebereitgestellt. KeinebezahltenTestanfragen, App-Neubauoffen. Bericht: CLUBUNIO-CHAT-TRANSLATION-LANGUAGES.md.


## Support-Wissensbasis – 23.11.2026

Support auf DEV, Stage und PROD aktiviert; 18 kuratierte Hilfethemen DE/EN,
Titel-/Inhaltssuche mit bestehenden Zugriffsgrenzen. App öffnet Hilfe zuerst,
mit Leerzustand und Wiederholen; neuer App-Build erforderlich.
76 Live-Prüfungen je Umgebung, 6 Backendtests/120 Assertions und 15 Fluttertests grün.
Details: [Supportartikel und App-Wissensbasis](CLUBUNIO-SUPPORT-HELP-APP.md).


## Wiki für App und Web – 23.11.2026

25 App- und44 Web-Anleitungen jeweils DE/EN, Schritte/Bilder,138 vertonte
Schrittvideos mit Untertiteln; zusätzlich echte Android-Beispiele für vier Module.
DEV/Stage/PROD mit87 Live-Prüfungen je Umgebung aktualisiert. Native Anzeige
erfordert neuen App-Build. [Inhalt, Medien, Pflege und Abnahme](CLUBUNIO-WIKI.md).


## Wiki ohne Videos – 23.11.2026

DEV und Stage: Anleitungen, Schritte und 146 Bilder/Screenshots bleiben aktiv;
Videos/Player/Untertitel privat archiviert und nicht mehr verlinkt. Je 91 Live-
Prüfungen erfolgreich. PROD auf ausdrücklichen Wunsch unverändert.
[Freigabestand und Rückweg](CLUBUNIO-WIKI.md).


## 24.11.2026: fertige DEV-Pakete auf Stage und PROD

Dashboard, Navigation, Backend-Arbeitsansichten, Alltagsablaeufe und SFV-Nachfuehrung
auf Stage/PROD aktiviert; Login-Themes V6 fuer vier Clients uebernommen.
Vier additive Work-Hub-Tabellen nach gepruefter verschluesselter Sicherung.
53 native Stage-/49 PROD-Pruefungen, bestehende Sicherheits-/Integrationskonfiguration
erhalten. Keine Datenauffrischung. Abnahme, Migrationsplan und Rueckweg: [Releaseprotokoll](CLUBUNIO-PROMOTION-20261124.md).


## App: Datumskacheln und reguläre Trainings – 24.11.2026

Heute: einheitliche Datumskacheln und lokale Datumsformatierung. My Teams zeigt
auch reguläre/Hallenzeiten ohne Sperrflags innerhalb des aktiven Plans. Backend
auf DEV/Stage geprüft; PROD unverändert. Stage Tenant1: Planwahl 0, Winterfreigabe
noch offen. Neuer App-Build für Kacheln erforderlich.
[Ursachen, Konfiguration und Abnahme](CLUBUNIO-MOBILE-TODAY-TEAM-TRAININGS.md).


## Winter Stage und App-Fixes auf PROD – 24.11.2026

Stage SV Sissach: Winterplan mit Audit aktiviert. PROD: Trainingsfilter und
Bild-only-Wiki gezielt nachgezogen, Videos privat archiviert. Bestehender Gmail-
Zugang zeigt zwei Wintertrainings beim Ba-Team.91 Wiki- und5 Trainingsprüfungen
auf PROD grün; kein neuer nativer Build.
[Freigabe, Prüfungen und Rückweg](CLUBUNIO-MOBILE-TODAY-TEAM-TRAININGS.md).


## 25.11.2026: React-Ladeoptimierungen auf DEV

Gemeinsame React-Laufzeit, Diagramme erst in Sichtweite und gebuendelte
Rechnungs-/Meldungsabfragen auf DEV aktiviert; Gestaltung und Animationen erhalten.
JavaScript gzip 126 auf 66 KB, Kennzahlen 1592 auf 167 ms, Aufgabenzaehler
bei 24 Aufgaben 1043 auf 127 ms. 59 Tests/757 Assertions, 41 DEV-Pruefungen.
Keine Migration; Stage/PROD unveraendert. [Messung und Rueckweg](CLUBUNIO-REACT-PERFORMANCE.md).


## Google Play Testvorbereitung – 27.11.2026

ClubUnio-Storeentwurf und Alpha-Zielregion EU27 + Schweiz gespeichert. Signierter Android-Testbuild in Vorbereitung; Upload/Testrollout wegen Chrome-Dateifreigabe und Testkanalauswahl noch offen. Keine öffentliche Veröffentlichung. [Stand und Abnahme](CLUBUNIO-GOOGLE-PLAY.md).


## App-Rechnungszugriff Geschäftsstelle – 30.11.2026

Fehlenden Rechnungsbutton auf PROD korrigiert: zentrale Rechnungs-Leseberechtigung statt alleiniger Admin-Rollenprüfung in Dossier, Listen und direktem Zugriff. 10 Tests/114 Assertions sowie native READ-ONLY-PROD-Prüfungen bestanden. Keine Migration, kein neuer App-Build. [Ursache, Abnahme und Rückweg](CLUBUNIO-MOBILE-OFFICE-INVOICES.md).

## 30.11.2026: Zentrale App-Modulfreigaben

Aus/Testbetrieb/Ein je Verein/Instanz, Rollen/Profile/Testkonten, Vorschau und Audit umgesetzt. DEV/Stage erhalten bisherigen Chatbetrieb, SV Sissach PROD Pilot Admin/Backoffice, Trainer ausgeschlossen. 93 Backendtests, 18 App-Tests und native Instanzprüfungen bestanden. App-Neubau/Geräteabnahme bleibt offen. [Migration und Rückweg](CLUBUNIO-APP-MODULE-RELEASES.md).

## 30.11.2026: Sportanlage und Chatübersetzung

Gemeinsame Sportanlage mit Anlagenstatus und Platzreservationen (Kalender/Reservationsliste), unabhängig schaltbare Teilfreigaben und Chatübersetzung. Auf DEV/Stage/PROD ergänzt; bestehender Chatpilot bleibt erhalten. 29 isolierte App-Tests, vier gezielte Backendtests und Instanzprüfungen grün. App-Neubau erforderlich. [Migration und Rückweg](CLUBUNIO-SPORT-SECTIONS.md).

## Keycloak-Administrationsdesign (01.12.2026)

ClubUnio-Admin-Theme auf auth.clubunio.com erweitert: blaue Navigation,
abgerundete Arbeitsbereiche, mobiles Layout und korrigiertes Startseitenlogo.
Keine Datenmigration oder Auth-/Rechteaenderung. Rueckweg und Abnahme:
[Keycloak-Design](CLUBUNIO-KEYCLOAK-ADMIN-DESIGN.md).

## PROD-Release und Delta-Vertrag (02.12.2026)

Verbindlicher Release-Wrapper mit frischer PROD-Kopie, geplanter DDL, Delta-Merge/Wiederholung und Schutz lokaler Fachdaten ergaenzt. Exakte Schema-/Runtime-Pins werden erst nach passendem Deployment aktiviert; bestehende Spaltenaenderungen bleiben reviewpflichtig. Aktuelle Owner-Adapter verlangen ein gebundenes Ticket; CI-Schutztests ergaenzt. [Ablauf, Abnahme und Migrationsplan](deploy/CLUBUNIO-PROD-RELEASE-GATE.md).
# Meta-Social-Vorbereitung 02.12.2026

Pages API und benoetigte Facebook-/Instagram-Capabilities gespeichert;
Callbacks fuer app.clubunio.com und my.svsissach.ch bei Meta validiert.
Backendfreigabe fuer PROD/Custom-Domain, Kontoverbindung und Ende-zu-Ende-
Abnahme weiterhin offen. Keine Runtime-/Schemaaenderung oder Publikation.
Details: [Meta-App und Migrationsplan](CLUBUNIO-META-SOCIAL-SETUP-20261202.md).

## Schnittstellen-Schluessel auf PROD (02.12.2026)

Einmalig ausdruecklich freigegebene PHPMaker-Keys einschliesslich OpenAI und Azure Blob verschluesselt uebernommen:41 neue Settings,7 vorhandene SFV-Werte erhalten. Auf PROD-Kopie und durch den neuen Release-Wrapper geprueft; keine neuen Jobs/Freigaben/Provideraufrufe. Bexio/Meta benoetigen eigene OAuth-Freigabe; OpenAI-Projekt getrennt fuer Verein/Support hinterlegt (Support-Key noch offen), Azure-Profil inaktiv. [Zuordnung, Callbacks, Abnahme und Rueckweg](deploy/CLUBUNIO-PROVIDER-CREDENTIALS-20261202.md).


## 03.12.2026 — Kontoloeschantrag und Kinderchatfreigabe vorbereitet

Persoenlicher, idempotenter Antrag an die Geschaeftsstelle ohne automatische
Kontosperre/Vereinsaustritt. Separate, widerrufbare Elternentscheidung fuer
eigene Chatkonten unter13, serverseitig vor Chataktionen und Push geprueft.
19 PHP-Tests/185 Assertions gruen, DE/EN geprueft. Migration und neue App
vorbereitet, noch kein Instanzdeploy/Store-Release.
[Vertrag, Bearbeitung, Tests und Aktivierungsplan](CLUBUNIO-ACCOUNT-PRIVACY-20261203.md).

## 03.12.2026 — Aktualisierung nach Bearbeitung anwendungsweit

Gemeinsame Aktualisierung fuer elf Detailseiten, Finanzsummen und Elternereignisse.
12 neue Regressionstests/130 Assertions bestanden; DEV/Stage/PROD mit je29 nativen
Rollbackchecks geprueft, PROD-Gate mit257 Erhaltungschecks bestanden. Gesamtcheck:
Die anschliessend gefundenen126 Testfehler sind bereinigt; kompletter Windows-/Linux-Lauf mit je2299 bestandenen Tests,0Fehlern und1295 uebersprungenen Checks. Details: [Befund und Migrationsplan](CLUBUNIO-UI-REFRESH-20261203.md).


## FC Horizon: DEV-Storezugang (03.12.2026)

Zwei dedizierte Apple-/Google-Reviewer mit Keycloak und Trainerrechten nur im
synthetischen Demoverein19490 eingerichtet. Native HTTPS-Pairinglogins und
Modulzugriffe erfolgreich; anderer Verein403, Testsitzungen widerrufen.
Vier fehlende Demomodule und vier kommende Trainings ergaenzt. Keine Stage-/
PROD-Promotion oder Storeeinreichung; echte Geraeteabnahme bleibt offen.
[Einrichtung, private Ablage und Reviewanleitung](CLUBUNIO-DEV-HORIZON-STORE-REVIEW-20261203.md).


## FC Horizon: Vereinsadmin-Reviewzugang (03.12.2026)

Zwei zusaetzliche Vereinsadmin-Testkonten nur DEV/Mandant19490, ausdruecklich
ohne Plattformrechte. Regulaere MFA eingerichtet, falscher OTP abgewiesen;
beide nativen HTTPS-Pairinglogins und sechs API-Lesepfade200, fremder Verein403.
Geheimnisse nur privat, keine Storeeinreichung; Apple-Anmeldung bleibt offen.
[Abnahme und MFA-Reviewanleitung](CLUBUNIO-DEV-HORIZON-STORE-REVIEW-20261203.md).


## Korrektur: Storekonten ohne MFA (03.12.2026)

Nur zwei exakt gepinnte FC-Horizon-Vereinsadmins auf DEV von MFA ausgenommen;
OTP-Credentials entfernt. Plattform/weitere Vereine/Stage/PROD ausgeschlossen.
15 Tests/70 Assertions, Passwort-Only-Pairinglogins und Isolation erfolgreich.
Fruehere MFA-Anleitung fuer diese Storekonten aufgehoben.
[Abnahme und Rueckweg](CLUBUNIO-DEV-HORIZON-STORE-REVIEW-20261203.md).


## Mobile-Anmeldeanhaenge auf PROD (04.12.2026)

Historischen Lesezugriff auf vorhandene verschluesselte Vereinsquelle begrenzt
wiederhergestellt; kein Uploadprofil aktiviert, keine Datenmigration.
PROD-Importvertrags-Gate aktiviert:268 Erhaltungspruefungen, Wiederholung0Writes.
Drei gemeldete JPEGs und mobiler Datei-Controller nativ erfolgreich geprueft;
HTTPS200/unauthentifiziert401. Mobile Signatur unter der Navigation und kompakte
Anhangsaktionen separat im Mobile-Repository, Darstellung braucht neuen App-Build.
[Releasebeleg und Abnahme](CLUBUNIO-REGISTRATION-ATTACHMENT-RESTORE-20261204.md).


## Bestaetigter Elternzugriff auf PROD (06.12.2026)

Gezielt beauftragten Elternlogin fuer ein minderjaehriges Kind eingerichtet;
separate bestaetigte Loginvertretung erhaelt Ansicht/Teamplanung, Geschaefts-
kontakt und Rechnungsempfaenger bleiben unveraendert. Bestehende verifizierte
Adresse verwendet, keine neuen Rollen oder Einladungen. Zweimal16 Kopiechecks,
273 Gate-Erhaltungschecks und zweimal16 Livechecks erfolgreich; Wiederholung
ohne weitere Aenderung. Bestehende App kann die Ansicht neu laden.
[Umfang, Abnahme und Migration](CLUBUNIO-VERIFIED-MINOR-PARENT-20261206.md).


## Elternzugriffs-Korrektur auf allen Umgebungen (06.12.2026)

DEV und Stage auf denselben geprueften Reparaturdienst wie PROD nachgezogen;
Dateihash und fuenf Berechtigungsabhaengigkeiten auf allen drei Instanzen gleich.
Je20 native Checks und HTTPS200, Konfiguration erhalten, Daten-/Provideraktionen0.
Die persoenliche Freigabe bleibt PROD-spezifisch; kein weiterer PROD-Deploy.
[Release-Matrix und Abnahme](CLUBUNIO-VERIFIED-MINOR-PARENT-20261206.md).


## Mobile Mitgliedstatus/-typ (06.12.2026)

Status und Typ in Liste/Dossier, Bearbeitung nur Admin/Geschaeftsstelle mit
frischer API-Rollen-/Katalog-/Versionspruefung. Listenlookups gebuendelt und
mandantengebunden. Keine Migration; Backenddeployment und nativer Build offen.
[Umfang und Abnahme](CLUBUNIO-MOBILE-MEMBER-CLASSIFICATION-20261206.md).


## My Teams: Vereinsreihenfolge (07.12.2026)

Staff Trainer → Assistenten → weitere Funktionen; eigene Teams zuerst, zentrale
manuelle Vereinsreihenfolge mit Automatik. Keine Schemaänderung; Backenddeploy
und nativer Build separat. [Umfang und Prüfung](CLUBUNIO-TEAM-ORDER-20261207.md).


### Auslieferung Anmeldungsliste (07.12.2026)

- [x] DEV/Stage/PROD mit SQL-Standardfilter, je10 native Checks, HTTPS200.
- [x] PROD-Gate273 Erhaltungschecks, Wiederholung0Writes, Schema unveraendert.
- [ ] Nativen App-Build mit Einschluss-Checkbox erstellen und auf Geraet pruefen.
[Releasebeleg](CLUBUNIO-REGISTRATION-COMPLETION-20261206.md).


## Mobile Mitglieder / Teamreihenfolge auf Stage und PROD (07.12.2026)

Zwölf gezielte Runtime-Dateien; je21 native Kopiechecks und17 lesende Livechecks,
HTTPS200. PROD-Gate273 Erhaltungschecks, Wiederholung0Writes, Schema192 erhalten.
Keine DDL, Datenmigration oder Änderung vorhandener Vereinsreihenfolgen.
Aktueller nativer Build separat erforderlich, DEV nicht verändert.
[Auslieferung und Abnahme](CLUBUNIO-TEAM-ORDER-20261207.md).
