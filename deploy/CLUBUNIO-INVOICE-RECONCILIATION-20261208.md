# SV Sissach PROD: importierte Rechnungen (08.12.2026)

Nachtrag: Die20 Betragsabweichungen und307 Kalenderjahresbeitraege wurden
anschliessend separat nachgeprueft und die eindeutigen Faelle auf PROD bereinigt.
[Folgeabnahme und genaue Grenzen](CLUBUNIO-INVOICE-FOLLOWUP-20261208.md).

## Auftrag und Grenzen

Importierte Rechnungen anhand der Bexio-Bezeichnungen und Originalpositionen
fachlich zuordnen und deren Status mit der Quelle abgleichen. Ausschliesslich
PROD; zuerst auf einer frischen vollstaendigen PROD-Kopie. Keine Zahlungen,
Provider-Schreiboperationen, Nachrichten, neuen Jobs oder Datenbank-Auffrischung.
Der vorhandene freigegebene PHPMaker-Export dient nur dem Release-Kopietest.

## Fachliche Regeln

- Kategorien aus eindeutigen zahlungsrelevanten Positionen bzw. eindeutigem Titel:
  Mitgliederbeitrag, Busse, Dressbezug, Merchandising, Sonstige Leistungen.
- Gemischte oder unbekannte Leistungen bleiben zur Pruefung offen.
- Saison aus ausdruecklichen Saisonangaben bzw. Leistungsperioden. Bei reinen
  Titeln `Beitragsrechnung YYYY` gilt die anhand des Bestands belegte Regel
  YYYY/YYYY+1; eine ausdrueckliche andere Leistungsperiode hat Vorrang.
- Explizite Kalenderjahresbeitraege bleiben ohne Vereinssaison, bis deren
  Zuordnung fachlich festgelegt ist. Keine Annahme anhand des Rechnungsdatums.
- Ungueltige, widerspruechliche oder mehrere Saisons umfassende Perioden bleiben
  ungeaendert. Bestehende manuelle Kategorien/Saisons werden erhalten.
- Zahlungsstatus und Restbetrag ausschliesslich aus frischen Bexio-GET-Antworten,
  niemals aus Texten. Dokumentstatus getrennt: Entwurf, freigegeben, storniert.
- Mitglied nur ueber eindeutige numerische Bexio-Kontaktnummer plus lokale
  Kontaktbindung bestaetigen. Keine Identitaetsvermutung aus Namen/Positionen.
- Ein summierter Rechnungsartikel wird nur als Mitgliederbeitrag markiert,
  wenn keine Zusatzgebuehren enthalten sind, genau eine aktive Position besteht,
  die Saison eindeutig ist, der lokale Gesamtbetrag der Quelle entspricht und
  der Beleg weder Entwurf noch storniert ist.
- Alle Originalbetraege, Rabatte, Rundungen, Notizen, Aktivierung, Barabrechnungen
  und die historische Archivierungsregel bleiben erhalten. 20 Betragsabweichungen
  werden protokolliert, nicht automatisch korrigiert.

## Technische Sicherung

`ImportedInvoiceClassifier` enthaelt die reinen Fachregeln.
`ImportedInvoiceReconciliationService` erzeugt erst eine HMAC-gebundene Vorschau
und prueft beim Apply erneut Rechte, Tenant, aktuelle Bexio-Verbindung und den
exakten Datenstand. Wiederholung muss 0 Aenderungen ergeben. Jede geaenderte
Rechnung erhaelt einen Auditbeleg mit Quell- und Planhash.

Bestaetigte native Bexio-Verknuepfungen bleiben bei spaeterem Import gueltig,
solange Verbindung, Rechnung und Mitglied exakt uebereinstimmen. Es werden keine
fiktiven Versandbelege erzeugt. Zahlungs-/Dokumentstatus werden fortgeschrieben,
Kategorien, Saisons, Beitragsmarkierung und lokale Barwerte bleiben erhalten.

Dashboard: Bexio-Zustand hat Vorrang; Stornos und Entwuerfe erscheinen mit ihrem
eigenen Status. Entwuerfe/Stornos/bezahlt werden nicht als offene Forderung
gezaehlt. Die vorhandenen DE/EN-Uebersetzungsschluessel werden verwendet.

## Abnahme

Frischer lesender Bexio-Abruf: 3'361 Rechnungen, 4'494 GET-Antworten, vollstaendig
und verschluesselt root-privat abgelegt. Erster Kopietest:
9'602 Kategorien, 2'379 Saisons, 3'353 Dokumentstatus, 416 bestaetigte native
Verknuepfungen, 1'913 eindeutige Beitragspositionen; 1 Zahlungsstatus und
1 Positionsstatus aktualisierbar. 307 Kalenderjahresbeitraege bleiben separat.
Vollstaendige Rollback-Pruefung: 362 Tabellen unveraendert; waehrend der
Korrektur 365 Erhaltungsfingerprints geprueft. Wiederholung 0 Writes,
keine ausgehenden Provider-/Mailoperationen.

Gezielte Offline-Pruefung: 42 Tests, 704 Assertions. DE/EN: 3'092 Schluessel.
Anschliessender Delta-Lauf auf derselben bereinigten Kopie: 3 Inserts,
91 Updates, 0 Konflikte; saemtliche neuen Rechnungszuordnungen und Status erhalten.
Delta-Wiederholung 0 Writes. Alle Kopie-Datenbanken danach entfernt.

PROD-Anwendung nach expliziter Betreiberfreigabe ausgefuehrt. Der enge Audit-Fix
ist ueber den normalen Wrapper zusammen mit der Rechnungsbereinigung aktiviert.
[Audit-Vertrag und dokumentierter Bootstrap](CLUBUNIO-DELTA-AUDIT-ATTRIBUTION-20261208.md).
Kein Live-Delta gestartet; PROD-Ledger weiterhin53.

Der separate Wrapper-/Importer-Kandidat hat auch die vollstaendige native
Release-Kopiepruefung mit285 Erhaltungspruefungen bestanden; 17 Offline-
Schutztests gruen. [Sanitisierter Kopiebeleg](evidence/prod-invoice-reconciliation-preparation-20261208.json).

## Sicherheitsvergleich der Kopie gegen PROD

Der erste produktive Versuch wurde vor Datenwrites zurueckgerollt: Der
Mitgliederindex enthielt dieselben Werte in anderer PostgreSQL-Abfragereihenfolge.
Alle Fach-/Aenderungskomponenten waren identisch; nur die unsortierte Darstellung
des Index unterschied sich. Der Planhash normalisiert jetzt assoziative Schluessel
rekursiv; Listenreihenfolge und saemtliche Werte bleiben im HMAC enthalten.
Ein Regressionstest mit umgekehrter ungeordneter SQL-Ausgabe deckt den Fall ab;
der bestehende Test fuer einen tatsaechlich veraenderten Datenstand bleibt streng.
Originalruntime und vorherige gepruefte Importfreigabe wurden nach dem Fehlversuch
exakt wiederhergestellt. Der freigegebene Wrapper-Bootstrap bleibt erhalten.

## Erfolgreiche produktive Anwendung

Code1498776ef172b1bf36ff101f583f292cc61eb633; Release
`ec9aaebeb19b4a49871a21cccad50945`, Apply
`apply-a642eaf19a264b54a3c64d2cb761cb69`. Normaler Wrapper aktiviert,
Schema199 unveraendert. 9'602 Kategorien, 2'379 Saisons, 3'353 Dokumentstatus,
416 bestaetigte native Bexio-Verknuepfungen, 1'913 anrechenbare Beitragspositionen,
1 Zahlungsstatus und1 Positionsstatus angepasst. 9'653 Rechnungen auditiert;
365 Erhaltungsfingerprints bestanden, Wiederholung0Writes.

Die betroffenen PDFs13166 und13203 wurden nach dem Release als tatsaechlicher
App-Benutzer erfolgreich aus Bexio gelesen: beide HTTP200 und gueltige PDF-Bytes.
HTTPS /up200, alle sechs deployten Dateien und beide Importer-Overrides exakt
gegen die versiegelten Artefakte geprueft. Produktive Importfreigabe aktiv.
Keine Zahlungen, Benachrichtigungen oder Provider-Buchhaltungswrites.

20 Originalbetragsabweichungen, 307 ausdrueckliche Kalenderjahresbeitraege und
weitere nicht eindeutige Bezeichnungen/Perioden unveraendert zur manuellen
Pruefung. Keine Konten aktiviert, keine neuen Jobs eingerichtet. Der bestehende
12-Stunden-Delta-Runner verwendet den neuen geprueften Vertrag.

43 gezielte Tests/717 Assertions, 17 Wrapper-Schutztests und285 native
Release-Erhaltungspruefungen erfolgreich. Vorheriger kompletter Offline-Lauf
auf Vorbereitungscommit e7040824: 2'876 bestanden/155'169 Assertions,
1'296 bestehende native Opt-ins ausgelassen; der finale Push fuehrt den
Gesamtlauf fuer seinen exakten Commit erneut ueber den verpflichtenden Hook aus.
[Sanitisierter produktiver Beleg](evidence/prod-invoice-reconciliation-release-20261208.json).
