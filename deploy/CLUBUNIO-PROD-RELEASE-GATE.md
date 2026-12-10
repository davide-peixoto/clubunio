# Verbindlicher PROD-Release mit SV-Sissach-Importvertrag

Betriebsnachtrag10.12.2026: Der Betreiber hat den normalen PHPMaker-Abgleich
beendet; die12-Stunden-Automation wurde entfernt. Das Erhaltungs-/Release-Gate
bleibt verbindlich. Ein export-only Snapshot fuer Kopietests startet keinen
normalen Live-Import und erteilt keine neue Freigabe fuer einen solchen Lauf.
[Teststart und aktueller Stand](CLUBUNIO-PROD-TESTSTART-20261210.md).

Betreiberfreigabe 02.12.2026: Schemaabgleich kuenftig im Releaseprozess und
weiterhin zuerst auf einer PROD-Kopie testen. Der bestehende12-Stunden-Importer
bleibt streng; der Release liefert ihm rechtzeitig den geprueften Zielvertrag.

## Ablauf fuer jedes PROD-Release

1. Releasepaket, Live-DDL und Argumentlisten der Owner-Deployhelfer vorbereiten.
   Dateien root-privat unter `/root/clubunio-releases/<release>/` versiegeln.
   RunCloud-Push ist kein eigenstaendiges Releaseverfahren; fuer Ref-Nachzug
   weiterhin die bestehenden Webhook-/ACL-/Sicherheitsvorgaben beachten.
2. Frischen bereits autorisierten PHPMaker-Snapshot verwenden (maximal3Stunden).
   Er bleibt nur lesende Quelle. Falls noetig nur den bestehenden Exporter
   separat ausfuehren und seinen Snapshot privat zum VPS transportieren; der
   normale Produktionsrunner ist kein Export-only-Befehl und wird hier nicht
   als vorgeschalteter Live-Import gestartet.
3. Privaten Plan mit Commit, Artefakthashes, Kopie-/Live-DDL, allen erwarteten
   History-Runtimehashes und Deploykommandos schreiben. Die Kopie-DDL muss exakt
   der Live-DDL entsprechen, lediglich `clubunio_prod` wird durch den Marker
   `__CLUBUNIO_REHEARSAL_DATABASE__` ersetzt. Explizite current_database()-Sperre
   ist Pflicht. Code-only: beide DDL-Pfade null.
4. `inspect`: neues PROD-Backup, vollstaendiger Restore, geplante DDL nur auf
   der isolierten Kopie. Schema und Diff fachlich/technisch gegen die geplanten
   Migrationen pruefen, dann dessen SHA256 als expected_schema_sha256 pinnen.
   Kein Vertrag wird durch inspect oder check aktiviert.
5. `check`: erneut frische PROD-Kopie, exakt geplanter Schemahash, Delta-Merge,
   Wiederholung0Writes, native Fachdaten-/Extrafelder erhalten und bestehende
   Integrationstests. Optional vorab fuer Review; `apply` wiederholt diesen
   Schritt immer selbst, alte Belege sind keine wiederverwendbaren Permits.
6. `apply`: gleicher Kopietest vor jeder Liveaktion, dann ausschliesslich die
   versiegelten Owner-Deploykommandos. Tatsachliches PROD-Schema und komplette
   History-Runtime muessen exakt dem Testplan entsprechen. Erst danach schreibt
   der Wrapper den exakten Zielvertrag, neue Release-/Runtimehashes und zuletzt
   die gebundene Importfreigabe. Kein Delta-Import wird vom Release selbst auf
   PROD ausgefuehrt; der bestehende geplante Runner verwendet den neuen Stand.
7. Bestehende Release-/HTTP-/Rollen-/DE/EN-Abnahme, Beleg und Migrationsplan
   nachfuehren, Commit&Sync. Die Datenmigration des Releases muss selbst in
   dessen Owner-Skripten geprueft sein; das Gate ersetzt keine Fachabnahme.
   Bei Dateiaustausch auch benannte POSIX-ACLs erhalten, nicht nur Mode/UID/GID.
   Native Lesbarkeit und Bootstrap als tatsaechlicher App-Benutzer sowie HTTPS
   nachweisen; eine erfolgreiche root-CLI-Probe ersetzt diese Pruefung nicht.

## Ausfuehrung

Installierter root-eigener Einstieg:
`/root/clubunio-svs-production/release-gate/prod-release-svs-gate.py`.
Quelle: `tools/prod-release-svs-gate.py`. Nur geprueften Stand installieren,
Mode0700; keine Web-/Runtime-Rollen erhoehen. Beispiel auf dem VPS:

```sh
python3 /root/clubunio-svs-production/release-gate/prod-release-svs-gate.py inspect --plan /root/clubunio-releases/RELEASE/plan.json
# Schema-/Runtime-Diff pruefen und exakten prospective schema hash im Plan versiegeln.
python3 /root/clubunio-svs-production/release-gate/prod-release-svs-gate.py check --plan /root/clubunio-releases/RELEASE/plan.json
python3 /root/clubunio-svs-production/release-gate/prod-release-svs-gate.py apply --plan /root/clubunio-releases/RELEASE/plan.json
```

Pflichtfelder des privaten JSON-Plans (keine Secrets im Repository):

| Feld | Inhalt |
| --- | --- |
| version | 1 |
| release_id | neue32stellige Hex-ID |
| source_commit | vollstaendiger gepruefter Git-Commit |
| gate_sha256 | Hash des installierten geprueften Gate-Tools |
| target / direction | clubunio_prod / phpmaker_prod_to_clubunio_prod |
| snapshot_dir | root-privater runs/ID/source des bestehenden Exportformats |
| migration_sql / migration_live_sql | versiegelte Kopie-/Live-DDL, sonst beide null |
| artifacts | absolute private Pfade auf SHA256: alle Skripte, Pakete, Manifeste, DDL und statischen Konfigurationsbuilder des Releases |
| expected_schema_sha256 | nach inspect gepruefter Schemahash; zum ersten inspect weglassbar |
| expected_runtime | vollstaendige Pfad-/Hashliste wie runtime-files.json, mit explizit geprueften Zielhashes |
| commands | Argumentarrays, z.B. ["/usr/bin/python3", "/root/clubunio-releases/RELEASE/promote-db.py", "prod", "apply", "DDL-PIN"] |
| importer_overrides | optional: exakte bestehende Importerpfade auf private versiegelte Kandidatendateien; nur SvsDeltaImporter.php und tools/test-svs-schema-extension.php |

Importerwechsel sind ein eigener ausdruecklich gepruefter Release, kein
automatischer Schema-/Baselineabgleich. Die Kandidaten muessen in artifacts
stehen; der Ausgang muss dem freigegebenen release-files.json entsprechen.
Der Wrapper setzt sie vor den Kopietests in die Laborruntime ein. Erst nach
erfolgreicher erneuter apply-Kopieprobe und Ownerkommandos installiert er selbst
genau diese Dateien, sichert Vorherbilder und pinnt abschliessend die neuen
Releasehashes. Bei Teilfehler bleibt die Importfreigabe gesperrt. Mapping,
Projektion, Produktionspermit und Zyklus-Runner sind keine erlaubten Overrides.
Eine Wrapper-Erweiterung vorher separat ueber den bisherigen Wrapper pruefen
und installieren; ein neuer Wrapper darf seinen eigenen Ausgang nicht ungeprueft
freigeben. [Delta-/Vertreterschutz und Abnahme](CLUBUNIO-DELTA-PRESERVATION-20261204.md).

Bei der Planerstellung Runtimehashes aus dem geplanten Paket bzw. unveraendertem
freigegebenem Bestand nehmen. Niemals nach einem beliebigen Live-Deploy neue
Hashes ungeprueft einsetzen. Bereits bestehende Vertrags-/Runtimeabweichungen
brauchen eine separate Pruefung. inspect/check sind dann nur Kopiediagnostik;
apply lehnt den ungeprueften Ausgangsstand weiterhin ab.

Die aktuellen Owner-Adapter `promote-pending-db-20261202.py` (PROD apply) und
`promote-pending-code-20261202.py` verlangen ein kurzlebiges Ticket des Wrappers.
Es bindet genaue Kommandos, Skripthashes und den startenden Wrapperprozess.
Nicht manuell setzen oder nachbauen. Historische Spezialskripte sind keine
alternative neue Releasepipeline; gemaess AGENTS.md ebenfalls durch den
Wrapper fuehren bzw. vor Nutzung um diese Ticketpruefung ergaenzen.

## Was weiterhin stoppt

Bestehende Spalten entfernt/geaendert, fehlende Migrationen, ungeplante
Constraints/Trigger/Indizes/Funktionen, unpassende Runtime, alter Snapshot,
vertauschte Artefakte/DDL, konkurrierender Stand oder Datenkonflikt. Solche
Aenderungen benoetigen vor Deployment einen separaten Importerreview, statt
den vorhandenen Mapper oder die Feldbaseline automatisch anzupassen.

Der Schemahash umfasst Spalten, Migrationen, Constraints mit Validierung/
Deferrierbarkeit, Indizes, Trigger und Funktionsdefinitionen. PostgreSQLs
aequivalente Deparse-Darstellung von literalen varchar-Arrays nach text-Arrays
wird eng normalisiert; Literale, Laengen und andere Checks bleiben enthalten.
Datei-/DB-Rollen und Providerkonfiguration bleiben Aufgabe der bestehenden
gehaerteten Owner-Deployhelfer, deren Sicherheitspruefungen erhalten bleiben.

Fuer Kopien werden alle nicht importierten Tabellen und zusaetzliche Felder
bestehender Zeilen geprueft, darunter kanonische Rechnungsempfaenger,
Vertretungen, Vorlagen, Trainings/Hallen, Rechte und Versandtabellen. Keine
Schluessel-/Passwortuebernahme, Aktivierung, Einladung oder Providerjobs.
Unerwartete native Seiteneffekte stoppen vor Deployment; nicht pauschal ignorieren.

## Betrieb, Fehler und Rueckweg

Wrapper und Delta-Runner teilen den exklusiven cycle.lock. Kein Parallelmerge
waehrend der Releasepruefung/-ausfuehrung. Bei belegtem Lock den Release spaeter
starten, keinen Parallelaufruf und keine Lockdatei loeschen.

Private Belege: `/root/clubunio-svs-production/release-checks/RELEASE-ID/MODE-ID/`.
Dort liegen Dump, beide Schemas, Vertrag, Kopie-/Wiederholungsberichte und
root-private technische Fehler; keine Fachdaten in oeffentliche CI laden.
Eigenstaendig erzeugte Kopie-DBs werden auch bei Abbruch entfernt; etwaige
Cleanup-Reste stehen in cleanup.json. Sicherungen/Belege bleiben erhalten.

Vorabfehler lassen PROD unveraendert. Bei Fehler waehrend/nach Owner-Deployment
bleibt die Importfreigabe gesperrt. Owner-Rueckweg des Releases benutzen,
danach Schema/Runtime/Kopie erneut pruefen; keine Feldbaselines zuruecksetzen.
Vertrags-/Manifest-Vorherbilder liegen beim Aktivierungsbeleg. Kein pauschaler
PROD-Restore oder Ruecksetzen lokaler Fachentscheidungen durch das Gate.

## Abnahme

Automatisierte Schutztests: `python tools/test-prod-release-svs-gate.py`;
eigener GitHub-Workflow `PROD release import compatibility`.
Native VPS-Abnahme erfolgt mit neuer PROD-Kopie und synthetischer additiver
Migration (eine native Tabelle mit Zeile und ein lokales Mitgliedsfeld).
Diese Test-DDL wird niemals auf PROD ausgefuehrt.

### Erfolgreiche Abnahme am 02.12.2026

15 automatisierte Schutztests bestanden. Native VPS-Abnahme mit synthetischer
additiver Migration nur auf frischen PROD-Kopien: Schema183->184, native Testzeile
und lokales Mitgliederfeld erhalten.258 Erhaltungspruefungen, Kopiemerge0/0,
Wiederholung0Writes,95 native Integrationstabellen, Feldmerge/Konfliktrollback
und Live-ohne-Permit-Abweisung erfolgreich. Owner-DB-/Codeadapter ohne Ticket
abgelehnt; versiegeltes Kommando vom Wrapper akzeptiert, abweichendes Argument
abgelehnt. Temporaere Kopie-DBs entfernt, Dumps/Nachweise privat behalten.

PROD bleibt bei183 Migrationen, kein Test-DDL, kein Live-Import, Ledger33
unveraendert; Zielvertrag/Releasefreigabe unveraendert und HTTP /up200.
Ein bereits parallel ausgelieferter Registration-UI-Nachzug hatte je zwei neue
DE/EN-Schluessel: separat exakt gegen die bisherigen Hashes und die Kopieprobe
geprueft, keine bestehenden Werte geaendert,3103 Schluessel bestanden. Nur diese
bekannte Runtimeabweichung einmalig geprueft gepinnt; keine automatische
Uebernahme unbekannter spaeterer Liveaenderungen eingebaut.

Gate root-eigen installiert, verbindlicher Ablauf in kanonischem AGENTS.md,
Owner-Adapter und CI-Workflow im Projekt aufgenommen. Keine neue Anwendung auf
PROD deployt; die erste fachliche Nutzung von apply erfolgt beim naechsten
vorbereiteten Release mit dessen eigenem Plan und erneutem Kopietest.
[Sanitisierter Nachweis](evidence/prod-release-svs-gate-20261202.json).

## Audit-Attribution neuer Importkonten (08.12.2026)

Der bisherige Volltabellenvergleich blockiert den bestehenden Trigger fuer
neue inaktive importierte Vereinskonten. Eine eng validierte append-only-
Behandlung ist nach Kopiepruefung und explizit freigegebenem einmaligem Bootstrap
aktiv. Bisherige Attributionen bleiben vollstaendig geschuetzt. Der finale
normale Wrapper-Apply und die Importfreigabe sind erfolgreich aktiviert. [Befund, Pruefvertrag und einmalige
Betreiberentscheidung](CLUBUNIO-DELTA-AUDIT-ATTRIBUTION-20261208.md).
