# Owner-ERPNext auf DEV und Stage: Pi-Anbindung — 04.12.2026

Auf ausdruecklichen Wunsch sind die bestehenden Owner-Kunden-/Supportfunktionen
jetzt auf DEV und Stage installiert. Beide verwenden ausschliesslich
`https://erp-dev.clubunio.com` auf dem Pi. PROD und dessen ERPNext-Anbindung
bleiben unveraendert. Das ist eine eigene Owner-Schnittstelle; bestehende
Mandanten-Buchhaltungszugriffe werden nicht wiederverwendet.

## Laufender Stand

| Instanz | ERPNext | Namespace | API-Benutzer | Dienst |
| --- | --- | --- | --- | --- |
| DEV | Pi, erp-dev.clubunio.com | clubunio-dev | owner-interface-dev@example.invalid | clubunio-dev-owner-erpnext.timer |
| Stage | Pi, erp-dev.clubunio.com | clubunio-stage | owner-interface-stage@example.invalid | clubunio-stage-owner-erpnext.timer |

Getrennte Schluessel liegen ausschliesslich in privater Serverkonfiguration.
Die API-Rolle erlaubt nur den benoetigten Kunden-/Supportzugriff, keine
Finanzschreibzugriffe und kein Veroeffentlichen von Antworten. Die Dienste laufen
als jeweiliger App-Benutzer im Minutentakt mit begrenzter Batchgroesse 10. Der
allgemeine Laravel-Scheduler wurde nicht aktiviert. ERPNext-Links erlauben auf
dem Pi nur DEV-/Stage-ClubUnio-Urspruenge.

In ClubUnio ist die Verwaltung unter **Platform → ERPNext** erreichbar.
Kundenverknuepfungen und Supporteskalationen bleiben ausdrueckliche Aktionen;
es gab keinen automatischen Export bestehender Kunden oder Tickets. Alle drei
neuen Verknuepfungstabellen sind zum Abnahmezeitpunkt leer. Arbeitsablauf und
Datenschutz: [Owner-Support](CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md).

## Migration und Erhaltungsnachweis

- Je 20 Runtime-Dateien aus Featurestand `7785cb04`, in die nativen Varianten
  integriert; alle 20 ausgerollten SHA-256-Werte anschliessend geprueft.
- Je zwei obsolete Zammad-Runtime-Dateien entfernt; historische Daten erhalten.
- Additive Migration `2026_12_04_080000_owner_erpnext_support` mit drei Tabellen:
  `platform_erpnext_customers`, `support_erpnext_links`, `support_erpnext_replies`.
- DEV: 345, Stage: 348 Erhaltungspruefungen fuer bestehende Tabellen, innerhalb
  derselben Repeatable-Read-DDL-Transaktion vor dem Commit.
- Beide PostgreSQL-Sicherungen verschluesselt, entschluesselt verifiziert und in
  isolierte Datenbanken zurueckgespielt. Unmittelbar vor Live-DDL zusaetzlich
  eine neue verschluesselte Sicherung erstellt; diese zweite Sicherung wurde
  nicht nochmals separat zurueckgespielt. Testdatenbanken/HBA-Regeln entfernt.
- Andere gecachte Konfigurationen bytegleich erhalten; native OIDC-Routen und
  bestehende App-Varianten erhalten. Stage bestaetigt unveraenderte gepruefte
  PROD-Runtime-/Konfigurationsdateien.

## Abnahme

Je Instanz 15 native Fach-/Render-/Berechtigungspruefungen mit echtem SQL-App-Konto
und gemocktem Provider; Transaktionen zurueckgerollt. Anschliessend je vier echte
HTTPS-API-Lesepruefungen als tatsaechlicher FPM-Benutzer (DEV UID 33, Stage 993):
Customer, Issue, Comment und veroeffentlichte ClubUnio Support Reply. Keine
Provider-Schreibzugriffe bei dieser Live-Abnahme. Beide Worker aktiv, `/up` 200.

Die ERPNext-Abnahme erfolgte vorher auf einer entschluesselten Pi-Sicherung in
isoliertem Docker-Netz mit separater RAM-MariaDB, Redis und Sites-Volume:
echte native REST-Erstellung Customer/Issue/Comment, verweigerte Finanzaktionen,
verweigertes API-Veroeffentlichen, unveraenderbare veroeffentlichte Antworten,
oeffentlicher Antwortfilter, idempotente Einrichtung und Erhalt bestehender
Geschaeftsdaten. Der erfolgreiche Test verwendete keine Live-Datenbank.

Beim ersten Kopierversuch war die isolierte QA-Datenbank auf dem Pi-Datentraeger
zu langsam; Import nach Timeout beendet und die eigene QA-Datenbank entfernt.
Danach RAM-Datenbank verwendet und den auf dem Pi installierten Modulnamen
`erpnextswiss` beruecksichtigt. Die Erhaltungspruefung wurde auf die originalen
Spalten der Sicherung begrenzt, damit neue leere Custom-Spalten keinen falschen
Datenunterschied melden. Die Wiederholung bestaetigt unveraenderte Originalwerte.

Die reale Pi-Einrichtung erhielt die vorhandenen Geschaeftsdaten. Ausgehende
E-Mail-Konten auf dem Pi: 0. Die zentrale Versandsperre bleibt bestehen; keine
echten Nachrichten oder Finanztransaktionen. Bestehende DEV-Buchhaltung zeigt
weiter auf den Pi, Stage-Buchhaltung bleibt deaktiviert.

Lokale gezielte Tests: 16 Tests / 276 Assertions; DE/EN-Kataloge 3086 Schluessel.
Vor Commit-Synchronisation ist zusaetzlich die vollstaendige isolierte lokale
Pre-Push-Suite verbindlich. Die technischen Belege enthalten keine Personendaten
oder Zugangsschluessel: [Releasebelege](evidence/owner-support-test-20261204/).

## Sicherung und Wiederanlauf

App-Sicherungen liegen root-privat auf dem jeweiligen App-Host unter
`/root/clubunio-releases/owner-support-test-{dev,stage}-20261204/apply-*`:
Quelldateien, native Konfiguration und Cache vor Installation. PostgreSQL-Dumps
liegen auf dem VPS unter den entsprechenden Releaseverzeichnissen
(`database-before.dump.enc`, `database-live-before.dump.enc`); Schluessel nur
unter `/root/clubunio-backups/master.key`. Pi-ERPNext-Sicherung mit authentifiziert
gepruefter Entschluesselung unter
`/root/clubunio-releases/owner-support-pi-20261204/backup/`.
Diese hostlokalen Sicherungen sind keine Offsite-Sicherung.

Bei Stoerungen zuerst nur den betroffenen Timer stoppen und den betreffenden
Owner-Connector deaktivieren. Gepruefte eigene Runtime-/Cache-/Konfigurationsdateien
aus der passenden Sicherung wiederherstellen, konkurrierende Aenderungen vorher
abgleichen. Neue Tabellen, gespeicherte Links und ERPNext-Dokumente erhalten;
keinen pauschalen Live-Datenbankrestore ausfuehren. Namespaces nach erster
Verknuepfung nicht mehr aendern. Die Installer unter `deploy/owner-support-test/`
sind auf diesen einmaligen, vorimagegeprueften Stand begrenzt und kein allgemeines
Releaseverfahren. PROD wird von ihnen nicht als Ziel akzeptiert.
