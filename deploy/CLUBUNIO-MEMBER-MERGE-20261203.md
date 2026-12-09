# Zwei freigegebene Mitgliederdubletten zusammenfuehren

Betreiberfreigabe03.12.2026, Ausfuehrung04.12.2026:3909 auf4816 und4771 auf4794, alle abhaengigen
Daten einschliesslich Bexio-Rechnungshistorie erhalten. Ausschliesslich PROD;
DEV/Stage bleiben unveraendert. Keine Namens-/Aehnlichkeitsentscheidung durch KI.

## Verfahren und erhaltene Historie

Ziel hat Vorrang: bestehende Zielwerte und aktuelle Rechnungsempfaengerwahl
bleiben bestehen. Leere Kontakt-/Identifikationsfelder koennen aus dem alten
Dossier gefuellt werden. Beide Altzeilen werden nach Umhaengen der Referenzen
physisch geloescht; deren vollstaendiger Inhalt, abhaengige Originalzeilen,
alte Importidentitaeten und bisherige Vertreter-Migrationsentscheidung liegen
im mit dem App-Schluessel verschluesselten Audit-Vorherbild am Zieldossier.
Kein FK-Cascade und keine Neuanlage von Rechnungen oder Mitgliedern.

Gefundene und auf der Kopie gepruefte Verschiebungen:

| Bereich | Erhaltene und umgehaengte Zeilen |
| --- | ---: |
| Rechnungen |13|
| Bexio-Importverknuepfungen |5|
| Familienzuordnung |1|
| Kanonische Vertretungen |2|
| Teilnahmen |2|
| Spieler-/Mannschaftszuordnungen |8|

Alle Zeilen-IDs bleiben erhalten. Ausschliesslich der Mitgliederverweis wird
angepasst; eine ueberlappende aktive Spielerzeile wird inaktiv als Historie
behalten, statt dieselbe Person im gleichen Team doppelt aktiv zu fuehren.
Rechnungspositionen, Betraege, Zahlungs-/Gutschriftenbestaende, Status,
Provider-IDs, Kontakt-/Belegmetadaten, Originalpositionen und PDF-Referenzen
bleiben unveraendert. Alle sonstigen Tabellen/Zeilen werden gegen Fingerprints
geprueft. Zwei eindeutige Vertreter-Migrationszeilen koennen nicht gleichzeitig
am selben Mitglied bestehen; beide alten Zeilen sind deshalb vollstaendig im
verschluesselten Audit archiviert, die bestehende Zielentscheidung bleibt aktiv.

## Importvertrag und Bexio-Identitaeten

Kein Importer-Code-/Schemawechsel und kein Baseline-Reset. Die beiden
Mitglieder-Importidentitaeten erhalten exakt neue target_pk-Zeiger auf das
jeweilige Ziel. Drei abhaengige zusammengesetzte Familien-/Teilnahmeidentitaeten
werden anhand des unveraenderten kanonischen HMAC-Verfahrens gezielt neu
adressiert. Vorheridentitaet, vollstaendiger Ledger-Vorstand und Kollisionsfreiheit
sind Vorbedingungen. Alle Feldbaseline-Werte und Mappingversionen bleiben beim
Merge exakt erhalten. Der unveraenderte Delta-Importer prueft spaetere
Quellaenderungen weiterhin mit seinen bestehenden Konfliktregeln.

Die beiden alten Bexio-Kontakte und Kontaktnummern bleiben als explizite,
HMAC-signierte Aliaspaare im Audit erhalten. MemberMergeAliases akzeptiert sie
nur im richtigen Verein, fuer dieselbe konkrete Bexio-Verbindung, mit vorhandenem
Ziel und nicht mehr vorhandenem Altdossier. BexioInvoiceImportService prueft
weiterhin genau einen Kandidaten; Mehrdeutigkeit, manipulierte Signatur,
falscher Verein/Verbindung oder falsches Kontakt-/Nummernpaar bleiben gesperrt.
Keine externe Kontaktzusammenfuehrung, Rechnungs-/Bankzahlung oder Provideraktion.
Das Aliasverfahren erteilt keine Konto-/Dossierberechtigungen.

## Sicherung, Abnahme und Release

36 lokale Tests/618 Assertions erfolgreich; DE/EN3079 Schluessel geprueft,
keine neuen UI-Texte. Native Kopieprobe einschliesslich15 Alias-/Belegpruefungen,
verschluesselter Vollsicherung mit Entschluesselungspruefung, atomarem Merge,
Erhaltung aller nicht betroffenen Zeilen, anschliessendem Delta0 Konflikte
und Wiederholung0Writes erfolgreich. Beide Altdossiers bleiben nach dem Delta
entfernt; beide Ziele und alle Referenzen bestehen weiter.

Die Owner-Transaktion bindet DB, Mandant, frischen Admin, exakte Fingerprints
aller betroffenen Bereiche und unveraenderten Ausgangscode. Stammdaten und
Referenzen werden unter der normalen App-Rolle geaendert. Ausschliesslich die
zwei bereits vollstaendig verschluesselt archivierten, durch App-DELETE-Verbot
geschuetzten Vertreter-Migrationszeilen und die fest begrenzten Importledger-
Umleitungen bearbeitet der Owner im selben Commit. Keine Rollenerweiterung. Gemeinsame Tenant-/Import-Sperren,
aktive Providerarbeit und alle unmittelbaren FKs werden beruecksichtigt.
Quellpaket erhaelt native Erweiterungen und POSIX-ACLs. Kein .env-/Secret-Import.

Verbindlicher PROD-Gate8d629367cae54bd987102e78539696a5: erneutes Inspect auf
frischer PROD-Kopie erfolgreich;188 Migrationen und Schemahash
cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc unveraendert.
Apply erfolgreich aktiviert:268 Erhaltungschecks und0 Runtime-Ausgangsabweichung.
Die erneute fachliche Owner-Kopieprobe und anschliessend der Live-Merge sind
erfolgreich; beide Altdossiers entfernt, beide Ziele vorhanden. Je15 native
Alias-/Belegpruefungen auf Kopie und Live bestanden. Passnummer und zweites
Altbild aus dem Altdossier in zuvor leere Zielfelder von4816 uebernommen; alle zuvor
befuellten Zielwerte unveraendert. Nach Deployment beide Quelldateien exakt
gegen das versiegelte Paket geprueft, Importfreigabe aktiv, HTTPS /up200.
Code-/Owner-Stand c7b8a75b9b6c8ba5706b8ace7964b184eeb18102.
[Sanitisierter Nachweis](evidence/member-merge-20261203.json).

Vier weiterhin unbekannte Verbandszuordnungen sowie unabhaengige manuelle
Kennnummern-/Vertretungsfaelle bleiben bestehen. Die bisherige Arbeits-XLS
wurde mit diesem reinen Merge-Auftrag nicht ueberschrieben.

Rueckweg ausschliesslich als eigenes, erneut geprueftes gezieltes Release aus
den verschluesselten Vorherbildern und exakten Code-/ACL-Sicherungen. Spaetere
Bearbeitungen erhalten; keine pauschale DB-Ruecksetzung, kein Importguard-
Abschalten und keine ungepruefte Feldbaseline-Umschreibung.
