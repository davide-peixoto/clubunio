# Mitgliederanmeldungen: kompakte Aktionen und Prozessfilter

## Bedienvertrag

- Pro Zeile nur Aufnahme ansehen/bearbeiten und Weitere Aktionen (Drei-Punkte-Menue).
- Vorname/Nachname oeffnen die bestehende Detail-Lightbox.
- Menue mit getrennten Abschnitten fuer Stammdaten, Aufnahmeschritte, App-/Statuszugang,
  Kommunikation, Dokumente und destruktive Aktionen. Keine Symbolleiste je Zeile.
- Nur Anmeldung erfassen bleibt als farbiger Hauptbutton. Oeffentliches Formular ist
  ein dezenter Link, Aufnahmeprozess/Eintrittsbeitraege liegen unter Einstellungen.
- Bestehende Anmeldestatus-Reiter bleiben erhalten. Aufnahmeschritt und Lizenzstatus
  sind getrennte sichtbare Filter mit mandantenbezogenen Gesamtzahlen je Lookup-Wert.
  Die Zahlen sind Vereinstotale, keine Behauptung einer such-/reiterabhaengigen Teilmenge.
- Aktive Lookups auch bei null Treffern anzeigen; deaktivierte, noch verwendete Werte
  bleiben filterbar. DE/EN-Namen verwenden die gepflegten Varianten mit DE-Fallback.
- Filter und Suche behalten ihre vorhandene Sitzungs-Persistenz und kombinieren sich
  weiterhin mit Anmeldestatus, Mannschaft/Saison und Sortierung.

## Rechte und Migrationsgrenzen

Alle bisherigen Action-Instanzen, Namen, Callbacks und Services werden wiederverwendet.
Auch die Sichtbarkeitsbedingung der bisherigen Aufnahmeschritt-Gruppe bleibt erhalten;
blosses Verschieben in ein anderes Menue darf sie nicht umgehen. Die serverseitigen
Mutations-/Revisionspruefungen bleiben unveraendert. Destruktive Aktionen erhalten eine
explizite Bestaetigung. Keine neue Berechtigung oder Rolle.

Keine DDL und keine Datenmigration. Insbesondere kein Anmeldestatus-Backfill,
keine Aktivierung, Kontoanlage, Einladung, E-Mail, Push oder Bexio-Operation. Die
bestehenden fachlichen Abschluesse und Versandsperren bleiben unveraendert.

## Releaseverfahren und Rueckweg

`tools/registration-list-ui-release.py` inventarisiert genau die Resource und zwei
neue PHP-Sprachkataloge. Native Unterschiede werden per Dreiwege-Merge erhalten;
Konfiguration, Provider, Middleware und private Dateien werden nicht ersetzt.
`deploy/registration-list-ui/owner.py` sichert/entschluesselt eine frische DB-Kopie,
restauriert die bestehenden Grants und vergleicht Alt-/Neu-Sichtbarkeit fuer die
vorhandenen Rollen. Fachabnahme erfolgt mit echten nativen App-Rechten ausschliesslich
lesend auf der isolierten Kopie. Alle Tabellenfingerprints muessen identisch bleiben.

PROD ausschliesslich mit neuem inspect/seal/apply des verbindlichen Import-Releasegates.
Kein Live-Delta. Dateipromotion atomar mit erhaltenen Eigentuemer-/Mode-/POSIX-ACLs;
private Konfiguration und App-Bootstrap als tatsaechlicher App-Benutzer nachpruefen.
Vorherbilder im privaten Releaseverzeichnis. Automatische gezielte Ruecknahme bei
Installationsfehler nur, solange keine konkurrierende Dateiaenderung vorliegt;
nach abgeschlossener PROD-Promotion Rueckweg erneut durch das Releasegate pruefen.

## Abnahme

17 gezielte Offline-Regressionen/232 Assertions bestanden: Aktionsinventar,
Gruppen-/Einzelrechte, Bestaetigungen, geschlossene/offene Aufnahme, Namensklick
auf `mountTableAction('view', id)` und mandantenbezogene DE/EN-Lookup-Zaehler.
Auch eine fehlerhaft vereinsuebergreifend referenzierte Prozesszeile wird beim
Zaehlen nicht uebernommen.17 Schutztests fuer das PROD-Releasegate bestanden.

DEV und Stage: je75 native Checks,358/361 Tabellenfingerprints unveraendert.
Alt-/Neu-Vergleich aller sichtbaren Aktionsnamen je vorhandener Rolle und Zeile;
auf DEV einschliesslich Trainer/technischer Leitung und Mitglied/Eltern.
Alle drei Instanzen tragen denselben Resource-Hash
`74ccc4c6ab17807b31fd0136c0f012b05f429a0b111c120cca3285e0960e31c8`.
PROD74 native Kopiechecks und362 unveraenderte Tabellen, einschliesslich
Alt-/Neu-Sichtbarkeit fuer die vorhandenen Admin-/Trainerkonten.

PROD-Release `289721409c9249e8b90a24b2c8b37e2f`, UI-Quelle `d673d2aa`:
inspect auf frischer Kopie, identisches Schema vor/nach Kandidat und anschliessend
versiegeltes apply.285 native Erhaltungschecks, Kopiemerge0/0/0Konflikte und
Wiederholung0Writes. Schema-SHA256
`2b17f9e420616e62670e71ccde40970255fed74ed25fdc6ed698c7810c0054cf`.
Kein Live-Delta und kein Neustart des beendeten Importers. Releasebeleg ist an
die tatsaechlichen drei Datei-Hashes und die geprueften Owner-Kommandos gebunden.

`tools/verify-registration-list-ui-release.py`: alle UI-Hashes und Lesezugriffe
als jeweiliger App-Benutzer korrekt, alle geschuetzten Konfigurationshashes
erhalten. DEV/Stage/PROD und my.svsissach.ch `/up`200, unangemeldete
`/registrations`-Aufrufe302. Keine uebrigen UI-Kopie-DBs oder Gate-Cleanup-Reste.
Vollstaendiger nativer Bootstrap mit PDO-Datenbankpruefung als App-Benutzer
bestanden. Dies ist keine Behauptung einer persoenlichen Browseranmeldung.

Vorpruefungen stoppten sicher bei unlesbaren Kopierechten bzw. zwischenzeitlich
geaenderter geschuetzter PROD-Konfiguration. Die parallel freigegebenen
PROD-Teststart-/Kontoeinstellungen werden nicht zurueckgesetzt; erneute native
Kopiepruefung erfolgt gegen den aktuellen Iststand. Belegte cycle.lock wurde nie
geloescht/umgangen. Auf DEV drei zuvor unlesbare root-eigene Quellpfade gezielt
fuer die vorgesehene App-Gruppe lesbar gemacht; kein allgemeiner ACL-/Rechtewechsel.
Alle fehlgeschlagenen Dateipromotionsversuche nahmen ihre Aenderungen zurueck.

Browser: Stage verlangt eine erneute Anmeldung; Desktop-/Mobile-Sichtpruefung
bleibt bis zur Rueckgabe der angemeldeten Sitzung ausdruecklich offen. Technische
Responsive-Definition1/2/4Filterspalten, DE/EN-Labels und Menuekonfiguration sind
geprueft, aber kein Ersatz fuer die visuelle Abnahme. Kein echter Versand.

Vor jedem Push vollstaendige isolierte Tests und danach neue GitHub-Checks.
Sanitisierte technische Belege: `deploy/evidence/registration-list-ui-20261210/`.
