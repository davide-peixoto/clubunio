# Kontoerstellung und Passkeys im gemeinsamen Keycloak-Realm

Historischer Zwischenstand, durch die Betreiberpraezisierung desselben Tages
ersetzt: direkte Keycloak-Selbstregistrierung wieder aus, Kontoerstellung ueber
die App und Rechtefreigabe im Backend. Passkeys, E-Mail-Bestaetigung und Reset
bleiben aktiv. [Aktueller Release und Abnahme](CLUBUNIO-APP-REGISTRATION-CORRECTION-20261205.md).

Betreiberauftrag05.12.2026: Benutzerkontoerstellung auf Stage und PROD,
Passkeys und native App-Biometrie fuer PROD. Aufklaerung und gesonderte
Aktionsfreigabe fuer genau drei Schalter im gemeinsamen Realm clubunio
einschliesslich seiner DEV-Clients erhalten. Kein eigenstaendiger lokaler
Passwort-/Registrierungsweg wird wieder geoeffnet.

## Freigegebener Umfang

- User registration=true: neue Identitaeten im bestehenden Keycloak-Realm.
- Verify email=true: E-Mail-Bestaetigung vor Nutzung der Identitaet.
- Enable Passkeys=true: integrierte WebAuthn-Passkey-Anmeldung im vorhandenen
  Benutzername-/Passwortformular, ohne Aenderung der bestehenden Client-Flows.

Passwortloser WebAuthn-Schluessel bleibt auffindbar und verlangt zwingend
User Verification. Browser/Geraet entscheiden ueber Biometrie bzw. ihre
Passkey-Freigabe. Vorhandene Passwoerter, OTP-/Passkey-Credentials und
MFA-Pflichten bleiben erhalten, kein Bestandsreset. Einrichtung eines
persoenlichen Passkeys erfolgt durch den Kontoinhaber in Keycloak.

Kontoerstellung ist keine Vereinsfreigabe: keine automatische Uebernahme
bestehender lokaler Konten anhand einer E-Mail-Adresse, keine automatische
Dossier-/Elternverknuepfung und keine Vereins-/Plattformrolle. Unverknuepfte
Identitaeten erhalten weiterhin keinen ClubUnio-Fachzugriff; die bestehende
administrative Konto-/Vereinszuordnung bleibt erforderlich. Der alte native
App-Registrierungsbutton und lokale Passwortanmeldung werden nicht aktiviert.

Die zentrale ClubUnio-Mail-/Push-/Einladungssperre bleibt bestehen. Von
Benutzern neu angeforderte Keycloak-Bestaetigungen gehoeren zur ausdruecklich
freigegebenen Kontoerstellung; keine Testmails, keine alten Outboxen versenden,
keine allgemeinen Worker-/Providerjobs einschalten.

## Native App-Biometrie

In der vorhandenen App bereits implementiert: SecurePersonalSessionStore,
PersonalBiometricGate und je HTTPS-Origin gespeicherte Praeferenz. Kein
zentraler Server-Freigabeschalter. Auf dem jeweiligen iOS-/Android-Geraet nach
normaler Anmeldung im Profil die biometrische Anmeldung einschalten und
den nativen Prompt bestaetigen. Die Einstellung wird nicht fernaktiviert und
gilt getrennt je Umgebung. App-Prompt prueft Biometrie ohne PIN-Fallback,
liest danach erst die gespeicherte Sitzung und prueft den frischen Kontext.
Ein Passkey im Browser und dieses lokale App-Zugangstor sind getrennte Wege.
Kein neuer App-Build, kein Store-Upload und keine physische Geraeteabnahme.

## Abnahme und Releaseverfahren

Installierte Version Keycloak26.8.2: Das passwortlose Policy-Attribut heisst
webAuthnPolicyPasskeysEnabledPasswordless. Benutzerverifikation und auffindbare Credentials
sind bereits required. WebAuthn-Registrierungsaktionen sind bereits enabled;
sie werden nicht nachtraeglich als Pflicht fuer bestehende Konten gesetzt.

17 native Erhaltungspruefungen auf frischer isolierter Keycloak-DB-Kopie:
genau zwei Realm-Felder und das Passkey-Attribut geaendert, Wiederholung
ohne Zustandsaenderung. Alle geprueften Konten, Credentials, Rollen, Clients,
Flowbindungen/-ausfuehrungen und Required Actions unveraendert. Kopie-Server
nicht gestartet, keine Token-/Mailausstellung; Kopie wieder entfernt.
Root-private Sicherung samt SHA256, keine Secrets in Git.

Vier Offline-Schutztests pruefen nur die exakten Schalter, unveraenderte
Faktoren/Rechte, vollstaendige E-Mail-Freigabe und unveraenderte required-
Richtlinien. Fuenf vorhandene Flutter-Biometrietests erfolgreich. Die volle
Backend-Regression und Sprachpruefung erfolgen vor dem abschliessenden Push.

Zusaetzlicher verbindlicher PROD-Gate f19966de48e44af3a23ffea02a86b992:
frische PROD-Kopie, Schema192 unveraendert, inspect-Hash
2c27ea69429a43833bbc55b8cbdf1f4f7aa6a91d3efdc58630016c7c183865f1.
Gepruefter Quellsnapshot96e0b3e299a14205b9b7d5d14728fdb3, nur lesend.
Keine ClubUnio-DB-/Code-/Konfigurationspromotion und kein Live-Delta.

Die genau freigegebenen Schalter wurden durch die authentifizierte Admin-UI
gespeichert. Kein zusaetzlicher Admin-Serviceclient, keine Browser-Credentials
oder Sitzungstokens extrahiert, kein Live-Identitaets-SQL geschrieben.

Der erste Wrapperlauf f19966de48e44af3a23ffea02a86b992/
apply-d09b9197b67d42599f0987bf59971699 wurde bewusst abgebrochen, weil der
neue Pruefhelfer irrtuemlich das unsuffigierte statt des passwortlosen
Passkey-Attributs pruefte. Die drei gewuenschten Werte waren bereits live;
das Gate bestaetigte den Release nicht und sperrte seine Importfreigabe.
Keine Pruefung abgeschwaecht und keine alten Artefakte nachtraeglich geaendert.
Ein zusaetzlicher Einstiegscheck erwartete zunaechst ein Passwortfeld bereits
im ersten Registrierungsformular. Der vorhandene passkeyfaehige Ablauf ist
mehrstufig; korrekt geprueft werden erreichbare E-Mail-Erfassung und die
Passkey-Einstiege, ohne einen echten Registrierungsantrag abzusenden.

Korrektur in eigener Akte .../stage-registration-prod-biometric-20261205-v2:
frischen aktuellen Keycloak-Dump gesichert, die urspruengliche SHA-gepruefte
Vorhersicherung erneut auf neuer isolierter DB restauriert und die exakten
drei richtigen Werte getestet.17 geschuetzte Konfigurationsanteile, Konten,
Credentials, Rollen und Flows wieder erhalten; Wiederholung unveraendert.
Der tatsaechliche UI-Zustand muss exakt diesem korrigierten Kandidaten
entsprechen, sonst bricht die neue Abnahme ab.

Owner-Rueckweg recover-identity-import-permit.py stellte ausschliesslich die
unveraenderte alte Importfreigabedatei wieder her: gemeinsamer cycle.lock,
exakte Frozen-Dateihashes, alle freigegebenen Runtimehashes, volles PROD-Schema
und Zielvertrag sowie der separat getestete Identitaetszustand geprueft.
Keine neuen Hashes aus Live adoptiert, keine Feldbaseline oder Fachdaten
geschrieben. Diese eng gebundene Wiederherstellung ist kein allgemeiner
Umgehungspfad und akzeptiert nur die konkrete gesicherte Fehlerakte.

Korrigierter Wrapperplan644b305e3ca140da9c8adac35194915d wurde neu inspiziert,
Schema192 exakt unveraendert. Ownerkommando apply-reviewed-ui verlangt das
normale kurzlebige Release-Ticket und prueft den bereits gespeicherten
UI-Zustand nochmals gegen den kopiegeprueften Kandidaten. Erst danach darf
der Wrapper den Abschluss und die unveraenderte Importfreigabe bestaetigen.

Abschluss erfolgreich: Gate644b305e3ca140da9c8adac35194915d/
apply-b959828b822a45b68c4078b0f443aeff aktiviert.273 PROD-Erhaltungschecks,
Kopiedelta0 Inserts/94 Updates/0 Konflikte, Wiederholung0Writes. Keine
Live-Deltas, Schema/Runtime unveraendert, Importfreigabe aktiv. Alle eigenen
temporaeren Kopien entfernt, Sicherungen und Belege privat behalten.

Keycloak-Livevergleich17 Checks: exakt die drei freigegebenen Werte,
keine Konto-/Rollen-/Credential-/Flowaenderung. Stage und PROD jeweils DE/EN:
Anmeldeseite200, Registrierungslink sichtbar, Registrierungsformular mit
E-Mail-Erfassung200, Passkey-Autofill vorhanden und Health200. Die Probe setzt
sowohl ui_locales als auch kc_locale, da der vorhandene Anmeldeeinstieg seinen
UI-Sprachwunsch ausdruecklich mitgibt. Kein Konto abgesendet, keine Mailprobe.
Die Keycloak-Selbstregistrierung und der App-Registrierungsflag sind getrennt;
der bestehende lokale App-Kontoablauf bleibt unveraendert geschlossen.
Zentrale Versandsperre auf Stage/PROD abschliessend weiterhin false/gesperrt.

Private Akten: /root/clubunio-releases/stage-registration-prod-biometric-20261205
und dessen -v2-Nachtrag. [Sanitisierter Nachweis](evidence/identity-registration-passkeys-20261205.json).

Rueckweg: ausschliesslich diese drei Realmwerte ueber authentifizierte
Verwaltung und erneuten PROD-Gate auf die gesicherten Vorherwerte stellen.
Neu registrierte Konten/Passkeys nicht loeschen, keine Datenbank rueckspielen,
keine ClubUnio-Feldbaselines aendern. Unerwartete Teilabweichungen separat
pruefen; keine erneute UI-Aktivierung mit alten Bereitmarkern.

Herstelleranleitung fuer die vorhandenen integrierten Passkey-Formulare:
[Keycloak26.8 Server Administration Guide](https://www.keycloak.org/docs/26.8.0/server_admin/#passkeys).
