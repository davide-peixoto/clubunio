# Rechnungsagent: Bexio-Transfer und vollstaendiger Abgleich auf DEV/Stage


## Nachtrag: sichere Infrastruktur auch auf PROD

Lokale Rechnungspruefung, Ledger und Unterkontakt-Abgleich inzwischen additiv
auf PROD installiert, zuletzt55 native Rollbackchecks. Die echte externe
Transferfunktion bleibt gesperrt. Die folgenden DEV-/Stage-Angaben beschreiben
die urspruenglichen Ausbaustufen und deren eigene Testverbindungen.
[PROD-Gate, Sicherung und aktuelle Abnahme](CLUBUNIO-AGENT-BILLING-PROD-20261204.md).

Stand04.12.2026. Funktionsquelle `0ea2104a`, Audit-/Providersperre `8f7c9083`, Steuerpraezision `e129f9ca`.
DEV und Stage:15 Dateien gezielt bereitgestellt; abschliessende Dreidateien-
Nachpruefung ab72e4d0 mit je54 nativen Checks bestanden,
Health200. PROD nicht deployt oder migriert. Stage-Installation hat die betroffenen
PROD-Dateien und dessen Konfiguration unveraendert per Hash bestaetigt.

## Ablauf

`prepare_bexio_transfer(id)` bereitet eine einzelne bereits intern freigegebene,
native Rechnung vor. Eigene Admin-Mitgliedschaft, aktive Identitaet und passende
Rechnungs-/Bexio-Rechte bleiben erforderlich. Office kann weiterhin Beitragsentwuerfe
vorbereiten, bekommt durch diesen Ausbau aber keine Bexio-Administrationsrechte.
Keine automatische interne Rechnungsfreigabe.

Die Vorschau zeigt Empfaengername, Kontakt-ID, Positionenzahl und CHF-Rappenbetrag.
Nach der bestehenden gesonderten Bestaetigung wird ein eindeutiger, verschluesselter
Auftrag je Vereinsrechnung committed, bevor ein POST moeglich ist. Die anschliessende
Uebertragung laeuft ausserhalb der Assistenten-Transaktion. Auch bei Prozessabbruch,
Timeout, geaenderten Daten oder erneuter Bestaetigung gibt es keinen zweiten POST.
Andere vorhandene Sandbox-/ERP-Uebertragungen schliessen diesen Pfad aus; der alte
Bexio-Pfad prueft umgekehrt die neuen Auftraege. Offene neue Auftraege sperren den
Wechsel des Buchhaltungsproviders. Keine automatische Kontaktanlage oder -korrektur.

Es entsteht nur ein Bexio-Entwurf. Keine externe Rechnungsfreigabe, E-Mail,
Zahlungsbuchung oder Bankzahlung. Verknuepfung und Revision der lokalen Rechnung
werden erst nach vollstaendigem Ruecklesen gesetzt; der Vorgang ist auditiert.

`read_bexio_transfer(invoice_id)` liest den bestehenden Auftrag und prueft:

- Fixe Testfirma Profil1/Name `SVS Api Test` und unveraenderte eigene OAuth-Bindung.
- Exakte Dokument-ID und API-Referenz; Rechnungsstatus muss weiterhin Entwurf sein.
- Bestaetigte Kontakt-ID, explizit kein fremder Unterkontakt, alle lokal verwalteten Kontaktfelder, ausgewaehlte
  Zustelladresse/E-Mail und die explizit uebertragene Rechnungsanschrift.
- Saemtliche Positionen in ihrer Reihenfolge: Anzahl, Typ, Text, Menge, Einzelpreis,
  Positionssumme, Artikel-, Einheiten- und Steuer-ID sowie zusaetzliche Rabatte,
  optionale oder untergeordnete Positionen. Gleiche Gesamtsumme allein reicht nicht.
- Waehrung, Preis-/Steuermodus, Rechnungsdaten, Gesamtsteuer, Rundung und Endbetrag.
  Dezimalvergleich ohne Float-Arithmetik; dokumentierte numerische JSON-Rundungswerte
  werden vor dem Vergleich als Dezimaltext eingelesen. Fehlende Felder blockieren.
  Nur beim Steuerzwischenwert gilt die bestehende `InvoiceTaxService`-Toleranz
  von CHF0.0002 fuer die vier-/sechsstellige Providerdarstellung; Endbetrag,
  Rundung, Mengen und Einzelpreise bleiben exakt verglichen.

Die durch das lokale Kontaktmapping bestimmte Anschrift wird explizit als
`contact_address_manual` uebertragen und gegen das zurueckgelesene `contact_address`
geprueft. HTML-/Whitespace-Normalisierung erfolgt nur fuer Vergleichszwecke; lokale
Freitexte werden nicht ersetzt. Der Kontakt bleibt dem Mitglied zugeordnet; eine
gewaehlte Vertretung bleibt Zustellzeile/-adresse gemaess bestehendem Mapping.

Nur `full_transfer_verified=true` bestaetigt den vollstaendigen Umfang. Der alte
Status-/Betragscheck bleibt getrennt und wird nicht aufgewertet. Lokale Aenderungen
machen eine fruehere Vollbestaetigung ungueltig. Abweichungen und unklare Ergebnisse
werden ausgewiesen; es gibt keine automatische Reparatur externer Rechnungen.

Ohne empfangene Remote-ID erfolgt ausschliesslich eine lesende Suche nach der
exakten API-Referenz. Bei unvollstaendiger500er-Seite, keinem oder mehreren Treffern
bleibt eine erneute Anlage gesperrt. Eine eindeutige gefundene ID wird vor weiteren
Pruefungen gespeichert. Umgebungsgrenze verlangt passende DEV-/Stage-URL und exakten
PostgreSQL-Datenbanknamen; eine URL allein schaltet PROD nicht frei.

Offizielle Feldvertraege: [Bexio API](https://docs.bexio.com/) fuer Rechnungen,
Kontaktanschrift, Positionen und Dezimalwerte, am04.12.2026 geprueft.

## Abnahme und verbleibende Providerfreigabe

DEV: bestehende eigene Verbindung von SV Sissach zur Testfirma erfolgreich mit
echter API-Lesepruefung bestaetigt. Kein echter Test-POST dieses neuen Pfads ausgefuehrt.
Stage: aktuell kein Verein mit ausgewaehltem Bexio-Provider; eine eigene Verbindung
zur Testfirma fehlt. Es wurden keine DEV- oder PROD-Zugangsdaten kopiert. Der Code
ist bereitgestellt, echte Stage-Transfers bleiben bis zur eigenen Verbindung und
korrekter Kontakt-/Parameterzuordnung gesperrt.

Automatisierte Abnahme:

- Lokale Grundregression108 Tests/991 Assertions bestanden,83 explizite DB-Opt-ins
  uebersprungen. Nach Audit-/Transportsperre und Steuerpraezision41 fokussierte Tests/111 Assertions gruen.
  Diese Gruppen ueberlappen und werden nicht addiert. DE/EN3086 JSON-Schluessel.
- Persistente SQLite-Datei mit zweiter unabhaengiger Verbindung beweist, dass der
  Claim beim simulierten POST bereits committed ist. Erfolgreicher Rueckfluss,
  unklarer POST mit rein lesender Wiederaufnahme, Einzelpositionsfehler, lokale
  Folgeaenderung, PROD-Sperre und Providerwechsel bei offenem Auftrag geprueft.
- HTTP-Fakes pruefen den echten Transportclient: falsche Firma verhindert POST;
  Timeout fuehrt zu exakt einem Anlageversuch. Keine echten Provider-Schreibaufrufe.
- Je54 native PostgreSQL-Checks als Runtime-Rolle auf DEV/Stage, DE/EN,
  vollstaendiger Rollback und persistente Fixturezeilen0. Neue Ledger-/Abgleichchecks
  nutzen simulierte Providerantworten. Ein auesserer Test-DB-Transaktionsrahmen wird
  fuer echte Transferausfuehrung absichtlich abgewiesen, damit Claims nicht mit
  unklaren Provider-Schreibwirkungen zurueckgerollt werden koennen.
- Testfall mit geaenderter Position trotz gleichem Betrag und geaenderter Mail bei
  gleicher Kontakt-ID verweigert Vollbestaetigung. Audit vorhanden; Runtime darf
  Transferbelege nicht loeschen. Kein Versand, keine Notifications oder Queuejobs.

Das sind native Service-/Transporttests, keine Browser- oder reale Provider-POST-
Abnahme. Eine echte kleine Testuebertragung mit bewusst ausgewaehlter Rechnung
und sauberer Kontaktzuordnung bleibt gesondert offen; Stage braucht zuvor OAuth.

## Migration, Rechte und Rueckweg

Additive Migration `2026_12_04_090000_assistant_bexio_transfers`, nur DEV/Stage
ausgefuehrt. Genau eine neue Tabelle mit tenantgebundener Rechnungs-FK und
eindeutigem Claim je Rechnung; keine Bestandsdaten nachgezogen oder veraendert.
Verschluesselte Schema-Sicherungen samt Decode-/pg_restore-Pruefung und DDL-Probelauf
mit Rollback je Datenbank vor Anwendung. Migrationjournal gezielt ergaenzt.

Owner `userunio`; jeweilige Runtime `clubunio_dev_app` / `clubunio_stage_app`:
SELECT/INSERT/UPDATE auf der Tabelle, USAGE/SELECT auf der Sequenz. DELETE/TRUNCATE
explizit entzogen. Auf Stage deckte die zusaetzliche Abnahme einen geerbten direkten
DELETE-Grant auf; der Code-Rollback funktionierte, der Grant wurde nur fuer diese
neue Tabelle eingeengt, anschliessend alle53 Checks erfolgreich wiederholt.

Keine ENV-, Provider-, Scheduler-, Rollen- oder gemeinsame Betriebsumstellung.
Native Quellvarianten und ACLs erhalten; JSON-Kataloge nur um eigene Texte erweitert.
Belege: [DEV](evidence/agent-bexio-20261204/dev.json),
[Stage](evidence/agent-bexio-20261204/stage.json),
[DEV-Schema](evidence/agent-bexio-20261204/db-dev.json),
[Stage-Schema](evidence/agent-bexio-20261204/db-stage.json).
Im DEV-Codebeleg bedeutet `prod_files_preserved=false` ausschliesslich, dass auf
dem separaten Pi kein PROD-Dateivergleich ausgefuehrt wurde. Stage bestaetigt `true`.

Quellrueckweg mit vollstaendiger Funktionseinfuehrung:
DEV `/root/clubunio-releases/agent-bexio-dev-1796391769085016652`,
Stage `/root/clubunio-releases/agent-bexio-stage-1796391816769712046`.
Audit-Ergaenzung separat gesichert unter den aktuellen Codebelegen. Ruecknahme nur
in umgekehrter Reihenfolge: zuerst Audit-/Providersperren-Ergaenzung, dann die
Funktionseinfuehrung, damit keine Referenz auf entfernte neue Klassen bleibt.
Ruecknahme nur
bei passenden aktuellen Hashes; ACLs/Metadaten erhalten, FPM gezielt neu laden.
Ledger und Migration nicht loeschen. Sobald echte Claims existieren, darf auch
der alte Bexio-/ERP-Pfad ohne Claim-Sperre nicht wieder freigegeben werden: zuerst
Transferfunktionen sperren und unklare Belege lesend klaeren. Kein erneuter POST
durch Quellrollback oder Zuruecksetzen eines Auftragsstatus.

## Abschliessende Unterkontakt-Pruefung

Bexio contact_sub_id muss explizit null sein; abweichende oder fehlende Angaben
blockieren die Vollbestaetigung. Der neue Transfer sendet contact_sub_id=null.
Regression und native Fallpruefung fuer einen geaenderten Unterkontakt bei
gleichbleibender Kontakt-ID/Betrag erfolgreich. Keine erneute Migration.
Aktuelle Helfer deployen nur dieses Dreidateien-Delta auf der zuvor abgenommenen
15-Dateien-Basis. Baseline-Belege:
[DEV](evidence/agent-bexio-20261204/code-baseline-dev.json),
[Stage](evidence/agent-bexio-20261204/code-baseline-stage.json).
Die aktuellen dev.json/stage.json belegen die Nachpruefung mit54 Checks.
Rueckweg zuerst aus diesen aktuellen Dreidateien-Sicherungen, dann gegebenenfalls
die aelteren Audit-/Funktionseinfuehrungen gemaess obigem Plan.
