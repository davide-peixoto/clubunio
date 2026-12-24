# Anmeldedesign pro Domain am 24.12.2026

Stage nutzte für beide Einstiege denselben Client mit Vereinsdesign. Der
zusätzliche vertrauliche Client wurde nach einer Probe auf einer isolierten
Keycloak-Kopie über die Administrationskonsole importiert. Seine einzige
Anmelde-Rücksprungadresse ist der SVS-Stage-Ursprung mit
`/vereinslogin/oidc/callback`. Die Browser-Flow-Zuordnung entspricht dem zentralen
Client. Die bisherigen Rücksprungadressen des zentralen Clients bleiben erhalten.

Die Stage-Konfiguration verwendet für den Vereinsursprung einen Eintrag in
`CLUBUNIO_VEREIN_OIDC_DOMAINS` mit dem bisherigen Mandanten und dem mobilen
Schema `sv-sissach-test-auth`. Der neue Client ist auch in
`CLUBUNIO_KEYCLOAK_BACKCHANNEL_CLIENTS` eingetragen. Die Zugangsdaten liegen
ausschliesslich auf dem Server. Laufzeit-Cache und persistente Zuordnung wurden abgeglichen.

| Einstieg | Client | Login-Theme |
| --- | --- | --- |
| dev.clubunio.ch | clubunio-verein-dev | clubunio-glass-dev |
| dev-clubunio.svsissach.ch | clubunio-sv-sissach-dev | sv-sissach-glass-dev |
| stage.clubunio.com | clubunio-verein-stage | clubunio-glass |
| stage-clubunio.svsissach.ch | clubunio-sv-sissach-stage | sv-sissach-glass |
| app.clubunio.com | clubunio-verein-prod | clubunio-glass |
| my.svsissach.ch | clubunio-sv-sissach-prod | sv-sissach-glass |

Alle sechs Prüfungen mit getrennten Cookie-Sitzungen bestätigten HTTP 200 am
Keycloak-Formular, Theme, Client-ID, PKCE S256 und die jeweilige Callback-URL.
Es wurden keine Anmeldedaten abgesendet.

Für einen Rückbau auf Stage zuerst die frühere Web-Domain-Zuordnung aus dem
geschützten Sicherungsstand `stage-domain-brand-20261224/stage-original`
mit dem aktuellen Stand vergleichen und nur die beiden betroffenen Einstellungen
in Konfiguration und Cache zurücknehmen. Danach beide Einstiege erneut prüfen.
Den zusätzlichen Client erst nach Ablauf laufender Sitzungen deaktivieren.
Das frühere Theme `sv-sissach-glass` am zentralen Client würde das Vereinsdesign
wieder auf beiden Adressen anzeigen.
