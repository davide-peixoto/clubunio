# Rollenbezogene MFA

Aktueller Folgeauftrag: natives Rollen-MFA-Paket mit 25 Checks geprueft, ersten
Versuch wegen fehlendem separatem DEV-Plattform-Flow/ACR-Mapping vollstaendig
zurueckgenommen. Policy weiterhin aus; erneute Adminanmeldung fuer das letzte
Provider-Gate erforderlich.
[App-Paket, getesteter Rueckweg und Abschlussplan](CLUBUNIO-ROLE-MFA-APP-DEV-20261201.md).


30.11.2026. Implementierung und lokale Fachabnahme, noch keine Provider- oder
Liveaktivierung. Flag `CLUBUNIO_ROLE_MFA_ENABLED` standardmaessig aus; ohne Flag
bleibt die bisherige strengere Anmeldelogik erhalten. Keine Faktoren entfernen.

Verpflichtend: aktive Plattformadministratoren, Vereinsadmins, Office und
technische Leiter. Aktive TL-Zuordnungen mit genehmigter Eigenzuordnung in
aktuellen Mannschaften/Saisons zaehlen ebenfalls. Trainer/Mitglieder/Vertreter
ohne solche Zusatzrollen werden nicht allein wegen ihres Anlegedatums zur
Einrichtung gezwungen. Vorhandene freiwillige lokale Faktoren bleiben wirksam.
Ein technisches API-only-Konto ist kein persoenlicher MFA-Login.

Ein App-Token darf mehrere Mandanten oeffnen. Deshalb gilt fuer ein gemeinsames
Konto die hoechste vorhandene Anforderung: wer irgendwo aktive geschuetzte
Rechte besitzt, benoetigt MFA vor der konto-weiten Sitzung. Nicht durch Wahl
eines anderen Vereins oder einen clientseitigen Rollennamen umgehbar.
Rollen werden frisch ermittelt. Der Sitzungsstempel aendert sich bei Wechsel
der MFA-Pflicht; vorhandene einfache Web-/App-Sitzungen werden dadurch ungueltig.

Web/OIDC: initialer Vereinslogin kann bei aktivierter Policy ohne MFA-ACR
beginnen. Nach verifiziertem Code/PKCE/Nonce/Issuer/Subject entscheidet das
Backend, nicht der Browser. Geschuetzte Konten bekommen einen gebundenen
Step-up mit Account/Subject/Verfallszeit und frischer MFA-ACR. Beim zweiten
Callback muessen Person und Subject identisch sein; unzureichende ACR wird
abgelehnt, keine Redirect-Endlosschleife. Plattformlogin bleibt immer stark.
App-Pairing behaelt Geraeteproof, Return-Secret und Einmalverbrauch. Ein
einfacher Loginbeleg ist niemals ein starker Beleg nach einer Rollenvergabe.

## Auslieferungsgate

Vor Aktivierung fuer DEV den bestehenden DEV-Client-Flow auf dem gemeinsamen
Identitaetsdienst pruefen: Basislogin muss ohne verpflichtende OTP-Ausfuehrung
moeglich sein, angeforderte MFA-ACR muss weiterhin OTP oder einen gleichwertigen
benutzerverifizierten Passkey zwingend verlangen. Keine globale Realm- oder
Stage-/PROD-Clientaenderung. Vorhandene Required Actions persoenlicher Konten
nicht pauschal entfernen. Wizard-/Geraetewechsel-/Recovery- und echte App-
Abnahme separat nachweisen; die PHP-Tests ersetzen keine Providerabnahme.

Rueckweg: Flag deaktivieren und vorherige strengere Policy wiederverwenden.
Keine Schemaaenderung, keine Benutzerrollen oder gespeicherten Faktoren geloescht.

## Tatsachliche DEV-Providerpruefung 30.11.2026

`check-role-mfa-provider.py` hat mit einer kurzlebigen synthetischen Identitaet
zwei echte Code/PKCE-Anmeldeflows gegen `clubunio-verein-dev` geprueft. Ohne
MFA-Anforderung erschien trotzdem `kc-totp-settings-form`; mit ausdruecklicher
MFA-ACR ebenfalls. Keine Mail ausgeloest; Testidentitaet wieder entfernt.
Damit ist das Provider-Gate ausdruecklich NICHT bestanden; Flag bleibt aus.

Der DEV-Quellabgleich bestaetigt zudem, dass dort die lokale Klasse
`KeycloakWebAssurance` noch nicht ausgeliefert ist und der OIDC-Controller eine
eigene bestehende Variante hat. Das gesamte MFA-Quellpaket (Controller,
AccountSecurity, beide Assurance-Klassen, Policy/Config) wird deshalb aus dem
Vereins-DEV-Payload ausgeschlossen. Nicht nur ein einzelnes fehlendes File
nachkopieren oder bestehende Authentifizierung still durch einen neueren
Baseline-Stand ersetzen. Lokale Tests/Commit bleiben getrennt vom spaeteren,
gezielt freizugebenden Provider-/Auth-Release.

Der gelesene DEV-Flow besitzt eine Passwortausfuehrung und eine einzige
bedingte LoA-2-Untergruppe. Er braucht vor LoA2 eine korrekt konfigurierte
Basis-LoA-Stufe bzw. einen separaten geprueften DEV-Flow. Vorhandene Realm-,
Stage-/PROD- und Plattformflows werden nicht direkt per SQL umgeschrieben.
Die offizielle [Keycloak-Step-up-Dokumentation](https://www.keycloak.org/docs/latest/server_admin/#_step-up-flow)
beschreibt getrennte Basis- und zweite Stufe und die notwendige serverseitige
Pruefung der angeforderten ACR. Eine niedrigere Browseranforderung darf nie
genuegen, um geschuetzte ClubUnio-Rollen zu benutzen.
