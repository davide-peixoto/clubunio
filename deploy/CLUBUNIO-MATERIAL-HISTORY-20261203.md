# Historische Materialdaten und Quittungen: Abgleich 03.12.2026

## Ergebnis je Instanz

Alle drei Datenbanken separat und nur lesend geprueft. Kein frischer Import,
kein Kopieren zwischen Mandanten oder Instanzen. PROD besitzt deutlich mehr
historische Belege als DEV/Stage und wurde deshalb eigenstaendig abgeglichen.

| Nachweis | DEV | Stage | PROD |
| --- | ---: | ---: | ---: |
| Historische Quittungen | 1 | 0 | 19 |
| Gepruefte PDF-Varianten (Original/bevorzugte Fassung) | 2 | 0 | 38 |
| Testbelege ohne Materialbezug | 1 | 0 | 1 |
| Offene, nicht bestaetigte Materialquittungen | 0 | 0 | 6 |
| Historischer Materialempfang mit passendem Signaturanhang | 0 | 0 | 12 |
| Sicher ableitbare heutige Eroeffnungsbestaende | 0 | 0 | 0 |
| Neue Bestands-/Bewegungsbuchungen | 0 | 0 | 0 |

DEV-SV-Sissach liegt unter Mandant 4, PROD unter Mandant 12. Stage wurde fuer
Mandanten 1/2/3 geprueft. Die drei vorhandenen DEV-Demobestaende des Mandanten
19490 bleiben unveraendert und sind keine historischen SV-Sissach-Bestaende.
Die strukturierten Altmaterial-, Uebergabe-, Ereignis-, Rueckgabe- und neuen
Quittungstabellen enthalten in den geprueften Datenbanken keine Zeilen.
Die bestehenden historischen Prueffaelle bleiben unveraendert offen.

## Inhaltliche Einordnung

PROD: 17 Polo-Shirt-Belege (Artikel 6326-105 rot/weiss, jeweils ein Stueck),
eine Schluesseluebergabe und ein Testbeleg mit UID-Auszug. Von den Polo-Belegen
sind elf unterschrieben und sechs offen; die Schluesseluebergabe ist
unterschrieben. Historische Groessenverteilung aller 17 Polo-Belege: S 2,
M 7, L 7, XL 1. Dies ist ausdruecklich KEIN heutiger Mannschaftsbestand.
DEV enthaelt lediglich denselben UID-Testbeleg, keine echte Materialquittung.

Alle vorliegenden Originale und bevorzugten Fassungen wurden gegen die
hinterlegten SHA-256-Werte geprueft. Bei unterschriebenen Belegen verweist
der Signaturanhang auf den passenden Originalhash und die Legacy-Quittungs-ID.
Zwei PROD-Belege samt Anhang wurden zusaetzlich exemplarisch gerendert und
visuell geprueft. Die 38 PROD-Varianten sind 19 Belegpaare, keine 38 Ausgaben;
bei offenen Belegen ist die bevorzugte Fassung identisch mit dem Original.
Zeitangaben aus DB und Signatur-PDF werden in der privaten Liste separat
ausgewiesen: beobachtete Stundenabweichungen nicht still normalisieren oder
die unveraenderten historischen Dokumente neu signieren.

Unterschrift belegt die damalige Uebernahme, aber nicht den aktuellen Verbleib,
Zustand, Rueckgabe, Verlust oder Eigentumsuebergang. Insbesondere nennt die
Polo-Vereinbarung Rueckgabe-/Zahlungsmoeglichkeiten. Deshalb keine automatische
Aufsummierung alter Belege und keine erfundenen Lager-/Mitgliedsbestaende.
Es wurden weder bestehende Quittungen abgeschlossen noch Unterschriften ersetzt.

## Private Nachweise und offene Einzelfaelle

Nicht ins Repository: Namen, Dokumente, Signaturen, Kontaktangaben und private
Auditdateien. Lokale Nachweise unter
`C:\SVS-Private\material-history-20261203`:

- `material-review-private.csv`: alle 20 instanzbezogenen Faelle mit Mitglied,
  Legacy-Mitglied/Quittungs-ID, Artikel, historischer Menge/Groesse, Status,
  Original-/Signaturhash, Pruefgrund DE/EN und bewusst leerer heutiger Menge.
- `audit-{dev|stage|prod}.json`: private Datenbankauszuege des Prueflaufs.
- `pdf-audit-dev.json`, `pdf-audit-prod-private-source.json`: Hashnachweise.
- `pdfs-dev`, `pdfs-prod`: unveraenderte private Nachweiskopien.

VPS: `/root/clubunio-releases/material-history-20261203`, Modus 0700/0600.
DEV-PDF-Pruefung erfolgte im nativen Pi-Release, Stage/PROD auf dem VPS.
SSH/SCP direkt von Windows, nicht ueber den Pi, ohne persistente SSH-Master.

## Dokumentzugriff und Integritaet

PROD-Historie ist weiterhin `legacy_read_only`/`source_metadata_only`.
Der oeffentliche Dokumentpfad verweigert diese Belege erwartungsgemaess mit
409; der normale private Storage-Leser meldete deaktivierten Legacy-Storage.
Fuer den operatorseitigen reinen Leseaudit wurde ausschliesslich das bereits
provisionierte private Azure-Profil desselben Mandanten verwendet. Konto und
Container sind exakt gepinnt; Credentials nur im Prozess entschluesselt und
keine Profilaktivierung, Runtime-Konfiguration oder Integritaetsflags geaendert.
Kein oeffentlicher Guard entfernt, keine SAS-URL/Keys exportiert, keine Uploads.
Hashnachweis im Audit ist KEINE Freigabe des oeffentlichen PDF-Zugriffs.
Eine allfaellige Wiederherstellung dieses Zugriffs bleibt ein getrenntes,
vollstaendig gegatetes Release, nicht Bestandteil einer Bestandsvermutung.

## Fortzuschreibender Migrationsablauf

1. Pro Zielinstanz vorhandene strukturierte Daten und Belege erfassen;
   Mandant, Legacy-ID, Dokumentbindung, Hash und Signaturanhang verifizieren.
2. Test-/Nichtmaterialbelege ausschliessen; offene Belege nicht als Ausgabe
   buchen. Fehlende Belege/Zuordnungen als Prueffall erhalten.
3. Materialchef bestaetigt fuer die zwoelf historischen PROD-Uebergaben den
   aktuellen Verbleib, Menge, Zustand und gegebenenfalls Rueckgabe/Verlust.
   Fuer die sechs offenen Belege zunaechst tatsaechlichen Empfang klaeren.
4. Erst mit diesen Nachweisen einen konsolidierten Sollbestand pro
   Mandant/Artikel/Groesse/Verwahrort/Zustand bilden. Keine wiederholte
   Ueberschreibung desselben Buckets pro Einzelquittung.
5. Bestehenden `MaterialInventoryReconciliationService` mit berechtigtem
   Materialchef, Revisionen, Belegverweisen und stabilen Command-UUIDs nutzen.
   Er bucht die Differenz zum bestaetigten absoluten Bestand, nicht die Summe
   alter Quittungen; Replay muss ohne zweite Bewegung bleiben.
6. Vor echter Buchung Backup/Restoreprobe und Testkopie; zuerst DEV-Fachtest,
   dann Stage mit getrennten Zielzuordnungen. Keine PROD-ID in DEV verwenden.
7. PROD separat mit seinen zusaetzlichen Daten pruefen und nur ueber
   `CLUBUNIO-PROD-RELEASE-GATE.md` und den versiegelten Wrapper aendern.
   Rueckweg fuer Mengen ist eine nachvollziehbare Gegen-/Inventurbuchung;
   historische PDF-Dateien und Unterschriften niemals ueberschreiben.

**Offen:** tatsaechliche Inventurbestaetigung und danach Bestandsuebernahme.
Mangels nachgewiesener heutiger Mengen erfolgte kein Runtime-/Schema-/Daten-
Deployment auf DEV, Stage oder PROD. Daher auch kein PROD-Gate-Apply oder
Vertrags-Repinning; das ist kein behaupteter abgeschlossener Bestandsimport.
Bestehende Daten und Berechtigungen aller Instanzen bleiben erhalten.

## Reproduzierbarkeit und Pruefungen

- `tools/material-history-audit.py`: rootgebundener VPS-Read-only-Auszug;
  keine Accounts/Settings/verschluesselten Payloadspalten, kein Ueberschreiben.
- `tools/material-history-pdf-audit.php`: nativer privater GET-/Hashaudit,
  Read-only-Transaktion, keine Nachrichten oder Datenbankaenderungen.
- `tools/material-history-report.py`: Offline-CSV aus privaten Nachweisen;
  verifiziert Hashes erneut und kann keine Bestandsbuchung ausloesen.
- Sechs Python-Sicherheitsregressionen bestanden; PHP-Syntaxpruefung bestanden.
- DE/EN-Katalogpruefung: 3078 Schluessel erfolgreich, keine neuen UI-Texte.
- PDF-Pruefung: DEV 2/2, PROD 38/38; Datenbankschreibvorgaenge: 0.

English summary: DEV has only a non-material test receipt; Stage has none.
PROD has twelve evidenced historical handovers, six unsigned receipts and one
non-material test. All available PDF variants pass hash verification. Historical
handover evidence does not establish today's custody or condition. No opening
balances were invented, and no environment was deployed or modified. The private
case list supplies bilingual reasons; actual stock confirmation is still required.
