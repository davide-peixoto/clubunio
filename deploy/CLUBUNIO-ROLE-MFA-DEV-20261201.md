# DEV-MFA: beide Clientflows aktiviert und geprueft (01.12.2026)

Aktueller Folgeauftrag: natives Rollen-MFA-Paket mit 25 Checks geprueft, ersten
Versuch wegen fehlendem separatem DEV-Plattform-Flow/ACR-Mapping vollstaendig
zurueckgenommen. Policy weiterhin aus; erneute Adminanmeldung fuer das letzte
Provider-Gate erforderlich.
[App-Paket, getesteter Rueckweg und Abschlussplan](CLUBUNIO-ROLE-MFA-APP-DEV-20261201.md).


Nach ausdruecklicher Benutzerfreigabe die Browser-Overrides ausschliesslich von
`clubunio-verein-dev` und `clubunio-sv-sissach-dev` ueber die angemeldete
Keycloak-Adminconsole auf `clubunio-verein-dev-stepup-v3` umgestellt. Beide
Speicherungen von der Adminconsole bestaetigt. Keine Appquellen, Featureflags,
Rollen oder Faktoren bestehender Benutzer geaendert. Keine Schema-/Datenmigration
in der ClubUnio-Anwendung, keine Dienste neu gestartet.

## Aktiver DEV-Stufenflow

Der bisherige Flow `clubunio-verein-dev-mfa` ist trotz seines Namens auch an
Stage-/PROD-Clients gebunden und bleibt dort unveraendert. Die Realm-
Standardbindung und alle anderen Clientbindungen sind unveraendert.

| Reihenfolge | Unterflow | Anforderung | Ausfuehrungen |
| --- | --- | --- | --- |
| 0 | clubunio-dev-v3-loa1 | Conditional | Condition Level of Authentication1 Required; Username Password Form Required |
| 1 | clubunio-dev-v3-loa2 | Conditional | Condition Level of Authentication2 Required; OTP Form Required |

Level1 Max Age36000, Level2 Max Age0. Das bestehende ACR-Mapping
`clubunio-mobile-mfa` auf Level2 ist erhalten. Die ungebundene Kopie
`clubunio-verein-dev-stepup-v2` bleibt eine unveraenderte Referenz des alten
Flows. [Strukturnachweis vor Aktivierung](evidence/role-mfa-dev-20261201/candidate.json).

Die Adminconsole uebernahm beim zweiten Client zusaetzlich eine Logout-URL aus
dem zuvor bearbeiteten Clientformular. Diesen Nebeneffekt ueber die Settings-
Maske entfernt. Der abschliessende Datenbankvergleich bestaetigt: **exakt zwei
Browserbindungen geaendert; saemtliche Clientzeilen und Clientattribute wieder
identisch zum vorher gesicherten Stand**. Damit sind auch Stage-/PROD-
Clientkonfigurationen sowie die Realm-Browserbindung unveraendert.
[Vorher-/Nachher-Nachweis](evidence/role-mfa-dev-20261201/activation.json).
Private vollstaendige Fingerprint-Snapshots lokal unter
`storage/framework/testing/role-mfa-activation-20261201`, nicht im Repository.

## Login- und MFA-Abnahme

Realer Authorization-Code-/PKCE-S256-Durchlauf gegen Keycloak fuer beide DEV-
Clients, je mit eigener synthetischer Identitaet. Die jeweils registrierte
Callbackadresse verwendet, keine echte Benutzeranmeldung oder Mails:

- Falsches Passwort abgelehnt; korrektes Passwort bei Level1 ausreichend.
- Einfacher Login liefert signiertes ID-Token mit `acr=1`, niemals starke MFA.
- Explizite starke ACR-Anforderung erzwingt OTP-Einrichtung.
- Synthetischen OTP-Faktor eingerichtet und Anmeldung abgeschlossen.
- Frischer starker Login mit vorhandenem Faktor verlangt erneut OTP;
  falscher Code abgelehnt, korrekter Code erfolgreich.
- Einrichtung und Faktorlogin liefern `acr=clubunio-mobile-mfa`.
- Jedes ID-Token kryptografisch gegen die HTTPS-JWKS geprueft: RS256,
  Issuer, Subject, Nonce, Audience/AZP, Ablauf und frische Authentifizierung.
- Testkonten einschliesslich Faktoren anschliessend entfernt; abschliessende
  Datenbankzaehlung bestaetigt null verbleibende `qa-role-mfa-*`-Identitaeten.

Der Realm verbietet OTP-Wiederverwendung. Deshalb wartet die Probe zwischen
Einrichtung und frischem Faktorlogin auf das naechste 30-Sekunden-Zeitfenster.
Passwoerter, OTP-Secrets, Codes und Tokens bleiben ausschliesslich im Speicher.

Belege: [ClubUnio DEV](evidence/role-mfa-dev-20261201/provider-verein.json),
[SV Sissach DEV](evidence/role-mfa-dev-20261201/provider-sv-sissach.json).
Wiederholbare Probe auf dem Identity-VPS:
`python3 check-role-mfa-provider.py --client clubunio-verein-dev` bzw.
`--client clubunio-sv-sissach-dev`; andere Clients sind nicht zugelassen.
Benutzt den bestehenden DEV-Migrationsservice fuer kurzlebige Testkonten,
keine Clientadministration oder neuen Rechte.

Beide echten DEV-Webeinstiege `/vereinslogin/oidc/start` liefern HTTP302 an den
richtigen Keycloak-Client, verlangen weiterhin starke ACR und PKCE S256.
Beide `/up` liefern HTTP200 mit gueltigem TLS.
[Webeinstiegsnachweis](evidence/role-mfa-dev-20261201/app-login-start.json).

Zusaetzliche Regression: 22 lokale PHP-Tests/98 Assertions fuer Rollenpolicy,
Mobile Assurance und OIDC-Callbacks erfolgreich. Acht netzwerkfreie Python-
Securitytests pruefen Signaturen, manipulierte Tokens, falsche Nonce/Audience/
Issuer, abgelaufene/veraltete Anmeldung und RFC6238-TOTP-Referenzwerte.
3076 DE-/EN-Uebersetzungsschluessel erfolgreich geprueft.

## Verbleibende Anwendungsabnahme

Die rollenbezogene Anwendungs-Policy bleibt deaktiviert. Die sechs vorbereiteten
nativen Auth-Dateivarianten sind nicht ausgerollt; ihr Abgleich und die anschliessende
Policyaktivierung bleiben eine separate Pendenz. Die aktuelle Anwendung fordert
weiterhin starke MFA. [Nativer Statusnachweis](evidence/role-mfa-dev-20261201/native-policy-status.json).
Der Provider-Abschluss ist keine Dashboard-/Mitglieder-
Anmeldung mit einem fachlich zugeordneten realen Konto: Die synthetischen Konten
wurden nur bis zum IdP-Callback und Tokenaustausch geprueft; der Anwendungs-
Callback wurde mit ihnen nicht aufgerufen. Keine bestehende Benutzerzuordnung
oder Fachdatensaetze fuer diese Probe angelegt.

## Rueckweg

Bei einer Regression ausschliesslich die Browser-Overrides beider DEV-Clients
wieder auf `clubunio-verein-dev-mfa` setzen. Realm-Default, Stage-/PROD-Clients
und bestehende Benutzerfaktoren unveraendert lassen. Danach den konkreten
Login-/MFA-Fehler und die starke ACR-Anforderung erneut pruefen. Kein allgemeiner
Realm-Restore, keine Datenmigration oder App-Ruecknahme erforderlich.
