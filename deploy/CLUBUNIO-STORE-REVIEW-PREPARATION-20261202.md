# ClubUnio: Branding und isolierte Store-Reviewvorbereitung · 02.12.2026

Benutzerauftrag: ClubUnio in allen Apps, insbesondere Vereinsbuilds, sichtbar
machen; eigene Reviewlogins und spaetere Screenshots/Marketing-/Storetexte
vorbereiten. Stores werden anschliessend gemeinsam bearbeitet. Keine
Store-Aenderungen und keine PROD-Daten-/Konfigurations-/Codepromotion in diesem
Paket. Der neue verbindliche PROD-Importvertragsgate bleibt erforderlich fuer
jeden spaeteren PROD-Release; dieses Paket fuehrt keinen aus.

## Mobile

Im eigenen Mobile-Repository umgesetzt: globale dezente U-/Powered-by-Signatur,
U-Badge unten rechts auf generierten Vereinsicons, native ClubUnio-Startbild-
Signatur fuer Core/Custom, DE/EN/FR/IT/PT. Keine fremden Inventarkatalog-/
Plugin-/Lockaenderungen pauschal uebernehmen. Core/Custom nativer Markenvertrag,
Vereinslogo und Farben bleiben erhalten. Details/Buildnachweise/Abnahmegrenzen:
`C:\ClubUnio\mobile\docs\SUPPLIER-BRANDING-STORE-PREPARATION.md`.

Core Android0.1.0(23), SVS-Test Android2.0.0(4) lokal erfolgreich gebaut.
Debug/ohne persoenliche Firebase-Datei, nicht verteilte Releasekandidaten;
kein nativer iOS-Build auf Windows. Updatekataloge unveraendert: kein neuer
erreichbarer Testlink und kein Livegang. Keine neuen Store-/Signieridentitaeten.

## Tatsaechlich auf Stage vorbereitet

Stage-App `/home/runcloud/webapps/ClubUnioStage`, DB `clubunio_stage`, natives
Schema `clubunio`. CLI-Werkzeuge verweigern andere Appwurzeln/DBs.

| Objekt | Nachweis |
|---|---|
| Eigener Reviewmandant | 184, `clubunio-store-review`, `ClubUnio DEMO · Store Review` |
| Mitglieder | 6 rein synthetische Personen, Adressen und `example.invalid`-Adressen |
| Team | Demo Juniors, Saison2026/2027,4 Spieler/2 Trainer |
| Termine | 4 synthetische Trainings relativ zum02.12.2026; vor Review aktualisieren |
| Reviewer | `review.apple@clubunio.com`, `review.google@clubunio.com` |
| Rechte | regulaerer Trainer/Portal, genau eine Mandantenmitgliedschaft je Reviewer |
| Eigenes Mitglied | je ein bestaetigter Self-Link zum synthetischen Trainer |
| Module | Spesen, Mitglieder, My Teams, Teamplanung, Chat im eigenen Mandanten |
| Ablage | neuer mandanteneigener privater Managed-Storage; keine Kundenschluessel |
| Aktivierung | **lokale Reviewkonten deaktiviert; Keycloak noch nicht angelegt/verknuepft** |

Anlage ueber PlatformAdministrationService mit bestehendem autorisiertem
Betreiber, zusaetzlicher Audit `review.stage.prepare`, Transaktion und
Advisory-Lock. Kein Kundenimport, keine Provider-/Mail-/Pushjobs. Keine
bestehenden Kundenmandanten/Revieweridentitaeten ueberschrieben. Registrierung
im Demoverein deaktiviert. Keine Bankzahlungen oder echte Rechnungsbelege.

Private Vorbereitung: `/root/clubunio-review/stage/credentials.json`, Ordner0700,
Datei0600. Enthaltene generierte Kennwoerter sind bisher nur reserviert, **keine
funktionierenden IdP-Zugangsdaten**. Keine Ausgabe/kein Git/keine Storefelder.
Die separat zufaellig gesetzten lokalen DB-Passwoerter sind kein Loginersatz;
Keycloak-only bleibt aktiv. Gegenwaertig fehlt ein freigegebener
Keycloak-Provisionierungs-/Administrationszugang. Der konfigurierte
Migrationsclient hat kein verfuegbares Secret; kein Bootstrap-Admin, kein
IdP-Neustart, kein MFA-Abbau oder anderer Auth-Bypass durchgefuehrt.
Benutzer nach sicherem Ablageort gefragt. Browserinventar enthaelt keinen
bereits geoeffneten Keycloak-Verwaltungszugang; keine anderen Konten veraendert.

## Werkzeuge und Wiederholung

- `tools/prepare-stage-store-review.php`: standardmaessig Rollback/dry-run,
  Anlage nur `--apply`; wiederholter Apply bestaetigt eigenes Manifest statt
  bestehende Konten/Dateien zu ersetzen. Namenskollision oder fehlendes
  Eigentumsmanifest bricht ab. Kein generischer PROD-Seeder.
- `tools/prepare-stage-store-review-storage.php`: nur dieser synthetische
  Mandant, keine vorhandene fremde Ablage ersetzen; Anlage nur `--apply`.
- `tools/check-stage-store-review.php`: read-only; kontrolliert Manifest,
  exakte Mandantenisolation/Trainerrolle, Selflinks, erwartete Fixturezaehler,
  inaktive Reviewer bei ausstehendem IdP und Managed-Ablage.

Repositoryschema `clubora.` wird fuer die native Stage-Ausfuehrung ausschliesslich
in diesen explizit gewaehlten CLI-Dateien zu `clubunio.` adaptiert, danach
PHP-Lint und SHA/Dateivergleich vor SCP. Die Appwurzeln-/DB-/Slug-Grenzen nicht
entfernen. Werkzeuge wurden als temporäre CLI-Dateien unter `/tmp/` ausgefuehrt,
kein Applikationsdeployment. Urspruenglicher Metadateninspektor war nur
Diagnosehilfe und wurde nicht zum Produkt-/Dauerendpunkt gemacht.

Native Abnahme02.12.2026: Anlage erfolgreich; Wiederholung `changed=false`;
Storage `provider=managed, own_private_destination=true, can_upload=true`;
Read-only-Nachpruefung `passed=true`, Mitglieder6, Teams1, Staff2, Spieler4,
Termine4, isolierte Reviewer2, Zustand `pending_keycloak`.
Keine Scanner-/Dateiupload-/Geraeteloginabnahme behauptet.

## Naechste konkrete Schritte

1. Freigegebenen Keycloak-Zugang erhalten; reservierte Konten kollisionsfrei
   provisionieren, Issuer/Subject exakt lokal verknuepfen und erst dann
   aktivieren/auditieren. Kein Zugriff auf echte Kunden-/Plattformdaten.
2. Auf finalem iOS-/Android-Build frisch anmelden, Modulablaeufe pruefen,
   synthetische Belege/Unterhaltungen und immer aktuelle Termine vorbereiten.
3. Core kann Stage/Demoverein184 verwenden. SVS-Test ist absichtlich weiter
   DEV4/Stage3-gebunden. Fuer eine produktive Vereins-Storeeinreichung zuerst
   kompatiblen, datenschutzgerechten Reviewzugang abstimmen; keine heimliche
   Ausnahme vom festen Markenvertrag. Nicht184 in SVS-Test freischalten.
4. Echte neue Screenshots und Metadaten gemeinsam abnehmen. Unterlagen in
   `mobile/store/`: DE/EN-Texte mit geprueften Laengen, Reviewablauf, Shotliste,
   lokale Icon-/Titelgrafikexporte; kein erfundenes UI als Screenshot.
5. Supportadresse/Datenschutz-/Loesch-/Support-URLs live pruefen, Storeangaben
   und tatsaechliche Datenverarbeitung/aktivierte Funktionen abgleichen.
6. Anschliessend gemeinsam Stores pflegen, passende signierte Binärdateien
   verwenden. Keine Veroeffentlichung/Laenderausweitung aus diesem Auftrag
   ableiten. Neues PROD-Release nur ueber den verbindlichen Releasegate.

Bei Abbruch/Ruecknahme Reviewkonten deaktiviert lassen; nur die dokumentierten
synthetischen Objekte gemaess Manifest ueber normale Verwaltungswege stilllegen.
Keine pauschale Tabellenbereinigung/Loeschung oder Kundendatenaktualisierung.
Private Zugangsdaten bei spaeterer Aufgabe des Reviews kontrolliert rotieren.
