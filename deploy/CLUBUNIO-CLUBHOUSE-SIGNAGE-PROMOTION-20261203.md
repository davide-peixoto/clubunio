# Clubhaus Signage: Stage-/PROD-Nachzug am 03.12.2026

## Auftrag und Trennung

Benutzerfreigabe: bestehende DEV-Funktion auf Stage und PROD uebernehmen,
Demodaten ausschliesslich auf DEV/Stage belassen. Kein Schema- oder
Datenbankrefresh. Bestehende fremde Quellaenderungen und private
Konfigurationen erhalten. Kein neuer Providerjob, keine Zahlung und kein
Live-Delta-Import ausgeloest.

Gemeinsamer Funktionsumfang: Clubhaus-TV mit Menuepreisen, Tagesangebot,
Tagesspielen und Sponsoren; DE/EN, bestehende Vereinsdesign-Aktivierung und
oeffentliche Signage-Freigabe. Kein zusaetzlicher Clubhaus-Aktivierungsschalter.
Entwuerfe bleiben privat und der eigene Signage-Ausgabekanal bleibt getrennt
von Web/App. Vorschaugroesse identisch zur bisherigen Sport-Signage.

## Pakete und Fachabnahme

Quellstand `0e7911589412b30c2a052bf68f7645edcab7ab98`, native
Bestandsdateien per Dreiwegabgleich gegen den Vor-Feature-Stand erhalten.
Stage17 Dateien einschliesslich Demo-Foto; PROD16 Dateien ohne Demo-Foto,
ohne Seedskript und ohne Demodaten. Nur explizite Dateiliste; Environment,
Konfigurationscache und Composer-Lock SHA-geprueft unveraendert. Native
Lesbarkeit und benannte ACLs beim Austausch erhalten; Viewcache/FPM erneuert.
Owner-Einstieg `deploy/promote-clubhouse-signage-20261203.py`; PROD verlangt
das genaue kurzlebige Ticket des Release-Wrappers.

Lokale Regression:56 Tests/345 Assertions erfolgreich,3079 DE/EN-Schluessel
und PHP-Gruppen inkl. Platzhaltern geprueft. Bestehende Layoutabnahme:
24 Browserlayouts und zwei direkte Groessenvergleiche. Native Fachpruefung
testet Menue-Snapshots, Entwurfsschutz, Sprachvarianten, Ausverkauft,
Tagesangebot, Sponsorzeitraeume und Versionskonflikte; alle Testaenderungen
vollstaendig zurueckgerollt.

## Stage

17 Dateien installiert,15 native Rollbackchecks bestanden.
Rueckweg `/root/clubunio-releases/clubhouse-signage-stage-1796333498303594216`.
Vorherige abgebrochene Versuche wegen exakt abweichender Hostnamenpruefung
wurden automatisch vollstaendig zurueckgenommen; keine Datenaenderung daraus.

SV Sissach/Mandant1: drei neue DEMO-Karten15/16/17,20 Positionen,
Tagesangebot Bratwurst/Pommes CHF14.50 und vier klar bezeichnete DEMO-Partner.
Nur Kanal `signage`, kein Web-/App-Nachzug. Quelle ausschliesslich die drei
bekannten synthetischen DEV-Karten21/22/23; keine Mitgliederdaten exportiert.
Neue IDs referenziert, vorhandene Karten/Settings nicht ueberschrieben.
Native Pruefung:3 Demo-Karten/20 Signageartikel/4 Sponsoren, Demo-Foto nur
auf Stage, komplette Dateihashes und geschuetzte Konfiguration bestaetigt.
HTTPS DE/EN200 unter `https://stage.clubunio.com/signage/sv-sissach?mode=clubhouse`.
Marker: privates `storage/app/private/clubhouse-signage-stage-demo-20261203.json`.

## PROD-Release-Gate und Migrationsplan

Code-only, beide DDL-Pfade null. Vollstaendige gepruefte Import-Runtime
unveraendert (16 Eintraege), kein Runtime-Baselinedrift. `inspect` auf frischer
PROD-Kopie bestaetigt Schemahash
`cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc`.
Privater versiegelter Plan:
`/root/clubunio-releases/clubhouse-signage-20261203/plan.json`.
Release-ID `b1b413989c6246afa55d094ae27a695e`.

Erster vollstaendiger Kopielauf:268 Erhaltungschecks, Delta3 Inserts/98 Updates,
0Konflikte, Wiederholung0Writes, Live0Writes. Vor Deployment wegen waehrend
des Tests abgelaufener Drei-Stunden-Frische abgewiesen; PROD unveraendert.
Keine Frischegrenze/Delta-Guards abgeschaltet. Danach ausschliesslich bestehenden
freigegebenen Snapshot-Exporter lesend verwendet (100 Tabellen/56350 Zeilen),
kein Quell-/Zielimport oder Providerjob. Frischer Snapshot vom03.12.2026
21:38:32UTC unter
`/root/clubunio-svs-production/runs/e343f8b212db4a7a94eae98b212f13c9/source`.
Plan bewusst darauf nachgefuehrt, gesamter `apply`-Kopielauf erneut gestartet.

Zweiter Lauf mit frischem Snapshot: erfolgreich aktiviert am03.12.2026.
Erneut268 Erhaltungschecks, Delta3 Inserts/98 Updates nur auf der Kopie,
0Konflikte, Wiederholung0Writes, unveraendertes Schema, keine Runtimeabweichung.
Privater Beleg:
`release-checks/b1b413989c6246afa55d094ae27a695e/apply-5f9b9b2dd74a46f7962f0cfd281e8fb1/`.
Sanitisierter Beleg: `evidence/clubhouse-signage-20261203/prod-gate.json`.

PROD16 Dateien ausgeliefert,15 native Fachchecks mit Rollback bestanden.
Dateisicherung `/root/clubunio-releases/clubhouse-signage-prod-1796334258076962176`.
Konfiguration unveraendert und exakte Datei-Pins nachgeprueft. SV Sissach
Mandant12:0 Menuekarten,0 Demo-Karten,0 Sponsorlogos,0 Demo-Bilddateien;
keine echten Vereinsdaten ersetzt. Oeffentlicher Player DE/EN und CSS/JS
HTTPS200, Demo-Foto404, Health200. PROD-Einstieg:
`https://app.clubunio.com/signage/sv-sissach?mode=clubhouse&locale=de`.
Stage-Health ebenfalls200; Stage-Demoeinrichtung wiederholt:0Updates.

Getrennte parallele Stage-Rollen-MFA-Freigabe um21:39UTC hat nach unserem
Stage-Install `.env` und Konfigurationscache geaendert. Nicht zurueckgesetzt:
deren root-privater Freigabebeleg, exakte gemeinsame Vorherhashes und Dateizeiten
geprueft; nur die dokumentierte getrennte Konfigurationsaenderung akzeptiert.
Alle17 Signage-Dateien weiterhin exakt, Menues/Logos erhalten. Der Signage-
Installer selbst hatte die gesamte Konfiguration unveraendert nachgewiesen.
Diese Nachpruefung aendert keine Baselines und ersetzt keinen Release-Gate.
Native Stage-/PROD-Nachweise: `evidence/clubhouse-signage-20261203/`.

## Rueckweg

Dateisicherungen mit ausgelieferten SHA-Pins und erhaltenen ACLs gezielt
zurueckspielen, Viewcache/FPM erneuern. PROD-Rueckweg erneut durch das
verbindliche Release-Gate, kein pauschaler Datenbankrestore.
Stage-Demokarten15/16/17 bei Bedarf regulaer entziehen/archivieren und nur
die DEMO-Bildschirmkonfiguration zuruecknehmen; DEV21/22/23 bleiben erhalten.
Echte Menues, Sponsoren und persoenliche Daten auf PROD werden nicht ersetzt.
