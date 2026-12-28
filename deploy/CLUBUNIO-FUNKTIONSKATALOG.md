# ClubUnio · Funktionskatalog und Vergleich mit CluFo, Fairgate und ClubDesk

28.12.2026 · 29 Module · 256 Einträge · 4 Anbieter

[Filteransicht](CLUBUNIO-FUNKTIONSKATALOG.html) · [Vergleich](#vergleich) · [Produktroadmap](CLUBUNIO-PRODUKTROADMAP.md) · [Arbeitspakete](CLUBUNIO-ROADMAP.md)

Bei ClubUnio sind die Zahlungsinfrastruktur und die CMS-Pakete ausgeliefert. Reale Zahlungen und aktive Vereinspublikationen benötigen eigene Nachweise. Die ERP-Verwaltung ist produktiv verfügbar, die Vereinsbuchhaltung bleibt im Pilot. Modul 27 folgt dem manuellen CSV-Weg. Module 28 und 29 beschreiben geplante Erweiterungen.

## Stand je Modul

Ein Eintrag beschreibt einen abgegrenzten Umfang. Ein produktiver Teil macht das ganze Modul noch nicht produktiv. Die 182 bisherigen Einträge bleiben enthalten. Hinzu kommen 74 Nachweise, Teilabläufe und geplante Erweiterungen. Die Zahlen sind kein Fertigstellungsgrad.

| Modul | Einträge | Kurzbefund |
| --- | --- | --- |
| 01 · [Identität und Vereinsrechte](#modul-1) | 7 | SSO, MFA und persönliche Konten produktiv. Übergaben im Ausbau. |
| 02 · [Mitgliederdossier und Datenqualität](#modul-2) | 7 | Dossier, Dublettenprüfung und Änderungsabläufe umgesetzt. |
| 03 · [Cockpit und Geschäftsstelle](#modul-3) | 8 | Aufgaben und Suche vorhanden. Mobiles Menü produktiv. |
| 04 · [Vereinsbuchhaltung und Anbieterwechsel](#modul-4) | 17 | bexio-Anbindung vorhanden. ERPNext-Buchhaltung für Vereine im Pilot. |
| 05 · [Beiträge, Rechnungen und CAMT](#modul-5) | 13 | QR-Rechnungen vorhanden. CAMT.053 über ERPNext in DEV geprüft. eBill geplant. |
| 06 · [Spesen und Belegfreigabe](#modul-6) | 4 | Mobile Belege, Schiedsrichter- und Dressabrechnung produktiv. |
| 07 · [KI-Steuerung und Modellvergleich](#modul-7) | 9 | OpenAI und 13 Berechtigungsbereiche dokumentiert. Ollama im Labor. |
| 08 · [Aufnahme, Familie und Austritt](#modul-8) | 7 | Persönliche U18- und Vertretungszugänge produktiv. |
| 09 · [Vorstand und Generalversammlung](#modul-9) | 3 | Aufgaben und Dokumente vorhanden. Sitzung bis Beschlusskontrolle geplant. |
| 10 · [Kader, Ausbildung und Saisonwechsel](#modul-10) | 5 | Saisonassistent, Teams und Trainingspläne umgesetzt. |
| 11 · [Spielbetrieb und Auswärtsfahrten](#modul-11) | 9 | SFV-Spiele, Terminänderungen, Busse und Veo-Kameraplanung verbunden. |
| 12 · [Anlagen, Fahrzeuge und Schlüssel](#modul-12) | 8 | Belegung, Bus und Schlüsselbox vorhanden. Öffentliche Tarife geplant. |
| 13 · [Material und Dressverwaltung](#modul-13) | 4 | Dressausgabe, Rücknahme und Inventur umgesetzt. |
| 14 · [Anlässe und Helferkonto](#modul-14) | 5 | Teilnahme vorhanden, QR-Anwesenheit im Pilot. Schichtbörse und Ticketverkauf geplant. |
| 15 · [Mobile App und Vereinsausweis](#modul-15) | 5 | Vereins-App für SV Sissach produktiv. Wallet und ICS vorhanden. Abos geplant. |
| 16 · [Chat, Kampagnen und Dokumente](#modul-16) | 10 | Chat für SV Sissach produktiv. Serien, Kampagnen und Social Media vorhanden. |
| 17 · [Vereinswissen und Schreibassistenz](#modul-17) | 11 | Vereinswissen und Chatassistenz produktiv im freigegebenen Umfang. |
| 18 · [Mannschaftsbudget und Controlling](#modul-18) | 8 | Kostenzuordnung im Pilot. Teambudget und Abschluss offen. |
| 19 · [Onlinezahlungen und Spenden](#modul-19) | 7 | Infrastruktur produktiv, Checkout im Test. Spendenkampagnen geplant. |
| 20 · [Sponsoring und Partnerportal](#modul-20) | 8 | Sponsorenlauf vorhanden. Vertrags- und Partnerportal geplant. |
| 21 · [Clubhaus, Kasse und Beschaffung](#modul-21) | 9 | Speisekarte und Raumreservation vorhanden. ERPNext-POS und Einkauf als Basis. |
| 22 · [Website, Formulare und Anzeigen](#modul-22) | 14 | WordPress und Joomla ausgeliefert, TYPO3 als Beta. Freier Editor offen. |
| 23 · [Rollenassistenten und Fachabfragen](#modul-23) | 7 | Vereinsassistent, Beleganalyse und Menüfunktionen. Rollenübergreifende Werkzeuge geplant. |
| 24 · [Vereinsshop und Verkauf](#modul-24) | 4 | ERP-Verkauf als Basis. Webshop-Pilot geplant. |
| 25 · [Einrichtung, Support und Plattformbetrieb](#modul-25) | 27 | Persönliche Offerte, Support und Hilfe. Eskalation im Pilot. |
| 26 · [Ausbildung, Personal und Sonderbedarf](#modul-26) | 10 | Frappe Learning und HR als Optionen. Anerkennungsprozess geplant. |
| 27 · [Jugend+Sport und Nationale Datenbank Sport (NDS)](#modul-27) | 12 | Präsenzlisten vorhanden. CSV geplant, API-Zugang gesperrt. |
| 28 · [Verbandsanbindungen, Lizenzen und Qualifikationen](#modul-28) | 6 | Verbandsdatenabgleich vorhanden. Mandate und Lizenzregister geplant. |
| 29 · [ClubUnio Automation mit Frappe Flow](#modul-29) | 12 | Einzelne Freigaben vorhanden. Frappe Flow und hybride KI geplant. |

## Leseschlüssel

Grundlage sind die Produktroadmap f6c81911, die verlinkten Releasebelege bis 27.12., der lokale Stage-Bericht und die BASPO-Auskunft vom 28.12.2026. Belege aus anderen Git-Ständen sind mit festem Commit verknüpft. Lokale Belege sind nur im Projektordner lesbar. Keine neue Liveprüfung der Instanzen.

| Stand | Anzahl | Bedeutung |
| --- | --- | --- |
| PROD | 44 | Release für mindestens einen Verein oder eine technische Komponente belegt. Die Grenze steht beim Eintrag. |
| Umgesetzt | 72 | Implementierung oder Teilablauf dokumentiert. Aktivierung je Verein nicht bestätigt. |
| Test / Pilot | 14 | DEV, Stage, Labor oder Sandbox. Kein allgemeiner Vereinsbetrieb. |
| Betreiber | 11 | Plattformbetrieb oder internes ERP. Keine Vereinsfunktion aus diesem Nachweis ableiten. |
| Geplant | 67 | Arbeitspaket vorhanden. Umsetzung oder Abnahme steht aus. |
| ERP-Basis | 29 | ERPNext 16 oder Frappe stellt die Basis bereit. Vereinsablauf nicht abgenommen. |
| Zusatz-App | 15 | Separate App oder Option. Installation und Freigabe je Verein offen. |
| Unbelegt | 2 | Durchgängiger Ablauf in den geprüften Unterlagen nicht belegt. |
| In Klärung | 1 | Anfrage beantwortet, weitere Zulassung offen. |
| Gesperrt | 1 | Keine Freigabe für diese Anbindung. |

<a id="vergleich"></a>

## Vergleich der 29 Module

Die ClubUnio-Spalte zeigt Bestand und Ausbau getrennt. Die anderen Spalten beruhen auf öffentlichen Anbieterangaben ohne angemeldeten Produkttest. «Offen» bedeutet, dass der konkrete Ablauf in den geprüften Quellen nicht ausreichend beschrieben ist. Die Kürzel verlinken die jeweilige Anbieterquelle. Ähnliche Funktionen können unterschiedliche Pakete voraussetzen.

| Modul und Vergleichsfall | ClubUnio | CluFo | Fairgate | ClubDesk |
| --- | --- | --- | --- | --- |
| 01 · [Rechte und Anmeldung](CLUBUNIO-PRODUKTROADMAP.md#modul-1) | SSO, MFA und persönliche Konten produktiv. Übergaben im Ausbau. | Rollen ab Base [C](https://clufo.ch/) | Gemeinsame Kontakte mehrerer Ebenen, MFA offen [F5](https://fairgate.ch/verbandslosung/) | Mitgliederverwaltung, MFA offen [D5](https://www.clubdesk.ch/de/mitgliederverwaltung) |
| 02 · [Mitgliederdaten](CLUBUNIO-PRODUKTROADMAP.md#modul-2) | Dossier, Dublettenprüfung und Änderungsabläufe umgesetzt. | Onlineaufnahme und Familien [C](https://clufo.ch/) | Kontakte und Mitglieder [F](https://fairgate.ch/angebot/) | Mitglieder und Gruppen [D5](https://www.clubdesk.ch/de/mitgliederverwaltung) |
| 03 · [Geschäftsstelle](CLUBUNIO-PRODUKTROADMAP.md#modul-3) | Aufgaben und Suche vorhanden. Mobiles Menü produktiv. | Übersicht offener Beträge und Budget [C](https://clufo.ch/) | Kontaktverwaltung und Serienbriefe [F](https://fairgate.ch/angebot/) | Vorlagen für Vereinsarbeit [D3](https://www.clubdesk.ch/de/news/release-5) |
| 04 · [Buchhaltung](CLUBUNIO-PRODUKTROADMAP.md#modul-4) | bexio-Anbindung vorhanden. ERPNext-Buchhaltung für Vereine im Pilot. | Buchhaltung, Bankimport und Abschluss ab Starter [C](https://clufo.ch/) | Bilanz, Kostenstellen und Abacus-/Infoniqa-Export [F1](https://fairgate.ch/finanzen/) | Integrierte Buchhaltung mit automatischen Buchungen [D1](https://www.clubdesk.ch/de/rechnungen-und-vereinsbuchhaltung) |
| 05 · [QR, CAMT und eBill](CLUBUNIO-PRODUKTROADMAP.md#modul-5) | QR-Rechnungen vorhanden. CAMT.053 über ERPNext in DEV geprüft. eBill geplant. | QR und CAMT [C](https://clufo.ch/) | QR, CAMT.052/.053/.054 und eBill [F1](https://fairgate.ch/finanzen/) | CSV- und CAMT-Import [D1](https://www.clubdesk.ch/de/rechnungen-und-vereinsbuchhaltung) |
| 06 · [Spesen](CLUBUNIO-PRODUKTROADMAP.md#modul-6) | Mobile Belege, Schiedsrichter- und Dressabrechnung produktiv. | Offen | Gutschriften und Helferstunden, Sportprüfung offen [F1](https://fairgate.ch/finanzen/) | Bankausgänge buchbar, Spesenfreigabe offen [D1](https://www.clubdesk.ch/de/rechnungen-und-vereinsbuchhaltung) |
| 07 · [KI-Steuerung](CLUBUNIO-PRODUKTROADMAP.md#modul-7) | OpenAI und 13 Berechtigungsbereiche dokumentiert. Ollama im Labor. | KI-Paket mit Schweizer Hosting laut Anbieter [C](https://clufo.ch/) | Offen | Offen |
| 08 · [Familien und Aufnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-8) | Persönliche U18- und Vertretungszugänge produktiv. | Elternprofile und Aufnahmeprozess [C](https://clufo.ch/) | Kontakte, Familienrechte offen [F](https://fairgate.ch/angebot/) | Beitrittsformular mit Mitgliederdaten [D4](https://www.clubdesk.ch/de/vereinshomepage-erstellen) |
| 09 · [Vorstand und GV](CLUBUNIO-PRODUKTROADMAP.md#modul-9) | Aufgaben und Dokumente vorhanden. Sitzung bis Beschlusskontrolle geplant. | Freigaben ab Base, GV-Ablauf offen [C](https://clufo.ch/) | Serienbriefe, Beschlusskontrolle offen [F](https://fairgate.ch/angebot/) | Protokollvorlagen [D3](https://www.clubdesk.ch/de/news/release-5) |
| 10 · [Saison und Kader](CLUBUNIO-PRODUKTROADMAP.md#modul-10) | Saisonassistent, Teams und Trainingspläne umgesetzt. | Saisonassistent ab Smart [C](https://clufo.ch/) | Urkunden und Lizenzen [F](https://fairgate.ch/angebot/) | Gruppentermine und Trainings [D2](https://www.clubdesk.ch/de/vereinskalender) |
| 11 · [Spiele und Fahrten](CLUBUNIO-PRODUKTROADMAP.md#modul-11) | SFV-Spiele, Terminänderungen, Busse und Veo-Kameraplanung verbunden. | Spiele, Verbandsanbindung auf Anfrage [C](https://clufo.ch/) | STV-Schnittstelle, SFV-Ablauf offen [F](https://fairgate.ch/angebot/) | Trainings und Spieltermine, SFV-Ablauf offen [D2](https://www.clubdesk.ch/de/vereinskalender) |
| 12 · [Infrastruktur](CLUBUNIO-PRODUKTROADMAP.md#modul-12) | Belegung, Bus und Schlüsselbox vorhanden. Öffentliche Tarife geplant. | Platz- und Raumreservation ab Starter [C](https://clufo.ch/) | availio mit Kontingenten, Extras und Zahlung [F2](https://fairgate.ch/availio/) | Terminorte, bezahlte Reservation offen [D2](https://www.clubdesk.ch/de/vereinskalender) |
| 13 · [Material](CLUBUNIO-PRODUKTROADMAP.md#modul-13) | Dressausgabe, Rücknahme und Inventur umgesetzt. | Inventar und Ausleihe ab Base [C](https://clufo.ch/) | Offen | Offen |
| 14 · [Events und Helfer](CLUBUNIO-PRODUKTROADMAP.md#modul-14) | Teilnahme vorhanden, QR-Anwesenheit im Pilot. Schichtbörse und Ticketverkauf geplant. | Schichten ab Base, automatische Einteilung ab Smart [C](https://clufo.ch/) | Bezahlte Kurse, Teilnehmergrenzen und Optionen [F4](https://fairgate.ch/kurs-und-eventmodul/) | Formulare für Helfereinsätze [D3](https://www.clubdesk.ch/de/news/release-5) |
| 15 · [App und Kalender](CLUBUNIO-PRODUKTROADMAP.md#modul-15) | Vereins-App für SV Sissach produktiv. Wallet und ICS vorhanden. Abos geplant. | Mobile App, Wallet und Push je Paket [C](https://clufo.ch/) | Vereinskalender im internen Bereich [F](https://fairgate.ch/angebot/) | Handy-Kalender mit Abos [D2](https://www.clubdesk.ch/de/vereinskalender) |
| 16 · [Kommunikation](CLUBUNIO-PRODUKTROADMAP.md#modul-16) | Chat für SV Sissach produktiv. Serien, Kampagnen und Social Media vorhanden. | E-Mail, Social Media und Push [C](https://clufo.ch/) | Newsletter und Serienbriefe [F](https://fairgate.ch/angebot/) | Dokument- und E-Mail-Vorlagen [D3](https://www.clubdesk.ch/de/news/release-5) |
| 17 · [Wissen und Texte](CLUBUNIO-PRODUKTROADMAP.md#modul-17) | Vereinswissen und Chatassistenz produktiv im freigegebenen Umfang. | Textentwürfe per KI [C](https://clufo.ch/) | Vorlagen für Teilnehmerkommunikation [F4](https://fairgate.ch/kurs-und-eventmodul/) | Bibliothek für Vereinskorrespondenz [D3](https://www.clubdesk.ch/de/news/release-5) |
| 18 · [Controlling](CLUBUNIO-PRODUKTROADMAP.md#modul-18) | Kostenzuordnung im Pilot. Teambudget und Abschluss offen. | Budget ab Base [C](https://clufo.ch/) | Kostenstellen [F1](https://fairgate.ch/finanzen/) | Integrierte Finanzbuchhaltung, Teambezug offen [D1](https://www.clubdesk.ch/de/rechnungen-und-vereinsbuchhaltung) |
| 19 · [Onlinezahlungen und Spenden](CLUBUNIO-PRODUKTROADMAP.md#modul-19) | Infrastruktur produktiv, Checkout im Test. Spendenkampagnen geplant. | TWINT, Karten und Spenden [C](https://clufo.ch/) | TWINT, Karten und Spendenverwaltung [F1](https://fairgate.ch/finanzen/) | Spendenaufrufe, Auswertung und Bestätigungen [D3](https://www.clubdesk.ch/de/news/release-5) |
| 20 · [Sponsoring](CLUBUNIO-PRODUKTROADMAP.md#modul-20) | Sponsorenlauf vorhanden. Vertrags- und Partnerportal geplant. | Verträge, Leistungen und Lauf ab Base [C](https://clufo.ch/) | Team- und Spielersponsoring, Newsletterflächen [F3](https://fairgate.ch/sponsorenverwaltung/) | Sponsoren auf Vereinsseiten [D4](https://www.clubdesk.ch/de/vereinshomepage-erstellen) |
| 21 · [Clubhaus und POS](CLUBUNIO-PRODUKTROADMAP.md#modul-21) | Speisekarte und Raumreservation vorhanden. ERPNext-POS und Einkauf als Basis. | Raumreservation, Kassenschicht offen [C](https://clufo.ch/) | Platzinkasso, Clubhauskasse offen [F2](https://fairgate.ch/availio/) | Offen |
| 22 · [Website und Formulare](CLUBUNIO-PRODUKTROADMAP.md#modul-22) | WordPress und Joomla ausgeliefert, TYPO3 als Beta. Freier Editor offen. | WordPress, Formulare mit Zahlung [C](https://clufo.ch/) | Eigenes CMS [F](https://fairgate.ch/angebot/) | Baukasten mit dynamischen Teamseiten und Formularen [D4](https://www.clubdesk.ch/de/vereinshomepage-erstellen) |
| 23 · [Fachassistenten](CLUBUNIO-PRODUKTROADMAP.md#modul-23) | Vereinsassistent, Beleganalyse und Menüfunktionen. Rollenübergreifende Werkzeuge geplant. | KI für Anlässe, Angebote und Sponsoringberichte [C](https://clufo.ch/) | Offen | Offen |
| 24 · [Shop und Verkauf](CLUBUNIO-PRODUKTROADMAP.md#modul-24) | ERP-Verkauf als Basis. Webshop-Pilot geplant. | Bezahlformulare, Lagerkopplung offen [C](https://clufo.ch/) | Offen | Offen |
| 25 · [Einstieg und Support](CLUBUNIO-PRODUKTROADMAP.md#modul-25) | Persönliche Offerte, Support und Hilfe. Eskalation im Pilot. | Selbststart, begleitetes Onboarding ab Base [C](https://clufo.ch/) | Individuelle Offerte und Beratung [F](https://fairgate.ch/angebot/) | Kostenloser Einstieg und Test [D](https://www.clubdesk.ch/de/preise) |
| 26 · [Ausbildung und Personal](CLUBUNIO-PRODUKTROADMAP.md#modul-26) | Frappe Learning und HR als Optionen. Anerkennungsprozess geplant. | Offen | Urkunden und Zertifikate [F](https://fairgate.ch/angebot/) | Dokumentvorlagen, Ausbildungsverwaltung offen [D3](https://www.clubdesk.ch/de/news/release-5) |
| 27 · [J+S und NDS](CLUBUNIO-PRODUKTROADMAP.md#modul-27) | Präsenzlisten vorhanden. CSV geplant, API-Zugang gesperrt. | Offen | Offen | Offen |
| 28 · [Verbandsanbindungen](CLUBUNIO-PRODUKTROADMAP.md#modul-28) | Verbandsdatenabgleich vorhanden. Mandate und Lizenzregister geplant. | Anbindung auf Anfrage [C](https://clufo.ch/) | Eigene Verbandslösung mit Regionen und Mitgliedsvereinen [F5](https://fairgate.ch/verbandslosung/) | Verbandskooperationen, Lizenzabgleich offen [D6](https://www.clubdesk.ch/de/startseite) |
| 29 · [Automation](CLUBUNIO-PRODUKTROADMAP.md#modul-29) | Einzelne Freigaben vorhanden. Frappe Flow und hybride KI geplant. | Automationen ab Smart, KI ab AI [C](https://clufo.ch/) | Zahlungsabgleich und Mahnläufe [F1](https://fairgate.ch/finanzen/) | Automatische Buchungen [D1](https://www.clubdesk.ch/de/rechnungen-und-vereinsbuchhaltung) |

## Kosten und Betrieb

| Anbieter | CHF pro Jahr | Umfang und Grundlage |
| --- | --- | --- |
| ClubUnio | Offerte | Bis 50, 150, 500 oder 1’000 Mitglieder. Keine öffentliche Preisliste. [Angebotsrahmen](CLUBUNIO-WEBSITE-OFFER-20261226.md) |
| CluFo | Free 0 · Starter 588 · Base 1’788 · Smart 2’388 · AI 3’588 | Free bis 50 Mitglieder. Monatsangaben × 12, jährliche Vorauszahlung, exkl. MWST. AI-Einführung für die ersten 50 Vereine 2’988 pro Jahr, Verfügbarkeit offen. [Tarife](https://clufo.ch/) |
| Fairgate | Individuelle Offerte | Module und Schnittstellen bestimmen den Umfang. Platzbuchung mit availio gesondert kalkulieren. [Angebot](https://fairgate.ch/angebot/) · [availio](https://fairgate.ch/availio/) |
| ClubDesk | Free 0 · S 156 · M 240 · L 432 · XL ab 492 | Inkl. MWST, jährliche Abrechnung. Free bis 50 Mitglieder mit Einschränkungen, S bis 100, M 250 plus 50 weitere Kontakte, L 500 plus 200. XL abhängig von Auswahl. [Tarife](https://www.clubdesk.ch/de/preise) |

Beispiel für 250 Mitglieder pro Jahr in CHF. ClubDesk M kostet 240 inklusive MWST. CluFo Starter kostet 588 exklusive MWST, mit Schichtplanung ist Base für 1’788 erforderlich. Für ClubUnio und Fairgate braucht es vergleichbare Offerten inklusive Einrichtung, Datenübernahme, Betrieb, Support und Transaktionsgebühren. Die Pakete sind nicht leistungsgleich.

ClubUnio bietet DE/EN und nennt EU-Hosting mit Sicherungen [Angebot](../lang/de/marketing.php). CluFo nennt vier Sprachen, Schweizer Datenspeicherung und einzelne EU-Dienste [FAQ](https://clufo.ch/). ClubDesk nennt für die Software Server in der Schweiz [Datenschutzhinweise](https://www.clubdesk.ch/de/ds_202507). Bei Fairgate den Standort für die gewählten Module in der Offerte klären.

## Prioritäten für die Abnahme

1. Für einen Fussballverein zuerst eine Spielverschiebung demonstrieren. SFV-Termin, Platz, Bus, Kamera, Benachrichtigung und Schiedsrichterspesen bilden einen konkreten Vergleichsfall. Die durchgehende automatische Umbuchung bleibt ein Ausbauziel.
2. Gegenüber CluFo haben Helferschichten und produktive Zahlwege Priorität. H1 mit einer Schichtänderung und Integration P3–P6 mit doppelter Zahlungsnachricht und Rückerstattung abnehmen.
3. Fairgate liefert den Vergleich für eBill, bezahlte Platzbuchung und Sponsorenleistungen. Bei ClubUnio zuerst die Referenz vom Rechnungsversand bis zum ERPNext-CAMT-Abgleich prüfen. Verbände bleiben Partner der Vereine.
4. ClubDesk ist der Vergleich für einen einfachen Einstieg. A2 mit einem widerrufbaren Familienkalender, die Dokumentvorlagen und eine Spendenbestätigung mit demselben Beispieldossier prüfen.
5. Bei J+S den manuellen Export mit einem Coach testen. Für Automation zunächst den Lokalmodus bei ausgefallenem Ollama prüfen. Weder direkte NDS-Übertragung noch produktive Flow-Agenten zusagen.

## Funktionskatalog

<a id="modul-1"></a>

### 1. Identität und Vereinsrechte

SSO, MFA und persönliche Konten produktiv. Übergaben im Ausbau. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-1)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | Eigene Vereinsdomain | Vereinsspezifischer Login am Beispiel SV Sissach. | [1](CLUBUNIO-SVS-DOMAIN-LOGIN-20261210.md) |
| PROD | Web-Anmeldung | Microsoft, Google und Facebook für bestehende Berechtigungen. Eigene Regeln für Passwort und App. | [1](CLUBUNIO-WEB-SOCIAL-POLICY-20261214.md) |
| PROD | Mehrfaktor-Anmeldung | Zusätzlicher Faktor für definierte Verwaltungsrollen und Einladungen. | [1](CLUBUNIO-MFA-ADMIN-OFFICE-20261211.md) |
| Umgesetzt | Mobile Identität | Persönliche Sitzungen, Einladung, zusätzliche Bestätigung und Gerätebindung. | [1](CLUBUNIO-MOBILE-IDENTITY.md) · [2](CLUBUNIO-MOBILE-INVITATIONS.md) · [3](CLUBUNIO-MOBILE-MFA-STEPUP-20261205.md) |
| Umgesetzt | Kontoschutz | Persönliche Sicherheits- und Datenschutzeinstellungen. | [1](CLUBUNIO-ACCOUNT-SECURITY.md) · [2](CLUBUNIO-ACCOUNT-PRIVACY-20261203.md) |
| Umgesetzt | Rollen und Mandanten | Rollen, Vereinsgrenzen und getrennte Datenzugriffe durchsetzen. | [1](CLUBUNIO-DYNAMIC-ROLES.md) · [2](CLUBUNIO-TENANT-BOUNDARIES.md) |
| PROD | Familienzugang | Gemeinsame Kinderadresse nur bei geprüfter gesetzlicher Zuordnung verwenden. Persönliche Anmeldung beibehalten. | [Familie](CLUBUNIO-FAMILY-LOGIN-20261225.md) |

<a id="modul-2"></a>

### 2. Mitgliederdossier und Datenqualität

Dossier, Dublettenprüfung und Änderungsabläufe umgesetzt. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-2)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Mitgliederdossier | Stammdaten, Beziehungen, Rollen und Historie je Person. | [1](CLUBUNIO-DOSSIER-TABS-20261202.md) |
| Umgesetzt | Stammdatenänderungen | Änderungen und Dokumente prüfen, konkurrierende Bearbeitungen erkennen. | [1](CLUBUNIO-MEMBER-CHANGES-DOCUMENTS.md) · [2](CLUBUNIO-MEMBER-CHANGE-CONFLICTS.md) |
| Umgesetzt | Dubletten | Personen kontrolliert zusammenführen und Beziehungen erhalten. | [1](CLUBUNIO-MEMBER-MERGE-20261203.md) |
| Umgesetzt | Mitgliederverzeichnis | Mobile Suche und Dossieransicht nach Rolle. | [1](CLUBUNIO-MOBILE-MEMBER-DIRECTORY.md) · [2](CLUBUNIO-MOBILE-MEMBER-DOSSIER.md) |
| Umgesetzt | Vorstand und Funktionen | Ämter, Zuständigkeiten und Vorstandszuordnung abbilden. | [1](CLUBUNIO-CLUB-FUNCTION-BOARD.md) |
| Umgesetzt | Sportarten und Abteilungen | Vereinsstruktur mit Sektionen und sportneutralen Ressourcen. | [1](CLUBUNIO-SPORT-SECTIONS.md) · [2](CLUBUNIO-SPORT-NEUTRAL-FACILITIES.md) |
| Umgesetzt | Verbandsdaten | Organisationen abgleichen, Unterschiede prüfen und Zuordnungen bestätigen. Basis für Modul 28. | [1](CLUBUNIO-ASSOCIATION-DEEP-COMPARE-20261203.md) · [2](CLUBUNIO-ASSOCIATION-REVIEWED-20261203.md) |

<a id="modul-3"></a>

### 3. Cockpit und Geschäftsstelle

Aufgaben und Suche vorhanden. Mobiles Menü produktiv. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-3)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Benachrichtigungszentrale | Eigene Meldungen und Lesestatus mit direktem Zugriff auf den berechtigten Vorgang. | [1](CLUBUNIO-WORK-HUB.md) |
| Umgesetzt | Objekt- und Menüsuche | Mitglieder, Rechnungen, Dokumentnamen und Termine suchen. | [1](CLUBUNIO-WORK-HUB.md) |
| Umgesetzt | Geführte Erfassung | Mitglieder, Spesenentwürfe und Teamtermine schrittweise anlegen. | [1](CLUBUNIO-WORK-HUB.md) |
| Umgesetzt | Teamaufgaben | Zuweisung, Fälligkeit, Fortschritt, Archiv und Wiederherstellung. | [1](CLUBUNIO-WORK-HUB.md) |
| Umgesetzt | Arbeitsbereich | Persönliche Aufgaben, Fälligkeiten, Status und zentrale Arbeitsliste. | [1](CLUBUNIO-WORKSPACE.md) · [2](CLUBUNIO-WORK-HUB.md) |
| Umgesetzt | Freigaben | Spesen, Änderungen und Reservationen mit Kontext prüfen. | [1](CLUBUNIO-APPROVAL-CONTEXT-20261202.md) |
| Umgesetzt | Dashboard und Berichte | Kennzahlen, Filter, gespeicherte Ansichten und Berichtsausgaben. | [1](CLUBUNIO-DASHBOARD-DESIGN.md) · [2](CLUBUNIO-REPORTS.md) · [3](CLUBUNIO-SAVED-VIEWS.md) |
| PROD | Mobiles Backendmenü | Wischgesten, aktiver Menüpunkt und kompakte Kopfzeile auf kleinen Bildschirmen. | [Menü](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/CLUBUNIO-MENU-TOUCH-20261227.md) |

<a id="modul-4"></a>

### 4. Vereinsbuchhaltung und Anbieterwechsel

bexio-Anbindung vorhanden. ERPNext-Buchhaltung für Vereine im Pilot. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-4)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | bexio-Kontakte | Mitgliederdaten mit angebundenen Kontakten abgleichen. | [1](CLUBUNIO-PROD-BEXIO-CONTACT-SYNC.md) |
| PROD | bexio-Beleghistorie | Historische Rechnungen zuordnen und Verknüpfung bei erneuter Autorisierung derselben Firma erhalten. | [1](CLUBUNIO-PROD-BEXIO-ORPHAN-HISTORY-20261211.md) · Lokaler Beleg `CLUBUNIO-BEXIO-REAUTHORISIERUNG-20261223.md` |
| PROD | Anbieterzuordnung | Buchhaltungsverbindungen zentral referenzieren. Eine Zuordnung bestätigt keinen Livebetrieb. | [1](CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md) |
| Test / Pilot | Vereinssite und Kontenplan | Stage 253 mit Vorträgen, 620 Verkaufs- und 317 Einkaufsrechnungen zum Stichtag 19.12.2026. Vergleichsbestand, kein abgeschlossener Anbieterwechsel. | [Modul 4](CLUBUNIO-PRODUKTROADMAP.md#modul-4) |
| Test / Pilot | ERP-Zugang und Rechte | Stage-Einstieg und Rollen geprüft. Zweiter Testverein mit eigenem SSO. Beim PROD-Release keine aktiven ERP-Vereinslizenzen. | [Stage](erpnext-stage-home.md) · [Freigabe](https://github.com/davide-peixoto/clubunio/blob/64310b48e817381c5d1abfc903111ac38c9971f6/deploy/erp-global/README.md) |
| Umgesetzt | ERP-Kontaktsynchronisation | Kunde, Lieferant, Adresse und Kontakt mit stabiler Mitgliedsreferenz. Sonderempfänger noch abgleichen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Umgesetzt | ERP-Rechnungsentwurf | Export, Wiederholungsschutz und Verlinkung. Vollständige gemeinsame Bearbeitung mit bexio offen. | [1](CLUBUNIO-ERPNEXT.md) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Umgesetzt | ERP-Spesenentwurf | Begrenzter Entwurf für Mitgliederspesen. Steuern und Beilagen je Zielablauf prüfen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Umgesetzt | ERP-Statusabgleich | Ausgangsrechnungen in Batches lesen. Vollständige Salden, App und Berichte noch angleichen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | bexio-Wechsel | Offene Posten, Vergleichssummen und Rückweg je Verein bestätigen. Testübernahmen erfolgt, Wechsel nicht freigegeben. | [Pilot](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/erp-readiness/REPORT.md) |
| Geplant | Vereinssites im Regelbetrieb | Technische Bereitstellung und Zugriffskontrolle vorhanden. Fachliche und betriebliche Freigabe je Verein bleibt erforderlich. | [Einrichtung](https://github.com/davide-peixoto/clubunio/blob/64310b48e817381c5d1abfc903111ac38c9971f6/deploy/erp-platform/README.md) |
| ERP-Basis | Journal und Hauptbuch | Konten, Buchungssätze und Perioden führen. Produktive Buchungsbefugnis offen. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Finanzberichte | Bilanz, Erfolgsrechnung, Kontenblätter und Cashflow. Saldenprüfung und Revisionsrechte nötig. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Regionalisierung | Land, Währung, Steuern und Belegformate einrichten. Schweizer Erweiterungen gesondert prüfen. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| PROD | Technische ERP-Verwaltung | Lizenz- und Site-Verwaltung auf der Plattform ausgeliefert. Das allein aktiviert keine Vereinsbuchhaltung. | [Zugang](https://github.com/davide-peixoto/clubunio/blob/64310b48e817381c5d1abfc903111ac38c9971f6/deploy/erp-platform/README.md) |
| Test / Pilot | Zweite Vereinssite | FC Auenblick auf Stage mit getrennten Rechten und Testbelegen. Anbieterwechsel nicht ausgelöst. | [Abnahme](https://github.com/davide-peixoto/clubunio/blob/64310b48e817381c5d1abfc903111ac38c9971f6/deploy/erp-platform/README.md) |
| Geplant | Abacus und Infoniqa | ERP P4–P7 · Integration P2 · Für Abacus und Infoniqa versionierte Buchungsexporte mit Konten, Steuern, Belegreferenz und Kostenstellen aus ERPNext abbilden. Zielformate vor dem Pilot bestätigen. | [Modul 4](CLUBUNIO-PRODUKTROADMAP.md#modul-4) |

<a id="modul-5"></a>

### 5. Beiträge, Rechnungen und CAMT

QR-Rechnungen vorhanden. CAMT.053 über ERPNext in DEV geprüft. eBill geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-5)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Rechnungsempfänger | Selbstzahler und Vertretungen getrennt vom Dossierzugriff behandeln. | [1](CLUBUNIO-BILLING-SELF-20261203.md) · [2](CLUBUNIO-REPRESENTATIVE-BILLING.md) |
| Umgesetzt | Mitgliederbeiträge | Beitragsgrundlage, Entscheidungen und saisonbezogene Beträge führen. | [1](CLUBUNIO-CONTRIBUTION-BASIS.md) · [2](CLUBUNIO-CONTRIBUTION-DECISIONS.md) · [3](CLUBUNIO-SEASON-FINANCE.md) |
| Umgesetzt | Rechnungsstellung | Mitglieder- und Einzelrechnungen, Positionen und Schweizer QR-Zahlteil je Einrichtung. | [1](CLUBUNIO-GENERAL-INVOICES.md) · [2](CLUBUNIO-WEBSITE-FINANCE-20261222.md) |
| PROD | Rechnungsprüfung | Lokale Prüfregeln und begrenzte bexio-Übergabe. Kein pauschaler automatischer Versand. | [1](CLUBUNIO-AGENT-BILLING-PROD-20261204.md) · [2](CLUBUNIO-AGENT-BEXIO-PRODUCTION-20261207.md) |
| Umgesetzt | Offene Posten | Rechnungsdetails und bestätigte Teil- und Vollzahlungen je angebundenem System auswerten. | [1](CLUBUNIO-BEXIO-RECONCILIATION.md) · [2](CLUBUNIO-WEBSITE-FINANCE-20261222.md) |
| Umgesetzt | Gutschriften und Erstattungen | Beträge zuordnen und Erstattung vormerken. Kein Bankauftrag. | [1](CLUBUNIO-CREDIT-ALLOCATION.md) · [2](CLUBUNIO-CREDITS-REFUNDS.md) |
| Umgesetzt | Finanzexport | Listen, Filter und Exporte für die Geschäftsstelle. | [1](CLUBUNIO-FINANCE-EDITORS-EXPORTS.md) |
| Test / Pilot | CAMT.053 in ERPNext · Vorschautest | Synthetischer Kontoauszug fand in DEV die Rechnung über ihre QR-Referenz. Kein Zahlungseintrag. | [1](CLUBUNIO-ERPNEXT.md) |
| Betreiber | ONFUSE Swiss Accounting | Betreiber-ERP mit QR-PDF, Steuerziffern und manueller CAMT-Konvertierung. Automatische Buchungspfade gesperrt. | [1](CLUBUNIO-ERPNEXT-SWISS-20261203.md) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | ONFUSE-Feldzuordnung für CAMT | QR-Referenzfelder zwischen Connector und ONFUSE abbilden. Alte und neue Referenzen sowie Teilzahlungen testen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Debitoren und Kreditoren | Fälligkeiten, Forderungen, Verbindlichkeiten und Zahlungszuordnung. Vereinsstartwerte fehlen. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Mahnwesen | Überfällige Rechnungen verfolgen. Regeln, Gebühren, Freigabe und Versandweg je Verein festlegen. | [1](https://docs.frappe.io/erpnext/dunning) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | eBill und Versandkanäle | F2 M3 · Integration P1–P6 · eBill über einen zugelassenen Netzwerkpartner prüfen. Anmeldung, Abmeldung, Empfängerabgleich und Versandstatus an der ERP-Rechnung führen. Alternativ E-Mail oder Druck und Postdienst anbieten. QR-Referenz und bestehenden ERPNext-CAMT-Abgleich weiterverwenden. | [Modul 5](CLUBUNIO-PRODUKTROADMAP.md#modul-5) |

<a id="modul-6"></a>

### 6. Spesen und Belegfreigabe

Mobile Belege, Schiedsrichter- und Dressabrechnung produktiv. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-6)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | Mobile Spesen | Positionen und Belege erfassen, prüfen, freigeben oder begründet ablehnen. | [1](CLUBUNIO-EXPENSE-APPROVAL-20261218.md) |
| PROD | Geteilte Belege | Schiedsrichter und Dresswäsche je SFV-Spiel vereinsweit auf Doppelbelegung prüfen. | [1](CLUBUNIO-EXPENSE-SHARING-20261207.md) |
| PROD | Schiedsrichter und Dressreinigung | SFV-Bezug, Doppelprüfung und Behandlung ausstehender Beleguploads. | [1](CLUBUNIO-EXPENSE-LAUNDRY-20261220.md) · [2](CLUBUNIO-SFV-EXPENSE-20261218.md) |
| Umgesetzt | Spesenübergabe | Freigegebene Belege als Buchhaltungsentwurf übergeben. Zahlstatus getrennt prüfen. | [1](CLUBUNIO-EXPENSE-ACCOUNTING.md) |

<a id="modul-7"></a>

### 7. KI-Steuerung und Modellvergleich

OpenAI und 13 Berechtigungsbereiche dokumentiert. Ollama im Labor. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-7)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Betreiber | Importzuordnung | KI-gestütztes Mapping ist der Plattform vorbehalten. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| Betreiber | KI-Freigaben und Kosten | 13 Berechtigungsbereiche inklusive Importzuordnung und Wissen. Istkosten benötigen Organisationszugang, Verrechnung separat. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| Test / Pilot | Ollama im Labor | Separater Modellversuch. Kein Nachweis eines produktiven lokalen KI-Dienstes oder eines automatischen Modellwechsels. | [Modul 7](CLUBUNIO-PRODUKTROADMAP.md#modul-7) |
| Geplant | KI-01 · Gemeinsame Schnittstelle | OpenAI und Ollama über eine einheitliche Schnittstelle anbinden. | [KI-Plan](CLUBUNIO-ROADMAP.md) |
| Geplant | KI-02 · Ollama in DEV erproben | Lokale Modelle mit synthetischen DE/EN-Daten in DEV prüfen. | [KI-Plan](CLUBUNIO-ROADMAP.md) |
| Geplant | KI-03 · Qualität vergleichen | Qualität, Kontextgrenzen, Werkzeugwahl und Laufzeit vergleichen. | [KI-Plan](CLUBUNIO-ROADMAP.md) |
| Geplant | KI-06 · Auswahl und Datenschutz | Modus je Verein, Rolle und Datenklasse erzwingen. Lokal bleibt auch bei Ausfall lokal. | [KI-Plan](CLUBUNIO-ROADMAP.md) |
| Geplant | KI-07 · Messung und Kosten | Kosten und Korrekturquote je brauchbarem Ergebnis messen. | [KI-Plan](CLUBUNIO-ROADMAP.md) |
| Geplant | KI-10 · Betriebsentscheid | Betriebsmodell nach Last-, Ausfall- und Löschtest entscheiden. | [KI-Plan](CLUBUNIO-ROADMAP.md) |

<a id="modul-8"></a>

### 8. Aufnahme, Familie und Austritt

Persönliche U18- und Vertretungszugänge produktiv. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-8)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Mitgliedschaft und Austritt | Lebenszyklus im Dossier, Status und zeitliche Zuordnung. | [1](CLUBUNIO-DOSSIER-LIFECYCLE.md) |
| PROD | Elternzugriff und Kindersicht | Persönlicher Zugang und Wechsel zum berechtigten Kinderdossier. | [1](CLUBUNIO-PARENT-LOGIN-PROD-20261210.md) |
| PROD | Gesetzliche Vertretung | Automatische Rechte bis zum 18. Geburtstag nach Genehmigung und Verifikation. | [1](CLUBUNIO-U18-REPRESENTATIVE-ACCESS-20261210.md) |
| PROD | Selbstregistrierung | Konto im Vereinszugang anlegen. Mitgliedschaft erfordert Zuordnung und Prüfung. | [1](CLUBUNIO-SVS-PROD-GOLIVE-20261222.md) |
| Umgesetzt | Eintritt und Aufnahme | Onlineformular, Beilagen, Prüfung und Übernahme in den Verein. | [1](CLUBUNIO-REGISTRATION-FORM-20261202.md) · [2](CLUBUNIO-ADMISSIONS-20261203.md) |
| Umgesetzt | Mobile Anmeldungen | Status, Korrekturen und abgeschlossene Anmeldungen einsehen. | [1](CLUBUNIO-APP-REGISTRATION-CORRECTION-20261205.md) · [2](CLUBUNIO-REGISTRATION-COMPLETION-20261206.md) |
| Geplant | M1–M3 · Familienablauf | Von der Warteliste über die Vertretungsrechte bis zur ersten Beitragsrechnung und zum Austritt durchgehend prüfen. | [Modul 8](CLUBUNIO-PRODUKTROADMAP.md#modul-8) |

<a id="modul-9"></a>

### 9. Vorstand und Generalversammlung

Aufgaben und Dokumente vorhanden. Sitzung bis Beschlusskontrolle geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-9)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Vorstandsarbeit | Bestehende Vereinsfunktionen, Aufgaben und Dokumente als Grundlage verwenden. Vollständiger Sitzungsablauf offen. | [Modul 9](CLUBUNIO-PRODUKTROADMAP.md#modul-9) |
| Geplant | V2 · Sitzungen und GV | Traktanden, Protokoll, Beschlüsse und Pendenzen miteinander verbinden. | [Modul 9](CLUBUNIO-PRODUKTROADMAP.md#modul-9) |
| Geplant | V3 · Amtsübergabe | Befristete Stellvertretung, Übergabe und Entzug der zugehörigen Zugriffe prüfen. | [Modul 9](CLUBUNIO-PRODUKTROADMAP.md#modul-9) |

<a id="modul-10"></a>

### 10. Kader, Ausbildung und Saisonwechsel

Saisonassistent, Teams und Trainingspläne umgesetzt. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-10)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Saisonverwaltung | Saison auswählen, Mannschaften und Planung saisonbezogen führen. | [1](CLUBUNIO-SEASON-PLANNING.md) · [2](CLUBUNIO-SEASON-NAVIGATION.md) |
| Umgesetzt | Mannschaften und Trainer | Eigene Teams, Teamreihenfolge und Trainerzugang. | [1](CLUBUNIO-MOBILE-MY-TEAMS.md) · [2](CLUBUNIO-TEAM-ORDER-20261207.md) · [3](CLUBUNIO-TRAINER-WEB.md) |
| Umgesetzt | Trainingsplan | Aktiven Plan und Platzaufteilung wählen, wiederkehrende Trainings verwalten. | [1](CLUBUNIO-ACTIVE-TRAINING-PLAN.md) · [2](CLUBUNIO-TRAINING-HALVES.md) |
| Umgesetzt | Trainingsausfälle | Ausfälle und Wiederherstellung einzelner Trainings bearbeiten. | [1](CLUBUNIO-TEAM-TRAINING-CANCELLATIONS.md) · [2](CLUBUNIO-MOBILE-TRAINING-RESTORE.md) |
| Geplant | Lizenzprüfung beim Saisonwechsel | S1 · VA-02 · JS-03 · Spielberechtigung, Trainerdiplome und Fortbildungsbedarf in die Saisonprüfung übernehmen. | [Modul 10](CLUBUNIO-PRODUKTROADMAP.md#modul-10) |

<a id="modul-11"></a>

### 11. Spielbetrieb und Auswärtsfahrten

SFV-Spiele, Terminänderungen, Busse und Veo-Kameraplanung verbunden. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-11)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | SFV-Spiele | Zugeordnete Spiele bis Saisonende übernehmen, Änderungen nachführen und Restfälle prüfen. | [1](CLUBUNIO-SFV-SEASON-AUTOMATION-20261207.md) |
| PROD | SFV-Spielnummern | Gedruckte Nummern bei Suche und Spesenprüfung berücksichtigen. | [1](CLUBUNIO-SFV-EXPENSE-20261218.md) |
| Umgesetzt | Teamtermine | Einzeltermine, Einladungen sowie Gäste planen und Teilnahme bearbeiten. | [1](CLUBUNIO-TEAM-PLANNING.md) · [2](CLUBUNIO-TEAM-PLANNING-UI.md) |
| PROD | Termin-Push | Erstellung, Änderung, Absage und 24-Stunden-Erinnerung an berechtigte Geräte. Zustellung geräteabhängig. | [1](CLUBUNIO-TEAM-PLANNING-PUSH-20261222.md) |
| Umgesetzt | Kalender und Tagesansicht | Persönliche Termine, Trainings und Spiele im Web und mobil. | [1](CLUBUNIO-CALENDAR.md) · [2](CLUBUNIO-MOBILE-TODAY-CALENDAR.md) |
| Umgesetzt | Absenzen | Einmalige und wiederkehrende Abwesenheiten berücksichtigen. | [1](CLUBUNIO-ABSENCE-MANAGEMENT.md) · [2](CLUBUNIO-SERIES-ABSENCE-PERFORMANCE.md) |
| Umgesetzt | Präsenz und Statistik | Anwesenheiten gesammelt erfassen und eigene oder berechtigte Spielerstatistiken lesen. | [1](CLUBUNIO-MOBILE-PLANNING-STATISTICS.md) |
| PROD | Veo-Kameraplanung | Spiele, Platz und Kamerafenster zusammenführen. Die Aufnahme wird in Veo vorbereitet. | [1](CLUBUNIO-VEO.md) |
| Umgesetzt | ICS-Export | Kalenderdaten ausgeben. Automatische Aktualisierung per Abonnement ist separat geplant. | [Kalender](CLUBUNIO-CALENDAR.md) |

<a id="modul-12"></a>

### 12. Anlagen, Fahrzeuge und Schlüssel

Belegung, Bus und Schlüsselbox vorhanden. Öffentliche Tarife geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-12)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Platzbelegung | Tages-, Wochen- und Monatsplanung mit Teilflächen und Zeitfenstern. | [1](CLUBUNIO-PITCH-PLANNING.md) · [2](CLUBUNIO-PITCH-FRACTIONS.md) · [3](CLUBUNIO-PITCH-WEEKLY-AREAS.md) |
| Umgesetzt | Platzgesuche | Anfragen zentral bearbeiten, Alternativen und Konflikte prüfen. | [1](CLUBUNIO-PITCH-REQUEST-INBOX-RELEASE.md) · [2](CLUBUNIO-FACILITY-UI.md) |
| Umgesetzt | Anlagenstatus | Sperrungen, manuelle Statuskorrektur und Zuständigkeit des Platzdienstes. | [1](CLUBUNIO-FACILITIES-STATUS-RELEASE.md) · [2](CLUBUNIO-CARETAKER-SCOPE.md) |
| Umgesetzt | Garderoben | Lokale Zuteilung bei der Spielplanung erhalten. | [1](CLUBUNIO-FACILITIES.md) · [2](CLUBUNIO-SFV-SEASON-AUTOMATION-20261207.md) |
| Umgesetzt | Vereinsbusse | Reservationen, Verfügbarkeit, Konflikte und mobile Anfragen. | [1](CLUBUNIO-BUS-RESERVATIONS.md) · [2](CLUBUNIO-MOBILE-FACILITIES-BUS.md) |
| Umgesetzt | Schlüsselbox | Zeitlich und persönlich begrenzter Zugriff mit passender Igloohome-Konfiguration. | [1](CLUBUNIO-IGLOOHOME-APP.md) · [2](CLUBUNIO-MOBILE-KEYBOX.md) |
| ERP-Basis | Instandhaltung | Anlagenwartung mit Terminen und Verantwortlichen dokumentieren. | [1](https://docs.frappe.io/erpnext/asset-maintenance) |
| Geplant | Öffentliche Buchung und Zutritt | B3 S3 · W3 · Integration P3–P6 · Öffentliche Onlinebuchung mit Mitglieder-, Gast- und zeitabhängigen Tarifen, Kontingenten, Serien, Zusatzleistungen und Stornofristen anbieten. Modul 19 führt Zahlung und Erstattung. Igloohome-Zugang nur im bestätigten Zeitfenster ausstellen. | [Modul 12](CLUBUNIO-PRODUKTROADMAP.md#modul-12) |

<a id="modul-13"></a>

### 13. Material und Dressverwaltung

Dressausgabe, Rücknahme und Inventur umgesetzt. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-13)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Materiallager | Persönliche und Mannschaftsbestände, Dresssätze, Grössen und Aufdrucke. | [1](CLUBUNIO-TEAM-MATERIAL.md) · [2](CLUBUNIO-MATERIAL-INVENTORY.md) |
| Umgesetzt | Ausgabe und Rücknahme | Übergabequittungen, Rückgaben und Verlauf je Bestand. | [1](CLUBUNIO-MATERIAL-RECEIPTS.md) · [2](CLUBUNIO-MATERIAL-RETURNS.md) · [3](CLUBUNIO-MATERIAL-HISTORY-20261203.md) |
| Umgesetzt | Inventur | Bestände prüfen und Saisonabschluss vorbereiten. | [1](CLUBUNIO-MATERIAL-INVENTORY-CONTRACT.md) · [2](CLUBUNIO-MATERIAL-INVENTORY.md) |
| Geplant | Material und Austritt | Offene Rückgaben und Dressübergabe in Saisonwechsel und Austrittsprüfung aufnehmen. | [Modul 13](CLUBUNIO-PRODUKTROADMAP.md#modul-13) |

<a id="modul-14"></a>

### 14. Anlässe und Helferkonto

Teilnahme vorhanden, QR-Anwesenheit im Pilot. Schichtbörse und Ticketverkauf geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-14)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Anlässe und Teilnahme | Zulassung und Teilnahmeberechtigung je Anlass prüfen. | [1](CLUBUNIO-EVENT-ELIGIBILITY.md) |
| Test / Pilot | QR-Check-in | Zeitfenster und Aushang mit QR-Code für Anwesenheitsbestätigung auf DEV und Stage belegt. | [1](CLUBUNIO-EVENT-CHECKIN-RELEASE.md) |
| Test / Pilot | Vereinschallenge | Persönliche mobile Challenge mit DEV-Nachweis. | [1](CLUBUNIO-MOBILE-PENALTY.md) |
| Geplant | Allgemeine Helferschichten | H1 erweitert die Hilfe beim Sponsorenlauf um ein persönliches Helferkonto und Schichten. Automatische Einteilung im Regelbetrieb offen. | [1](CLUBUNIO-MOBILE-SPONSOR.md) · [Modul 14](CLUBUNIO-PRODUKTROADMAP.md#modul-14) |
| Geplant | Ticketverkauf mit QR-Eintritt | H1 M3 · Integration P3–P6 · Für Kurse und Events Ticketkategorien, Verkaufsfristen, Kapazität, Warteliste und kostenpflichtige Anmeldung vorsehen. QR-Ticket nach bestätigter Zahlung ausgeben, am Eingang scannen und bei Storno sperren. | [Modul 14](CLUBUNIO-PRODUKTROADMAP.md#modul-14) |

<a id="modul-15"></a>

### 15. Mobile App und Vereinsausweis

Vereins-App für SV Sissach produktiv. Wallet und ICS vorhanden. Abos geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-15)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Digitaler Ausweis | Mitgliedsausweis in der App mit QR-Prüfung. | [1](CLUBUNIO-MEMBER-CARD-VERIFICATION.md) · [2](CLUBUNIO-MOBILE-MEMBER-ID-CARD.md) |
| Umgesetzt | Apple und Google Wallet | Passausgabe je Verein, abhängig von Schlüsseln und freigegebenem Betrieb. | [1](CLUBUNIO-APPLE-WALLET.md) · [2](CLUBUNIO-GOOGLE-WALLET.md) · [3](CLUBUNIO-WALLET-RUNTIME.md) |
| PROD | Vereins-App für iOS und Android | My SV Sissach 2.0.1, Build 56 in beiden Schweizer Stores geprüft. Andere Vereine brauchen eigene Freigaben. | [1](CLUBUNIO-SVS-PROD-GOLIVE-20261222.md) |
| Umgesetzt | App-Konfiguration | Verein, Funktionen und Versionen je Build steuern. Branding auf Anfrage. | [1](CLUBUNIO-APP-MODULE-RELEASES.md) · [2](CLUBUNIO-MOBILE-BOOTSTRAP.md) |
| Geplant | Kalenderabonnemente | A2 · früh in Etappe 2 · Aus dem ICS-Export widerrufbare Kalenderabos für Person, Familie, Team, Platz, Bus und Helferschicht bilden. Termine mit stabiler ID, Zeitzone, Änderungen und Absagen liefern. | [Modul 15](CLUBUNIO-PRODUKTROADMAP.md#modul-15) |

<a id="modul-16"></a>

### 16. Chat, Kampagnen und Dokumente

Chat für SV Sissach produktiv. Serien, Kampagnen und Social Media vorhanden. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-16)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | Chatfreigabe | SV Sissach mit Rollen- und Kontaktregeln freigeschaltet. | [1](CLUBUNIO-SVS-PROD-GOLIVE-20261222.md) |
| Umgesetzt | Direkt- und Gruppenchat | Web und App, Antworten, Anhänge, Reaktionen und Lesestatus. | [1](CLUBUNIO-WEB-CHAT.md) · [2](CLUBUNIO-CLUB-CHAT-GROUPS.md) |
| Umgesetzt | Mitteilungen | Ankündigungen erstellen und Zielgruppen erreichen. | [1](CLUBUNIO-ANNOUNCEMENTS.md) |
| Umgesetzt | Kampagnen | Adressaten, Vorlagen, Versand und Fortschritt verfolgen. | [1](CLUBUNIO-CAMPAIGNS.md) · [2](CLUBUNIO-CAMPAIGN-OPERATIONS.md) |
| Umgesetzt | Nachrichtenkanäle | Mehrsprachige Nachrichten und Zustellstatus je eingerichtetem Kanal. | [1](CLUBUNIO-MESSAGE-LANGUAGES.md) · [2](CLUBUNIO-MESSAGE-DELIVERY-20261204.md) |
| Umgesetzt | Social Media | Beiträge vorbereiten, planen und auswerten. Live-Publikation braucht Providerfreigabe. | [1](CLUBUNIO-SOCIAL-STUDIO.md) · [2](CLUBUNIO-SOCIAL-JOBS.md) · [3](CLUBUNIO-SOCIAL-INSIGHTS.md) |
| Umgesetzt | Dokumentenablage | Geschützte Uploads, Vorschau und mobiler Abruf nach Berechtigung. | [1](CLUBUNIO-DOCUMENT-UPLOADS.md) · [2](CLUBUNIO-PDF-PREVIEW.md) · [3](CLUBUNIO-MOBILE-DOCUMENTS.md) |
| Umgesetzt | Dokumentenserien | Vereinsdokumente für mehrere Empfänger erstellen. | [1](CLUBUNIO-DOCUMENT-SERIES.md) |
| Umgesetzt | Sprachen | Deutsch und Englisch für die Oberfläche. Chatübersetzung separat. | [1](CLUBUNIO-LANGUAGES.md) · [2](CLUBUNIO-CHAT-TRANSLATION-LANGUAGES.md) |
| Geplant | Vorlagenbibliothek | A1 Q4 KI-04 · V2 · DE/EN-Vorlagen für Begrüssung, Austritt, Beitrag, Mahnung, Spendenbestätigung, Sponsoring, Trainervertrag, GV, Protokoll, Ehrung, Materialübergabe, Elternbrief, Lager und Funktionsnachweis versionieren. Frappe Print Designer optional prüfen. KI erstellt Entwürfe, Fachrollen prüfen Vorschau und Empfängerkreis. | [Modul 16](CLUBUNIO-PRODUKTROADMAP.md#modul-16) |

<a id="modul-17"></a>

### 17. Vereinswissen und Schreibassistenz

Vereinswissen und Chatassistenz produktiv im freigegebenen Umfang. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-17)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | Chat übersetzen | Nachricht in die gewünschte Sprache übertragen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-CHAT-TRANSLATION-LANGUAGES.md) |
| PROD | Chat korrigieren | Sprachliche Fehler im Entwurf korrigieren. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Chat umformulieren | Freundlichere Formulierungen vorschlagen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Chat kürzen | Kompakteren Nachrichtentext vorschlagen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Chat prüfen | Textprüfung als separate KI-Funktion. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Hilfeassistent | Hilfe im Supportkontext bereitstellen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-SUPPORT-AI.md) |
| PROD | Wissensverwaltung | Dokumente und Wissensspeicher verwalten. Vereinsindex produktiv angebunden. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md) |
| PROD | Vereinswissen für SV Sissach | Drei DE/EN-Anleitungen für Geschäftsstelle und Vereinsadministration über Hilfe und Assistent. Weitere Vereine benötigen eigene Freigaben. | [Wissen](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/CLUBUNIO-KNOWLEDGE-SVS-20261226.md) |
| Geplant | KI-04 · Textfunktionen | Bestehende Textfunktionen lokal erproben und Original erhalten. | [KI-Plan](CLUBUNIO-ROADMAP.md) |
| Geplant | KI-05 · Vereinswissen und RAG | Lokale Wissenssuche mit Fundstelle und Rechteprüfung erproben. | [KI-Plan](CLUBUNIO-ROADMAP.md) |
| PROD | Hilfe mit Fundstellen | Antworten verweisen auf Kanal und Revision. Zurückgezogene Inhalte werden neu geprüft. Vor einem Ticket erscheinen bis zu drei passende Anleitungen. | [Hilfesuche](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/CLUBUNIO-HELP-SUGGESTIONS-20261226.md) |

<a id="modul-18"></a>

### 18. Mannschaftsbudget und Controlling

Kostenzuordnung im Pilot. Teambudget und Abschluss offen. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-18)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Geplant | Finanzansichten und Abschluss | ERP-Reports, Kostenstellen und Budget in ClubUnio einbinden. Abgrenzungen und Abschreibungen später fachlich abnehmen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Budget und Kostenstellen | Teams und Anlässe als Kostenstellen oder Projekte abbilden, Istwerte gegen Budget prüfen. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Abschluss | Perioden, Abgrenzungen und Abschlussbuchungen. Vereinsabschluss fachlich abnehmen. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Anlagenbuchhaltung | Anschaffung, Zuordnung, Abschreibungen und Abgänge für Fahrzeuge und Geräte. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Projektverwaltung | Turniere mit Aufgaben, Terminen, Aufwand und Projektkosten führen. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Zeiterfassung | Zeit auf Tätigkeiten und Projekte buchen. Keine automatische Helfereinteilung ableitbar. | [1](https://frappe.io/erpnext) |
| Zusatz-App | Frappe Insights | Datenanalysen und interaktive Berichte. Mandantentrennung und Kennzahlen vorab definieren. | [1](https://frappe.io/products) |
| Test / Pilot | Kosten je Mannschaft | Stage 253 ordnet 672 von 927 Positionen zu, davon 608 nur auf Teamebene. Für 255 Positionen fehlt der Zuordnungsnachweis. | [Pilot](CLUBUNIO-PRODUKTROADMAP.md) |

<a id="modul-19"></a>

### 19. Onlinezahlungen und Spenden

Infrastruktur produktiv, Checkout im Test. Spendenkampagnen geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-19)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Test / Pilot | Onlinezahlungen | Stripe, SumUp und Worldline Saferpay in der DEV-Sandbox getestet, Paket auf Stage. Payrexx zurückgestellt. Live-TWINT und Karten je Vertrag offen. | [1](CLUBUNIO-PAYMENT-SANDBOX-20261207.md) |
| Test / Pilot | Zahlungsrouting | Konten, Verwendungszwecke und Ereignisse getestet. Die produktive Freischaltung des Checkouts ist separat zu prüfen. | [1](CLUBUNIO-PAYMENT-EVENTS-DEV-20261207.md) |
| Test / Pilot | Spendenanbieter | RaiseNow-Initialisierung simuliert. Empfang und Verbuchung echter Spenden offen. | [1](CLUBUNIO-RAISENOW-INITIALIZATION-DEV-20261206.md) |
| Zusatz-App | Frappe Payments | Zahlungsanbieter für Frappe. Verhältnis zum bestehenden ClubUnio-Zahlungsrouting klären. | [1](https://github.com/frappe/payments) |
| Zusatz-App | Non Profit | Mitgliedschaft und Spenden als mögliche Ergänzung. Version und doppelte Mitgliederführung prüfen. | [1](https://github.com/frappe/non_profit) |
| PROD | Zahlungsinfrastruktur | Integrationsrahmen und sieben Zahlungstabellen ausgeliefert. Bei der PROD-Abnahme leer, Simulation und Sandbox ausgeschaltet. Kein Beleg für Livezahlungen. | [Release](CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md) |
| Geplant | Spendenkampagnen und Abgleich | Integration P3–P6 · F2 · SHOP-03 · Spendenkampagnen mit Ziel, Zweckbindung, Einmal- und Dauerspende, Link, QR und vertraglich freigegebenem TWINT ergänzen. Historie, Dank und Jahresbestätigung aus bestätigten Eingängen bilden. Ticketing, Shop und Reservationen nutzen dasselbe Routing. Gebühren, Erstattungen und Nettoeingang je Anbieter in ERPNext abstimmen. | [Modul 19](CLUBUNIO-PRODUKTROADMAP.md#modul-19) |

<a id="modul-20"></a>

### 20. Sponsoring und Partnerportal

Sponsorenlauf vorhanden. Vertrags- und Partnerportal geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-20)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Sponsorenlauf | Anlass, Teilnehmende, Zusagen, Helfer und persönliche Links. Mobile Freigabe separat. | [1](CLUBUNIO-SPONSOR-RUN.md) · [2](CLUBUNIO-MOBILE-SPONSOR.md) |
| Umgesetzt | Sponsorenabrechnung | Zusagen abrechnen und Belege prüfen. ERPNext-Parität offen. | [1](CLUBUNIO-SPONSOR-BILLING.md) · [2](CLUBUNIO-MOBILE-SPONSOR-BILLING.md) |
| ERP-Basis | CRM · Interessenten | Leads und Kontakte mit Herkunft, Wiedervorlagen und Verkaufschancen. Vereinsdaten strikt vom Betreiber trennen. | [1](https://docs.frappe.io/erpnext/crm) · [2](CLUBUNIO-ERPNEXT-PRODUCTION-20261203.md) |
| ERP-Basis | CRM · Akquise | Kampagnen und Verkaufsphasen bis zur Offerte. Frappe empfiehlt für künftige Versionen den Wechsel zu Frappe CRM. | [1](https://docs.frappe.io/erpnext/crm) |
| Geplant | Sponsoringverträge | B1/B2 mit Paketen, Laufzeiten, Gegenleistungen, freien und exklusiven Werbeflächen, Raten und Verlängerung. Vertragsablauf noch abzunehmen. | [Modul 20](CLUBUNIO-PRODUKTROADMAP.md#modul-20) |
| ERP-Basis | ERP-Portal | Zugriffe für Geschäftspartner einrichten. Bestehende ClubUnio-Mitgliederrechte separat abbilden. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) |
| Zusatz-App | Frappe CRM | Eigenständige Kontakt- und Dealverwaltung mit ERPNext-Integration. Für Vereinsakquise vor Ausbau des alten CRM bewerten. | [1](https://docs.frappe.io/crm/erpnext) · [2](https://docs.frappe.io/erpnext/crm) |
| Geplant | Partnerflächen und Raten | B1 B2 · W4 · Einzel-, Spieler-, Team-, Platz- und Bandensponsoring in CRM und ERPNext abbilden. Exklusive Flächen, freie Plätze, Mehrjahresverträge, Raten und automatische Rechnungsentwürfe führen. Newsletter-Anzeigen und Website an Kanalrechte binden. Ertrag je Saison und Partner auswerten. | [Modul 20](CLUBUNIO-PRODUKTROADMAP.md#modul-20) |

<a id="modul-21"></a>

### 21. Clubhaus, Kasse und Beschaffung

Speisekarte und Raumreservation vorhanden. ERPNext-POS und Einkauf als Basis. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-21)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Clubhausbetrieb | Öffnungszeiten und Speisekarten pflegen, Dokumente aufbereiten. | [1](CLUBUNIO-CLUBHOUSE.md) · [2](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md) |
| Umgesetzt | Raumreservationen | Anfragen, Kapazitäten, Ressourcen und Benachrichtigungen koordinieren. | [1](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md) · [2](CLUBUNIO-CLUBHOUSE-NOTIFICATIONS.md) |
| ERP-Basis | POS · Kassenbetrieb | Kassenprofil und Schicht eröffnen, Artikel erfassen, Verkauf abschliessen und Beleg ausgeben. Pilot mit Preisen und Kassenrechten nötig. | [1](https://docs.frappe.io/erpnext/point-of-sale) |
| ERP-Basis | POS · Abschluss | Schicht abschliessen, Zahlarten und Differenzen abgleichen. Buchungs- und Lagerwirkung im Verein testen. | [1](https://docs.frappe.io/erpnext/point-of-sale) |
| Unbelegt | POS · Terminal und Clubhaus | Keine belegte Verbindung von Speisekarte, TWINT-Terminal, Verkauf und Tagesabschluss im ClubUnio-Betrieb. | [1](https://docs.frappe.io/erpnext/point-of-sale) · [2](CLUBUNIO-PAYMENT-SANDBOX-20261207.md) |
| ERP-Basis | Einkauf | Materialbedarf, Lieferantenofferten, Bestellungen, Wareneingang und Eingangsrechnungen. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Lagerwirtschaft | Lagerorte, Umbuchung, Bewertung und Nachbestellung. Verbindung zur persönlichen Materialausgabe offen. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Rückverfolgbarkeit | Chargen und Seriennummern für geeignete Artikel. Lagerstammdaten erforderlich. | [1](https://frappe.io/erpnext) |
| Geplant | B3 · Kassenschicht im Clubhaus | Preise, Lagerabgang, Storno und Tagesabschluss in ERPNext mit dem Vereinsbetrieb abgleichen. Terminal separat prüfen. | [Modul 21](CLUBUNIO-PRODUKTROADMAP.md#modul-21) |

<a id="modul-22"></a>

### 22. Website, Formulare und Anzeigen

WordPress und Joomla ausgeliefert, TYPO3 als Beta. Freier Editor offen. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-22)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | Clubhausbildschirm | Clubhausinhalte per Signage ausspielen. | [1](CLUBUNIO-CLUBHOUSE-SIGNAGE-PROMOTION-20261203.md) |
| Umgesetzt | Weitere Anzeigen | Trainingspläne, Busse und Anlagenstatus auf konfigurierten Displays. | [1](CLUBUNIO-SIGNAGE-FEEDS.md) · [2](CLUBUNIO-SIGNAGE-BUS-PERFORMANCE.md) |
| Umgesetzt | Website-API Organisation | Freigegebene Funktionen, Vorstand und Engagement über begrenzten Lesezugriff. | [1](CLUBUNIO-WEBSITE-ORGANISATION.md) |
| Test / Pilot | Website-API Sport | Teams und Trainings nach aktiver Saison und Plan. DEV und Stage dokumentiert. | [1](CLUBUNIO-WEBSITE-TEAMS.md) |
| PROD | W1 · Einbettung | Technischer Einstieg für freigegebene Einbettungen. Bei der Auslieferung keine aktiven Publikationen. Verein, Domain, Datensätze und Darstellung einzeln freigeben. | [Rollout](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/cms-rollout/README.md) · [Pakete](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/lang/de/website_addons.php) |
| Geplant | W2 · Pilotpaket | Vorhandene Pakete im Ziel-CMS eines Vereins mit realer Publikationsfreigabe, Vorschau, Teamfilter, Farben und Sprache abnehmen. | [Modul 22](CLUBUNIO-PRODUKTROADMAP.md#modul-22) |
| PROD | W3 · WordPress | Block und Shortcode. Geschütztes Paket 0.1.0. Installation und Freigabe je Website separat. | [Rollout](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/cms-rollout/README.md) · [Pakete](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/lang/de/website_addons.php) |
| PROD | W3 · Joomla | Site-Modul für Publikations-URL und Höhe. Geschütztes Paket 0.1.0. Installation und Freigabe je Website separat. | [Rollout](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/cms-rollout/README.md) · [Pakete](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/lang/de/website_addons.php) |
| PROD | W3 · TYPO3 | Inhaltselement für 13.4 LTS, Paket als Beta gekennzeichnet. Geschütztes Paket 0.1.0. Installation und Freigabe je Website separat. | [Rollout](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/cms-rollout/README.md) · [Pakete](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/lang/de/website_addons.php) |
| Geplant | W3 · Formulare | Mitgliedschaft und Probetraining an bestehende Anmeldung anbinden. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | W4 · Weitere Inhalte | Sponsorenflächen und öffentliche Agenda je Verein veröffentlichen. Kanalrechte und Ablauf prüfen. | [Modul 22](CLUBUNIO-PRODUKTROADMAP.md#modul-22) |
| Unbelegt | Freier Formularbau | Kein allgemeiner Editor für bezahlte Bestellungen, Umfragen und anonymes Feedback belegt. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Zusatz-App | Frappe Builder | Visueller Seitenbau. Eigenständige Option neben dem CMS-Plan W1 bis W4. | [1](https://frappe.io/products) |
| Geplant | Baukasten und CMS | W1–W4 · LC-02/03 · Frappe Builder als optionalen Website-Baukasten mit Vereinsvorlagen prüfen. Bestehende CMS-Pakete und dieselben freigegebenen Daten für Kalender, Tickets, Buchungen, Spenden und Partnerflächen verwenden. | [Modul 22](CLUBUNIO-PRODUKTROADMAP.md#modul-22) |

<a id="modul-23"></a>

### 23. Rollenassistenten und Fachabfragen

Vereinsassistent, Beleganalyse und Menüfunktionen. Rollenübergreifende Werkzeuge geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-23)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | Beleganalyse | Spesenbelege auslesen und Ergebnisse prüfen. | [1](CLUBUNIO-SFV-EXPENSE-20261218.md) · [2](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Trainingsplanung mit KI | Trainingswissen im freigegebenen Vereinskontext verwenden. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md) |
| PROD | Vereinsassistent | Fragen im Rahmen der jeweiligen Fach- und KI-Rechte bearbeiten. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-ASSISTANT.md) |
| PROD | Speisekarte importieren | Menü aus einem Dokument aufbereiten und vor Veröffentlichung prüfen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md) |
| PROD | Menübilder | Bilder für Clubhausangebote erstellen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-CLUBHOUSE-MENU-IMAGES-20261203.md) |
| Geplant | KI-08 · Rollenassistenten | Berichte und Entwürfe für Vorstand, Sportleitung und Geschäftsstelle vorbereiten. | [KI-Plan](CLUBUNIO-ROADMAP.md) |
| Geplant | KI-09 · Kontrollierte Werkzeuge | Fachabfragen ausschliesslich über erlaubte Werkzeuge ausführen. | [KI-Plan](CLUBUNIO-ROADMAP.md) |

<a id="modul-24"></a>

### 24. Vereinsshop und Verkauf

ERP-Verkauf als Basis. Webshop-Pilot geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-24)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| ERP-Basis | Verkauf | Preislisten, Offerten, Kundenaufträge, Lieferung, Rechnung und Rückgabe für Vereinsartikel. | [1](https://frappe.io/erpnext) |
| Zusatz-App | Frappe Webshop | SHOP-01–03 sehen DEV-Test und Stage-Pilot vor. Bestellung, Lager, Kasse und Rückgabe vor Vereinsfreigabe prüfen. | [1](https://github.com/frappe/webshop) · [Modul 24](CLUBUNIO-PRODUKTROADMAP.md#modul-24) |
| Geplant | SHOP-01–03 · Vereinsshop | Fanartikel, Varianten, Mitgliederpreise, Abholung, Versand, Rückgabe und Bestellstatus im Web und in der App. | [Modul 24](CLUBUNIO-PRODUKTROADMAP.md#modul-24) |
| Geplant | SHOP-04 · Betreiber-Shop | Separater Entscheid über Abonnemente und Zusatzmodule. Kein Bestandteil des Vereinspiloten. | [Shop](CLUBUNIO-PLATTFORM-VEREINE-PLAN.md) |

<a id="modul-25"></a>

### 25. Einrichtung, Support und Plattformbetrieb

Persönliche Offerte, Support und Hilfe. Eskalation im Pilot. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-25)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Vereinsdesign | Farbwelt, helle und dunkle Darstellung sowie Bedienung mit Tastatur. | [1](CLUBUNIO-WORK-HUB.md) · [2](CLUBUNIO-BACKEND-THEME.md) |
| PROD | Hilfebibliothek | 82 Web- und 46 App-Anleitungen je Sprache, Deutsch und Englisch. | [1](CLUBUNIO-HELP-RELEASE-20261222.md) |
| Umgesetzt | Support | Tickets, kontextbezogene Hilfe und optionale Diagnosedaten. | [1](CLUBUNIO-SUPPORT-WORKSPACE.md) · [2](CLUBUNIO-SUPPORT-DIAGNOSTICS-UPDATES.md) |
| Umgesetzt | Dateischutz | Private Vereinsablage, geschützte Übertragung und Uploadprüfung je Einrichtung. | [1](CLUBUNIO-TENANT-STORAGE.md) · [2](CLUBUNIO-WEBSITE-SECURITY-20261211.md) |
| PROD | Webschutz | Cloudflare-Schutz für den freigegebenen öffentlichen Zugriff. | [1](CLUBUNIO-CLOUDFLARE-SECURITY-20261213.md) |
| Umgesetzt | Eigene API | Vereinsbezogene Ressourcen, Berechtigungen und technische Zugänge. | [1](CLUBUNIO-API.md) · [2](CLUBUNIO-API-TENANT-BOUNDARIES.md) |
| Betreiber | Vereinsverwaltung der Plattform | Mandanten einrichten. Vertrags- und Abrechnungsvorschau lokal dokumentiert. Öffentlicher Selbststart offen. | [1](CLUBUNIO-PLATFORM-PROVISIONING.md) · [2](CLUBUNIO-PLATFORM-SUBSCRIPTIONS.md) |
| Betreiber | Einführung und Migration | Daten zuordnen, importieren und Prüffälle nachbearbeiten. | [1](CLUBUNIO-PLATFORM-RELATIONAL-IMPORTS.md) · [2](CLUBUNIO-MIGRATION-REVIEW-LIST-20261202.md) |
| Betreiber | E-Mail-Einrichtung | Vereinsspezifische Absender und SMTP-Konfiguration. | [1](CLUBUNIO-PLATFORM-TENANT-SMTP.md) |
| Betreiber | Betriebsüberwachung | Zustand und Auslieferungen prüfen, Wiederherstellung und Release kontrollieren. | [1](CLUBUNIO-PLATFORM-LIVE-MONITORING.md) · [2](CLUBUNIO-PROD-RELEASE-GATE.md) |
| Betreiber | ERPNext-CRM des Betreibers | Anfragen von der ClubUnio-Website übernehmen. Getrennt von Vereinskontakten. | [1](CLUBUNIO-WEBSITE-CRM-20261203.md) |
| Betreiber | ERPNext-Support des Betreibers | Kunden und Tickets über die ClubUnio-Oberfläche bearbeiten. | [1](CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md) |
| ERP-Basis | Kundendienst | Anfragen und Bearbeitung für Vereinspartner. Bestehender ClubUnio-Support bleibt getrennt. | [1](https://frappe.io/erpnext) · [2](CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md) |
| ERP-Basis | Kommunikation und Telefonie | ERP-Kommunikation und Telefonieanbindung je Anbieter. Einrichtung offen. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) |
| ERP-Basis | Massenvorgänge und Hilfswerkzeuge | ERP-Daten gesammelt bearbeiten. Rollen und Schutz vor Doppelverarbeitung prüfen. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) |
| ERP-Basis | Integrationen und EDI | Schnittstellen und elektronischen Datenaustausch je konkretem Partner prüfen. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) |
| ERP-Basis | Frappe Framework | Datenmodelle, Formulare, Rollen und Workflows für Freigaben konfigurieren. | [1](https://docs.frappe.io/framework/user/en) |
| ERP-Basis | Ausgaben und Automatisierung | Berichte, Druckformate, Benachrichtigungen und Schnittstellen je Site einrichten. | [1](https://docs.frappe.io/framework/user/en) |
| Zusatz-App | Frappe Helpdesk | Tickets und Supportabläufe. Nur bei nachgewiesenem Mehrbedarf gegenüber dem Betreiber-Support. | [1](https://frappe.io/products) |
| Zusatz-App | Frappe Drive | Gemeinsame Dateiablage. Bestehende Dokumentrechte und Aufbewahrung abgleichen. | [1](https://docs.frappe.io/drive) |
| Zusatz-App | Print Designer | Visuelle Druckvorlagen, etwa für Belege. QR-Layout separat testen. | [1](https://github.com/frappe/print_designer) |
| Zusatz-App | Raven | Teamkommunikation aus dem Frappe-Umfeld. Überschneidung mit Vereinschat. | [1](https://frappe.io/products) |
| Betreiber | ERP-Administration mit MFA | Protokollierter Supportzugang für den Betreiber technisch auf PROD ausgeliefert. Vereinsbindung und Widerruf auf Stage geprüft. | [Rollen](https://github.com/davide-peixoto/clubunio/blob/64310b48e817381c5d1abfc903111ac38c9971f6/deploy/erp-global/README.md) |
| Test / Pilot | SUP · Eskalation und SLA | Fallzuweisung und Dashboard im Betreiber-ERP auf DEV und Stage erprobt. Keine allgemeine Freigabe je Verein. | [Support](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/CLUBUNIO-SUPPORT-FREIGABE-20261226.md) |
| Geplant | LC-01–03 · ClubUnio Studio | Onboarding, Helferanmeldung, Materialantrag und Genehmigungen als kontrollierte Vorlagen erproben. | [Studio](CLUBUNIO-PLATTFORM-VEREINE-PLAN.md) |
| Geplant | Einrichtungsprofile | Q1 Q3 · LC-01 · Einrichtungsprofile Einfach, Standard und Erweitert anbieten. Für regelmässige Verbandsmeldungen eine zusätzliche Ansicht mit Modul 28 anbieten. Profile steuern Navigation und Hilfen. | [Modul 25](CLUBUNIO-PRODUKTROADMAP.md#modul-25) |
| Betreiber | Anleitungsredaktion | Web und App in DE/EN getrennt bearbeiten. Zweite Person prüft und veröffentlicht die jeweilige Fassung. | [Redaktion](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/CLUBUNIO-HELP-LIBRARY-20261226.md) |

<a id="modul-26"></a>

### 26. Ausbildung, Personal und Sonderbedarf

Frappe Learning und HR als Optionen. Anerkennungsprozess geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-26)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| ERP-Basis | Produktion | Stücklisten, Materialverbrauch und Fertigungsaufträge bei eigener Produktion. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Fremdfertigung | Material für externe Verarbeitung bereitstellen und Rücklieferung abbilden. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) |
| ERP-Basis | Qualitätsmanagement | Prüfungen und Qualitätsprozesse beispielsweise beim Wareneingang. | [1](https://frappe.io/erpnext) |
| Zusatz-App | Frappe HR · Personal | Personalakten, Absenzen, Schichten und Anwesenheit. Anstellung und freiwillige Mithilfe trennen. | [1](https://docs.frappe.io/hr) |
| Zusatz-App | Frappe HR · Lohn | Lohnabrechnung und Gehaltsbestandteile. Schweizer Eignung und Freigabe offen. | [1](https://docs.frappe.io/hr) |
| Zusatz-App | Frappe Learning | Kursinhalte und Schulungen für Trainer oder Funktionäre. | [1](https://frappe.io/products) |
| Zusatz-App | Frappe Education | Ausbildungsorganisation für Akademien. Abgrenzung zur Teamplanung erforderlich. | [1](https://docs.frappe.io/education) |
| Test / Pilot | Frappe Wiki | Redaktion und Freigabe im isolierten Testbetrieb. Produktive Vereinsartikel liegen in ClubUnio. | [Wiki-Pilot](https://github.com/davide-peixoto/clubunio/blob/0860d3325fe034ddbb8125fc9e41d9ac07d2bcea/deploy/CLUBUNIO-SUPPORT-FREIGABE-20261226.md) |
| Zusatz-App | Frappe Lending | Darlehensverwaltung. Kein bestätigter Vereinsbedarf oder Betriebsauftrag. | [1](https://frappe.io/products) |
| Geplant | Kursnachweise | B4 · S1 · VA-02 · Kursbescheinigungen und Zertifikate mit Aussteller, Gültigkeit und Verlängerung an das gemeinsame Nachweisregister übergeben. | [Modul 26](CLUBUNIO-PRODUKTROADMAP.md#modul-26) |

<a id="modul-27"></a>

### 27. Jugend+Sport und Nationale Datenbank Sport (NDS)

Präsenzlisten vorhanden. CSV geplant, API-Zugang gesperrt. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-27)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Geplant | JS-01 · Personen und Identifikation | Dossier und U18-Zuordnung aus M1/M2 nutzen. NDS-Personennummer getrennt von Mitgliedsnummer, AHV und PEID führen. Vorhandene Felder zuerst prüfen. Unklare Dubletten sperren. Eine Dossierberechtigung allein erlaubt keinen AHV-Sammelexport. | [Modul 27](CLUBUNIO-PRODUKTROADMAP.md#modul-27) |
| Geplant | JS-02 · Angebote, Kurse und Lager | Angebots- und Kurs- oder Lagernummer, Sportart, Nutzergruppe, Zeitraum, Teams, Teilnehmende und J+S-Coach mit der Saison verbinden. Je Angebot festhalten, ob NDS oder ClubUnio die Aktivitäten führt. Bei NDS-Führung keinen ersetzenden Aktivitätsexport anbieten. | [Modul 27](CLUBUNIO-PRODUKTROADMAP.md#modul-27) |
| Geplant | JS-03 · Leitende und Anerkennungen | Bestehende Vereinsfunktionen und S1 um Anerkennungen, Gültigkeit, Weiterbildung und Nachweise ergänzen. Fehlende oder ablaufende Qualifikationen melden. Leiterfunktion und Beitragsberechtigung in der NDS prüfen lassen. | [Modul 27](CLUBUNIO-PRODUKTROADMAP.md#modul-27) |
| Geplant | JS-04 · Aktivitäten aus der Sportplanung | Trainings, Trainingstage und Wettkämpfe aus S1/S2 vorschlagen. SFV-Verschiebungen und Absagen berücksichtigen. Datum, Zeit, Dauer, Ort und Fokus je Typ, Sportart und Nutzergruppe prüfen. Spielplan allein belegt keine Durchführung. | [Modul 27](CLUBUNIO-PRODUKTROADMAP.md#modul-27) |
| Geplant | JS-05 · Anwesenheitskontrolle (AWK) | Trainer bestätigen effektive Präsenz von Teilnehmenden und Leitenden in der bestehenden App. Zusagen, Absenzen und fehlende Antworten getrennt führen. Vor AWK NDS-Personennummer, Funktion, Aktivität und vollständige Zuordnung prüfen. Lagertage gesondert behandeln. | [Modul 27](CLUBUNIO-PRODUKTROADMAP.md#modul-27) |
| Geplant | JS-06 · CSV-Dateien nach BASPO-Vorlage | Vorlagen versionieren, Kopfzeilen und Spaltenfolge unverändert übernehmen. Personen als UTF-8 und gemäss aktuellem Merkblatt höchstens 200 pro Datei. Bei neu zur Organisation kommenden Personen AHV oder PEID und Geburtsdatum prüfen. Aktivitäten nur für unterstützte Kurse exportieren. AWK für Kurs oder Lager erst nach bestätigtem NDS-Bestand. Personenimport Kaderbildung als separates Format führen. | [Modul 27](CLUBUNIO-PRODUKTROADMAP.md#modul-27) |
| Geplant | JS-07 · Export und Abschluss | Zum Abschluss vollständig prüfen, letzte Exportversion vergleichen, betroffene Daten und Überschreibungswarnung anzeigen. J+S-Coach bestätigt Freigabe, Upload und Ergebnis getrennt. Kurzzeitig geschützter Download, Protokoll ohne Personeninhalte. Änderungen entwerten die Freigabe. Nacharbeiten wie Lagertage ohne J+S-Aktivitäten in der NDS dokumentieren. | [Modul 27](CLUBUNIO-PRODUKTROADMAP.md#modul-27) |
| Geplant | JS-08 · J+S-Cockpit | V1 zeigt aktive Kurse, Teilnehmende, Leitende, auslaufende Anerkennungen, fehlende Nummern, ungeklärte Präsenzen und exportbereite Kurse. Berechtigte gelangen zur gefilterten Prüfliste. Erinnerungen je Fall nur einmal auslösen. | [Modul 27](CLUBUNIO-PRODUKTROADMAP.md#modul-27) |
| Geplant | JS-09 · Förderbeiträge und ERPNext | Erst nach fachlicher Prüfung der gültigen Regeln eine versionierte, unverbindliche Prognose je Kurs, Mannschaft und Saison erstellen. Zusprache, Eingang und Differenz separat führen. F1/F2 nutzen bestehende Kostenstellen, Budgets und CAMT im ERP. Prognosen erzeugen keine Buchung. | [Modul 27](CLUBUNIO-PRODUKTROADMAP.md#modul-27) |
| Geplant | JS-10 · Reglementshilfe | KI-05/06 für freigegebene J+S-Reglemente und anonymisierte Fehlercodes verwenden. Antwort mit Version und Fundstelle oder Rückfrage. FLOW-10 darf anonyme Prüfhinweise zu fehlenden Präsenzen, Leiterfristen und Kursabschluss erläutern. Keine Personendossiers, AHV, PEID oder Exportdateien ans Modell. Validierung und Berechnung bleiben regelbasiert. | [Modul 27](CLUBUNIO-PRODUKTROADMAP.md#modul-27) |
| In Klärung | JS-11 · Partnerschaft und Zugang | BASPO, Ticket JS-106084 vom 28.12.2026. Die Standard-API liefert ausschliesslich Daten aus der NDS zur Kaderbildung für J+S- und esa-Partnerorganisationen mit gültigem Vertrag. Rückfragen zu direkter Partnerschaft, Dienstleisterrolle, Vereinsautorisierung, künftiger Jugendausbildung und Pilotprojekten versandt. Antwort darauf ausstehend. | [BASPO](CLUBUNIO-JS-BASPO-ANFRAGE.md) |
| Gesperrt | JS-12 · NDS-Export zur Kaderbildung | Nur optionaler Lesezugriff auf die Kaderbildung nach schriftlicher Zulassung, gültigem Vertrag und geklärtem Mandat. Umfang, Widerruf und Wiederholung in der Abnahmeumgebung testen. Keine API für Jugendausbildung und keine Schreibzugriffe auf die NDS. Der Coach lädt die offiziellen CSV-Dateien manuell in der NDS hoch. | [BASPO](CLUBUNIO-JS-BASPO-ANFRAGE.md) |

<a id="modul-28"></a>

### 28. Verbandsanbindungen, Lizenzen und Qualifikationen

Verbandsdatenabgleich vorhanden. Mandate und Lizenzregister geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-28)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Geplant | VA-01 · Partner und Mandat | V3 M1 B1 · Verein, Regional- oder Landesverband und Partner mit externer Kennung verbinden. Funktionen, Delegierte, Laufzeit, Zweck, Datenfelder und Widerruf je Beziehung festlegen. Eine Hierarchie vererbt keine Rechte. | [Modul 28](CLUBUNIO-PRODUKTROADMAP.md#modul-28) |
| Geplant | VA-02 · Lizenzen und Qualifikationen | S1 M1 JS-03 · Ein gemeinsames Register für Spieler- und Trainerlizenzen, Diplome, Anerkennungen und Weiterbildung mit Quelle, Beleg, Gültigkeit und Prüfstatus nutzen. Module 10, 26 und 27 referenzieren denselben Nachweis. | [Modul 28](CLUBUNIO-PRODUKTROADMAP.md#modul-28) |
| Geplant | VA-03 · Fristen und Verlängerung | V1 A2 KI-04 · Ablauf etwa 60 Tage vorher melden, fehlende Belege anfordern und Verlängerung verfolgen. KI darf einen Erinnerungstext entwerfen. Nur bestätigte Entscheide ändern die Spielberechtigung. | [Modul 28](CLUBUNIO-PRODUKTROADMAP.md#modul-28) |
| Geplant | VA-04 · Meldungen und Spielpläne | S2 S3 A2 · Bestehende SFV-Spielpläne nutzen. Meldelisten, Resultate und Mutationen mit Vorschau, Differenzen und Quittung je Verband über freigegebene Formate oder Schnittstellen austauschen. Unklare Zuordnungen zur Prüfung vorlegen. | [Modul 28](CLUBUNIO-PRODUKTROADMAP.md#modul-28) |
| Geplant | VA-05 · Beiträge und Abrechnung | F1 F2 · Mitgliedschaft, Saison, Lizenzgebühren und Verbandsbeiträge je Team abstimmen. Eingangsrechnung und Kostenstelle in ERPNext zuordnen. Rechnungsentwürfe für zulässige Weiterbelastungen separat freigeben. | [Modul 28](CLUBUNIO-PRODUKTROADMAP.md#modul-28) |
| Geplant | VA-06 · Partneraustausch | B1 A1 V3 · Freigegebene Dokumente, Nachrichten und aggregierte Saisonberichte über das Partnerportal teilen. Frappe Insights optional prüfen. Kleine Gruppen vor Rückschlüssen schützen. Freigaben protokollieren und befristen. | [Modul 28](CLUBUNIO-PRODUKTROADMAP.md#modul-28) |

<a id="modul-29"></a>

### 29. ClubUnio Automation mit Frappe Flow

Einzelne Freigaben vorhanden. Frappe Flow und hybride KI geplant. [Konzept und Abnahme](CLUBUNIO-PRODUKTROADMAP.md#modul-29)

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Geplant | FLOW-01 · Bestand prüfen | Etappe 1 · KI-01 LC-01. Je Site Frappe-Version, Verfügbarkeit von Frappe Flow (Beta), Automation Flow, ERPNext Workflows und gemeinsamem Flow-Server erfassen. Isolation und Neustart prüfen. Bei fehlender Unterstützung den manuellen Weg erhalten. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-02 · Lokaler DEV-Pilot | Etappe 1 · KI-02/03. Ollama über kompatiblen Endpunkt mit synthetischen DE/EN-Fällen testen. Werkzeugwahl, Argumente, Kontextgrenzen und Abbruch je Modell messen. Modelle ohne Werkzeugnachweis nur für Text verwenden. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-03 · Hybride KI | Etappe 1 · KI-01/06/07. Bestehendes ClubUnio-Gateway erzwingen. Ollama lokal, OpenAI nur für ausdrücklich erlaubte Aufgaben, Datenklassen und Vereine mit Budget. Lokalmodus umfasst Hilfsmodelle und Suche. Bei Ausfall stoppen, kein automatischer externer Ersatz. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-04 · Mandanten und Rollen | Etappe 1 · V3 Q2 KB-03/04. Quellen vor Abruf nach Verein und Rolle filtern. Keine ungeprüften Wissensbestände an Agenten geben. Zeitaufträge mit minimalen Dienstrechten ausführen. Entzug bei jedem Schritt erneut prüfen. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-05 · Kontrollierte Werkzeuge | Etappe 1 · KI-08/09. Nur benannte ClubUnio-API-Aktionen mit validierten Parametern, Mandat und eindeutiger Vorgangs-ID zulassen. Keine freien Schreibwerkzeuge. Vorschlag und Ausführung trennen. Jede Änderung am Entwurf entwertet die Freigabe. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-06 · Finanzen und Rechnungen | Etappe 2 · F1 F2 M3. Fehlende Belege und Abweichungen erklären, Beitragsrechnung entwerfen, bei Budgetüberschreitung zweite Freigabe verlangen. ERPNext rechnet und gleicht CAMT ab. Keine autonome Buchung oder Zahlung. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-07 · Visueller Editor | Etappe 2 · LC-01–03. In ClubUnio Studio Auslöser, Zeitplan, Bedingungen, Rollen, mehrstufige Freigaben, Fristen und Fehlerpfad konfigurieren. Vor Veröffentlichung simulieren, Version speichern und Rückkehr zur Vorversion testen. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-08 · Vereinsvorlagen | Etappe 2 · M1–M3 V2 V3. Aufnahme mit Begrüssungs- und Beitragsentwurf, Austritt mit Materialrückgabe und Rechteprüfung sowie überfällige Beschlüsse mit Wiedervorlage abbilden. Vorlagen je Verein kopieren und pausieren. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-09 · Partner und Beschaffung | Etappe 3 · B1–B3 ERP P8. Sponsorvertrag 90 Tage vor Ende vorlegen. Bei Mindestbestand im Clubhaus Bestellvorschlag aus Lager und offenen Bestellungen bilden. Einkauf und Partnerkontakt bleiben Freigabeschritte. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-10 · Sport, Vorstand und J+S | Etappe 3 · S1–S3 V2 VA-03 JS-07/10. Bei Spielverschiebung Platz, Bus und Kamera prüfen, bei Lizenzablauf erinnern und offene Beschlüsse zusammenfassen. Beim Kursabschluss regelbasierte Exportprüfung anstossen. Nur anonymisierte Fehler erklären, keine NDS-Übertragung. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-11 · Betrieb und Qualität | Ab Etappe 1 · KI-07 Q2. Laufprotokoll ohne Personendaten mit Vorlage, Version, Ergebnis, Freigabe, Laufzeit, Kosten und Fehlergrund führen. Korrekturquote, p95-Laufzeit und Budget je Verein überwachen. Versuche begrenzen und Notstopp testen. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
| Geplant | FLOW-12 · Pilot und Freigabe | Etappe 3, Ausbau in 4 · KI-10 Q2 Q3. Nach DEV zwei isolierte Stage-Vereine, manipulierte Eingaben, Ausfall, Wiederanlauf und Doppelereignis prüfen. Verantwortliche nehmen jeden Ablauf separat ab. PROD erst nach eigenem Release-Gate mit dokumentiertem Rückweg. | [Modul 29](CLUBUNIO-PRODUKTROADMAP.md#modul-29) |
