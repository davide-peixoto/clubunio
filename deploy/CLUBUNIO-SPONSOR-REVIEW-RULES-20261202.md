# Sponsorstatus oder Mitgliederart: Rechnung an Mitglied

Benutzerfreigabe02.12.2026: Status **oder** Mitgliederart Sponsor verwendet
dieselbe Eigenempfaengerregel wie Firmen und Lieferanten, ohne ein Firmenfeld
oder Geburtsdatum vorauszusetzen. Bestehende manuelle Zuordnungen erhalten.

Die nativen Kataloge aller Ziele geprueft: Status Sponsor hat code legacy_3 und
legacy_id3; Mitgliederart Sponsor hat code legacy_4 und legacy_id4. Status
legacy_4 ist dagegen Verstorben und wird ausdruecklich nicht als Sponsor erkannt.
Neuere sprachunabhaengige Codes sponsor werden ebenfalls unterstuetzt. Keine
Namenssuche in Personen, keine uebernommenen DEV-IDs oder Text-Uebersetzungsregel.

Nur bisherige review-Faelle mit legacy-Rechnungsauswahl und ohne kanonische
Vertretungswahl werden gebunden migriert. Reihenfolge: archivierte Faelle
unveraendert, dann Firma/Lieferant/Sponsor vor sonstigen Inaktivitaets-/Alters-
regeln, wie bereits fuer Firmen freigegeben. Nur self, null Vertretungs-ID und
naechste Rechnungsrevision setzen; PII-freier Audit mit self_sponsor. Keine
Namen, Geburtstage, Adressen oder E-Mails ergaenzen und keine Statusaenderung.
Anmeldungen, kanonische/manuale Wahl, Vertreter, Kontakte und Journal erhalten.

Normale Rechnungsempfaengeranzeige und Identitaet behandeln bestehende
Sponsoren ebenfalls als Eigenempfaenger, auch bei fehlendem Geburtsdatum.
Gueltige Zustellungsdaten bleiben fuer Versand erforderlich. Keine Konten,
Logins, Bexio-/Mail-/Pushauftraege oder echte Zahlungen.

## Auslieferung und Pruefungen

Fuenf-Dateien-Delta auf DEV, Stage und PROD, native Quellhashes vorab geprueft,
private Vorher-Sicherung und Dateirueckweg. Env, DB-Env, Configcache und
Dependency-Lock unveraendert; keine DDL. Vor Bestandsapply je Instanz frisches,
verschluesseltes Vollbackup entschluesselt und real isoliert wiederhergestellt.
CLI-Vorschau mit aktuellen Quellen, Katalog, Actor, Mandant, Datum und Revision
gebunden; --apply --plan-hash verweigert veraltete Vorschauen. Keine Ueberschreibung
zwischenzeitlicher manueller Aenderungen und anschliessender Idempotenzcheck.

121 gezielte Tests/705 Assertions erfolgreich, einschliesslich beider
Sponsorwege, normaler Selbstempfaengeroption und negativer Abgrenzung von
Verstorben. Native je44 Rollbackchecks mit Supplier-/Sponsor-/Elternfaellen,
DE/EN-Renders, Rechteentzug und null HTTP-Aufrufen. DE/EN3076 Schluessel sowie
identische PHP-Katalogschluessel geprueft. Keine synthetischen Daten belassen.

Sicherungen und private Vorschauen unter /root/clubunio-releases/
sponsor-review-data-{dev,stage,prod}-ZEITSTEMPEL. Rueckweg ausschliesslich
objektbezogen anhand der alten drei Rechnungsfelder und aktueller Revision;
keine globale Datenbankruecknahme ueber neuere Handarbeit. Quellen aus jeweiliger
sponsor-review-rules-Sicherung, danach Route-/Viewcache und FPM.
Evidenz: deploy/evidence/sponsor-review-rules-20261202; nur Aggregate und Hashes.


## Angewandt und nachkontrolliert

Je39 zusaetzliche Sponsorfaelle auf DEV4, Stage1, Stage3 und PROD12 auf self
zugeordnet. Anschliessend0 weitere anwendbare Firmen-/Lieferanten-/Sponsor-/
Erwachsenen-Aenderungen. Inaktive, Adress-/Altersluecken und Journal unveraendert.
Aktuelle Arbeitsliste: DEV50 Mitgliederfaelle/0 Anmeldungen, Stage3:47/2,
PROD47/1 offen. PROD somit86→47 offene Mitgliederfaelle.

Frische Vollsicherungen und Restorepruefungen unter
sponsor-review-data-dev-1796211562086943443,
sponsor-review-data-stage-1796211598631810851,
sponsor-review-data-prod-1796211629633182349 im genannten privaten Releaseordner.
Keine persoenliche Browser-Schreibabnahme dieses Nachlaufs behauptet.
