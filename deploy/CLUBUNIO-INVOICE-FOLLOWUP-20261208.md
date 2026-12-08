# SV Sissach PROD: Betrags- und Kalenderjahres-Nachpruefung (08.12.2026)

## Fachlicher Befund

Alle20 verbliebenen Betragsabweichungen und307 Kalenderjahresbeitraege anhand
frischer Bexio-Originaldaten geprueft (327 Belege,435 lesende GET-Antworten).

- 19 urspruenglich aus dem Altbestand importierte Einzelpositionen weichen von
  Bexio ab. Preise, Positionsrabatte und absolute Beleg-Rabatte lassen sich
  jeweils vollstaendig und rappengenau aus dem Original herleiten. Menge1,
  keine Steuer, keine Rundung, keine optionalen oder mehreren Preispositionen.
- Alle19 Positionen sind seit dem Erstimport finanziell unveraendert: gleiche
  Erstellungs-/Aenderungszeit und alle drei Feld-HMACs stimmen mit der geschuetzten
  letzten Import-Baseline ueberein. Keine manuelle finanzielle Bearbeitung ersetzt.
- Der20. Fall ist ein Storno: die inaktive Originalposition stimmt bereits mit
  Bexio ueberein. Der Vergleich aktiver Positionen gegen den urspruenglichen
  Stornobetrag erzeugte einen Fehlalarm. Betrag und Inaktivierung bleiben erhalten.
- Alle307 Kalenderfaelle sind Passivbeitraege2020-2025 mit ausdruecklichem Zeitraum
  01.01.-31.12.; eindeutiges Titeljahr und Leistungsjahr stimmen ueberein.
  235 bezahlt,72 storniert. Keine offene Forderung daraus. Jahreszahlen:
  2020:79,2021:67,2022:49,2023:49,2024:35,2025:28.
- Diese307 Belege sind fachlich bestaetigte Kalenderbeitraege, keine unbelegten
  Zuordnungen zu einer Juli-Juni-Fussballsaison. `season_id` bleibt unveraendert;
  Originalperioden in Metadaten/PDF bleiben erhalten. Der Klassifizierer bestaetigt
  sie nur mit ausdruecklicher `separate`-Regel, passender Jahresperiode und ohne
  widerspruechliche Angaben. Rechnungsdatum allein ist kein Zuordnungskriterium.

## Schutz und Wiederholung

Der Betragsmodus ist explizit an den versiegelten Datensatz gebunden. Nur native
Altimport-Rechnungen mit unveraenderter finanzieller Feldbaseline sind geeignet;
Vorschau und Apply bleiben HMAC-gebunden. Fehlende Baseline, lokale Aenderung,
Steuer, unklare Rabatte oder unvollstaendige Originalwerte erhalten den Bestand.
Jede der19 Korrekturen erhaelt einen eigenen Auditbeleg mit Quell-/Planhash und
dem vollstaendigen neuen Brutto-/Rabatt-/Netto-Tupel.

Der bestehende One-way-Importer behandelt dieses auditierte finanzielle Tupel
als lokal verbindlich. Unveraenderte Quelle wird weiterhin normal verarbeitet;
exakte Konvergenz ist erlaubt. Jede abweichende finanzielle Quellaenderung stoppt
atomisch zur Pruefung, auch wenn das einzelne Feld bei der Korrektur gleich blieb.
Keine Feldbaseline neu geschrieben oder Delta-Sperre abgeschaltet.
Vertretungen, Zahlungseingaenge, Status, Archivierung, Rechte und Mandanten erhalten.

## Kopieabnahme

Frischer verschluesselter vollstaendiger PROD-Dump, Restore unter separater
App-Rolle ohne Zugriff auf `migration_control`. 19 Betragskorrekturen,1 bestaetigter
Storno,307 bestaetigte Kalenderperioden,0 verbleibende Betragsabweichungen innerhalb
der Auswahl. 366 fachliche Erhaltungsfingerprints bestanden; vollstaendiger Rollback
ueber362 Tabellen identisch. Wiederholung0Writes,0 Provider-/Mailoperationen.

Auf der bereinigten Kopie anschliessend vorhandenen Delta-Merge und Wiederholung
geprueft: korrigierte Brutto-/Rabatt-/Netto-Werte, Mitglieder, Kategorien, Saisons,
Dokument-/Zahlungsstatus und Beitragsmarkierungen vollstaendig erhalten.
Separater nativer Negativtest blockiert eine abweichende finanzielle Quelle samt
Rollback von Rechnungsdaten, Laufhistorie und Feldbaseline.

47 gezielte Offline-Tests/761 Assertions,17 Wrapper-Schutztests und3'092 DE/EN-
Schluessel bestanden. Vollstaendiger isolierter Offline-Lauf vor jedem Push ueber
den verpflichtenden Hook; exakten neuen GitHub-Status anschliessend kontrollieren.

## Produktiver Abschluss

Code `3c3212d8eb4bc50cf2f3367777f522194296b53a`, Release
`a5b370e6702c46f9a1e6e2a05ca5aad3`, Apply
`apply-784a1be399d249478f6a5131342f3859`: normaler Wrapper erfolgreich aktiviert,
Schema199 unveraendert,285 native Erhaltungspruefungen bestanden.

PROD: genau19 Positionen finanziell korrigiert und19 Revisionen samt Auditbelegen
angehaengt,0 Status-/Zuordnungs-/Saldoaenderungen. 366 Erhaltungsfingerprints,
Planhashgleichheit zwischen Kopie und PROD und Wiederholung0Writes bestanden.
Unabhaengig als tatsaechlicher App-Benutzer alle19 finanziellen Audit-Tupel und
307 unveraenderte Saisonfelder kontrolliert; lesende Nachvorschau0Writes und
0 Betragsabweichungen innerhalb der geprueften Auswahl. Zwei betroffene Original-
PDFs mit HTTP200/gueltigen PDF-Bytes, HTTPS /up200. Vier Runtime-Dateien undzwei
Importer-Overrides exakt, geschuetzte Konfiguration unveraendert. Importfreigabe
an exakte Releasehashes gebunden; Live-Delta nicht gestartet, Ledger weiterhin53.
Kopiemerge4 Inserts/91 Updates/0 Konflikte, Wiederholung0Writes; alle temporaeren
Datenbanken entfernt. Sicherungen, Originalabrufe und Detailbelege bleiben privat.

Komplette isolierte Offline-Regression fuer den Codecommit vor Push bestanden:
2'881 Tests/155'227 Assertions;1'296 bestehende native Opt-ins offline ausgelassen
und durch die separaten nativen Releasepruefungen ergaenzt. Der dokumentierende
Push durchlaeuft nochmals den verpflichtenden vollstaendigen isolierten Hook.
[Sanitisierter Releasebeleg](evidence/prod-invoice-followup-release-20261208.json).
 Eine unklare Altperiode des stornierten Einzelbelegs bleibt
unveraendert. Keine Zahlungen, Nachrichten, neuen Providerjobs oder Live-Delta-Laeufe.
