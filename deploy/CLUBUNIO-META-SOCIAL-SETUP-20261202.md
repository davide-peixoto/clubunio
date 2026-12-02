# Meta-App fuer SV Sissach – 02.12.2026

App `1027727293007689` (Sportverein Sissach API), Business-Portfolio
`193809513072097`. Einrichtung in der angemeldeten Meta-Konsole nach
Benutzerfreigabe; keine Tokens erzeugt oder im Repository abgelegt.

## Gespeicherte Vorbereitung

- Anwendungsfall Pages API / «Alles auf deiner Seite verwalten» hinzugefuegt.
- `pages_manage_posts`, `pages_read_engagement`, `read_insights` hinzugefuegt;
  jeweils «Bereit zum Testen» in der Konsole verifiziert.
- Fuer den vorhandenen Facebook-Login-basierten Instagram-Ablauf
  `instagram_basic`, `instagram_manage_insights`, `instagram_content_publish`
  hinzugefuegt und jeweils «Bereit zum Testen» verifiziert.
- Instagram-Login hatte bereits `instagram_business_basic`,
  `instagram_business_content_publish`, `instagram_business_manage_insights`
  im Status «Bereit zum Testen»; oEmbed-Anwendungsfall bereits vorhanden.

## Callbacks

Bereits in Facebook Login for Business eingetragen; beide einzeln mit dem
Meta-Redirect-URI-Pruefer als gueltig bestaetigt:

- `https://app.clubunio.com/social-connect/callback`
- `https://my.svsissach.ch/social-connect/callback`

HTTPS und strikter Redirect-Abgleich aktiv. Keine Wildcard eingetragen.
Dies ist eine Meta-seitige Validierung, kein Ende-zu-Ende-OAuth-Nachweis.

## Backend und Migrationsplan

Der aktuelle SocialInsightsService erlaubt nur Umgebung staging mit
APP_URL dev.clubunio.ch oder stage.clubunio.com. Der Controller verlangt
zusaetzlich exakte Uebereinstimmung von Request-Host und APP_URL.
Damit sind PROD und Custom-Domain-OAuth durch diese Vorbereitung noch nicht
freigeschaltet. Die registrierten URLs ersetzen diese Backendpruefung nicht.

Vor Aktivierung: explizite Instanz-/Mandantenfreigabe und verifizierte Zielkonten,
private App-Konfiguration, hostgebundene OAuth-Sitzung fuer Haupt- und
Custom-Domain implementieren und testen. Vorhandene Konto-/Mandanten-/State-
Grenzen erhalten. Bestehende Signage-Lese- und Publisher-Tokens getrennt halten.
DEV-/Stage-Callbacks gemaess CLUBUNIO-SOCIAL-INSIGHTS.md vor deren Liveprobe
separat in Meta abgleichen. Echte Kontoverbindung, Tokenrechte, Medien-/KPI-
Abruf, Signage-Ausgabe und spaetere Publishing-Abnahme sind offen.
App-Review/Advanced Access nicht beantragt oder als erteilt bestaetigt.

Keine Runtime-, Datenbank- oder Deploymentaenderung in diesem Schritt.
Ein spaeterer PROD-Release muss den verbindlichen PROD-Release-Gate durchlaufen.
Kein Beitrag publiziert und kein automatischer Versand aktiviert.
Rueckweg: neu hinzugefuegte Capabilities nach Pruefung ihrer Nutzung in Meta
wieder entfernen; bestehende Konfiguration und Daten erhalten.
