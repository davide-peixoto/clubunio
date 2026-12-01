# Rollen-MFA auf DEV: Paket geprueft, Plattform-Gate offen (01.12.2026)

Aktueller Endstand: **bisherige DEV-Authquellen, Env und Configcache vollstaendig
wiederhergestellt; Rollenpolicy aus.** Beide zuvor freigegebenen Vereins-
DEV-Clients bleiben auf dem geprueften Stufenflow. Stage und PROD unveraendert.

## Fertiges Paket und native Abnahme

Neun normalisierte Dateien aus Quellstand `93ec644f` gegen eine frische Kopie
der nativen Varianten verglichen. Der alte Mergeversuch mit Konfliktmarkern
wurde nicht benutzt. Der aktuelle Abgleich ergibt additive Assurance-/Policy-
Pruefungen und den bewusst geaenderten Stufenlogin; die DEV-Domain-/Pairing-/
Einladungs-/Portal-/Owner-Support-Logik bleibt erhalten.

- PlatformOidcController: frischer Basislogin, konto-/subjectgebundener Step-up,
  starke Plattformanmeldung und gespeicherte Web-Assurance.
- AccountSecurity und KeycloakMobileAssurance: hoechste Rollenpflicht ueber
  Mandanten, freiwillige Faktoren und Invalidierung nach Rollenwechsel.
- KeycloakWebAssurance und RoleMfaPolicy: neue, zusammengehoerende Pruefungen.
- RequireStrongWebSession und RequirePlatformAdministrator: gespeicherte
  Assurance bei Folgezugriffen pruefen, keine einfache Sitzung nach Beforderung.
- KeycloakLogoutState als benoetigter Helper; kein Backchannel-Flag aktiviert
  und keine neue Watermark-Tabelle/Migration vorausgesetzt.
- Config `clubunio-role-mfa.php`: standardmaessig aus.

[Quellmanifest mit Vorher-/Nachher-Hashes](evidence/role-mfa-app-20261201/source-manifest.json).

25 native PostgreSQL-Pruefungen sowohl im inaktiven Kandidaten als auch nach
dem ersten Einspielen erfolgreich: Admin/Office/TL verpflichtend, Trainer/
Mitglied optional, staerkste mandantenuebergreifende Rolle, Plattformadmin,
effektive aktuelle TL-Zuordnung, freiwilliger Faktor, Frische, Flag-aus-Fallback,
Web-/Mobile-Stempel, Mitgliederportal-Callback, echte Sitzungsmiddleware,
Entzug nach Beforderung, gebundener Office-Step-up, Subjectwechsel abgelehnt
und erfolgreicher starker Backoffice-Callback. Alle synthetischen Fachkonten,
Mitgliedszuordnungen, Rollen, Faktoren und Mandanten vollstaendig zurueckgerollt.

[Inaktiver Kandidat](evidence/role-mfa-app-20261201/candidate-qa.json),
[nativer Test des eingespielten Pakets](evidence/role-mfa-app-20261201/native-qa.json).
Die nativen Callbacktests ersetzen ausschliesslich den IdP-Codeaustausch mit
einem Stub; sie sind keine echte persoenliche Browser-/Dashboard-Anmeldung.
Keine Provider, Mails oder Zahlungsdienste aus diesen Tests aufgerufen.
Die vorherige echte Providerabnahme der zwei Vereinsclients bleibt separat
[dokumentiert](CLUBUNIO-ROLE-MFA-DEV-20261201.md).

55 lokale Regressionstests/677 Assertions fuer Policy, OIDC, Mobile-Pairing,
Security-Hardening, Notfalllogin und Owner-Support erfolgreich. Acht netzwerkfreie
Python-Securitytests und 3076 DE-/EN-Schluessel erfolgreich geprueft.

## Erster Einspielversuch und vollstaendiger Rueckweg

Neun Dateien kurzzeitig auf dem bestehenden DEV-Releasepfad installiert;
`CLUBUNIO_ROLE_MFA_ENABLED=true` und ausschliesslich der entsprechende gecachte
Configwert gesetzt. Unter kurzer DEV-Wartung mit geprueftem FPM-Reload.
Die nativen 25 Checks und beide HTTP-Healthchecks waren erfolgreich.
Env und Configcache vorher verschluesselt gesichert und durch Entschluesseln
bytegleich nachgeprueft. Andere Envbytes, Configwerte und Composer-Lock erhalten.
[Historischer Installationsbeleg](evidence/role-mfa-app-20261201/installed.json).

Der anschliessende Plattform-Gatecheck zeigte jedoch: Der gesonderte Client
`clubunio-platform-dev` hat weder eigenes Browser-Override noch ACR-Mapping.
Der nun strikt starke Plattformcallback darf damit nicht als vollstaendig
abgenommen gelten. Die Adminanmeldung war beim Oeffnen der Clientliste bereits
abgelaufen; es wurde keine Keycloak-Einstellung in diesem Folgepaket geaendert.
Das Plattform-Gate haette vor dem ersten Einspielen vollstaendig geprueft werden
muessen. Fuer den erneuten Versuch ist es jetzt zwingende Installationsvoraussetzung.

Deshalb das gesamte Paket zurueckgenommen: alle neun vorherigen Dateistaende
bzw. deren vorheriges Fehlen, `.env`, Configcache und Composer-Lock stimmen
exakt mit dem Ausgangs-Fingerprint ueberein. Rollenpolicy wieder aus. Beide
DEV-Healthchecks danach HTTP200. Keine Schemaaenderung. Der Rueckweg ist somit
auch praktisch getestet, nicht nur beschrieben.
[Endgueltiger Ruecknahmebeleg](evidence/role-mfa-app-20261201/rolled-back.json).
[Alle IdP-Clientmetadaten einschliesslich Stage/PROD unveraendert](evidence/role-mfa-app-20261201/idp-unchanged.json).

Private Sicherungen/Belege des ersten Versuchs:
`/root/role-mfa-app-20261201` auf dem Pi; Env/Configcache nur verschluesselt.
Inaktiver Kandidat unter
`storage/framework/testing/role-mfa-app-20261201/candidate` auf DEV.
CLI-Probe: `php tools/role-mfa-dev-qa.php dev --candidate`.
Keine Konfliktmarker in diesen Kandidaten, kein allgemeines Runtime-Update.

## Konkreter naechster Schritt nach erneuter Adminanmeldung

Nur `clubunio-platform-dev` in Realm `clubunio` vervollstaendigen:
Browser-Override auf den bestehenden obligatorischen OTP-Flow
`clubunio-verein-dev-mfa`, ACR-Mapping `clubunio-mobile-mfa` auf `2`.
Damit bleibt eine Plattformanmeldung auch ohne angeforderten ACR faktorpflichtig.
Den gemeinsam auch von Stage/PROD verwendeten Flow selbst nicht bearbeiten.
Realm-Default sowie alle anderen Clients und Rollen unveraendert lassen.
Clienteinstellungen vor/nachher vergleichen und UI-Nebeneffekte ausschliessen.

Vor erneutem Ausrollen den realen Plattform-Providertest mit kurzlebigem
synthetischem Konto ausfuehren:
`python3 check-role-mfa-provider.py --client clubunio-platform-dev`.
Die vorbereitete Probe prueft OTP-Pflicht auch ohne ACR-Anforderung,
Falscheingaben, Einrichtung, erneuten starken Login und signierte Claims.
Sie ist fuer den Plattformclient noch **nicht bestanden/ausgefuehrt**.

Erst den erfolgreichen Beleg unter
`/root/role-mfa-app-20261201-v2/platform-provider.json` ablegen. Der Installer
`install-role-mfa-dev.py` verweigert den zweiten Versuch ohne diesen Beleg.
Dann frische Dateipins pruefen, Kandidaten-/native QA wiederholen und beide
Vereins- sowie Plattform-Webeinstiege und Folgezugriffe pruefen. Neuer Versuch
mit eigenen Sicherungen im Verzeichnis `...-v2`, alte Belege nicht ueberschreiben.
Ruecknahmehelfer:
`python3 rollback-role-mfa-dev.py --release role-mfa-app-20261201-v2`.

Fuer diesen letzten Adminschritt ist eine erneute Anmeldung im offenen Chrome-
Keycloak-Tab noetig. Keine Credentials oder Einmalcodes im Chat benoetigt.
