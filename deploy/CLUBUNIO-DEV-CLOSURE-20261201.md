# DEV-Pendenzen: technischer Abschlussstand vom 01.12.2026

Auftrag: alle eigenstaendig erledigbaren Pendenzen zuerst auf DEV abschliessen.
Dies ist ein gezielter DEV-Abschluss, keine Stage-/PROD-, SaaS- oder Storefreigabe.
Die unten aufgefuehrten externen und interaktiven Grenzen bleiben offen.

## Beitragsentscheidungen auf DEV

17 gezielt zusammengefuehrte Laufzeitdateien aus Quellcommit `e732133b` auf
dem bestehenden Pi-Release `20261128-clubunio-bexio-members-v1` installiert.
Native Varianten gegen die gemeinsame Git-Basis zusammengefuehrt; keine Konflikte.
Umgebung, vorhandener Konfigurationscache und Composer-Lock bytegleich erhalten.
Der bestehende Beitragsdialog ist erweitert; kein neuer API-/Berechtigungsweg.

Migration `2026_12_01_050010_contribution_bexio_adjustments` als Owner auf
`clubunio_dev` angewandt. Zwei neue Journal-/Auftragstabellen mit minimalen
Runtime-/Sequenzrechten; Ereignisse ohne UPDATE/DELETE, Auftraege ohne DELETE,
keine Schema-DDL-Rechte. Keine bestehenden Rechnungen angepasst.

Vorher verschluesselte Vollsicherung, Entschluesselungs-/Hashpruefung,
vollstaendige Wiederherstellung mit **322 Tabellen** und Migrationsprobe auf
dieser Wiederherstellung. Anschliessend DDL auf DEV mit ROLLBACK erprobt.
Der erste Applyversuch lief wegen konkurrierender Nutzung in den Locktimeout
und wurde vollstaendig zurueckgerollt. Unter kurzer gezielter DEV-Wartung
anschliessend erfolgreich angewandt; Anwendung danach wieder freigegeben.
Kein Prozess beendet, keine Sperre oder Datenbankregel entfernt.

Native Abnahme mit rein synthetischen, vollstaendig zurueckgerollten Daten:
zwei Teams ohne implizite Auswahl, zwei unterschiedliche Tarife, signierte
Quellenaenderung, Vorschau ohne Teamwrite, Vergleich zur vorhandenen Rechnung,
Behalten ohne Positionswrite, stale Kontext, DE/EN-Livewire-Rendering,
Rechteentzug, JSONB, FK-/Check-/Unique-Verletzungen und append-only-/DDL-Rechte.
**21 Checks**; keine echten Providerauftraege. Remote-Bexioanpassungen bleiben
ausgeschaltet. Ein echter Sandbox-Schreibtest ist nicht Bestandteil dieses Laufs.

Werkzeuge: `emit-contribution-decisions-dev.php`,
`backup-contribution-decisions-dev.py`, `apply-contribution-decisions-dev.py`,
`install-contribution-decisions-dev.py`, `package-contribution-decisions-dev.py`
und `tools/contribution-decisions-dev-qa.php`. Die DDL-Compiler/-Installer sind
instanzgebunden und kein pauschaler Neuinstallations- oder Wiederholungsbefehl.

## Clubhaus und Mehrprozesspruefung

Gemeinsamer Clubhaus-Reiter sowie Desktop-Ressourcendialog im angemeldeten
Browser geprueft; mobile Liste bei 390 x 844 ohne horizontalen Ueberlauf,
Anfrageformular mit nativen Feldern im Accessibility-Baum nachgewiesen.
Keine reale Ressource/Anfrage angelegt oder eingereicht.
Native DE/EN-Pagepruefung: drei Checks. Native Anfrage-/Reservationspruefung:
29 Checks mit vollstaendigem Rollback und ohne Versand.

Der echte Commit im isolierten Mehrprozesstest fand eine bisher verdeckte
Installationsluecke: `app/ClubUnio/Events` hatte Modus 2700 (root:www-data).
Damit war die Eventklasse fuer www-data nicht ladbar. Die bisherigen
Rollbacktests fuehrten den `afterCommit`-Callback nie aus. Nur diesem
Quellverzeichnis Gruppenlesen/-betreten hinzugefuegt (2750); keine
oeffentliche Freigabe oder Benutzer-/Anwendungsberechtigung geaendert.
`check-clubhouse-worker.php` laedt und instanziiert jetzt die Ereignisklasse
als Runtimebenutzer. Zusaetzlich sind alle app/config/lang/resources/public-
Quellverzeichnisse fuer den bestehenden Runtimebenutzer betretbar.

Isolierte Datenbank `clubunio_dev_closure_qa_20261201` ausschliesslich aus
DEV-Schema ohne Vereins-/Mitglieder-/Rechnungsdaten aufgebaut. PUBLIC-CONNECT
entzogen; keine Anwendung, Domain oder Worker dauerhaft daran angebunden.
Rein synthetische Fixtures bleiben als isolierter Pruefbestand erhalten.

`tools/dev-closure-concurrency-qa.php` startet zwei unabhaengige PHP-/PostgreSQL-
Prozesse, haelt die echte Mandantenzeilensperre und weist den wartenden zweiten
Backendprozess ueber `pg_stat_activity.wait_event_type=Lock` nach. Nach Freigabe
gewinnt genau eine Bestaetigung: HTTP200 gegen Validierungsstatus422; genau
eine bestaetigte Reservation bei zusammen zu grosser Personenzahl. Auch der
echte `afterCommit`-Callback laeuft hier. Keine Provider-/Empfaengerzustellung.

Offen bleiben echter KI-/Dokumentprovider, physische Geraete und Push sowie die
vollstaendige interaktive DE/EN-/Desktop-/Mobilabnahme aller Dialoge.

## Automatische Teamplanung

Zwoelf native Rollbackpruefungen mit den echten Autorisierungs-, Planungs- und
lokalen SFV-Quellenservices: explizites Opt-in, identische Wiederholung,
Uebernahme eines synthetischen SFV-Spiels, keine Duplikate, Quellenverschiebung
bei stabiler Termin-ID, Erhalt einer manuellen Aenderung, stale Revision,
Abschalten ohne Historienloeschung und frischer Rechteentzug.
Keine realen Mannschaften aktiviert oder Termine erzeugt.

Zweiter echter Mehrprozessfall in derselben isolierten QA-Datenbank:
konkurrierendes Opt-in derselben Mannschaft mit Revision0. Eine Konfiguration
mit Revision1 und genau ein Journalereignis; der zweite Lauf wird nach
beobachteter PostgreSQL-Sperrkonkurrenz als veraltet abgewiesen.
Reale Filament-Schreibroundtrips bleiben von diesen nativen Servicepruefungen
getrennt und brauchen eine stabile angemeldete Browsersitzung.

## Materialverwaltung: 504-Ursache behoben

Die angemeldete Materialseite lieferte im Browser 504. Neben der bereits
optimierten Navigation prueften Listen-/Aktionsauswahlen weiterhin alle
423 Mannschaftszuordnungen einzeln, jeweils mit frischem Konto und Teamabfrage.
`TeamMaterialAccess::teams()` bildet dieselben Konto-/Rollen-/Mandanten-/
Saison-/Teamgrenzen als gebuendelte Abfrage ab. Listen, Filter und Teamwahl
verwenden diese Abfrage; einzelne Mutationen behalten ihre frische Autorisierung.
Keine sitzungsweite Rechtezwischenspeicherung oder neue Freigabe.

12 Materialtests / 143 Assertions erfolgreich, einschliesslich Paritaet zur
Einzelautorisierung fuer alle Operationen/Office/Trainer/TL/Mitglied,
Widerruf, Simulation und begrenztem Querybudget fuer 423 Zuordnungen.
Gezielte PHP-Formatpruefung bestanden.

Native DEV-Messung nach Auslieferung: 423 Teams in **fuenf Abfragen**, initial
321ms fuer die Auswahl; vollstaendige Filament-Seite **2,168s DE / 1,775s EN**.
Wiederholungsmessungen stehen im Evidence-JSON. Synthetischer Actor und seine
Zuordnung nur innerhalb einer zurueckgerollten Transaktion; keine echten
Material-/Mitgliedsdatensaetze veraendert. Keine DDL-/Env-/Cachepolicyaenderung.
Nach der Korrektur verhinderte Chromes zeitweiliges NXDOMAIN die erneute
interaktive Sichtabnahme; native Renders sind kein Ersatz dafuer.

## Owner, Betrieb und Datenpendenzen

Owner-Folgepaket erneut nativ abgenommen: **26 Monitoring-/Provider-/Reactchecks,
16 DE/EN-Renders und 41 relationale Importpruefungen** mit Rollback; keine echten
SMTP-/OpenAI-/DNS-Mutationen. SMTP/OpenAI fuer den Zielverein weiter separat
einzurichten. Vorhandene allgemeine ClubUnio-SMTP-Zugangsdaten wurden nicht
ungefragt als Vereinsprofil zugeordnet.

Heutige PostgreSQL-, Google-Drive-Backup- und Sicherheitspruefdienste auf VPS:
Result=success / Exit0. Pi ohne fehlgeschlagene Dienste; Clubhauslauf erfolgreich.
Der vorhandene Google-Drive-Dauerbetrieb bleibt gueltig. Hetzner-Zugangsfreigabe,
externe Backup-Alarmzustellung, Aufbewahrung und koordinierter VPS-Neustart
bleiben eigenstaendige Betriebsaufgaben; keinen gemeinsamen Host neu gestartet.

Aktuelle rein lesende Auszaehlung fuer SV Sissach DEV: **1039 legacy**, davon
**219 aktuelle** Faelle nach bestehendem Archiv-/Austritts-/Statusfilter:

| Grund | Gesamt | Aktuell |
| --- | ---: | ---: |
| Ungueltige E-Mail | 982 | 181 |
| Ungueltiges Geburtsdatum | 27 | 19 |
| Minderjaehrig mit Eigenempfaenger | 25 | 14 |
| Fehlender Rechnungsempfaenger | 3 | 3 |
| Fehlender Name | 2 | 2 |

Keine Daten geraten, Freitexte ersetzt oder historische Reviewledger veraendert.

## MFA-App-Folgepaket abgeschlossen: Rollenpolicy auf DEV aktiv

Separaten DEV-Plattformclient um obligatorischen OTP-Flow/ACR ergaenzt und
realen Providertest bestanden. Neun Auth-Dateien und genau ein Featureflag
auf DEV aktiviert; 29 native Rollbackchecks/55 Regressionstests erfolgreich.
Andere Envbytes, Configwerte und Composer-Lock erhalten. Stage/PROD unveraendert.
[Abnahme, Sicherungen und praktisch getesteter Rueckweg](CLUBUNIO-ROLE-MFA-APP-DEV-20261201.md).

## MFA: Providerfolgeauftrag abgeschlossen, App-Policy weiter aus

Nach spaeterer Adminanmeldung und ausdruecklicher Freigabe beide DEV-Clients auf
eigenen LoA1-/LoA2-Flow umgestellt. Passwort-/OTP-/ACR-/Signaturtests fuer beide
Clients bestanden; Stage/PROD und alle sonstigen Clientattribute unveraendert.
Rollenbezogene App-Policy im anschliessenden Paket aktiviert. [Provider-Nachtrag mit Belegen und Rueckweg](CLUBUNIO-ROLE-MFA-DEV-20261201.md).

### Historischer Befund vor der Adminfreigabe

Der reale DEV-Providertest bestaetigt: sowohl einfacher Login als auch explizite
MFA-Anforderung fuehren bei der synthetischen Identitaet zur OTP-Einrichtung.
Testidentitaet danach entfernt, keine Mails. Der aktive DEV-Client bindet
`clubunio-verein-dev-mfa`: oben Passwort, danach die erste LoA-Bedingung bereits
mit Level2. Eine vorgelagerte Level1-Bedingung fehlt. Keycloak dokumentiert,
dass beim ersten Login die erste LoA-Bedingung unabhaengig vom angeforderten
Niveau ausgefuehrt wird. Das erklaert den beobachteten Fehler.

Korrekturweg: eigener DEV-Flow mit explizitem Level1 vor Level2, unveraenderter
starker ACR-Anforderung und Erhalt freiwillig eingerichteter Faktoren; danach
echten einfachen Login, Faktorlogin und signierte ACR-Claims pruefen. Erst nach
erfolgreichem Provider-/Anwendungsnachweis die rollenbezogene DEV-Policy aktivieren.
Keine Realm-/Stage-/PROD-Flowbindung pauschal aendern.

Konkrete Zugriffsgrenze: vorhandener Servicezugang erhaelt auf die benoetigte
Client-/Flowadministration HTTP403; die bestehende Browseridentitaet hat in der
Realm-Adminconsole ebenfalls keine Berechtigung. Keine neuen Adminrechte,
Bootstrapkonten oder Keycloak-Datenbankschreibzugriffe erzeugt. Die bereits
aktive Sicherheit und deaktivierte neue Policy bleiben erhalten.
Quelle: [Keycloak Step-up Authentication](https://www.keycloak.org/docs/latest/server_admin/#_step-up-flow).

## App und Abschlussgrenzen

130 gezielte Fluttertests bestanden. Native Android-Debugkandidaten mit
passender Firebase-Clientkonfiguration und gepruefter Kennung/Version/Build:
My SV Sissach Test **2.0.0+2**, Core **0.1.0+21**. Buildreport liest die Version
jetzt aus dem fertigen APK und weist abweichende Vereinsversionen ab.
17 Python-Markentests:16 bestanden, ein vorhandener Plattformskip.
Details und Hashes im Mobile-Repo `docs/DEV-CLOSURE-20261201.md`.

Nur lokale Artefakte, keine Distribution oder Storeaktion, kein aktiver
Updatekatalogeintrag ohne erreichbaren erlaubten Testlink. Core vor einem
Geraetetest explizit auf DEV waehlen; sein Standard bleibt PROD, es wurde kein
nativer Login oder Provideraufruf auf PROD ausgefuehrt. Ein parallel eingegangener Mobile-Commit dokumentiert einen separat gebauten
iOS-Core-Kandidaten0.1.0(21); er wurde erhalten, Core-Android danach ebenfalls
auf Build21 nachgezogen. iPhone-Vereinsbuild sowie physische Geraete-, Push-,
Wallet- und Deep-Linkabnahme bleiben offen.

Gemeinsamer Backendfokus:178 Tests /1588 Assertions bestanden; zentrale DE/EN-
Pruefung3076 JSON-Schluessel ohne Literalrueckstand. Weitere Vertreter-/Finanz-
Regression:170 Tests /1301 Assertions erfolgreich. Nachweise im Evidenceverzeichnis.
GitHub-Owner-CI fuer Quellcommit b29d90f0 erfolgreich: Lauf46689806610.
Kein pauschaler Vollabnahmeanspruch.

## Belege, Wiederholung und Rueckweg

Nichtgeheime [Belege](evidence/dev-closure-20261201/validation.json) und getrennte
native JSON-Nachweise unter `deploy/evidence/dev-closure-20261201/`.
Private DB-Sicherung/Restore-/Applybelege auf VPS:
`/root/clubunio-releases/contribution-decisions-dev-20261201`.
Private Pi-Quellsicherungen: `/root/contribution-decisions-dev-20261201`,
`/root/dev-material-performance-20261201`,
`/root/dev-material-performance-format-20261201` und `/root/dev-closure-20261201`.

Vor Rueckweg neue fremde Aenderungen und Hashes pruefen. Fuer Material zuerst
den reinen Formatnachtrag, dann nur die beiden eigenen Quellen zuruecknehmen;
Viewcache erneuern und FPM gezielt laden. Fuer Clubhauscheck vorherige einzelne
Pruefdatei verwenden. Das korrigierte Ereignisverzeichnis nicht wieder unlesbar
machen, solange die Clubhaus-Erweiterung aktiv ist.
Bei Beitragsrueckweg Remote-Feature gesperrt halten, offene Auftraege pruefen
und nur die eigenen Quellen zuruecknehmen; Journal, Ledger und neue Tabellen
erhalten. Kein down(), Datenrefresh oder Restore ueber inzwischen neue Fachdaten.
Stage/PROD bleiben in diesem Auftrag unveraendert.
