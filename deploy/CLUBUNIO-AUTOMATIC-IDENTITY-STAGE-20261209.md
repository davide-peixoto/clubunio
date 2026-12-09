# Automatische Vereinszuordnung auf Stage — 08./09.12.2026

Nachtrag09.12.2026: Der zunaechst Stage-only gepruefte Stand ist inzwischen auf
DEV4 und PROD12 nachgezogen, inklusive Server-/App-Rueckweg. Die unten genannten
Umgebungsgrenzen beschreiben den urspruenglichen Stage-Release.
[Aktueller Gesamtnachweis und App-Buildgrenzen](CLUBUNIO-IDENTITY-RETURN-20261209.md).

Betreiberpraezisierung: Mitglieder, Spieler, Eltern, Trainer und technische
Leiter automatisch aus aktuellen Vereinsdaten zuordnen; bei jedem Login erneut
pruefen und weggefallene Sportfunktionen zurueckstufen. Die ausdrueckliche
Ergaenzung erlaubt auch technische Leiter automatisch. Admin, Geschaeftsstelle
und Clubhaus bleiben manuell. Keine generelle manuelle Vereinsfreigabe fuer
einen eindeutig zuordenbaren normalen Zugang verlangen.

Auslieferung ausschliesslich auf Stage, aktueller SV Sissach3
(`sv-sissach-refresh`). `CLUBUNIO_AUTOMATIC_IDENTITY_TENANT_IDS=3` ist in ENV und
aktivem Cache gesetzt. DEV, PROD, Keycloak-Realm/Clients und Versandfreigaben
unveraendert. Keine DDL, Bestandsmigration oder automatische Massenaktivierung.

## Behobene Ursachen

Der App-Adapter hatte jede neue Identitaet ohne vorgelagerten Mitgliederabgleich
angelegt und das lokale Konto dauerhaft inaktiv ohne Portalzugang gespeichert.
Der verifizierte OIDC-Callback fuehrte anschliessend keine automatische
Mitgliederzuordnung aus. Dadurch entstand selbst nach E-Mail-Bestaetigung403.
Zusaetzlich blendete ein nativer Stage-Pilotfilter den richtigen Verein im
spaeteren App-Kontext wieder aus. Die fruehere Aussage, alle Benutzer muessten
manuell freigegeben werden, war fuer den geforderten Prozess falsch.

## Verbindlicher Ablauf

1. **Registrieren:** E-Mail sowie Vor-/Nachname muessen eindeutig zu einem
   aktuellen Mitglied oder zu einer berechtigten Vertretung passen. Unbekannte,
   widerspruechliche oder mehrdeutige Angaben erhalten dieselbe neutrale Antwort;
   keine Keycloak-Anfrage, Kontoanlage, Challenge oder E-Mail. Bestehende lokale
   oder zentrale Konten werden dabei nicht anhand ihrer E-Mail uebernommen,
   zurueckgesetzt oder durch ein zweites Konto ersetzt.
2. **E-Mail bestaetigen und anmelden:** Nur ein bereits kryptographisch
   gepruefter OIDC-Callback mit `email_verified=true`, exaktem Issuer/Subject-
   Kontolink und frischem Vereinsdatenabgleich darf den neuen lokalen Zugang
   aktivieren. Zustellung allein ist kein Verifikationsbeweis. Der bestehende
   Datenschutz-/Logout-/MFA-Vertrag gilt unveraendert weiter.
3. **Aktivierung:** Der eindeutig passende eigene Mitgliedslink entsteht
   automatisch. Bereits aktive, exakt OIDC-gebundene Benutzer erhalten auch eine
   noch fehlende Zuordnung zum freigegebenen Verein; bestehende Rollen anderer
   Vereine werden dabei nicht kopiert oder geaendert. Ungepruefte passende
   Eigenkandidaten werden automatisch bestaetigt, ausdrueckliche manuelle
   Zurueckstellungen bleiben erhalten. Elternzugriff verwendet den bestehenden ParentAccessService
   mit gueltigen kanonischen Vertreterrechten; alte Mutter-/Vaterfelder nur vor
   dem jeweiligen kanonischen Cutover. Bestehende Grenzen fuer Minderjaehrige,
   Vertretungsrechte und Einwilligungen werden nicht umgangen.
4. **Sportrollen:** Pro Login aktuelle aktive Mannschaft, Saison, Funktion und
   Mitgliedszuordnung pruefen: technische Leitung vor Trainer vor Mitglied.
   Persistierte Rolle und effektive Berechtigungen folgen diesem Stand. Eltern
   erhalten ihre Rechte ueber Kind-/Vertreterlinks, keine erfundene globale Rolle.
   Weggefallene automatische Mitgliedslinks werden entzogen und bei spaeter
   eindeutig wieder gueltiger Mitgliedschaft wiederhergestellt.
5. **Manuelle Grenzen:** Admin, Geschaeftsstelle, Clubhaus-Grants und explizite
   Berechtigungsprofile werden nicht automatisch vergeben oder geaendert.
   Nachtraegliche Konto-/Portalsperren und bewusste Link-Widerrufe bleiben wirksam.
   Initiale Registrierung und spaetere Aktivierung sind getrennt auditiert;
   wiederholte unveraenderte Eigenzuordnung erzeugt keine weiteren Freigaben.

Die automatische Erstaktivierung ist auf nachweislich vom App-Adapter erzeugte,
exakt gebundene Registrierungskonten begrenzt. Beliebige alte, gesperrte oder
unverknuepfte Konten werden nicht per E-Mail adoptiert. Datenfehler werden nicht
durch erfundene Mitglieder, E-Mail-Aenderungen oder manuelle Pauschalfreigaben
uebergangen. Fuer den gemeldeten Test fehlte auf Stage der passende aktuelle
Mitglieder-/Vertreterdatensatz; dieses bestehende Testkonto bleibt deshalb
unzugeordnet. Seine personenbezogenen Angaben werden nicht im Beleg gespeichert.

## Native Varianten und Sprache

Neun Runtime-Dateien: sieben kanonische Quell-/Konfigurations-/Sprachdateien
ueber Vorimage-/Dreiwegeabgleich, dazu zwei eng verankerte Stage-Sondervarianten
in MobileController und ProfilePhotoService. Deren Pilotfilter bleiben bestehen;
zusaetzlich ist nur die explizite automatische Tenant-Allowlist erlaubt.
Normale Authentifizierung, Mitgliedsrechte, Hostbindung und Fotobesitzpruefung
bleiben Voraussetzung. Keine pauschale Oeffnung anderer Stage-Vereine.

Registrierungsantwort und Keycloak-Mail-Sprache beruecksichtigen ein gueltiges
`Accept-Language` aus den aktivierten Sprachen. Ohne Sprachheader bleibt die
bestehende Sprachwahl erhalten. Beide DE/EN-Kataloge und die tatsaechlichen
HTTPS-Antworten wurden geprueft.

## Pruefungen und Belege

- 50 gezielte lokale Tests /263 Assertions: bekannte/unbekannte und mehrdeutige
  Daten, falscher/unverifizierter Subject, Wiederholung, eigene und Elternlinks,
  kanonischer Cutover, Trainer-/TL-Auf- und Abstufung, manuelle Rollen/Sperren,
  Entzug/Wiederherstellung und DE/EN.
- Frische verschluesselte Stage-Vollsicherung, Entschluesselung verifiziert,
  Restore in eigene PostgreSQL-Kopie; 40 native Checks mit echter SQL-App-Rolle.
  Einschliesslich tatsaechlichem OIDC-Controller-Callback mit gefaelschtem
  Code-Exchange, App-Ruecksprung mit Pair-Proof, Tokenredeem/-authentifizierung
  und sichtbarem SVS-App-Kontext. Keine echte Provideranfrage oder Nachricht.
- Alle361 Tabellen nach SQL-Rollback fingerprintgleich. Eigene Kopien und
  begrenzte temporaere HBA-Regeln anschliessend entfernt.
- Pflichtfelder/Profil-FKs, eine wiederverwendete begrenzte PostgreSQL-Abfrage
  und ein veraltetes Eloquent-Objekt im nativen
  Testhelfer zuerst korrigiert; fehlgeschlagene Vorbereitungen zaehlen nicht
  als Abnahme und veraenderten keine Live-Daten.
- Vorimages, Payload, QA-Helfer und Release-Runner per Hash gebunden. Alle neun
  ausgelieferten Runtime-Hashes nachgeprueft. Andere gecachte Konfiguration
  strukturell identisch, gepruefte PROD-Dateien/-Konfiguration unveraendert.
- Echter App-Benutzer `clubunio-stage` bootstrapped mit Freigabe nur fuer3;
  Health, Bootstrap, Formularoptionen HTTP200. Zwei echte synthetische unbekannte
  Registrierungen DE/EN: exakt erwartete neutrale Texte, Konto0/Challenge0.

[Bereinigter Releasebeleg](evidence/automatic-identity-stage-20261209/release.json).
Vollstaendige isolierte Offline-Regression und Uebersetzungspruefung bleiben vor
jedem Push verbindlich; danach den Status genau dieses Commits auf GitHub pruefen.

## Grenzen und Wiederanlauf

Die Keycloak-E-Mail-Bestaetigungsseite selbst hat weiterhin keinen neuen direkten
App-Ruecksprung. Geprueft wurde der bestehende App-Ruecksprung des anschliessenden
Logins. Ein eigener Verifikationslink-/App-Abnahmeausbau bleibt separat offen;
er ist keine Voraussetzung fuer die automatische Zuordnung beim Login.

Private Akte auf dem VPS:
`/root/clubunio-releases/automatic-identity-stage-20261208/` mit verschluesselten
DB-Sicherungen, `qa-proof.json`, Payload und `apply-*/before/` fuer Runtime,
ENV und Cache. Der Beleg enthaelt die exakten letzten Sicherungspfade.
Hostlokale Sicherungen sind keine Offsite-Sicherung. Bei Stoerungen zuerst nur
Tenant3 aus dem Stage-Automatikflag nehmen; persistente ENV und aktiven Cache
gemeinsam aendern. Vorbilddateien nur nach Abgleich konkurrierender Aenderungen
wiederherstellen. Bereits korrekt angelegte Konten, Links, Audits und Rollen
erhalten; keine ganze Datenbank oder fremde Konfiguration zurueckspielen.
