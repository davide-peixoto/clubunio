# SV-Sissach-Anmeldung fuer my.svsissach.ch (10.12.2026)

Nachtrag: Der danach gemeldete500 nach erfolgreicher Anmeldung wurde in der
nativen Anwendungssitzungspruefung korrigiert. Der authentifizierte Folgeaufruf
ist jetzt Bestandteil der Kopieabnahme.
[Fehlerursache und gepruefter Fix](CLUBUNIO-POSTLOGIN-500-PROD-20261210.md).

## Ziel und genaue Zuordnung

Die Kundendomain verwendet den eigenen vertraulichen OIDC-Client
`clubunio-sv-sissach-prod` im bestehenden Realm `clubunio`. Login-Theme ist das
bereits installierte stabile `sv-sissach-glass`: Sissacher Logo, rote Akzente und
der bestehende Glasaufbau. Kein neues Theme und keine DEV-Asset-Promotion.
Der zentrale Vereinsclient `clubunio-verein-prod` sowie die Plattform behalten
das ClubUnio-Design. Die Zuordnung steht auch im Stable-Theme-Manifest.

Exakte erlaubte Adressen des neuen Clients:

- Root-/Web-Origin: `https://my.svsissach.ch`
- Callback: `https://my.svsissach.ch/vereinslogin/oidc/callback`
- Home und Post-Logout: `https://my.svsissach.ch/`
- Backchannel: bestehender zentraler Empfaenger
  `https://app.clubunio.com/auth/keycloak/backchannel-logout`

Bestehende Browser-Flow-Bindung und ACR-MFA-Zuordnung uebernommen; nur Standard-
Codeflow mit Clientauthentifizierung und verpflichtendem PKCE S256. Direkte
Passwortgrants, Implicit Flow, Service Accounts und Token Exchange bleiben aus.
Bestehende Realm-Regeln fuer Passkeys, E-Mail-Bestaetigung und Passwort-Reset
erhalten; keine Keycloak-Selbstregistrierung. Rollen werden weiterhin im
ClubUnio-Backend vergeben. Kein neuer Benutzer und keine Rollenzuweisung.

Der Betreiber hat Master-Admin angemeldet und das Speichern des konkreten
Clients ausdruecklich bestaetigt. Import ueber die authentifizierte Keycloak-
Oberflaeche, Erfolgsmeldung und exakte semantische Nachpruefung. Der importierte
Vorschlag enthaelt kein Secret; Keycloak erzeugt ein eigenes Secret. Dieses
wird ausschliesslich serverseitig in die geschuetzte PROD-Konfiguration
uebernommen, ohne Werkzeugausgabe oder Git-Aufnahme.

## Kopiepruefung vor PROD-Umschaltung

Frischer Keycloak-Dump und Restore auf isolierter DB. Kandidatenclient dort
mit exakten Callback-, Scope-, Theme- und Flow-Zuordnungen aufgebaut.22 geschuetzte
Vergleiche fuer bestehende Clients, Realm, MFA, Benutzer und Berechtigungen
unveraendert; eigener Testsecret verschieden vom zentralen Secret. Der
Kopie-Identitaetsserver wird nicht gestartet, keine Tokens oder Mails erzeugt.
Kopie anschliessend entfernt. Nach UI-Import exakt gegen diesen Kandidaten
verglichen, einschliesslich aller22 geschuetzten Vergleiche.

Zwei frische vollstaendige PROD-Kopien: zuerst mit isoliertem Testsecret, danach
mit dem tatsaechlichen, privat eingelesenen Clientsecret. Je71 native Checks;
jeweils alle362 Tabellenfingerprints identisch und Kopien entfernt. Geprueft:

- Sissacher Domain und Mandantenbindung, sichere hostgebundene Cookies.
- Exakter neuer Client/Callback mit PKCE in DE und EN.
- Zentraler Client und Callback unveraendert, unbekannte Hosts und HTTP-Abweisung.
- Signage ohne Caching; Plattformzugang auf Kundendomain404.
- Exakte zusaetzliche Backchannel-Clientfreigabe, fremde Audience abgewiesen.
- Keine Provideranfragen, E-Mails, Queuejobs oder Anwendungsquelldateiaenderungen.

Nur zwei Konfigurationsbereiche werden angepasst: der vorhandene Domain-Eintrag
unter `CLUBUNIO_VEREIN_OIDC_DOMAINS` und die zusaetzliche explizite Backchannel-
Clientliste. Saemtliche anderen Einstellungen, Secrets und Betriebsparameter
semantisch erhalten. Dateieigentuemer, Modi und benannte POSIX-ACLs bleiben
erhalten; nativer Owner-Helfer prueft Erfolg und gezielten Dateirueckweg im Fixture.

## Release und oeffentliche Abnahme

Release `3b85e49939cd46719aa1fc2f07393d87` durch den verbindlichen
SV-Sissach-Release-Wrapper. Frischer lesender Export des bereits freigegebenen
Importpfads ausschliesslich fuer die Kopiepruefung; kein Live-Delta.
Schema-Inspektion bestaetigt199 Migrationen und unveraenderten Schemahash
`2b17f9e420616e62670e71ccde40970255fed74ed25fdc6ed698c7810c0054cf`.
Apply erfolgreich:285 native Erhaltungschecks, Wiederholung0Writes und kein
Runtime-Drift. Kopiedelta:0 Inserts,92 Updates,0 Konflikte; ausschliesslich auf
der isolierten Gate-Kopie. Importpermit an den erfolgreichen Releasebeleg
gebunden. Tatsaechliche Konfiguration entspricht dem kopiegeprueften Kandidaten.

Bereits23 oeffentliche Clientpruefungen bestanden: Login und Passwort-Reset
DE/EN HTTP200 mit exakten stabilen CSS-/Logoartefakten, native Formularfelder,
Passkey-Link und weiterhin deaktivierte Keycloak-Registrierung. Zentraler
Vereins-/Plattformlogin im ClubUnio-Theme. Fremder Callback400 und fehlendes
PKCE abgewiesen. Clientsecret am Tokenendpoint mit bewusst ungueltigem Code
verifiziert (`invalid_grant`, kein Benutzertoken).

Nach Apply alle27 oeffentlichen Pruefungen bestanden: richtige Client-/Callback-
Auswahl auf beiden Ursprungsdomains, PKCE S256, Signage200/no-store und zentrale
PROD-Gesundheit200. Im Chrome-Browser Login sowie Passwort-Reset sichtbar im
SV-Sissach-Design; Vereinslogo und Akzentfarbe `#b51c38` bestaetigt. Keine
Passwort-Reset-Mail angefordert.
[Sanitisierter Gesamtbeleg](evidence/svs-domain-login-20261210.json).
Ein persoenlicher erfolgreicher Login einschliesslich MFA wird dadurch nicht
behauptet. Die separate RunCloud-Origin-Zertifikatserneuerung aus dem
[Domainrelease](CLUBUNIO-CUSTOM-DOMAIN-PROD-20261210.md) bleibt offen.

Private Sicherungen, Kandidaten und Protokolle liegen unter
`/root/clubunio-releases/svs-domain-login-brand-20261210` und
`storage/app/private/prod-migration/svs-login-brand-20261210`.
Commit&Sync erfordert den vollstaendigen isolierten Offline-Gesamtlauf fuer den
exakten neuen Commit und die anschliessende GitHub-Statuskontrolle.
