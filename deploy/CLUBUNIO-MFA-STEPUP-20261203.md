# Passwort einmal, danach MFA (03.12.2026)

## Ursache

Der rollenabhaengige Login prueft zuerst die Identitaet ohne MFA-Anforderung,
dann die Rolle im ClubUnio-Backend. Bei MFA-Pflicht startet er einen zweiten,
an Account und Keycloak-Subject gebundenen OIDC-PKCE-Request. Dieser hatte
max_age=0 und erzwang dadurch erneut das Passwort. Der Fehler war zeitabhaengig:
bei zwei Requests innerhalb derselben Sekunde blieb er im bisherigen Test verborgen.

## Korrektur

Nur Web-Rollen-Step-up bei eingeschaltetem Web-SSO und ohne mobile Paarung
verwendet max_age=300. So bleibt die vorhandene Fuenf-Minuten-Frischegrenze
massgeblich, ohne das soeben bestaetigte Passwort erneut zu verlangen.
MFA-ACR, Signaturpruefung, Account-/Subjectbindung und Callback-Frischepruefung
bleiben zwingend. Aeltere Anmeldungen erfordern weiterhin frische Authentifizierung.
Native Paarung, Einladungen, Plattformmigration und Legacy-SSO-aus behalten
max_age=0. Keine Keycloak-Flow-, MFA-, Session- oder Theme-Konfiguration geaendert.

## Abnahme

19 lokale Tests/113 Assertions bestanden, einschliesslich Accountbindung,
Signatur/Refresh, MFA-ACR und Frische. Native QA prueft je22 DE/EN-Vertraege:
normaler Login, Web-Step-up, mobile Paarung und Legacy; keine DB-Schreibzugriffe
oder Provideraufrufe.3079 DE/EN-Schluessel erfolgreich geprueft.

Echter Keycloak-DEV-Test mit separatem Wegwerfkonto: Passwortanmeldung,
Code-Austausch, zwei Sekunden Abstand, max_age=0 verlangt erneut Passwort;
max_age=300 fuehrt direkt zur MFA-Einrichtung. MFA abgeschlossen, signiertes
ID-Token mit korrekter Identitaet und MFA-ACR geprueft; Testkonto entfernt.
Kein Zugriff auf persoenliche Passwoerter/OTP und keine Testmail.
Persoenlicher End-to-End-Browsertest mit dem betroffenen Konto steht noch aus.

## Auslieferung und Rueckweg

DEV und Stage mit Vorherhashpruefung, gezieltem Austausch ausschliesslich des
Start-Request-Blocks, Erhalt nativer Controller-Erweiterungen und benannter ACLs.
Je zwei Dateien: Controller und CLI-QA. Native App-Benutzerpruefung bestanden,
ENV/Config/Composer-Lock erhalten, FPM sanft geladen. Keine Datenmigration.
Auf DEV, Stage und PROD aktiv; je22 native Pruefungen bestanden, HTTPS /up200.
PROD ueber versiegelten Releaseplan und verpflichtenden Import-Gate:
Schema unveraendert,268 Erhaltungspruefungen, Kopiedelta3 Inserts/98 Updates,
keine Konflikte, Wiederholung0Writes. Keine Delta-Schreibzugriffe auf Live;
keine Runtime-Baselineabweichung. PROD-Ownerkommando mit Wrapper-Ticket.
Release-ID `4cf1250a3d1f421abee5a3b3ee357b31`, privater Plan
`/root/clubunio-releases/mfa-stepup-20261203/plan.json`.
Quellfix `7e3171a89dd965a5da4baeb8274870b8380e950b`; Paketcommit
`ca2cd8633e0412a68f20fb212a47ec23b3a4f6af` enthaelt diesen Vorfahren.
Die Live-Controller wurden blockweise zusammengefuehrt; fremde Erweiterungen erhalten.

Belege: `evidence/mfa-stepup-20261203/`.
Vorherbilder root-privat unter `/root/clubunio-releases/mfa-stepup-<env>-<zeit>`.
Rueckweg: nur gegen die ausgelieferten SHA-Pins, Controller und QA-Vorherbilder
unter Erhalt von UID/GID/Mode/ACL wiederherstellen und FPM laden; PROD erneut
ueber das Release-Gate. Kein Datenbankrestore oder Abschalten von MFA.
