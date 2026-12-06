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
