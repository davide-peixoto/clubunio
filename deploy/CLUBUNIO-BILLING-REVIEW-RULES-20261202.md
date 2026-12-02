# Freigegebene Regeln fuer offene Mitglieder-Migrationsfaelle

Benutzerfreigabe02.12.2026: Firmen sind Sponsoren/Lieferanten, Rechnung an Mitglied;
volljaehrige Mitglieder grundsaetzlich Rechnung an Mitglied. Fehlende Bestands-
daten jetzt nicht erfinden oder erzwingen. Fokus auf aktuelle Mitglieder;
Ausgetretene/Verstorbene bei Wiederanmeldung ueber das aktuelle Formular erfassen.

## Abgrenzung und Anwendung

Einmaliger, expliziter Lauf nur fuer urspruenglich als review journalisierte
Mitglieder mit weiterhin legacy-Auswahl und ohne kanonische Vertretungswahl.
Bereits manuell oder zuvor eindeutig kanonisch zugeordnete Mitglieder bleiben
unveraendert. Keine Aenderung der Anmeldungsdaten oder deren strikter Validierung.

- Nicht archivierte Firmen mit nichtleerem company: self, auch wenn Geburtsdatum,
  E-Mail oder Adresse fehlen. Firmenregel greift auch bei beendeter Mitgliedschaft.
- Andere archivierte/beendete Mitglieder oder Austrittsdatum bis einschliesslich
  heute: nicht aendern, aus der offenen Nacharbeit ausblenden.
- Andere aktuelle Personen mit belegbarem, nicht zukuenftigem Geburtstag und
  Volljaehrigkeit ab18: self, auch bei unvollstaendigen Kontaktdaten.
- Aktuelle Minderjaehrige sowie unklarer Geburtstag: weiter manuell pruefen.
  Kein Rueckschluss von Namen, Mannschaft oder Sponsorrolle auf das Alter.

Bestehende ends_membership-Semantik und Austrittsdatum bestimmen den aktuellen
Mitgliederumfang wie MemberAccessService. Keine Umdeutung von Lookup-IDs und
keine Statusaenderung. Exakter18. Geburtstag und Schalttage wie bestehender
Vertretervertrag (addYearsNoOverflow). Alte Adressen bleiben unbearbeitet.

Nur billing_recipient_mode=self, billing_representative_id=null und erhoehte
billing_recipient_revision werden geschrieben, mit PII-freiem Objektaudit und
Regelbezeichnung. Kontakte, Geburtstage, Firmen, Adressen, Originalangaben,
Rechte und unveraenderliches Migrationsjournal bleiben erhalten. Keine
Bexio-/Mail-/Pushauftraege, keine echten Zahlungen. Eine Auswahl ist kein Nachweis
vollstaendiger Zustellungsdaten: regulaere Versand-/Rechnungsvalidierungen bleiben
wirksam; neue/veraenderte Daten und Wiederanmeldungen nutzen bestehende Formulare.

## Sicherung und konkurrierende Bearbeitung

CLI clubunio:apply-billing-review-rules TENANT ACTOR zunaechst als Vorschau.
--apply --plan-hash bindet aktuellen Mandanten, berechtigten Actor, Datum,
Quellen, Revisionen, Statuskatalog und Aggregate. Tenant-/Mitgliedslocks und
erneute Berechtigung am Transaktionsende; geaenderte Vorschau wird abgelehnt.
Keine automatischen Ueberschreibungen waehrend der manuellen Nacharbeit.

Vor echtem Bestandsapply pro Instanz frisches Vollbackup verschluesselt,
entschluesselt und real in isolierter Datenbank wiederhergestellt. Testdatenbank
anschliessend entfernt. Rootgeschuetzte Belege unter
/root/clubunio-releases/billing-rules-data-{dev,stage,prod}-ZEITSTEMPEL.
Kein Schemawechsel. Rueckweg objektbezogen anhand der gesicherten drei Felder
und Revisionen; spaetere manuelle Arbeit niemals durch globales Restore ersetzen.

## Arbeitsliste und Tests

Offen zeigt nur aktuelle Mitglieder mit offener legacy-Auswahl. Nicht mehr aktiv
ist ein eigener Filter; Zuordnung erfasst bleibt separat. Anmeldungen unveraendert.
DE/EN-Regelhinweis erlaeutert die bewusst erhaltenen Datenluecken.

117 gezielte Tests/684 Assertions, DE/EN3076 Schluessel und neue identische
Katalogschluessel geprueft. Native je25 Rollbackchecks auf DEV/Stage/PROD:
Firmen, Erwachsene mit fehlender E-Mail, bewahrtes Journal, Inaktivitaet,
Idempotenz, DE/EN-Render, Suche und Rechteentzug. Hashgebundene Auslieferung
von8 Dateien, vorherige native Quellen und Runtimekonfiguration geschuetzt.
Echte Anwendungszaehler folgen aus Apply und lesender Nachkontrolle.


## Tatsaechlich angewandt und nachkontrolliert

| Ziel | Firmen → self | Erwachsene → self | Unveraenderte inaktive legacy-Faelle | Weiter manuell aktive Faelle |
| --- | ---: | ---: | ---: | ---: |
| DEV4 |66|71|803|99|
| Stage1 |66|70|803|96|
| Stage3 |66|70|803|95|
| PROD12 |66|70|803|97|

Jeweilige Nachkontrolle:0 weitere Firmen-/Erwachsenen-Aenderungen, keine
Journalumschreibung, keine externen Auftraege. Stage2 leer und unveraendert.
PROD offene Liste1036→97. Aktuelle Listenstaende: DEV99 offen/152 zugeordnet/
820 nicht mehr aktiv; Stage3:95/119/820; PROD97/119/820.17 der Firmen sind
selbst inaktiv und deshalb nach ihrer ausdruecklichen self-Zuordnung im Filter
Nicht mehr aktiv; die beiden Tabellen verwenden unterschiedliche, dokumentierte
Gruppierungen und sind nicht additiv zu mischen. Anmeldungen unveraendert:
DEV0, Stage3:25, PROD22 offen. Keine fachliche Annahme von Anmeldungen.

Frische verschluesselte Backups und echte Wiederherstellungspruefungen:
DEV billing-rules-data-dev-1796209672433258021,
Stage billing-rules-data-stage-1796209742408139697,
PROD billing-rules-data-prod-1796209808281884939 unter /root/clubunio-releases.
Evidenz: deploy/evidence/billing-review-rules-20261202; nur Aggregate und
technische Hashes, keine einzelnen Kontakte oder Plan-HMACs.


## Freigegebener Nachlauf: Eltern und Lieferanten (02.12.2026)

Status/Art Lieferant jetzt ebenfalls wie Firma, ohne Firmenfeld vorauszusetzen.
Vorhandene Mutter-/Vaterkontakte und bisheriges Rechnung an uebernehmen;
explizit freigegebener Fallback Vater vor Mutter. Neue Anmeldungsformulare aus
Legacy-Daten schreibfrei vorbelegt, gespeicherte kanonische Wahl erhalten.
PROD jetzt86 offene Mitgliederfaelle und1 Anmeldung. Aeltere97-/22-Zaehler
oben sind historische Staende. [Vertrag und Auslieferung](CLUBUNIO-PARENT-RECIPIENT-RULES-20261202.md).


Nachlauf02.12.2026: Status oder Mitgliederart Sponsor ausdruecklich wie Firmen/
Lieferanten freigegeben und auf DEV/Stage/PROD angewandt. Je39 weitere Zuordnungen,
PROD jetzt47 offene Mitgliederfaelle und1 Anmeldung. Fruehere86 sind historisch.
[Nachweis und Rueckweg](CLUBUNIO-SPONSOR-REVIEW-RULES-20261202.md).
