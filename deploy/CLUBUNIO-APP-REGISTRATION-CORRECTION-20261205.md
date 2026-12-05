# App-Registrierung, Biometrie und Keycloak-Passwortreset

Status: Umsetzung vorbereitet, noch kein Stage-/PROD-Release und keine Live-
Keycloak-Korrektur. Die Master-Admin-Sitzung ist abgelaufen; vor dem Abschluss
ist die erneute Anmeldung des Betreibers erforderlich. Der vorherige Bericht
zur direkten Keycloak-Registrierung ist damit fachlich ueberholt.

## Verbindlicher Betreiberprozess

Kontoerstellung beginnt mit **Registrieren in der App**. Das Backend nimmt den
Antrag entgegen und legt ausschliesslich eine neue Keycloak-Identitaet an.
Die direkte Selbstregistrierung im gemeinsamen Realm wird wieder ausgeschaltet;
Passkeys, verpflichtende E-Mail-Bestaetigung und Passwort-Reset bleiben an.
Der Reset-Schalter war bereits eingeschaltet; keine Bestandscredentials resetten.
Der Realm ist weiterhin gemeinsam fuer DEV, Stage und PROD; der App-Nachzug
betrifft nur Stage und PROD, keine DEV-App-Konfiguration aendern.

## Technischer Umfang

Der vorhandene App-Registrierungsbutton, die Vereinsauswahl und das bestehende
Formular bleiben erhalten. Serverseitig gibt es im OIDC-only-Modus einen eigenen
Adapter statt des aelteren lokalen Passwort-/Aktivierungswegs. Der alte lokale
Reset, E-Mail-Enrollment und Passwortkontoerstellung aus der Mitgliederaufnahme
bleiben in diesem Modus geschlossen. Kein Passwortformular fuer den App-Login.

Das Formularpasswort wird nur einmal im Arbeitsspeicher an Keycloak uebergeben.
Weder Klartext noch der vom Benutzer nutzbare Passwort-Hash werden lokal
gespeichert. Das lokale Backendkonto bekommt einen zufaelligen, unbekannten
Sperrwert, ist inaktiv und hat keinen Portalzugang. Seine neutrale member-
Zuordnungszeile macht den Antrag unter Benutzer und Rollen administrierbar;
sie verleiht keinen Fachzugriff. Keine Mitglieds-, Vertreter-, Team-, Admin-
oder Keycloak-Rollenzuordnung durch die Registrierung. Nach E-Mail-Bestaetigung
muessen Kontofreigabe, Portal-/Rollen- und Dossierzuordnung im Backend erfolgen.

Ein vorhandenes lokales oder zentrales Konto wird niemals anhand derselben
E-Mail-Adresse uebernommen, reaktiviert, neu verknuepft oder zurueckgesetzt.
Bestehende Benutzer verwenden Anmelden beziehungsweise Keycloak Passwort
vergessen. Antworten auf Registrierungsanfragen verraten keinen Kontobestand.

Die bestehende mobile_identity_challenges-Tabelle dient als idempotenter Claim:
Request-Key und HMAC binden die Eingaben, ein zufaelliger unbekannter Proofwert
hat keinen nach aussen ausgegebenen Aktivierungslink. Der verschluesselte Claim
enthaelt nur Namen, Adresse, Origin, Sprache und nach Providererfolg den exakten
Subject. Kein neues Schema und keine Bestandsmigration. Wiederholungen fuehren
keinen Provider-POST erneut aus. Bei unklarem Create-/Mail-Ausgang bleibt
attention zur kontrollierten Supportpruefung; kein automatischer Retry/Job.
Die bestehende dauerhafte OIDC-Verknuepfung bindet exakt den neu erzeugten Subject.

Die allgemeine Nachrichtensperre und alle bisherigen Outboxen bleiben erhalten.
Nur fuer einen neuen, explizit vom App-Benutzer angeforderten Claim darf der
Adapter eine Keycloak-E-Mail-Bestaetigung anfordern. Der Gateway prueft dazu
Claimzustand, Ablauf, Tenantfreigabe, Email-HMAC und exakte persistierte Bindung;
keine allgemeine Ausnahme fuer vorhandene Einladungen oder den Anmeldungsjob.
Ein Tag Linklaufzeit, eigener bestehender Stage-/PROD-Client, kein erfundener
Callback und keine Ruecksprung-URL ausserhalb des konfigurierten Clients.
[Herstellervertrag send-verify-email](https://www.keycloak.org/docs-api/26.8.0/javadocs/org/keycloak/admin/client/resource/UserResource.html).

Native Varianten besitzen zusaetzliche historische StageMobilePilot-Filter.
Diese bleiben fuer den alten Ablauf erhalten. Nur bei explizit konfiguriertem
OIDC-App-Adapter darf die gepruefte Origin-/Tenant-Allowlist den SV Sissach
hinzunehmen. Unbekannte Filtervarianten stoppen die Paketvorbereitung. Keine
anderen nativen Codevarianten pauschal durch den lokalen Stand ersetzen.

## Biometrie in der App

Face ID/Fingerabdruck ist der bestehende native Zugang zu einer verschluesselt
gespeicherten persoenlichen Sitzung. Der Benutzer muss ihn nach normaler
Keycloak-Anmeldung im Profil pro Geraet/Umgebung aktivieren. Erst nach dieser
Einrichtung erscheint der biometrische Anmeldebutton; ohne gueltige gespeicherte
Sitzung oder Vereinsrechte gibt es keinen Zugang. Keine remote Aktivierung und
keine biometrischen Daten im Backend. Passkeys im Keycloak-Dialog bleiben davon
unabhaengig erhalten. Der vorbereitete App-Nachzug zeigt den bereits uebersetzten
Profil-Einrichtungshinweis auch im OIDC-Login; kein neuer Textschluessel.
Dieser Hinweis erfordert den naechsten nativen Build. Kein Store-Upload,
kein Updatekatalog und kein neuer nativer Build in diesem Auftrag.

## Vorbereitung, Tests und Abschlussbedingungen

91 gezielte Backendtests/371 Assertions bestanden; darin neue SQLite-Offline-
Faelle fuer Rechte, Secrets, vorhandene Identitaeten, Idempotenz, unbekannte
Providerantworten, ausgeschaltete Features, Scope und DE/EN-Antworten.
DE/EN-Kataloge geprueft. Vier Offline-Tests fuer Realmkorrektur und Pilotgrenzen.
Native Keycloak-DB-Kopie:17 geschuetzte Konfigurations-/Kontenanteile erhalten,
Wiederholung ohne Aenderung, Kopie-Server nicht gestartet, keine Mail/Tokenprobe.
Flutter:1379 bestanden, ein vorhandener Skip, komplette Analyse ohne Befund,
Sprachpruefung2575 Nachrichten in fuenf lokalen Katalogen bestanden.

Separate frische ClubUnio-Kopien muessen das native Paket und die relationellen
Constraints mit Fake-HTTP und vollstaendigem Fixture-Rollback abnehmen. Dabei
werden alle Tabellen vor/nach den Fixtures verglichen und eigene Kopie-DBs,
begrenzte Testrollen und Laborverzeichnisse anschliessend entfernt. Kein
Testzugriff mit einer Live-App-Rolle und keine echten Providerkonten/Mails.
Die root-private Sicherung ist verschluesselt und ihre Wiederherstellung
geprueft. Fehlgeschlagene Pruefvorbereitungen werden nicht als Abnahme gezaehlt.

Abgeschlossen: Stage und PROD je32 native Checks mit echten PostgreSQL-
Constraints.352 beziehungsweise353 Tabellen nach allen Testfaellen unveraendert;
eigene Kopie-DBs, Rollen und Laborverzeichnisse entfernt. Kein Provideraufruf
oder Versand. Der zusaetzliche registration_only_tenant_slugs-Filter haelt
andere oeffentliche Ablaeufe fuer den neu freigegebenen SVS-Scope geschlossen;
der bisherige Stage-Pilotumfang wird nicht pauschal auf SVS erweitert.

Noch vor Liveabschluss: versiegelter PROD-Importvertrags-
Gate mit frischem freigegebenem Export, gepruefte Runtime-/Schema-Pins,
authentifizierte UI-Korrektur, Stage-/PROD-Nachzug ueber die Ownerhelfer und
DE/EN-Einstiegsprobe (App-Registrierung=true, keine Keycloak-Registrierung,
Passwort-Resetformular und Passkey-Einstieg erreichbar). Keine Live-Deltas.
Vor jedem Push volle Offline-Regression auf dem exakten Commit und danach
GitHub kontrollieren; Flutter-Gesamtpruefung fuer den gepushten App-Stand.

Privater Vorbereitungsordner lokal storage/app/private/app-registration-correction-20261205,
VPS /root/clubunio-releases/app-registration-correction-20261205.
Rueckweg: nur die eigenen exakten Quell-/Konfigurationsvorherbilder nach
Abgleich wiederherstellen, PROD erneut durch den Release-Gate pruefen; neue
Konten/Subjects/Antraege erhalten. Keine Datenbank oder Importbaseline zuruecksetzen.
