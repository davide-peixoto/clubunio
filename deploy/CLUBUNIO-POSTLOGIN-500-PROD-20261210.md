# PROD:500 nach erfolgreicher Anmeldung (10.12.2026)

## Fehler und Korrektur

Die installierte PROD-Erweiterung von `RequireStrongWebSession` verwendete
`$hostAllowed` und `$origin`, ohne beide vorher zu setzen. Der Fehler trat erst
mit gueltiger angemeldeter Sitzung auf. Die vorangegangene Login-Abnahme pruefte
Anmeldeseite, Callback-Konfiguration und Clientauthentifizierung, jedoch diesen
authentifizierten Folgeaufruf nicht. Diese Pruefluecke wird geschlossen.

Gemeinsame Berechnung des erlaubten Sitzungsursprungs vor beiden Guards:
HTTPS ist Pflicht. Die zentrale Domain bleibt erlaubt; eine verifizierte
Kundendomain benoetigt passende Vereinsverwaltungs- bzw. Mitgliederportalrechte.
Der gespeicherte Sitzungsursprung muss weiterhin exakt uebereinstimmen.
MFA-, Zeit-, Kontostatus-, API-only-, Subject- und Logoutschutz bleiben erhalten.

Die native PROD-Datei wird gezielt ergaenzt. Vorhandene zusaetzliche Portal- und
Sitzungshaertungen werden erhalten; keine pauschale Ueberschreibung mit main.
Der reproduzierbare Unterschied zur gemeinsamen Quelle steht in
`runtime-adapters/RequireStrongWebSession-prod-20261210.patch`.

## Pruefung auf frischen PROD-Kopien

- Originaldatei: derselbe Fehler `Undefined variable $hostAllowed` reproduziert.
- Kandidat:24 native Checks mit bestehendem verknuepftem berechtigtem Konto und
  lokal simulierter, gueltiger Anwendungssitzung. Kein echter IdP-Login erzeugt.
- Beide Guards `clubunio` und `portal` erreichen auf zentraler und Vereinsdomain
  jeweils200. Zusaetzlich echter vollstaendiger HTTP-Middleware-Stack auf der
  Kopie: authentifizierter Seitenaufruf200.
- HTTP, falscher Sitzungsursprung und ungueltiger Sitzungsnachweis abgewiesen.
- Je362 Tabellenfingerprints identisch; beide Kopien entfernt. Keine
  Provideranfragen oder fachlichen Schreiboperationen.
- Sechs neue Offline-Regressionen/14 Assertions: zentrale/verifizierte Domain,
  fremder Verein, fremder Sitzungsursprung, unbekannter Host und HTTP.
- Nativer Owner-Fixture prueft exakte Dateipromotion sowie gezielten Rueckweg;
  Dateimodi, Eigentuemer und POSIX-ACLs werden bei der Promotion erhalten.

## Release und Abnahme

Kandidat `a6a30ea3092044b7a0769a1e2e023523`, Quelle `2ac99189`.
Schema-Inspektion unveraendert:199 Migrationen und SHA256
`2b17f9e420616e62670e71ccde40970255fed74ed25fdc6ed698c7810c0054cf`.
PROD-Apply bestanden:285 native Erhaltungschecks, Wiederholung0Writes,
0Runtime-Abweichungen und neue Importfreigabe an genau diesen Releasebeleg
gebunden.92 Delta-Updates ausschliesslich auf der Gate-Kopie; kein Live-Import.

Ausgelieferte Middleware bytegenau gegen den Kandidaten verifiziert; private
Konfiguration und Secrets unveraendert. Oeffentliche `/up`-/Signage-Aufrufe200,
Login-/OIDC-Weiterleitungen302 mit SV-Sissach-Client und PKCE S256. Browser
zeigt die SV-Sissach-Anmeldeseite. Ein erneuter persoenlicher Benutzerlogin
im Browser ist separat zu bestaetigen.
[Sanitisierter Releasebeleg](evidence/postlogin-500-prod-20261210.json).

Nur die Sitzungs-Middleware wird ausgetauscht. Private Konfiguration,
OIDC-Clients/Secrets, SV-Sissach-Design und Fachdaten bleiben erhalten.
Kein Live-Delta und keine Schema-/Datenauffrischung.

Private Sicherungen und Abnahmeprotokolle:
`/root/clubunio-releases/authenticated-origin-fix-20261210` und
`storage/app/private/prod-migration/authenticated-origin-fix-20261210`.
Vor Push: vollstaendige isolierte Offline-Suite fuer den exakten neuen Commit;
danach dessen GitHub-Checks kontrollieren.
