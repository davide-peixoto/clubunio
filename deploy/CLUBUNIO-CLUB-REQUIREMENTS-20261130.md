# Vereinsanforderungen 30.11.2026

## DEV-Nachabnahme 01.12.2026

Native Teamautomatik mit echten SFV-/Planungsservices und zwoelf Rollbackchecks
abgenommen; dazu paralleles Opt-in mit zwei PostgreSQL-Backends, beobachteter
Zeilensperre und genau einem Gewinner in isolierter schemafrischer QA-Datenbank.
Material-504 korrigiert, gebuendelte Teamwahl mit unveraenderten Zugriffsgrenzen:
423 Teams/fuenf Abfragen, DE/EN-Renders unter drei Sekunden. Beitraege inzwischen
auf DEV samt Journalmigration; Remote-Bexioanpassungen weiterhin aus.
170 Vertreter-/Finanzregressionstests mit1301 Assertions erfolgreich.
MFA-Ursache (fehlende vorgelagerte LoA1-Bedingung) geklaert, benoetigte
Keycloak-Adminrechte fehlen. Policy bleibt aus. Reale Filament-/Login-/Geraete-
Endabnahme, Providerzugriffe und fachliche Datenkorrekturen bleiben separat.
[Aktueller Stand, Belege und Rueckweg](CLUBUNIO-DEV-CLOSURE-20261201.md).

Freigabe: Umsetzung der besprochenen Fachpakete, parallele Bearbeitung und
anschliessende gezielte DEV-Abnahme. Keine Freigabe fuer Stage/PROD, externe
Sendungen, echte Rechnungen/Zahlungen oder Store-Veroeffentlichung. Bestehende
Daten und fremde parallele Aenderungen erhalten. Alle aktivierten UI-Sprachen
(DE/EN), bestehendes Vereinsdesign, frische serverseitige Rechte und Web/API/App.

## Pakete und verbindliche Abnahme

| Paket | Umfang | Stand |
| --- | --- | --- |
| 1 | Gemeinsame Fachmodelle, Migrationen, MFA nach wirksamer Rolle | Lokale Policy getestet; Provider-Gate offen |
| 2 | Gesetzliche Vertretungen und berechtigte Kontakte, mehrere Personen/Organisationen je Kind | Backend DEV nur Mandant4 aktiv; vier Adapter abgeglichen, 1369 Billingzuordnungen und 1071 Review; Geraete-/Signierabnahme offen |
| 3 | Anmeldung U18 mit mindestens einer gesetzlichen Vertretung; verifiziertes Login und Kinderzugriff | Backend DEV nur Mandant4 aktiv; DE/EN-Formular geprueft, persoenliche Login-Endstrecke offen |
| 4 | Spesenfilter Person/Mannschaft in Web/API/App | Benutzerabnahme 01.12.2026: getestet und passt; daraus keine Build-/Geraeteabnahme anderer Pakete ableiten |
| 5 | Feste Vereinsgruppen plus eigene Gruppenchats in Web/App | Backend DEV nur Mandant4, Bild-Lebenszyklus/Rechte lokal getestet; native Push-Abnahme offen |
| 6 | Veranstaltungen mit Mindestalter und mehreren exklusiven Mannschaften | Backend DEV nur Mandant4; Altbestand ohne neue Regeln unveraendert |
| 7 | Jahrgangs- oder Mannschaftsbeitraege je Verein/Saison | Auf DEV; native DDL-/FK-Negativtests bestanden, bisheriger Modus Standard |
| 8 | Mannschaftsmaterial, Uebergabe/Rueckgabe/Saisonuebernahme ohne Lagerverwaltung | Backend DEV nur Mandant4; Web/API/App-Fach-/Widgettests bestanden |
| 9 | Automatische Teamplanung je Mannschaft/Saison | Auf DEV, alle 15 Minuten; alle bestehenden Team-Opt-ins weiterhin aus |

### Rueckmeldung zur Abnahme am 01.12.2026

Nachtrag Paket7: Benutzer hat anschliessend einen ausdruecklichen
Entscheidungsdialog fuer Einzel-/Saisonlauf verlangt, einschliesslich Vergleich
und kontrollierter Anpassung bestehender Beitraege. Dies erweitert den bisherigen
unveraendert-behalten-Standard nur nach persoenlicher Bestaetigung. Lokaler
Folgeausbau, nicht Bestandteil des bisherigen DEV-Release:
[Beitragsentscheidungen und Bexio-Grenzen](CLUBUNIO-CONTRIBUTION-DECISIONS.md).

- Paket4 vom Benutzer getestet und als passend bestaetigt. Konkrete Plattform/
  Buildnummer nicht angegeben; keine zusaetzliche Geraete-/Pushabnahme behaupten.
- Pakete2/3/5: persoenliche Abnahme noch durchzufuehren; Pakete6/8: Test ausstehend.
- Paket1: automatische MFA-Entscheidung anhand bestehender geschuetzter Rollen
  und aktiver TL-Zuordnung implementiert; Provider-Gate und DEV-Aktivierung offen.
  Frei benannte dynamische Profile werden nicht anhand ihres Namens erkannt.
- Paket7: Codepruefung bestaetigt Ehren-/Freiflag, festen Familienrabatt mit
  Deckelung, eindeutige Mehrfachteamregel, Tarif-/Zuordnungskonflikte und Schutz
  bestehender Belege. Ehren-/Freiflag setzt den Nettobeitrag auf null, umgeht
  aber keine erforderlichen Tarife/Spielerzuordnungen. Kein automatischer
  Trainer-/Vorstandserlass allein aus einer Rolle; keine automatische zeitanteilige
  Ein-/Austritts- oder Mannschaftswechselberechnung in diesem Service.
  Solche Zusatzregeln zuerst fachlich definieren, nicht als abgenommen behaupten.

Nur Dokumentation der Rueckmeldung; keine Daten-, Rechte-, Provider-,
Featureflag- oder DEV-/Stage-/PROD-Auslieferung durch diese Statusaufnahme.
Gezielter lokaler Nachlauf: ContributionBasisTest und RoleMfaPolicyTest,
41 Tests / 313 Assertions erfolgreich; keine erneute native Providerabnahme.

### Sicherheit und Vertretungen

MFA verpflichtend fuer Vereins-/Plattformadmins, Geschaeftsstelle und technische
Leiter; fuer Trainer, Mitglieder und Vertreter ohne solche Zusatzfunktionen
freiwillig. Bestehende freiwillige Faktoren nicht entfernen. Privilegwechsel
muessen auch in vorhandenen Web-/App-Sitzungen erneut geprueft werden. Der
Kontext mit schwaecheren Rechten darf keine geschuetzte Funktion freigeben.
Ein vom Client gelieferter Rollenname ist niemals ein MFA-Nachweis.

Gesetzliche Vertretung und berechtigte Betreuungsperson sind getrennte Fakten.
Grosseltern koennen Termine verwalten, ohne automatisch gesetzliche Vertreter
zu sein. Unter18 muss mindestens eine gesetzliche Vertretung vorhanden sein.
Ein eingereichter, noch nicht akzeptierter Antrag begruendet keine Kinderrechte.
Nach Speicherung durch Berechtigte bzw. Annahme des Antrags und unabhaengig
verifiziertem persoenlichem Login erfolgt die passende Zuordnung ohne zweite
manuelle Freigaberunde. Organisationen mit persoenlichen Ansprechpartnern,
keine geteilten Heimkonten. Ambige E-Mails nicht automatisch zusammenfuehren.
Widerruf, Geltungsdauer, Volljaehrigkeit und vorhandene Sperren beachten.
Bestehende Mutter-/Vaterfelder bleiben bis gepruefter Migration erhalten.
Vertretung und Familienrabatt sind unabhaengige Konzepte.

### Material und Beitraege

Material ausschliesslich pro Mannschaft/Saison; keine Lagerorte, zentralen
Bestaende, Einkaufs- oder Lagerbuchungen. Bestehende Quittungen und Rueckgaben
weiterverwenden, unveraenderliche Nachweise nicht nachtraeglich umschreiben.
Beitragsmodus pro Verein/Saison, bisheriger Jahrgangsmodus bleibt Standard.
Mehrfachmannschaften eindeutig aufloesen oder Vorschau sperren; keine Aenderung
bereits erstellter Rechnungen und keine automatische Bexio-Livebuchung.

### Chats und Veranstaltungen

Feste Gruppen: alle Teamstaffs inklusive TL/Admin/Office; TL/Admin/Office;
Vorstand nach aktiver Funktionszuordnung. Vorstand nicht pauschal fuer alle
Administratoren lesbar. Eigene Gruppen nur mit bestehendem dynamischen Recht
und erlaubter Kontaktsuche. Mitgliedschaft, Nachrichtenverlauf und Push bei
Beitritt/Entzug frisch pruefen. Neue Teilnehmer sehen standardmaessig nur
Nachrichten ab Beitritt. Keine echte Benachrichtigung ohne Testfreigabe.
Veranstaltungsalter am Veranstaltungstag und anhand des Teilnehmers pruefen,
nicht anhand des anmeldenden Vertreters. Mannschaften als berechtigte Menge,
keine implizite Erweiterung von Dossier-/Personensuchrechten.

### Automatische Teamplanung

Schalter pro Mannschaft/Saison, bestehende Teams standardmaessig unveraendert.
Bei Aktivierung bevorstehende Trainings aus dem gueltigen Trainingsplan und
SFV-Spiele in den Mannschaftskalender uebernehmen; Sommer/Winter, Hallen und
sportneutrale Anlagen beruecksichtigen. Wiederholbare Synchronisation mit
stabiler Quellzuordnung, ohne Duplikate. Bestehende manuelle Anpassungen,
Teilnahmen, Garderoben und Anlagenuebersteuerungen erhalten. Abschalten beendet
den automatischen Nachlauf, loescht keine historischen Termine. Aenderungen
und Konflikte werden nachvollziehbar statt still verworfen. Scheduler erst
nach Fachtests und explizit nur in der freigegebenen DEV-Instanz aktivieren.

## Auslieferung und Rueckweg

Jedes Paket erst nach gezielten Fach-/Rechte-/Mandanten-/Sprachtests und
vollstaendiger Bestandspruefung als abgenommen markieren. Additive Owner-DDL,
verschluesselte Sicherung und Rollback vor Live-Migration. Neue Tabellen und
Audit beim Code-Rueckweg erhalten; kein Refresh/Down/Restore ueber Fachdaten.
Native Geraete-/Pushabnahme und App-Neubau getrennt ausweisen. Kein Push auf
Stage-/PROD-Branches oder unkontrolliertes Server-Checkout.

## Gemeinsame Nachweise und verbleibende Grenzen

- Gemeinsamer abschliessender PHP-Lauf: 263 Tests / 2205 Assertions
  erfolgreich; Automatik zuletzt 21 Tests / 116 Assertions.
  In-Memory-/Registrytests, kein Ersatz fuer native Anwendungsabnahme.
- Flutter: abschliessender gemeinsamer Fokuslauf mit 73 Tests erfolgreich, einschliesslich
  Vertreter, Material, API-Vertraege, Spesenfilter, Events, Chats und My Teams.
  Fuenf Quellkataloge zusammengefuehrt, aktive Sprachfreigabe bleibt DE/EN.
- Gezielte Flutter-Analyse von 15 geaenderten Produktionsbereichen ohne Befund;
  Deploypfad-/Metadaten-/Rueckwegtests 13/13 erfolgreich.
- Chat-Frontend in isolierten Chrome-Fixtures: 24/24 Tests bestanden, inklusive
  320/390/1280px, Gruppenrechte, unveraenderliche Wiederholung und Vorstandwahl.
  Fuer den Wiederholungslauf vorhandenes Playwright ueber PLAYWRIGHT_MODULE
  eingebunden; kein Paket-/Lockdateiwechsel. Kein authentifizierter DEV-Test.
- Backend-Sprachcheck: 3075 JSON-Schluessel plus eigene PHP-Kataloge, kein
  offener Literalrueckstand. Gezielt analysierte App-Dateien ohne Befund.
- Native PostgreSQL-Pruefung: neue isolierte Datenbank
  `clubunio_requirements_qa_20261130` und anschliessend die neue Revision
  `clubunio_requirements_qa_20261130_v2` aus reinem DEV-Schemadump, ohne Quelldaten.
  Alle sechs Migrationen und 18 neuen Tabellen mit minimalen DML-/Sequenzrechten
  ausgefuehrt. Zwoelf synthetische Beitrags-FK-/Unique-/Check-Negativtests
  bestanden und ihre Testdaten zurueckgerollt. Nur Owner-Zugriff, kein PUBLIC
  CONNECT, kein Anwendungskonto/Worker an diese Datenbank angebunden.
  Erste Belege: `/root/clubunio-requirements-qa-20261130.HmnNKMVn`; aktuelles DDL
  inklusive `last_scanned_at`: `/root/clubunio-requirements-qa-20261130.Np6frYkH`
  auf dem VPS. Beide QA-Datenbanken bewusst nicht geloescht oder wiederverwendet.
- 36 synthetisch parametrisierte Vertreterabfragen mit allen Rechten und
  Featureflagkombinationen auf PostgreSQL erfolgreich erklaert (`EXPLAIN`).
  Syntax-/Strukturnachweis, kein Ersatz fuer Zugriffs- und Parallelitaetstests.
- Diese isolierten QA-Pruefungen migrierten weder DEV noch Stage/PROD und
  verwendeten keine Quelldatensaetze. DEV wurde anschliessend separat wie
  unten dokumentiert migriert; kein Refresh und keine echten Testsendungen.

Weitere Gates: Vertreter-Adapter/gepruefte Bestandsmigration/private API,
native Zeilen-/Signier-/Parallelabnahme, echte Provider-MFA, angemeldete
Browserabnahme und native Geraete-/Pushpruefung. Automatik-Absagen sind lokal
getestet; echte Filament-Roundtrips/Locks und Quellenkonfliktabnahme bleiben offen.
Der derzeitige Opt-in-Stand ist keine vollstaendige Fach-/Produktionsabnahme.

## Tatsaechlicher DEV-Release am 30.11.2026

Gezielter In-place-Release auf dem bestehenden Pi-DEV-Pfad
`/var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1`.
Kein pauschaler Git-Checkout und keine Aenderung an Stage/PROD.

1. Reines Schemageruest in zwei neuen isolierten nativen QA-Datenbanken geprueft.
   Auditprivilegien mit absichtlich erweiterten Rechten getestet und im Rollback
   auf append-only begrenzt. Keine Quelldaten/Anwendungsworker in QA.
2. Vollstaendige DEV-DB verschluesselt gesichert; Entschluesselung, Hash und
   `pg_restore --list` geprueft. Backup/Belege auf VPS unter
   `/root/clubunio-releases/club-requirements-db-20261130`.
3. Sechs additive Migrationen mit minimalen Runtime-/Sequenzrechten auf
   `clubunio_dev` angewendet. 18 neue Tabellen; keine Bestandsupdates. Zum
   Releasezeitpunkt null Automatik-Konfigurationen und null aktivierte Teams.
4. 159 Runtime-Dateien nach Vorpruefung/Digests unter kurzer Wartung eingespielt,
   Konfigurations-/Route-/Viewcache aufgebaut, PHP-FPM neu geladen, Anwendung
   wieder freigegeben. Nur DEV-Mobile-Pushworker neu gestartet.
5. Automatik, Chatgruppen, Eventregeln und Material auf DEV freigegeben, Allowlist
   ausschliesslich nativer Mandant4 (`sv-sissach`). Zusaetzlicher Team-Opt-in
   bleibt erforderlich; keine fremden Mandanten oder Benutzerprofile umgestellt.
6. Elf eigene nichtgeheime Flags dauerhaft in der DEV-Umgebung hinterlegt.
   Alle anderen Bytes und Dateirechte unveraendert, vorherige Umgebung und
   gecachte Konfiguration nur verschluesselt im privaten Rueckweg gespeichert.
7. Health200, Login302 und Mobile-Kontext/Chatgruppen ohne Token401 geprueft.
   Scheduler mit `*/15` registriert; kein absichtlicher Lauf gegen echte Teams.
   Chrome konnte `dev.clubunio.ch` nicht aufloesen; daher keine angemeldete
   Sichtpruefung als bestanden behauptet. HTTPS-Terminalpruefung war erfolgreich.

Gesperrte Teilpakete: Vertreterflag=false, Mandantenliste leer; MFAflag=false.
Sechs Auth-/MFA-Dateien und vier abweichende DEV-Vertreteradapter wurden bewusst
nicht deployt. Die aktuelle private DEV-Finanz-/Anmeldevariante nicht durch
lokale Neuerungen ersetzen, bevor die Adaptergrenzen einzeln abgenommen sind.
Der echte Keycloak-Providertest verlangte auch im optionalen Pfad Faktoreinrichtung;
synthetische Testidentitaet wieder entfernt. Keine bestehende MFA abgeschwaecht.
Die Rechnungsempfaengerfrage ist inzwischen durch ausdrueckliche Kontaktwahl
entschieden und lokal umgesetzt; bestehende Daten noch nicht konvertiert.
Niemals eine Nominierung aus `right_billing` ableiten. Aktueller Folgeauftrag:
[Rechnungsempfaenger und Bestandsmigration](CLUBUNIO-REPRESENTATIVE-BILLING.md).

### Versionsbelege und Rueckweg

- DDL-SHA256: `da032e5dba3b997a4f5917c653ca3dec9b37b306298a43aa70b7c16e804ebcd7`.
- Runtime-Manifest: `c358ced20ea107de5c0296e77bb62a0890d901fa3267925405f915e1a654e521`.
- Vorpruefung: `8e0a1c83a8b77a13d41dbc157784fd9d9ff5c818b054d8f755b64d43b49f4df4`.
- Abschlussbeleg: `9f5b670bdff0a4cd264eeaa53d89b57b91d430d083094ca8b0f49a94dce911c3`.
- Privater Pi-Rueckweg:
  `/root/clubunio-releases/club-requirements-20261130/<Runtime-Manifest>/`.

Vor einem Rueckweg neue Modulflags abschalten; Source-/Cache-/Umgebungssicherung
nur gegen die versiegelten Hashes und Dateirechte wiederherstellen. Additive
Tabellen, Termine, Teilnahmen und Audit erhalten; kein `down`, DB-Refresh oder
pauschaler Dump-Restore ueber spaetere Fachdaten. Installerskripte verlangen
exaktes Ziel, Owner und Artefaktbelege; keine Wiederanwendung als Routinebefehl.
