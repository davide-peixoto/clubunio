# Erweiterter lokaler Verbandsabgleich, 03.12.2026

Erneuter ausschliesslich lesender Abgleich des aktuellen ClubUnio-PROD-Bestands
mit den beiden vom Benutzer gelieferten Verbandsdateien vom02.12.2026.
Keine Produktionsschreibvorgaenge, kein Release, kein Import aus PHPMaker,
keine Providerjobs oder Aufrufe einer KI-Schnittstelle mit Personendatensaetzen.

## Ergebnis der102 bisher offenen Verbandsfaelle

| Ergebnis | Quellfaelle |
|---|---:|
| Eindeutig belegte Zuordnung zu71 unterschiedlichen Dossiers |71|
| Plausible Vorschlaege, weiterhin manuell pruefen |17|
| Kein belastbarer Kandidat |11|
| Mehrere passende Dossiers |2|
| Zuordnung mit anderweitig belegter Kennnummer |1|

46 der71 belegten Zuordnungen betreffen zusaetzliche Vornamen im Verband.
Der bisherige Vergleich verlangte weitgehend identische Vor-/Nachnamen und
uebersah dadurch viele dieser Faelle.70 der71 neuen Zuordnungen haben ein
identisches Geburtsdatum; bei einer fehlt es im Dossier, die Zuordnung wird
zusaetzlich durch Kontakt/Kennnummer belegt. Kennnummern und Kontakte sind
zusaetzliche Belege, keine weiteren disjunkten Fallgruppen.

Fuer68 Dossiers sind173 fehlende Angaben als lokaler Vorschlag vorbereitet:
66 PersonIDs,24 Passnummern,14 J&S-Nummern,31 gueltige AHV,35 Nationalitaeten,
ein Geburtsdatum, eine eigene E-Mail und ein privates Telefon. Keine vorhandenen
Werte oder Adressen ersetzen. Drei weitere Identitaetszuordnungen bestehen die
nachgelagerte Ergaenzungspruefung noch nicht: eine Mehrdeutigkeit im strengeren
Namensabgleich und zwei Kollisionen neu vorgeschlagener Kennnummern. Diese
Sperren wurden erhalten, keine Auswahl allein nach einem Aehnlichkeitsscore.

Die aktuelle getrennte Vertreter-Migrationsliste enthaelt41 Mitgliederfaelle
und0 Anmeldungsfaelle. Gegenueber dem Vortag ist ein Fall zwischenzeitlich im
Bestand erledigt worden; dieser Vergleich hat ihn nicht selbst veraendert.
Die sieben ungueltigen AHV-Quellangaben bleiben im gesonderten Pruefblatt.

## Regeln und Grenzen

- Unicode/Diakritika, Gross-/Kleinschreibung, Bindestriche und Wortgrenzen
  normalisieren. Zusaetzliche Vornamen nur als ganze Namenstoken erkennen:
  synthetisch `Anna Maria` gegen `Anna`, niemals `Ann` gegen `Anna`.
- Nachname und Geburtsdatum zusaetzlich pruefen; fehlendes Geburtsdatum
  benoetigt passenden eigenen Kontakt oder vorhandene Kennnummer.
- Schweizer Telefonformate lokal vereinheitlichen. AHV nur ueber bereits
  serverseitig erstellte Vergleichshashes des verschluesselten Bestands pruefen.
- Doppelte Dossiers nur mit eindeutigem bestehenden Identifikator auseinanderhalten.
  Zusaetzlich zu Pass/PersonID jetzt auch bestehende J&S-Nummer und AHV-Hash
  beruecksichtigen. Widerspruechliche Belege zu verschiedenen Dossiers bleiben offen.
- Geaenderte Schreibweise oder vertauschte Namen mit harten Zusatzbelegen
  erkennen. Reine Aehnlichkeit dient ausschliesslich der Vorschlagsliste.
- Bereits belegte IDs und widerspruechliche Quellidentitaeten/Geburtsdaten
  mandantenweit und ueber alle Quelldatensaetze gegenpruefen.
- Keine Namensfreitexte, Adressen, Rechte, Status oder Rechnungsnominierungen
  automatisch aendern. Keine AHV-Pruefziffer automatisch erfinden oder reparieren.

`tools/association-deep-compare.py` erstellt nur lokale Ergebnisse und einen
als `read_only` markierten Ergaenzungsvorschlag, kein direkt ausfuehrbares
Produktionspaket. Spaetere Datenuebernahme erfordert den verbindlichen
PROD-Release-Gate-Ablauf und eine frische fachliche Pruefung auf der Kopie.
Historische Deployhelfer sind dafuer keine Abkuerzung.

## Pruefliste, Datenschutz und Tests

Aktualisierte echte BIFF8-XLS-Datei vom03.12.2026, fuenf Blaetter. Neues Blatt
`Neuer Abgleich` zeigt Verbands- und ClubUnio-Namen/Geburtsdaten nebeneinander,
vorgeschlagene IDs, konkrete Belege und Pruefsperren. Bestehende manuelle
Eingabespalten sind erhalten; keine Vorschlaege als manuell bestaetigt ausgeben.
Alte Datei bleibt erhalten. Native Excel-Pruefung:41/41/102/7/102 Datenzeilen,
71 Zuordnungs-IDs, Datumsanzeige, Freeze-Panes und Dateiformat verifiziert.

Quelldatensaetze, Exporte, Vergleichsergebnisse und Ergaenzungsvorschlag bleiben
in ignorierten lokalen Arbeitsordnern bzw. der privaten XLS. Keine persoenlichen
Zeilen oder Secret-Werte in Konsolen-/Modellausgaben. Sichtpruefung nur anhand
von Ueberschriften ohne Datensaetze. Personenbezogene Dateien nicht versionieren.

24 synthetische Python-Tests gruen: Doppelnamen/Bindestriche, Wortgrenzen,
Zwillinge/doppelte Dossiers, widerspruechliche IDs/Geburtsdaten, fehlendes
Geburtsdatum, Schweizer Telefonnummern und bestehender Fill-only-Abgleich.
