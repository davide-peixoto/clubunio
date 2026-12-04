# Aufnahmeprozess: Bestandsmigration ohne Benachrichtigungen

Betreiberauftrag04.12.2026: DEV/Stage/PROD aktualisieren, alle bestehenden
SV-Sissach-Anmeldungen in den gefuehrten Prozess uebernehmen. Bereits akzeptierte
Antraege explizit historisch abschliessen, ohne neue Lizenz-/Einwilligungsbelege
zu erfinden oder Beitragsentscheidungen/Rechnungen zu erzeugen.

Vorabinventur: DEV69 reale Antraege/55 akzeptiert; Stage162/112 (beide bestehenden
SVS-Mandanten); PROD96/73. Isolierte alte QA-Mandanten bleiben unveraendert.
Anmeldungen, Mitglieder, Kontakte, Rechte, Dokumente und Providerdaten erhalten.

Additive Migrationen000600 (Einladungsabsichten) und000610 (Abschlussnachweis).
Explizite Owner-Datenmigration mit Statusmapping, Quellfingerprint, Vereinssperre,
vollstaendiger Kopieprobe, Wiederholung und verschluesseltem DB-Backup.
Keine Intake-/Acceptance-/Message-/Provider-Services zur Bestandsmigration aufrufen.

Versand getrennt vom Prozess sperren: send_enabled=false, messages_enabled=false,
test_only=true. Einziger erlaubter kontrollierter Testempfaenger ist
admin@svsissach.ch. Die Zeichenfolge infoclubunio.com ist keine gueltige Adresse
und wurde nicht als E-Mail interpretiert. Keine Bestandskonten einladen/resetten;
keine historischen Einladungen in die Warteschlange stellen.

Native Variante jeder Instanz per geprueftem Dreiwege-Abgleich erhalten.
Parallel laufende ERPNext-/Support-/Marketing-Aenderungen nicht mitausliefern.
PROD ausschliesslich ueber den verpflichtenden Importvertrags-Release-Gate,
mit frischem autorisiertem Lesesnapshot und exaktem Schema-/Runtime-Pin.

## Abgeschlossen auf DEV, Stage und PROD

| Instanz | Reale Anmeldungen | Historisch abgeschlossen | Weiter offen | Native Checks |
| --- | ---: | ---: | ---: | ---: |
| DEV (Verein4) |69 |55 |14 |24 |
| Stage (Vereine1 und3) |162 |112 |50 |37 |
| PROD (Verein12) |96 |73 |23 |24 |

Je27 genau abgeglichene Runtime-Dateien ausgeliefert. Gesamter Migrationsstand
bei Nachkontrolle (einschliesslich paralleler Pakete): DEV189, Stage190, PROD190.
Dieses Paket liefert exakt die beiden oben genannten Migrationen.
Alle realen Bestandsantraege haben einen Prozess; akzeptierte
Faelle stage=accepted, completed_at gesetzt, completion_source=historical_accepted.
Lizenz-/Einwilligungsnachweise bleiben unverfaelscht. Diese historischen Faelle
haben keine weiteren Aktionen und erzeugen keine neuen Beitragsanforderungen.
Die Original-Anmeldungen wurden nicht ueberschrieben, auch accepted_at nicht
nachtraeglich erfunden. Keine Mitglieder, Konten, Rechte oder Dokumente veraendert.

Prozess enabled=true; Versand send_enabled=false und messages_enabled=false,
test_only=true. Flags in privater ENV und bestehendem Konfigurationscache
gezielt gepflegt; alle anderen Cache-/Providerwerte nachweislich erhalten.
Warteschlange fuer Bestandsantraege bleibt leer. Keine Einladungen, SMTPs,
Pushs oder neuen Konten durch die Migration. Kontrollierte Adresse hinterlegt,
aber auch dorthin keine neue Kontoeinladung bzw. Passwortzuruecksetzung ausgeloest.

## Sicherung, Abnahme und PROD-Gate

Restoregepruefte verschluesselte DB-Sicherungen im privaten Releaseordner.
DEV340, Stage343 und PROD344 andere Tabellen auf Kopien erhalten;
Wiederholungen0 Datenwrites. Die PROD-DDL prueft diese Erhaltung zusaetzlich in
ihrer eigenen REPEATABLE-READ-Transaktion, damit unabhaengige Parallelaktivitaet
nicht als Migrationsseiteneffekt interpretiert wird.

PROD-Gate907d183a0f54430184cbcdaf5139efa0 erfolgreich: inspect, check, erneute
apply-Kopie und Liveaktivierung. Schemahash:
1d8d32e341df788ef8550e2b564d56d7d1169bc0feba06aec950119592ebd5ad.
269 native Erhaltungschecks, Kopiedelta0/0/0 Konflikte, Wiederholung0Writes.
Kein Live-Deltaimport und keine neue Quellkopie gezogen; der frische, bereits
autorisierte Lesesnapshot vom04.12.2026 um12:39Europe/Zurich wurde wiederverwendet.
Aktivierungsbeleg: `/root/clubunio-svs-production/release-checks/907d183a0f54430184cbcdaf5139efa0/apply-591091670df145b09b3edfbfea633e16/proof.json`.

122 lokale Fach-/Onboarding-/Mailformat-Tests mit556 Assertions,16 Gate-Schutztests
und DE/EN-Pruefung erfolgreich. Native READ-ONLY-Abnahmen als tatsaechlicher
App-Benutzer mit DE/EN-Render historisch abgeschlossener Antraege und expliziter
Versand-/Kontenerzeugungssperre. HTTPS /up200, /login und /application-status
ohne Anmeldung302 auf allen Instanzen. Alle eigenen SSH-Aufrufe beendet.
Auch die finale PROD-Kopie-Datenbankbereinigung ist bestaetigt: cleanup.pending
leer. Nachkontrolle der Datenbankversionen und Testanzahlen im Livebeleg ergaenzt.

Vorabfehler blieben begrenzt: Ein Windows-Zeilenenden-Pin, eine falsche
Rollenersetzung nur auf der PROD-Kopie und eine PHPUnit-Abhaengigkeit im nativen
QA-Helfer wurden korrigiert. Die DEV-Abnahme fand zusaetzlich fehlendes
Gruppenleserecht neuer Dateien unter restriktiver umask; nur die gepinnten
neuen Dateien korrigiert. DEV blieb bis zum erfolgreichen App-Benutzer-Check
im Wartungsmodus. Danach alle drei Instanzen gesund; keine Guards umgangen.

## E-Mail-Kataloge und noch offene Versandabnahme

Die beiden geprueften DE/EN-Keycloak-Aktionskataloge separat mit Vorherbildern
installiert. Admin-Theme, Auth-Policy und Dienste unveraendert, kein Auth-Neustart.
Cachewirksamkeit und echte kontrollierte Zustellung bei spaeterer Versandfreigabe
pruefen. Keine Behauptung eines echten Einladungs-/Geraetetests; dieser ist bei
weiterhin bewusst gesperrtem Versand offen.

## Rueckweg

Nachkontrolle des Helfers: `apply-db` ist im Quellcode ausschliesslich fuer DEV
zugelassen. PROD muss immer `apply` mit Release-Gate-Ticket verwenden. Diese
zusaetzliche Quellcodeabsicherung veraendert weder das versiegelte historische
Releaseartefakt noch die bereits korrekt ueber das Gate ausgefuehrte Migration.

Sicherungen/Dateivorherbilder und Code-/Konfigurationsbelege unter
`/root/clubunio-releases/registration-onboarding-20261204/` (VPS) und
`/root/clubunio-onboarding-20261204/` (Pi). Gezielte Dateiruecknahme nur gegen
gepruefte aktuelle Hashes und mit erhaltenen ACLs. Daten nicht pauschal aus dem
Dump zurueckspielen: nachtraegliche Fachbearbeitung muss erhalten bleiben.
Additive Tabellen/Abschlussevidenz beibehalten. Bei Ruecknahme auf PROD erneut
Gate pruefen/pinnen; keinen eingefrorenen Importvertrag oder Permits umgehen.

[Sanitisierte Livebelege](evidence/registration-process-promotion-20261204.json).
