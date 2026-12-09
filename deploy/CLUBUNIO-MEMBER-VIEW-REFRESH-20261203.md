# Mitgliederdossier nach Bearbeitung aktualisieren, 03.12.2026

## Ursache und Verhalten

Die Bearbeiten-Aktion speichert ueber MemberService. Dieser laedt im eigenen
Schreibvorgang eine frische Member-Instanz; die Instanz der Dossierseite blieb
dabei unveraendert. Die Daten waren gespeichert, aber Infoliste, Titel und
bereits geladene Lookup-Beziehungen konnten im selben Renderzyklus noch den
alten Stand anzeigen.

Ein After-Hook der erfolgreichen EditAction aktualisiert jetzt die vorhandene
Seiteninstanz einschliesslich ihrer geladenen Beziehungen mit `refresh()`.
Dadurch verwenden Infoliste, Name/Titel, Kontaktlinks, Status-/Mitgliederart-
Bezeichnungen und eine weitere Bearbeitung den gespeicherten Stand. Kein
Redirect, kein vollstaendiges Browser-Neuladen und kein Austausch der referenzierten
Instanz erforderlich. Der Hook gibt keine Modelldaten als Action-Ergebnis zurueck.
Bei fehlgeschlagenem Speichern wird der Erfolgs-Hook nicht ausgefuehrt.

Keine DDL, realen Datenkorrekturen, Rechteaenderungen, Providerfreigaben oder
neuen UI-Texte. Vorhandene native Profilfotoaktionen bleiben durch einen
gezielten Blockaustausch erhalten.

## Tests und Auslieferung

- Fehler zuerst DE/EN reproduziert: gespeicherter neuer Wert, aber alte
  Seiteninstanz. Nach Korrektur71 Tests/437 Assertions gruen; Geburtsdatum,
  Statusbeziehung, Titel, Nominierung, Versionsstand und zweite Bearbeitung
  ohne Reload geprueft.3078 DE/EN-Schluessel erfolgreich geprueft.
- Native PostgreSQL-Abnahme je17 Pruefungen mit synthetischen Daten und
  vollstaendigem Rollback. Prueft dieselbe schon referenzierte Infoliste,
  beide geladenen Lookup-Beziehungen, Kontaktdaten, Titel, Version und
  wiederholtes Speichern. Kein Provider-HTTP.
- Zwei Quelldateien je Umgebung: ViewMember und nativer QA-Helfer.
  Vorherhash, atomarer Austausch, benannte ACLs, nativer App-Benutzer und
  geschuetzte ENV-/Config-/Composer-Hashes; keine Konfigurationspromotion.
- PROD ausschliesslich durch den verpflichtenden SVS-Release-Gate:
  Code-only, keine DDL; Snapshot separat durch den vorhandenen lesenden
  Exporter erzeugt und privat hashverifiziert uebertragen. Kein vorgelagerter
  Live-Import oder neuer Providerjob. Frische PROD-Kopie fuer Schemaabnahme
  und erneuter Kopie-/Delta-/Erhaltungstest vor Live-Deploy.
- Auf DEV, Stage und PROD ausgeliefert. PROD-Gate aktiviert:257
  Erhaltungspruefungen, Delta0 Inserts/Updates/Konflikte, Wiederholung0Writes,
  keine Runtime-Baselineabweichung;184 unveraenderte Migrationen. Native
  PROD-Abnahme17 Pruefungen gruen, ausgelieferte Dateihashes verifiziert,
  oeffentliches HTTPS `/up` liefert200. Reale Mitgliedsdaten nicht bearbeitet.

Quellcommit: `7b2d6e1d3b2795dc254c76fcb6e20777c5bc97c3`.
Release-ID: `890d68b1c91446728d84dda95d162807`.
Privater Plan: `/root/clubunio-releases/view-member-refresh-20261203/plan.json`.
Private Belege: `/root/clubunio-svs-production/release-checks/890d68b1c91446728d84dda95d162807/`.
PROD-Quellvorherbild: `/root/clubunio-releases/view-member-refresh-prod-1796308990081789806`.
Sanitisierter Beleg: [Release-Evidence](evidence/member-view-refresh-20261203.json).

## Rueckweg

Vorherbilder liegen root-privat in `view-member-refresh-<ziel>-<zeit>`.
Quellrollback nur nach Vergleich gegen den ausgelieferten Stand; UID/GID,
Mode und benannte ACLs erhalten. PROD-Ruecknahme erneut durch geprueften
Release-Wrapper. Keine Datenbankruecksicherung oder Ruecknahme von manuellen
Mitgliederaenderungen.
