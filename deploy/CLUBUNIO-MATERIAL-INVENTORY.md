# Gemeinsame Materialverwaltung

Auftrag vom 01.12.2026. Ziel: Web und persoenliche ClubUnio-App gemeinsam,
zuerst DEV pruefen, danach Stage. PROD ist ausdruecklich kein Ziel.
Dieser Stand beschreibt den Fachvertrag; Auslieferungsnachweise werden nach
tatsaechlicher Abnahme ergaenzt. Keine Bankzahlungen, keine Store-Freigabe.

## Ein Bestand, mehrere Ansichten

Artikel sind im Lager, bei einer Mannschaft, bei einem Mitglied oder in
Reparatur. Ein Transfer vermindert den Quellbestand und erhoeht den Zielbestand
innerhalb derselben Transaktion. Eine Ausgabe an einen Spieler erzeugt keinen
zusaetzlichen freien Mannschaftsbestand. Mengenartikel und einzeln gefuehrte
Gegenstaende werden unterschieden. Negative Bestaende sind unzulaessig.

Die gemeinsame Materialverwaltung ersetzt die getrennte manuelle Pflege der
Mannschaftslisten und Uebergabequittungen. Bestehende URLs und historische
Nachweise bleiben erreichbar; neue parallele Buchungen werden nach explizitem
Mandanten-Cutover gesperrt. Das Ausblenden des App-Moduls ist keine Ruecknahme
dieses Cutovers und darf die alten Schreibwege niemals wieder freigeben.

## Dresssaetze und Aufdrucke

Heim-, Auswaerts-, Ersatz- und Torwartsaetze sind eigene Dresssaetze. Ihre
Bestandteile sind Artikel mit Groesse, Rueckennummer und Mengen-/Einzelfuehrung.
Der Dresssatz ist eine Zusammenfassung, kein zusaetzlich gezaehlter Bestand.

Aufdrucke pro Brust/Ruecken/Aermel/Shorts: Sponsor, Text, Farbe und Ausgabe.
Dresssaetze definieren Standardaufdrucke; ein nachbestellter Artikel kann einzelne
Felder ueberschreiben. Bewegung und Quittung enthalten einen festen Snapshot
des zum Uebergabezeitpunkt wirksamen Aufdrucks. Spaetere Katalogaenderungen
schreiben historische Quittungen nicht um. Vorhandene Freitexte werden nicht
automatisch uebersetzt. Lookup-Bezeichnungen sind DE/EN getrennt pflegbar.

## Uebergabe, Bestaetigung und Rueckgabe

Persoenliche Ausgabe oder Mannschaftsausgabe mit verantwortlichem Mitglied.
Die Quittung entsteht aus der gebuchten Ausgabe, nicht aus einer zweiten
Erfassung. PDF und Bestaetigung referenzieren denselben Nachweis. Bestaetigen
darf nur der berechtigte Empfaenger bzw. ein nach geltender Elternregel
berechtigter Vertreter. Ein Trainer bestaetigt nicht automatisch fuer Spieler.
Ein Trainer kann zugleich Elternteil sein; beide Berechtigungspfade bleiben
getrennt und werden nur fuer die konkret betroffenen Daten kombiniert.

Die bestehende elektronische Empfangsbestaetigung wird verwendet. Sie ist keine
gezeichnete oder qualifizierte elektronische Signatur. Historische unterschriebene
Dokumente behalten ihre urspruenglichen Angaben; es werden keine Signaturen oder
heutigen Empfangsbestaetigungen aus Altdaten erfunden.

Teilrueckgaben und Zustandswechsel werden als Bewegungen gebucht. Ausbuchung,
Verlust und Vernichtung benoetigen eine Begruendung und ein eigenes Recht.
Eine physische Ausbuchung ist keine automatische buchhalterische Abschreibung
und loest keine Rechnung, Bexio-Buchung oder Bankzahlung aus.

## Inventur und Saisonabschluss

Inventur erfasst Istmenge, erwartete Bestandsrevision und Begruendung. Differenzen
werden als nachvollziehbare Bewegungen gebucht, nicht als stiller Mengen-Edit.
Der Saisonabschluss prueft verbleibende saisonbezogene Bestaende und verlangt
eine ausdrueckliche Rueckgabe oder Uebertragung. Keine automatische Bestandskopie
beim Saisonwechsel. Nicht erledigte persoenliche Ausgaben verschwinden nicht
bloss wegen eines neuen Saisonfilters.

## Rechte und App

Eigenes Modulrecht `material_inventory`, getrennt nach Lesen, Pflege,
Transfer, Inventur, Aussonderung und Saisonabschluss. Administrator-/Geschaefts-
stellenrechte folgen dem bestehenden zentralen Rollenkonzept. Materialchef-
Profile werden ausdruecklich zugeordnet, nicht automatisch jedem Trainer.
Trainer sehen nur berechtigte aktuelle Mannschaften und deren Material. Spieler
und Eltern nur persoenlich zugeordnete bzw. berechtigt vertretene Bestaende.
Keine fremden Mannschaften, Mitglieder oder privaten Belege ueber Positions-IDs.

Mobile Modulkennung `Material`, Clientmerkmal `material-inventory-v1`.
Modul-/Pilotfreigaben und individuelle Profil-Auswahl gelten zusaetzlich;
ein Featureheader ist niemals eine Berechtigung. Neue Aufrufe verwenden die
bestehende persoenliche Sitzung, Mandantenbindung und erneute Sitzungspruefung
unter dem Schreiblock. Fehlerwiederholungen behalten dieselbe Kommando-UUID.
Ein App-Neubau und Geraeteabnahme sind von Backend-Tests zu unterscheiden.

## Migration und Rueckweg

1. Eigenstaendige additive Migration `2026_12_01_070010_material_inventory`.
   Quellen verwenden `clubora`, Installation bildet genau auf `clubunio` ab.
2. Vor jeder Zielinstanz verschluesselter Vollabzug auf dem VPS; Entschluesselung,
   echter Restore in isolierter Testdatenbank und DDL-Probe im Restore.
3. Dieselbe DDL auf dem eigentlichen Ziel zunaechst mit Rollback erproben; erst
   nach gleichem geprueftem SHA und Sicherungsbeleg verbindlich anwenden.
4. Nur ausdruecklich gepruefte Dateien ausliefern. Native Provider-/Route-/Auth-
   Varianten und Env/Configcache erhalten; keine pauschale Branch-Promotion.
5. Native QA ausschliesslich mit synthetischen Daten und vollstaendigem Rollback.
   Kein echter Empfang, keine Nachricht und keine externen Provideraufrufe.
6. Erst DEV-Abnahme, dann denselben geprueften Fachstand auf Stage nachziehen.
   Keine gemeinsame PHP-Dienstumstellung auf Stage, die PROD beeinflusst.

Historische Quittungen und Mannschaftsausgaben werden mit Herkunftsreferenzen
abgeglichen. Ueberschneidungen oder unbewiesene Lagerbestaende sind Prueffaelle,
keine automatisch addierten Eroeffnungsbestaende. Quittungssnapshots und alte
Signaturen bleiben unveraendert. Nachweisbare Eroeffnungen muessen wiederholbar
und eindeutig auf ihren Prueffall bezogen sein; ungepruefte Werte nicht raten.

Code-Rueckweg ist vor echten neuen Geschaeftsvorgaengen aus den gezielten
Dateisicherungen moeglich. Nach produktiver Nutzung innerhalb einer Testinstanz
zuerst neue Schreibwege sperren und fachlichen Rueckweg abstimmen: kein
Ruecksetzen der Bestandsdatenbank und kein Wiedereroeffnen paralleler Altwege.
Additive Tabellen und Nachweise bleiben bei einem Code-Rollback erhalten.

## Auslieferungsnachweise

Am 01.12.2026 zuerst DEV, danach Stage installiert. Je 37 gezielt mit dem
nativen Release abgeglichene Hauptdateien; danach enger Zwei-Dateien-Nachlauf
fuer Sport-Menue und Material-ABI sowie ein Fuenf-Dateien-Nachlauf fuer gemischte
Dress-Zustaende, Uebersetzungen, QA und mobile Dialogueberlagerung. Der getrennte CLI-Historienhelfer ist eine
weitere Datei. Keine Env-/Configcache-/Composer-Lock-Aenderung; keine gemeinsame
FPM-Neuladung auf Stage und keine PROD-Aenderung.

| Nachweis | DEV | Stage |
| --- | --- | --- |
| Ziel | `clubunio_dev`, Pi PHP 8.3 | `clubunio_stage`, RunCloud PHP 8.3 |
| DB-Sicherung/Restore/DDL-Rollback | bestanden | bestanden |
| Native Fach-, Rechte-, Replay-, PDF- und DE/EN-Renderchecks | 101/101 | 101/101 |
| Testdaten | vollstaendig zurueckgerollt | vollstaendig zurueckgerollt |
| Externe Aufrufe | 0 | 0 |
| `/up` nach Wartung | HTTP 200 | HTTP 200 |

Verschluesselte DB-Sicherungen und Restorebelege auf dem VPS unter
`/root/clubunio-releases/material-inventory-{dev|stage}-20261201`.
DDL-SHA256 DEV `5272f6bff3fde351f7ff7fe85406cf66167b03a0487ef86fb25537ccd42274bb`,
Stage `042abe8237af2eb5553543ca3c1c9f334558777c83a4efaf7329b97f6bde5e07`.
Quellensicherungen und `installed.json` jeweils auf dem Zielhost:

- DEV Hauptstand `/root/material-inventory-dev-20261201-1796162283393197446`,
  Menue-/ABI-Nachlauf `/root/material-inventory-dev-20261201-1796163086412591905`.
- Stage Hauptstand `/root/material-inventory-stage-20261201-1796162614037363807`,
  Menue-/ABI-Nachlauf `/root/material-inventory-stage-20261201-1796163157611621827`.
- Abschliessender Dress-/UI-Nachlauf: DEV
  `/root/material-inventory-dev-20261201-1796163969035720871`, Stage
  `/root/material-inventory-stage-20261201-1796164198294323063`. Je 101 Checks;
  mehrere Zustaende desselben Artikels teilen einen Beleg, doppelte identische
  Ausgangsbuckets ergeben 422 vor jeglicher Teilbuchung. Keine weitere DDL.

Vorlaeufige Installationsversuche wurden bei QA-Fehlern automatisch dateibezogen
zurueckgenommen. Die QA benoetigt kein installiertes PHPUnit: PostgreSQL-JSONB
wird schluesselreihenfolgeunabhaengig, aber typstreng verglichen. Ein erwarteter
404 aus Query Builder und fehlende ID der Moduloptionen sind beruecksichtigt.
Private Fehlerdetails liegen nur unter `storage/app/private`, Modus 0600.

Explizites `tools/material-inventory-stage-history.php dev|stage` ausgefuehrt:
DEV-Mandant 4 ein historischer Prueffall, keine Menge gebucht. Vier DEV-Test-
mandanten ohne berechtigten aktiven Admin/Office ausgelassen, keine Rollen
veraendert; restliche DEV-Mandanten ohne weitere Nachweise. Stage-Mandanten
1/2/3 haben in den aktuellen Material-Quelltabellen keine historischen Zeilen;
Lauf fehlerfrei mit null Inserts. Das ist kein frischer PROD-Import und kein
Nachweis, dass historische Quelldokumente ausserhalb dieser Tabellen migriert
sind. Fachliche Inventur/Abgleichentscheidung bleibt Aufgabe des Materialchefs.
Der Helfer erlaubt nur vier Metadaten-Spalten der Prueftabelle und sperrt
andere Schreibvorgaenge sowie Nachrichtenabsichten.

Lokaler Integrationslauf: 86 Tests/764 Assertions; Flutter-Agent 76 Tests,
separat erneut 39 Materialtests in fuenf Sprachen bei 320/1000 Pixeln erfolgreich.
Backend-DE/EN-Kataloge und 99 App-Texte in DE/EN/FR/IT/PT geprueft.
Android Debug `com.my.clubunio.core`, Version `0.1.0+21`, aus fertigem APK
verifiziert. SHA256 `bfa91e1db1af06ff48f1f796daee0678f44ad5782999b7f7b5347329b9a683be`.
Nur lokaler Testkandidat; kein aktiver Updatekatalog und keine Storeverteilung.

Angemeldete Sichtpruefung auf DEV und Stage: Materialseite auf Desktop und in
390 Pixel breiter Chrome-Geraetevorschau, gestapelte Aktionen und horizontale
Reiter. Sport-Menueeintrag in beiden Instanzen sichtbar. DEV-Dressliste und
Erfassungs-Slideover mit Standardaufdrucken ohne Speichern geprueft; Stage-
Bestandserfassung mobil ohne Buchung geoeffnet und abgebrochen. Der schwebende
Hilfe-Launcher wird nur bei offenem Materialdialog per scoped `:has()` ausgeblendet,
damit er keine Eingaben verdeckt. Keine echte Ausgabe/Empfangsbestaetigung.
Vollstaendige Browser-Rollen-/Schreibabnahme und echte App-Geraete-/iOS-Abnahme
bleiben getrennt; native Rollenchecks sind keine physische Endabnahme.
Die mobile Hilfe-Korrektur wurde anschliessend auf DEV und Stage im geoeffneten
Formular bestaetigt, beide Dialoge abgebrochen und Chrome auf Desktop zurueckgestellt.
Zwei bestehende Flutter-Navigationstests mit altem Text
`Status Anlagen` statt `Sportanlage` gehoeren nicht zum Materialpaket.

App-Quellstand synchronisiert: `clubunio_mobile/main`, Commit `8ec4103`.
Backend-Auslieferung erfolgt gezielt dateibezogen; kein Merge fremder DEV-
Funktionen nach Stage und keine Promotion auf den PROD-Branch.
