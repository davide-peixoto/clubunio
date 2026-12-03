# Freigegebene Verbandskorrekturen, 03.12.2026

Der Benutzer hat die Uebernahme aller eindeutig belegten Angaben nach PROD
ausdruecklich freigegeben. Geburtsdaten aus den Verbandsdateien gelten als
massgebend gemaess Pass/ID; eigene E-Mail-Adressen nur bei leerem ClubUnio-Feld
ergaenzen. Bestehende Namen, Adressen, Kontakte, Nominierungen und Rechte erhalten.

## Gepruefter Umfang

Frisch gelesener PROD-Bestand, derselbe lokale Verbandsdateistand wie im
[erweiterten Abgleich](CLUBUNIO-ASSOCIATION-DEEP-COMPARE-20261203.md).
Eindeutige Identitaet anhand ganzer Namenstoken, normalisiertem Nachnamen und
Geburtsdatum bzw. unabhaengigen bestehenden Kennnummern/eigenen Kontakten.
Ein abweichendes Bestands-Geburtsdatum darf die Zuordnung nur bei solchen
unabhaengigen Belegen nicht mehr blockieren. Keine Auswahl nur nach Aehnlichkeit.

81 Dossiers mit216 geprueften Feldkorrekturen/-ergaenzungen auf PROD gespeichert:

| Feld | Leere Felder ergaenzen | Bestehenden Wert korrigieren |
|---|---:|---:|
| SFV-PersonID |78|0|
| Passnummer |28|0|
| J&S-Nummer |19|0|
| AHV, serverseitig verschluesselt |37|0|
| Nationalitaet aus bestehendem Katalog |40|0|
| Geburtsdatum |1|9|
| E-Mail privat |1|0|
| Telefon privat |2|0|
| Mobile |1|0|

Unter den neun Bestandskorrekturen befindet sich ein nichtleerer alter
Datumsplatzhalter. Er wird ausdruecklich als freigegebene Datumsersetzung
behandelt, nicht als leeres Feld. Keine vorhandene E-Mail und keine Adresse
ersetzen. Kein Login, Recht, Providerjob, Versand, Rechnungs- oder Bankvorgang.

22 Quellfaelle bleiben ohne eindeutige Identitaetszuordnung. Zehn gezielte
Feldausnahmen bleiben erhalten: sieben ungueltige AHV-Quellangaben, eine bereits
anderweitig belegte AHV und eine J&S-Nummer, die fuer zwei Dossiers vorgeschlagen
waere. Die problematischen Kennnummern bleiben unangetastet; unabhaengig belegte
andere Angaben derselben Dossiers duerfen ergaenzt werden.

## Schutz und Kopieabnahme

- Lokaler deterministischer Abgleich, keine personenbezogenen Zeilen oder
  Secret-Werte in Modell-/Konsolenausgaben. Private Plaene in ignoriertem
  Arbeitsbereich, Transfer nur ueber SSH-Pipe in verschluesselte Root-Artefakte.
- Vollstaendiger Zeilen-HMAC verhindert veraltete Plaene. Frische Actor-/Mandanten-
  und Mitgliederrechte, Tenant-/Zeilensperren, Transaktion. Nichtleere Felder
  koennen nur fuer `birth_date` und mit explizitem Autoritaetsbeleg ersetzt werden.
- AHV-Pruefziffer, globale Kennnummernkollisionen, Katalogreferenzen und E-Mail
  erneut serverseitig pruefen. AHV nur auf dem Server verschluesseln. Audit
  dokumentiert Feldnamen, Autoritaet und Quellhashes, keine neuen Kennnummern.
- Datenwiederholung und Verify-only-Modus schreiben0 Zeilen. Alle unselektierten
  Mitglieder sowie335 weitere Fachtabellen auf der Kopie unveraendert.
- Frische verschluesselte Vollsicherung mit Entschluesselungspruefung und
  vollstaendigem Restore. Erst Datenkorrektur auf Kopie, dann vorhandener
  Delta-Import und Wiederholung:3 Source-Inserts/98 Updates/0 Konflikte nur auf
  der Kopie, wiederholter Delta0 Writes. Alle neuen Angaben bleiben erhalten.
- Die isolierte Kopie nutzt den bestehenden Root-geschuetzten Gate-Laborzugang;
  dessen Zugangsdaten werden nicht an den App-Benutzer exportiert. Live-DML
  erfolgt ausschliesslich als OS-Benutzer `clubunio-prod` und DB-Rolle
  `clubunio_prod_app`, mit frischen normalen App-Berechtigungen.
-33 synthetische Python-Tests gruen; PHP-Lint und Secret-Scan bestanden.

## PROD-Release

PROD erfolgreich durch den Gate aktiviert.81 Dossiers geschrieben, Live-Wiederholung0
Writes. Gate257 Erhaltungspruefungen bestanden,0 Runtime-Baselineabweichungen.
Frisch erneut exportierter Bestand:0 weitere Datenkorrekturen nach den
freigegebenen Regeln. Native App-Identitaet `clubunio_prod_app` auf
`clubunio_prod` und HTTPS `https://app.clubunio.com/up`200 verifiziert.
DEV/Stage nicht veraendert.41 Vertreter-Migrationsfaelle und0 Anmeldungsfaelle
bleiben in ihrer getrennten bestehenden Aufgabenliste; Rechnungsempfaenger wurden
durch diesen Datenimport nicht neu nominiert.

Release-Beleg: [sanitisierte Abnahme](evidence/association-authorised-20261203.json).
Verschluesselte Vollsicherung und Mitglieder-Vorherbild: `/root/clubunio-releases/association-authorised-20261203-86363181fbd0/apply-04f9419632864fa89c132bcdafb7bf77`.
Gate-Beleg: `/root/clubunio-svs-production/release-checks/2a57c7f451374a2ca3e017a6640db5e5/apply-af94e72a51464b2c9d8681cc019ac68c/proof.json`.

Vorgeschriebener Gate: frischer bereits autorisierter lesender PHPMaker-Snapshot,
Schema-Inspect auf neuer PROD-Kopie, gepruefter unveraenderter Hash und184
Migrationen. Keine DDL und keine Aenderung der16 gepinnten Importer-Runtimedateien.
Nur der versiegelte Owner-Befehl darf die Datenkorrektur ausfuehren. Der Wrapper
wiederholt Gate-Kopietest und der Owner die fachliche Kopieabnahme vor Live-DML.
Kein vorgelagerter oder direkter Delta-Liveimport, keine neuen Providerjobs.

Release-ID: `2a57c7f451374a2ca3e017a6640db5e5`.
Plan: `/root/clubunio-releases/association-authorised-20261203-86363181fbd0/plan.json`.
Schemahash: `a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`.
Quellcommit der Datenoperation: `0de8c7da`.

## Rueckweg

Gepruefte verschluesselte Vollsicherung und gezieltes Mitglieder-Vorherbild
root-privat beim Release. Ruecknahme nur feldweise gegen den exakt angewendeten
Stand; spaetere manuelle Bearbeitungen erhalten. Erneute PROD-Gate-Pruefung fuer
jede Ruecknahme. Kein pauschaler Restore einer laufenden PROD-Datenbank und kein
Zuruecksetzen des Delta-Importvertrags oder seiner Feldbaselines.
