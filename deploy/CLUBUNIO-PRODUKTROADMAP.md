# ClubUnio · Produktroadmap und Modulkonzepte

Planungsstand 28.12.2026 · 4 Etappen · 6 Bereiche · 29 Module · [Interaktive Ansicht](CLUBUNIO-PRODUKTROADMAP.html)

ClubUnio richtet sich an Vereine und ihre Partner. Verbände sind mögliche Partner eines Vereins. Eine eigenständige Dachverbandsverwaltung ist nicht vorgesehen. Zuerst den Finanzpilot abstimmen und den Weg vom Mitgliederdossier zur Rechnung prüfen. Parallel den Supportpilot und die Knowledge Base auf DEV und Stage prüfen sowie Cockpit, Datenqualität und lokalen KI-Vergleich vorbereiten. Danach folgen Saisonbetrieb und Ehrenamt, Einnahmen und Publikation sowie der bedarfsabhängige Ausbau.

## Entscheidung und Ausgangslage

Der letzte dokumentierte Stand von Stage 253 umfasst den geprüften ERPNext-Einstieg sowie 620 Verkaufs- und 317 Einkaufsrechnungen inklusive Vorträgen bis zum Stichtag 19.12.2026. Von 927 untersuchten Kostenpositionen sind 672 zugeordnet, davon 608 nur auf Teamebene. Für 255 fehlt der Zuordnungsnachweis. Die Zahlen betreffen unterschiedliche Prüfungen. Der Import wird nicht wiederholt. Jahresabschluss und allgemeine Vereinsfreigabe sind offen.

Die Etappe bezeichnet den Schwerpunkt des Ausbaus. Bereits nutzbare Funktionen laufen weiter. Die Modulnummern dienen der Navigation. Für die Umsetzung gelten die bisherigen Paketkennungen und ihre Abnahmekriterien. Die Rollen sind vorgeschlagene fachliche Zuständigkeiten. Es gibt keine verbindlichen Kalendertermine oder Budgetzusagen.

Der Funktionskatalog vom 28.12.2026 ordnet 256 Einträge den 29 Modulen zu. Er enthält die bisherigen 182 Einträge und ergänzt neuere Releasebelege, Piloten und geplante Abläufe. Die Bestandsangaben beruhen auf Projektdokumentation, ohne neue Liveprüfung.

## Nächste Schritte

[Umsetzungsplan für Plattform und Vereine](CLUBUNIO-PLATTFORM-VEREINE-PLAN.md) · [Einrichtung und Prüfergebnisse auf DEV und Stage](CLUBUNIO-SUPPORT-KB-PILOT.md)

| Verantwortung | Nächste Arbeit |
| --- | --- |
| Plattformbetrieb und Redaktion | Den Stand von ERPNext Support und Knowledge Base auf DEV und Stage prüfen. Einen eskalierten Fall und eine DE/EN-Anleitung mit getrennten Zugriffsrechten prüfen. |
| Produktleitung | JS-11 nachverfolgen. Mit einem Coach den manuellen CSV-Ablauf planen und mit einem Verein einen Lizenzfall für VA-01 auswählen. Parallel FLOW-01 auf DEV prüfen. |
| Kassier und Revision | Stage-Abgleich lesend fortsetzen. Für 255 Positionen ohne Nachweis eine Klärliste mit Grund und Zuständigkeit führen. Manuelle Zuordnungen erhalten. Keine Zuordnung allein aus Ähnlichkeit ableiten. |
| Geschäftsstelle und Sportleitung | Ein Beispieldossier mit zwei Vertretungen, einem freien Teamplatz und getrennter Zahlungspflicht vorbereiten. Erwartete Entscheidungen und Sichtrechte für Web und App festlegen. |
| Produkt und Entwicklung | Für Cockpit, Finanzansicht und CMS-Einrichtung die bestehenden Gestaltungsanforderungen aufnehmen. DE/EN-Entwürfe für Desktop und Mobilgerät in Figma prüfen, bevor die Oberfläche umgesetzt wird. |
| KI-Verantwortliche | Je Aufgabe Testdaten, erwartetes Ergebnis und Fehlergrenze festlegen. Lokalmodus bei unterbrochenem Ollama-Dienst mit gesperrtem externem Zugriff testen. Keine echten Vereinsdaten verwenden. |

## Etappen und Abschlusskriterien

| Etappe | Ergebnis | Abnahme |
| --- | --- | --- |
| 1. Grundlagen absichern | Mit einem Verein den Weg vom Dossier bis zur abgestimmten Rechnung prüfen. Parallel die bestehenden KI-Wege mit synthetischen Fällen vergleichen. | Geschäftsstelle und Kassier bestätigen Belegkette, Differenzliste und Rechte. Der Plattformbetrieb belegt die Wiederherstellung. Für FLOW-01 bis FLOW-05 die technische Eignung und die Grenzen der Werkzeuge mit Testdaten prüfen. KI-Vergleiche bleiben vom Finanzpilot unabhängig. |
| 2. Vereinsalltag verbinden | Eine Familie vom Probetraining bis zum Saisonwechsel begleiten und einen J+S-Kurs abschliessen. Vorstand, Sportleitung und Helfer bearbeiten dazugehörige Aufgaben in Web und App. | J+S-Testexport, Lizenzverlängerung, Widerruf eines Partnerzugangs und ein privates Kalenderabo bestehen die Prüfung. Ein Team durchläuft Saisonwechsel, Spielverschiebung und Helfereinsatz ohne doppelte Termine, Einsätze oder Beiträge. Rollenentzug und Austritt sind geprüft. |
| 3. Einnahmen und Kommunikation | Einen Turniertag mit Sponsor, Kasse, Helfereinsatz, Spesen und Anlassbudget durchspielen. Website und Assistenten lesen nur freigegebene Inhalte. | Kassier und Anlassleitung gleichen ERP, Kasse, offene Beträge und Budget ab. Die Redaktion prüft Ablauf und Widerruf von Publikationen. Einen freigegebenen Ablauf in Modul 29 wiederholen und ohne Doppelaktion zurücknehmen. Ungeklärte Abweichungen blockieren die betroffene Freigabe. |
| 4. Angebot und Betrieb erweitern | Einen zweiten Verein isoliert einrichten und optionale Apps nach nachgewiesenem Bedarf auswählen. Support, Sprachen, Hosting und Kosten überprüfen. | Einführung und Rückbau sind wiederholbar. Betrieb und Verein dokumentieren pro Option Nutzen, Gesamtkosten, Verantwortliche und Entscheid. Eine abgelehnte Zusatz-App blockiert den Kernbetrieb nicht. |

ERP P0–P8 regelt Vereinsbuchhaltung, Wechsel und Ausbau. Integration P0–P6 regelt Anbieter, Zahlwege und Pilot. W1–W4 regelt Website und CMS. 63 ergänzende Aufgaben verteilen sich auf 45 bestehende Aufgaben aus V, M, S, H, F, B, A, KI, Q und JS, sechs für Verbandsanbindungen (VA) und zwölf für Automation (FLOW). Ein Pilotbeleg gilt für seinen geprüften Umfang. SaaS, Store-Veröffentlichung, neue Liveanbieter, produktive KI-Datenwege und Betriebswechsel benötigen eigene Freigaben. Keine echten Bankzahlungen. Für PROD gilt das Release-Gate.

## Modulübersicht

| Nr. | Modul | Etappe | Bereich | Arbeitspakete |
| --- | --- | --- | --- | --- |
| 1 | [Identität und Vereinsrechte](#modul-1) | 1 | Administration | V3 Q2 |
| 2 | [Mitgliederdossier und Datenqualität](#modul-2) | 1 | Administration | M1 Q1 |
| 3 | [Cockpit und Geschäftsstelle](#modul-3) | 1 | Administration | V1 Q1 |
| 4 | [Vereinsbuchhaltung und Anbieterwechsel](#modul-4) | 1 | Finanzen | ERP P0–P7 · Integration P0–P2 · F2 |
| 5 | [Beiträge, Rechnungen und CAMT](#modul-5) | 1 | Finanzen | ERP P4–P6 · F2 M3 |
| 6 | [Spesen und Belegfreigabe](#modul-6) | 1 | Finanzen | ERP P4 · F1 F2 |
| 7 | [KI-Steuerung und Modellvergleich](#modul-7) | 1 | Intelligenz | KI-01 KI-02 KI-03 KI-06 KI-07 KI-10 |
| 8 | [Aufnahme, Familie und Austritt](#modul-8) | 2 | Administration | M1 M2 M3 |
| 9 | [Vorstand und Generalversammlung](#modul-9) | 2 | Administration | V2 V3 |
| 10 | [Kader, Ausbildung und Saisonwechsel](#modul-10) | 2 | Sport | S1 S2 |
| 11 | [Spielbetrieb und Auswärtsfahrten](#modul-11) | 2 | Sport | S2 S3 A2 |
| 12 | [Anlagen, Fahrzeuge und Schlüssel](#modul-12) | 2 | Sport | S1 S3 B3 |
| 13 | [Material und Dressverwaltung](#modul-13) | 2 | Sport | S1 B3 |
| 14 | [Anlässe und Helferkonto](#modul-14) | 2 | Sport | H1 M3 |
| 15 | [Mobile App und Vereinsausweis](#modul-15) | 2 | Kommunikation | A1 A2 A3 |
| 16 | [Chat, Kampagnen und Dokumente](#modul-16) | 2 | Kommunikation | A1 Q1 Q4 KI-04 |
| 17 | [Vereinswissen und Schreibassistenz](#modul-17) | 2 | Intelligenz | KI-04 KI-05 KI-06 KI-07 |
| 18 | [Mannschaftsbudget und Controlling](#modul-18) | 3 | Finanzen | F1 · ERP P6/P8 |
| 19 | [Onlinezahlungen und Spenden](#modul-19) | 3 | Finanzen | Integration P1–P6 · F2 |
| 20 | [Sponsoring und Partnerportal](#modul-20) | 3 | Geschäftsbetrieb | B1 B2 · W4 |
| 21 | [Clubhaus, Kasse und Beschaffung](#modul-21) | 3 | Geschäftsbetrieb | B3 · ERP P8 |
| 22 | [Website, Formulare und Anzeigen](#modul-22) | 3 | Kommunikation | W1–W4 · B2 A3 |
| 23 | [Rollenassistenten und Fachabfragen](#modul-23) | 3 | Intelligenz | KI-08 KI-09 |
| 24 | [Vereinsshop und Verkauf](#modul-24) | 4 | Geschäftsbetrieb | B4 A3 · ERP P8 |
| 25 | [Einrichtung, Support und Plattformbetrieb](#modul-25) | 4 | Administration | Q1 Q2 Q3 Q4 |
| 26 | [Ausbildung, Personal und Sonderbedarf](#modul-26) | 4 | Geschäftsbetrieb | B4 Q4 |
| 27 | [Jugend+Sport und Nationale Datenbank Sport (NDS)](#modul-27) | 2 | Sport | JS-01 bis JS-12 |
| 28 | [Verbandsanbindungen, Lizenzen und Qualifikationen](#modul-28) | 2 | Sport | VA-01 bis VA-06 |
| 29 | [ClubUnio Automation mit Frappe Flow](#modul-29) | 3 | Intelligenz | FLOW-01 bis FLOW-12 |

## Modulkonzepte

<a id="modul-1"></a>

### 1. Identität und Vereinsrechte

**Etappe 1 · Administration** — V3 Q2

**Fachrollen** · Vereinsadmin, Geschäftsstelle

**Ausgangslage** · Keycloak mit Vereinsdesign, Web- und App-Anmeldung, MFA und Rollen sind vorhanden.

**Funktionsumfang** · Einladung annehmen, persönliches Konto zuordnen, Verein und Rolle wählen. Die Geschäftsstelle kann ein Amt mit befristeter Stellvertretung übergeben und den Zugang widerrufen.

**Daten und Schnittstellen** · ClubUnio führt Mitgliedschaft und Fachrechte. Keycloak bestätigt die Identität. ERP und App prüfen dieselbe Berechtigung erneut.

**Abnahme** · Eine abgelaufene Vertretung kann weder über einen alten Link noch über einen Folgeauftrag fremde Dossiers öffnen. Der Nachfolger erhält nur die zugewiesenen Rechte.

**Katalog** · Eigene Vereinsdomain · Web-Anmeldung · Mehrfaktor-Anmeldung · Mobile Identität · Kontoschutz · Rollen und Mandanten

<a id="modul-2"></a>

### 2. Mitgliederdossier und Datenqualität

**Etappe 1 · Administration** — M1 Q1

**Fachrollen** · Sekretariat, Mitglieder

**Ausgangslage** · Dossiers, Dublettenprüfung, Verzeichnis, Funktionen und Verbandszuordnungen sind umgesetzt.

**Funktionsumfang** · Über eine Prüfliste fehlende Angaben und mögliche Dubletten bearbeiten. Mitglieder bestätigen jährlich ihre Daten. Die Geschäftsstelle prüft Konflikte und pflegt Sektionen, Qualifikationen und Ehrenämter.

**Daten und Schnittstellen** · Das ClubUnio-Dossier führt die Person. Externe Nummern und Funktionsperioden bleiben getrennt. Import erst nach Vorschau und Freigabe.

**Abnahme** · Eine doppelte Anmeldung erzeugt kein zweites Dossier. Änderungen an einer Adresse überschreiben keine zwischenzeitliche Korrektur. Die Prüfliste aktualisiert sich.

**Katalog** · Mitgliederdossier · Stammdatenänderungen · Dubletten · Mitgliederverzeichnis · Vorstand und Funktionen · Sportarten und Abteilungen · Verbandsdaten

<a id="modul-3"></a>

### 3. Cockpit und Geschäftsstelle

**Etappe 1 · Administration** — V1 Q1

**Fachrollen** · Präsidium, Sekretariat, Ressortleitung

**Ausgangslage** · Mein Verein, Freigabezentrale, Teamaufgaben, Suche und Berichte sind vorhanden.

**Funktionsumfang** · Von einer Warnung zur gefilterten Liste und zum konkreten Entscheid wechseln. Fehlende Trainer, Fristen, Beiträge, Spesen, Schichten und Belegungskonflikte nach Rolle anzeigen. Zuständigkeit, Fälligkeit und Vertretung mitführen.

**Daten und Schnittstellen** · Jeder Fachbereich liefert Zahlen mit Stichtag und Berechtigung. Ungeladene Daten als unbekannt ausweisen. Schwellenwerte und Erinnerungen pro Verein führen.

**Abnahme** · Kennzahl und berechtigte Treffer stimmen überein. Nach Erledigung verschwindet die Warnung. Wiederholte Läufe verschicken keine zweite Erinnerung.

**Katalog** · Benachrichtigungszentrale · Objekt- und Menüsuche · Geführte Erfassung · Teamaufgaben · Arbeitsbereich · Freigaben · Dashboard und Berichte

<a id="modul-4"></a>

### 4. Vereinsbuchhaltung und Anbieterwechsel

**Etappe 1 · Finanzen** — ERP P0–P7 · Integration P0–P2 · F2

**Fachrollen** · Kassier, Revision, Plattformbetrieb

**Ausgangslage** · bexio ist angebunden. Die technische ERP-Verwaltung ist auf PROD ausgeliefert. Auf Stage sind Einstieg, Vorträge und Vergleichsbuchungen geprüft. Die Vereinsbuchhaltung benötigt eine eigene Freigabe.

**Funktionsumfang** · Pro Verein ein führendes Buchhaltungssystem bestimmen. Kontakte, Kontenplan, Eröffnung, offene Posten und Belege abgleichen. Journal und Salden bis zum Originalbeleg auflösen. Wechsel erst nach Abnahme durch Kassier und Revision.

**Daten und Schnittstellen** · ClubUnio führt die Dossiers, das gewählte ERP führt die Bücher. Betreiber-ERP strikt trennen. Vorlagen, Sicherung, Rollenentzug, Migrationsprotokoll und Rückweg vor dem Wechsel prüfen.

**Ausbau · ERP P4–P7 · Integration P2** · Für Abacus und Infoniqa versionierte Buchungsexporte mit Konten, Steuern, Belegreferenz und Kostenstellen aus ERPNext abbilden. Zielformate vor dem Pilot bestätigen.

**Abnahme** · Stage-Bestand nur lesend nachprüfen. Jede Differenz hat einen Grund und eine verantwortliche Person. Vor dem Wechsel bleiben keine ungeklärten Differenzen. Wiederherstellung in Isolation belegen. Summen und Belegzahl je Ziel abgleichen. Fehlende Kontenzuordnung sperrt die Ausgabe.

**Katalog** · bexio-Kontakte · bexio-Beleghistorie · Anbieterzuordnung · Vereinssite und Kontenplan · ERP-Zugang und Rechte · ERP-Kontaktsynchronisation · ERP-Rechnungsentwurf · ERP-Spesenentwurf · ERP-Statusabgleich · bexio-Wechsel · Vereinssites im Regelbetrieb · Journal und Hauptbuch · Finanzberichte · Regionalisierung

<a id="modul-5"></a>

### 5. Beiträge, Rechnungen und CAMT

**Etappe 1 · Finanzen** — ERP P4–P6 · F2 M3

**Fachrollen** · Kassier, Geschäftsstelle, Rechnungsempfänger

**Ausgangslage** · QR-Rechnungen und Zahlungsstatus vorhanden. CAMT steckt in der Schweizer ERP-Erweiterung. Der Vorschautest belegt die Referenzsuche.

**Funktionsumfang** · Vom Beitragsentscheid über Empfänger, Rechnung und Versandfreigabe zum Zahlungseingang. Familienrabatte und Sammelrechnungen in Etappe 2 ergänzen. Teilzahlung, Überzahlung, Storno, Gutschrift, Mahnstopp und Export nachvollziehen.

**Daten und Schnittstellen** · ERP verarbeitet den Kontoauszug. ClubUnio ordnet Belegreferenzen zu und zeigt den bestätigten Rest. Beim ONFUSE-Wechsel historische und neue QR-Felder prüfen. Automatische Zahlungsbuchungen bleiben gesperrt.

**Ausbau · F2 M3 · Integration P1–P6** · eBill über einen zugelassenen Netzwerkpartner prüfen. Anmeldung, Abmeldung, Empfängerabgleich und Versandstatus an der ERP-Rechnung führen. Alternativ E-Mail oder Druck und Postdienst anbieten. QR-Referenz und bestehenden ERPNext-CAMT-Abgleich weiterverwenden.

**Abnahme** · Ein zweiter Import derselben Testdatei erzeugt keinen doppelten Eingang. Unbekannte Referenzen bleiben im Prüfkorb. Bezahlte Rechnungen lösen keine Mahnung aus. Bei unklarem Status keinen zweiten Versand auslösen. Kanalwechsel und erneuter CAMT-Import erzeugen weder Doppelrechnung noch Doppelzahlung.

**Katalog** · Rechnungsempfänger · Mitgliederbeiträge · Rechnungsstellung · Rechnungsprüfung · Offene Posten · Gutschriften und Erstattungen · Finanzexport · CAMT.053 in ERPNext · Vorschautest · ONFUSE Swiss Accounting · ONFUSE-Feldzuordnung für CAMT · Debitoren und Kreditoren · Mahnwesen

<a id="modul-6"></a>

### 6. Spesen und Belegfreigabe

**Etappe 1 · Finanzen** — ERP P4 · F1 F2

**Fachrollen** · Trainer, Freigabestelle, Kassier

**Ausgangslage** · Mobile Belege, SFV-Prüfung, Dressreinigung und Freigaben sind produktiv belegt. ERP-Übergabe hängt vom Anbieter ab.

**Funktionsumfang** · Foto oder Datei einer Position zuordnen, Spiel und Team prüfen, einreichen, begründet zurückweisen oder freigeben. Entwurf übertragen und bestätigten Zahlstatus getrennt anzeigen. Später Budgetwarnung ergänzen.

**Daten und Schnittstellen** · ClubUnio verantwortet den Antrag und die Freigabe. ERP führt Buchung und Zahlung. OCR liefert Vorschläge. Manuelle Eingabe bleibt verfügbar.

**Abnahme** · Bei offenem Upload geht keine Position verloren. Dieselbe Schiedsrichterposition kann pro Spiel nur einmal eingereicht werden. Freigabe allein setzt keinen Beleg auf bezahlt.

**Katalog** · Mobile Spesen · Geteilte Belege · Schiedsrichter und Dressreinigung · Spesenübergabe

<a id="modul-7"></a>

### 7. KI-Steuerung und Modellvergleich

**Etappe 1 · Intelligenz** — KI-01 KI-02 KI-03 KI-06 KI-07 KI-10

**Fachrollen** · Plattformbetrieb, Vereinsadmin

**Ausgangslage** · 13 Berechtigungsbereiche und OpenAI-Anbindungen sind dokumentiert. Ollama wurde separat im Labor erprobt.

**Funktionsumfang** · Für jede Aufgabe Modus, Datenkategorie, Rollen, Modellversion und Monatslimit festlegen. Vier Modi vorsehen – aus, nur lokal, nur OpenAI und hybrid. Qualität, Korrekturen, Latenz und Kosten je akzeptiertem Ergebnis vergleichen.

**Daten und Schnittstellen** · Das Gateway prüft die Regeln für Anfrage, Wiederholung und Hintergrundarbeit. Vor KI-06 nur synthetische Daten. Importvorschläge bleiben Plattformrecht. Betrieb und Angebotsvarianten erst mit KI-10 entscheiden.

**Abnahme** · Bei ausgefallenem Ollama und lokaler Vorgabe bleiben externe Aufrufe für Text, Suche und Protokolle bei null. Ein Budgetstopp beendet die Aufgabe kontrolliert.

**Katalog** · Importzuordnung · KI-Freigaben und Kosten

<a id="modul-8"></a>

### 8. Aufnahme, Familie und Austritt

**Etappe 2 · Administration** — M1 M2 M3

**Fachrollen** · Mitglieder, Eltern, Trainer, Sekretariat

**Ausgangslage** · Anmeldung, Probetraining, Warteliste und persönliche U18-Zugänge bilden die Grundlage.

**Funktionsumfang** · Anfrage prüfen, Probetraining nachfassen und freien Platz vorschlagen. Nach Einwilligung Aufnahme, Team, Beitrag und Willkommen zusammenführen. Pause, Wiedereintritt, Kündigung, Rückgaben, Jubiläen und Austrittsgründe berücksichtigen.

**Daten und Schnittstellen** · Dossier und Teamkapazität bestimmen die Aufnahme. Sorgeberechtigung und Zahlungspflicht separat prüfen. Austrittsgründe nur ausreichend aggregiert auswerten.

**Abnahme** · Zwei Zusagen für den letzten Platz führen zu einer Aufnahme. Getrennte Zahlungspflichten bleiben getrennt. Mit Volljährigkeit endet der automatische Kinderzugriff.

**Katalog** · Mitgliedschaft und Austritt · Elternzugriff und Kindersicht · Gesetzliche Vertretung · Selbstregistrierung · Eintritt und Aufnahme · Mobile Anmeldungen

<a id="modul-9"></a>

### 9. Vorstand und Generalversammlung

**Etappe 2 · Administration** — V2 V3

**Fachrollen** · Vorstand, Protokollführung, Stimmberechtigte

**Ausgangslage** · Funktionen, Aufgaben und Dokumente sind nutzbar. Der durchgehende Sitzungsablauf ist geplant.

**Funktionsumfang** · Jahresplan, Einladung, Traktanden und Präsenz verbinden. Stimmrecht und Quorum prüfen. Offene und geheime Beschlüsse protokollieren und mit Aufgaben, Fristen und Übergabemappe verknüpfen.

**Daten und Schnittstellen** · Reglement und Stimmberechtigung je Sitzung festhalten. Zugriff auf Entwürfe, genehmigte Protokolle und vertrauliche Anlagen getrennt steuern.

**Abnahme** · Eine Person stimmt höchstens einmal ab. Bei geheimer Wahl lässt das Ergebnis keine Zuordnung zu Personen zu. Jeder offene Beschluss erscheint in der Amtsübergabe.

**Katalog** · Ergänzung V2/V3 aus der Roadmap

<a id="modul-10"></a>

### 10. Kader, Ausbildung und Saisonwechsel

**Etappe 2 · Sport** — S1 S2

**Fachrollen** · Sportleitung, Trainer, Materialwart

**Ausgangslage** · Saisonassistent, Teams und aktive Trainingspläne sind umgesetzt.

**Funktionsumfang** · Alterswechsel, Kapazitäten, Trainerverfügbarkeit, Qualifikationen und Entwicklungsziele überprüfen. Trainings, Räume, Material und Beitragsvorschau für die nächste Saison gemeinsam planen. Konflikte vor dem Bestätigen auflösen.

**Daten und Schnittstellen** · Saison und Mannschaft steuern Zuordnungen. Vertrauliche Entwicklungsgespräche getrennt von öffentlichen Kaderdaten führen. Budgetvorschau erfolgt über die Finanzsicht.

**Ausbau · S1 · VA-02 · JS-03** · Spielberechtigung, Trainerdiplome und Fortbildungsbedarf in die Saisonprüfung übernehmen.

**Abnahme** · Ein Probelauf ändert keine aktive Saison. Wiederholung erzeugt keine doppelten Termine. Eltern erhalten erst nach Freigabe eine Nachricht. Ein abgelaufener Nachweis erscheint vor der Kaderfreigabe mit zuständiger Person.

**Katalog** · Saisonverwaltung · Mannschaften und Trainer · Trainingsplan · Trainingsausfälle

<a id="modul-11"></a>

### 11. Spielbetrieb und Auswärtsfahrten

**Etappe 2 · Sport** — S2 S3 A2

**Fachrollen** · Trainer, Spielleitung, Spieler und Eltern

**Ausgangslage** · SFV-Übernahme, Veo-Planung und Termin-Push sind belegt. Kalender, Absenzen und Präsenz sind umgesetzt.

**Funktionsumfang** · Spiel übernehmen, Aufgebot und Positionen planen, Schiedsrichter und Treffpunkt zuweisen. Bus, Fahrgemeinschaft, freie Plätze und U18-Zusagen koordinieren. Einsatzminuten, Statistik und Korrekturen erfassen.

**Daten und Schnittstellen** · SFV liefert externe Spieldaten. Lokale Zusatzdaten und bestätigte Zuteilungen bleiben bei Änderungen erhalten. Veo erhält eine Planungshilfe.

**Abnahme** · Eine Verschiebung aktualisiert den richtigen Termin genau einmal. Konflikte mit Bus oder Kamera sind sichtbar. Fahrerabsage informiert nur Betroffene.

**Katalog** · SFV-Spiele · SFV-Spielnummern · Teamtermine · Termin-Push · Kalender und Tagesansicht · Absenzen · Präsenz und Statistik · Veo-Kameraplanung

<a id="modul-12"></a>

### 12. Anlagen, Fahrzeuge und Schlüssel

**Etappe 2 · Sport** — S1 S3 B3

**Fachrollen** · Platzwart, Trainer, Fuhrpark

**Ausgangslage** · Belegungen, Teilplätze, Sperren, Busreservationen und Schlüsselbox-Anbindung sind vorhanden.

**Funktionsumfang** · Anfrage für Platz, Garderobe oder Fahrzeug stellen. Alternativen prüfen, zuteilen und die Zugangszeit begrenzen. Wartungsfenster und Ausfallzeiten später mit ERP-Anlagen verbinden.

**Daten und Schnittstellen** · ClubUnio führt Reservationen und Freigaben. Ein verbundener Schlüsseldienst erhält nur erlaubte Zeitfenster. ERP führt Wartungskosten.

**Ausbau · B3 S3 · W3 · Integration P3–P6** · Öffentliche Onlinebuchung mit Mitglieder-, Gast- und zeitabhängigen Tarifen, Kontingenten, Serien, Zusatzleistungen und Stornofristen anbieten. Modul 19 führt Zahlung und Erstattung. Igloohome-Zugang nur im bestätigten Zeitfenster ausstellen.

**Abnahme** · Zwei gleichzeitige Anfragen für dieselbe Fläche führen zu höchstens einer bestätigten Reservation. Eine Sperre zeigt betroffene Termine. Storno entzieht den Zugang. Bei zwei gleichzeitigen Anfragen nur einmal reservieren. Storno einer Serie widerruft die betroffenen Codes und löst höchstens eine Erstattung je Buchung aus.

**Katalog** · Platzbelegung · Platzgesuche · Anlagenstatus · Garderoben · Vereinsbusse · Schlüsselbox · Instandhaltung

<a id="modul-13"></a>

### 13. Material und Dressverwaltung

**Etappe 2 · Sport** — S1 B3

**Fachrollen** · Materialwart, Trainer, Mitglieder

**Ausgangslage** · Bestände, Dresssätze, Quittungen und Inventur sind umgesetzt.

**Funktionsumfang** · Bedarf je Mannschaft feststellen, Grössen und Nummern zuordnen, Übergabe bestätigen und Rückgaben, Verlust oder Ersatz dokumentieren. Offene Positionen beim Saisonende oder Austritt auflisten.

**Daten und Schnittstellen** · ClubUnio führt die persönliche Ausleihe. ERP-Lager führt Verkaufsware und Einkauf. Ein Übergang zwischen Beständen braucht eine eindeutige Referenz.

**Abnahme** · Rückgabe korrigiert den verfügbaren Bestand genau einmal. Ein ausgeliehenes Trikot erzeugt keinen Verkauf. Die Inventur erklärt jede Differenz.

**Katalog** · Materiallager · Ausgabe und Rücknahme · Inventur

<a id="modul-14"></a>

### 14. Anlässe und Helferkonto

**Etappe 2 · Sport** — H1 M3

**Fachrollen** · Anlassleitung, Helfer, Familien

**Ausgangslage** · Teilnahme und Sponsorenlauf-Helfer sind vorhanden. QR-Check-in ist für DEV und Stage belegt. Allgemeine Schichtplanung ist offen.

**Funktionsumfang** · Schichten mit Mindestbesetzung, Qualifikation und Verfügbarkeit ausschreiben. Vorschläge prüfen, Tausch und Ersatz ermöglichen. QR-Zeiten freigeben, Sollstunden, Familienübertrag, Jahresauszug und Anerkennung erfassen. Vereinschallenge optional anbinden.

**Daten und Schnittstellen** · Anlassverwaltung führt Einsatz und Stunden. Personalabrechnung bleibt getrennt. Ein Ersatzbeitrag erfordert Reglement und Freigabe.

**Ausbau · H1 M3 · Integration P3–P6** · Für Kurse und Events Ticketkategorien, Verkaufsfristen, Kapazität, Warteliste und kostenpflichtige Anmeldung vorsehen. QR-Ticket nach bestätigter Zahlung ausgeben, am Eingang scannen und bei Storno sperren.

**Abnahme** · Doppel-Scan zählt einmal. Fehlende Abmeldung bleibt zur Prüfung offen. Bei Familienwechsel stimmen alte und neue Salden. Niemand erhält überlappende Schichten. Doppelscan und stornierter Eintritt werden abgewiesen. Ein frei gewordener Platz wird einmal angeboten.

**Katalog** · Anlässe und Teilnahme · QR-Check-in · Vereinschallenge · Allgemeine Helferschichten

<a id="modul-15"></a>

### 15. Mobile App und Vereinsausweis

**Etappe 2 · Kommunikation** — A1 A2 A3

**Fachrollen** · Mitglieder, Eltern, Funktionäre

**Ausgangslage** · My SV Sissach ist für beide Schweizer Stores belegt. Ausweis, Wallet und weitere Funktionen hängen vom Vereinsprofil ab.

**Funktionsumfang** · Startseite nach Rolle, Pendenzen, Kinder und Vereinswechsel zusammenführen. Termine offline lesen. Kalender abonnieren, Fahrgemeinschaft, Helferstunden, Budget und Vorteile aufrufen. Später Widgets, Bestellungen und Matchcenter ergänzen.

**Daten und Schnittstellen** · App und Web greifen auf dieselben Fachrechte zu. Cache pro Verein und Konto trennen. Abonnements widerrufbar machen. Build und Verteilung je Verein prüfen.

**Ausbau · A2 · früh in Etappe 2** · Aus dem ICS-Export widerrufbare Kalenderabos für Person, Familie, Team, Platz, Bus und Helferschicht bilden. Termine mit stabiler ID, Zeitzone, Änderungen und Absagen liefern.

**Abnahme** · Vereinswechsel zeigt keine fremden Daten. Abmelden löscht lokale Inhalte. Widerruf stoppt Kalenderzugriff. Widgets zeigen keine vertraulichen Angaben. Apple Kalender, Google Kalender und Outlook mit Verschiebung und Absage testen. Nach Rollenentzug liefert der alte Link keine neuen Daten.

**Katalog** · Digitaler Ausweis · Apple und Google Wallet · Vereins-App für iOS und Android · App-Konfiguration

<a id="modul-16"></a>

### 16. Chat, Kampagnen und Dokumente

**Etappe 2 · Kommunikation** — A1 Q1 Q4 KI-04

**Fachrollen** · Redaktion, Geschäftsstelle, Teams

**Ausgangslage** · Vereinschat ist für SV Sissach freigegeben. Dokumente, Kampagnen und Social-Media-Werkzeuge sind vorhanden.

**Funktionsumfang** · Berechtigte Empfänger bestimmen, Nachricht oder Dokumentenserie vorbereiten, prüfen und versenden. Rückmeldungen und Zustellstatus nach Kanal anzeigen. Werbung und Beiträge mit Publikationsfreigabe planen.

**Daten und Schnittstellen** · Fachrollen begrenzen Chat, Anhänge und Verteiler. Externe Kanäle erfordern Anbieterfreigaben. Vorlagen nach Sprache wählen, Freitexte im Original erhalten.

**Ausbau · A1 Q4 KI-04 · V2** · DE/EN-Vorlagen für Begrüssung, Austritt, Beitrag, Mahnung, Spendenbestätigung, Sponsoring, Trainervertrag, GV, Protokoll, Ehrung, Materialübergabe, Elternbrief, Lager und Funktionsnachweis versionieren. Frappe Print Designer optional prüfen. KI erstellt Entwürfe, Fachrollen prüfen Vorschau und Empfängerkreis.

**Abnahme** · Ein vor Versand entzogenes Recht verhindert die Zustellung. Wiederholung versendet keine Dublette. Eine abgelehnte Textkorrektur verändert das Original nicht. Fehlende Pflichtfelder verhindern Versand. Fehlende Sprachfassung kennzeichnen und Ersatzsprache vor Versand bestätigen lassen.

**Katalog** · Chatfreigabe · Direkt- und Gruppenchat · Mitteilungen · Kampagnen · Nachrichtenkanäle · Social Media · Dokumentenablage · Dokumentenserien · Sprachen

<a id="modul-17"></a>

### 17. Vereinswissen und Schreibassistenz

**Etappe 2 · Intelligenz** — KI-04 KI-05 KI-06 KI-07

**Fachrollen** · Mitglieder, Trainer, Support

**Ausgangslage** · Chatwerkzeuge, Hilfe und Wissensverwaltung bestehen. Lokale Suche und Übersetzung sind geplant.

**Funktionsumfang** · Texte korrigieren, kürzen, umformulieren oder übersetzen. Berechtigte Reglemente, Statuten und Trainingsunterlagen lokal durchsuchen. Aus der zentralen Knowledge Base freigegebene Anleitungen vor einer Supportanfrage vorschlagen (KB-03/04). Antworten mit Fundstelle, Version und Originaltext anbieten.

**Daten und Schnittstellen** · Originaldokument und Leserecht bleiben massgebend. Lokale Einbettungen nur im freigegebenen Speicher. Keine automatische Veröffentlichung.

**Abnahme** · Namen, Zahlen, Treffpunkte und Zeitangaben bleiben erhalten. Nach Rechteentzug erscheint eine gesperrte Quelle auch über den Cache nicht mehr. Ohne Beleg folgt eine Rückfrage.

**Katalog** · Chat übersetzen · Chat korrigieren · Chat umformulieren · Chat kürzen · Chat prüfen · Hilfeassistent · Wissensverwaltung

<a id="modul-18"></a>

### 18. Mannschaftsbudget und Controlling

**Etappe 3 · Finanzen** — F1 · ERP P6/P8

**Fachrollen** · Kassier, Trainer, Revision

**Ausgangslage** · Im Stage-Pilot gibt es Kostenzuordnungen und offene Differenzen. Das allgemeine Team-Budget ist noch abzunehmen.

**Funktionsumfang** · Kostenstellen, Turnierprojekte und Zeiten zuordnen. Budget, Istwerte, Verpflichtungen, Rest und Vorjahr vergleichen. Ungeklärte Positionen separat führen. Anlagen, Abschreibung, Abgrenzung und Abschluss über ERP P8 abnehmen.

**Daten und Schnittstellen** · ERP führt Buchungen. ClubUnio zeigt berechtigte Ausschnitte und warnt vor Freigabe. Insights nur für nachgewiesene Berichtslücken einsetzen.

**Abnahme** · CHF 5’000 minus CHF 3’550 gebucht und CHF 300 offen ergibt CHF 1’150. Nach Buchung der CHF 300 bleibt der Rest gleich. Das Team sieht keine fremden Kosten.

**Katalog** · Finanzansichten und Abschluss · Budget und Kostenstellen · Abschluss · Anlagenbuchhaltung · Projektverwaltung · Zeiterfassung · Frappe Insights

<a id="modul-19"></a>

### 19. Onlinezahlungen und Spenden

**Etappe 3 · Finanzen** — Integration P1–P6 · F2

**Fachrollen** · Kassier, Zahlende, Gönner

**Ausgangslage** · Zahlungsinfrastruktur auf PROD belegt (07.12.2026). Simulation und Sandbox waren dort aus. Stripe, SumUp und Worldline Saferpay im Sandbox-Pilot auf DEV, Paket auf Stage. Payrexx als Adapter zurückgestellt, RaiseNow für Eingänge simuliert. Livebetrieb je Verein, Vertrag und Zahlart offen.

**Funktionsumfang** · Beiträge, allgemeine Rechnungen, Spenden und Buchungen je Zweck routen. TWINT und Karten je Vertrag erproben. Rückleitung, Storno, Erstattung und Klärfälle abbilden.

**Daten und Schnittstellen** · Integration führt den Providerstatus, ERP den Bankeingang. Frappe Payments und Non Profit nur für belegte Lücken prüfen. Mitgliedschaft bleibt in ClubUnio.

**Ausbau · Integration P3–P6 · F2 · SHOP-03** · Spendenkampagnen mit Ziel, Zweckbindung, Einmal- und Dauerspende, Link, QR und vertraglich freigegebenem TWINT ergänzen. Historie, Dank und Jahresbestätigung aus bestätigten Eingängen bilden. Ticketing, Shop und Reservationen nutzen dasselbe Routing. Gebühren, Erstattungen und Nettoeingang je Anbieter in ERPNext abstimmen.

**Abnahme** · Bei Abbruch bleibt die Rechnung offen. Zwei identische Meldungen zählen einmal. Ein bestätigter Providererfolg ohne Bankbeleg wird getrennt angezeigt. Wiederholte Meldung, gekündigte Dauerspende und Teilrückzahlung gegen Kampagnensaldo und Jahresbestätigung prüfen.

**Katalog** · Onlinezahlungen · Zahlungsrouting · Spendenanbieter · Frappe Payments · Non Profit

<a id="modul-20"></a>

### 20. Sponsoring und Partnerportal

**Etappe 3 · Geschäftsbetrieb** — B1 B2 · W4

**Fachrollen** · Sponsoring, Partner, Kassier

**Ausgangslage** · Sponsorenlauf und Abrechnung bestehen. Vereins-CRM, Verträge und Partnerzugänge sind Ausbau.

**Funktionsumfang** · Vom Erstkontakt über Wiedervorlage, Offerte und Vertrag zu Werbeflächen, Gegenleistungen und Rechnungen führen. Partner laden Logos hoch, prüfen Leistungsnachweise, Reichweite, Einladungen und Verlängerung.

**Daten und Schnittstellen** · Frappe CRM für Akquise prüfen, ERP für Angebote und Rechnungen nutzen. ClubUnio führt Vereinsleistungen und Publikationsrechte. Betreiberkontakte bleiben getrennt.

**Ausbau · B1 B2 · W4** · Einzel-, Spieler-, Team-, Platz- und Bandensponsoring in CRM und ERPNext abbilden. Exklusive Flächen, freie Plätze, Mehrjahresverträge, Raten und automatische Rechnungsentwürfe führen. Newsletter-Anzeigen und Website an Kanalrechte binden. Ertrag je Saison und Partner auswerten.

**Abnahme** · Partner A sieht keine Daten von B. Nach Ablauf verschwinden dynamische Anzeigen. Geplante Beiträge stoppen. Bereits verteilte Medien erscheinen auf einer Nachbearbeitungsliste. Überlappende Exklusivrechte blockieren. Jede Rate erzeugt genau einen Entwurf. Nach Ablauf verschwindet die Anzeige.

**Katalog** · Sponsorenlauf · Sponsorenabrechnung · CRM · Interessenten · CRM · Akquise · Sponsoringverträge · ERP-Portal · Frappe CRM

<a id="modul-21"></a>

### 21. Clubhaus, Kasse und Beschaffung

**Etappe 3 · Geschäftsbetrieb** — B3 · ERP P8

**Fachrollen** · Clubhausleitung, Einkauf, Kassenpersonal

**Ausgangslage** · Speisekarten und Reservationen bestehen. POS und Beschaffung sind ERP-Grundlagen ohne allgemeine Vereinsabnahme.

**Funktionsumfang** · Raum und Kapazität reservieren, Karte pflegen, Einkauf bestellen, Ware einlagern und Verkauf über eine Kassenschicht erfassen. Gutscheine, Storno, Inventurdifferenzen, Nachbestellung und Tagesabschluss abstimmen.

**Daten und Schnittstellen** · ClubUnio führt Reservation und Menü. ERPNext führt Lieferanten, Bestand, Kassenbeleg und Projektkosten. Terminal und Onlinezahlung separat abnehmen.

**Abnahme** · Ein synthetischer Turniertag stimmt vom Wareneingang bis zum Tagesbericht. Eine Retoure stellt Bestand und Umsatz richtig. Eine offene Differenz erfordert eine Begründung.

**Katalog** · Clubhausbetrieb · Raumreservationen · POS · Kassenbetrieb · POS · Abschluss · POS · Terminal und Clubhaus · Einkauf · Lagerwirtschaft · Rückverfolgbarkeit

<a id="modul-22"></a>

### 22. Website, Formulare und Anzeigen

**Etappe 3 · Kommunikation** — W1–W4 · B2 A3

**Fachrollen** · Webmaster, Redaktion, externe Gäste

**Ausgangslage** · Website-Lesezugriffe und Signage sind belegt. Geschützte Pakete 0.1.0 für WordPress, Joomla und TYPO3 (Beta) sind auf PROD ausgeliefert. Die Publikationsfreigabe je Verein und der freie Formularbau bleiben separat zu prüfen.

**Funktionsumfang** · W1 je freigegebenem Spielplan, Team, Training und Platzstatus prüfen. W2 im Pilot-CMS mit Vorschau, Farben und Filtern abnehmen. W3 erweitert die vorhandenen Pakete um Eintritt und Probetraining. W4 ergänzt Agenda und Sponsoren. Formulare für Buchung, Feedback und Bestellung vorsehen. Im Low-Code- und No-Code-Pilot «ClubUnio Studio» Helferanmeldung und Materialantrag aus geprüften Vereinsvorlagen erstellen (LC-02/03).

**Daten und Schnittstellen** · ClubUnio führt Freigaben. Frappe Web Forms und Builder vorab auf Bedarf prüfen. Einbettungen und Matchcenter verwenden nur veröffentlichte Inhalte. Externe Zahlungen über die bestehende Integration.

**Ausbau · W1–W4 · LC-02/03** · Frappe Builder als optionalen Website-Baukasten mit Vereinsvorlagen prüfen. Bestehende CMS-Pakete und dieselben freigegebenen Daten für Kalender, Tickets, Buchungen, Spenden und Partnerflächen verwenden.

**Abnahme** · Nach Widerruf entfernen Widget und Cache die Daten. Eine doppelte Reservation überschreitet keine Kapazität. Ein Verein kann weder Vorlagen eines anderen Vereins noch Finanzfreigaben ändern. Anonymes Feedback bleibt ohne Kontobezug. Installation und Update im Pilot-CMS prüfen. Vorschau und Rücknahme mit Baukasten und CMS-Pilot prüfen. Private Termine bleiben verborgen.

**Katalog** · Clubhausbildschirm · Weitere Anzeigen · Website-API Organisation · Website-API Sport · W1 · Einbettung · W2 · Pilotpaket · W3 · WordPress · W3 · Joomla · W3 · TYPO3 · W3 · Formulare · W4 · Weitere Inhalte · Freier Formularbau · Frappe Builder

<a id="modul-23"></a>

### 23. Rollenassistenten und Fachabfragen

**Etappe 3 · Intelligenz** — KI-08 KI-09

**Fachrollen** · Präsidium, Kassier, Sportleitung, Trainer, Sekretariat, Sponsoring, Clubhaus, Platzwart und Marketing

**Ausgangslage** · Assistent, OCR, Trainings- und Menüfunktionen sind dokumentiert. Bereichsübergreifende Abfragen sind auszubauen.

**Funktionsumfang** · Monatsberichte, Vorstandstraktanden, Kaderbedarf, Training, Angebote und Spielberichte vorbereiten. Belege und Menüs auslesen. Für Fragen nach freien Bussen oder Teamkosten freigegebene Leseaktionen nutzen.

**Daten und Schnittstellen** · Die Fachanwendung ermittelt Zahlen und Termine. Das Modell erläutert sie mit Stichtag. Externe Bild- und Dokumentanalyse nur bei Freigabe. Änderungen bleiben bestätigungspflichtig.

**Abnahme** · Die Antwort zu Teamkosten stimmt mit der berechtigten Finanzsicht überein. Ein Trainer erhält keine Einzelbelege fremder Teams. Kein Modell kann Zahlungen oder Publikationen auslösen.

**Katalog** · Beleganalyse · Trainingsplanung mit KI · Vereinsassistent · Speisekarte importieren · Menübilder

<a id="modul-24"></a>

### 24. Vereinsshop und Verkauf

**Etappe 4 · Geschäftsbetrieb** — B4 A3 · ERP P8

**Fachrollen** · Shopteam, Mitglieder, Lager

**Ausgangslage** · Frappe Webshop ist eine Option je Verein. SHOP-01–03 sehen zuerst DEV und danach SV Sissach als Stage-Pilot vor. Ein eigener Shop des Plattformbetreibers folgt als separate Entscheidung (SHOP-04).

**Funktionsumfang** · Fanartikel und Varianten anzeigen, Bestand reservieren, Bestellung bestätigen, abholen oder versenden und Rückgabe verarbeiten. Im Web und in der App denselben Bestellstatus anzeigen. Mitgliederpreise, Vorbestellungen, Personalisierung und Gutscheine getrennt prüfen.

**Daten und Schnittstellen** · Jede Vereins-Site führt eigene Kunden, Preise, Bestände, Belege und Zahlungszugänge. Webshop und POS stimmen Verfügbarkeit ab. Persönliche Dressausgabe bleibt getrennt. Aktivierung erst nach Abnahme von Kasse und Zahlungsweg.

**Abnahme** · Beim letzten Artikel gibt es nur eine Reservierung. Nach abgelaufener Zahlung wird er wieder frei. Rückgabe korrigiert Bestand und Beleg.

**Katalog** · Verkauf · Frappe Webshop

<a id="modul-25"></a>

### 25. Einrichtung, Support und Plattformbetrieb

**Etappe 4 · Administration** — Q1 Q2 Q3 Q4

**Fachrollen** · Plattformbetrieb, Vereinsadmin, Support

**Ausgangslage** · Einrichtungscockpit, API, Hilfebibliothek, Rollen und Betreiber-Support bestehen. ERPNext Support und die Wiki-Redaktion sind auf DEV und Stage erprobt (SUP-01/02 und KB-01/02). Das Vereinswissen für SV Sissach ist separat auf PROD belegt.

**Funktionsumfang** · Von Vereinsdaten und Design über Rollen, Importvorschau, Teams, Finanzen und App zur Abnahme führen. Fortschritt speichern. Hilfen, Support, Versand, Aufgabenwarteschlangen, Datenqualität und Anbieterfehler überwachen. SLA, Zuweisung, Dashboard und DE/EN-Vorlagen mit einem eskalierten Fall abnehmen (SUP-03/04). Low-Code und No-Code zuerst für internes Onboarding erproben (LC-01). FR und IT vorbereiten.

**Daten und Schnittstellen** · API und Frappe-Werkzeuge nur im nötigen Umfang verwenden. ERPNext Issues für den Betreiber nutzen, Frappe Helpdesk zurückstellen. Drive, Print Designer, Raven, Telefonie und Datenaustausch auf Überschneidungen prüfen. Technische Kontrollen ab Etappe 1.

**Ausbau · Q1 Q3 · LC-01** · Einrichtungsprofile Einfach, Standard und Erweitert anbieten. Für regelmässige Verbandsmeldungen eine zusätzliche Ansicht mit Modul 28 anbieten. Profile steuern Navigation und Hilfen.

**Abnahme** · Nur die freigegebene Antwort erreicht den richtigen Verein, auch nach erneutem Abruf. Ein abgebrochener Import lässt sich ohne Dubletten fortsetzen. Ein Verein wird mit Dateien, Rollen und ERP isoliert wiederhergestellt. Ein älterer App-Client bleibt funktionsfähig. Beim Profilwechsel bleiben Rechte, Daten und laufende Aufgaben unverändert.

**Katalog** · Vereinsdesign · Hilfebibliothek · Support · Dateischutz · Webschutz · Eigene API · Vereinsverwaltung der Plattform · Einführung und Migration · E-Mail-Einrichtung · Betriebsüberwachung · ERPNext-CRM des Betreibers · ERPNext-Support des Betreibers · Kundendienst · Kommunikation und Telefonie · Massenvorgänge und Hilfswerkzeuge · Integrationen und EDI · Frappe Framework · Ausgaben und Automatisierung · Frappe Helpdesk · Frappe Drive · Print Designer · Raven

<a id="modul-26"></a>

### 26. Ausbildung, Personal und Sonderbedarf

**Etappe 4 · Geschäftsbetrieb** — B4 Q4

**Fachrollen** · Ausbildungsverantwortliche, Personalstelle, Vorstand

**Ausgangslage** · Optionale Frappe-Apps und ERP-Fachmodule. Keine generelle Einführung beschlossen.

**Funktionsumfang** · Frappe Wiki für die zentrale Knowledge Base bereits mit Modul 25 prüfen. Öffentliche Hilfe, Vereinswissen und internes Betriebshandbuch getrennt freigeben (KB-01–03). Learning für Trainerkurse erproben. Kursabschluss mit Qualifikation verbinden. HR für Angestellte separat prüfen. Education, Produktion, Fremdfertigung, Qualität und Lending bleiben auf dokumentierten Bedarf beschränkt.

**Daten und Schnittstellen** · Für jede Option zuerst Bedarf, Datenverantwortung, Lizenz, Versionsverträglichkeit, Betriebskosten und Rückbau klären. Lohn, Freiwilligenstunden und sportliche Beurteilungen strikt trennen.

**Ausbau · B4 · S1 · VA-02** · Kursbescheinigungen und Zertifikate mit Aussteller, Gültigkeit und Verlängerung an das gemeinsame Nachweisregister übergeben.

**Abnahme** · Pilotkurs mit Ablaufdatum und Erinnerungsfrist durchspielen. Personalakten bleiben dem Trainerzugang entzogen. Für jede weitere Option gibt es einen begründeten Einsatz- oder Verzichtsentscheid. Eine Teilnahme allein erzeugt keine bestätigte Verbandslizenz.

**Katalog** · Produktion · Fremdfertigung · Qualitätsmanagement · Frappe HR · Personal · Frappe HR · Lohn · Frappe Learning · Frappe Education · Frappe Wiki · Frappe Lending

<a id="modul-27"></a>

### 27. Jugend+Sport und Nationale Datenbank Sport (NDS)

**Etappe 2 · Sport** — JS-01 bis JS-12

**Fachrollen** · J+S-Coach, Leitende, Geschäftsstelle und Kassier

**Ausgangslage** · Geplant. Vorhandene Dossiers, Saisonplanung, Trainings, SFV-Spiele und Präsenzlisten bilden die Grundlage. Die NDS-Anbindung ist nicht freigegeben.

**Funktionsumfang** · Der Coach ordnet Kurse und Lager zu, prüft die bestätigte Teilnahme und bereitet die NDS-Dateien vor. CSV für Jugend- und Kaderbildung ist unabhängig von einer Partnerschaft möglich. JS-01 bis JS-08 bilden den Kern in Etappe 2. JS-09 und JS-10 folgen nach fachlicher Abnahme. JS-12 bleibt gesperrt.

**Schnittstellen und Datenhoheit** · Das BASPO empfiehlt Mobile NDS oder die direkte Erfassung. Bei externer Administration nur ein führendes System verwenden. Der Aktivitätenimport ersetzt im Kurs Aktivitäten samt Anwesenheiten. Der AWK-Import ersetzt Anwesenheiten. Personenimport kann Adressen überschreiben. Erst nach Abschluss vollständig geprüfte Daten übertragen. Ein lokaler Versionsvergleich zeigt keine zwischenzeitlichen NDS-Änderungen.

| Paket | Funktion | Umfang und Grenze |
| --- | --- | --- |
| JS-01 | Personen und Identifikation | Dossier und U18-Zuordnung aus M1/M2 nutzen. NDS-Personennummer getrennt von Mitgliedsnummer, AHV und PEID führen. Vorhandene Felder zuerst prüfen. Unklare Dubletten sperren. Eine Dossierberechtigung allein erlaubt keinen AHV-Sammelexport. |
| JS-02 | Angebote, Kurse und Lager | Angebots- und Kurs- oder Lagernummer, Sportart, Nutzergruppe, Zeitraum, Teams, Teilnehmende und J+S-Coach mit der Saison verbinden. Je Angebot festhalten, ob NDS oder ClubUnio die Aktivitäten führt. Bei NDS-Führung keinen ersetzenden Aktivitätsexport anbieten. |
| JS-03 | Leitende und Anerkennungen | Bestehende Vereinsfunktionen und S1 um Anerkennungen, Gültigkeit, Weiterbildung und Nachweise ergänzen. Fehlende oder ablaufende Qualifikationen melden. Leiterfunktion und Beitragsberechtigung in der NDS prüfen lassen. |
| JS-04 | Aktivitäten aus der Sportplanung | Trainings, Trainingstage und Wettkämpfe aus S1/S2 vorschlagen. SFV-Verschiebungen und Absagen berücksichtigen. Datum, Zeit, Dauer, Ort und Fokus je Typ, Sportart und Nutzergruppe prüfen. Spielplan allein belegt keine Durchführung. |
| JS-05 | Anwesenheitskontrolle (AWK) | Trainer bestätigen effektive Präsenz von Teilnehmenden und Leitenden in der bestehenden App. Zusagen, Absenzen und fehlende Antworten getrennt führen. Vor AWK NDS-Personennummer, Funktion, Aktivität und vollständige Zuordnung prüfen. Lagertage gesondert behandeln. |
| JS-06 | CSV-Dateien nach BASPO-Vorlage | Vorlagen versionieren, Kopfzeilen und Spaltenfolge unverändert übernehmen. Personen als UTF-8 und gemäss aktuellem Merkblatt höchstens 200 pro Datei. Bei neu zur Organisation kommenden Personen AHV oder PEID und Geburtsdatum prüfen. Aktivitäten nur für unterstützte Kurse exportieren. AWK für Kurs oder Lager erst nach bestätigtem NDS-Bestand. Personenimport Kaderbildung als separates Format führen. |
| JS-07 | Export und Abschluss | Zum Abschluss vollständig prüfen, letzte Exportversion vergleichen, betroffene Daten und Überschreibungswarnung anzeigen. J+S-Coach bestätigt Freigabe, Upload und Ergebnis getrennt. Kurzzeitig geschützter Download, Protokoll ohne Personeninhalte. Änderungen entwerten die Freigabe. Nacharbeiten wie Lagertage ohne J+S-Aktivitäten in der NDS dokumentieren. |
| JS-08 | J+S-Cockpit | V1 zeigt aktive Kurse, Teilnehmende, Leitende, auslaufende Anerkennungen, fehlende Nummern, ungeklärte Präsenzen und exportbereite Kurse. Berechtigte gelangen zur gefilterten Prüfliste. Erinnerungen je Fall nur einmal auslösen. |
| JS-09 | Förderbeiträge und ERPNext | Erst nach fachlicher Prüfung der gültigen Regeln eine versionierte, unverbindliche Prognose je Kurs, Mannschaft und Saison erstellen. Zusprache, Eingang und Differenz separat führen. F1/F2 nutzen bestehende Kostenstellen, Budgets und CAMT im ERP. Prognosen erzeugen keine Buchung. |
| JS-10 | Reglementshilfe | KI-05/06 für freigegebene J+S-Reglemente und anonymisierte Fehlercodes verwenden. Antwort mit Version und Fundstelle oder Rückfrage. FLOW-10 darf anonyme Prüfhinweise zu fehlenden Präsenzen, Leiterfristen und Kursabschluss erläutern. Keine Personendossiers, AHV, PEID oder Exportdateien ans Modell. Validierung und Berechnung bleiben regelbasiert. |
| JS-11 | Partnerschaft und Zugang | BASPO, Ticket JS-106084 vom 28.12.2026. Die Standard-API liefert ausschliesslich Daten aus der NDS zur Kaderbildung für J+S- und esa-Partnerorganisationen mit gültigem Vertrag. Rückfragen zu direkter Partnerschaft, Dienstleisterrolle, Vereinsautorisierung, künftiger Jugendausbildung und Pilotprojekten versandt. Antwort darauf ausstehend. |
| JS-12 | NDS-Export zur Kaderbildung | Nur optionaler Lesezugriff auf die Kaderbildung nach schriftlicher Zulassung, gültigem Vertrag und geklärtem Mandat. Umfang, Widerruf und Wiederholung in der Abnahmeumgebung testen. Keine API für Jugendausbildung und keine Schreibzugriffe auf die NDS. Der Coach lädt die offiziellen CSV-Dateien manuell in der NDS hoch. |

**Abnahme** · Synthetischer Kurs mit 201 Personen ergibt zwei Personendateien. Eine verschobene Einheit bleibt einmal enthalten, eine abgesagte entfällt. Eine Zusage zählt nicht als Präsenz. Fehlende Leitende oder NDS-Nummern blockieren die AWK. Bei einem Lager ohne eigene Aktivitätsdatei den NDS-Bestand bestätigen. Nach Rollenentzug ist der Download gesperrt. Ohne Vertrag erfolgt kein API-Aufruf. Auch mit Testmandat bleiben Jugendausbildung und Schreiben gesperrt.

[Anfrage zur Partnerschaft und Entscheidungsweg](CLUBUNIO-JS-BASPO-ANFRAGE.md) · [BASPO-Vorlagen und Importregeln](https://www.jugendundsport.ch/de/datenimport) · [Bestehender AHV-Zugriff](CLUBUNIO-MEMBER-AHV-20261203.md) · [Präsenzdaten](CLUBUNIO-MOBILE-PLANNING-STATISTICS.md)

<a id="modul-28"></a>

### 28. Verbandsanbindungen, Lizenzen und Qualifikationen

**Etappe 2 · Sport** — VA-01 bis VA-06

**Fachrollen** · Geschäftsstelle, Sportleitung, Kassier und mandatierte Partner

**Ausgangslage** · Geplanter Ausbau der Vereinsfunktionen, SFV-Anbindung und Partnerzugänge.

**Funktionsumfang** · Ein Verein verwaltet seine Verbandsbeziehungen, prüft die Spielberechtigung und reicht Meldungen ein. VA-01 bis VA-04 in Etappe 2, VA-05/06 mit Finanzen und Partnerportal in Etappe 3.

**Daten und Schnittstellen** · ClubUnio führt das Dossier. Der Aussteller bestätigt die Lizenz. Datenübernahme nur mit zulässigem Format und Mandat. J+S bleibt in Modul 27.

| Paket | Funktion | Umfang und Grenzen |
| --- | --- | --- |
| VA-01 | Partner und Mandat | V3 M1 B1 · Verein, Regional- oder Landesverband und Partner mit externer Kennung verbinden. Funktionen, Delegierte, Laufzeit, Zweck, Datenfelder und Widerruf je Beziehung festlegen. Eine Hierarchie vererbt keine Rechte. |
| VA-02 | Lizenzen und Qualifikationen | S1 M1 JS-03 · Ein gemeinsames Register für Spieler- und Trainerlizenzen, Diplome, Anerkennungen und Weiterbildung mit Quelle, Beleg, Gültigkeit und Prüfstatus nutzen. Module 10, 26 und 27 referenzieren denselben Nachweis. |
| VA-03 | Fristen und Verlängerung | V1 A2 KI-04 · Ablauf etwa 60 Tage vorher melden, fehlende Belege anfordern und Verlängerung verfolgen. KI darf einen Erinnerungstext entwerfen. Nur bestätigte Entscheide ändern die Spielberechtigung. |
| VA-04 | Meldungen und Spielpläne | S2 S3 A2 · Bestehende SFV-Spielpläne nutzen. Meldelisten, Resultate und Mutationen mit Vorschau, Differenzen und Quittung je Verband über freigegebene Formate oder Schnittstellen austauschen. Unklare Zuordnungen zur Prüfung vorlegen. |
| VA-05 | Beiträge und Abrechnung | F1 F2 · Mitgliedschaft, Saison, Lizenzgebühren und Verbandsbeiträge je Team abstimmen. Eingangsrechnung und Kostenstelle in ERPNext zuordnen. Rechnungsentwürfe für zulässige Weiterbelastungen separat freigeben. |
| VA-06 | Partneraustausch | B1 A1 V3 · Freigegebene Dokumente, Nachrichten und aggregierte Saisonberichte über das Partnerportal teilen. Frappe Insights optional prüfen. Kleine Gruppen vor Rückschlüssen schützen. Freigaben protokollieren und befristen. |

**Abnahme** · Zwei Vereine mit demselben Verband testen. Eine wiederholte Meldung erzeugt keine zweite Gebühr. Nach Widerruf scheitern auch alte Links und wartende Aufträge. Eine Spielverschiebung aktualisiert genau einen Termin.

<a id="modul-29"></a>

### 29. ClubUnio Automation mit Frappe Flow

**Etappe 3 · Intelligenz** — FLOW-01 bis FLOW-12

**Fachrollen** · Prozessverantwortliche im Verein, Fachprüfer, Plattformbetrieb und KI-Verantwortliche

**Ausgangslage** · Geplanter Pilot auf Basis der Module 7, 17, 23 und 25. Eine installierte ERPNext-Site belegt keine aktive Agentenfunktion.

**Funktionsumfang** · Vereine wählen Vorlagen, simulieren einen Ablauf und sehen ausstehende Entscheide, Fehler und Kosten. Ein Ablauf bleibt bei fehlender KI manuell bearbeitbar.

**Daten und Schnittstellen** · Feste Regeln mit Automation Flow prüfen, Genehmigungen mit ERPNext Workflows. Frappe Flow unterstützt ausgewählte KI-Aufgaben. Ein Trigger ersetzt keine Bestätigung. ClubUnio prüft die Freigabe vor Versand, externem Zugriff oder verbindlicher Änderung.

| Paket | Funktion | Umfang und Grenzen |
| --- | --- | --- |
| FLOW-01 | Bestand prüfen | Etappe 1 · KI-01 LC-01. Je Site Frappe-Version, Verfügbarkeit von Frappe Flow (Beta), Automation Flow, ERPNext Workflows und gemeinsamem Flow-Server erfassen. Isolation und Neustart prüfen. Bei fehlender Unterstützung den manuellen Weg erhalten. |
| FLOW-02 | Lokaler DEV-Pilot | Etappe 1 · KI-02/03. Ollama über kompatiblen Endpunkt mit synthetischen DE/EN-Fällen testen. Werkzeugwahl, Argumente, Kontextgrenzen und Abbruch je Modell messen. Modelle ohne Werkzeugnachweis nur für Text verwenden. |
| FLOW-03 | Hybride KI | Etappe 1 · KI-01/06/07. Bestehendes ClubUnio-Gateway erzwingen. Ollama lokal, OpenAI nur für ausdrücklich erlaubte Aufgaben, Datenklassen und Vereine mit Budget. Lokalmodus umfasst Hilfsmodelle und Suche. Bei Ausfall stoppen, kein automatischer externer Ersatz. |
| FLOW-04 | Mandanten und Rollen | Etappe 1 · V3 Q2 KB-03/04. Quellen vor Abruf nach Verein und Rolle filtern. Keine ungeprüften Wissensbestände an Agenten geben. Zeitaufträge mit minimalen Dienstrechten ausführen. Entzug bei jedem Schritt erneut prüfen. |
| FLOW-05 | Kontrollierte Werkzeuge | Etappe 1 · KI-08/09. Nur benannte ClubUnio-API-Aktionen mit validierten Parametern, Mandat und eindeutiger Vorgangs-ID zulassen. Keine freien Schreibwerkzeuge. Vorschlag und Ausführung trennen. Jede Änderung am Entwurf entwertet die Freigabe. |
| FLOW-06 | Finanzen und Rechnungen | Etappe 2 · F1 F2 M3. Fehlende Belege und Abweichungen erklären, Beitragsrechnung entwerfen, bei Budgetüberschreitung zweite Freigabe verlangen. ERPNext rechnet und gleicht CAMT ab. Keine autonome Buchung oder Zahlung. |
| FLOW-07 | Visueller Editor | Etappe 2 · LC-01–03. In ClubUnio Studio Auslöser, Zeitplan, Bedingungen, Rollen, mehrstufige Freigaben, Fristen und Fehlerpfad konfigurieren. Vor Veröffentlichung simulieren, Version speichern und Rückkehr zur Vorversion testen. |
| FLOW-08 | Vereinsvorlagen | Etappe 2 · M1–M3 V2 V3. Aufnahme mit Begrüssungs- und Beitragsentwurf, Austritt mit Materialrückgabe und Rechteprüfung sowie überfällige Beschlüsse mit Wiedervorlage abbilden. Vorlagen je Verein kopieren und pausieren. |
| FLOW-09 | Partner und Beschaffung | Etappe 3 · B1–B3 ERP P8. Sponsorvertrag 90 Tage vor Ende vorlegen. Bei Mindestbestand im Clubhaus Bestellvorschlag aus Lager und offenen Bestellungen bilden. Einkauf und Partnerkontakt bleiben Freigabeschritte. |
| FLOW-10 | Sport, Vorstand und J+S | Etappe 3 · S1–S3 V2 VA-03 JS-07/10. Bei Spielverschiebung Platz, Bus und Kamera prüfen, bei Lizenzablauf erinnern und offene Beschlüsse zusammenfassen. Beim Kursabschluss regelbasierte Exportprüfung anstossen. Nur anonymisierte Fehler erklären, keine NDS-Übertragung. |
| FLOW-11 | Betrieb und Qualität | Ab Etappe 1 · KI-07 Q2. Laufprotokoll ohne Personendaten mit Vorlage, Version, Ergebnis, Freigabe, Laufzeit, Kosten und Fehlergrund führen. Korrekturquote, p95-Laufzeit und Budget je Verein überwachen. Versuche begrenzen und Notstopp testen. |
| FLOW-12 | Pilot und Freigabe | Etappe 3, Ausbau in 4 · KI-10 Q2 Q3. Nach DEV zwei isolierte Stage-Vereine, manipulierte Eingaben, Ausfall, Wiederanlauf und Doppelereignis prüfen. Verantwortliche nehmen jeden Ablauf separat ab. PROD erst nach eigenem Release-Gate mit dokumentiertem Rückweg. |

**Abnahme** · Ein doppeltes Ereignis erzeugt einen Entwurf. Rollenentzug vor Ausführung sperrt die Aktion. Bei Ollama-Ausfall im Lokalmodus entstehen null externe KI-Aufrufe. Notstopp blockiert wartende Schritte. Nach Neustart bleibt eine erledigte Aktion erledigt.

## Entscheidungspunkte für Ollama und OpenAI

| Paket | Schwerpunkt | Prüfung |
| --- | --- | --- |
| KI-01–03 | Gateway und Labor | OpenAI-Bestand und Ollama über denselben Aufgabenvertrag prüfen. Qwen 3.5, Gemma 4 und TranslateGemma mit synthetischen DE/EN-Fällen vergleichen. Kontexte, Parallelzugriffe, Kaltstart und Ausfälle messen. Keine öffentliche Labor-API. |
| KI-04–05 | Text und Wissen | Lokale Entwürfe und Suche mit Quellenangaben getrennt erproben. Keine Übertragung gesperrter Inhalte. Original und manuelle Eingabe bleiben verfügbar. |
| KI-06–07 | Freigabe und Kosten | Vor Vereinsverkehr Modus, Fachrecht, Budget und Notstopp durchsetzen. Im Modus nur lokal auch bei Ausfall null externe KI-Aufrufe nachweisen. Qualität, Korrekturen, 95. Perzentil der Laufzeit und Kosten je brauchbarem Ergebnis messen. 70–80 % lokal ist eine Prüfhypothese. |
| KI-08–09 | Fachabfragen | Nur definierte Werkzeuge mit Vereins- und Rollenprüfung einsetzen. Fachsysteme rechnen. Nutzer bestätigen Änderungen im zuständigen Modul. Keine selbstständigen Zahlungen. |
| KI-10 | Betriebsentscheid | Private, Hybrid und Premium als Optionen vergleichen. Erst nach Lasttest, Ausfallprobe, Löschtest sowie Nachweis von Datenwegen und Betriebskosten über einen separaten Server entscheiden. |

## Gemeinsame Abnahme

Jede Freigabe braucht einen Prüffall für berechtigte und gesperrte Rollen, zwei getrennte Vereine, DE/EN, Fehlerbehandlung und Wiederholung. Für Oberflächen zusätzlich Desktop, Mobilgerät, Tastatur, Fokus und Screenreader prüfen. Ladezeit und Bedienaufwand vor und nach der Änderung vergleichen. Ergebnis, Rückweg und offene Grenzen im Katalog und im Migrationsplan dokumentieren.

## Nachweise

[Fairgate · Sponsoring](https://fairgate.ch/sponsorenverwaltung/) · [Reservationen](https://fairgate.ch/availio/) · [Finanzen](https://fairgate.ch/finanzen/) · [Kurse und Events](https://fairgate.ch/kurs-und-eventmodul/) · [Verbände](https://fairgate.ch/verbandslosung/) · [ClubDesk · Kalender](https://www.clubdesk.ch/de/vereinskalender) · [Rechnungen](https://www.clubdesk.ch/de/rechnungen-und-vereinsbuchhaltung) · [PROD-Zahlungsinfrastruktur](CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md) · [Frappe Flow](https://docs.frappe.io/framework/flow/introduction) · [Modellwahl](https://docs.frappe.io/framework/flow/setup) · [Berechtigungen](https://docs.frappe.io/framework/flow/permissions) · [Automation Flow](https://docs.frappe.io/framework/automations) · [ERPNext Workflows](https://docs.frappe.io/erpnext/workflows)

- [Arbeits- und Migrationsplan](CLUBUNIO-ROADMAP.md)
- [Funktionskatalog](CLUBUNIO-FUNKTIONSKATALOG.md)
- [ERPNext-Einstieg auf Stage](erpnext-stage-home.md)
- [Anbieter und Zahlungen](CLUBUNIO-INTEGRATION-PLATFORM-PLAN.md)
- [KI-Plattform](CLUBUNIO-AI-PLATFORM-20261210.md)
- [Saisonplanung](CLUBUNIO-SEASON-PLANNING.md)
- [Mobile App](CLUBUNIO-MOBILE.md)
- [Einführung](CLUBUNIO-PLATFORM-ONBOARDING.md)
- [PROD-Release](CLUBUNIO-PROD-RELEASE-GATE.md)

Lokale Ergänzungen im Projektordner deploy sind CLUBUNIO-ERPNEXT-STAGE-PILOT.md und CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md. Sie sind im geprüften Git-Stand nicht versioniert.
