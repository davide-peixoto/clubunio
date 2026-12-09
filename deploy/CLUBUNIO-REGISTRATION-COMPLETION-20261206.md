# Abgeschlossene Anmeldungen optional laden (06.12.2026)

Die persoenliche mobile Anmeldungsliste schliesst `accepted` und `rejected`
standardmaessig bereits in SQL aus. Massgeblich sind mandantenspezifische
Status-IDs mit diesen Workflow-Schluesseln, einschliesslich inaktiver
historischer Statuswerte. Pool, Pruefung, Probetraining und unklassifizierte
Dossiers bleiben sichtbar. Kein Dossier wird geloescht oder geaendert.

`GET /api/mobile/v1/clubs/{tenant}/registrations` akzeptiert
`include_completed=1` als ausdruecklichen Einschluss. Fehlend/0 schliesst
abgeschlossene Dossiers aus, auch bei explizitem abgeschlossenem Statusfilter.
Filter gilt vor Statuszaehlern, Gesamtzahl und Offset/Limit. Suchtext und
bisherige Rollen-/Mandantenrechte bleiben wirksam. Detailzugriffe, Backend-
Verwaltungslisten, My Teams und der Aufnahmeprozess bleiben unveraendert.

App: Checkbox bei der Suche, sofortige Neuladung; Suchtext bleibt erhalten.
Ausschalten entfernt einen ausgewaehlten abgeschlossenen Status. Zuruecksetzen
entfernt Text, Status und Einschluss. Die Checkbox ist lokal je Listeninstanz;
kein globales Benutzer-/Vereinssetting. Texte DE/EN/FR/IT/PT lokal gepflegt.

Abnahme: SQLite-Vertrag fuer SQL-Filter, Pagination, Zaehler, fremden Mandanten,
Nullstatus, inaktive akzeptierte Statuswerte und boolesche Validierung;
Flutter-Vertrag fuer Anfrageparameter, DE/EN-Suche, Checkbox und Zuruecksetzen.
Native QA `tools/registration-completion-qa.php` ist rein lesend mit Rollback.
Vollstaendige isolierte Gesamttests vor Push und neuer GitHub-Lauf verbindlich.

Auslieferung: Backend-Codekorrektur ohne Schema-/Datenmigration, anschliessend
neuer nativer App-Build erforderlich. Kein Storeupload oder Updatekatalogwechsel.
Serverauslieferung und konkrete Abnahmen werden im Releasebeleg nachgefuehrt.

## Auslieferung und Abnahme (07.12.2026)

Backend-Quellcommit `0e72865516e12981ae045902a768a914a27e881b` als enger
Zwei-Dateien-Nachzug auf DEV, Stage und PROD installiert; native Schema-Namespace-
Anpassung und bestehende Laufzeitaenderungen via exaktem Dreiwegvergleich erhalten.
Je zehn native read-only Vertragschecks erfolgreich, jeweils Rollback,
Provideraufrufe0, keine DDL/Fachdaten-/Konfigurationsaenderung. Dateisicherungen
und exakte Vorherhashes privat; Owner-Helfer erhaelt Dateimetadaten/ACLs.

PROD-Gate `8cee9ea7bfde4ef3a35cc15a7862306b`, Apply
`c05bb2ca6e6b4092997052b3d188e949`:273 native Erhaltungschecks, keine
Runtime-Baselineabweichung, Schema unveraendert
`2c27ea69429a43833bbc55b8cbdf1f4f7aa6a91d3efdc58630016c7c183865f1`.
Kopiemerge4 Inserts/144 Updates ohne Konflikt, Wiederholung0Writes; ausdruecklich
kein Live-Delta. Nur lesenden Snapshotexport fuer diese Gateprobe verwendet.

HTTPS /up auf allen drei Umgebungen200, anonymer persoenlicher Context401.
Keine Stores/Updatekataloge oder nativen Builds geaendert. Der neue App-Quellstand
braucht einen neuen Build fuer die Checkbox; bestehende Builds erhalten bereits
die offene Standardliste. Vollstaendige Tests vor jedem Push und GitHub-Status
sind durch AGENTS verbindlich; keine Aussage zur physischen iPhone-Abnahme.
