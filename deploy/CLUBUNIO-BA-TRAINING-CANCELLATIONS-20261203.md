# Ba: migrierte Absagen und datierte Platzfreigaben

03.12.2026, Betreiberauftrag nach lesender Diagnose: bestaetigte Ba-Absagen
auf PROD korrigieren, zuerst auf einer frischen PROD-Kopie pruefen.

## Ursache und gepruefter Umfang

Der Mannschaftskalender enthaelt die Absagen korrekt als `ABGESAGT`.
Die Platzplanung erzeugt ihre Belegungen dagegen aus dem Wochenplan und
`pitch_training_exceptions`. Die Ausnahmen fuer diese alten Absagen fehlten.
Vier vorhandene automatische Quelllinks sind geschuetzte Altlinks mit
`managed=false`, fuer den vergangenen01.12. besteht kein Quelllink. Diese Links
sind kein vertrauenswuerdiger automatischer Erstellungsnachweis. Die bestehende
Schutzregel darf deshalb keine Wochenplanbelegung still vereinnahmen/freigeben.

Die Kunstrasen-Alttermine enden22:15 Uhr, die tatsaechliche Platzbelegung
bereits21:45 Uhr. Dieser Unterschied ist ausdruecklich geprueft: freigegeben
wird die90-Minuten-Belegung, der120-Minuten-Alttermin bleibt unveraendert.

Nach ausdruecklichem Auftrag die fuenf diagnostizierten Vorkommen freigeben:

| Datum2026 | Mannschaftstermin | Wochenslot | Anlage | Belegung |
| --- | ---: | ---: | --- | --- |
| 01.12. |106 / Legacy54|1319|Kunstrasen|20:15-21:45|
| 08.12. |107 / Legacy55|1319|Kunstrasen|20:15-21:45|
| 15.12. |108 / Legacy56|1319|Kunstrasen|20:15-21:45|
| 24.12. |93 / Legacy42|1320|Halle|20:15-21:45|
| 31.12. |94 / Legacy43|1320|Halle|20:15-21:45|

SV Sissach, Mandant12, Ba-Saisonzuordnung816. Alle Uhrzeiten Europe/Zurich.
Die hier bestaetigten datierten Hallenabsagen sind Bestandteil des neuen
Fixauftrags; Hallenwochenzeiten und andere Hallentermine werden nicht geaendert.
Aeltere Termine ausserhalb dieser bestaetigten Dezemberliste nicht geraten.

## Umsetzung und Grenzen

Owner-Helfer verwendet fuer genau diese geprueften Eintraege den vorhandenen
`PitchPlanningService::cancel` mit frischem Akteur2, echten Verwaltungsrechten,
Mandantenlock und exakter Belegungsrevision. Fuenf datierte Ausnahmen werden
angelegt. Bestehende Teilflaechen bleiben Bestandteil der Ausnahme.

Eigener Migrationsbeleg verbindet die bereits abgesagte Mannschaftsreferenz
mit der ausdruecklich ueberprueften Platzfreigabe. Keine Aenderung an
`automatic_team_planning_sources`, kein `managed=true` und kein erfundener
`trusted_origin`-Beleg. Kein Rueckdatieren von Erstellungsbelegen. Vorhandene
Restore-/Herkunftsregeln der automatischen Mannschaftsplanung bleiben erhalten.
Die Korrektur ist eine ausdrueckliche administrative Platzabsage, keine neue
generelle Heuristik fuer historische/manuelle Mannschaftstermine.

Alle fuenf Aenderungen in einer gemeinsamen Transaktion. Ein Pin bindet die
vollstaendigen geprueften Termine, Wochenplanzeilen und Quelllinks. Geaenderter
Status, Legacy-ID, Mannschaft, Datum/Uhrzeit, Anlage, Dauer, Link oder eine
weitere aktive Quellbelegung stoppen vor Commit. Eigenstaendige neue
Platzabsagen brauchen eine erneute Pruefung. Wiederholung der eigenen
Korrektur erkennt den Migrationsbeleg und schreibt nichts erneut.

Zehn neue Auditzeilen: fuenf regulaere Platzabsagen und fuenf Migrationsbelege.
Historische Absagen werden nicht erneut als Nachricht veroeffentlicht:
PitchPlanningNotificationService nur in diesem privaten CLI-Prozess stumm;
normaler Web-/App-Versand unveraendert. Keine Mail/Push/Queue-/Providerjobs.
Nach Live-Commit wird das bestehende PlanningChangeSignal unter dem wirklichen
App-Benutzer erneuert. Kein Code-/ACL-/Konfigurations-/Routencache-Deployment.

## Kopieabnahme

Frischer nativer PROD-Dump/Restore; gepruefte Quell-/Runtimehashes vor/nach
der Probe identisch. Ausnahmen und Audit werden nur auf der Kopie geschrieben.
Danach fuenf Vorkommen im datierten Kalender verschwunden, alle uebrigen
Kalendereintraege unveraendert. Kunstrasen22./29.12. und Halle10./17.12.
ausdruecklich weiter vorhanden. Signage-Tagesprojektion08.12. ebenfalls ohne
die abgesagte Ba-Belegung.

346 andere native Tabellen vollstaendig hashidentisch, bestehende Ausnahmen
erhalten. Mannschaftstermine, Wochenzeiten und Quelllinks unveraendert.
Wiederholung0Writes/0 neue Auditzeilen. Zusaetzlicher automatischer Ba-Lauf
auf der Kopie erzeugt/aendert0 Termine und stellt keine Belegung wieder her;
dieser Scheduler-Probelauf wird separat zurueckgerollt. Fuenf alte
Benachrichtigungsereignisse unterdrueckt, keine Zustellung/Quellanfrage.

68 lokale Regressionstests/716 Assertions fuer Trainingsstatus/-vorkommen,
3079 DE/EN-Schluessel und PHP-Gruppen erfolgreich. Keine neuen UI-Texte.
Eigene temporaere Kopien nach den Proben entfernt; Dumps/Belege root-privat.

## Release und Rueckweg

Quellcommit `85edbce5a32030210456596d45c3d803d5236e95`.
Private Akte `/root/clubunio-releases/ba-training-cancellations-20261203`:
frische Dumps, review-pin.json, code-before.json, Kopiebeleg und Owner-Helfer.
Nur Datenkorrektur, keine DDL oder Aenderung der Importbaseline/des Mappers.
Unveraendertes freigegebenes Schema:
`cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc`.
PROD-Promotion ausschliesslich via verbindlichem inspect/apply-Releasegate,
abgeschlossen03.12.2026 um22:06:55 Uhr Europe/Zurich.268 native
Erhaltungspruefungen erfolgreich, Kopiedelta3 Inserts/98 Updates/0 Konflikte,
Wiederholung0Writes. Kein Delta-Livemerge; Importvertrag/Mapper unveraendert.
Live exakt fuenf neue Absageausnahmen und zehn Auditzeilen. Anschliessende
READ-ONLY-Pruefung bestaetigt alle fuenf Freigaben und unveraenderte
Mannschaftstermine/Wochenzeiten/Quelllinks. PlanningChangeSignal unter
`clubunio-prod` erneuert, unveraenderte Code-/Konfigurationshashes und HTTPS200.
DEV und Stage nicht geaendert.

Releasebeleg:
`/root/clubunio-svs-production/release-checks/ad74ef0ca7914bd7bf57449062b6faa6/apply-3bfc756d6391479c97111e846bc07db3/proof.json`.
Vorab-Sicherungs-SHA256:
`7a0275bafb0c735096b6bb40523caa1ee9d97d41b6d4d65c4fc26ded2ef49d26`.
Private Fachbelege `applied.json` und `live-verified.json` in obiger Akte;
eigene Kopie-Datenbanken entfernt, Sicherungen und Pruefbelege behalten.

Doku-Provenienz: Abschlusscommit `ca2cd863` enthaelt neben diesem Bericht und
den drei Ba-Statusabschnitten auch parallel bereits vorgemerkte Abnahmedoku
zu Admission/Privacy/PostgreSQL samt `final-acceptance-release-20261203.json`.
Diese fremden Inhalte wurden unveraendert mit erfasst; sie sind kein Bestandteil
der hier beschriebenen Ba-Pruefung. Der versiegelte technische Ba-Release
bleibt ausschliesslich an Quellcommit `85edbce5` und obigen Gate-Beleg gebunden.

Rueckweg nur nach erneuter fachlicher Freigabe und aktuellem Revisions-/Hash-
Abgleich der fuenf Ausnahmen: eine spaeter anderweitig verwendete Flaeche darf
nicht durch pauschales Wiederherstellen belegt werden. Vorher Konflikt- und
Verfuegbarkeitspruefung mit dem regulaeren Plannervertrag. Historische
Mannschaftstermine/Quelllinks und Audit erhalten; kein vollstaendiges DB-Restore
oder Importer-/Baseline-Ruecksetzen erforderlich.
