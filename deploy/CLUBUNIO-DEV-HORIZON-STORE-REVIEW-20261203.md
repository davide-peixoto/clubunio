# FC Horizon: DEV-Storezugang am 03.12.2026

> Aktuell: Storekonten OHNE MFA auf ausdrueckliche Betreiberkorrektur.
> Die historische MFA-Einrichtung weiter unten ist aufgehoben;
> verbindlicher aktueller Stand siehe abschliessenden Korrekturabschnitt.


Expliziter Auftrag: Testzugang fuer Storepruefungen im vorhandenen DEV-Demoverein.
Keine PROD-/Stage-Aenderung, kein Release, keine Storeeinreichung. Gemeinsamer
Keycloak-Realm nur um zwei dedizierte synthetische Identitaeten erweitert;
keine Rechte/Bedingungen bestehender Konten, Clients oder Realm-Flows geaendert.

## Eingerichtet

- https://dev.clubunio.ch, DB clubunio_dev, FC Horizon DEMO / fc-horizon-demo,
  Mandant19490; vorhandene12 synthetische Mitglieder und vier Teams erhalten.
- Apple: horizon.review.apple@example.invalid.
- Google: horizon.review.google@example.invalid.
- Je ein neues synthetisches erwachsenes Mitglied, bestaetigter Self-Link und
  Trainerzuordnung zu den vier Demoteams. Rolle trainer/Portal, genau eine
  Mandantenmitgliedschaft; keine Vereinsadmin-/Plattformrechte.
- Exakte Keycloak-Issuer-/Subject-Verknuepfung, eigenes zufaelliges dauerhaftes
  Passwort, keine Required Actions/OTP-Einrichtung fuer diese regulaere Rolle.
  Bestehende rollenbasierte MFA unveraendert; kein Authentifizierungs-Bypass.
  example.invalid ist ein synthetischer Benutzername, kein erreichbares Postfach.
  Kein Mail-, Push- oder Einladungversand.
- Vier fehlende App-Moduloptionen im Demoverein ergaenzt: Spesen, Mitglieder,
  My Teams, Teamplanung. Bestehende Chatfreigabe und Release-Regeln erhalten.
- Vier kommende synthetische Trainings am05.–08.12.2026, je18:00–19:30,
  fuer die vier Teams ergaenzt; keine alten Termine ueberschrieben. Vor jeder
  Einreichung Termine erneut pruefen/gezielt erneuern.

## Geheimnisse

Passwoerter/Subjects nur auf DEV unter
`/root/clubunio-review/dev-horizon/credentials.json` (0700/0600).
Lokale Betreiberkopie ausserhalb Git:
`C:\Users\Administrator\Documents\ClubUnio-Private\FC-Horizon-DEV-Store-Zugang.json`.
Windows-Ordner-ACL nur aktueller Benutzer und SYSTEM. Keine Passwoerter in
Chat, Git, Screenshots oder oeffentlichen Storetexten. Spaeter ausschliesslich
die passenden privaten Apple-/Google-Prueferfelder befuellen.

## Abnahme und Wiederholung

`tools/prepare-dev-horizon-review.php`: CLI-only, feste DEV-Wurzel/DB,
Mandant-ID/Slug und Issuer. Standard vor Anlage nur Kollisionspruefung;
`--apply` erzeugt ausschliesslich diese beiden neuen Identitaeten. Vorhandene
Namen werden nie uebernommen. Wiederholung kontrolliert Isolation und IdP,
ohne Kennwortwechsel. `--configure-modules` ergaenzt fehlende Module und
zukuenftige Demotermine, protokolliert aber jeden Aufruf. Kein generischer Seeder.
Bei Teilfehler privates Manifest zuerst abgleichen; keine stillen Wiederholungen.

Beide echte HTTPS-Logins erfolgreich: native Pairing-Beginn, Keycloak-
Passwortformular, Authorization-Code/PKCE-Callback, native Return-Secret-
Einloesung und App-Sitzung. Profil, Bootstrap, My Teams, Teamplanung und
Mitglieder je200; fremder SVS-Mandant4 je403. Beide Testsitzungen danach200
widerrufen. Native IdP-/DB-Isolation zusaetzlich kontrolliert. PHP-Lint und
DE/EN-Katalogcheck3079 Schluessel erfolgreich. Kein echter iPhone-/Androidlauf.

Wiederholbarer HTTPS-Check: `tools/check-dev-horizon-review.py`, benoetigt
requests/beautifulsoup4 und die private lokale Datei. Keine Authdatenausgabe;
assertet erwartete HTTP-Status und alleinigen Kontextmandanten19490.

## Reicht DEV fuer Storepruefungen?

Fuer Core technisch ja: Loginbildschirm > Zahnrad > Dev > Anmelden > FC Horizon.
Core startet standardmaessig auf PROD; deshalb diese englische Anleitung in
beiden privaten Reviewbereichen hinterlegen. Der eingereichte signierte Build
muss denselben erreichbaren Umgebungswaehler enthalten; am Geraet noch pruefen.
Keine Aussage, dass DEV allein eine Storefreigabe garantiert.

DEV muss waehrend der gesamten Pruefung und spaeteren Nachpruefungen stabil,
oeffentlich und ohne VPN, lokale Netze, Einmalcodes oder Betreiberhilfe erreichbar
bleiben. Kein Reset dieser Konten/Demodaten durch normale Entwicklungsläufe.
Ein stabiler Stage-Reviewverein bleibt betrieblich vorzuziehen; dessen zuvor
reservierte, inaktive Konten184 wurden hier nicht aktiviert oder umgehaengt.
Custom Builds sind an ihren eigenen Mandanten gebunden und koennen diesen
FC-Horizon-Core-Zugang nicht verwenden.

Englischer Reviewhinweis (erst nach Geraeteabnahme verwenden):

> On the sign-in screen, tap Settings (gear), select Dev, and tap Sign in.
> Enter the dedicated reviewer username and password provided in the private
> credentials field. The account belongs only to FC Horizon DEMO and has coach
> access to its four synthetic teams. Open Home, Members, My Teams and Team
> Planning. No real member data or payments are involved. Do not use a social
> sign-in provider. The username is a synthetic identifier, not a mailbox.

Offizielle Anforderungen am03.12.2026 geprueft:
[Apple: App Review Guidelines, 2.1](https://developer.apple.com/app-store/review/guidelines/)
und [Google: Sign-in details for review](https://support.google.com/googleplay/android-developer/answer/15748846?hl=en).
Apple verlangt erreichbare Backends und aktiven Demo-Zugang; Google dauerhaft
gueltigen, wiederverwendbaren und ortsunabhaengigen Zugang mit englischer Anleitung.
Kein Storefeld in diesem Auftrag geaendert, keine Einreichung ausgeloest.


## Vereinsverwaltung fuer Review ergaenzt (03.12.2026)

Ausdrueckliche Folgefreigabe: zusaetzliche Verwaltungs-Testkonten, explizit
KEINE Plattformrechte. Apple `horizon.review.admin.apple@example.invalid`,
Google `horizon.review.admin.google@example.invalid`. Je eine einzige
Mandantenmitgliedschaft19490, Rolle admin; keine platform_admins-Zeile und
keine Mitgliedschaften in Kundenvereinen. Trainerkonten unveraendert erhalten.
Je eigenes synthetisches Mitglied/Self-Link/Staffzuordnung, keine echten Daten.
Stage/PROD unveraendert; zwei weitere dedizierte Identitaeten im gemeinsamen
Keycloak-Realm ohne Realm-/Client-Adminrollen.

Regulaere MFA fuer Vereinsadmins bleibt zwingend. CONFIGURE_TOTP ueber den
echten Keycloak-Anmeldeablauf abgeschlossen; sechsstellige TOTP,30 Sekunden,
HmacSHA1. Kein OTP-/Realm-/Client-Flow abgeschaltet, keine Ausnahmeliste.
Private Ablage DEV: `/root/clubunio-review/dev-horizon/credentials-admin.json`
(0600/root); lokale ACL-geschuetzte Betreiberkopie:
`C:\Users\Administrator\Documents\ClubUnio-Private\FC-Horizon-DEV-Store-Admin-Zugang.json`.
Enthaelt Passwoerter und Authenticator-Schluessel (roh/Base32), daher niemals
in Git, Chat, oeffentliche Storetexte oder Screenshots kopieren.

`tools/prepare-dev-horizon-admin-review.php`: feste DEV-/Vereins-/Issuergrenzen,
Namenskollision stoppt; dry-run vor Anlage, `--apply` nur neue Konten. Wiederholung
prueft Vereinsadminrolle, genau einen Verein, Plattformausschluss, Subject,
zwingende MFA und bei hinterlegtem Schluessel tatsaechliches OTP-Credential.
Kontoanlage ueber Keycloak Admin API, Faktoraufnahme ueber normalen Login.

`tools/check-dev-horizon-admin-review.py`: echter HTTPS-Native-Pairingablauf,
Passwort-Reauthentifizierung/Step-up, OTP, Rueckgabe und Token-Einloesung.
Beide Konten erfolgreich: Profil, Vereinsbootstrap, My Teams, Teamplanung,
Mitglieder und Spesen je200; Kontext nur19490, Fremdmandant4 je403.
Falscher Einmalcode vor korrektem Faktor jeweils abgewiesen. Replay-Schutz
beruecksichtigt: neuen30-Sekunden-Schritt abwarten, kein Schutzabbau.
Testsitzungen danach widerrufen. Native read-only Wiederholung/Isolation,
PHP-Lint und3079 DE/EN-Schluessel erfolgreich. Keine physische Geraeteabnahme.

Storepflege bleibt offen, da Apple-Anmeldung noch an den Betreiber uebergeben
ist. Dortige Browserarbeit erst nach Rueckgabe fortsetzen. Google hat bisher
nur den ungespeicherten Trainerdialog; zusaetzlichen Vereinsadmin mit eigenem
privatem Passwort UND Base32-Schluessel samt TOTP-Anleitung ergaenzen.
Nicht behaupten, Vereinsadmin komme ohne MFA hinein. Google-Vollzugriffsangabe
erst nach Abgleich der tatsaechlich aktivierten App-Module bestaetigen;
Plattformverwaltung gehoert nicht zur Consumer-App. Fuer Reviewer muss die
Anleitung ohne Betreiberkontakt funktionieren. Keine Storeeinreichung.

MFA-Anleitung EN (Schluessel nur privat im Store ergaenzen):

> Select Dev in Settings before signing in. Use this club administrator account
> for FC Horizon DEMO only. Sign in with the password above; re-enter it if asked.
> Add the provided private setup key to a TOTP authenticator: SHA1, 6 digits,
> 30 seconds. Enter its current code when prompted. No access to platform
> administration or real clubs is granted. Never use real member data/payments.


## Verbindliche Korrektur: Storekonten ohne MFA

Expliziter Folgeauftrag: keine MFA fuer Storekonten. Trainer unveraendert ohne
Faktor; beide zusaetzlichen Vereinsadmins jetzt durch exakt begrenzte DEV-
Ausnahme befreit. Keine Plattformrechte ergaenzt. Stage/PROD unveraendert.

Drei Dateien gezielt DEV ausgeliefert: StoreReviewMfaException, RoleMfaPolicy,
clubunio-role-mfa.php. Native Quellen zuvor gegen Git/schemaadaptierte Basis
abgeglichen; keine fremden Aenderungen anderer Dateien uebertragen. Private
Sicherung mit ENV unter /root/clubunio-review/dev-horizon/no-mfa-backup-*.
Kein Schema-/Import-/PROD-Release. Configcache abschliessend erfolgreich als
tatsaechlicher FPM-Benutzer www-data gebaut und FPM kontrolliert neu geladen.

Nur DEV-ENV setzt CLUBUNIO_ROLE_MFA_STORE_REVIEW_EXCEPTIONS mit exakter Account-ID,
synthetischem Benutzernamen und Keycloak-Subject; Standard leer. Service verlangt
Origin https://dev.clubunio.ch, DB clubunio_dev, aktives persoenliches Konto,
einzige Vereinsadminmitgliedschaft19490/fc-horizon-demo und exakten Issuer-/
Subject-Link. Weitere Vereins- oder jede Plattformzuordnung sperrt Ausnahme.
Plattform-Login erzwingt unveraendert MFA. Keine Wildcard-/Domainfreigabe.

Werkzeug disable-dev-horizon-review-mfa.php --apply prueft diese Grenzen,
entfernt nur die beiden eigenen OTP-Credentials via Keycloak-API und entfernt
Seeds aus dem aktuellen privaten Manifest. Passwoerter erhalten, keine
Required Actions/Mails, Audit im Demoverein. Private Vorherdatei bleibt als
Beleg; deren frueherer Seed ist nach Credentialentfernung nicht mehr nutzbar.
prepare-dev-horizon-admin-review.php prueft jetzt Passwort-Only-Zustand und
kann keine neuen MFA-Konten mehr anlegen. check-dev-horizon-admin-review.py
akzeptiert ausschliesslich Passwortlogin; OTP-Seiten lassen ihn fehlschlagen.

15 Rollentests/70 Assertions bestanden: exakte Ausnahme funktioniert;
Plattform, weitere Vereine, falscher Username/Subject/Issuer/Slug, andere
Umgebung/DB oder leere Konfiguration bleiben geschuetzt.3079 DE/EN-Schluessel
erfolgreich. Beide echte HTTPS-Native-Pairinglogins ohne Faktor, sechs
App-Lesepfade200, Kontext nur19490, Fremdmandant4 je403; Sitzungen widerrufen.
Keine physische Geraeteabnahme und keine neuen Storefelder/Einreichung.
Apple-Anmeldung bleibt beim Betreiber ausstehend.

Rueckweg: Ausnahmekonfiguration nur DEV entfernen; regulaere Rollen-MFA greift
sofort wieder, Storeadmins muessen dann ihren Faktor regulär neu einrichten.
Kompletter Coderueckweg: nur drei gesicherte Dateien/ENV restaurieren,
www-data-Configcache und FPM erneuern. Globale IdP-Flows/Stage/PROD erhalten.
