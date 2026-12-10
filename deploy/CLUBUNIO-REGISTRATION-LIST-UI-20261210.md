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

Vorbereitet: Offline-Regression fuer Aktionsinventar, Gruppen-/Einzelrechte,
destruktive Bestaetigungen, geschlossene/offene Aufnahme und mandantenbezogene
DE/EN-Lookup-Zaehler. Native Kopie-, Browser- und Releasebelege werden nach Ausfuehrung
ergaenzt. Vor jedem Push vollstaendige isolierte Tests und danach GitHub-Checks.
