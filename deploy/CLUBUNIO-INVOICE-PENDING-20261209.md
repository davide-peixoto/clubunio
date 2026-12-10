# SV Sissach PROD: verbleibende Rechnungs- und Migrationsfaelle (09.12.2026)

Aktueller Folgeabgleich10.12.: weitere Eltern-/Bexio-Korrekturen auf PROD angewandt,
3360 Bindungen ohne ungeklaerte Status-/Betraegdifferenz live bestaetigt;
2 fehlende Bexio-Kontakte und konkrete Familienangaben bleiben offen.
[Neuer aktueller PROD-Nachweis](CLUBUNIO-PROD-DATA-COMPLETION-20261210.md).
Die folgenden bisherigen Zaehler beschreiben die jeweils fruehere Abnahme.

## Auftrag und Quelle

Alle dokumentierten Rechnungs-/Migrationspendenzen nachpruefen und eindeutige
Zuordnungen ergaenzen, zuerst auf frischer PROD-Kopie. Keine Bankzahlung,
Benachrichtigung, Quellenauffrischung, Benutzeraktivierung oder neuen Providerjobs.
Vorhandene lokale Aenderungen und die bereits korrigierten19 Betraege erhalten.

Der erneute Bexio-Abruf wurde zunaechst mit HTTP401 und abgelehnter Token-
Erneuerung gestoppt. Eine spaetere HTTP200-Antwort war ebenfalls kein gueltiger
Beleg: direkte native HTTPS-Probe liefert `text/html`,257346 Bytes, Titel
`Maintenance at bexio`, statt JSON. Bestehende Verbindung/Identitaet unveraendert.
Die voreilige Bitte um Neuverbindung wurde zurueckgenommen; waehrend dieser
Providerwartung keine weiteren Abruf-/Refreshversuche. Externe Vollstaendigkeit
und Zahlungsaktualitaet bleiben bis zu einem echten JSON-/PDF-Erfolg ungeprueft.

Die lokale Zuordnung ist davon unabhaengig:258 bereits bestaetigte, diesem Verein
gehoerende Import-Metadatensaetze wurden gegen ihre unveraenderten Original-
Quellhashes attestiert. Der lokale Snapshot stammt vom08.12.2026 23:11UTC;
die urspruenglichen Providerdaten vom08.12.2026 18:51UTC. Kein neuer erfolgreicher
Providerabruf behauptet. Originaltexte, Kontakt-/Mitgliedsbindung, Positionen,
Status-Mapping und gesamte Quell-Hashes muessen weiterhin exakt passen.

Der explizite Modus `classification_only`/`persisted_bexio_metadata` ergaenzt nur
leere Kategorie-/Saisonfelder und die zugehoerige Revision/Auditspur. Er verwendet
keine aktive Provider-Sitzung und fuehrt keine Provideraktion aus. Bestehende
Guardrails fuer Providerabgleich und Delta-Importer bleiben erhalten. Eine nachher
rotierte OAuth-Sitzung allein macht lokale historische Belege nicht fremd;
veraenderte Metadaten, fremde Mandanten und unbestaetigte Bindungen werden abgewiesen.

## Eindeutige Fachregeln

- HTML-Absatzgrenzen als Wortgrenzen erhalten; bislang zusammengezogene Titel
  und Positionen fuehrten zu unerkannten Sponsoring-/Leistungsbezeichnungen.
- Eindeutige Sponsoring-, Inserate-, Gemeinde-, Kurs-, Material- und Forfait-
  Positionen den bestehenden Kategorien zuweisen. Gemischte Beitraege/Bussen/
  Mieten oder unbekannte Preispositionen bleiben geschuetzt.
- Ausdrueckliche kurze Beitrags-Saisons25/26 und Nachrechnung Beitrag2024
  beruecksichtigen. Fuer Bussen vorhandene konkrete Spiel-/Verfuegungsdaten nutzen;
  niemals aus dem Rechnungsdatum eine Saison erfinden. Mehrere Spieltermine muessen
  in dieselbe Fussballsaison fallen.
- Sponsoring-Vertragsperiode September-August darf mit der ausdruecklich benannten
  Saison desselben Jahrespaars verknuepft werden. Andere/mehrjaehrige Widersprueche
  bleiben offen.
- Die opt-in-Korrektur offensichtlich rueckwaertiger Jahresperioden erfordert
  identisches Jahr im eindeutigen Beitragstitel und Start01.07.; Ende muss genau
  30.06. desselben Jahres sein, ohne weitere Perioden/Widersprueche. Nur die lokale
  Saisonzuordnung wird gesetzt; fehlerhafter Originaltext wird erhalten.
- Exakter Titel Passivbeitrag2023 bestaetigt unter der separaten Kalenderregel
  das Kalenderjahr2023, ohne kuenstliche Fussballsaison. Storno bleibt Storno.
- Alte archivierte reine Beitragspositionen mit ausdruecklichem Quellflag werden
  als Beitrag erkannt, auch bei Erlasshinweisen Trainer/Funktionaer/Vorstand.
  Keine Rollen oder neuen Forderungen werden daraus erzeugt.
- 51 leere archivierte Altkopfsaetze ohne Positionen sind keine offenen Rechnungs-
  zuordnungen. Historische Archive und unveraenderliche Reviewjournale erhalten.

## Kopieabnahme und produktiver Stand

Erster Kopielauf:65 Kategorien und38 Saisonfelder auf101 Rechnungen ergaenzbar;
0 finanzielle, Status-, Positions- oder Saldoaenderungen. Vollstaendiger Rollback
ueber362 Tabellen identisch,369 Fachfingerprints erhalten. Danach Delta-Merge,
Erhaltung aller Klassifikationen und finanziellen Tupel und Wiederholung0Writes.
Der finale Wrapper-Apply wiederholt Kopie und Delta mit dem exakten finalen Paket.

54 gezielte Offline-Tests/830 Assertions,17 Wrapper-Schutztests und3'092 DE/EN-
Schluessel bestanden. Gesamtlauf vor Push und exakten GitHub-Status kontrollieren.

Die101 Zuordnungen sind produktiv angewandt und als tatsaechlicher App-Benutzer
nachkontrolliert; keine Betrags-/Positions-/Status-/Saldoaenderung. Die Nachkontrolle
zeigte sieben weitere seit Erstimport unveraenderte reine Beitragspositionen mit
fehlender Beitragsmarkierung. Die Beitragsdienste verwenden dieses Flag zur
Erkennung bestehender Beitraege. Ein separater opt-in ergaenzt nur dieses Flag
nach dem gleichen Kopie-/Delta-Verfahren; Preise und Status bleiben erhalten.
Manuell geaenderte Positionen werden abgewiesen (eigener Regressionstest).
Beide Releases sind abgeschlossen. Erste Anwendung: Quellcommit
`faeb0d157cb7f5b0904d6f61d964a220e130fddc`, Release
`7146cbcb33ea4ea3ae4616bdcbc7b2ca`, Apply
`apply-ca68014847144a94b8972bdcb5d2328c`. Ergaenzte Beitragsmarkierungen:
Quellcommit `ccb6a1ee03508a86990ff9d89c5779adab587e09`, Release
`890ad937df714e4db29f4e28d7b9e466`, Apply
`apply-4bccf60ab83240719c7784bf594bf902`.

Je285 native Releasechecks,369 Owner-Fingerprints, exakter Kopie-/Live-Planhash,
Delta-Erhaltung und Wiederholung0Writes bestanden.65 Kategorien,38 Saisonfelder
und7 Beitragsmarkierungen auf101 verschiedenen Rechnungen;108 Auditbelege aus
den zwei getrennt geprueften Anwendungen. Vorherige19 finanzielle Korrekturtupel
unveraendert. Betrag, Rabatt, Netto, Zahlstatus, Originaltexte, Metadaten und
Provider-Salden erhalten. Nachvorschau als echter Linux-App-Benutzer0Writes,
13 unterschiedliche nicht eindeutige lokale Belege verbleiben.51 leere Archive
bestaetigt. Aktive Mitglieder-/Registrierungs-Migrationslisten jeweils0offen.

Drei Runtime-Dateien exakt gegen das letzte Paket kontrolliert, Konfiguration
unveraendert, HTTPS /up200. Schema199/hash2b17f9e420616e62670e71ccde40970255fed74ed25fdc6ed698c7810c0054cf
unveraendert. Produktive Importfreigabe exakt gebunden; kein Live-Delta durch
beide Releases, Ledger weiterhin53. Alle Kopie-Datenbanken entfernt.
[Sanitisierter produktiver Beleg](evidence/prod-invoice-pending-release-20261209.json).
Der abschliessende Commit durchlaeuft vor Sync erneut die komplette isolierte
Offline-Suite ueber den verpflichtenden Hook; dessen genauen GitHub-Status pruefen.

## Verbleibende Grenzen

Acht externe Importfaelle sind getrennt ausstehend: zwei nicht mehr abrufbare
Bexio-Kontakte, vier Firmen ohne bestaetigte Mitgliedsbindung sowie zwei Personen
mit abweichender/fehlender numerischer Identitaet. Keine Fake-Mitglieder,
Namensvermutung oder ungepruefte Rechtevergabe. Erneute OAuth-Freigabe allein
beweist diese Zuordnungen noch nicht; anschliessend Originalkontakt pruefen.

Weitere nicht eindeutige Altbelege enthalten fehlende Perioden, echte Mehrsaison-
Leistungen, gemischte Leistungen oder einen inhaltsleeren Testbeleg. Keine
Einzelsaison fuer eine Rechnung ueber mehrere Saisons erfinden und keine Zahlungen
oder Originalpositionen loeschen, um eine leere Pendenzenliste zu erreichen.

Aktuelle aktive Mitglieder-Migrationsfaelle0, Registrierungsfaelle0. 34 historische
Trainingsplaene sind bereits uebernommen und archiviert;19 behalten ihren
fachlichen Qualitaetsmarker. Deren Freigabe wird durch eine Rechnungsbereinigung
nicht ersetzt. Trainingsinhalte, Benutzerrechte und Archive bleiben unveraendert.


## Einzelne verbleibende lokale Belege

| Rechnungs-ID | Grund fuer erhaltene Zuordnungsluecke |
| --- | --- |
|13619|Familienmitgliedschaft ohne Jahres-/Periodenangabe.|
|14491,14492|Rueckzahlungen mit kopierten Beitragspositionen ohne Leistungsperiode.|
|14764|Zwei ausdrueckliche Beitragssaisons auf einer Rechnung.|
|16092|18-monatige Leistungsperiode ueber zwei Fussballsaisons.|
|15530|Stornierte Sammelrechnung fuer Neuzugaenge ohne Leistungsperiode.|
|16487|Mitgliederbeitrag ohne ausdrueckliches Jahr.|
|13711|Trainerset/Initialen zusammen mit Handpumpe; gemischte Materialleistung.|
|15721|Mitgliederbeitrag mit privater Busmiete.|
|15889,16031|Mitgliederbeitraege und Bussen auf demselben Beleg.|
|16249|Inhaltsleerer Testbeleg; keine Loeschung/finanzielle Aenderung.|
|10308|Bereits archivierter alter Mischbeleg mit Beitrag und Strafe.|

Eine Einzelsaison fuer14764/16092 waere sachlich falsch. Diese beiden Belege
brauchen eine Mehrperiodendarstellung, keine geratenen FKs. Fuer die anderen
Belege sind eine belastbare Originalperiode oder eine ausdrueckliche fachliche
Entscheidung zur gemischten Kategorie erforderlich.


## Enge Nachpruefung der Beitragsmarkierungen

Die vorlaeufige Freigabeliste enthielt sechs statt sieben passende Positionen.
Der Owner-Kopietest stoppte deshalb vor jeder Runtime- oder Datenanwendung auf
PROD. Der zusaetzliche Beleg15018/Position14915 ist ebenfalls seit Erstimport
unveraendert, provider-owned, bezahlt und mit Originalbetrag CHF360.00 bestaetigt.
Die fachlich gepruefte Freigabeliste wurde gezielt ergaenzt; die strikte Zaehl- und
Fingerprintpruefung bleibt unveraendert. Aelterer freigegebener Importvertrag,
Runtime und Schema wurden vor Wiederholung exakt geprueft und die vorherige
Importfreigabe wiederhergestellt. Kein Baseline- oder Live-Daten-Nachziehen.
