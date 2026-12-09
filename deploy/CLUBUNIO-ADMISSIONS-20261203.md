# Gefuehrter Aufnahmeprozess

Abschluss 03.12.: Das Dialogfolgepaket61126e6a ist inzwischen auch auf Stage/PROD
installiert; aeltere DEV-only-Angaben weiter unten dokumentieren den damaligen
Zwischenstand. Final je53 native Checks erfolgreich. Keine automatische
Altantragskonvertierung. [Release](CLUBUNIO-ADMISSION-PRIVACY-RELEASE-20261203.md).

## Nachtrag: Backendrelease abgeschlossen (03.12.2026)

Nach erneuter ausdruecklicher Benutzerfreigabe auf DEV/Stage/PROD ausgeliefert.
Je26 Aufnahme-/19 Datenschutzchecks und DE/EN-HTTPS erfolgreich; PROD ueber
verbindlichen Releasegate mit268 Erhaltungschecks. Fruehere Nicht-ausgeliefert-
Angaben unten beschreiben den damaligen Stand. Visuelle BO/TL-Endabnahme,
nativer App-Build und Altantragsuebernahme bleiben separat offen.
[Exakter Releasebeleg und Rueckweg](CLUBUNIO-ADMISSION-PRIVACY-RELEASE-20261203.md).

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

## Demoabnahme und Migrationsvorbereitung (03.12.2026)

Die folgende Nachpruefung ergaenzt die obige erste DEV-Auslieferung. Der Benutzer
hat die abschliessende Chrome-Pruefung auf spaeter verschoben. Die bedingte
Stage-/PROD-Freigabe wird deshalb noch nicht ausgefuehrt. Dieses Paket hat dort
weder Code, Konfiguration, Schema noch Fachdaten veraendert.

### DEV-Demo und eingeschraenkter Verwaltungszugang

- Mandant `fc-horizon-demo` (19490), ausschliesslich synthetische Daten.
  Drei wiederverwendbare Faelle: 887 mit absolviertem Probetraining, 888 mit
  geplantem Probetraining und 891 als U18-Antrag mit gesetzlicher Vertretung.
  Die Vorbereitung setzt vorhandene Rueckmeldungen oder Entscheide nicht zurueck.
- Zwei bestehende Demo-Trainer hatten acht Staffzuordnungen zur nicht erkannten
  Funktion `store_review_coach`. Nur diese Demo-Zuordnungen auf die kanonische
  Trainerfunktion korrigiert; bestehende Konten, Passwoerter und Mandantenrollen
  nicht geaendert. Menue und Portalcontroller verwenden jetzt denselben
  mandanten-/mannschaftsbezogenen Zugang zum gefuehrten Aufnahmeprozess.
- Auf ausdruecklichen Wunsch ein separates Verwaltungstestkonto
  `horizon.admission.office@example.invalid` angelegt. Genau ein Demomandant,
  dynamisches Profil mit 24 Aufnahme-/Mitglieder-/Beitrags-/Rechnungs-/Dokument-
  Rechten, ohne Plattform-, Benutzer-/Rollen-, Geheimnis-, Simulations- oder
  Provider-Versandrechte. Kein vollumfaenglicher Administrator. Das bestehende
  Rollenmodell verlangt fuer dieses Profil kein MFA; die allgemeine MFA-Policy,
  Keycloak-Realmregeln und reale Benutzerrechte wurden dafuer nicht geaendert.
  Erneute Inspektion prueft die exakte Rechteauswahl und Identitaetsverknuepfung.
- Zugangsdaten nur privat unter
  `C:\Users\Administrator\Documents\ClubUnio-Private\DEV-Aufnahme-Demo-Zugang.json`
  sowie serverseitig unter `/root/clubunio-review/dev-admission-office/credentials.json`.
  Lokale ACL nur Administrator/SYSTEM, Remoteverzeichnis0700/Datei0600.
  Keine Zugangsdaten im Repository oder Releasebeleg.
- Kanonische Vertretungsfunktion ausschliesslich fuer den Demomandanten ergaenzt.
  Der begrenzte Owner-Helfer erhaelt alle anderen ENV-/Runtimewerte und ACLs;
  Sicherung `/root/clubunio-releases/admission-demo-representatives-20261203`.
  Keine globale `config:cache`-Neuerzeugung ueber die native DB-Konfiguration.
  Der synthetische TL-Datensatz hat lediglich ein lokales `api_only`-Datenkonto,
  keine Keycloak-Anmeldung oder ausgegebenen Zugangsdaten.

### Tatsaechlich geprueft und noch offen

- Mit bestehendem Demo-Trainer in Chrome erfolgreich angemeldet, DE/EN-Portal,
  gefuehrte Antragsliste und Detaildialog geprueft. Trainerfeedback auf Fall887
  wirklich gespeichert, Erfolgsmeldung und Verlauf aktualisiert. Kein Mitglied
  erzeugt; Trainer bekam keine BO-Aufnahme- oder Lizenzaktion.
- Desktop sowie 390x844px geprueft; kein horizontaler Seitenueberlauf.
  Dabei gefundene rechtsstehende Ueberschrift und uebermaessige Abschnittsabstaende
  durch eng begrenzte Aufnahme-CSS/Markup-Aenderungen korrigiert. Die optische
  Nachpruefung dieser letzten Verdichtung ist noch offen; der globale mobile
  Kopfbereich ist durch diesen Befund nicht als abschliessend abgenommen anzusehen.
- Danach meldete Chrome fuer DEV `DNS_PROBE_FINISHED_NXDOMAIN`, waehrend Windows-DNS
  und HTTPS-Healthcheck funktionierten. Kein Browser-Sicherheitsbypass eingesetzt.
  Auf Benutzerwunsch Chrome spaeter erneut pruefen, nicht auf einen anderen
  Browser ausweichen. Anmeldung und vollstaendiger BO-Ablauf mit dem neuen Konto
  sind deshalb noch nicht visuell abgenommen.
- 63 gezielte Tests /380 Assertions erfolgreich: Prozess, Rollen-/Menuezugang,
  DE/EN-Validierung eines ungueltigen TL, Altdatenuebernahme und Rechnungssicherheit.
  Sprachpruefung:3079 DE/EN-Schluessel,0 dokumentierte Literalaltlasten.
  Die nativen 26 DEV-Fachpruefungen laufen weiterhin mit Rollback und ohne Versand.
- Abschliessendes DEV-Dateidelta:51 Dateien, Manifest-Pin
  `2a1f27b6738bb0547dc8bfbc0611b95e1d9596f44269f318c529bc1eb80383f1`;
  Sicherung `/root/clubunio-releases/admission-dev-source-1796326082037388442`.
  26/26 native Fachchecks erfolgreich, Testdaten zurueckgerollt, Versand0,
  geschuetzte Runtime-/Konfigurationsdateien unveraendert.
- Noch ausstehend: BO/TL/Trainer-Endabnahme fuer Erwachsenen- und U18-Fall,
  Nachweis der Vertretung/Einwilligung, Warteliste, Wiederantritt, Lizenzrueckfrage,
  Prozent-/Kooperationsentscheid sowie neuer nativer App-Build/Geraeteabnahme.
  Ein erfolgreicher Trainer-Teilschritt ersetzt diese Abnahme nicht.

### Sichere Uebernahme bestehender Antraege

`AdmissionLegacyMigrationService` erstellt einen vollstaendigen, gehashten Plan.
Nur offene, eindeutige Antraege werden als neue Prozesshuelle aufgenommen.
Historisch akzeptierte/geschlossene/inaktive Antraege bleiben abgeschlossen;
unklare oder bereits mit einem Mitglied verknuepfte offene Faelle gehen in die
manuelle Pruefung. Fehlende Annahmezeitpunkte, Probetrainings, Einwilligungen,
Lizenznachweise oder Beitragsentscheide werden niemals erfunden.

Die Anwendung verlangt frische Konfigurations-/Freigaberechte und exakt denselben
geprueften Datenstand. Ein konkurrierender Entscheid entwertet den Plan. Der
verschluesselte Herkunftsverlauf ist nachvollziehbar; eine unveraenderte Wiederholung
schreibt nichts. Alte Antragsdaten, Mannschaftszuordnungen, Mitglieder und
Rechnungen werden durch diese Uebernahme nicht umgeschrieben und nichts versendet.

DEV-Probe fuer SV Sissach:14 offene Antraege aufgenommen,55 historische Annahmen
bewusst uebersprungen; Wiederholung0Writes. Alle urspruenglichen Fachdaten per
Hashvergleich unveraendert, vollstaendiger Rollback,0 externe Lieferungen.
Die55 fehlenden historischen Annahmezeitpunkte bleiben als Informationsbefund
erhalten. **Diese Probe hat keine echten Altantraege dauerhaft uebernommen.**

Lesende Vorinventur: Stage SV Sissach25 offene/56 akzeptierte Antraege, davon ein
offener mit bestehender Mitgliedsverknuepfung; Stage-Refresh25/56 mit zwei solchen
Faellen; PROD23/73 mit einem solchen Fall. Dies sind keine freigegebenen
Migrationsplaene: nach aktueller Sicherung und finalen Lookup-/Fachdatenpruefungen
erneut planen, die Sonderfaelle separat entscheiden. Keine Daten geraten.

### Weiterer Releaseablauf und vorbereitete Helfer

1. Chrome-BO/TL-Abnahme auf DEV vervollstaendigen; keine echte Mitgliedsanlage
   oder Verband-/Providerbuchung fuer Testzwecke.
2. `tools/admission-build-promotion.py` liest native Quellstaende und baut einen
   mandantenspezifischen Dreiwege-Dateidelta. Konflikte benoetigen explizit an
   Basis-/Feature-/Native-Hashes gebundene Aufloesungen. Nur committierten Stand
   fuer eine echte Promotion verwenden; alte Snapshots vor dem Release erneuern.
3. `deploy/promote-admissions-20261203.py` bereitet verschluesselte Sicherung,
   vollstaendige Kopierestauration, additive DDL-/Grants-Probe, Kandidatenbootstrap,
   26 native Fachchecks und Altdatenprobe mit Wiederholung vor. Die CLI
   `tools/admission-legacy-migration.php` akzeptiert nur feste Umgebungen/Roots/
   App-DB-Rollen und exakt gepruefte Plaene. Keine Ruecksetzung abgeschlossener Faelle.
4. Vor PROD den verbindlichen SVS-Gate im selben Release mit frischer PROD-Kopie,
   versiegeltem exaktem Schema-/Runtimeplan, Delta/Wiederholung und Fachdaten-
   erhaltung absolvieren. Alle echten PROD-Schreibmodi erfordern das vom Gate
   autorisierte Ticket; kein direkter Deploy und kein Live-Nachziehen.
5. Nach nativer Abnahme pro Ziel bewusst aktivieren, geprueften Altplan anwenden,
   Vorher-/Nachherbelege und Sichtpruefung festhalten. Rechte realer Benutzer
   unveraendert lassen, keine Nachrichten fuer die Altdatenuebernahme erzeugen.

Stand der neuen Promotionhelfer: Python-Syntax, acht lokale Paket-/Merge-/DDL-/
Planpruefungen,15 bestehende Gate-Tests und simulierte Owner-Guards geprueft.
**Noch keine native Stage-/PROD-Kopieprobe und kein dortiger Prepare/Deploy.**
Linux-ACLs, Composer-Kandidatenpfad, PostgreSQL-Restore/Grants/Trigger, native
Cache-/FPM-Schritte, Zielkonfiguration und Konkurrenzpruefung muessen vor dem
Einsatz tatsaechlich auf der isolierten Zielkopie bestaetigt werden. Die lokalen
Helfertests sind keine Produktionsfreigabe.

## Fortgesetzte DEV-Webabnahme im integrierten Browser (03.12.2026)

Nach erneuter Benutzerfreigabe den integrierten Browser statt des weiterhin
DNS-gestoerten Chrome verwendet. Das separate Demo-Verwaltungskonto konnte sich
ueber den normalen Keycloak-Login ohne globale MFA-Aenderung anmelden.

Tatsaechlich ueber Webformulare gespeichert, ausschliesslich Mandant19490:

- Fall887: vorhandenes positives Trainerfeedback, sportliche Zusage,
  dokumentiertes Einverstaendnis der volljaehrigen Person, Eintritt01.12.2026,
  endgueltige Aufnahme, klar synthetischer Lizenznachweis und expliziter
  Beitragsentscheid50%. Genau ein neues Demomitglied und eine Mannschaftszuordnung;
  bis einschliesslich Beitragsfreigabe keine automatische Rechnung erstellt.
- Fall891: gesetzliche Vertretung als Quelle ausgewaehlt, vorhandene
  `DEMO Guardian` ueber Dropdown zugeordnet und Einverstaendnis gespeichert.
  U18-Prozess blieb im Probetraining, ohne voreilige Mitgliedsanlage. Die
  englische Uebersicht zeigt weiterhin fehlendes Trainerfeedback, sportliche
  Zusage und Eintritt; der bestaetigte Vertretungsnachweis bleibt erhalten.
- Fall888: aus Probetraining auf Warteliste, anschliessend ueber `Erneut pruefen`
  zur sportlichen Pruefung. Keine Mitgliedsanlage. Nach abschliessender Korrektur
  wechseln Zeile und Tab-Zaehler in derselben Antwort auf Review1/Pool0;
  kein Reload und kein Zuruecksetzen von Filter, Suche, Sortierung oder aktivem Tab.

DE/EN sowie Desktop und390x844px visuell geprueft. Aufnahmedialog mit deckendem
Hintergrund, keine durchscheinende Tabelle und kein horizontaler Seitenueberlauf
(Dokument390px/Viewport390px). Temporare Mobilansicht danach zurueckgesetzt.
Demokatalog-Namen und eingegebene Nachweise sind Freitexte und bleiben unveraendert.
Die vorhandene globale Beschriftung `Meine Ansichten` blieb im englischen Rahmen
sichtbar; kein vollstaendiger neuer Abnahmestempel fuer alle fremden UI-Bereiche.

### Bei der Sichtpruefung korrigiert

1. Transparente Dialogflaeche: eigener `cu-admission-modal`-Hook und deckende
   helle/dunkle Oberflaeche nur fuer Aufnahme-/Beitragsdialoge.
2. Tab-Zaehler: neben `cachedTabs` auch das bereits materialisierte `content`-
   Schema erneuern. Aktionsform und Benutzerfilter bleiben erhalten. Nur auf
   erfolgreicher Mutation, nicht bei Validierungsfehlern. Der erste Ansatz ohne
   Content-Invalidierung bestand den echten Wartelisten-Browsertest nicht und
   wurde vor Abschluss ersetzt; eigener Regressionstest reproduziert den Fehler.
3. Langsame Formulare: reine Faktenprojektion nutzt den vorhandenen kurzlebigen
   Renderkontext; unnoetige und doppelte Projektionen bei Schemaaufbau entfernt.
   Kein neuer dauerhafter Cache. Schreibaktionen, Versionspruefung und Rechte
   bleiben frisch; nach jeder Projektion wird der Lesekontext wieder entfernt.
   Stapelaufrufe, Rechteentzug und fehlgeschlagene Mutationen separat getestet.

Native lesende CLI-Vergleichsmessung, kein Browser-SLA:

| Teilabfrage | Vorher | Nachher |
| --- | --- | --- |
| U18-Projektion891 |71 Queries /3,002s |18 /0,791s |
| Zusageformular887 |145 /5,368s |14 /0,621s |
| Einverstaendnisformular887 |216 /8,063s |28 /1,115s |

Inhalt und Versionsdaten identisch; kein Berechtigungs-Snapshot nach Rueckgabe.
74 gezielte Tests/537 Assertions gruen, darunter elf neue Formular-/Schema-
Regressionen mit157 Assertions. DE/EN3079 Schluessel erfolgreich geprueft.

DEV-Dateinachlauf52 Dateien, Manifest-Pin
`d02407922cd6434170b3719c5ba5a94c333d0de718566f76027b67f130154946`;
Sicherung `/root/clubunio-releases/admission-dev-source-1796327846381521263`.
26 native Fachchecks mit vollstaendigem Rollback,0 externen Lieferungen und
unveraenderten geschuetzten Konfigurationshashes. Separater lesender Helfer
`tools/admission-demo-web-inspect.php --inspect` bestaetigt elf Bedingungen der
tatsaechlich gespeicherten Browserdaten, ohne weitere Schreibvorgaenge.

### Migrationsstand nach parallelem Basisrelease

Waehrend dieser DEV-Abnahme wurde das separat autorisierte kombinierte Aufnahme-/
Datenschutz-Basisrelease auf Stage und PROD ausgeliefert. Nachweis:
[Aufnahme-/Datenschutzrelease](CLUBUNIO-ADMISSION-PRIVACY-RELEASE-20261203.md),
Dokumentationscommita0568e21. Das ist keine Auslieferung der hier neu gefundenen
Dialog-/Performance-/Tab-Korrekturen: dieser Nachlauf hat nur DEV veraendert.

Vor einem Folge-Release die aktuellen nativen Staende neu lesen; die alten
Vorinventuren und Promotionsplaene mit fehlendem Aufnahmeschema sind ueberholt.
Die vier vorhandenen Migrationen nicht erneut ausfuehren. Fuer einen Code-only-
PROD-Nachlauf ebenfalls den verbindlichen SVS-Gate mit frischer Kopie verwenden.
Die geplante Altdatenuebernahme ist weiterhin **nicht dauerhaft angewandt**;
sie braucht den frisch geprueften Zielplan einschliesslich manueller Sonderfaelle.
Keine Historie, Einwilligung, Lizenz oder Rechnung aus Demoergebnissen ableiten.

Noch keine vollstaendige eigene TL-Login-/U18-Aufnahme-/Wiederantritts-
Browserabnahme, kein nativer App-Build und kein echter Verband-/Provideraufruf.
Die entsprechenden automatisierten Fachpruefungen ersetzen nicht die noch
offenen Rollen-/Geraeteschritte. Die urspruengliche bedingte Gesamtuebernahme
wird nicht als vollstaendig erledigt bezeichnet.

## Separater TL-Testzugang auf DEV (03.12.2026)

Nach ausdruecklicher Benutzerfreigabe `horizon.admission.lead@example.invalid`
als eigenes Konto24540 angelegt, ausschliesslich im Demomandanten19490.
Systemrolle und frisch aus Fachzuordnungen ermittelte Rolle beide
`technical_lead`, Portal aktiv, kein dynamisches Verwaltungsprofil und keine
Plattformrechte. Eigene Selbstverknuepfung zur bereits synthetisch angelegten
DEMO-TL-Person85036; deren bestehendes Datenkonto bleibt unveraendert.
Genau eine aktuelle Demomannschaft, damit die vorbereiteten Antraege zugeordnet
sind. Keine echte Person, Einladung oder Vereinszuordnung angelegt/geaendert.

Guard-Helfer `tools/prepare-admission-demo-lead.php --inspect|--apply` prueft
DEV-Datenbank/-Schema, festen Demomandanten/-Datensatz, vorhandene aktuelle
Teamzuordnung, exakten Keycloak-Issuer und bestehenden Demo-Admin. Die neue
Keycloak-Identitaet bleibt bis zum erfolgreichen lokalen Konto-/Rollen-/Link-
Commit deaktiviert. Wiederholungen pruefen die bestehende Identitaet statt
Passwort, Rolle oder MFA neu zu setzen; unerwartete Teilstaende stoppen.

MFA bleibt verpflichtend, keine Store-Review-Ausnahme oder globale Policyaenderung.
Keycloak verlangt beim ersten Login `CONFIGURE_TOTP`. Die initiale Einrichtung
ist noch offen; kein OTP-Seed oder Wiederherstellungscode durch den Helfer erzeugt.
Deshalb noch keine angemeldete TL-Browserabnahme als erledigt ausweisen.

Acht native lesende Rechtechecks erfolgreich: Demoportal, sichtbarer zugeordneter
Antrag und sportliche Pruefung erlaubt; endgueltige Aufnahme, Lizenzverwaltung,
Beitragsfreigabe, Benutzerverwaltung und realer SV-Sissach-Mandant gesperrt.
Zweiter Inspect bestaetigt effektive Rolle, einzigen Mandanten, MFA-Pflicht und
Identitaetsbindung. Kein Stage-/PROD-Deploy oder Altdatenlauf durch diese Aktion.

Zugangsdaten nur unter
`C:\Users\Administrator\Documents\ClubUnio-Private\DEV-Aufnahme-TL-Zugang.json`
(ACL Administrator/SYSTEM) und
`/root/clubunio-review/dev-admission-lead/credentials.json` (0700/0600).
Kein Passwort im Chat, Git oder allgemeinen Releaseprotokoll.
48 gezielte Rollen-/MFA-/Aufnahmetests mit230 Assertions und DE/EN3079 Schluessel
erfolgreich. Erneutes `--apply` bestaetigt dasselbe aktive Konto ohne zweite
Mitgliedschaft oder Passwort-/MFA-Neusetzung.
