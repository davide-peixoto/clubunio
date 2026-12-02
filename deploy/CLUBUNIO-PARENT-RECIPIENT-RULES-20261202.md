# Elternkontakte, Rechnungsvorbelegung und Lieferanten

Benutzerfreigaben02.12.2026: vorhandene Mutter-/Vaterdaten bei Anmeldungen
**und** Mitgliedern uebernehmen; bisheriges Rechnung an als Vorbelegung,
sonst Vater, dann Mutter. Status Lieferant **oder** Mitgliederart Lieferant
verwendet dieselbe Eigenempfaengerregel wie Firmen, auch ohne Firmenfeld.

## Mutter-/Vaterdaten und Rechnungsauswahl

Anmeldungen: bereits manuell/kanonisch gespeicherte representatives bleiben
unveraendert. Legacy-Daten werden beim Oeffnen des Formulars rein lesend in
Vertreterzeilen vorbereitet. Beim gebundenen Bestandslauf verschluesselt speichern,
Revision erhoehen und Metadaten auditieren. Keine Annahme der Anmeldung, kein
Mitglied oder Konto erzeugt. Angenommene/abgelehnte Anmeldungen unveraendert.

Reihenfolge: vorhandene kanonische Auswahl erhalten; sonst gueltige, native
alte Rechnungsauswahl verwenden. Ist diese nicht zuordenbar/nutzbar, zuerst
Vater mit Name und gueltiger E-Mail, danach Mutter. Kein Fallback auf den ersten
beliebigen Kontakt und keine Vermutung ueber fremde Lookup-IDs. Minderjaehrige
bekommen keine unzulaessige Eigenempfaengerwahl. Unvollstaendige oder ungueltige
Elternangaben bleiben zur Pruefung; Freitexte und AHV werden nicht ersetzt.

Mitglieder: nur aktuelle urspruengliche Reviewfaelle mit weiterhin legacy-
Auswahl und ohne bereits erfasste kanonische Vertretung. Beide vorhandenen,
valide erfassbaren Elternkontakte uebernehmen, die ausdrueckliche alte Auswahl
oder den neuen Fallback verwenden. Bereits begonnene manuelle Vertretungsarbeit
wird nicht dupliziert/ueberschrieben. Unklare Geburtstage werden nicht erfunden.
Firmen-/Erwachsenen-/Lieferantenregel wird vor dem Elternlauf angewandt.

Neue Mitgliedsvertretungen: is_legal=true, approved mit berechtigtem
Verwaltungsactor, login_enabled=false, login_email=null und **alle** right_*
Spalten false. Keine Accountlinks, Logins, Einwilligungen oder Providerauftraege.
Originale Mutter-/Vaterfelder bleiben erhalten; Migrationsjournal unveraendert.
PII-freier Objektaudit fuer Kontakte, Vertretungen und neue Rechnungsauswahl.

## Lieferanten ueber Status oder Mitgliederart

Native Status- und Mitgliederartkataloge pro Mandant geprueft: jeweils
legacy_6 mit legacy_id6 bezeichnet Lieferant. Kein Namensabgleich mit Personen,
keine pauschale numerische Lookup-ID und keine Umdeutung von Sponsor zu Lieferant.
Supplier-Code wird ebenfalls unterstuetzt. Status **oder** Art genuegt.
Weiterhin nur offene Reviewfaelle; bereits gespeicherte manuelle Wahl bleibt
bestehen. Drei zusaetzliche offene Lieferantenfaelle je Datenbestand gefunden.

Die regulaere Rechnungsempfaengeranzeige/-Identitaet beruecksichtigt diese
Lieferantenzuordnung auch bei fehlendem oder sachfremdem Geburtsdatum. Firmen
haben ebenfalls Vorrang vor einem sachfremden Geburtstag. Gueltige Zustellungs-
daten fuer Versand bleiben erforderlich; keine Adresse oder E-Mail erfunden.

## Tests, Sicherung und Auslieferung

120 gezielte Tests/699 Assertions erfolgreich: alte Auswahl, Vater-/Mutter-
Fallback, manuelle Wahl, kanonisch leere Listen, schreibfreie Formularvorbereitung,
Lieferant ueber beide Lookupwege, Selbstempfaengeroption und vorige Regeln.
DE/EN3076 Katalogschluessel sowie identische ergaenzte PHP-Kataloge geprueft.
Native je40 Rollbackchecks auf DEV/Stage/PROD einschliesslich echter SQL-
Kontaktanlage, beider Rechnungspraeferenzen, null Login-/Zugriffsrechte,
Idempotenz, DE/EN-Render und Rechteentzug. Keine synthetischen Daten belassen.

Acht-Dateien-Paket plus gezielter Drei-Dateien-Nachlauf fuer Lieferantenanzeige:
Quellhashes und native Varianten geprueft, private Vorher-Sicherungen und
Dateirueckweg. Env, DB-Env, Configcache und Dependency-Lock unveraendert.
Keine DDL oder Datenbankauffrischung. Vor echtem Apply je Ziel frisches,
verschluesseltes Vollbackup gelesen und real isoliert wiederhergestellt.

CLIs: clubunio:apply-billing-review-rules, clubunio:migrate-member-parent-reviews,
clubunio:migrate-registration-representatives. Zuerst Vorschau, anschliessend
--apply --plan-hash=... mit Quellen, Revisionen, Katalog, Actor, Mandant und
Datum gebunden. Tenant-/Mitglieds-/Anmeldesperren und erneute Berechtigung;
zwischenzeitliche manuelle Aenderungen brechen eine veraltete Vorschau ab.

Rueckweg fuer Quellen aus rootgeschuetzter parent-recipient-rules-Sicherung,
anschliessend Route-/Viewcache und FPM. Datenrueckweg nur objektbezogen mit
Revisionen und aktuellen Bezugen; kein globaler Restore ueber spaetere Handarbeit.
Neue Kontakte/Vertretungen nicht loeschen, wenn sie inzwischen fachlich verwendet
werden. Backups/Einzelplaene bleiben unter /root/clubunio-releases/
parent-recipient-data-{dev,stage,prod}-ZEITSTEMPEL. Belege in
 deploy/evidence/parent-recipient-rules-20261202 enthalten nur Aggregate/Hashes.


## Angewandte Bestandszahlen

| Ziel | Zusaetzliche Lieferanten self | Mitglieder ueber Eltern zugeordnet | Elternkontakte angelegt | Anmeldungen konvertiert | Mitglieder / Anmeldungen noch offen |
| --- | ---: | ---: | ---: | ---: | --- |
| DEV4 |3|7|13|0 (14 schon kanonisch)|89 /0|
| Stage1 |3|7|13|1 (24 schon kanonisch)|86 /0|
| Stage3 |3|6|11|23|86 /2|
| PROD12 |3|8|15|21|86 /1|

Alle angewandten Laeufe anschliessend idempotent geprueft: keine weiteren
Lieferanten-/Eltern-/Anmeldungsaktionen. Bestehende kanonische Auswahl erhalten;
keine Loginrechte oder externen Auftraege. Alte Rechnungsempfaenger-IDs und
Mutter-/Vaterfelder bleiben als Originalwerte erhalten. Verbliebene Faelle
haben nicht ausreichend nutzbare Eltern-/Alters-/Stammdaten; nicht pauschal
annehmen, dass jeder offene Datensatz zwei vollstaendige Elternkontakte besitzt.

Frische Sicherungen und erfolgreiche Restorepruefungen:
DEV parent-recipient-data-dev-1796210675727268901,
Stage parent-recipient-data-stage-1796210904208111281,
PROD parent-recipient-data-prod-1796210968590638342.
Datenbelege und lesender Listenstand im genannten Evidenzordner. Keine
persoenliche Browser-Schreibabnahme fuer dieses neue Nachlaufpaket behauptet.


Nachlauf02.12.2026: Status oder Mitgliederart Sponsor ausdruecklich wie Firmen/
Lieferanten freigegeben und auf DEV/Stage/PROD angewandt. Je39 weitere Zuordnungen,
PROD jetzt47 offene Mitgliederfaelle und1 Anmeldung. Fruehere86 sind historisch.
[Nachweis und Rueckweg](CLUBUNIO-SPONSOR-REVIEW-RULES-20261202.md).
