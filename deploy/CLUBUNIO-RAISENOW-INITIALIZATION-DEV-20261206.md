# RaiseNow Zahlungsinitialisierung und Tokenverwaltung auf DEV

Stand 06.12.2026. Erweiterung der vorhandenen Integrationsplattform, ausschliesslich
als Offline-Simulation. Gezielte lokale Pruefungen und native DEV-Abnahme bestanden. Der abschliessende
isolierte Gesamtlauf ist vor jedem Push verbindlich.

## Zahlungsablauf

`RaiseNowInitialization` bildet den aktuellen EPMS-Vertrag `POST /payments` ab:
Account, Zahlungsmethodenprofil, TWINT, Testmodus, Betrag/Waehrung, Rueckkehradresse
und eigene Referenz in Custom Parameters. Das synthetische Profil ist strikt an
Mandant und Verbindung gebunden. Die Antwort-ID wird aus Mandant, Verbindung,
synthetischer Rechnung und Referenz abgeleitet; fremde Antworten werden verworfen.

Die aktuelle OpenAPI definiert `Money.value` als String, waehrend die Anleitung
Integerbeispiele zeigt. Die Simulation verwendet den String der Minor Units aus
der maschinenlesbaren OpenAPI. ClubUnio rechnet intern weiterhin mit Integern.

`PaymentAdapterRegistry::simulateInitialization` stellt den neuen Vertrag getrennt
vom bisherigen lesenden `simulateIncoming` bereit. Die bisherige Checkout-Sperre
fuer RaiseNow in der App bleibt bestehen. Eine API-Initialisierung ist kein
Nachweis eines verfuegbaren Hosted Checkout fuer das konkrete Vereinskonto.

Vier Szenarien sind implementiert: pending, redirect, succeeded und failed.
Ein Redirect zeigt ausschliesslich auf eine feste `.invalid`-Adresse und wird
weder ausgefuehrt noch als nutzbare Checkout-URL ausgeliefert. Rueckkehrparameter
aus einem Browser werden nicht als Zahlungsnachweis verarbeitet. Auch bei einer
synthetischen succeeded-Antwort bleibt die aeussere Zahlungssimulation pending.

## Authentifizierung ohne Netzwerk

`RaiseNowOfflineClient` akzeptiert ausschliesslich synthetische Client Credentials
und den finalen `RaiseNowFixtureTransport`. Dieser besitzt keine HTTP-Implementierung,
keinen Callback fuer externe Aufrufe und keine Redirectfunktion. Echte Credentials
werden abgewiesen. Ziel und Pfade sind auf das dokumentierte API-Schema begrenzt.

Die Tokenanfrage bildet JSON client_credentials an `/oauth2/token` ab. Alle
Requests erhalten `Accept-Encoding: gzip`; Zahlungsabfragen ausserdem Bearer Auth.
Tokens werden verschluesselt gecacht, getrennt nach Mandant, Verbindung,
Credentialversion und Credentialfingerprint. `expires_in` bestimmt den Ablauf
mit einem Vorlauf. Erneuerungen verwenden eine begrenzte atomare Sperre.

Ein GET nach 401 darf genau einmal mit einem erneuerten Token wiederholt werden.
Eine verspaetete 401-Antwort fuer einen alten Token loescht keinen zwischenzeitlich
erneuerten Token. Zahlungs-POSTs werden nach 401 nicht wiederholt. Andere temporaere
Fehler werden ohne automatische Wiederholung zurueckgegeben. Es gibt keinen
Refresh-Token-Grant und keine produktive Retry-/Backoff-Schleife.

Tokens, Secrets und Autorisierungsheader erscheinen nicht in oeffentlichen
Antworten oder Diagnoseausgaben. Die Clientserialisierung ist gesperrt. Die
Fixturetransport-Historie enthaelt nur Pfade und technische Pruefmerkmale.

## Zentraler DEV Simulator

Die Plattformverwaltung bietet bei einer bereiten RaiseNow-Simulationsverbindung
einen Szenariowechsel im bestehenden Integrationsdesign. Nur aktive
Plattformadministratoren duerfen ihn verwenden. Vereinsadministratoren haben
keinen Zugriff. Featureflag, Verbindung, Mandant und Rechte werden erneut geprueft;
die Verbindung wird waehrend des Ablaufs gesperrt.

Der Testbetrag ist fest CHF 10.00. Es werden keine Rechnungen gelesen oder angelegt
und keine Karten-/Bankdaten entgegengenommen. Fremde Felder wie Betrag, Profil,
Credentials und Rueckkehradresse werden am Endpunkt abgewiesen.

Der Simulator kombiniert Initialisierung und anschliessendes gezieltes Nachlesen
ueber denselben Offline-Client. Dabei wird der Token wiederverwendet. Die
Oberflaeche und das Plattform-Audit erhalten ausschliesslich eine sichere
Zusammenfassung. Auch die Szenarien Erfolg/Fehler sind ausdruecklich Simulationen.

Route: `POST /platform/tenants/{id}/integrations/raisenow/simulation`.
Keine App-/APK-Aenderung, kein neuer mobiler Build und keine DB-Migration erforderlich.

## Abnahme

- Initialisierungsvertrag: 6 Tests / 52 Assertions.
- Authentifizierung und Fixturetransport: 11 Tests / 55 Assertions.
- Zusammen mit den bestehenden Integrations- und vier neuen zentralen
  Simulatortests: 61 Tests / 402 Assertions erfolgreich.
- DE/EN-Kataloge einschliesslich Platzhaltern geprueft.
- Unabhaengiger Review: Kontextbindung, gzip, konkurrierende 401-Erneuerung,
  Body-/Headergrenzen und ausbleibende finanzielle Effekte geprueft.

Vor jedem Push bleibt der vollstaendige isolierte Lauf durch
`python tools/pre-push-checks.py` verbindlich, einschliesslich der neuen Commit-ID.
DEV: 11 begrenzte Runtime-Dateien ohne Datenbankmigration nachgefuehrt,
28 native Rollbackchecks erfolgreich. HTTPS-Login DE/EN jeweils 200; der mobile
Zahlungsendpunkt bleibt ohne Session 401. Nur FC Horizon DEMO19490 besitzt jetzt
RaiseNow-Simulationsverbindung8 neben Stripe3. Die App-Auswahl bleibt Stripe.
Eine zentrale Redirectsimulation wurde erfolgreich durchgespielt.
[Abnahmebeleg](evidence/integration-platform-dev-20261206/release.json),
Abschnitt raisenow_development. Private Dateirueckwege auf dem Pi:
`/root/clubunio-integration-platform-20261206-raisenow-development`.
Stage, PROD und echte Vereinsverbindungen bleiben unveraendert.

## Offene produktive Arbeit

Echte Client Credentials, Account-/Profilzuordnungen und Testzugang bleiben separat
abzunehmen. Vor einem produktiven Transport sind dauerhafter Webhook-Eingang,
Ereignisdeduplizierung, kontrollierter Abgleich und begrenztes Backoff/Retry-After
zu implementieren. Suche ist eventual consistent und ersetzt keine sichere
Pruefung eines unklar ausgegangenen Zahlungs-POSTs. Karten-/Bankdatenerfassung,
Abonnemente, echte Rueckerstattungen und automatische Belastungswiederholungen
sind nicht Teil dieser Erweiterung.

## Offizielle Quellen

- [OpenAPI](https://assets.raisenow.io/specs/api-public.json)
- [Payment APIs](https://docs.raisenow.com/partner-integrations/payments.md)
- [Authentifizierung](https://docs.raisenow.com/partner-integrations/authentication.md)
- [Pflichtheader](https://docs.raisenow.com/partner-integrations/important-headers.md)
- [Integrationsstrategien](https://docs.raisenow.com/partner-integrations/integration-strategies.md)
- [Fair Use](https://docs.raisenow.com/partner-integrations/fair-use.md)
