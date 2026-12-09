# Freigegebener Stage-/PROD-Nachzug

02.12.2026: Benutzer hat nach dem eigenstaendigen DEV-Abschluss ausdruecklich
alle offenen ClubUnio-Builds/Migrationen fuer Stage und anschliessend PROD
freigegeben. Aeltere DEV-only-Abschnitte bleiben historische Nachweise, keine
neue Rueckfrage. Keine Storefreigabe, Bankzahlungen oder erfundenen Fachdaten.

Zielinventur: Stage297 Tabellen,17 fehlende Migrationen; PROD278 Tabellen,
21 fehlende Migrationen gegen DEV. Beide Ziele individuell verschluesselt
vollgesichert, entschluesselt/Archiv gelesen, real in isolierte Datenbank
wiederhergestellt und neue DDL dort angewandt. Anschliessend jede Ziel-DDL
auf der echten Instanz mit ROLLBACK geprobt. Eine erste PROD-Probe traf auf
laufende Mandantensperre und rollte komplett zurueck; Wiederholung erfolgreich.

Kanonische Quellen werden ueber die gemeinsame Git-Basis mit den nativen
Varianten zusammengefuehrt, Konflikte explizit geprueft. Bestehende instanz-
spezifische Konfigurationsquellen und Kampagnen-Mailtransport bleiben erhalten.
Neue Standardwerte werden mit bestehendem Cache vereinigt; Datenbank, Auth,
Sitzung, Integrationen, Push, SMTP und Credentials bleiben erhalten. Neue
Vereinsfunktionen erhalten nur die lokal ermittelten Mandanten-IDs. Keine
DEV-ID, kein DEV-Env und keine DEV-Datenbankkopie auf einem Liveziel.

Monitoring-Defaults jetzt an die eigene Umgebung gebunden, statt nach spaeterem
Cacheaufbau versehentlich DEV-Quelle/Datenbank zu verwenden. Ein eigener
18-Assertions-Test deckt DEV/Stage/PROD ab. Role-MFA-Code faellt bei fehlender
separater Providerabnahme weiter auf den bestehenden starken Loginvertrag
zurueck; das neue Rollenflag wird nicht aus DEV uebernommen. Remote-Bexio-
Anpassungen bleiben gesperrt. Provider-/SMTP-/DNS-Schreibtests und physische
Geraete-/Browserendabnahme bleiben getrennt.

Werkzeuge: promote-pending-db-20261202.py, promote-pending-code-20261202.py
und merge-promotion-config-20261202.php. Owner-DDL und Codephase sind getrennt,
mit Hashpins, Schema-/Rollen-/URL-Guards, privaten Sicherungen und Dateirollback.
Code-Ruecknahme belaesst additive Tabellen/Journal und vorhandene Fachdaten.
Keine globale DB-Ruecknahme und kein down(). Auslieferungsbelege folgen erst
nach erfolgreichem Lauf; dieser Abschnitt ist noch keine Gesamtfreigabe.


## Tatsächlich ausgeliefert und geprüft (02.12.2026)

Stage:17 Migrationen,297→337 Tabellen,380 gepruefte Quelldateien einschliesslich
gezielter Nachlaeufe. PROD:21 Migrationen,278→338 Tabellen,452 gepruefte
Quelldateien. Native Konfigurationsquellen, vorhandene Authentifizierungswege,
DB-Verbindung, Abhaengigkeiten und Providerwerte erhalten. Training-Restore,
Material, Vertreter/Rechnungsempfaenger, Gruppen, Veranstaltungen, Planung,
Clubhaus und Plattform-Verwaltung im Paket. Keine Datenbankauffrischung.

| Ziel / Mandant | Selbstzahler bestaetigt | Bestehenden Kontakt kopiert | Mitglieder zur Pruefung | Anmeldungen konvertiert | Anmeldungen zur Pruefung |
| --- | ---: | ---: | ---: | ---: | ---: |
| Stage1 | 919 | 485 | 1035 | 24 | 1 |
| Stage3 | 919 | 486 | 1034 | 0 | 25 |
| PROD12 | 921 | 499 | 1036 | 0 | 22 |

DEV:14 offene Anmeldungen konvertiert,0 Reviewfaelle. Stage2 leer, keine
Bestandsaenderung. Nachkontrolle aller abgearbeiteten Seiten zeigt keine neuen
anwendbaren Schritte und keine Konflikte. Originalangaben bleiben erhalten;
Kopien erhalten weder Login noch weitere Rechte. Reviewfaelle sind ausdruecklich
keine abgeschlossene fachliche Uebernahme. Alte Rechnungsauswahlen werden nur
bei eindeutiger Zuordnung zum nativen Mandanten akzeptiert; keine ID-Vermutung.
Angenommene/abgelehnte Anmeldungen bleiben historisch unveraendert.

PROD19 historische Materialbelege als Reviewmetadaten uebernommen, ohne
Anfangsmengen oder Empfangsbestaetigungen zu erfinden. Keine Nachrichten,
Provideraufrufe oder Bankzahlungen durch die Migration. Auf beiden Zielen
lokale Monitoringmessung erfolgreich (MONITOR_OK); Stage-Deploytimer wieder
aktiv, freigegebener Stage-Branch vor Wiederaufnahme unveraendert nachgewiesen.

Native Rollbackpruefungen je Ziel: Material101, Beitraege21,
Owner-Abschluss26, relationale Daten41, DE/EN-Ownerseiten16, Clubhaus29,
Anmeldungen17; Controlleraktionen Stage544/PROD543 ohne fehlende Methode.
Trainings-Controller42 und Regression25 je Stage/PROD erfolgreich; synthetische Konten und
prozesslokale Providerfixture ersetzen keine echte Login-/MFA-/Pushabnahme.
HTTP auf Stage/PROD: / und /login302 (bestehender Loginweg), API-Kontext ohne
Token401; kein Wartungsmodus, FPM aktiv. Finaler Quellhashvergleich und
unveraenderte DB-Konfiguration/Dependency-Lockdatei erfolgreich.

246 gezielte lokale Tests/3139 Assertions gruen; DE/EN3076 Schluessel und
Platzhalter geprueft. Der breite Diagnoselauf war nicht gruen
(3454 Tests,57 Fehler,94 Failures,1295 Skips): darunter alte SQLitefixtures,
Snapshotstaende und bereits fremd bearbeitete SSO-Tests. Kommunikations-/Gruppen-
fixtures gezielt aktualisiert; PostgreSQL-Altersvergleich unveraendert,
SQLite-Altersvergleich mit identischer Schalttagregel ergaenzt. Keine Behauptung
einer vollstaendig gruenen Gesamtsuite oder abgeschlossenen Browserabnahme.

## Nachlaeufe und Rueckweg

Stage-Nachlauf: neue Viewvariablen und Controlleraktionen nachgetragen,
bestehende Login-/Sitzungspruefungen erhalten; fehlende zentrale Berechtigungssymbole
additiv ergaenzt. Ein erster Configbuilderlauf veraenderte durch PHP-include-
Variablensichtbarkeit eine Zielvariable. Schutzpruefung brach ab und nahm Quellen,
Env und Cache zurueck. Die betroffene Stage-DB-Envdatei wurde aus verschluesselter
Recovery **bytegenau mit vorherigem SHA** wiederhergestellt. Configincludes sind
jetzt isoliert, Schreibziele geprueft, Vorschau auf beiden Instanzen bestanden;
DB-Env wird zusaetzlich verschluesselt gesichert und im Rueckweg mitgenommen.
Zweiter Stage-Lauf und anschliessender PROD-Lauf erfolgreich.

Sicherungen und private Einzelplaene liegen ausschliesslich rootgeschuetzt unter
/root/clubunio-releases/pending-{stage,prod}-20261202. Die verschluesselten
DB-Backups wurden tatsaechlich zurueckgelesen und isoliert wiederhergestellt.
Dateirueckweg: vorherige Quellen/Env/Cache aus der jeweiligen Code-Sicherung,
Route-/Viewcache erneuern und FPM sanft neu laden. Additives Schema und
Bestandsjournale bleiben bestehen; kein pauschales down() oder Live-DB-Restore.
Nach Datenmigration ausschliesslich objektbezogener, fachlich gepruefter Rueckweg.

Belege: deploy/evidence/pending-promotion-20261202 und
 deploy/evidence/dev-autonomous-closure-20261202; nur Aggregate, keine privaten
Anmeldeangaben oder HMAC-Einzelplaene. Offen bleiben fachliche Reviewfaelle,
Browser-/Rollenendabnahme, physische App-/Push-/Walletpruefung sowie iOS auf Mac.
Lokale APKs sind Kandidaten, keine Verteilung/Storefreigabe oder aktiver Updatekatalog.
