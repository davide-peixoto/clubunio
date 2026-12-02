# Verbandsabgleich und SFV-Mitgliederdossier, 02.12.2026

PROD:489 vorhandene Dossiers um1301 fehlende Werte ergaenzt. Kein bestehender
Wert ueberschrieben, keine Adresse veraendert, keine Mitglieder angelegt und
keine Berechtigungen, Logins, Status, Rechnungsnominierungen oder Provider-
Auftraege erzeugt. DEV und Stage erhielten Code/Schema und synthetische Tests,
keine personenbezogenen Verbandsdateien oder PROD-Daten.

| Feld | Ergaenzungen |
|---|---:|
| SFV-PersonID |488|
| Passnummer |159|
| J&S-Nummer |121|
| AHV, serverseitig verschluesselt |216|
| Nationalitaet, eindeutiger bestehender Laenderkatalog |240|
| Telefon privat |42|
| Mobile |18|
| Telefon Geschaeft |11|
| E-Mail privat |6|

## Quellen, Zuordnung und Datenschutz

Zwei vom Benutzer gelieferte lokale Dateien, cp1252, Semikolon:

- `20261202_spieler.csv`:590 Zeilen;
  SHA256 `89275557c45d8e1660a4a8af54fcc914b0bc2e8fdd74f2bfe718909beac72810`.
- `20261202_mitgliederverzeichnis.csv`:588 Zeilen;
  SHA256 `ed66f76f723e59d2c06a68e8583b3ae2f8ddad09976e2896e08d75508e4aedee`.

591 unterschiedliche Kombinationen aus Name und Geburtsdatum. Verarbeitung
mit lokalen Python-Skripten; weder CSV-Zeilen noch Fotos, Namen, AHV-Werte oder
andere Datensatzwerte in Modell-/Chat-Ausgaben. Keine KI-Schnittstelle fuer
Abgleich, Zuordnung oder Fotoverarbeitung. Der PROD-Export verbleibt lokal in
ignoriertem Testing-Speicher und enthaelt fuer bestehende AHV nur einen
normalisierten Vergleichshash. APP_KEY bleibt auf dem Server. Personenbezogene
Arbeitsdateien nicht in Git oder Cloud-Artefaktviewer hochladen.

Automatisch nur eindeutige exakte Namen mit gleichem Geburtsdatum; fehlt das
Geburtsdatum, ist zusaetzlich ein bestehender Pass oder eigener Kontakt
erforderlich. Gleichnamige Kandidaten mit gleichem Geburtsdatum nur anhand
bereits vorhandener PersonID/Passnummer aufloesen. Keine unscharfe Suche und
keine Wahl allein nach aktiv/inaktiv. Mehrere Quelldatensaetze mit widerspruechlichen
IDs, bereits anderweitig belegte Identifikatoren und Bestandskonflikte werden
nicht ueberschrieben. AHV muss13 Ziffern, Praefix756 und gueltige EAN13-Pruefziffer
haben. Fehlende Nationalitaet nur bei eindeutiger Katalogzuordnung ergaenzen.

102 Quellfaelle bleiben zur manuellen Zuordnung/Pruefung:91 ohne hinreichenden
Treffer,4 mehrdeutig,3 mit Bestands-/Quellkonflikt und4 mit bereits anderweitig
belegtem Identifikator. Diese Menge ist nicht die bestehende Vertreter-Pendenzenliste.
Sechs ungueltige AHV-Angaben wurden nicht importiert; andere eindeutig belegte
Felder dieser Personen konnten dennoch ergaenzt werden.42 offene Vertreter-
Mitgliederfaelle bleiben unveraendert. Letzter erneuter Abgleich:0 Schreibkandidaten.

Die lokalen privaten Plaene/Reviewdaten liegen unter
`storage/framework/testing/association-sync-20261202/`, nicht im Repositoryindex.
Die dortigen JSON-Dateien enthalten Personendaten und sind lokal zu behandeln.

## Schema und Dossier

Migration `2026_12_02_000001_add_member_association_identifiers` fuegt
`sfv_person_id` und `js_number` hinzu. Ziffernpruefung und eindeutige PersonID
pro Mandant, bestehende `pass_number`/`ahv_encrypted` weiterverwendet.
Kein Klartext-AHV-Feld. Im Dossier sehen berechtigte Admin-/Office-Benutzer
die neuen IDs und ausschliesslich den Hinterlegungsstatus der AHV. Neue IDs
sind aus Standard-Modellserialisierung ausgeschlossen; keine automatische
Erweiterung der oeffentlichen/mobile API.

Der Import ist CLI-/PROD-gebunden, prueft Admin-/Office- sowie Mitglieder-
Lese-/Schreibrecht frisch, sperrt den Mandanten und betroffene Zeilen und
vergleicht jede vollstaendige Zeile mit ihrem serverseitigen HMAC. Jede
Ergaenzung erfordert ein weiterhin leeres Zielfeld. Eine Abweichung bricht die
ganze Transaktion ab. Audit erfasst Feldnamen, Quellhashes und Zuordnungsart,
keine neuen Kennnummern oder AHV-Werte. AHV wird erst auf PROD verschluesselt.

## SFV-Club-API

Dokumentation: https://stg-club-api-services.football.ch/swagger/index.html,
OpenAPI-Version `v26.10.20.4`. `GET /api/club/{clubId}/players` liefert getrennte
`personId` und `playerId`; `picture/{playerId}` verlangt die Spieler-ID. Deshalb
zuerst exakt eine PersonID innerhalb der konfigurierten Vereinsliste aufloesen,
erst danach das Foto abrufen. Kein erratener Fotoabruf mit PersonID.

Dossieraktion zeigt Stammverein, Qualifikation, Lizenz und Spielerstatus.
Foto ausschliesslich ueber authentifizierten Server-Proxy, private/no-store,
MIME-/Groessenpruefung, kein SVG und keine Tokens im Browser. Mandant,
Mitglieder-Leserecht, volle Backoffice-Rolle und unveraenderte PersonID nach
Providerantwort erneut geprueft; archivierte Mitglieder und Owner-Support
ausgeschlossen. Nur die zwei bekannten SFV-API-Hosts, keine Redirects.
Providerantworten/Fotos werden weder persistiert noch im Service protokolliert.
Kein automatischer Abruf beim allgemeinen Mitgliederlistenaufruf.

API kennt DE/FR/IT, kein Englisch: englische Oberflaeche bleibt Englisch,
Provider-Bezeichnungen fallen dokumentiert auf Deutsch zurueck. Trainer- und
Funktionaer-Routen existieren, sind noch nicht in dieser Spieleransicht enthalten.

**Zugangsdaten aus PHPMaker-PROD uebernommen:** Nach ausdruecklicher Freigabe
des Benutzers sieben aktive Einstellungen aus `dbo.iniWhatsApp` der getrennten
PHPMaker-PROD-SQL-Server-Datenbank ausschliesslich lesend abgerufen:
API-Basis, Application-Key/-Pass, Vereins-ID, Sprache, Saison und Saisonautomatik.
Private Prozesspipes, keine Secret-Werte in Konsolenausgaben oder lokalen
Klartextdateien. Auf ClubUnio-PROD verschluesselt gespeichert, beide Zugangsschluessel
als geheim markiert und entschluesselt gegen die Quelle verglichen. PHPMaker
unveraendert; ClubUnio DEV/Stage sowie Zeitplaene unveraendert. Kein Import eines
fluechtigen SFV-Tokens oder PHPMaker-Cron-Tokens.

**Live-Befund/offene Provider-Voraussetzung:** Die bestehende produktive
SFV-Basis `https://club-api-services.football.ch` akzeptiert die uebernommenen
Zugangsdaten: Token200, Spielplan200 und Common-IDs200. Spieler- und
Funktionaer-Route antworten404 mit leerem Body. Die vom Benutzer verlinkte
SFV-Staging-Basis antwortet mit diesen Zugangsdaten bereits am Token-Endpunkt401.
Keine automatische Umstellung der bestehenden produktiven SFV-Basis und kein
erratener Club-/Spieler-ID-Fallback. Fuer neue Clubdaten/Fotos muss SFV passende
Zugangsdaten fuer den dokumentierten Dienst oder die neuen Routen am produktiven
Dienst bereitstellen. Fotoanzeige deshalb weiter nur synthetisch verifiziert;
kein erfolgreicher Live-Fotoabruf behauptet. Keine Kontaktaufnahme mit SFV erfolgt.

## Sicherung, Auslieferung und Rueckweg

Je Umgebung neue AES256/PBKDF2-verschluesselte Vollsicherung, Entschluesselungs-
Hashpruefung, isolierte PostgreSQL-Restoreprobe und DDL-Rollbackprobe vor
transaktionaler Spaltenerweiterung. Owner-seitige DDL, keine neuen Laufzeitrechte.

- DEV-Schema: `/root/clubunio-releases/association-schema-dev-1796221191673575730`.
- Stage-Schema: `/root/clubunio-releases/association-schema-stage-1796221468733292674`.
- PROD-Schema: `/root/clubunio-releases/association-schema-prod-1796221525815167195`.
- PROD-Import486: `/root/clubunio-releases/association-fill-prod-1796221724914541239`.
- PROD-Import3: `/root/clubunio-releases/association-fill-prod-1796221827774866941`.
- PROD-SFV-Einstellungen: `/root/clubunio-releases/legacy-sfv-secrets-prod-1796222340907517364`.

Beide Datenimporte sowie die Schluesseluebernahme besitzen verschluesselten
Plan/Quelle und geprueft entschluesselbares Vorherbild. Die Schluesseluebernahme
ist PROD-/Mandant12-gebunden, verwendet frische volle Backoffice-Berechtigung
wie SettingsService, Mandant-/Zeilensperren, gebundenen Vorher-HMAC und
Transaktion; Audit enthaelt ausschliesslich Schluesselnamen, keine Werte.
Quellcodepakete je13 Dateien mit Vorherhashes und atomarem Austausch,
PHP-Lint, Route-/Viewcache, nativer QA und geschuetzten Runtime-Hashes.
Native Profilfotoaktionen auf Stage/PROD erhalten. Bei Installationsfehlern
automatischer Quellrollback; keine automatische Ruecksicherung einer laufenden DB.

Datenruecknahme nur gezielt aus den verschluesselten Vorherbildern, mit Vergleich
gegen den Importzustand und Schutz nachtraeglicher manueller Aenderungen.
Spalten nicht blind entfernen. Vollrestore nur nach abgestimmtem Wiederanlauf.

## Pruefungen

-10 lokale synthetische Python-Tests fuer Zuordnung, Konflikte, AHV, Adressen und
  doppelte Kandidaten; reale Daten nur lokal verarbeitet.
-4 SFV-Service-/Renderingtests mit17 Assertions und HTTP-Fakes.
- Native PostgreSQL-QA: je10 DEV/Stage-,14 PROD-Pruefungen, alle Schreibvorgaenge
  zurueckgerollt. Einschliesslich Rechteentzug waehrend HTTP, Fremdmandant,
  Archiv, PlayerID-Aufloesung, AHV-Verschluesselung, Stale-Plan und Ueberschreibschutz.
- DE/EN-Katalogpruefung:3078 Schluessel. Gezielte SFV-/Billing-Regression:
  insgesamt64 Tests/723 Assertions gruen.
- Reale PROD-Verifikation:2456 Dossiers erneut lokal verglichen,0 weitere
  Schreibkandidaten,42 bestehende Vertreter-Pendenzen. Live-SFV-Authentifizierung
  und vorhandene Spielplan-/IDs-Routen200; neue Clubrouten404, Staging-Token401.
  Synthetische Foto-/Dossierpruefungen ersetzen keine erfolgreiche Live-Abnahme.
