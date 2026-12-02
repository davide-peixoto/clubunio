# Anmeldungen: Originalzuordnungen wiederhergestellt

Stand: 02.12.2026. Folgepaket zum Bearbeitungsdialog. Die vorherige Aussage,
die 22 offenen Anmeldungen muessten manuell neu ausgewaehlt werden, ist ueberholt.

## Ursache und belegte Quelle

Die Werte waren nicht geloescht: Im verschluesselten `applicant_encrypted`
standen weiterhin die IDs des urspruenglichen ClubUnio-Katalogs. Der separate
`SvsDeltaImporter` setzt relationale Fremdschluessel und andere Snapshots um,
behandelt diesen Anmelde-Payload jedoch als undurchsichtigen verschluesselten Wert.
Dadurch wurden die eingebetteten Lookup-IDs bei der nativen Uebernahme nicht neu
zugeordnet. Die letzte UI-Korrektur zeigte deshalb leere Pflichtfelder mit Hinweis.

Eine vorhandene ClubUnio-Sicherung `clubunio_stage_refresh_20261110`, Mandant1,
enthaelt die Originalkataloge:250 Laender,3 Geschlechter,3 alte Rechnungsempfaenger.
Nur IDs, Codes und bei Laendern ISO3 wurden rein lesend exportiert. Kein Zugriff
auf ein laufendes PHPMaker-System, kein erneuter Import und kein DB-Refresh.

Quellkatalog-SHA256:
`bb905392d44b8a9e17f2c6011ce853b206b9403a40b87127b30c3785d6d6a2f4`.

## Reparaturregeln

- Ausschliesslich bereits migrierte Anmeldungen mit `legacy_id` in den bekannten
  SV-Sissach-Mandanten betrachtet. Neue Anmeldungen bleiben unberuehrt.
- Bereits im eigenen Zielkatalog gueltige Auswahl erhalten, insbesondere
  manuelle Korrekturen. Keine Neubelegung aus Adresse, Name oder Staatsgebiet.
- Fehlende Referenz ueber Original-ID und Originalcode, bei Laendern zusaetzlich
  ISO3, eindeutig im eigenen Zielkatalog aufloesen. Kein numerischer ID-Offset.
- Fehlende oder mehrdeutige Belege brechen den ganzen Vorgang ab.
- Nur `country_id`, `nationality_id`, `gender_id`, `billing_recipient_id`
  innerhalb des Payloads ersetzt. Freitexte, Vertretungen und die neue Auswahl
  `billing_recipient_key` unveraendert. Keine Neunominierung eines Empfaengers.
- Status, Mitgliedszuordnung, Teams und Dokumente bleiben unveraendert.
  Auch akzeptierte Aufnahmebelege erhalten semantisch dieselben, nun gueltigen
  Referenzen; ihre fachliche Bearbeitung bleibt im UI gesperrt.
- Revision je korrigierter Anmeldung erhoeht, bestehender Aenderungsverlauf
  mit `embedded_lookup_reference_repair` und alten/neuen Referenz-IDs ergaenzt.
  Keine Benutzerrechte, Logins, Nachrichten oder Bexio-Prozesse ausgeloest.

## Ergebnis

| Instanz / Mandant | Geprueft | Korrigiert |
|---|---:|---:|
| DEV / SV Sissach | 69 | 0, bereits gueltig |
| Stage / SV Sissach | 81 | 0, bereits gueltig |
| Stage / SV Sissach Refresh | 81 | 81 |
| PROD / SV Sissach | 95 | 95 |

Je betroffener Anmeldung vier Referenzen korrigiert, je eine Auditzeile.
Erneute Vorschau auf Stage und PROD:0 weitere Aenderungen erforderlich.
Die 22 offenen PROD-Anmeldungen sind darin enthalten; eine manuelle
Neuerfassung dieser Lookupwerte ist nicht mehr notwendig. Andere fachliche
Prueffaelle der Vertretungs-/Rechnungsempfaengermigration bleiben getrennt.

Angemeldeter Chrome auf PROD: frischer Bearbeitungsdialog der zuvor geprueften
Anmeldung zeigt Land, Nationalitaet und Geschlecht wieder als Namen; kein
Alt-ID-Hinweis. Nur Abbrechen, keine Formulardaten im Browser gespeichert.
Ein bereits vorher geoeffneter Dialog hat eine alte Revision und muss neu
geoeffnet werden. Die bestehende Versionspruefung verhindert ein Ueberschreiben.

## Werkzeuge, Tests und Sicherungen

`RegistrationLookupReferences` ist die geteilte reine ID-Umsetzung.
`deploy/repair-registration-lookups.php` prueft Ziel, eigenen Update-Actor,
Quellhash, Vorschauhash und Revision/Payload. Tenant- und Zeilensperren,
Transaktion, verschluesselte Sicherung mit Readback vor dem ersten Schreiben.

Auf Stage und PROD wurde zuerst die Reparatur innerhalb einer Transaktion
geprobt, die genaue verschluesselte Sicherung zurueckgespielt und der
identische Vorzustand nachgewiesen; anschliessend vollstaendiger Rollback.
Erst danach die geprueften Plaene angewandt.49 lokale Tests/340 Assertions
(acht neue reine Referenztests und41 bestehende Formtests), DE/EN3078 Keys gruen.

Private Sicherungen unter
`/root/clubunio-releases/registration-lookup-recovery-20261202/`:
`stage-apply-before.enc`, `prod-apply-before.enc`, beide zuvor geprobten
`*-test-before.enc` und der reine Quellkatalog `source.json`. Nicht im Git.
Rueckweg: Ziel und zwischenzeitliche Revisionen pruefen, Backup mit dem eigenen
Instanzschluessel entschluesseln und nur diese Payload-/Revisions-/Zeitwerte
wiederherstellen. Manuelle Folgeaenderungen nicht ueberschreiben. Audit erhalten
und Ruecknahme protokollieren. Keine DDL und kein Gesamt-DB-Restore erforderlich.

## Noch separat freizugeben: Import-Release

`deploy/prepare-registration-import-rebase.py` erstellt aus dem gepinnten
separaten Importer einen PHP-Lint-geprueften Kandidaten, der die vier eingebetteten
IDs vor der Zielverschluesselung ueber die vorhandene native Referenzmap umsetzt.
Der bisherige HMAC des Quell-Payloads bleibt fuer den Feldmerge erhalten:
unveraenderte Quelldaten duerfen keine Schein-Konflikte oder Ueberschreibungen
lokaler Aenderungen ausloesen. Die neue Referenzklasse muss mit ausgeliefert werden.

Kandidat auf dem VPS im privaten Sicherungsverzeichnis:
`SvsDeltaImporter.candidate.php`. **Nicht aktiviert:** laufender Importcode,
Releasepins und Aktivierung unveraendert. Vor dem naechsten Import-Release die
bestehende isolierte Gesamtrehearsal und Freigabe einschliesslich neuer Anmeldungen,
Delta-Wiederholung, Quell-/Zielschluesseln und lokaler Aenderungen durchlaufen.
Die Datenreparatur dieses Pakets ersetzt diese Betriebsfreigabe nicht.
