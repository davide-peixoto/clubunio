# Plattform: relationale Migration v2

Stand 01.12.2026. Implementierungs- und Eingabevertrag. DEV-Auslieferung und
native Abnahme werden durch das Releaseprotokoll nachgewiesen; dieses Dokument
behauptet keinen bereits ausgefuehrten Serverlauf oder realen Datenimport.

## Freigegebener Umfang und Reihenfolge

Beginn mit Mannschaftszuordnungen und Vertretungsbeziehungen anhand externer IDs.
Keine automatische Fakturierung, Zahlungsabgleiche, Mahnungen oder Zahlungsanbieter.
Neue Zeilen werden ausschliesslich angelegt; bestehende Datensaetze werden weder
zusammengefuehrt noch als vermeintliche Dubletten ueberschrieben.

1. Stammdaten: `member_statuses`, `member_types`, `billing_recipients`,
   `staff_functions`, optional `document_types`, `representative_relation_types`.
2. Struktur: `seasons`, `teams`, danach `team_seasons`.
3. Personen: `members`, danach zusaetzliche `representatives`.
4. Zuordnungen: `team_players`, `team_staff`, `technical_leads`.

Voraussetzungen fuer neue Fachimporte: aktive persoenliche Plattformfreigabe und
aktive Owner-Supportsitzung fuer exakt diesen Verein. Der bisherige einfache
v1-Import von Mannschaften/Status/Arten bleibt kompatibel; Sprachvarianten und
neue relationale Fachaktionen verlangen ebenfalls den passenden Supportkontext.
Es werden keine persistenten Vereinsrollen fuer den Owner erzeugt.

## Dateivertrag

Ein Datenblatt XLSX v2 oder kommagetrennte UTF-8-CSV, maximal 500 Datensaetze,
20 Spalten, 2 MiB. Keine Formelzellen, Makros, externen Verknuepfungen oder
mehrblaettrigen Quelldateien. Templates enthalten Sprachhinweise und synthetische
Eingabebeispiele, keine zur versehentlichen Uebernahme vorbereiteten Personen.
Fuehrende Nullen und Datumsangaben werden als Text erhalten; Datum `YYYY-MM-DD`.
Booleans sind `0`/`1`; in JSON auch `false`/`true`.

Die technische Feldliste pro Typ ist verbindlich in
`PlatformOnboarding::FIELDS` und `PlatformImportRelations::FIELDS` definiert und
als Template/JSON-Metadaten abrufbar. v1-Dateien bleiben fuer ihre urspruenglichen
Spalten gueltig, benoetigen aber weiterhin alle kanonisch erforderlichen Angaben
(insbesondere Rechnungsempfaenger). Es wird kein beliebiges Fremdsystemformat,
SQL-Dump, Ordnerbaum oder ungeprueftes Archivformat als unterstuetzt behauptet.

## Externe Referenzen und Vorschau

`external_id` ist eine stabile Quellreferenz innerhalb von Verein und Importtyp.
Die Aufloesung liest ausschliesslich Ergebnisse bereits abgeschlossener Importe
dieses Vereins und Typs. Genau eine Ziel-ID muss vorhanden sein. Danach wird der
tatsaechliche Datensatz nochmals vereinsgebunden und auf Aktivitaet/Archivierung
geprueft. Mehrdeutige, fehlende, manipulierte Fremdvereins- oder inaktive Ziele
sind Fehler. Es gibt kein Raten anhand von Namen, E-Mails oder aehnlichen Zahlen.

| Import | Quellreferenzen |
| --- | --- |
| members | status_external_id, type_external_id, billing_recipient_external_id |
| team_seasons | team_external_id, season_external_id |
| team_players / technical_leads | member_external_id, team_season_external_id |
| team_staff | member_external_id, team_season_external_id, staff_function_external_id |
| representatives | member_external_id, relation_type_external_id |

Bei Mitgliedern bleibt die ausdrueckliche Verwendung interner vereinseigener
Lookup-IDs moeglich. Fuer dasselbe Feld duerfen interne ID und Quellreferenz
nicht gleichzeitig angegeben werden. Direkte numerische Personen-/Team-IDs
sind keine Felder der neuen Zuordnungsvorlagen.

Die Vorschau zeigt Rohdaten, aufgeloeste Zielbezeichnungen und IDs sowie
Abhaengigkeitsstatus. Fehlende Voraussetzungen zuerst abschliessen, danach den
gleichen vorbereiteten Stapel erneut ansehen. CSV-Fehlerdateien und
Formelauswertungsschutz bleiben erhalten. Fachdienste pruefen beim verbindlichen
Abschluss nochmals ihre aktuellen Regeln und Rechte; bei einem Fachfehler wird
der gesamte Stapel inklusive Journal- und Herkunftsschreibvorgaengen zurueckgerollt.

## Fachservices und Idempotenz

- Mitglieder: bestehender `MemberService::create`.
- Saison, Staff-Funktionen, Rechnungsempfaenger, Dokumenttypen: `CatalogService::save`.
- Saisonzuordnungen, Spieler, Staff, technische Leitung: `TeamAssignmentService::save`.
- Vertretungsarten: `RepresentativeService::saveRelation`.
- Zusaetzliche Vertretungen: `RepresentativeService::save`, immer Neuanlage.
- Sprachvarianten: `LookupTranslations::save`, niemals automatische Uebersetzung.

Neue kategorische Stammdaten haben explizite DE/EN-Varianten. Beim kompatiblen
v1-Bestand sind Varianten optional; fehlt eine Variante, gilt der vorhandene
unveraenderte Basisname entsprechend dem bestehenden Lookup-Fallback.
Saison-/Mannschaftsnamen sind Vereinsfreitexte und werden nicht uebersetzt.

Importhash, abgeschlossene Quellreferenzen und fachliche Dublettenpruefung
verhindern doppelte Datensaetze. Apply sperrt Verein und Stapel, prueft Abhaengigkeiten
unter Datensatzsperren erneut und schreibt die Herkunft erst nach allen erfolgreichen
Fachaktionen. Wiederholung eines bereits abgeschlossenen Stapels schreibt nichts.
Aufbereitete Quelldaten einschliesslich Vertretungs-JSON bleiben Laravel-verschluesselt;
JSON-Leseantworten enthalten keine verschluesselten Payloads oder Zugangsdaten.

## Minderjaehrige und Vertretungen

Eine Vertretung nachtraeglich zu importieren darf die gesetzlichen Anforderungen
bei der Neuanlage Minderjaehriger nicht umgehen. Deshalb kann die Mitgliederzeile
`representatives_json` enthalten: eine begrenzte JSON-Liste mit gemeinsamen
kanonischen Vertretungsangaben. Beispiel:

```json
[{"external_id":"parent-001","relation_type_external_id":"legal-parent-type","kind":"person","name":"Synthetic Parent","email":"parent@example.test","is_legal":true}]
```

Fuer die Rechnungsempfaengerwahl dient `billing_recipient_key` mit `self` oder
`representative:parent-001`. Die Vertretungsreferenz gilt nur innerhalb dieser
Mitgliederzeile. Sie wird intern auf einen deterministischen UUID-Intakeschluessel
abgebildet. `MemberService` legt Mitglied, Kontakt, Vertretung und ausdrueckliche
Rechnungsempfaengernominierung in derselben Transaktion an. Fachpruefung fuer Alter,
gesetzliche Vertretung, Zeitraum und E-Mail bleibt unveraendert verbindlich.

Zusaetzliche Vertretungen verwenden `representatives` mit einem bereits
importierten Mitglied als Ziel. Sie aendern dessen bestehende
Rechnungsempfaengernominierung nicht. Importierte Kontakte erhalten **keinen
Login**; Loginadressen, Loginfreigaben oder Berechtigungsfelder sind im JSON
verboten und in den flachen Vorlagen nicht enthalten. Bestehende kanonische
Minimalrechte gelten: Sichtrecht, keine Termin-, Dokument-, Abrechnungs- oder
Aenderungsrechte. Eine gesetzliche Vertretung ist eine ausdruecklich bestaetigte
fachliche Angabe des Imports, kein aus E-Mail/Daten hergeleiteter Status.

## Dokumente: optionale abgegrenzte Einzeldatei

Dokumentmigration ist nicht Teil der aktuellen fachlichen Hauptabnahme. Ein
optionaler bereits implementierter Einstieg akzeptiert genau eine PDF-/Bilddatei
ueber `POST /platform/tenants/{id}/onboarding/documents` und die Quellreferenzen
`member_external_id` und `document_type_external_id`, nach ausdruecklicher
Bestaetigung. Die Referenzen muessen aus abgeschlossenen Importen desselben Vereins
stammen. `DocumentUploadService::stage` uebernimmt Rechte-/Objektpruefung,
Malwarescan, verschluesselte Bytes, Dateipruefsumme und idempotenten Uploadauftrag.
Portal-Sichtbarkeit bleibt false. Der Standard-Dokumentablauf erledigt die
spaetere private Speicherung/Publikation und deren Wiederaufnahme.

Dieser Tabellenimport behauptet **keine atomare Remote-Publikation** oder
Massenarchivmigration. Er liest keine beliebigen Dateipfade und URLs. Fuer alte
Dateibestaende fehlen noch ein vom Betreiber geliefertes Manifestformat sowie
eindeutige Originale mit Pruefsummen; ohne diese Inputs wird kein beliebiges
Altsystemarchiv automatisch uebernommen. Es wird keine externe Speicherung
waehrend der hier dokumentierten lokalen Fachtests ausgefuehrt.

## JSON-Vertrag und Integration

Die vorhandene Onboarding-GET-Route liefert bei `Accept: application/json`
`tenant`, `onboarding`, `evidence`, `importKinds`, `imports` und `preview`.
`preview` ist null oder `{id,kind,status,rows}`. Jede Zeile hat
`{number,data,errors,resolved,dependencies}`; `resolved` enthaelt
`{field,source_kind,external_id,id,label}`, `dependencies` dieselbe Herkunft mit
Status `resolved|missing|ambiguous|inactive`. Abgeschlossene Historien zeigen die
urspruenglichen Rohdaten ohne erneute Behauptung eines aktuellen Referenznachweises.
POSTs geben bei JSON-Anforderung das Ergebnisobjekt aus; FormData/CSRF und die
bisherigen HTML-Redirects bleiben erhalten. Der React-Plattformheader mit
`Accept: text/html` bleibt davon getrennt.

Die zusaetzliche Route wird ueber
`routes/clubunio-platform-import-relations.php` im bestehenden geschuetzten
Webkontext geladen. Keine neue Datenbankmigration: bestehende Importtabellen
tragen die weiteren Typen, Payloads und Herkunftsergebnisse. Native Runtime-
Schemata (`clubunio`) und kanonische Quellen (`clubora`) verwenden dieselbe aus
dem Tenantmodell ermittelte Referenzgrenze; vorhandene Runtimevarianten bleiben
bei der gezielten Auslieferung erhalten.

## Gezielte Abnahme

`PlatformRelationalImportsTest` verwendet synthetische SQLite-Daten, echte
kanonische Mitglieder-/Katalog-/Team-/Vertretungsdienste und gesperrte externe
HTTP-/Mailaufrufe. Geprueft werden die komplette Abhaengigkeitskette,
Mandantentrennung/vergiftete Herkunft, inaktive/mehrdeutige Referenzen,
Unterbrechung des zweiten Serviceaufrufs mit Gesamtrollback, Wiederholungen,
U18 mit gleichzeitiger Vertretung, fehlende gesetzliche Vertretung, abgewiesene
Loginfelder, minimale Rechte, verschluesselte Payloads und begrenztes JSON-Read.
Dokumentstaging ist nur als Adaptervertrag zum bestehenden Uploaddienst gemockt;
dies ersetzt keinen echten Scanner-/Speicher-Ende-zu-Ende-Test.

`tools/owner-platform-relational-dev-qa.php <app> clubunio_dev clubunio` bietet die
native DEV-Abnahme ohne PHPUnit: exakte Datenbank-/Schemapruefung, ausschliesslich
synthetische neue Vereine/Konten, echte Fachservices, gesperrte HTTP-/Mail-/Queue-
Zustellung und vollstaendiger Datenrollback. Erst dessen protokollierter Serverlauf
ist ein nativer Nachweis; lokale Syntaxpruefung ist keiner. Bereits vorhandene
Sicherungs-, Dateidelta- und Rueckwegregeln gelten unveraendert.
