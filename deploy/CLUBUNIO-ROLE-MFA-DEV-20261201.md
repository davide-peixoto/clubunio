# DEV-MFA: vorbereiteter Stufenflow am 01.12.2026

Der Benutzer hat den Keycloak-Administrator in Chrome angemeldet. Nach dem
zwischenzeitlichen, vom Benutzer bestaetigten VPS-Neustart liefern Keycloak-
Discovery und DEV-/up wieder HTTP200 mit gueltigem TLS. Keine Dienste durch
diesen Auftrag neu gestartet. Die Adminconsole ist fuer Realm clubunio zugaenglich.

## Vorbereiteter Stand, noch nicht aktiv

Der bestehende Flow `clubunio-verein-dev-mfa` ist trotz seines Namens auch an
Stage-/PROD-Clients gebunden. Deshalb seine Ausfuehrungen nicht veraendert.
Zwei ungebundene Flows ueber die echte Adminoberflaeche angelegt:

- `clubunio-verein-dev-stepup-v2`: unveraenderte Kopie des bisherigen Flows,
  Referenz fuer die Vorbereitung. Keine aktive Clientbindung.
- `clubunio-verein-dev-stepup-v3`: neuer Kandidat mit sechs Ausfuehrungen;
  Adminconsole bestaetigt **Not in use**.

Kandidat:

| Reihenfolge | Unterflow | Anforderung | Ausfuehrungen |
| --- | --- | --- | --- |
| 0 | clubunio-dev-v3-loa1 | Conditional | Condition Level of Authentication1 Required; Username Password Form Required |
| 1 | clubunio-dev-v3-loa2 | Conditional | Condition Level of Authentication2 Required; OTP Form Required |

Level1 Max Age36000, Level2 Max Age0. ACR-Mapping auf den Clients bleibt erhalten.
Nichts an Benutzerfaktoren, Passwoertern, Rollen, aktiven Realm-/Clientbindungen
oder ClubUnio-Featureflags geaendert. Die bisher deaktivierte rollenbezogene
Policy bleibt deaktiviert; die Anwendung verlangt daher weiterhin starke MFA.

Read-only-Pruefung der gespeicherten Keycloak-Metadaten bestaetigt die beiden
Conditional-Unterflows, Reihenfolge, verpflichtende Passwort-/OTP-Ausfuehrungen,
beide konfigurierten Level und die fehlende aktive Bindung des Kandidaten.
[Strukturnachweis](evidence/role-mfa-dev-20261201/candidate.json).

## Naechster konkreter Schritt

Nur die Browser-Overrides der beiden DEV-Clients `clubunio-verein-dev` und
`clubunio-sv-sissach-dev` vom bisherigen Flow auf den Kandidaten umstellen.
Keine Realm-Standardbindung und keine Stage-/PROD-Clientbindung veraendern.
Danach zuerst einfache Anmeldung, starke ACR-Anforderung, Faktorpflicht,
signierte Claims und bestehende starke Anwendungsanmeldung pruefen. Bei Fehler
sofort die beiden gesicherten Clientoverrides auf den bisherigen Flow zuruecksetzen.

Diese Bindung macht auf IdP-Ebene erstmals eine angeforderte Level1-Anmeldung
ohne OTP moeglich. Die Browser-Sicherheitsregel verlangt dafuer vor dem
Umschalten eine ausdrueckliche Bestaetigung. Die reine Strukturvorbereitung
ist keine Provider- oder Gesamtfreigabe. Die Anwendungs-/Policyaktivierung
braucht zusaetzlich den geprueften Abgleich der nativen Auth-Dateivarianten.

DEV-Webendabnahmen bleiben getrennt: Chrome konnte dev.clubunio.ch weiterhin
nicht aufloesen, waehrend der Terminal-Healthcheck erfolgreich war. Keine
Browser-DNS-/Proxy-/Sicherheitskonfiguration geaendert.
