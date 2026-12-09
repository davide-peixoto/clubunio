# Freigabezentrale: aussagekraeftige Listen

Stand: 02.12.2026. Auf ClubUnio DEV, Stage und PROD bereitgestellt.

## Anzeige

Die bisherigen Listen zeigten lediglich eine Belegnummer. Jeder Eintrag
enthaelt jetzt eine fachliche Ueberschrift, die bisherige Referenz als
Nebeninformation und beschriftete Kontextfelder:

- Spesen: Beleginhaber, Mannschaft, Saison, Summe aktiver Positionen,
  belegter Ersteller und Erfassungszeitpunkt.
- Mitgliederantraege auf Stammdatenaenderung: betroffenes Mitglied,
  Antragsteller und Erfassungszeitpunkt; keine erfundene einzelne Mannschaft.
- Bus: Ziel, verantwortliche Person, Mannschaft, Saison, Beginn/Ende,
  Busname, belegter Ersteller und Erfassungszeitpunkt.
- Platzanfragen: Gegner, Mannschaft, Saison, Beginn/Ende, Anlagenname,
  Antragsteller und Erfassungszeitpunkt.

Die Vorschau verwendet dieselben aktuellen Kontextfelder und behielt die
Positionen beziehungsweise den bisherigen Aenderungsvergleich. Der Button
heisst `Pruefen` mit Augensymbol und konkretem barrierefreiem Beleglabel.
Die interne ClubUnio-ID erscheint nicht mehr als scheinbar zweite Belegnummer
am Button. Der technische Auswahlaufruf verwendet weiterhin die richtige ID.

Ersteller und Beleginhaber sind nicht dasselbe. Antragsteller aus expliziten
Fachfeldern, Ersteller von Spesen/Bus nur aus einem belegten Anlage-Audit.
Fehlende historische Angaben werden als `Nicht dokumentiert` angezeigt.
Fehlende aktive Positionen werden als solche markiert, nicht als scheinbar
gesicherter Betrag CHF0.00. Vorhandene echte Nullpositionen bleiben CHF0.00.

## Rechte, Daten und Performance

Keine neuen Queues, Rechte, Statusuebergaenge oder Freigabeaktionen. Die
bestehende Kinds-/Fachabfrage wird vor allen Kontextabfragen weiterhin geprueft;
Zugriffs- und Versionspruefungen beim Entscheid unveraendert. Keine Freigabe
ausgeloest, keine Spesen-/Buchungsdaten veraendert, keine DDL oder Backfills.

Lookupabfragen fuer sichtbare Seiten gesammelt statt je Eintrag. Alle eigenen
Mandantenbeziehungen explizit gefiltert, einschliesslich der Positionssummen.
Kontonamen nur aus der eigenen Mandantenzuordnung. Keine neue Entschluesselung
von Antragsdaten fuer die Listen und keine Anzeige von Bankdaten/AHV/Kontaktadressen.
Labels DE/EN, Benutzereingaben HTML-escaped, Datum in Europe/Zurich.

## Abnahme

-22 Tests/241 Assertions: Kontext aller vier Queues, DE/EN, XSS-Escaping,
  Summen nur aktiver eigener Positionen, historische Luecken, kein Raten eines
  Erstellers, manipulierte fremde Referenzen, Pagination, konstante Abfragezahl
  fuer1/10 Eintraege sowie bestehende Arbeitsbereichsfunktionen.
- Sprachpruefung:3078 JSON-Keys und aktivierte DE/EN-Kataloge gueltig.
- Native PostgreSQL-Abnahme je Instanz in einer READ-ONLY-Transaktion:
  vier berechtigte Queues in DE/EN. DEV8 Spesen, Stage/PROD je1 Spesenbeleg
  gerendert und Vorschau abgeglichen. Die anderen echten Queues waren leer;
  ihre Inhalte wurden mit synthetischen lokalen Daten geprueft.
- Angemeldeter Chrome auf PROD: Liste, Vorschau und Schliessen, keine
  Entscheidung bestaetigt. Desktop und390x844, kein horizontaler Seiten- oder
  Feldueberlauf; temporaere Viewportvorgabe zurueckgesetzt. Folgehinweis fuer
  fehlende Positionen nochmals nach Neuladen auf PROD bestaetigt.
- Keine angemeldete DEV-/Stage-Browserabnahme in diesem Paket; diese Instanzen
  wurden nativ geprueft. Keine Aussage ueber einen allgemeinen DEV-Performancefix.

Der konkrete Altbeleg602 besitzt derzeit keine aktiven Positionen und keinen
belegten Anlage-Ersteller. Das wird nun ehrlich angezeigt; Datenvollstaendigkeit
dieses Altbelegs gegebenenfalls gesondert pruefen. Nicht automatisch ergaenzt.

## Auslieferung und Rueckweg

`deploy/release-approval-context.py`:7 gepinnte Dateien, native Schema-Namen,
bestehende Sprachvarianten erhalten (nur9 neue Keys ergaenzt). Eigentuemer/ACLs,
Env-Dateien, Configcache und Composer-Lock unveraendert. Stylesheet-Version
gezielt auf `approval-context-v4` gesetzt, kein Cache-/Poolreset erforderlich.

Erstsicherungen vor der Kontextansicht:

- DEV `/var/backups/approval-context-dev-20261202-1796223446333331816`
- Stage `/root/clubunio-releases/approval-context-stage-20261202-1796223486429039391`
- PROD `/root/clubunio-releases/approval-context-prod-20261202-1796223511093380425`

Nachlauf mit explizitem Hinweis statt fehlender Positionssumme als Nullbetrag:

- DEV `/var/backups/approval-context-dev-20261202-1796223676124919516`
- Stage `/root/clubunio-releases/approval-context-stage-20261202-1796223677669218773`
- PROD `/root/clubunio-releases/approval-context-prod-20261202-1796223679279928050`

`before/`, `candidate/`, `installed.json` je Paket. Fuer Gesamtruecknahme die
Erstsicherung verwenden; vorher die aktuellen Hashes gegen den letzten
Installationsnachweis pruefen und Folgeaenderungen erhalten. Den neu angelegten
Listeneintrags-Partial nur entfernen, wenn seine Bytes weiterhin diesem Release
entsprechen. Sprachkeys gezielt zuruecknehmen, bestehende native Texte erhalten.
Keine Datenbank-Ruecknahme erforderlich.
