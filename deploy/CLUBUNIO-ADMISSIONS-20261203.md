# Gefuehrter Aufnahmeprozess

## Umfang und Bedienung

Aufnahme, sportlicher Entscheid, Lizenz und Beitrag sind getrennt. Unter
Mitgliederanmeldungen stehen die Prozessuebersicht und ein Aktionsmenue direkt
am Antrag bereit, auch in den bestehenden Untertabellen. Prozess- und
Lizenzfilter ergaenzen die bisherige Liste. Die Rechteverwaltung zeigt die
neuen Funktionen einzeln; bestehende Profile werden nicht pauschal erweitert.

1. Antrag eingereicht: noch kein Mitglied und keine Beitragsrechnung.
2. Geschaeftsstelle/Admin weist Mannschaft/Saison und technische Leitung zu
   oder setzt den Antrag mit optionaler Wiedervorlage auf die Warteliste.
3. Technische Leitung erfasst Probetrainings und die tatsaechliche Teilnahme.
   Der zugeordnete Trainer gibt sein eigenes Feedback ab. Er erhaelt dabei
   keine Ausweise, AHV, Kontakt-/Vertretungsdaten oder privaten Aufnahmedetails.
4. Positive sportliche Empfehlung: absolviertes Training und positives,
   versionsgueltiges Trainerfeedback fuer genau diese Mannschaft erforderlich.
   Widersprechendes aktuelles Feedback blockiert. Noch keine Mitgliedsanlage.
5. Einverstaendnis und Nachweis dokumentieren, vereinbarten Eintritt festlegen.
   Bei Minderjaehrigen muss die zustimmende gesetzliche Vertretung im Antrag
   vorhanden sein; die Datenschutzzustimmung des Anmeldeformulars ersetzt dies
   nicht. Der Eintritt muss innerhalb der zugewiesenen Saison liegen.
6. Nur mit `registrations.accept` endgueltig aufnehmen. Admin/Geschaeftsstelle
   erben diese bekannte Funktion, technische Leiter nicht. Der bestehende
   Annahmeservice behaelt Dublettenpruefung, Wiederantritt, Dokumente,
   Vertretungen, Rechnungsempfaenger und einmalige Spielerzuordnung bei.
7. Verband/Lizenz separat bearbeiten: nicht gestartet, in Bearbeitung,
   Rueckfrage, bestaetigt oder ausdruecklich nicht erforderlich. Bestaetigung
   braucht Referenz/Nachweis. **Die Anmeldung beim Verband erfolgt manuell**;
   es wurde keine nicht vorhandene SFV-Schreibschnittstelle erfunden.
8. Danach Beitragsentscheid freigeben und im bestehenden Einzel-/Saisonlauf
   berechnen. Erst anschliessend ist eine neue Beitragsrechnung moeglich.

Weitere Rechte: `registrations.sport_review`, `trial_feedback`, `license`,
`configure` und `contributions.approve`. Feedback braucht auch bei einem Admin
eine echte aktuelle Trainerzuordnung; Verwaltungsrechte allein reichen nicht.
Eigene dynamische Profile brauchen die expliziten neuen Funktionen. Alte
Status-/API-Aufrufe umgehen weder den Prozess noch die endgueltige Aufnahme.

## Beitraege

Die bestehende Jahrgangs-/Mannschaftsbasis samt Hauptmannschaftsentscheid bleibt.
Unter Beitraege oder Mitgliederanmeldungen koennen die Eintrittsregeln je Saison
gepflegt werden: Stichtag fuer reduzierte Eintritte, Prozentsatz (Vorgabe50),
Familienrabatt nur nach guenstigerer Regel oder ausdruecklich zusaetzlich.
Ohne gepflegten Stichtag gibt es **keine erfundene Halbjahresgrenze**: Standard100%.

Je neu aufgenommenem Mitglied/Saison sind Standardregel, eigener Prozentsatz,
Fixbetrag oder Kooperation mit benanntem Partner und Begruendung moeglich.
Der vereinbarte Eintritt bestimmt die Reduktion, nicht das Datum der spaeteren
Lizenzbearbeitung. Kooperationsbefreiung setzt kein dauerhaftes Freimitglied.
Geldrechnung in Rappen, Prozent-Rundung kaufmaennisch. Bei0CHF wird der
Entscheid dokumentiert und keine Nullrechnung angelegt. Bereits verrechnete
Beitraege werden nicht automatisch angepasst. Neue Freigabe/Konfiguration
umgeht keine Bexio-/ERPNext- oder bestehende Rechnungsentscheidung.

Neue Beitragsentwuerfe speichern den genehmigten Berechnungsstand verschluesselt
und unveraenderlich. Spaetere Saisonregeln gelten fuer neue Berechnungen, nicht
fuer diesen Entwurf. Freigabe und Provider-Versand pruefen Positions-ID und
Brutto/Rabatt/Netto in Rappen sowie den weiterhin aktuellen Lizenzstatus.
Manuelle Betragsaenderungen oder Entfernen des Beitragsmerkmals umgehen die
Freigabe nicht. Ein unveraenderter Regelstand erhoeht die Revision nicht.

## Daten, Migration und Rueckweg

Additive Migrationen `2026_12_03_020000_registration_process`,
`2026_12_03_020010_admission_contributions` und
`2026_12_03_020020_admission_invoice_snapshots`: neun eigene Tabellen fuer
Mandantenpolitik, DE/EN-Werte, Prozesse, Trainings, Feedback, verschluesselten
Verlauf, saisonbezogene Finanzregeln, Beitragsentscheide und Rechnungsnachweise.
Letztere sind per Datenbanktrigger gegen UPDATE/DELETE gesichert; die native
App-Rolle erhaelt nur SELECT/INSERT. Keine Aenderung
des importierten Anmeldestatus-Constraints. Die alten Status dienen nur der
Kompatibilitaetsanzeige; sportliche Zusage entspricht dort weiter Probetraining.

Standardmaessig fuer neue Mandanten aus. Auf DEV fuer SV Sissach aktiviert,
aber bestehende offene Antraege **einzeln nach Sichtung** uebernehmen. Bestehende
Annahmen werden nie wieder geoeffnet oder automatisch mit Lizenz/Beitragsdaten
versehen. Identitaets-/Vertretungsaenderungen eines offenen gefuehrten Antrags
setzen Einverstaendnis und Empfehlung zurueck und entwerten alte Trainingsnachweise.
Alle Schreibschritte sperren Mandant/Datensatz und pruefen Versionen; veraltete
Wiederholung ist keine zweite Buchung/Mitgliedsanlage.

DEV-DDL wurde auf frisch restaurierter vollstaendiger DEV-Kopie ausgefuehrt,
danach auf DEV mit Rollback geprobt und erst dann angewandt. Verschluesselte,
vollstaendig zurueckgelesene Sicherung:
`/root/clubunio-releases/admission-dev-20261203/database.dump.enc` (VPS).
DDL-Pin `10cf28eeea6a05b23289716d98beb904cd335f7cf5390c116fde15c6e98f8ffd`.
Die additive Snapshot-Nachmigration wurde ebenfalls auf einer frischen,
vollstaendig restaurierten DEV-Kopie und anschliessend mit Live-ROLLBACK geprobt.
Sicherung `/root/clubunio-releases/admission-dev-snapshots-20261203/database.dump.enc`;
DDL-Pin `f66d667b30cdbc33b48d8cc5c8d9fb0726bd1c118b8c7ded5c3fad5069016dec`.
Dateidelta am Pi mit Baseline-/Konfigurationshashes und automatischem Code-Rollback.
Keine ENV-, Composer-, Upload-, SMTP- oder Providerumstellung.

DEV-Dateirelease:47 gezielte Dateien, Manifest-Pin
`a8709e9ba9655861b47d58d93181e2884650866087f72bb5a79eaddbe1230e78`.
Dateisicherung am Pi:
`/root/clubunio-releases/admission-dev-source-1796306428911914857`.
Native Abnahme26/26 mit Rollback und0 externen Lieferungen; geschuetzte
Runtime-/Konfigurationshashes unveraendert. Aktivierung fuer `sv-sissach` danach
mit verpflichtendem Lizenznachweis durchgefuehrt. Hashvergleich von Antraegen,
Mitgliedern, Rechnungen und Spielerzuordnungen unveraendert;0 historische
Antraege automatisch uebernommen. Bestehende Benutzerrechte nicht angepasst.

Rueckweg: zuerst neue Aufnahmevorgaenge pausieren, kompatiblen Leser beibehalten
und konkrete Dateisicherung pruefen. **Kein automatisches Down/Loeschen** der
Aufnahme-, Lizenz-, Trainer- und Finanzentscheide. Bereits gefuehrte Antraege
bleiben auch beim Abschalten der Neuantragsfunktion im geschuetzten Ablauf.

Stage/PROD nicht migriert oder aktiviert. Vor jeder spaeteren Promotion:
frische Sicherung, native Fachabnahme, additive DDL/Grants/Migrationsnachweis,
bewusste Mandantenaktivierung. Fuer PROD zwingend den vollstaendigen
[SVS-Release-Gate](CLUBUNIO-PROD-RELEASE-GATE.md) samt Kopie/Delta/Wiederholung,
Erhaltung lokaler Fachdaten und exaktem Runtimevertrag durchfuehren. Die hier
verwendeten DEV-Helfer sind explizit kein PROD-Releaseverfahren.

## App, API und Nachrichten

Persoenlicher mobiler Vertrag unter
`/api/mobile/v1/clubs/{tenant}/registrations/{registration}/process`.
GET liefert berechtigte aktuelle Projektion, GET `/forms/{action}` lokalisierte
Formulardaten. POST `/transition`, `/trials`, `/feedback`, `/contribution` nutzen
dieselben Fachservices und pruefen Sitzung/Mandant erneut in der Transaktion.
Antrags- und Prozessrevision sind gemeinsam mitzusenden; Feedback zusaetzlich
mit Trainings-/Feedbackrevision. Fach-/Versionsfehler422, fehlende Rechte403,
falscher Mandant/Datensatz404. Kein automatisches Wiederholen nach unklarem Ausgang.
ISO-Zeitpunkte mit Offset werden beibehalten; zivile Trainingsformularzeiten
sind Europe/Zurich. Der optionale verknuepfte Teamtermin muss aktiv sein und
zeitlich exakt passen. Es wird kein vorlaeufiges Mitglied fuer Termine erzeugt.

Swagger: `/api-docs?surface=admissions`, JSON entsprechend unter
`/api-docs/openapi.json?surface=admissions`, weiter nur fuer berechtigte Admins.
Keine Integrationsschluessel oder neuen technischen Benutzer. Die App verwendet
ihren persoenlichen Adapter und bestehendes Dossierdesign, inklusive frischer
Mannschaftsbindung und Versionsdaten. Neuer nativer Testbuild/Geraeteabnahme
erforderlich; keine Storeveroeffentlichung und kein Updatekatalog geaendert.

Vorhandene Empfangs-/Wartelisten-/Probetraining-/Aufnahmetemplates bleiben erhalten.
Neue editierbare DE/EN-Pushereignisse fuer Trainerfeedback, sportliche Zusage und
Lizenzaenderung. Zugeordnete Profilbenutzer werden mit aktuellen Funktionsrechten
beruecksichtigt; Nur-Lesen-Profile erhalten dadurch keine Bearbeitungsrechte.
Bestehende Outbox-/Sprach-/Testversandregeln gelten; kein neuer
Versandjob und keine automatische Freigabe von SMTP/Push. QA versendet nichts.

## Pruefung und offene Abnahme

-283 gezielte PHP-Tests/30067 Assertions erfolgreich (Aufnahme, Vertretungen,
  Berechnung, Rechte sowie betroffene Vorlagen-/Outboxregressionen).
  Die API-Dokumentation kennt nun auch die kanonischen Vertretungsdaten und
  Rechnungsempfaenger-Auswahl; ihre29 Regressionstests sind eingeschlossen.
-26 native PostgreSQL-Pruefungen erfolgreich: echter Mitgliedseintritt,
  einmalige Teamzuordnung, 50%-Rechnung in Rappen, idempotenter Entwurf,
  Lizenzsperre, Saisonbefreiung, unveraenderte Regelrevision, eingefrorener
  Beitragsentscheid sowie gesperrte Betrags-/Positionsmanipulation.
  Alle synthetischen Daten einschliesslich Entwurf zurueckgerollt, kein Versand.
-44 Fluttertests einschliesslich DE/EN bei360/1024px, echtem MobileApi-Transport,
  bedingten Formularfeldern, aktualisierten Listen und Trainer-/Anmeldedetails;
  Analyse ohne Befund.14 neue Texte in allen5 lokalen Katalogen gepflegt,
  aktiv bleiben ausschliesslich die vom Backend freigegebenen Sprachen (DE/EN).
-Backend-Sprachpruefung erfolgreich. Angemeldete Browserabnahme offen: die
  DEV-Seite wurde im Browser erreicht, aber Keycloak fordert eine Anmeldung.
-Weitere82 bestehende Tests mit explizitem Alt-Datenbank-Opt-in wurden lokal
  uebersprungen, nicht gegen eine Live-Datenbank erzwungen. Neue Workflow- und
  Finanzregressionen laufen isoliert ohne diese Voraussetzung.
-Breiter Vorlagenlauf hat zusaetzlich einen bereits bestehenden,
  nicht durch dieses Paket geaenderten Schemafehler in `MemberChangeService`
  gezeigt (`clubunio` statt kanonischem `clubora` im SQLite-Test). Die betroffenen
  Anmeldungs-/Vorlagen-/Outboxfaelle sind separat gruen; kein Vollsuite-Erfolg behauptet.

Vor fachlicher Abnahme: je einen neuen synthetischen Erwachsenen-/U18-Antrag
mit Geschaeftsstelle, TL und Trainer bedienen; Vertretungsnachweis, Wiederantritt,
Warteliste, Lizenzrueckfrage und Prozent-/Kooperationsentscheidung pruefen.
Keine echten Mitglieder oder Verbandseintraege zum Test veraendern.
