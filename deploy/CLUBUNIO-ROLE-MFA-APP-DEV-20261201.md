# Rollen-MFA auf DEV aktiv und abgenommen (01.12.2026)

Aktueller Endstand: **Neun Auth-Dateien auf DEV aktiv; rollenbezogene Policy
in Env und Configcache eingeschaltet.** Plattform-DEV-Client mit verpflichtendem
OTP und ACR-Mapping ergaenzt, echter Providertest bestanden. Beide Vereins-
DEV-Clients bleiben auf dem geprueften Stufenflow. Stage und PROD unveraendert.
[Verifizierter aktueller Laufzeitstand](evidence/role-mfa-app-20261201/current-status.json).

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
[Ruecknahmebeleg des ersten Versuchs](evidence/role-mfa-app-20261201/rolled-back.json).
[IdP-Metadaten nach dem ersten Versuch unveraendert](evidence/role-mfa-app-20261201/idp-unchanged.json).

Private Sicherungen/Belege des ersten Versuchs:
`/root/role-mfa-app-20261201` auf dem Pi; Env/Configcache nur verschluesselt.
Inaktiver Kandidat unter
`storage/framework/testing/role-mfa-app-20261201/candidate` auf DEV.
CLI-Probe: `php tools/role-mfa-dev-qa.php dev --candidate`.
Keine Konfliktmarker in diesen Kandidaten, kein allgemeines Runtime-Update.

## Zweiter Versuch erfolgreich abgeschlossen

Nach erneuter Adminanmeldung ausschliesslich `clubunio-platform-dev` in Realm
`clubunio` ueber die Adminconsole geaendert: Browser-Override auf den bestehenden
obligatorischen OTP-Flow `clubunio-verein-dev-mfa`; ACR-Mapping
`clubunio-mobile-mfa` auf `2`. Der Flow selbst, Realm-Default und alle anderen
Clientzeilen, Attribute und Bindungen sind unveraendert, insbesondere Stage/PROD.
Die Adminconsole hat zusaetzlich elf zuvor nur implizite Standardwerte explizit
serialisiert; sie entsprechen den bereits vorher sichtbaren On-/Off-/Default-
Einstellungen. Keine Logout-URL oder sonstigen Clientfelder uebernommen.
[Erwartete DEV-Clientaenderungen und Standardwerte](evidence/role-mfa-app-20261201/platform-client-activation.json).

Der reale Providertest mit kurzlebigem synthetischem Konto bestaetigt:
OTP-Pflicht auch ohne ACR-Anforderung, falsches Passwort abgelehnt,
OTP-Einrichtung erfolgreich, falscher OTP-Code abgelehnt, frischer Faktorlogin
mit signiertem `acr=clubunio-mobile-mfa`. RS256-Signatur, Issuer, Subject,
Nonce, Audience/AZP, Ablauf und Authentifizierungsfrische geprueft. Testkonto
inklusive Faktor entfernt, keine Mails.
[Plattform-Providerabnahme](evidence/role-mfa-app-20261201/platform-provider.json).

Erst danach den abgesicherten zweiten Installer auf dem Pi ausgefuehrt.
Alle neun Ausgangsdateien sowie Env-/Configcache-/Composer-Hashes waren seit
dem Review unveraendert. Kandidatenabnahme mit 25 nativen Rollbackchecks erneut
gruen; neun Dateien und exakt ein Featureflag auf DEV aktiviert, FPM geprueft
und geladen, Wartung beendet. Env und Configcache erneut verschluesselt und
mit bytegleicher Entschluesselung gesichert. Andere Envbytes, Configwerte und
Composer-Lock erhalten, keine Migration oder Rollen-/Faktorenveraenderung.
[Installation v2](evidence/role-mfa-app-20261201/v2-installed.json),
[Kandidat v2](evidence/role-mfa-app-20261201/v2-candidate-qa.json),
[native Installationsabnahme v2](evidence/role-mfa-app-20261201/v2-native-qa.json).

Die abschliessende native Abnahme auf 29 Checks erweitert: Ein einfacher
Plattformcallback wird abgelehnt, ein starker meldet das synthetische
Plattformkonto an; die echte Administrator-Middleware akzeptiert dessen
Folgezugriff und beendet die Sitzung nach Entfernen des Assurance-Belegs.
Alle Fachfixtures wieder vollstaendig zurueckgerollt. Der IdP-Codeaustausch
bleibt in diesen nativen Callbacktests gestubbt; die echte Providerabnahme
ist der separate Nachweis oben.
[29 abschliessende native Checks](evidence/role-mfa-app-20261201/final-native-qa.json).

Echte HTTPS-/FPM-Einstiege beider Vereinsdomains sowie der Plattform geprueft:
richtiger Client und Redirect, PKCE S256, frische Anmeldung; Vereinslogin
beginnt ohne MFA-Claim und entscheidet nach Identitaetspruefung anhand der
Rollen, Plattform fordert immer starke ACR. Beide Healthchecks HTTP200.
[Webeinstiege nach Aktivierung](evidence/role-mfa-app-20261201/final-web-entrypoints.json).
55 lokale Regressionstests/677 Assertions und 3076 DE-/EN-Schluessel erneut gruen.

Persoenliche Browser-/Dashboard- und native Geraeteabnahme bleiben getrennt.
Das technische Rollen-MFA-Paket ist abgeschlossen; es wurde kein echtes
Benutzerkonto, kein bestehender Faktor und keine fachliche Zuordnung fuer
Tests geaendert. Aeltere Sitzungen ohne Assurance-Beleg verlangen eine neue
Anmeldung; einfache Sitzungen werden nach Beforderung zu geschuetzten Rollen
unmittelbar abgewiesen.

## Rueckweg des aktiven Pakets

Private Sicherungen und Belege: `/root/role-mfa-app-20261201-v2` auf dem Pi.
Ruecknahme aller neun Dateistaende und von Env/Configcache:
`python3 /root/role-mfa-app-20261201-v2/rollback-role-mfa-dev.py --release role-mfa-app-20261201-v2`.
Der Helfer prueft vorab aktuelle Dateipins und den exakten Config-/Envdelta.
Quell-/Config-Rueckweg wurde im ersten Versuch real durchgefuehrt.
Die neue strengere Plattform-IdP-Bindung kann bei einer App-Ruecknahme erhalten
bleiben; kein schwaecherer Plattformlogin ist fuer den Rueckweg erforderlich.
Keine gemeinsame Flowdefinition oder Stage-/PROD-Bindung zuruecksetzen.
