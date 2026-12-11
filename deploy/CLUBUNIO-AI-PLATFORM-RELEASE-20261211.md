# KI-Plattform auf DEV, Stage und PROD (11.12.2026)

Das KI-Paket wurde nach vollstaendigen Tests und drei erfolgreichen GitHub-Checks
sequenziell auf DEV, Stage und PROD angewandt und anschliessend unabhaengig
nachgelesen. Der bestehende SV-Sissach-Trainingsindex ist auf PROD eingebunden.

## Exakter Stand und Abnahme

Quellcommit: `2d5b54cd88dca3afaaf722d604f8accf43f6b901`.
Die 62 ausgewaehlten Laufzeitdateien wurden gegen den Commit geprueft und als
KI-Delta zur Basis `51f2e0ee3891594e71bd79db78f73452b0ae4ded` mit dem jeweiligen
nativen Stand zusammengefuehrt. Vorhandene U18-/Elternzugriffe, Bexio-Rechnungen
und andere nicht betroffene Dateien blieben erhalten. Keine ENV-/Key-/Upload-
oder komplette Repository-Promotion.

Vor dem erfolgreichen Push bestanden zwei isolierte vollstaendige Laeufe:
3001 Tests, 157892 Assertions, 1296 unveraenderte native Opt-in-Skips; die
Offline-Suite aktiviert keine Liveprovider. 3093 DE/EN-Schluessel geprueft.
Die GitHub-Laeufe [Offline-Regression](https://github.com/davide-peixoto/clubunio/actions/runs/48739717934),
[Owner-UI](https://github.com/davide-peixoto/clubunio/actions/runs/48739717991)
und [KI-Plattform](https://github.com/davide-peixoto/clubunio/actions/runs/48739717971)
sind fuer diesen Commit erfolgreich.

| Ziel | Native Kopiechecks | Bestandstabellen | Gesamt nach acht neuen Tabellen |
| --- | ---: | ---: | ---: |
| DEV | 52 | 358 | 366 |
| Stage | 53 | 361 | 369 |
| PROD | 57 | 362 | 370 |

Frische, verschluesselte und nachgelesene Sicherungen wurden fuer die Kopien
verwendet. DDL erhielt bestehende Fachzeilen; nur die drei Migrationseintraege
kamen hinzu. Servicepruefungen liefen als nativer App-Benutzer mit vollstaendigem
Rollback und anschliessendem Vergleich aller Tabellen. Profile und Credentials
blieben nach diesen Kopietests exakt erhalten. DE/EN-Ansichten, Rechte,
Revisionskonflikte, Notstopps, Rollen und Kostenabrechnung wurden geprueft.

Die eigentliche PROD-Anwendung lief ausschliesslich ueber das Release-Gate:

- Release `5ae12285f72a4b7fb32780e23da2758c`, Status `activated`.
- Schema `22dcaac19e599a43d7a24f2be62662a8c2a411cfaf99766ee86cf8f77e3dcc8d`.
- Inspektion, strikte Versiegelung, separater Copy-Check und erneuter Copy-Check
  innerhalb der echten Anwendung bestanden; 293 native Erhaltungschecks.
- Delta auf Kopie: 0 Einfuegungen, 0 Aenderungen, 0 Reviews/Konflikte.
- Wiederholung: 0 Writes. Kein Live-Delta-Import. Cleanup leer, keine AI-Testdatenbank uebrig.

Die vorausgehende Vorbereitung `119051b3ec60481298e321a7cdb45ca0` wurde wegen der
zusaetzlich geprueften Nginx-Leseberechtigung durch diesen neuen Plan ersetzt.
Quelle war ein ausschliesslich lesender Export vom 11.12.2026 06:54:12 UTC;
die dreistuendige Frist blieb unveraendert und war bei Anwendung eingehalten.
Normaler PHPMaker-Timer und Crontab bleiben beendet; Importledger61 unveraendert.

## Migration und vorhandene Einstellungen

Drei additive Migrationen liefern Vereins-/Plattformrichtlinien, versionierte
Tarife, Abstimmungen, Rechnungsvorschauen, ERPNext-Entwurfsuebergaben sowie
zentrale OpenAI-Kostenverbindung und Monatsbelege. Zwei nullable Spalten an
`tenant_ai_usage` ergaenzen Funktionskennung und Akteur. Bestehende Profile,
Projekte, Keys, Budgets und Freigabeeinstellungen werden erhalten; fehlende
Policyzeilen verwenden den dokumentierten bisherigen Betrieb und erteilen
keine zusaetzlichen Fachrechte.

Stage hat zwei unterschiedliche Bestandskontexte: Tenant1 `sv-sissach` besitzt
das bestehende konfigurierte Profil; der aufgefrischte Tenant3
`sv-sissach-refresh` hat kein Projekt/Key. Keine Daten gingen verloren und kein
Schluessel wurde zwischen Vereinen oder Umgebungen kopiert. Die native
Tenant3-Kostenprobe nutzte ausschliesslich eine synthetische Fixture mit
vollstaendigem Rollback. Echte Aktivierung dieses Vereins bleibt separat.

## Bestehender PROD-Vektorspeicher tatsaechlich uebernommen

Die freigegebene Legacyquelle und die vorhandene PROD-Verbindung verwenden
denselben Schluessel. Die reale Anwendung hat den vorhandenen Index lesend
validiert und genau eine lokale Bindung erstellt: Trainingsspeicher3, `ready`,
293 von 293 Dateien vollstaendig indexiert, 1.998.934 Bytes. Ein separater
Nachweis als `clubunio-prod` und ein erneuter Provider-GET200 bestaetigen die
Bindung, den exakten Index und das Fehlen einer fremden Vereinsbindung.

Keine Dateien wurden neu hochgeladen, indexiert, geloescht oder remote
umgeschrieben. Die lokale Bindung erhoehte absichtlich die Verbindungsrevision
und erzeugte den Auditbeleg; Key, Projekt, Budget und bestehende Einstellungen
blieben erhalten. Die vorhandenen Providerdateien sind keine neu hochgeladenen
ClubUnio-Originale. Wiederholung und Trainingsauswahl sind im Rollback-Test
nachgewiesen. [Vertrag und Rueckweg](CLUBUNIO-LEGACY-VECTOR-ADOPTION-20261210.md).

## Kostenautomatik und verbleibende Einrichtung

Stage und PROD besitzen jetzt ausschliesslich den dedizierten Kostendienst:
`clubunio-openai-costs-stage/prod.service` mit zugehoerigem Timer,
03:40 Europe/Zurich, `Persistent=true`. Beide Timer enabled/active; der erste
echte Befehl endete jeweils mit Exit0, `unconfigured`, 0 abgerufen/0 fehlgeschlagen.
DEV verwendet seinen bestehenden aktiven Scheduler ohne doppelten Timer.
Kein allgemeiner Scheduler und kein normaler Importjob wurde aktiviert.

Fuer echte Organisationskosten fehlt der administrative OpenAI-Zugang.
Der vorhandene Inferenzschluessel ersetzt ihn nicht; auch die geprueften
Altquellen enthalten keinen solchen Adminschluessel. Die Plattform bietet
eine zentrale verschluesselte Eingabe; Schluessel dort eingeben, nicht im Chat.
Bis zur Einrichtung erfolgen keine echten Kosten-API-Aufrufe.

200% Aufschlag bedeutet Kosten mal drei; der Tarif ist je Verein versionierbar.
CHF-Vorschauen benoetigen einen expliziten USD/CHF-Kurs mit Quelle. Es wurde
kein Wechselkurs erfunden. ERPNext-Entwurfversand bleibt deaktiviert, bis
Company, Artikel und explizite Freigabe konfiguriert sind. Keine finale
Rechnung, kein Versand und keine Zahlung wurden ausgeloest. Die native
Kostenprobe verwendet synthetische Admin-Credentials/HTTP-Antworten und belegt
exakte Dezimaladdition, erneuten Import und Tarifberechnung.

## Nachkontrolle, Nginx und Rueckweg

Alle62 Dateihashes, reale App-Lesbarkeit und unveraenderte geschuetzte
Konfiguration wurden auf allen Instanzen nachgelesen. `/up` und das neue CSS
antworten200 mit exaktem Dateihash; geschuetzte Plattformseiten302 zum Login.
Die Kundendomain liefert fuer Plattformadministration weiterhin404.

Stage zeigte beim ersten HTTP-Check CSS404: das neue Stylesheet war fuer die
App, aber nicht fuer Nginx lesbar. Nur am eigenen neuen Stylesheet wurde der
native Leser `runcloud-www:r--` ergaenzt. Original-ACL privat gesichert; alle
anderen ACL-Eintraege, Masken, Dateimodi und Inhalte blieben erhalten.
Der gleiche deterministische Helper wurde vor PROD-Anwendung als eigenes
Artifact und exakter Befehl im neuen Gateplan versiegelt und erneut geprueft.
[Nachvollziehbarer Helper](ai-platform/public-css-acl.py) erfordert bei PROD
einen gueltigen Gate-Ticket fuer den vollstaendigen Befehl und stellt die
vorherige ACL bei Fehler wieder her. Keine pauschalen Berechtigungsaenderungen.

Rueckweg: nur betroffene Anwendungsdateien/Routecache und neu angelegte eigene
Timer zuruecksetzen. Additive Tabellen/Audithistorie erhalten und keine ganze
Live-Datenbank ueber parallele Facharbeit zurueckspielen. Bei einer gesondert
geprueften Datenkorrektur nur die lokale Vektorbindung behandeln; der alte
Providerindex bleibt unangetastet. [Owner-Verfahren](ai-platform/README.md).

## Abnahmegrenzen

Figma-Desktop/Mobilreferenz, acht synthetische Headless-Sichtpruefungen und native
DE/EN-Renderings bestanden. Die angemeldeten Plattformansichten auf DEV, Stage
und PROD wurden danach erfolgreich in Chrome geprueft. Die Vereins-Rollenmatrix
wartet noch auf den bestehenden Vereinsadmin-Zugang; das Plattformkonto hat
keine Vereinsrechte. [Browserabnahme und genaue Grenzen](CLUBUNIO-AI-BROWSER-ACCEPTANCE-20261211.md). Kein echter
bezahlter Generierungsaufruf und kein echter Kosten-API-Import wird durch
HTTP-Fakes oder eine gesunde Route behauptet.

Sanitierte maschinenlesbare Belege stehen unter
[`evidence/ai-platform-20261210`](evidence/ai-platform-20261210).
Secrets, Remote-IDs, Dokumentinhalte und private Sicherungs-/Ticketdaten sind
darin nicht enthalten. [Funktions-/Entwicklungsplan](CLUBUNIO-AI-PLATFORM-20261210.md).

Nach diesem Release wurde der bestaetigt intern verfuegbare Android32-Build
im DEV-/Stage-Updatekatalog nachgetragen. Nur dort wurden ENV/Cache gezielt im
Katalogfeld geaendert, nach separater Planpruefung und mit Erhaltung aller
anderen Konfigurationswerte. PROD bleibt unveraendert.
[Gesonderter Folgebeleg und Reihenfolge der Hashnachweise](CLUBUNIO-ANDROID32-INTERNAL-CATALOG-20261211.md).
