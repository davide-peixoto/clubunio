# Vereinsfunktionen: Vorstand-Kennzeichnung

## Fachregel und Pflege - 30.11.2026

PHPMaker speichert `Funktionen.Vorstand` als `J`/`N`. ClubUnio hatte bisher
Funktionsnamen und Mitgliederzuordnungen, aber nicht diese Klassifikation.
Neu: `club_functions.is_board`, Boolean, Standard fuer neue Funktionen `false`.

Pflege unter **Stammdaten > Vereinsfunktionen**: Schalter **Vorstand** im
Erstellen-/Bearbeiten-Dialog; Ja/Nein-Symbol, Sortierung und Dreifachfilter in
der Tabelle. Bestehende Katalogrechte, Mandantengrenzen, Revision und Audit
gelten unveraendert. Eine Vorstandsfunktion ist KEINE Adminberechtigung und
veraendert keine Benutzerrolle, Chatfreigabe oder bestehende Vorstands-Chatwahl.
DE/EN: **Vorstand / Board**.

Das vorhandene API-Modul `club_functions` liefert `is_board` als Boolean und
akzeptiert es optional beim Schreiben. Filtern mit `filters[is_board]=1` bzw.
`0`; bestehende Katalog-Scopes und aktuelle Profilrechte bleiben Pflicht.
Swagger/OpenAPI beschreibt das Feld als Boolean. Alte Schreibclients ohne
das Feld bleiben kompatibel und loeschen keine vorhandene Kennzeichnung.
Die Website kann Funktionen anhand ihrer IDs klassifizieren; keine Namen raten
und insbesondere gleichnamige Funktionen nicht zusammenfassen.

## Quellen

Kein neuer PHPMaker-Abzug und keine PHPMaker-Aenderung. Nur vorhandene, gelesene
Sicherungs-/Importstaende verwendet:

- DEV: `clubunio_dev.legacy_prod."Funktionen"`.
- Stage SV Sissach: `clubunio_stage.legacy_prod."Funktionen"`.
- Stage Refresh: `clubunio_stage_refresh_20261110.legacy_prod."Funktionen"`.
- PROD: vorhandenes, zuletzt erfolgreich verwendetes Importarchiv
  `95c8e90b39de42508dd17c398763259d.tar.gz`, `source/table-0035.jsonl.gz`.
  Manifest-SHA256: `4354fc4eecba3e46baad1ceaea5e9ebb2907b06e22987a8caee932d30b75581f`.
  Tabellen-Datei-SHA256: `bd9eef08d3a4c5451128b2b2df7f0b802af524d637d92f52d89f65865df93d47`.

Alle enthalten 40 Funktionen, 31 mit `J` und neun mit `N`. Die zwei Funktionen
mit Bezeichnung Geschaeftsstelle haben unterschiedliche Legacy-IDs und Flags;
FunktionsID 4 ist Vorstand, FunktionsID 24 nicht. Namen sind kein Matchkriterium.
Private Quell-JSONs/SQLs, Archivmetadaten und Programme liegen auf dem VPS unter
`/root/clubunio-board-20261130/`, nicht in Git. Quell-Schemas unveraendert.

## Migration und Erstimport

1. Additive Migration `2026_11_30_030010_club_function_board`: ausschliesslich
   neue nicht-nullbare Boolean-Spalte mit Default false. Keine geratenen Daten
   in der Schema-Migration. Bestehende Tabellenrechte decken die neue Spalte ab;
   keine weiteren DB- oder Benutzerrechte vergeben.
2. `MemberDossierImporter` liest kuenftig auch `Vorstand`; `LegacyBoardFlag`
   akzeptiert ausschliesslich `J`/`N`. Fehlende/andere Werte stoppen den Import
   zur Pruefung, statt stillschweigend einen Namen oder false zu unterstellen.
   Die neue Schema-Migration MUSS vor diesem Fachimport ausgefuehrt sein.
3. Nachmigration fuer bestehende Mandanten separat, eingefrorene Quelle plus
   SHA256 und expliziter Audit-Akteur. `deploy/emit-club-function-board.php`
   erzeugt offline SQL fuer `schema`, `preview` (ROLLBACK) oder `backfill`.
   SQL verlangt exakte Ziel-DB und PostgreSQL-Owner; keine Runtime-DDL-Rechte.
4. Je Mandant nur `legacy_id -> club_function.id` zuordnen. Vollstaendige
   Legacy-Abdeckung, Name als zusaetzliche Integritaetskontrolle, bisherige
   Revision 1 und noch unbelegtes Flag pruefen. Abweichungen stoppen komplett.
   Tenant-Advisory-Lock, Zeilensperren, Revision 2, `object_changes` mit Quelle/
   Hash/Akteur sowie `imports`-Marker `club-function-board-v1:<tenant_id>`.
5. Erneuter Backfill ist absichtlich ein No-op. Manuell gepflegte Werte werden
   niemals durch ein spaeteres Wiederholen dieser Altlasten-Migration ersetzt.
   Andere Vereine und native Funktionen ohne Legacy-ID werden nicht importiert.

Der separat eingefrorene SVS-Delta-Agent samt Mapping-Vertrag wurde nicht blind
umgebaut oder neu gestartet. Sein bestehender Feldvertrag verwaltet `is_board`
nicht und ueberschreibt die native Kennzeichnung daher nicht. Fuer eine spaetere
neue Kandidaten-/Delta-Programmversion muessen Migration, aktualisierter
Dossierimporter, Feldvertrag und Baseline gemeinsam in der isolierten Probe
nachgezogen werden. Nicht nur eine einzelne Importerdatei im Agenten ersetzen;
das wuerde dessen geprueften Projektionsdigest brechen. Neue/veraenderte Funktionen
im alten Quellsystem sind bis dahin fachlich in ClubUnio zu pflegen bzw. separat
zu pruefen, nicht durch erneutes Ausfuehren des einmaligen Backfills zu erzwingen.

## Ausfuehrung und Abnahme

Zuerst DEV, danach Stage inklusive Refresh-Mandant, zuletzt PROD:

| Instanz / Mandant | Tenant-ID | Funktionen | Vorstand | Andere | Auditzeilen |
| --- | ---: | ---: | ---: | ---: | ---: |
| DEV SV Sissach | 4 | 40 | 31 | 9 | 40 |
| Stage SV Sissach | 1 | 40 | 31 | 9 | 40 |
| Stage Refresh | 3 | 40 | 31 | 9 | 40 |
| PROD SV Sissach | 12 | 40 | 31 | 9 | 40 |

Je Ziel-DB genau eine Schema-Migration. Je Instanz 17 native Pruefungen mit
synthetischen, anschliessend zurueckgerollten Daten: anlegen/aendern, Default,
alte Payloads, ungueltiger Boolean, Audit/Revision, veraltete Revision, fremder
Mandant, API-Filter true/false, unmittelbarer Rechteentzug und DE/EN/OpenAPI-Typ.
Kein echter Versand und kein externer Anbieter aufgerufen. Keine persoenliche
Browser-/Mobile-Sichtpruefung behauptet; neue UI verwendet bestehende Filament-
Komponenten ohne eigenes Layout/CSS. Lokal 13 Tests / 74 Assertions inklusive
DEV-Verbindungsregression sowie 3076 DE/EN-Katalogschluessel geprueft.

Wiederholung der Nachmigration auf allen vier Mandanten ohne weitere Writes.
Mit verschluesselter Sicherung abgeglichen: `member_functions`, `accounts` und
`tenant_accounts` inhaltlich unveraendert (DEV 15/84/85 Zeilen,
Stage 30/154/157, PROD 15/79/79). Keine Mitglieder, Passwoerter, Rollen oder
Funktionszuordnungen geaendert. Nur Katalogflags, Revision/Audit und Importmarker.
Private Umgebungen, Sicherheitsdienst und Konfigurationscache hashgleich erhalten.
DEV bleibt auf dem Pi, Stage/PROD auf dem VPS. Kein gemeinsamer Dienstneustart.
HTTPS-Health auf DEV, Stage und `app.clubunio.com` jeweils HTTP 200.

## Sicherung und Rueckweg

Vor DDL je vollstaendiger PostgreSQL-Dump verschluesselt gespeichert und durch
Entschluesselung plus `pg_restore --file=/dev/null` geprueft:
`/root/clubunio-board-20261130/{dev,stage,prod}/database.dump.enc`.
Row-Before, Vorher-/Nachherhashes und Nachweise im selben privaten Verzeichnis.
Pi-Codebackups dauerhaft unter
`/root/clubunio-releases/board-functions-20261130/`; VPS-Codebackups unter
`/root/clubunio-board-20261130/files-{stage,prod}-v2/` und `final-{stage,prod}/`.

Code kann dateiweise mit den gesicherten nativen Varianten zurueckgesetzt werden,
unter Erhalt der privaten Konfiguration/ACLs. Spalte/Daten/Audit dabei erhalten;
kein automatisches DROP und kein pauschaler Vollrestore ueber neue Facharbeiten.
Eine fachliche Rueckkorrektur nur als gepruefte Gegenbuchung gegen die erfassten
Revisionen, nicht durch Loeschen von Audit oder Importhistorie.
