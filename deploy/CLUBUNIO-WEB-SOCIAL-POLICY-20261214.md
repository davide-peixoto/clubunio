# Web-Social-Login ohne zusaetzliche ClubUnio-MFA

Benutzerentscheidung 14.12.2026: Microsoft, Google und Facebook sollen im
Plattform- und Vereinswebzugang ohne einen weiteren ClubUnio-Faktor gelten.
Das ist eine eigene Zugangspolicy und kein Nachweis, dass der Provider MFA
durchgefuehrt hat. Passwortanmeldungen behalten ihre bisherige MFA-Pflicht.

## PROD aktiviert am 14.12.2026

Nach ausdruecklicher Freigabe ueber den verbindlichen PROD-Wrapper aktiviert;
live als App-Benutzer nachgeprueft um 18:17 Uhr Europe/Zurich.
Die Implementierung bleibt fuer andere Instanzen standardmaessig ausgeschaltet. Sie verlangt
einen durch den bestehenden Code-Exchange signaturgeprueften Keycloak-ID-Token
mit `clubunio_login_provider` = `microsoft`, `google` oder `facebook`.
Issuer und Web-Client muessen zur privaten expliziten Freigabe passen.
URL-Parameter, E-Mail-Adressen, Benutzerattribute, Rollen und ein bloss
verknuepftes Social-Konto ersetzen diesen Nachweis nicht.

Sitzungsbeleg `clubunio-social-login-v1` statt MFA-ACR. Rollen, Plattformfreigabe,
Vereins-/Mandantenbindung, State/Nonce/PKCE, Kontoaktivitaet, Sitzungswiderruf,
Zeitgrenzen und sichere erstmalige Kontoverknuepfung bleiben erhalten.
Refresh-Tokens duerfen den bestaetigten Provider nicht wechseln, hinzufuegen
oder entfernen. Abschalten der Policy entwertet bestehende Social-Webbelege.
Native App-Pairings und Mobile-MFA werden durch diese Webpolicy nicht freigegeben.

## Ausgelieferte Konfiguration und Migrationsplan

1. Offline-Vollsuite im isolierten Commit-Worktree; DE/EN-Katalogpruefung.
2. Auf isolierter Keycloak-Kopie den Mapper aus
   `keycloak/social-login/web-provider-mapper.json` testen: Quelle ausschliesslich
   Keycloaks User Session Note `identity_provider`, kein User Attribute und kein
   konstanter Claim. Nur explizite Plattform-/Vereins-Webclients zuordnen.
   Auth-Flows, Credentials, Konten, Rollen und Social-Provider unveraendert lassen.
3. Private Instanzkonfiguration:
   `CLUBUNIO_WEB_SOCIAL_LOGIN_ENABLED=true` und
   `CLUBUNIO_WEB_SOCIAL_LOGIN_CLIENTS=<exakte Webclient-IDs>`.
   Keine Wildcards, keine nativen Appclients, keine Secrets im Repository.
4. Exaktes Code-/Runtimepaket und Identitaetskonfiguration auf isolierten Kopien
   pruefen, danach frische PROD-Kopie im verbindlichen Release-Gate. Gezielte
   Aktivierung ueber den Wrapper. Dieser Auftrag hat nur PROD aktiviert;
   DEV/Stage sind dadurch nicht umgestellt.
5. Echte Social-Anmeldung fuer Plattform und Verein durch den Benutzer erneut
   starten. Diese persoenliche Providerabnahme ist nach Auslieferung noch offen;
   alte Callback-Codes nicht erneut aufrufen. Native Callbacktests ersetzen
   keine echte Anmeldung bei Microsoft, Google oder Facebook.

Freigegebene PROD-Webclients: `clubunio-platform-prod`, `clubunio-verein-prod`,
`clubunio-sv-sissach-prod`. Auf jedem Client eigener Mapper, ausschliesslich
im ID-Token; Access-/Lightweight-/Userinfo-/TokenResponse-/Introspection-Ausgabe
explizit aus. Die Custom-Domain `my.svsissach.ch` ist eingeschlossen.
Keine neuen Callback-URIs oder Wildcards fuer diese Aktivierung erforderlich.

Eine bestehende Keycloak-Plattformidentitaet wurde exakt demselben vorhandenen
ClubUnio-Konto auch fuer den Vereinszugang zugeordnet. Dessen bereits bestehende
SV-Sissach-Adminmitgliedschaft blieb erhalten; keine Rollenvergabe oder
automatische E-Mail-Zuordnung. Private Bindungswerte bleiben ausserhalb von Git.

Sechs Runtime-Dateien und gezielte private Konfiguration ausgeliefert.
Die native PROD-Controllerfassung hat bestehende Mobile-Anpassungen; nur die
sechs geprueften Aenderungsbloecke wurden darauf angewandt. Vorherbilder,
Eigentuemer und benannte POSIX-ACLs erhalten, FPM kontrolliert neu geladen.

## Pruefungen und Releasebeleg

- Codecommit `ebed01b31b304617a9632559f6a61d8e7eed2f4b`: vollstaendige isolierte
  Offline-Regression 3023 bestanden, 1296 native Opt-ins wie vorgeschrieben
  ausgeschaltet, 159254 Assertions; DE/EN jeweils 3093 Schluessel geprueft.
  GitHub Offline Regression, Platform Owner Checks und AI Platform Acceptance
  fuer genau diesen Commit erfolgreich.
- 84 native Loginpruefungen auf wiederhergestellter PROD-Kopie als echte
  Runtime-Rolle: alle drei Provider, Plattform/Verein/Custom-Domain mit demselben
  vorhandenen Konto, negative Provider-/Clientfaelle und Passwort-MFA.
  Externe Provideraufrufe gefakt, Transaktion zurueckgerollt.
- Keycloak-Kopie: Mapperquelle und verschluesselte Sicherung/Wiederherstellung
  geprueft; 15 geschuetzte Tabellen fuer Clients, Flows, Provider, Benutzer,
  Credentials und Rollen unveraendert. Live-Mapper ausschliesslich ueber Admin-UI.
- PROD-Gate `79ae26f71ba443f4b33ca0c681ca1b30`: frischer Export-only-Snapshot,
  inspect/seal/apply erfolgreich. 293 native Erhaltungspruefungen, Kopiemerge
  0 Inserts/Updates/Konflikte, Wiederholung 0 Writes. Schema unveraendert:
  `22dcaac19e599a43d7a24f2be62662a8c2a411cfaf99766ee86cf8f77e3dcc8d`.
- Live-Nachpruefung: sechs Dateihashes exakt, alle drei Mapper exakt,
  geschuetzte Identitaetstabellen erhalten; nativer Boot/Policy/Bindung als
  App-Benutzer bestanden. HTTPS `/up` auf Haupt- und Custom-Domain jeweils 200.
  Keine fachlichen DB-Schreibvorgaenge oder gestarteten normalen Importjobs.

Der erste wartende Versuch lief waehrend der notwendigen erneuten
Admin-Anmeldung ohne Aenderung ab. Vor dem Wiederholen wurden Appdateien,
private Konfiguration, Runtime, Schema und unveraenderte Mapperlage exakt
geprueft und nur der vorherige Release-Marker wiederhergestellt. Importcode,
Vertrag und Feldbaselines wurden nicht veraendert. Danach neuer Snapshot und
neuer vollstaendiger Wrapper-Durchlauf; kein altes Permit wiederverwendet.

Private technische Nachweise und verschluesselte Sicherungen liegen unter
`/root/clubunio-releases/web-social-20261214`; Gate-Belege unter
`/root/clubunio-svs-production/release-checks/79ae26f71ba443f4b33ca0c681ca1b30`.
Keine Tokens, Secrets, Quelldaten oder private Konfiguration im Repository.

Rueckweg: Policy deaktivieren, Cache gezielt neu bauen und vorigen Code
wiederherstellen. Optional den neuen Mapper nach Nutzungspruefung entfernen;
bestehende Kontoverknuepfungen, Credentials und Daten erhalten.

Keine Schemaaenderung. Technische PROD-Aktivierung und persoenlicher
Provider-Login sind getrennte Abnahmeschritte; letzterer bleibt bis zur
Benutzerbestaetigung offen.

Keycloak beschreibt die Quelle der Providerinformation in seiner
[Dokumentation zu User Session Notes](https://www.keycloak.org/docs/latest/server_admin/#_available_user_session_data).
