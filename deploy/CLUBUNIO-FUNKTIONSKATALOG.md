# ClubUnio · Funktionskatalog und Vergleich mit CluFo

Stand 24.12.2026 · 182 Einträge in 12 Bereichen · 20 Vergleichsfelder

Für Schweizer Fussballvereine mit vielen Teams lohnt sich die ClubUnio-Demo vor allem wegen der Verbindung von SFV-Spielplan, Platzbelegung, Kameraplanung und Spesenprüfung. Für einen Verein, der heute selbst starten, Zahlungen online einziehen und Helferschichten automatisch besetzen möchte, bietet CluFo den besser dokumentierten Einstieg.

ERPNext erweitert den möglichen Umfang erheblich. Der Vereinspilot hat einen Kontenplan und geprüfte Leserollen, aber noch keinen freigegebenen Web- und Buchungsbetrieb. POS, Einkauf, Projektkosten und Vereins-CRM deshalb bei der Produktplanung berücksichtigen und erst nach Abnahme anbieten.

[Filteransicht im Browser öffnen](CLUBUNIO-FUNKTIONSKATALOG.html)

## Leseschlüssel

Bestandsaufnahme auf Ebene der fachlichen Abläufe und Produktmodule. Grundlage sind der lokale Arbeitsstand von ClubUnio mit HEAD 1cbca7f8 einschliesslich lokaler Plan- und Pilotdokumente, Releasebelege, ERPNext 16, ausgewählte Frappe-Apps und die öffentlichen Anbieterangaben von CluFo. Keine Liveprüfung der Mandanten und kein angemeldeter CluFo-Test. Nicht genannte Anbieterfunktionen bleiben offen. Die Zeilen zählen auch Teilprozesse, Optionen und Lücken. Sie ergeben weder einen Fertigstellungsgrad noch eine Rangliste.

| Stand | Anzahl | Bedeutung |
| --- | --- | --- |
| PROD | 34 | Für mindestens einen Verein oder als Backend-Funktion produktiv belegt. Rollen, App-Version und Einrichtung gelten weiterhin. |
| Umgesetzt | 70 | Implementierung oder Fachablauf dokumentiert. Keine Aussage zur aktuellen Aktivierung beim einzelnen Verein. |
| Test / Pilot | 9 | Konkreter DEV-, Stage- oder Sandbox-Nachweis. Die angegebene Grenze gilt. |
| Betreiber | 9 | Interne Plattform oder Betreiber-ERP. Der Text nennt den jeweiligen Einsatzstand. |
| Geplant | 11 | Arbeitspaket dokumentiert. Umsetzung oder Abnahme steht aus. |
| ERP-Basis | 29 | ERPNext 16 oder Frappe Framework bietet die Grundlage. ClubUnio-Vereinsbetrieb offen. |
| Zusatz-App | 16 | Eigenständiges Produkt. Keine Vereinsinstallation oder verbindliche Planung belegt. |
| Unbelegt | 4 | Vollständiger Ablauf in den geprüften Unterlagen nicht nachgewiesen. |

## Vergleich mit CluFo

[CluFo · Funktionen, FAQ und Tarife](https://clufo.ch/) · [CluFo · deutsche Tariftexte](https://clufo.ch/js/i18n.de.js?v=1) · [ClubUnio · Angebot und Hosting](../lang/de/marketing.php) · [ClubUnio · Roadmap](CLUBUNIO-ROADMAP.md) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` · Lokaler Beleg `CLUBUNIO-ERPNEXT-STAGE-PILOT.md` · [ERPNext · CRM-Ausblick](https://docs.frappe.io/erpnext/crm) · [Frappe · Produkte](https://frappe.io/products)

CluFo nennt monatliche Gegenwerte bei jährlicher Vorauszahlung und zwölf Monaten Laufzeit, exklusive MWST. Free CHF 0, Starter CHF 49, Base CHF 149, Smart CHF 199 und AI regulär CHF 299. AI kostet laut Einführungsangebot für die ersten 50 Vereine CHF 249 bei ununterbrochenem Abo. Verfügbarkeit des Angebots ungeprüft. Für Schichtplanung und Inventar ergeben sich mit Base CHF 1’788 pro Jahr, für automatische Einteilung und Push mit Smart CHF 2’388. Für ClubUnio dieselbe Mitgliederzahl, Einrichtung, Migration, Speicher, ERP, Zahlungsgebühren und Support einzeln offerieren lassen.

| Bereich | ClubUnio | CluFo laut Anbieter | Einordnung |
| --- | --- | --- | --- |
| Einstieg | Persönliche Demo und Angebot nach Mitgliederzahl, gleiche Kernfunktionen. Eltern, Trainer und Vorstand ohne Zusatzpreis pro Zugang. | Free bis 50 Mitglieder, ab Starter unbegrenzt. | CluFo ermöglicht einen direkten Test. Für Kostenvergleich fehlt eine ClubUnio-Offerte. |
| Sprachen und Hosting | DE und EN, Hosting und Sicherungen in der EU. | DE, FR, IT, EN. Daten in der Schweiz, einzelne Dienste in der EU. | CluFo bei französisch- oder italienischsprachigen Vereinen im Vorteil. |
| Mitglieder und Familien | U18-Rechte mit verifizierter Vertretung und Altersgrenze, Aufnahmeprüfung. | Familienprofile, Excel-Import, geführter Eintritt und automatische Teamzuweisung. | Beide decken Familien ab. Bei komplexer Vertretung ClubUnio vorführen. |
| Spielbetrieb | SFV-Saisonübernahme, Verschiebungen, Restfälle und Veo-Planung. | Serientermine, Saisonassistent ab Smart, Verbandsanbindung auf Anfrage. | ClubUnio dokumentiert den konkreteren SFV-Ablauf. |
| Anlagen | Teilplätze, Garderoben, Busse, Sperren und Konfliktprüfung. | Platz- und Raumreservierung, externe Buchung über die Website. | ClubUnio für interne Koordination, CluFo für öffentliche Vermietung prüfen. |
| Anlässe | Teilnahme und Absenzen, QR-Check-in in DEV und Stage. | Anmeldungen, Serien, Zusagen und Check-in. | Beide relevant. QR-Betrieb je Verein demonstrieren lassen. |
| Helfer | Helfer beim Sponsorenlauf und Teamaufgaben. | Schichtplanung ab Base, automatische Zuteilung und Erinnerungen ab Smart. | CluFo dokumentiert den umfassenderen Helferablauf. |
| Beiträge und Buchhaltung | QR-Rechnungen und bexio-Anbindung. ERPNext-Vereinssite im Pilot. | Basisbuchhaltung ab Free, Bankimport und Jahresabschluss ab Starter. Budget und Mahnwesen ab Base. | CluFo für sofortige integrierte Buchhaltung. ClubUnio bei bestehendem bexio prüfen. |
| CAMT | CAMT in ERPNext vorhanden. Vorschau mit ERPNextSwiss getestet, ONFUSE-Referenzabgleich für Vereine offen. | Bankimport zum Zahlungsabgleich angeboten. | CluFo bietet den Abgleich direkt an. Bei ClubUnio die Vereinsintegration bis zum Buchungsnachweis prüfen. |
| Spesen | Mobile Belege, Freigabe, SFV-Spielprüfung und Dressreinigung. | Ausgaben und Freigaben beschrieben. Vergleichbarer SFV-Ablauf unklar. | ClubUnio mit konkretem Praxisnachweis. |
| Onlinezahlungen | Provider-Sandbox und gesonderte Spendensimulation. | TWINT und Karten über Worldline, bezahlte Formulare, Spendenverbuchung ab Base. | CluFo bei öffentlich angebotenen Zahlungen vorn. |
| Sponsoring | Sponsorenlauf mit Abrechnung. Betreiber-CRM getrennt, Vereins-CRM offen. | Sponsorenlauf, Pakete, Verträge, Leistungen und Verlängerungen. | CluFo für Vertragsverwaltung. CRM allein deckt Gegenleistungen nicht ab. |
| Material | Dresssätze, persönliche Bestände, Quittungen, Rückgaben und Inventur. | Ab Base Bestände, Ausleihe, Rückgabe, Wartung und Berichte. | Stärken nach Einsatz. ERP-Lager nicht doppelt zählen. |
| Clubhaus und Kasse | Menüs, Reservationen und Bildschirme. POS als ERP-Basis. | Raumbuchung beschrieben, Kassenabschluss öffentlich unklar. | ClubUnio bei Clubhausabläufen gut belegt. Kein gesicherter POS-Vorsprung. |
| Einkauf und Projekte | Beschaffung, Lager, Projektzeit und Kosten als ERP-Basis. | Inventar und Budget belegt, durchgängiger Einkauf unklar. | Potenzial für ClubUnio nach Vereinsabnahme. |
| Kommunikation | Teamchat, Kampagnen, Termin-Push und Social Media je Freigabe. | Newsletter, Vorlagen, Social Media mit Freigaben, Push ab Smart. | Direkten Dialog und redaktionellen Versand getrennt vergleichen. |
| App | My SV Sissach für beide Stores belegt. Weitere Vereinsbuilds je Verein. | iPhone und Android laut Anbieter, Mitglieder-App ab Free. | Beide mobil. Vertriebsmodelle unterscheiden sich. |
| Website | Lese-API vorhanden. Einbettungen und drei CMS-Pakete geplant. | WordPress ab Starter, Kalender, Teams, Sponsoren und externe Buchung. | CluFo bei sofortiger Einbindung im Vorteil. |
| Formulare | Spezialisierte Anmeldung, Anfragen und Freigaben. | Eigene Formulare, Umfragen, Bestellungen und anonymes Feedback je Tarif. | CluFo bei frei konfigurierbaren Formularen. |
| KI | Rollenbasierte Funktionen für Training, Belege, Chat, Speisekarten, Wissen und Hilfe. | KI-Tarif für Fragen, Texte, Angebote und Anlässe, Schweizer Hosting laut Anbieter. | Je Anwendungsfall testen. Anzahl der Berechtigungen ist kein Qualitätsmass. |

## Empfohlene Abnahmen

1. ERP-Pilot abschliessen. Persönlichen Zugang und Rollenentzug nachweisen, Anfangssalden abstimmen, QR-Rechnung mit alter und neuer Referenz bis zur CAMT-Teilzahlung verfolgen und Hauptbuch gegen offene Posten prüfen.
2. POS mit einer Testschicht abnehmen. Verkauf, Storno, Lagerabgang, Kassendifferenz und Tagesabschluss zusammen prüfen. Terminal und Onlinezahlung getrennt behandeln.
3. Sponsoring vom Erstkontakt bis zur fälligen Gegenleistung testen. Vor einer Bindung an das alte ERPNext-CRM die angekündigte Entfernung in Version 17 und den Wechsel zu Frappe CRM prüfen.
4. Die CMS-Pakete W1 bis W4 am ersten Pilot-CMS abnehmen. Bei Helferschichten und frei konfigurierbaren Formularen zuerst mit Vereinen klären, wie häufig diese Abläufe vorkommen.

## Funktionskatalog

### 1. Mitglieder und Organisation

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Mitgliederdossier | Stammdaten, Beziehungen, Rollen und Historie je Person. | [1](CLUBUNIO-DOSSIER-TABS-20261202.md) |
| Umgesetzt | Mitgliedschaft und Austritt | Lebenszyklus im Dossier, Status und zeitliche Zuordnung. | [1](CLUBUNIO-DOSSIER-LIFECYCLE.md) |
| Umgesetzt | Stammdatenänderungen | Änderungen und Dokumente prüfen, konkurrierende Bearbeitungen erkennen. | [1](CLUBUNIO-MEMBER-CHANGES-DOCUMENTS.md) · [2](CLUBUNIO-MEMBER-CHANGE-CONFLICTS.md) |
| Umgesetzt | Dubletten | Personen kontrolliert zusammenführen und Beziehungen erhalten. | [1](CLUBUNIO-MEMBER-MERGE-20261203.md) |
| PROD | Elternzugriff und Kindersicht | Persönlicher Zugang und Wechsel zum berechtigten Kinderdossier. | [1](CLUBUNIO-PARENT-LOGIN-PROD-20261210.md) |
| PROD | Gesetzliche Vertretung | Automatische Rechte bis zum 18. Geburtstag nach Genehmigung und Verifikation. | [1](CLUBUNIO-U18-REPRESENTATIVE-ACCESS-20261210.md) |
| Umgesetzt | Rechnungsempfänger | Selbstzahler und Vertretungen getrennt vom Dossierzugriff behandeln. | [1](CLUBUNIO-BILLING-SELF-20261203.md) · [2](CLUBUNIO-REPRESENTATIVE-BILLING.md) |
| PROD | Selbstregistrierung | Konto im Vereinszugang anlegen. Mitgliedschaft erfordert Zuordnung und Prüfung. | [1](CLUBUNIO-SVS-PROD-GOLIVE-20261222.md) |
| Umgesetzt | Eintritt und Aufnahme | Onlineformular, Beilagen, Prüfung und Übernahme in den Verein. | [1](CLUBUNIO-REGISTRATION-FORM-20261202.md) · [2](CLUBUNIO-ADMISSIONS-20261203.md) |
| Umgesetzt | Mobile Anmeldungen | Status, Korrekturen und abgeschlossene Anmeldungen einsehen. | [1](CLUBUNIO-APP-REGISTRATION-CORRECTION-20261205.md) · [2](CLUBUNIO-REGISTRATION-COMPLETION-20261206.md) |
| Umgesetzt | Mitgliederverzeichnis | Mobile Suche und Dossieransicht nach Rolle. | [1](CLUBUNIO-MOBILE-MEMBER-DIRECTORY.md) · [2](CLUBUNIO-MOBILE-MEMBER-DOSSIER.md) |
| Umgesetzt | Vorstand und Funktionen | Ämter, Zuständigkeiten und Vorstandszuordnung abbilden. | [1](CLUBUNIO-CLUB-FUNCTION-BOARD.md) |
| Umgesetzt | Sportarten und Abteilungen | Vereinsstruktur mit Sektionen und sportneutralen Ressourcen. | [1](CLUBUNIO-SPORT-SECTIONS.md) · [2](CLUBUNIO-SPORT-NEUTRAL-FACILITIES.md) |
| Umgesetzt | Verbandsdaten | Organisationen abgleichen, Unterschiede prüfen und Zuordnungen bestätigen. | [1](CLUBUNIO-ASSOCIATION-DEEP-COMPARE-20261203.md) · [2](CLUBUNIO-ASSOCIATION-REVIEWED-20261203.md) |
| Umgesetzt | Digitaler Ausweis | Mitgliedsausweis in der App mit QR-Prüfung. | [1](CLUBUNIO-MEMBER-CARD-VERIFICATION.md) · [2](CLUBUNIO-MOBILE-MEMBER-ID-CARD.md) |
| Umgesetzt | Apple und Google Wallet | Passausgabe je Verein, abhängig von Schlüsseln und freigegebenem Betrieb. | [1](CLUBUNIO-APPLE-WALLET.md) · [2](CLUBUNIO-GOOGLE-WALLET.md) · [3](CLUBUNIO-WALLET-RUNTIME.md) |

### 2. Sport, Teams und Anlässe

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Saisonverwaltung | Saison auswählen, Mannschaften und Planung saisonbezogen führen. | [1](CLUBUNIO-SEASON-PLANNING.md) · [2](CLUBUNIO-SEASON-NAVIGATION.md) |
| Umgesetzt | Mannschaften und Trainer | Eigene Teams, Teamreihenfolge und Trainerzugang. | [1](CLUBUNIO-MOBILE-MY-TEAMS.md) · [2](CLUBUNIO-TEAM-ORDER-20261207.md) · [3](CLUBUNIO-TRAINER-WEB.md) |
| PROD | SFV-Spiele | Zugeordnete Spiele bis Saisonende übernehmen, Änderungen nachführen und Restfälle prüfen. | [1](CLUBUNIO-SFV-SEASON-AUTOMATION-20261207.md) |
| PROD | SFV-Spielnummern | Gedruckte Nummern bei Suche und Spesenprüfung berücksichtigen. | [1](CLUBUNIO-SFV-EXPENSE-20261218.md) |
| Umgesetzt | Trainingsplan | Aktiven Plan und Platzaufteilung wählen, wiederkehrende Trainings verwalten. | [1](CLUBUNIO-ACTIVE-TRAINING-PLAN.md) · [2](CLUBUNIO-TRAINING-HALVES.md) |
| Umgesetzt | Trainingsausfälle | Ausfälle und Wiederherstellung einzelner Trainings bearbeiten. | [1](CLUBUNIO-TEAM-TRAINING-CANCELLATIONS.md) · [2](CLUBUNIO-MOBILE-TRAINING-RESTORE.md) |
| Umgesetzt | Teamtermine | Einzeltermine, Einladungen sowie Gäste planen und Teilnahme bearbeiten. | [1](CLUBUNIO-TEAM-PLANNING.md) · [2](CLUBUNIO-TEAM-PLANNING-UI.md) |
| PROD | Termin-Push | Erstellung, Änderung, Absage und 24-Stunden-Erinnerung an berechtigte Geräte. Zustellung geräteabhängig. | [1](CLUBUNIO-TEAM-PLANNING-PUSH-20261222.md) |
| Umgesetzt | Kalender und Tagesansicht | Persönliche Termine, Trainings und Spiele im Web und mobil. | [1](CLUBUNIO-CALENDAR.md) · [2](CLUBUNIO-MOBILE-TODAY-CALENDAR.md) |
| Umgesetzt | Absenzen | Einmalige und wiederkehrende Abwesenheiten berücksichtigen. | [1](CLUBUNIO-ABSENCE-MANAGEMENT.md) · [2](CLUBUNIO-SERIES-ABSENCE-PERFORMANCE.md) |
| Umgesetzt | Präsenz und Statistik | Anwesenheiten gesammelt erfassen und eigene oder berechtigte Spielerstatistiken lesen. | [1](CLUBUNIO-MOBILE-PLANNING-STATISTICS.md) |
| Umgesetzt | Anlässe und Teilnahme | Zulassung und Teilnahmeberechtigung je Anlass prüfen. | [1](CLUBUNIO-EVENT-ELIGIBILITY.md) |
| Test / Pilot | QR-Check-in | Zeitfenster und Aushang mit QR-Code für Anwesenheitsbestätigung auf DEV und Stage belegt. | [1](CLUBUNIO-EVENT-CHECKIN-RELEASE.md) |
| Umgesetzt | Sponsorenlauf | Anlass, Teilnehmende, Zusagen, Helfer und persönliche Links. Mobile Freigabe separat. | [1](CLUBUNIO-SPONSOR-RUN.md) · [2](CLUBUNIO-MOBILE-SPONSOR.md) |
| Umgesetzt | Sponsorenabrechnung | Zusagen abrechnen und Belege prüfen. ERPNext-Parität offen. | [1](CLUBUNIO-SPONSOR-BILLING.md) · [2](CLUBUNIO-MOBILE-SPONSOR-BILLING.md) |
| Test / Pilot | Vereinschallenge | Persönliche mobile Challenge mit DEV-Nachweis. | [1](CLUBUNIO-MOBILE-PENALTY.md) |
| Unbelegt | Allgemeine Helferschichten | Helfer beim Sponsorenlauf belegt. Vereinsweite Schichtbörse mit automatischer Zuteilung offen. | [1](CLUBUNIO-MOBILE-SPONSOR.md) |

### 3. Anlagen, Material und Clubhaus

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Platzbelegung | Tages-, Wochen- und Monatsplanung mit Teilflächen und Zeitfenstern. | [1](CLUBUNIO-PITCH-PLANNING.md) · [2](CLUBUNIO-PITCH-FRACTIONS.md) · [3](CLUBUNIO-PITCH-WEEKLY-AREAS.md) |
| Umgesetzt | Platzgesuche | Anfragen zentral bearbeiten, Alternativen und Konflikte prüfen. | [1](CLUBUNIO-PITCH-REQUEST-INBOX-RELEASE.md) · [2](CLUBUNIO-FACILITY-UI.md) |
| Umgesetzt | Anlagenstatus | Sperrungen, manuelle Statuskorrektur und Zuständigkeit des Platzdienstes. | [1](CLUBUNIO-FACILITIES-STATUS-RELEASE.md) · [2](CLUBUNIO-CARETAKER-SCOPE.md) |
| Umgesetzt | Garderoben | Lokale Zuteilung bei der Spielplanung erhalten. | [1](CLUBUNIO-FACILITIES.md) · [2](CLUBUNIO-SFV-SEASON-AUTOMATION-20261207.md) |
| Umgesetzt | Vereinsbusse | Reservationen, Verfügbarkeit, Konflikte und mobile Anfragen. | [1](CLUBUNIO-BUS-RESERVATIONS.md) · [2](CLUBUNIO-MOBILE-FACILITIES-BUS.md) |
| Umgesetzt | Schlüsselbox | Zeitlich und persönlich begrenzter Zugriff mit passender Igloohome-Konfiguration. | [1](CLUBUNIO-IGLOOHOME-APP.md) · [2](CLUBUNIO-MOBILE-KEYBOX.md) |
| PROD | Veo-Kameraplanung | Spiele, Platz und Kamerafenster zusammenführen. Die Aufnahme wird in Veo vorbereitet. | [1](CLUBUNIO-VEO.md) |
| Umgesetzt | Materiallager | Persönliche und Mannschaftsbestände, Dresssätze, Grössen und Aufdrucke. | [1](CLUBUNIO-TEAM-MATERIAL.md) · [2](CLUBUNIO-MATERIAL-INVENTORY.md) |
| Umgesetzt | Ausgabe und Rücknahme | Übergabequittungen, Rückgaben und Verlauf je Bestand. | [1](CLUBUNIO-MATERIAL-RECEIPTS.md) · [2](CLUBUNIO-MATERIAL-RETURNS.md) · [3](CLUBUNIO-MATERIAL-HISTORY-20261203.md) |
| Umgesetzt | Inventur | Bestände prüfen und Saisonabschluss vorbereiten. | [1](CLUBUNIO-MATERIAL-INVENTORY-CONTRACT.md) · [2](CLUBUNIO-MATERIAL-INVENTORY.md) |
| Umgesetzt | Clubhausbetrieb | Öffnungszeiten und Speisekarten pflegen, Dokumente aufbereiten. | [1](CLUBUNIO-CLUBHOUSE.md) · [2](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md) |
| Umgesetzt | Raumreservationen | Anfragen, Kapazitäten, Ressourcen und Benachrichtigungen koordinieren. | [1](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md) · [2](CLUBUNIO-CLUBHOUSE-NOTIFICATIONS.md) |
| PROD | Clubhausbildschirm | Clubhausinhalte per Signage ausspielen. | [1](CLUBUNIO-CLUBHOUSE-SIGNAGE-PROMOTION-20261203.md) |
| Umgesetzt | Weitere Anzeigen | Trainingspläne, Busse und Anlagenstatus auf konfigurierten Displays. | [1](CLUBUNIO-SIGNAGE-FEEDS.md) · [2](CLUBUNIO-SIGNAGE-BUS-PERFORMANCE.md) |

### 4. Kommunikation, Büro und App

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | Vereins-App für iOS und Android | My SV Sissach 2.0.1, Build 56 in beiden Schweizer Stores geprüft. Andere Vereine brauchen eigene Freigaben. | [1](CLUBUNIO-SVS-PROD-GOLIVE-20261222.md) |
| PROD | Chatfreigabe | SV Sissach mit Rollen- und Kontaktregeln freigeschaltet. | [1](CLUBUNIO-SVS-PROD-GOLIVE-20261222.md) |
| Umgesetzt | Direkt- und Gruppenchat | Web und App, Antworten, Anhänge, Reaktionen und Lesestatus. | [1](CLUBUNIO-WEB-CHAT.md) · [2](CLUBUNIO-CLUB-CHAT-GROUPS.md) |
| Umgesetzt | Mitteilungen | Ankündigungen erstellen und Zielgruppen erreichen. | [1](CLUBUNIO-ANNOUNCEMENTS.md) |
| Umgesetzt | Kampagnen | Adressaten, Vorlagen, Versand und Fortschritt verfolgen. | [1](CLUBUNIO-CAMPAIGNS.md) · [2](CLUBUNIO-CAMPAIGN-OPERATIONS.md) |
| Umgesetzt | Nachrichtenkanäle | Mehrsprachige Nachrichten und Zustellstatus je eingerichtetem Kanal. | [1](CLUBUNIO-MESSAGE-LANGUAGES.md) · [2](CLUBUNIO-MESSAGE-DELIVERY-20261204.md) |
| Umgesetzt | Social Media | Beiträge vorbereiten, planen und auswerten. Live-Publikation braucht Providerfreigabe. | [1](CLUBUNIO-SOCIAL-STUDIO.md) · [2](CLUBUNIO-SOCIAL-JOBS.md) · [3](CLUBUNIO-SOCIAL-INSIGHTS.md) |
| Umgesetzt | Dokumentenablage | Geschützte Uploads, Vorschau und mobiler Abruf nach Berechtigung. | [1](CLUBUNIO-DOCUMENT-UPLOADS.md) · [2](CLUBUNIO-PDF-PREVIEW.md) · [3](CLUBUNIO-MOBILE-DOCUMENTS.md) |
| Umgesetzt | Dokumentenserien | Vereinsdokumente für mehrere Empfänger erstellen. | [1](CLUBUNIO-DOCUMENT-SERIES.md) |
| Umgesetzt | Benachrichtigungszentrale | Eigene Meldungen und Lesestatus mit direktem Zugriff auf den berechtigten Vorgang. | [1](CLUBUNIO-WORK-HUB.md) |
| Umgesetzt | Objekt- und Menüsuche | Mitglieder, Rechnungen, Dokumentnamen und Termine suchen. | [1](CLUBUNIO-WORK-HUB.md) |
| Umgesetzt | Geführte Erfassung | Mitglieder, Spesenentwürfe und Teamtermine schrittweise anlegen. | [1](CLUBUNIO-WORK-HUB.md) |
| Umgesetzt | Teamaufgaben | Zuweisung, Fälligkeit, Fortschritt, Archiv und Wiederherstellung. | [1](CLUBUNIO-WORK-HUB.md) |
| Umgesetzt | Vereinsdesign | Farbwelt, helle und dunkle Darstellung sowie Bedienung mit Tastatur. | [1](CLUBUNIO-WORK-HUB.md) · [2](CLUBUNIO-BACKEND-THEME.md) |
| Umgesetzt | Arbeitsbereich | Persönliche Aufgaben, Fälligkeiten, Status und zentrale Arbeitsliste. | [1](CLUBUNIO-WORKSPACE.md) · [2](CLUBUNIO-WORK-HUB.md) |
| Umgesetzt | Freigaben | Spesen, Änderungen und Reservationen mit Kontext prüfen. | [1](CLUBUNIO-APPROVAL-CONTEXT-20261202.md) |
| Umgesetzt | Dashboard und Berichte | Kennzahlen, Filter, gespeicherte Ansichten und Berichtsausgaben. | [1](CLUBUNIO-DASHBOARD-DESIGN.md) · [2](CLUBUNIO-REPORTS.md) · [3](CLUBUNIO-SAVED-VIEWS.md) |
| PROD | Hilfebibliothek | 82 Web- und 46 App-Anleitungen je Sprache, Deutsch und Englisch. | [1](CLUBUNIO-HELP-RELEASE-20261222.md) |
| Umgesetzt | Support | Tickets, kontextbezogene Hilfe und optionale Diagnosedaten. | [1](CLUBUNIO-SUPPORT-WORKSPACE.md) · [2](CLUBUNIO-SUPPORT-DIAGNOSTICS-UPDATES.md) |
| Umgesetzt | App-Konfiguration | Verein, Funktionen und Versionen je Build steuern. Branding auf Anfrage. | [1](CLUBUNIO-APP-MODULE-RELEASES.md) · [2](CLUBUNIO-MOBILE-BOOTSTRAP.md) |
| Umgesetzt | Sprachen | Deutsch und Englisch für die Oberfläche. Chatübersetzung separat. | [1](CLUBUNIO-LANGUAGES.md) · [2](CLUBUNIO-CHAT-TRANSLATION-LANGUAGES.md) |

### 5. Beiträge, Spesen und Buchhaltungsanbindung

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Mitgliederbeiträge | Beitragsgrundlage, Entscheidungen und saisonbezogene Beträge führen. | [1](CLUBUNIO-CONTRIBUTION-BASIS.md) · [2](CLUBUNIO-CONTRIBUTION-DECISIONS.md) · [3](CLUBUNIO-SEASON-FINANCE.md) |
| Umgesetzt | Rechnungsstellung | Mitglieder- und Einzelrechnungen, Positionen und Schweizer QR-Zahlteil je Einrichtung. | [1](CLUBUNIO-GENERAL-INVOICES.md) · [2](CLUBUNIO-WEBSITE-FINANCE-20261222.md) |
| PROD | Rechnungsprüfung | Lokale Prüfregeln und begrenzte bexio-Übergabe. Kein pauschaler automatischer Versand. | [1](CLUBUNIO-AGENT-BILLING-PROD-20261204.md) · [2](CLUBUNIO-AGENT-BEXIO-PRODUCTION-20261207.md) |
| PROD | bexio-Kontakte | Mitgliederdaten mit angebundenen Kontakten abgleichen. | [1](CLUBUNIO-PROD-BEXIO-CONTACT-SYNC.md) |
| PROD | bexio-Beleghistorie | Historische Rechnungen zuordnen und Verknüpfung bei erneuter Autorisierung derselben Firma erhalten. | [1](CLUBUNIO-PROD-BEXIO-ORPHAN-HISTORY-20261211.md) · Lokaler Beleg `CLUBUNIO-BEXIO-REAUTHORISIERUNG-20261223.md` |
| Umgesetzt | Offene Posten | Rechnungsdetails und bestätigte Teil- und Vollzahlungen je angebundenem System auswerten. | [1](CLUBUNIO-BEXIO-RECONCILIATION.md) · [2](CLUBUNIO-WEBSITE-FINANCE-20261222.md) |
| Umgesetzt | Gutschriften und Erstattungen | Beträge zuordnen und Erstattung vormerken. Kein Bankauftrag. | [1](CLUBUNIO-CREDIT-ALLOCATION.md) · [2](CLUBUNIO-CREDITS-REFUNDS.md) |
| Umgesetzt | Finanzexport | Listen, Filter und Exporte für die Geschäftsstelle. | [1](CLUBUNIO-FINANCE-EDITORS-EXPORTS.md) |
| PROD | Mobile Spesen | Positionen und Belege erfassen, prüfen, freigeben oder begründet ablehnen. | [1](CLUBUNIO-EXPENSE-APPROVAL-20261218.md) |
| PROD | Geteilte Belege | Schiedsrichter und Dresswäsche je SFV-Spiel vereinsweit auf Doppelbelegung prüfen. | [1](CLUBUNIO-EXPENSE-SHARING-20261207.md) |
| PROD | Schiedsrichter und Dressreinigung | SFV-Bezug, Doppelprüfung und Behandlung ausstehender Beleguploads. | [1](CLUBUNIO-EXPENSE-LAUNDRY-20261220.md) · [2](CLUBUNIO-SFV-EXPENSE-20261218.md) |
| Umgesetzt | Spesenübergabe | Freigegebene Belege als Buchhaltungsentwurf übergeben. Zahlstatus getrennt prüfen. | [1](CLUBUNIO-EXPENSE-ACCOUNTING.md) |
| PROD | Anbieterzuordnung | Buchhaltungsverbindungen zentral referenzieren. Eine Zuordnung bestätigt keinen Livebetrieb. | [1](CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md) |
| Test / Pilot | Onlinezahlungen | Stripe, SumUp und Worldline Saferpay mit Testzugang, Rücksprung und Ereignisabgleich. Live-TWINT und Karten offen. | [1](CLUBUNIO-PAYMENT-SANDBOX-20261207.md) |
| Test / Pilot | Zahlungsrouting | Konten und Verwendungszwecke trennen, eingehende Ereignisse protokollieren. | [1](CLUBUNIO-PAYMENT-EVENTS-DEV-20261207.md) |
| Test / Pilot | Spendenanbieter | RaiseNow-Initialisierung simuliert. Empfang und Verbuchung echter Spenden offen. | [1](CLUBUNIO-RAISENOW-INITIALIZATION-DEV-20261206.md) |

### 6. ERPNext für Vereine und Schweizer Erweiterungen

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Test / Pilot | Vereinssite und Kontenplan | Isolierter Stage-Pilot mit leerem Hauptbuch. Anfangssalden und offene Posten ausstehend. | Lokaler Beleg `CLUBUNIO-ERPNEXT-STAGE-PILOT.md` |
| Test / Pilot | ERP-Zugang und Rechte | Leserollen vorgeprüft. Webzugang gesperrt, persönlicher SSO-Durchlauf und Buchungsrechte offen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-STAGE-PILOT.md` |
| Umgesetzt | ERP-Kontaktsynchronisation | Kunde, Lieferant, Adresse und Kontakt mit stabiler Mitgliedsreferenz. Sonderempfänger noch abgleichen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Umgesetzt | ERP-Rechnungsentwurf | Export, Wiederholungsschutz und Verlinkung. Vollständige gemeinsame Bearbeitung mit bexio offen. | [1](CLUBUNIO-ERPNEXT.md) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Umgesetzt | ERP-Spesenentwurf | Begrenzter Entwurf für Mitgliederspesen. Steuern und Beilagen je Zielablauf prüfen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Umgesetzt | ERP-Statusabgleich | Ausgangsrechnungen in Batches lesen. Vollständige Salden, App und Berichte noch angleichen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Test / Pilot | CAMT.053 in ERPNext · Vorschautest | Synthetischer Kontoauszug fand in DEV die Rechnung über ihre QR-Referenz. Kein Zahlungseintrag. | [1](CLUBUNIO-ERPNEXT.md) |
| Betreiber | ONFUSE Swiss Accounting | Betreiber-ERP mit QR-PDF, Steuerziffern und manueller CAMT-Konvertierung. Automatische Buchungspfade gesperrt. | [1](CLUBUNIO-ERPNEXT-SWISS-20261203.md) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | ONFUSE-Feldzuordnung für CAMT | QR-Referenzfelder zwischen Connector und ONFUSE abbilden. Alte und neue Referenzen sowie Teilzahlungen testen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | bexio-Wechsel | Stichtag, offene Posten, Originale, Summenabgleich und Rückweg je Verein abnehmen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | Vereinssites im Regelbetrieb | Vorlage, Bereitstellung, Sicherung, Rollenentzug und Betriebsfreigabe je Verein ausstehend. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | Finanzansichten und Abschluss | ERP-Reports, Kostenstellen und Budget in ClubUnio einbinden. Abgrenzungen und Abschreibungen später fachlich abnehmen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |

### 7. Website, CMS und öffentliche Inhalte

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Umgesetzt | Website-API Organisation | Freigegebene Funktionen, Vorstand und Engagement über begrenzten Lesezugriff. | [1](CLUBUNIO-WEBSITE-ORGANISATION.md) |
| Test / Pilot | Website-API Sport | Teams und Trainings nach aktiver Saison und Plan. DEV und Stage dokumentiert. | [1](CLUBUNIO-WEBSITE-TEAMS.md) |
| Geplant | W1 · Einbettung | Spielplan, Trainingszeiten, Teams und Platzstatus auf Basis veröffentlichter Daten. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | W2 · Pilotpaket | Erstes CMS des Pilotvereins mit Installation, Vorschau, Teamfilter, Farben und Sprache. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | W3 · WordPress | Plugin mit Blöcken und Shortcodes. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | W3 · Joomla | Module und bei Bedarf eigenständige Komponente. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | W3 · TYPO3 | Extension mit Inhaltselementen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | W3 · Formulare | Mitgliedschaft und Probetraining an bestehende Anmeldung anbinden. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Geplant | W4 · Weitere Inhalte | Sponsoren und öffentliche Agenda, serverseitige Darstellung prüfen. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| Unbelegt | Freier Formularbau | Kein allgemeiner Editor für bezahlte Bestellungen, Umfragen und anonymes Feedback belegt. | Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |

### 8. KI und Wissensverwaltung

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | Beleganalyse | Spesenbelege auslesen und Ergebnisse prüfen. | [1](CLUBUNIO-SFV-EXPENSE-20261218.md) · [2](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Trainingsplanung mit KI | Trainingswissen im freigegebenen Vereinskontext verwenden. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md) |
| PROD | Vereinsassistent | Fragen im Rahmen der jeweiligen Fach- und KI-Rechte bearbeiten. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-ASSISTANT.md) |
| PROD | Chat übersetzen | Nachricht in die gewünschte Sprache übertragen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-CHAT-TRANSLATION-LANGUAGES.md) |
| PROD | Chat korrigieren | Sprachliche Fehler im Entwurf korrigieren. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Chat umformulieren | Freundlichere Formulierungen vorschlagen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Chat kürzen | Kompakteren Nachrichtentext vorschlagen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Chat prüfen | Textprüfung als separate KI-Funktion. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Speisekarte importieren | Menü aus einem Dokument aufbereiten und vor Veröffentlichung prüfen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-CLUBHOUSE-EXTENSIONS.md) |
| PROD | Menübilder | Bilder für Clubhausangebote erstellen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-CLUBHOUSE-MENU-IMAGES-20261203.md) |
| PROD | Hilfeassistent | Hilfe im Supportkontext bereitstellen. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-SUPPORT-AI.md) |
| Betreiber | Importzuordnung | KI-gestütztes Mapping ist der Plattform vorbehalten. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |
| PROD | Wissensverwaltung | Dokumente und Wissensspeicher verwalten. Vereinsindex produktiv angebunden. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) · [2](CLUBUNIO-AI-PLATFORM-RELEASE-20261211.md) |
| Betreiber | KI-Freigaben und Kosten | 13 Berechtigungsbereiche inklusive Importzuordnung und Wissen. Istkosten benötigen Organisationszugang, Verrechnung separat. | [1](CLUBUNIO-AI-PLATFORM-20261210.md) |

### 9. Zugang, Datenschutz und Plattformbetrieb

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| PROD | Eigene Vereinsdomain | Vereinsspezifischer Login am Beispiel SV Sissach. | [1](CLUBUNIO-SVS-DOMAIN-LOGIN-20261210.md) |
| PROD | Web-Anmeldung | Microsoft, Google und Facebook für bestehende Berechtigungen. Eigene Regeln für Passwort und App. | [1](CLUBUNIO-WEB-SOCIAL-POLICY-20261214.md) |
| PROD | Mehrfaktor-Anmeldung | Zusätzlicher Faktor für definierte Verwaltungsrollen und Einladungen. | [1](CLUBUNIO-MFA-ADMIN-OFFICE-20261211.md) |
| Umgesetzt | Mobile Identität | Persönliche Sitzungen, Einladung, zusätzliche Bestätigung und Gerätebindung. | [1](CLUBUNIO-MOBILE-IDENTITY.md) · [2](CLUBUNIO-MOBILE-INVITATIONS.md) · [3](CLUBUNIO-MOBILE-MFA-STEPUP-20261205.md) |
| Umgesetzt | Kontoschutz | Persönliche Sicherheits- und Datenschutzeinstellungen. | [1](CLUBUNIO-ACCOUNT-SECURITY.md) · [2](CLUBUNIO-ACCOUNT-PRIVACY-20261203.md) |
| Umgesetzt | Rollen und Mandanten | Rollen, Vereinsgrenzen und getrennte Datenzugriffe durchsetzen. | [1](CLUBUNIO-DYNAMIC-ROLES.md) · [2](CLUBUNIO-TENANT-BOUNDARIES.md) |
| Umgesetzt | Dateischutz | Private Vereinsablage, geschützte Übertragung und Uploadprüfung je Einrichtung. | [1](CLUBUNIO-TENANT-STORAGE.md) · [2](CLUBUNIO-WEBSITE-SECURITY-20261211.md) |
| PROD | Webschutz | Cloudflare-Schutz für den freigegebenen öffentlichen Zugriff. | [1](CLUBUNIO-CLOUDFLARE-SECURITY-20261213.md) |
| Umgesetzt | Eigene API | Vereinsbezogene Ressourcen, Berechtigungen und technische Zugänge. | [1](CLUBUNIO-API.md) · [2](CLUBUNIO-API-TENANT-BOUNDARIES.md) |
| Betreiber | Vereinsverwaltung der Plattform | Mandanten einrichten. Vertrags- und Abrechnungsvorschau lokal dokumentiert. Öffentlicher Selbststart offen. | [1](CLUBUNIO-PLATFORM-PROVISIONING.md) · [2](CLUBUNIO-PLATFORM-SUBSCRIPTIONS.md) |
| Betreiber | Einführung und Migration | Daten zuordnen, importieren und Prüffälle nachbearbeiten. | [1](CLUBUNIO-PLATFORM-RELATIONAL-IMPORTS.md) · [2](CLUBUNIO-MIGRATION-REVIEW-LIST-20261202.md) |
| Betreiber | E-Mail-Einrichtung | Vereinsspezifische Absender und SMTP-Konfiguration. | [1](CLUBUNIO-PLATFORM-TENANT-SMTP.md) |
| Betreiber | Betriebsüberwachung | Zustand und Auslieferungen prüfen, Wiederherstellung und Release kontrollieren. | [1](CLUBUNIO-PLATFORM-LIVE-MONITORING.md) · [2](CLUBUNIO-PROD-RELEASE-GATE.md) |
| Betreiber | ERPNext-CRM des Betreibers | Anfragen von der ClubUnio-Website übernehmen. Getrennt von Vereinskontakten. | [1](CLUBUNIO-WEBSITE-CRM-20261203.md) |
| Betreiber | ERPNext-Support des Betreibers | Kunden und Tickets über die ClubUnio-Oberfläche bearbeiten. | [1](CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md) |

### 10. ERPNext 16 · Vertrieb, Kasse und Finanzen

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| ERP-Basis | POS · Kassenbetrieb | Kassenprofil und Schicht eröffnen, Artikel erfassen, Verkauf abschliessen und Beleg ausgeben. Pilot mit Preisen und Kassenrechten nötig. | [1](https://docs.frappe.io/erpnext/point-of-sale) |
| ERP-Basis | POS · Abschluss | Schicht abschliessen, Zahlarten und Differenzen abgleichen. Buchungs- und Lagerwirkung im Verein testen. | [1](https://docs.frappe.io/erpnext/point-of-sale) |
| Unbelegt | POS · Terminal und Clubhaus | Keine belegte Verbindung von Speisekarte, TWINT-Terminal, Verkauf und Tagesabschluss im ClubUnio-Betrieb. | [1](https://docs.frappe.io/erpnext/point-of-sale) · [2](CLUBUNIO-PAYMENT-SANDBOX-20261207.md) |
| ERP-Basis | CRM · Interessenten | Leads und Kontakte mit Herkunft, Wiedervorlagen und Verkaufschancen. Vereinsdaten strikt vom Betreiber trennen. | [1](https://docs.frappe.io/erpnext/crm) · [2](CLUBUNIO-ERPNEXT-PRODUCTION-20261203.md) |
| ERP-Basis | CRM · Akquise | Kampagnen und Verkaufsphasen bis zur Offerte. Frappe empfiehlt für künftige Versionen den Wechsel zu Frappe CRM. | [1](https://docs.frappe.io/erpnext/crm) |
| Unbelegt | Sponsoringverträge | Paketrechte, Gegenleistungen, Werbeflächen und automatische Vertragsverlängerungen als Vereinsablauf nicht belegt. | [1](CLUBUNIO-SPONSOR-RUN.md) · [2](https://docs.frappe.io/erpnext/crm) |
| ERP-Basis | Verkauf | Preislisten, Offerten, Kundenaufträge, Lieferung, Rechnung und Rückgabe für Vereinsartikel. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Debitoren und Kreditoren | Fälligkeiten, Forderungen, Verbindlichkeiten und Zahlungszuordnung. Vereinsstartwerte fehlen. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Mahnwesen | Überfällige Rechnungen verfolgen. Regeln, Gebühren, Freigabe und Versandweg je Verein festlegen. | [1](https://docs.frappe.io/erpnext/dunning) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Journal und Hauptbuch | Konten, Buchungssätze und Perioden führen. Produktive Buchungsbefugnis offen. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Finanzberichte | Bilanz, Erfolgsrechnung, Kontenblätter und Cashflow. Saldenprüfung und Revisionsrechte nötig. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Budget und Kostenstellen | Teams und Anlässe als Kostenstellen oder Projekte abbilden, Istwerte gegen Budget prüfen. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Abschluss | Perioden, Abgrenzungen und Abschlussbuchungen. Vereinsabschluss fachlich abnehmen. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Anlagenbuchhaltung | Anschaffung, Zuordnung, Abschreibungen und Abgänge für Fahrzeuge und Geräte. | [1](https://frappe.io/erpnext) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |
| ERP-Basis | Regionalisierung | Land, Währung, Steuern und Belegformate einrichten. Schweizer Erweiterungen gesondert prüfen. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) · Lokaler Beleg `CLUBUNIO-ERPNEXT-VEREINSPLATTFORM-PLAN-20261213.md` |

### 11. ERPNext 16 · Beschaffung, Betrieb und Werkzeuge

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| ERP-Basis | Einkauf | Materialbedarf, Lieferantenofferten, Bestellungen, Wareneingang und Eingangsrechnungen. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Lagerwirtschaft | Lagerorte, Umbuchung, Bewertung und Nachbestellung. Verbindung zur persönlichen Materialausgabe offen. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Rückverfolgbarkeit | Chargen und Seriennummern für geeignete Artikel. Lagerstammdaten erforderlich. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Projektverwaltung | Turniere mit Aufgaben, Terminen, Aufwand und Projektkosten führen. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Zeiterfassung | Zeit auf Tätigkeiten und Projekte buchen. Keine automatische Helfereinteilung ableitbar. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Instandhaltung | Anlagenwartung mit Terminen und Verantwortlichen dokumentieren. | [1](https://docs.frappe.io/erpnext/asset-maintenance) |
| ERP-Basis | Kundendienst | Anfragen und Bearbeitung für Vereinspartner. Bestehender ClubUnio-Support bleibt getrennt. | [1](https://frappe.io/erpnext) · [2](CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md) |
| ERP-Basis | Produktion | Stücklisten, Materialverbrauch und Fertigungsaufträge bei eigener Produktion. | [1](https://frappe.io/erpnext) |
| ERP-Basis | Fremdfertigung | Material für externe Verarbeitung bereitstellen und Rücklieferung abbilden. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) |
| ERP-Basis | Qualitätsmanagement | Prüfungen und Qualitätsprozesse beispielsweise beim Wareneingang. | [1](https://frappe.io/erpnext) |
| ERP-Basis | ERP-Portal | Zugriffe für Geschäftspartner einrichten. Bestehende ClubUnio-Mitgliederrechte separat abbilden. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) |
| ERP-Basis | Kommunikation und Telefonie | ERP-Kommunikation und Telefonieanbindung je Anbieter. Einrichtung offen. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) |
| ERP-Basis | Massenvorgänge und Hilfswerkzeuge | ERP-Daten gesammelt bearbeiten. Rollen und Schutz vor Doppelverarbeitung prüfen. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) |
| ERP-Basis | Integrationen und EDI | Schnittstellen und elektronischen Datenaustausch je konkretem Partner prüfen. | [1](https://raw.githubusercontent.com/frappe/erpnext/version-16/erpnext/modules.txt) |
| ERP-Basis | Frappe Framework | Datenmodelle, Formulare, Rollen und Workflows für Freigaben konfigurieren. | [1](https://docs.frappe.io/framework/user/en) |
| ERP-Basis | Ausgaben und Automatisierung | Berichte, Druckformate, Benachrichtigungen und Schnittstellen je Site einrichten. | [1](https://docs.frappe.io/framework/user/en) |

### 12. Separate Apps und Ergänzungen

| Stand | Funktion | Umfang und Grenze | Beleg |
| --- | --- | --- | --- |
| Zusatz-App | Frappe CRM | Eigenständige Kontakt- und Dealverwaltung mit ERPNext-Integration. Für Vereinsakquise vor Ausbau des alten CRM bewerten. | [1](https://docs.frappe.io/crm/erpnext) · [2](https://docs.frappe.io/erpnext/crm) |
| Zusatz-App | Frappe HR · Personal | Personalakten, Absenzen, Schichten und Anwesenheit. Anstellung und freiwillige Mithilfe trennen. | [1](https://docs.frappe.io/hr) |
| Zusatz-App | Frappe HR · Lohn | Lohnabrechnung und Gehaltsbestandteile. Schweizer Eignung und Freigabe offen. | [1](https://docs.frappe.io/hr) |
| Zusatz-App | Frappe Webshop | Onlineverkauf von Fanartikeln. Artikel, Lieferwege, Checkout und v16-Kompatibilität prüfen. | [1](https://github.com/frappe/webshop) |
| Zusatz-App | Frappe Payments | Zahlungsanbieter für Frappe. Verhältnis zum bestehenden ClubUnio-Zahlungsrouting klären. | [1](https://github.com/frappe/payments) |
| Zusatz-App | Non Profit | Mitgliedschaft und Spenden als mögliche Ergänzung. Version und doppelte Mitgliederführung prüfen. | [1](https://github.com/frappe/non_profit) |
| Zusatz-App | Frappe Insights | Datenanalysen und interaktive Berichte. Mandantentrennung und Kennzahlen vorab definieren. | [1](https://frappe.io/products) |
| Zusatz-App | Frappe Helpdesk | Tickets und Supportabläufe. Nur bei nachgewiesenem Mehrbedarf gegenüber dem Betreiber-Support. | [1](https://frappe.io/products) |
| Zusatz-App | Frappe Learning | Kursinhalte und Schulungen für Trainer oder Funktionäre. | [1](https://frappe.io/products) |
| Zusatz-App | Frappe Education | Ausbildungsorganisation für Akademien. Abgrenzung zur Teamplanung erforderlich. | [1](https://docs.frappe.io/education) |
| Zusatz-App | Frappe Drive | Gemeinsame Dateiablage. Bestehende Dokumentrechte und Aufbewahrung abgleichen. | [1](https://docs.frappe.io/drive) |
| Zusatz-App | Frappe Wiki | Wissensseiten für Vereinshandbücher. Bestehende ClubUnio-Hilfe berücksichtigen. | [1](https://docs.frappe.io/wiki) |
| Zusatz-App | Frappe Builder | Visueller Seitenbau. Eigenständige Option neben dem CMS-Plan W1 bis W4. | [1](https://frappe.io/products) |
| Zusatz-App | Print Designer | Visuelle Druckvorlagen, etwa für Belege. QR-Layout separat testen. | [1](https://github.com/frappe/print_designer) |
| Zusatz-App | Raven | Teamkommunikation aus dem Frappe-Umfeld. Überschneidung mit Vereinschat. | [1](https://frappe.io/products) |
| Zusatz-App | Frappe Lending | Darlehensverwaltung. Kein bestätigter Vereinsbedarf oder Betriebsauftrag. | [1](https://frappe.io/products) |
