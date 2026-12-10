# PROD: Igloo und weitere Elternzuordnungen (10.12.2026)

Aktueller Folgeabgleich10.12.: weitere Eltern-/Bexio-Korrekturen auf PROD angewandt,
3360 Bindungen ohne ungeklaerte Status-/Betraegdifferenz live bestaetigt;
2 fehlende Bexio-Kontakte und konkrete Familienangaben bleiben offen.
[Neuer aktueller PROD-Nachweis](CLUBUNIO-PROD-DATA-COMPLETION-20261210.md).
Die folgenden bisherigen Zaehler beschreiben die jeweils fruehere Abnahme.

## Tatsaechlich produktiver Stand

Release `924d74812e474f30bf405bb2141bd89f` wurde ueber das verbindliche
SV-Sissach-Release-Gate angewandt und danach als echter App-Benutzer
`clubunio-prod` auf der Datenbank `clubunio_prod` nachgelesen.
Live-Nachweis: 2026-12-10T21:46:46+01:00 (Europe/Zurich).
Dies ist eine ausgefuehrte PROD-Aenderung, keine reine Kopieabnahme.

| Paket | Auf Kopie getestet | Auf PROD angewandt | Live nachgelesen |
| --- | --- | --- | --- |
| Igloo Garderobe/Ballhaus/Bus | ja | 3 aktive Boxen | ja |
| Eindeutige gesetzliche Elternbeziehungen | 323 | 323 | ja |
| Gmail-Kindersicht aus vorherigem Release | erhalten | zuvor korrigiert | 2 Kinder fuer Ansicht/Termine |

## Igloo

Nur der ausdruecklich beauftragte bestehende PHPMaker-Bestand wurde lesend
ausgewertet. Alle drei Geraete stimmen mit dem echten Anbieterbestand ueberein;
OAuth und GET-Geraeteabruf200. Vorhandene Client-Zugangsdaten stimmen bereits
ueberein. Geraete- und Notfallwerte verschluesselt uebertragen und verschluesselt
gespeichert; sechs geschuetzte Ruecklesepruefungen erfolgreich.

Busgeraet eindeutig dem bestehenden VW-Bus ueber dessen Altsystemkennung
zugeordnet. Admins erhalten ihre bestehende Verwaltungssicht; das persoenliche
Gmail-Testkonto zwei ausdrueckliche Freigaben fuer Garderobe/Ballhaus.
Bus-PINs bleiben an die vorhandene Reservierungs- und Rollenpruefung gebunden.
Alle vier aktiven Testkonten koennen den Keybox-Bereich im Profil erreichen.

PIN-Ausgabe ist nur fuer diese drei Boxen des SV Sissach freigegeben.
Keine PIN erzeugt und kein Schloss betaetigt. Der physische Funktionstest
bleibt offen; weder Hardwarepruefung noch Notfallcode-Rotation wird behauptet.
Keine bekannte noch gueltige serverseitige Alt-PIN vorhanden; lokale private
Telefon-Caches werden nicht uebernommen.

## Elternrechte und Schutz vorhandener Fachbearbeitung

323 bestaetigte gesetzliche Mutter-/Vaterbeziehungen aktiver Minderjaehriger
mit eindeutigem Namen und gleicher Quell-/Kontakt-E-Mail vorbereitet.
Nur initiale unveraenderte Importrevisionen mit positiver Importprovenienz
zulassen; manuelle Aenderungen und mehrdeutige Identitaeten ausschliessen.
Je Beziehung Loginadresse und Login-/Ansicht-/Terminrecht ueber den bestehenden
Vertreterdienst setzen. Keine Konten aktivieren, keine Nachweise erfinden und
keine automatischen Rollen vergeben. Der echte E-Mail-Nachweis und die normale
Vereinszugangskontrolle bleiben Voraussetzung fuer spaetere Elternanmeldungen.

Rechnungsempfaengeridentitaet je Mitglied vorher/nachher identisch geprueft.
Rechnungs-, Dokument- und Aenderungsrechte bleiben erhalten. Fuer diese reine
Loginmetadatenpflege die Bexio-Kontakt-Synchronisation ausschliesslich im
Migrationsprozess unterdruecken und unmittelbar wiederherstellen; keine
persistente Abschaltung und kein externer Kontakt-/Rechnungsschreibaufruf.

20 Beziehungen bleiben bewusst unberuehrt:1 ohne gueltige E-Mail,
16 mit geteilter/mehrdeutiger E-Mail-Identitaet,3 mit abweichenden Quelldaten.
Dies sind Beziehungsdatensaetze, keine20 gesperrten Benutzerkonten.
Die Kontopruefung/Einladung neuer Testpersonen bleibt ein separater Schritt.

## Abnahme und Rueckweg

Frische vollstaendige PROD-Kopie:358 Checks,362 Tabellen; nur6 beauftragte
Tabellen geaendert,356 andere Tabellen identisch. Accounts, Vereinsrollen,
Mitglieder, Rechnungen, Trainings und Keycloak-Verknuepfungen erhalten.
Abweichende E-Mail und manuell erhoehte Vertreterrevision im Negativtest
ausgeschlossen. Schreiben und fachliche Nachpruefung in einer Transaktion;
bei Fehler vor Abschluss Rollback des Pakets. Kein Versand/Providerjob.

Gate-inspect und erneuter apply-Kopielauf:285 Erhaltungschecks, Kopiemerge
0 Inserts/0 Updates/0 Konflikte/0 Missing-Review und Wiederholung0Writes;
unveraendertes Schema199. HTTPS-/up vom VPS auf beiden produktiven Domains200.
Normaler PHPMaker-Abgleich bleibt beendet; Export-only fuer die Releaseprobe
startet keine Synchronisation. Operatorpaket, Vorbilder, verschluesselte
Quellwerte und private Belege unter
`/root/clubunio-releases/prod-pending-20261210` aufbewahrt.
Konfigurationsaustausch erhaelt Dateieigentuemer, Modi und benannte POSIX-ACLs;
anschliessend FPM neu laden. Rueckweg nur anhand eigener Audit-/Vorbilder und
unveraenderter Revisionen; keine ganze PROD-Datenbank zuruecksetzen.

Die bereits dokumentierten Bexio-Sonderzuordnungen und Planungs-Ausnahmen
sind durch dieses Paket nicht automatisch erledigt. Kein Vollabschluss aller
Migrationen behauptet. [Aktueller Teststart-Restbestand](CLUBUNIO-PROD-TESTSTART-20261210.md).
[Sanitisierter Nachweis](evidence/prod-igloo-parent-readiness-20261210.json).
