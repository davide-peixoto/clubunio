# DEV-Betrieb: einmalige Rechnungsempfaengermigration

## Nachweis und Grenze

30.11.2026: Nativer READ ONLY-Nachweis fuer `clubunio_dev`,
Tenant 4, frisch geprueften Actor 19. Schema bereit, Representatives aus,
ParentAccess an. Bestehende zulaessige Elternlinks vor/nach simulierter
Aktivierung: **2 / 2**, Verlust **0**. Automatische Legacy-Links **0**,
reviewed Legacy-Links **0**, betroffene Links mit expliziter Eltern-Billingwahl
**0**. Vor und nach der Bestandsmigration separat gemessen.
Die zwei bestehenden Links sind damit nicht als reviewed_by-Links belegt;
ihre unveraenderte Zulassung wurde durch den Policy-Vergleich nachgewiesen.

Owner-DDL 020070 nach gepruefter verschluesselter Vollsicherung auf dem VPS
ausgefuehrt. Stage/PROD unveraendert. Kein neuer Access-Cutover oder DDL
fuer den vorliegenden DEV-Bestand erforderlich. Die generelle ANY-rep-Gefahr
bleibt fuer andere/kuenftige Bestaende relevant; nicht durch Rechtevergabe an
Billingkopien umgehen. Widerrufene/kanonische Links erhalten keinen Fallback.

Tatsaechlicher Lauf: 25 Seiten / 2440 Mitglieder, 1369 Zuordnungen und 1071
Review, null Konflikte. Separates Verify: changed=0 und ledger_created=0.
Danach Vertreterfeature dauerhaft nur fuer Mandant4 aktiviert. DEV dient dem
Fachtest mit bewusst gesperrten Reviewfaellen; urspruenglich 257 aktuell
gefuehrte Datensaetze, nicht ausschliesslich Mitglieder mit Status Mitglied.
Keine Freigabe fuer neue externe Bexio-Zustellung. Der Runner verweigert nach
Aktivierung bewusst weitere Laeufe; fuer normale Tests keine Flags zuruecksetzen.
[Auslieferung, Rueckweg und vollstaendige Messwerte](CLUBUNIO-REPRESENTATIVE-BILLING.md).

## Ausgefuehrte DEV-Folgekorrektur: Status und Firmen

30.11.2026, eigene Benutzerfreigabe und neue verschluesselte Vollsicherung:
Status Verstorben beendet zentral die Mitgliedschaft. Genau 32 vorher
einzeln freigegebene Firmen mit explizitem Eigenempfaenger, gueltiger eigener
E-Mail und fehlendem DOB auf self nominiert, Revision +1. Keine fehlenden
Status oder Personendaten ergaenzt. 33 getrennte Objekt-Audits; der alte
Migrationsledger bleibt unveraendert. Kein zweiter initialer Migrationslauf.

Fuenf Laufzeitdateien gezielt auf dem bestehenden DEV-Release installiert.
Keine neue DDL oder Rechtevergabe; Representatives true / Mandant4 erhalten,
Cache/Konfiguration und abweichende Auth-/MFA-Dateien nicht veraendert.
Die alten Runner-Anforderungen unten beschreiben die initiale Migration,
nicht eine Aufforderung, fuer diese Folgekorrektur Featureflags zurueckzusetzen.

Neuer separater CLI-Ablauf: persoenlicher, frisch berechtigter Admin/Office-
Actor, gepruefter Status und explizite Firmen-ID-Liste; Preview zuerst, Apply
nur mit genau deren HMAC. Alle Quellen unter Sperren erneut validiert,
Status und Firmen gemeinsam in einer Transaktion. Kein HTTP-Endpoint:

```text
php artisan clubunio:remediate-billing-reviews <tenant> <actor> <status-id> --members=<freigegebene-ids>
php artisan clubunio:remediate-billing-reviews <tenant> <actor> <status-id> --members=<dieselben-ids> --apply --plan-hash=<vorschau-hash>
```

Nachweis: current_all 982, current_review_cohort 251, davon 32 korrigiert und
219 offen; global 1039 legacy, 1071 urspruengliche Review-Ledger unveraendert.
READ ONLY mit nativer Runtime-Rolle: 32 Self-Identitaeten, zwei Snapshots,
Legacy-Identitaet und -Snapshot weiterhin gesperrt. Frische Preview zeigt
company_changes=0, status_change_needed=false. Kein zweites Apply erforderlich.

Quellenvergleich mit `check-billing-remediation-source-proof.sql`: unveraenderte
Personen-/Fremddaten und exakte neue Billingwerte bestaetigt. Gesamter Queuehash
abweichend wegen laufendem invoice_import; separater Offline-Abgleich gegen
Vollsicherung zeigt alle 49 Nicht-Importjobs bytegleich. Queue-Unterschied
ausdruecklich erhalten, keine Behauptung eines identischen Gesamtzustands.
`run-billing-review-remediation-dev.php --verify` ist ein DEV-gebundener,
root-exklusiver, rein lesender Nachpruefer; ausserhalb Webroot installieren.

Stage/PROD wurden nicht angesprochen oder geaendert. Verbindliche spaetere
Bestandsaufnahme, Sicherung, eigener Actor/IDs, Importreihenfolge, Preview,
Nachpruefung und Rueckweg im
[Stage-/PROD-Migrationsplan](CLUBUNIO-REPRESENTATIVE-BILLING.md#stage-und-prod-verbindlicher-migrationsschritt-noch-nicht-ausgefuehrt).
Keine DEV-Plaene/IDs oder deaktivierten DEV-MFA-Flags in diese Umgebungen kopieren.

## Runner installieren

Eigene Datei: `deploy/run-representative-billing-migration.php`.
Nur durch Parent als `/root/run-representative-billing-migration.php`, Owner
root, Modus 0600 ablegen. NICHT Teil des 36-Dateien-Runtimepakets und nicht
unter Webroot installieren. Kein Deployment durch diesen Auftragsteil.
Der Runner verweigert HTTP, Windows, Nicht-root, unsichere Dateirechte/Symlinks,
abweichenden aktiven Release, falsche Dateiablage, fremde Datenbank/URL,
fehlenden Actor 19 oder aktiviertes Representatives-Flag. Actor muss weiterhin
aktiv, nicht API-only und exakt der vereinbarte Account sein. Jeder Serviceaufruf
prueft echte aktuelle Office-/Admin-Mitgliedschaft und `members.update`.

Keine Login-, Representative-Save-, ParentAccess-Sync-, Mail-, Push-, Queue-
oder Bexio-Callbacks. Ausschliesslich der eigene Migrationsservice schreibt
die vereinbarten kanonischen Spalten, Kontakte/Vertreter, Ledger und Audit.
Kopien: login_email NULL, login_enabled false, ALLE right_* false.

Planablage automatisch unter `/root/clubunio-billing-migration-20261130`,
Verzeichnis 0700, Dateien 0600, ausserhalb Webroot. Nie herunterkopieren nach
public/storage, nie committen. Plan enthaelt nur IDs, Codes, Counts und HMACs,
keine Roh-Namen/Mails/Telefone, keine Secrets. Ein exklusiver Dateilock sperrt
parallele Runner. Kein globaler Anwendungsmutex: waehrend des freigegebenen
Runs keine Mitglieder-/Vertreter-/Typkorrekturen, Installer oder Flagwechsel.

## Vollstaendige Vorschau

Auf dem Pi als root, nach Codeinstallation und erfolgreichem DDL-Gate:

```bash
php /root/run-representative-billing-migration.php --preview
```

DB-Lesen unter REPEATABLE READ READ ONLY mit Statement-Timeout. Keine fachlichen
Writes; nur privates Manifest wird geschrieben. Maximal 100 Seiten mit je 100
Mitgliedern, Keyset-Cursor. Bei mehr als 10'000 Mitgliedern harter Abbruch ohne
vollstaendiges Manifest statt stiller Auslassung. Eine leere letzte Seite ist
zulaessig. Ausgabe: complete, private plan-Datei, plan_hash, pages, Counts nach
action und reason, next_cursor, has_more=false. Kein Apply aus unvollstaendiger
Ausgabe. Das Manifest enthaelt alle Seitenhashes und Scopes.

Vor Apply Counts/Reasons ansehen. `review` ist bewusst KEIN Fehlercode, aber
keine erfolgreiche kanonische Nominierung. Apply zeichnet auch diese Review-
Zeilen einmalig und unveraenderlich im Ledger auf. Sollen schlechte Legacywerte
vor der Migration korrigiert werden, JETZT bearbeiten und neue Vorschau
freigeben; nicht spaeter den Ledger loeschen oder die Migration erzwingen.

## Freigegebenes Apply

Werte aus GENAU der geprueften Vorschau einsetzen, nicht den Hash neu erzeugen:

```bash
php /root/run-representative-billing-migration.php --apply \
  --plan=/root/clubunio-billing-migration-20261130/plan-<32hex>.json \
  --plan-hash=<64hex-aus-der-vorschau>
```

HMAC schuetzt Manifest gegen Veraenderung und bindet den Freigabehash.
Release-, Kerncodehashes, privater Runnerhash (__FILE__), Tenant, Actor und Zuercher Kalendertag muessen gleich
bleiben. Vor dem ERSTEN Write werden alle Seiten nochmals lesend mit ihren
Originalhashes verglichen. Auch jeder Batch validiert unter Sperren frisch.
Quellen-/Tages-/Rechteaenderung oder Konflikt: Abbruch, niemals automatisch
neu signieren. CLI-Exit 1 und bereinigte Fehlerklasse/Stufe, keine SQL-/PII-
Fehlermeldung. `committed_pages_this_run` nennt sicher abgeschlossene Seiten.

Jede Seite ist atomar, NICHT der gesamte Run. Fruehere Seiten bleiben bei
spaeterem Fehler committed. Wiederaufnahme mit **demselben unveraenderten
Manifest und Hash** am selben Tag prueft bereits migrierte Seiten und erzeugt
dort weder Kontakte noch Ledger/Audit erneut. Kein Zuruecksetzen des Cursors
mit neuen ungeprueften Quellen. Bei Tages-/Codewechsel neue vollstaendige
Vorschau erstellen, Konflikte separat pruefen; Ledger verhindert Doppelanlage.

Nach JEDEM Apply-Batch wird lesend kontrolliert: gleicher Planhash, ausschliesslich
already_migrated/ledger_review, keine offenen self/copy/reuse/review/conflict.
Endausgabe: changed, ledger_created, Counts/Reasons, Cursor und
idempotence_verified_read_only=true. Privater Ergebnisbeleg neben dem Plan.
Abbruch waehrend Postcheck kann trotz Fehler bereits einen committed Batch
bedeuten; Originalmanifest pruefen, nicht manuell nachmigrieren.

## Separater Idempotenznachweis

```bash
php /root/run-representative-billing-migration.php --verify \
  --plan=/root/clubunio-billing-migration-20261130/plan-<32hex>.json \
  --plan-hash=<derselbe-64hex>
```

Nur DB-Lesen, kein zweites Apply. Erwartet changed=0, ledger_created=0,
idempotence_verified_read_only=true und keine offenen Aktionen/Konflikte.
Nochmals `--apply` mit demselben Plan ist ebenfalls idempotent, aber fuer den
Betriebsnachweis nicht erforderlich. Neue `--preview` zeigt den aktuellen
Gesamtbestand einschliesslich bereits migrierter und Review-Ledger.

## Aktivierung separat

Representatives bleiben waehrend Preview, Apply und Verify FALSE. Der Service
braucht nur das Schema, nicht das Flag. Solange aus, bleibt Bexio im Legacy-
Empfaengerpfad. Keine automatische Flagfreigabe durch den Runner.

Vor einer Freigabe fuer neue externe Finanzzustellung: alle aktiven legacy/Review- bzw.
ungueltigen kanonischen Empfaenger manuell. `MemberBillingRecipientService`
hat bei aktiviertem Feature fuer legacy keinen stillen Fallback; Rechnungs-
anlage kann sonst blockieren. Die DEV-Testaktivierung akzeptiert diese bewusste
Sperre, keine pauschale Zustellfreigabe. Aktuelle Legacy-Faelle fachlich aufloesen.
Bestehende Rechnungen, Snapshots und Bexio-IDs bleiben unangetastet.
Offene Bexio-Projektionen/Workqueues getrennt pruefen; keine blinde Wiederholung
oder externe Testsendung. Vor Flagwechsel erneut ParentAccess-Risikopruefung,
weil seit dem heutigen Nullbefund neue Elternlinks entstehen koennen.

Gepruefte direkte Legacy-Links bleiben nach bestehenden Zustands-/Alters-/
Proof-/Consent-Regeln erlaubt; canonical representative/source bleibt immer
streng kanonisch. Fuer andere Bestaende mit automatischen Legacy-Links ist ein
separater expliziter Access-Review/Cutover sachlich richtig, nicht aus einer
Billingkopie ableiten. Hier kein solcher Umbau und keine Rechteausweitung.

## Historische Lokale Pruefungen der Erstmigration

PHP-Lint und sichere lokale Runner-Verweigerung vor Bootstrap separat pruefen.
Fachtests: `php artisan test --filter=LegacyBillingRecipientMigrationTest --compact`.
Diese SQLite-In-Memory-Tests ersetzen nicht den noch ausstehenden nativen
Runner-Preview/Apply/Verify nach Installation durch Parent.

Aktueller lokaler Nachlauf: **17 Tests / 188 Assertions PASS**. Runner und
ignorierter Read-only-Probe PHP-Lint PASS. Lokale Preview- und Apply-Aufrufe
werden mit Exit 1 / root_linux_cli_required VOR Bootstrap abgewiesen.
Der native positive Runnerlauf ist noch offen; hier kein Apply, keine
Featureaktivierung, keine Stage-/PROD-Aenderung und kein Commit ausgefuehrt.
