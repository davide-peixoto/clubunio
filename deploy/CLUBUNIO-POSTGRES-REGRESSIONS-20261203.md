# Zusaetzliche PostgreSQL-Abnahme und Dossierkorrekturen

## Gefundene Anwendungsfehler

Nachrichtenvorlagen erben die administrative Ressourcenbasis der Einstellungen.
Deren neuer Filter verwendete `area`/`key` auch auf `message_templates`; die
Vorlagenliste scheiterte deshalb an fehlenden Spalten. `SettingResource` wendet
die Einstellungsfilter jetzt ausschliesslich auf das Setting-Modell an. Der
Mandantenfilter bleibt fuer beide Ressourcen verbindlich. Ein SQLite-Regressionstest
prueft eigene/fremde Vorlagen und weiterhin verborgene Mail-/ERP-Einstellungen.

Die Importaktionen im Rechnungsdossier fragten auch bei archivierten Rechnungen
den aktiven Quelldokumentvertrag ab. Das konnte das ganze Dossier mit404 beenden.
Archivierte Dossiers fragen kein aktives Import-PDF ab; die frische, mandantengebundene
Eigentumspruefung erlaubt Rechnungen im Archiv fuer berechtigte Rechnungsleser.
Persoenliche Rechnungszugriffe behalten ihre aktive Rechnungsauswahl. Wiederherstellung
laeuft weiterhin ueber den berechtigungs- und versionsgeprueften Workflow. Neue Tests
pruefen die Wiederherstellungsaktion und die Abweisung eines fremden Mandanten.

## Auslieferung

Quelle `eace332a`: drei Anwendungsdateien und ein eigener nativer QA-Helfer.
DEV, Stage und PROD installiert; je acht synthetische Fachchecks erfolgreich,
Rollback und Providerzugriff0. Konfiguration und ACLs erhalten. Healthchecks200.
46 gezielte lokale Tests/660 Assertions und3079 DE/EN-Schluessel erfolgreich.

PROD-Code-Release `02600797dc9748b08844b0a69c2f97a5` mit frischer Kopie,
identischem Schema bei188 Migrationen,268 Datenerhaltungschecks, konfliktfreiem
Kopiedelta und Wiederholung0Writes. Kein Live-Import. Schemahash unveraendert:
`cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc`.
Importvertrag nach exaktem Runtimeabgleich aktiviert. Quellvorherbilder unter
`/root/clubunio-releases/postgres-regressions-ENV-ZEIT/`; privater Gatebeleg im
release-checks-Verzeichnis des Releases. Rueckweg nur fuer die vier geprueften
Dateien mit erneutem PROD-Gate, ohne pauschales Zuruecksetzen fremder Aenderungen.

## Isolierte Datenbankabnahme

Eigener PostgreSQL16-Cluster, ausschliesslich localhost16483. Grundlage sind
Schema/Migrationsmetadaten und synthetische Rollen. Keine Mitgliederkopie.
Jede Testklasse erhaelt eine frische disposable Datenbank aus der unveraenderten
synthetischen Vorlage. Eigener unprivilegierter OS-/DB-Benutzer; keine native
Instanzkonfiguration oder Providerzugangsdaten in dieser Testumgebung.

`Tests\TestCase` unterstuetzt den expliziten Einstieg mit `CLUBUNIO_TEST_DB=1`
und `CLUBUNIO_ISOLATED_PG_CONFIG` als privatem lokalen JSON-Pfad. Vor Providerboot
wird die Testverbindung gesetzt. Host127.0.0.1, Port16483, Benutzerclubunio_qa und
Datenbankdb_acdf8d_dclubora sind fest geprueft; nach Bootstrap folgen echte
Serverport-/Datenbank-/Markerpruefung. Ein gleicher Datenbankname allein reicht
nicht. Worker fuer echte Zwei-Verbindungs-Rennen verwenden denselben Einstieg.
Private Verbindung/Passwortdateien gehoeren nicht ins Repository.

Bereinigte Testvorbereitungen: explizite MalwareScanner-Doubles fuer Dateiablaufe,
aktuelle Methodenvertraege, Pflichtcodes, aktive Saison/Trainingsperiode,
historische Storage-Zuordnung, bestaetigter Beitragsentscheid, aktuelle uebersetzte
UI-Texte und bedingt freigeschaltete Dossiertabs. Chat-Fanout wird im Test wie im
Produkt ueber seinen Publikationsworker geprueft. Die begrenzten SQL-Budgets
beruecksichtigen die neu hinzugekommenen Consent-/Importeigentumspruefungen.
Manuelle Spielaenderungen und geschuetzte SFV-Quellplatzierung werden getrennt
getestet. Die bestehenden Virenscanner-Fehler-/Schadcode-Tests bleiben erhalten.

Archivierte Adaptertests verwenden die vier exakt SHA-geprueften damaligen
DEV-Varianten ausschliesslich in eigenen Prozessen mit SQLite. Owner-/Menue-DDL
laeuft auf separaten leeren Testdatenbanken. Die optionale generierte Platzansicht
verwendet nur synthetische Daten. Echte Providerabnahmen und angemeldete visuelle
Chrome-Abnahme werden getrennt ausgewiesen.

## Vollstaendiger PostgreSQL-Nachlauf

108 Testklassen auf dem committierten Stand042607c1:1270 Tests/21299 Assertions
bestanden,0 Fehler; ein expliziter Live-Azure-Roundtrip uebersprungen.
14 echte Zwei-Verbindungs-/Push-Isolationstests anschliessend ebenfalls erfolgreich.
Der Konkurrenzhelfer rekonstruiert die optionale area_id-Spalte samt lokalem FK
in seinem eigenen leeren Schema, wenn die Ausgangsstruktur sie bereits enthaelt.
35 native Owner-/Menue-Migrations- und Platzansichtstests sowie zehn gehashte
historische Adaptertests erfolgreich. Alle Testdaten/-schemas wurden zurueckgerollt
oder ueber den geprueften eigenen Cleanup entfernt.

Die vier weiterhin separat gesperrten Providerchecks sind der echte private Azure-
Upload-Roundtrip und drei historische Sponsor-/Dokumenten-Liveabnahmen. Sie laufen
bewusst nicht mit umgebogenen Sicherheitsfences oder fremden Fachdaten. Die normale
Windows-Suite blieb gruen (2342 bestanden,1296 Opt-in-Skips im ersten Nachlauf);
der abschliessende Linuxlauf ist unten dokumentiert.

## Abschliessender Stand

Linux auf committiertem Stand ea3a1341: 2343 Tests bestanden, 148355 Assertions,
0 Fehler, 1296 explizite Opt-in-Skips. Davon sind 1292 anhand von Testklasse und
Testname durch die tatsaechlich erfolgreichen Zusatzlaeufe abgedeckt. Die vier
oben genannten echten Providerchecks bleiben separat offen.
PostgreSQL: 1270 bestanden / 21299 Assertions / ein Live-Skip; native DDL/Views:
35 / 274; historische Adapter: 10 / 52; Zwei-Verbindungsrennen: 14 / 249.
Der isolierte Testcluster und der eigene SSH-Tunnel wurden gestoppt.

Beide Anwendungsfehler sind auf DEV, Stage und PROD behoben. Abschliessend je
53 native Rollbackchecks ohne Provider-Versand. PROD-Gate fuer diese Korrekturen:
02600797dc9748b08844b0a69c2f97a5; fuer den nachfolgenden Aufnahmedialog:
7e49ae0edfcf475785f99c8455ddf0dd. Je 268 Erhaltungschecks, Delta-Wiederholung
0 Writes, aktivierter exakter Runtime-Stand; kein Live-Import.
[Aggregierter Beleg](evidence/final-acceptance-release-20261203.json).

## Provider-Nachabnahme abgeschlossen

Die vier zuvor offenen Livechecks sind nach expliziter Freigabe erfolgreich:
42 Azure-Assertions und31 Assertions auf nativer DEV-Runtime. Die historischen
Angaben oben beschreiben den damaligen Stand. Browserlogin/MFA weiterhin offen.
[Nachweis und Testanpassungen](CLUBUNIO-PROVIDER-BROWSER-ACCEPTANCE-20261203.md).
