# Enger Delta-Auditfall und Release-Bootstrap (08.12.2026)

Dieser Bericht dokumentiert den damaligen Release. Der aktuelle Ablauf nutzt
ClubUnio-PROD-Daten. [Aktueller Releaseablauf](CLUBUNIO-PROD-RELEASE-GATE.md).


## Befund

Der frische Quellsnapshot enthaelt ein neues PHPMaker-Konto. Der bestehende
freigegebene Import wuerde es wie bisher inaktiv mit leerem Passwort und ohne
Portalzugriff anlegen. Der native Trigger `register_member_audit_actor` ergaenzt
bei der neuen Vereinsmitgliedschaft einen Eintrag in `tenant_audit_actors`.
Dieser Eintrag erteilt keine Anwendungsberechtigung; er sichert Audit-Fremdschluessel.

Der bisherige Delta-Importer und Release-Wrapper schuetzen die gesamte Audittabelle
als unveraenderlich. Dadurch stoppen auch korrekt erzeugte neue Mitgliedschafts-
Attributionen. Der Kopiefehler besteht bereits ohne Rechnungsbereinigung.
PROD wurde durch die Diagnose nicht veraendert.

## Vorbereitete Korrektur

Bestehende Auditeintraege werden weiterhin vollstaendig je Zeile gehasht und
muessen unveraendert bleiben. Zusaetzliche Eintraege sind ausschliesslich erlaubt,
wenn derselbe Merge das Konto neu angelegt und genau dessen Mitgliedschaft
importiert hat. Konto bleibt inaktiv, api_only=false, Passwort leer und
portal_enabled=false. Attribution muss origin=membership und ohne Support-
Session sein. Alle anderen Ergaenzungen stoppen und rollen Daten plus Ledger
zurueck. Keine Baseline wird zur Freigabe neu gesetzt.

Der Release-Wrapper prueft dies unabhaengig nochmals anhand der Vorher-Account-
IDs, der inaktiven Kontoflags, der Mitgliedschaft, beider Importledger-Eintraege
und der exakten Anzahl neuer Attributionen. Alle uebrigen nativen Tabellen,
Felder und bisherigen Konflikt-/Schemaguards bleiben geschuetzt.

Schutztests umfassen unerwartete Audit-Ergaenzungen, geaenderte/entfernte
bestehende Eintraege, neue inaktive Mitgliedschaft, Wiederholung 0 Writes sowie
den weiterhin zurueckgerollten unerwarteten nativen Trigger-Seiteneffekt.

## Notwendige Betreiberentscheidung

Der bestehende Release-Vertrag verlangt eine Wrapper-Erweiterung durch den
bisherigen Wrapper. Dessen Kopiemerge scheitert aber bereits an diesem Auditfall;
er kann daher auch seine eigene Korrektur nicht produktiv freigeben.

Vorbereiteter einmaliger Ausnahmeweg: Nur den separat auf frischer PROD-Kopie
geprueften und per Hash versiegelten Wrapper installieren. Danach die ebenfalls
versiegelten Importer- und Rechnungskorrekturen wieder ueber dessen vollstaendigen
normalen inspect/check/apply-Ablauf mit erneuter Kopie-, Delta-, Wiederholungs-
und Datenerhaltungspruefung ausrollen. Kein direkter Rechnungs-Apply, keine
Guard-Abschaltung, kein Live-Delta als Teil des Releases.

Betreiberfreigabe am08.12.2026: "Ok, dann fixen und Rechnungen anpassen".
Der gepruefte Wrapper wurde einmalig installiert; weitere Ausfuehrung wieder
ausschliesslich ueber den normalen Release-Wrapper.

## Abnahme des vorbereiteten Kandidaten

17 Offline-Schutztests bestanden. Neuer Wrapper ausschliesslich im Check-Modus
auf frischer PROD-Kopie: 285 native Erhaltungspruefungen, Merge 3 Inserts /
91 Updates / 0 Konflikte, Wiederholung 0 Writes. Native Integration bestaetigt
neue inaktive Mitgliedschaft inklusive Audit, Erhaltung bestehender Rechte,
Vertretungen, Elternnachweise und Einstellungen sowie atomaren Rueckweg bei
Konflikten/unerwarteten Triggeraenderungen. Schema199 unveraendert,
keine Runtime-Baselineabweichung, alle Kopie-DBs entfernt.

Privater Nachweis: `release-checks/a33df1d9be934150a8f5fb13960a539c/check-867570e000a34430aecffbcaadf52823/proof.json`.
Bootstrap mit Betreiberfreigabe ausgefuehrt; der produktive Wrapper entspricht
dem geprueften Kandidaten. Keine permanente Ausnahme eingebaut.

## Produktiv aktiviert

Der normale Release-Wrapper hat den gepaarten Importer-Fix und die gepruefte
Rechnungsbereinigung unter Release ec9aaebeb19b4a49871a21cccad50945 aktiviert.
Bestehende lokale Werte erhalten, Kopie-Delta plus Wiederholung erfolgreich,
PROD-Ledger53 unveraendert. Kein Live-Import und keine Kontenaktivierung im
Release. [Produktiver Beleg](evidence/prod-invoice-reconciliation-release-20261208.json).
