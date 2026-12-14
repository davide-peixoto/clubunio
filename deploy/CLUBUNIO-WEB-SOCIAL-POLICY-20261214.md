# Web-Social-Login ohne zusaetzliche ClubUnio-MFA

Benutzerentscheidung 14.12.2026: Microsoft, Google und Facebook sollen im
Plattform- und Vereinswebzugang ohne einen weiteren ClubUnio-Faktor gelten.
Das ist eine eigene Zugangspolicy und kein Nachweis, dass der Provider MFA
durchgefuehrt hat. Passwortanmeldungen behalten ihre bisherige MFA-Pflicht.

## Kandidat, noch nicht aktiviert

Die lokale Implementierung ist standardmaessig ausgeschaltet. Sie verlangt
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

## Geplante Konfiguration und Auslieferung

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
4. DEV und Stage technisch/nativ pruefen. Vor PROD exaktes Code-/Runtimepaket
   und Identitaetskonfiguration pruefen, auf frischer PROD-Kopie den verbindlichen
   Release-Gate durchlaufen. Erst danach gezielte Aktivierung ueber den Wrapper.
5. Echte Social-Anmeldung fuer Plattform und Verein mit vorhandenen berechtigten
   Konten sowie Passwort-/OTP-Rueckweg testen; keine externen Nachrichten oder
   neuen Rollen. Haupt- und Custom-Domain getrennt pruefen.

Rueckweg: Policy deaktivieren, Cache gezielt neu bauen und vorigen Code
wiederherstellen. Optional den neuen Mapper nach Nutzungspruefung entfernen;
bestehende Kontoverknuepfungen, Credentials und Daten erhalten.

Keine Schemaaenderung vorgesehen. Keine produktive Freischaltung oder
erfolgreiche Live-Abnahme durch diesen Kandidaten behauptet.

Keycloak beschreibt die Quelle der Providerinformation in seiner
[Dokumentation zu User Session Notes](https://www.keycloak.org/docs/latest/server_admin/#_available_user_session_data).
