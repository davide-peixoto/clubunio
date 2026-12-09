# Mobile Anmeldung: Passwort nur einmal (05.12.2026)

## Ursache und Abgrenzung

Der Fix vom03.12. bezog sich auf Web-Step-up. Mobile Pairings waren explizit
ausgenommen und setzten im zweiten Rollen-MFA-Request weiterhin prompt=login
und max_age=0. Dadurch wurde das gerade bestaetigte Passwort nochmals verlangt.
Die fruehere pauschale Erledigtmeldung deckte den mobilen Ablauf nicht ab.

## Korrektur

Nur die bereits serverseitig gespeicherte, an Account und Subject gebundene
Rollen-Step-up-Fortsetzung unter Web-SSO verwendet jetzt auch bei mobilem
Pairing max_age=300 und kein prompt=login. Der erste mobile Einstieg bleibt
bei prompt=login/max_age=0. Erzwungene Neuanmeldung nach erstmaliger
Identitaetsverknuepfung bleibt frisch; Legacy ohne SSO bleibt unveraendert.

Die Callback-Pruefung auf frische Authentifizierung (maximal fuenf Minuten),
MFA-ACR, Token-Signatur, Account-/Subjectbindung, Pair-/Return-Secret und
urspruenglichen App-Geraetenachweis bleibt erhalten. Kein Token wird zwischen
Apps kopiert. Keine Realm-/MFA-/Session-/Theme-Konfiguration oder App-Binaerdatei
geaendert. Kein neuer App-Build fuer diesen serverseitigen Fix erforderlich.

## Tests

19 gezielte Tests/120 Assertions bestanden. Neue Regressionen pruefen mobilen
Step-up ohne zweite Passwortanforderung und weiterhin frischen ersten Pair-
Einstieg sowie forceFreshAuthentication. Native DE/EN-QA: je24 Pruefungen auf
DEV und Stage bestanden, keinerlei DB-Schreibzugriffe oder externe Aufrufe.

Separater echter Keycloak-DEV-Test mit Wegwerfkonto: erster Login mit
prompt=login/max_age=0, zwei Sekunden Abstand, alter zweiter Request verlangt
Passwort; korrigierter Request fordert MFA direkt. MFA abgeschlossen, signiertes
ID-Token auf Identitaet und MFA-ACR geprueft. Testkonto entfernt, keine E-Mail.
Dies ist ein Provider-Test; persoenlicher iPhone-End-to-End-Test bleibt offen.

## Auslieferung

Quellcommit `3e0f1c39efd29ab29cddef3eb7cbe0770dd7a5b4`.
Nur zwei gezielte Bedingungsaenderungen am nativen Controller und der CLI-QA-
Helfer, exakte Vorherhashes, atomarer Austausch, UID/GID/Mode/benannte ACLs
erhalten. Native App-Benutzer pruefen Laufzeit; ENV/Config/Composer-Lock bleiben
unveraendert. FPM sanft geladen. Keine DDL oder Datenmigration.
DEV, Stage und PROD aktiviert: je24 native Checks erfolgreich, HTTPS /up200.
PROD-Gate:273 Erhaltungspruefungen, Schema192 unveraendert, Kopiedelta ohne
Konflikte und Wiederholung0Writes, keine Live-Importwrites und keine Runtime-
Baselineabweichung. Nach Deploy exakte Artefakte und nativer Bootstrap geprueft.
Vollstaendige Offline-Regression vor Push verpflichtend ueber den isolierten
Pre-Push-Checkout; finale GitHub-Ausfuehrung wird anschliessend kontrolliert.

Privater Plan `/root/clubunio-releases/mobile-mfa-stepup-20261205/plan.json`,
Release-ID `dbcbdf08e9d74e298e5515596b007836`.
Frischer Snapshot ausschliesslich mit vorhandenem lesendem Exporter erzeugt,
privat transportiert und Rechte root-privat gesetzt. Kein vorgelagerter Live-
Import und kein neuer Quell-/Providerjob. Schema192 unveraendert inspiziert.
Belege unter `evidence/mobile-mfa-stepup-20261205/`.

## Rueckweg

Vorherbilder sind in den Installationsbelegen angegeben (historischer Prefix
mfa-stepup-<ziel>-<zeit>). Gegen die ausgelieferten SHA-Pins vergleichen,
Controller und QA-Vorherbilder mit ACL/Metadaten wiederherstellen und FPM laden.
PROD-Ruecknahme ebenfalls durch Release-Gate. Keine DB-Ruecksicherung,
Abschaltung der MFA oder Lockerung der Pair-/App-Nachweise.
