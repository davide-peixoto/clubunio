# DEV, Stage und PROD: main-Nachzug am 09.12.2026

Dieser Bericht dokumentiert den damaligen Release. Der aktuelle Ablauf nutzt
ClubUnio-PROD-Daten. [Aktueller Releaseablauf](CLUBUNIO-PROD-RELEASE-GATE.md).


## Freigegebener Anwendungsstand

Backend-main `0ae9a22f113973015412715356a77010cc1715a2`, geprueft durch die
vollstaendige Offline-Regression sowie die GitHub-Workflows Offline, Platform
Owner und PROD-Importkompatibilitaet. Der anschliessende Releasecommit enthaelt
Deployhelfer, Schutztests und Belege; keinen weiteren Anwendungscode.

| Instanz | Gepruefte Release-Dateien | Native Kopiechecks | Erhaltene Tabellen | Stand |
| --- | ---: | ---: | ---: | --- |
| DEV / Pi / SV Sissach4 | 224 | 82 | 358 | ausgeliefert, HTTPS und Sprachen bestanden |
| Stage / SV Sissach3 | 169 | 84 | 361 | ausgeliefert, HTTPS und Sprachen bestanden |
| PROD / SV Sissach12 | 159 | 84 | 362 | ausgeliefert, Gate/HTTPS/Sprachen und Bildhashes bestanden |

Alle main-Migrationen waren bereits in den drei Migrationsregistern vorhanden.
Code-only: keine DDL, kein migrate-Aufruf, kein Live-Delta und keine Auffrischung
von Mitgliederdaten. Fehlende historische Definitionsdateien auf DEV ergaenzt,
bestehende native Migrationsdefinitionen erhalten.

## Zusammenfuehrung und Konfiguration

Der Quellvergleich umfasst die vorhandenen Anwendungsdateien und versionierten
oeffentlichen Assets. Die Umgebung besitzt bewusst native Erweiterungen;
ein blindes Ersetzen durch den Repositorybaum wuerde diese verlieren.
Die Releases enthalten den main-Anwendungsstand mit geprueften Adaptern:

- PostgreSQL-Schema `clubunio` statt des Offline-/Quellschemas `clubora`.
- Bestehender expliziter PROD-Guard, Fotos/Avatare und historische Trainingsplaene.
- Staerkere OIDC-Sitzungspruefung, native Domaenen und Stage-Push-Pilotgrenzen.
- main-Anmeldeprovider mit der passenden Registrierung im AppServiceProvider.
- main-API-Vertraege, Website-Team-/Organisationsdaten, UI- und Marketingassets.
- DE/EN-Kataloge semantisch zusammengefuehrt; bekannte Zeichenkodierungsfehler
  in Quelltexten auf den korrekten main-Text gebracht. Keine Benutzereingaben ersetzt.
- Marketing-Login bleibt auf der jeweiligen Umgebung (`/login`).

Private `.env`, Datenbank-/Providerkonfiguration, Mail, ERP und Composer-Lock
erhalten. DEV/Stage bleiben am Pi-ERP; keine Anbindung an PROD-ERP.
Der vorhandene WebAuthn-Zusatz in den nativen Dependencies bleibt installiert.
Einzige gezielte Cache-Konfigurationsaenderung ist der Auth-Providerdriver
`clubunio-account`; der Builder prueft die restliche Konfiguration auf Gleichheit.
Keine neuen Scheduler-/Providerjobs, Freischaltungen, echten Mails oder Zahlungen.
Der private SvsDeltaImporter wird nicht in die Webruntime kopiert.

## Ablauf und Tests

Root-private Pakete unter `/root/clubunio-releases/main-ENV-20261209/`:
exakte Ausgangs-/Zielhashes, geschuetzte Konfigurationshashes und Kopie-QA an die
Hashes von Paket, QA und Ownerhelper gebunden. Backup und Wiederaufnahme behalten
Vorherbilder und unterbrochene temporaere Dateien privat. Fehler rollen nur die
eigenen Dateiaenderungen zurueck; Wartungsmodus wird beendet.

Die Kopie-QA prueft unter anderem eindeutige Mitglieder-/Elternzuordnung,
Trainer-/TL-Auf- und Rueckstufung, Erhalt manueller Rechte und Sperren, unbekannte
E-Mail ohne Konto/Mail, OIDC-Appcallback/Token/Kontext und DE/EN-App-Rueckweg.
Hinzu kommen API-Rollen-/Teamvertraege, Datenschutz, Trainingsperioden,
Organisationsfunktionen und oeffentliche HTTP-Routen. Alle synthetischen
Fachfixtures werden zurueckgerollt; Fingerprints aller Tabellen bleiben gleich.
Providertransport ist gesperrt. Dumps werden verschluesselt und vor Restore
entschluesselt verifiziert; isolierte Kopie-Datenbanken werden entfernt.

Lesbarkeit aller inventorisierten Anwendungsquellen als echter App-Benutzer:
2'361 Dateien auf DEV und je2'311 auf Stage/PROD. Ein bestehender Stage-ACL-Fehler am
Ereignisverzeichnis gezielt behoben, ohne Zugriff fuer andere Webapps zu erweitern.
Bootstrap, Datenbankrolle und API-Vertrag ebenfalls als App-Benutzer geprueft.
Sprachpruefung auf der Kopie und danach in der Live-Runtime erfolgreich.

Nachtests: `/up`200, `/login`302, anonyme Website-API401, CSS/JS und DE/EN-Bilder200.
DE/EN-Callback302, signierte App-Fortsetzung200, manipulierte Signatur403;
Cache-Control/Referrer-Policy und App-URI geprueft. Keine echte Registrierung
oder Provideranfrage durch die Nachtests.

Vite mit den gesperrten npm-Dependencies frisch aus dem main-Anwendungsstand
gebaut und ein zweites Mal bytegleich reproduziert. Das auf DEV fehlende und
auf Stage/PROD aeltere Build wird gemeinsam mit den Quellpaketen nachgezogen:
Manifest, App-CSS/JS und Social-Studio-CSS/JS samt dynamischem Canvas-Bundle.
Alte gehashte Assets bleiben fuer bereits geoeffnete Browser erhalten.
Nachtests laden das neue Manifest und pruefen jede referenzierte Datei per HTTPS.
Die versionierten React-/Owner-/Workspace-Bundles sind ebenfalls Teil des
vollstaendigen Quell-/Assetvergleichs; keine lokale Entwicklungsserver-URL.
Alle196 freigegebenen DE/EN-Anleitungsbilder anhand der versionierten Manifeste
verglichen: Stage/PROD bereits exakt,50 auf DEV fehlende Bilder ergaenzt.
App-Benutzer kann die Bilder aufloesen; HTTPS prueft die echten Bildhashes.
Keine Videos, Mitgliederfotos oder Uploads uebertragen. Die Bildpruefung respektiert
die bestehenden HTTP-Limits durch begrenzte Parallelitaet und Requestabstand;
429 wird zeitversetzt wiederholt, niemals als erfolgreicher Bildtest gewertet.

## PROD-Gate

Nur der bestehende autorisierte Exporter hat einen frischen, lesenden Snapshot
erstellt; Abschluss `2026-12-09T16:09:43+00:00`. Kein normaler Live-Importer als
Vorbereitung. Importer-Ausgang mit allen16 freigegebenen Runtimehashes ohne Drift.

Erste Vorpruefung `a6b2080aeb8f4d5b916ac21bc763de75`: 285 Erhaltungspruefungen,
Delta0/0, Wiederholung0Writes,95 native Integrationstabellen und Konflikt-/Trigger-
Rollback bestanden. Der Beleg `prod-copy-replanned.json` dokumentiert einen vor
Ticket/Live-Deployment beendeten Zwischenlauf: Vite-Assets noch ins Paket aufnehmen;
Kopien entfernt, Importfreigabe und PROD unveraendert. Vollstaendiges Paket danach
erneut per Kopie-QA geprueft; finaler Plan `6f019eefb703441a9e6a715bd0ae152b`.
Der finale apply wiederholt den vollstaendigen Kopie-/Importtest mit den finalen
Artefakten; ein frueherer check wird nicht als Deploypermit wiederverwendet.

Schema vor/nach identisch, SHA256
`2b17f9e420616e62670e71ccde40970255fed74ed25fdc6ed698c7810c0054cf`.
Ownerkommandos verlangen das kurzlebige, exakt gebundene Wrapper-Ticket.
Der Wrapper pinnt den Importvertrag erst nach tatsaechlichem Schema-/Runtimeabgleich.
Finales apply erfolgreich:285 Erhaltungspruefungen,95 native Integrationstabellen,
Delta0/0, Wiederholung0Writes, keine Konflikte/Reviewfaelle. Alle16 geplanten
Runtimehashes tatsaechlich installiert und verifiziert; Vertrag gepinnt und
Importfreigabe aktiv. Kopien entfernt,199 Migrationen und Schema unveraendert.

## Belege und Wiederholung

[Sanitisierte Belege](evidence/main-promotion-20261209/) enthalten nur technische
Zaehler, Hashes und Testresultate. Keine Snapshots, personenbezogenen Datensaetze,
Secrets oder cached config im Repository. Private Pakete/Backups und vollstaendige
Gatebelege bleiben auf dem jeweiligen Server.

`deploy/main-promotion/owner.py` und `qa.php` sind releasespezifisch;
`tools/main-runtime-promotion.py` transportiert das zuvor separat gepruefte Paket.
Prepare benoetigt die private Inventur und die geprueften Kandidaten dieses
Releases; alte QA-Belege sind nach Artefaktaenderung oder nach3Stunden ungueltig.
PROD kann ausschliesslich ueber den installierten Release-Wrapper angewandt werden.
`tools/verify-main-runtime-promotion.py ENV` prueft Quellhashes, geschuetzte Dateien,
Sprachen und HTTPS ohne Registrierungs-POST oder Provideraufruf.

Zusaetzliche Schutztests:2 Dateipfadtests und17 PROD-Gatetests bestanden.
Vor jedem Push bleibt der vollstaendige isolierte Pre-push-Lauf verbindlich;
GitHub prueft die neuen Dateipfadtests ebenfalls im Release-Gate-Workflow.
Android31 bleibt interner Test; dieser Webrelease erzeugt keinen neuen Appbuild.
