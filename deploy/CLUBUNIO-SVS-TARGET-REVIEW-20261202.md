# SV Sissach: Zielvertrag 183, 02.12.2026

Betreiberauftrag: erneute Schema-Importblockade beheben und Delta laden.
Richtung weiterhin ausschliesslich PHPMaker PROD nach ClubUnio PROD, sv-sissach.

## Schemaabgleich und lokale Fachentscheidungen

Die Sicherung des letzten erfolgreichen Nachtlaufs reproduziert exakt den
162er-Vertrag. Aktuelle restaurierte PROD-Kopie: 183 Migrationen. Bestehende
Spaltendefinitionen bleiben unveraendert; 21 neue Migrationen und 60 neue native
Tabellen fuer Vertretungen/Rechnungsempfaenger, Vereinschats, Beitragsbasis,
Teilnahmebedingungen, Mannschaftsmaterial/Inventar, automatische Teamplanung,
Clubhaus, Keycloak-Migrationsbelege und Plattformverwaltung.

Zwoelf neue Spalten in bestehenden Tabellen bleiben ausserhalb des Mappings:
Vertretungsbezug am Kontolink, Gruppenmoderation, vier Veranstaltungsfelder,
zwei Clubhausrechte, strukturiertes Menu sowie drei kanonische Rechnungsfelder.
Bereits auf PROD korrigierte Rechnungsempfaenger, deren Revisionen und der
Bestandsmigrationsledger duerfen durch das Delta nicht zurueckgesetzt werden.
Neue importierte Mitglieder behalten die DDL-Vorgabe legacy; dieser Import
fuehrt keine automatische kanonische Rechnungs- oder Elternmigration aus.

35 Audit-Fremdschluessel verweisen nach dem Owner-Support-Release auf
tenant_audit_actors statt tenant_accounts, bei identischen Spalten und Regeln.
Chat-Kind erweitert um system/group, Push-Kind um clubhouse_request. Alle
anderen bisherigen Constraints erhalten. Zwei neue Trigger registrieren
Audit-Provenienz fuer Mitgliedschaft und Owner-Support; sie erteilen keine
Vereinsrechte, aktivieren keine Konten und erzeugen keine Versandjobs.
Neue importierte Vereinszuordnungen koennen allein einen Audit-Provenienzsatz
ausloesen; Quellen und normale Berechtigungspruefungen bleiben unveraendert.

Quellvertrag, Feldmapping, Projektion und dauerhafte Baselineversion unveraendert.
Keine PROD-DDL oder Datenauffrischung durch diese Korrektur.

## Runtimepruefung

Vier exakt gegen die bisher akzeptierten Dateien verglichene Deltas:
DocumentSeriesService prueft das Vertreterrecht documents, MemberChangeService
update und die kanonische Rechnungswahl. LegacyMaterialReceiptService und dessen
Resource beruecksichtigen die neue Inventarverwaltung und deren historische
Belegzuordnung. Importmethoden und Legacy-Schreibschutz bleiben erhalten;
Metadatenbelege werden weiterhin nicht als verifiziertes PDF ausgegeben.
Diese bestehenden Runtimeaenderungen werden fuer den Importvertrag gepinnt,
aber kein Anwendungscode durch dieses Review ausgerollt. Sprachhashes erhalten,
3101 DE/EN-Schluessel erfolgreich geprueft.

## Abnahme, Betrieb und Rueckweg

Private Akte: /root/clubunio-svs-production/reviews/20261202-schema. Kopiemerge
und Wiederholung, Schutz aller neuen nativen Tabellen, Rechnungsnominierungen,
Vertretungskontakte/-rechte und Versandtabellen. Bestehende Eltern-/Kontosicherheit,
Winter-/Trainings-/Vorlagendaten, Feldmerge und Konfliktrollback bleiben geprueft.
Negative Guards: PROD ohne Permit, alter Zielvertrag und absichtliche numerische
Spaltendrift bleiben gesperrt. Keine Schluesseluebernahme oder Einladungen.

Live-Lauf nur durch den unveraenderten Runner mit frischem Quellsnapshot,
neuem PROD-Dump, wiederholter Kopieprobe, kurzlebigem Permit, Rollback-Vorschau
und atomarem Commit.12-Stunden-Agent bleibt unveraendert; unbekannte spaetere
Schema- oder Runtimeaenderungen stoppen weiterhin.

Rueckweg: Livefreigabe entfernen, Vertrags-/Release-/Runtime-Manifeste aus der
privaten Reviewakte wiederherstellen. Der alte Vertrag bleibt gegen183 bewusst
gesperrt. Keine Baseline, Rechnungsentscheidung, Vertreterrechte oder Audits
zuruecksetzen. Dumps/Nachweise behalten; nur eigene Reviewkopien entfernen.
