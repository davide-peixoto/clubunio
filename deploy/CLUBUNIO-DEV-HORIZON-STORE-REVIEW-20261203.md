# FC Horizon: DEV-Storezugang am 03.12.2026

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
