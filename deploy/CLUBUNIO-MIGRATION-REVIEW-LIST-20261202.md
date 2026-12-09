# Arbeitsliste fuer Migrationsfaelle

Benutzerauftrag02.12.2026: zuerst eine bearbeitbare Liste bereitstellen, damit
die fachliche Nacharbeit parallel erfolgen kann. Die bisherige Browserabnahme
wurde vom Benutzer bestaetigt; das ist keine vorgaengige Abnahme dieser neuen Liste.

## Bedienung

Mein Arbeitsbereich → Migrationsfaelle (/migration-reviews). Bereiche Mitglieder
und Anmeldungen, Status Offen/Zuordnung erfasst, Namens-/ID-Suche, Pruefgrundfilter
und50 Faelle pro Seite. Zugriff nur mit aktuellem Lese- und Bearbeitungsrecht
fuer den betreffenden Bereich, aktiviertem Vertretermodul und aktivem Vereins-
kontext. Entzogene Berechtigungen greifen auch bei bereits geoeffneter Seite.
Bisherige Mutter-/Vaterkontakte koennen als Referenz aufgeklappt werden.

Dossier bearbeiten oeffnet das bestehende Mitgliederdossier in einem neuen Tab:
gesetzliche Vertretungen pruefen/erfassen und den Rechnungsempfaenger ausdruecklich
waehlen. Anmeldeformular bearbeiten oeffnet direkt den bestehenden Formular-
Dialog, mit allen Status-/Mannschaftsfiltern zurueckgesetzt, damit ein zuvor
gefilterter Listenzustand die gewaehlte Anmeldung nicht versteckt. Die gefilterte
Migrationsliste bleibt im Ausgangstab erhalten. Nach Speichern Liste aktualisieren.
Keine automatische Annahme, kein Login oder zusaetzliches Rechnungszugriffsrecht.

## Aktueller statt eingefrorener Bearbeitungsstand

Die Liste liest das bestehende Reviewjournal und den aktuellen Mitglieder-
Rechnungsempfaengermodus. Bereits manuell kanonisch zugeordnete Mitglieder
verschwinden aus Offen und erscheinen unter Zuordnung erfasst. Das unveraenderliche
Migrationsjournal wird weder umgeschrieben noch erneut angewandt. Spaetere
allgemeine Adress-/Berechtigungsfragen sind keine erneute Bestandsmigration.
Archivierte Mitglieder werden in dieser Arbeitsliste nicht erneut angeboten.

Anmeldungen: verschluesselte Reviewmarker nur innerhalb des aktuellen Vereins
und fuer aktive, noch nicht angenommene/abgelehnte Anmeldungen lesen. Ein gueltiges
manuelles Formularspeichern markiert den vorhandenen Prueffall mit resolved,
behaelt die geschuetzte AHV und vergibt keine Mitgliedschaft. Vor Einfuehrung
dieser Markererhaltung bereits korrigierte Formulare ohne Marker bleiben erledigt
und werden nicht anhand vermuteter Herkunft wieder in die Liste eingefuegt.
Keine entschluesselten Formulare oder Kontaktdaten im Livewire-Komponentenstatus,
in URLs, Logs, Buildartefakten oder technischen Evidenzdateien.

## Auslieferung und Pruefungen

DEV zuerst, anschliessend Stage und PROD: je10 gezielt zusammengefuehrte
Quelldateien mit Hashpins, privater Vorher-Sicherung und automatischem Dateirueckweg.
Native Provider-/Navigationsvarianten erhalten, neue Seite additiv registriert.
Keine DDL, kein Datenbankrefresh und kein erneuter Bestandslauf. Env,
DB-Env, Konfigurationscache und Composer-Lock byteweise/normiert unveraendert
geprueft; Route-/Viewcache erneuert und FPM sanft geladen.

115 gezielte Tests/665 Assertions gruen, darunter Mandantentrennung,
Filterliteral/Wildcards, manuelle Mitgliederkorrektur, ausgeschlossene historische
Anmeldungen, Markeraufloesung durch echten Formulardienst, sensible Originale
und Rechteentzug. Beide neuen Sprachkataloge besitzen dieselben Schluessel;
bestehender DE/EN-Katalog3076 Schluessel und Platzhalter geprueft.
Native je16 Checks: PostgreSQL-Suche, beide Bearbeitungsstaende, unveraendertes
Journal, Anmeldungsfilter, vier DE/EN-Renders, Rechteentzug und null HTTP-Aufrufe;
alle synthetischen Daten vollstaendig zurueckgerollt. Keine fachliche Korrektur
echter Mitglieder oder Anmeldungen durch Tests oder Installation.

Rein lesender Stand bei Bereitstellung:

| Instanz/Mandant | Mitglieder offen | Mitglieder zugeordnet | Anmeldungen offen |
| --- | ---: | ---: | ---: |
| DEV4 |1039|32|0|
| Stage3 |1034|0|25|
| PROD12 |1036|0|22|

Diese Zahlen sind eine Momentaufnahme; die Liste liest bei Aktualisierung
aktuelle Daten. Keine privaten Namen oder Kontakte im Nachweis.
Belege: deploy/evidence/migration-review-list-20261202. Neue Listenoberflaeche
nativ gerendert; keine persoenliche Browser-/Formular-Schreibabnahme behauptet.

Rueckweg: Quellen aus der jeweiligen rootgeschuetzten Sicherung unter
/root/clubunio-releases/migration-review-list-{dev,stage,prod}-ZEITSTEMPEL
wiederherstellen, neue Dateien gezielt entfernen, Route-/Viewcache erneuern und
FPM laden. Kein DB-Restore: manuelle Facharbeit bleibt bestehen. Bereits durch
Formularspeichern erzeugte resolved-Marker sind additive verschluesselte Metadaten.


## Freigegebene Nachbearbeitungsregeln (02.12.2026)

Firmen und Volljaehrige in offenen Mitgliederfaellen nach eigener Sicherung
auf self gesetzt, Bestandsluecken unveraendert. Inaktive separat statt Offen;
PROD jetzt97 offene Mitgliederfaelle,22 Anmeldungen. Die obige1036 ist ein
historischer Stand. [Regeln, Abnahme und aktuelle Zaehler](CLUBUNIO-BILLING-REVIEW-RULES-20261202.md).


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


Restanalyse02.12.2026: weitere3 Mitglieder- und1 Anmeldungszuordnung auf PROD
erledigt. Jetzt44 Mitgliederfaelle, keine Anmeldungs-Migrationsreviews. Keine
Anmeldungen angenommen. [Aufteilung und Nachweis](CLUBUNIO-REMAINING-REVIEWS-20261202.md).
