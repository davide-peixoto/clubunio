# Mitgliederanmeldung und App-Zugang

Stand:04.12.2026. DEV/Stage/PROD installiert und native Bestandsmigration
abgeschlossen; **Einladungs- und Anmeldungs-Mailversand bleiben gesperrt**.
Keine realen Einladungen oder Provider-Konten angelegt.
[Liveabnahme und Migrationsbeleg](CLUBUNIO-REGISTRATION-PROCESS-PROMOTION-20261204.md).

## Befund und Ablauf

Der Web-Antrag speicherte Anmeldung und Anhaenge, aber keine Zugangseinladung.
Der mobile Passwortpfad konnte bereits einen eingeschraenkten Status liefern;
er ist kein Ersatz fuer das zentrale OIDC-Login. `registration.received` waehlt
den Rechnungsempfaenger und nutzt die Test-Outbox: kein Zugangsnachweis und kein
produktiver Einladungsversand. Dieser Transport wurde nicht freigegeben.

1. Web-Anmeldung, geschuetzte Anhaenge und Einladungsabsicht werden gemeinsam
   transaktional gespeichert. Mobile Antraege ohne bisherigen Passwort-Kontoauftrag
   erfassen dieselbe Absicht, ohne doppelte Einladung fuer den alten Passwortpfad.
2. Volljaehrige verwenden ihre persoenliche E-Mail. Minderjaehrige verwenden nur
   gueltige kanonische gesetzliche Vertreter mit aktivierter persoenlicher
   Login-Adresse. Organisationen/Rechnungsadressen/alte Eltern-Mailfelder sind
   keine Ersatzquelle. Vertreterzugaenge brauchen zuerst eine Office-Freigabe.
3. Scheduler verarbeitet freigegebene Absichten ausserhalb des Formularrequests.
   Neue zentrale Identitaeten erhalten einen sieben Tage gueltigen Keycloak-Link
   fuer E-Mail-Bestaetigung, Passwort und Authenticator gemaess Sicherheitsvorgabe.
   Keine Passwoerter per Mail. HTML/Text DE/EN erklaeren die zentrale Anmeldung
   und App-Nutzung; Einrichtung bestaetigt weder Aufnahme noch Mitgliederrechte.
4. Erst verifiziertes OIDC bindet den exakt vorher gespeicherten Issuer/Subject
   an ein neues lokales Konto. Erstverknuepfung erzwingt eine erneute frische
   Anmeldung, auch bei mobiler Kopplung und Web-SSO.
5. Status-only App und `/application-status` zeigen Verein, Antragsteller,
   Status und Eingangsdatum. Keine AHV, Dokumente, internen Notizen oder Aktionen.
   Bereits berechtigte Mitglieder behalten ihren normalen Vereinszugang.

Es werden keine Mitglieder, Elternrechte, Rollen oder `tenant_accounts`
automatisch angelegt. Aufnahme und Mitglied-/Vertreterfreigabe bleiben eigene
Fachentscheidungen. Dieser Ablauf erteilt insbesondere keine Push-Freigabe.
Der Status-only Ursprung bleibt nach Widerruf, Empfaengeraenderung oder Abschalten
des Features erkennbar: ein spaeterer Login darf dann nicht ersatzweise die
automatische Elternverknuepfung einschalten. Erst eine separat autorisierte
Vereinszuordnung fuehrt zur normalen Mitglieder-/Elternpruefung.

## Geschaeftsstelle und Fehlerfaelle

Unter **Anmeldungen**: **App-Zugang zur Anmeldung** zeigt Empfaenger und Zustand;
**Statuszugang freigeben** bestaetigt eine Vertretung nur fuer diesen Antrag;
**Bestehenden Statuszugang zuordnen** verbindet explizit ein aktives Konto
desselben Vereins mit passender persoenlicher Adresse und bestehendem OIDC-Link;
**Statuszugang widerrufen** entfernt nur diese Zuordnung.

Frische aktive Konten, `registrations.accept` und Sichtbarkeit des konkreten
Antrags bleiben notwendig. Impersonation und technische Konten ausgeschlossen;
Entscheidungen auditiert. Gesperrte/mehrdeutige lokale oder zentrale Identitaeten
werden nie per E-Mail adoptiert, umbenannt oder reaktiviert.

Ein vorhandener Status-only Zugang desselben Vereins darf nach expliziter
Office-Pruefung weitere Anmeldungen erhalten (mehrere Kinder), ohne Vereinsrolle.
Office-Entscheidungen sperren zuerst Verein und Akteur, dann die Einladung;
Berechtigungsentzug kann nicht waehrend des Wartens auf eine Zeilensperre ueberholt
werden. Versanduebergaenge sind an einen eindeutigen Worker-Claim gebunden.
Widerruf loescht diesen Claim und kann durch spaete Providerantworten nicht
ueberschrieben werden. Bereits an SMTP uebergebene Mails sind nicht rueckrufbar,
gewaehren nach Widerruf aber keinen Statuszugang. Identitaetsreste bleiben zur
kontrollierten Bereinigung nachvollziehbar.

Zustaende: review, ready, provisioning, provisioned, sending, sent, claimed,
attention, revoked. Adressen verschluesselt, nur HMAC indexiert. Aenderungen von
Empfaenger/Name/Geburtsdatum/Vertretung invalidieren den Statuszugang. Inaktive
Antraege/Konten und entfernte OIDC-Links geben keinen Status aus. Hostbindung bleibt.

Timeouts nach Kontoanlage/Mailannahme sind mehrdeutig: attention und unterbrochene
provisioning/sending nicht blind wiederholen. Providerzustand zuerst privat
pruefen. Abgelaufene Links brauchen derzeit einen kontrollierten Supportschritt;
kein automatischer Passwortreset existierender Konten. Keine Tokens, Adressen
oder Providerfehlermeldungen in Log-/Kommandoausgaben.

## Migration und Aktivierung

1. Release/DB sichern. Additive Migration
   `database/clubunio/2026_12_04_000600_registration_applicant_invitations.php`
   zuerst auf isolierter PostgreSQL-Kopie mit geprueftem Schema-Mapping testen.
   Originale Anmeldungen/Konten werden nicht ueberschrieben; kein Altantrags-Einladungsmassenlauf.
2. App-Code und Keycloak-E-Mail-Kataloge ausliefern. Das gemeinsame Auth-Theme
   nicht ungeprueft fuer alle Umgebungen aendern. Generische Aktionstexte bleiben
   fuer andere Aktionsmails korrekt; Reset-Mails/Admin-Theme unveraendert.
3. Private Konfiguration: `CLUBUNIO_REGISTRATION_ONBOARDING_ENABLED`,
   `CLUBUNIO_REGISTRATION_ONBOARDING_TENANT_IDS` (numerische Allowlist),
   `CLUBUNIO_REGISTRATION_ONBOARDING_ORIGIN`,
   `CLUBUNIO_REGISTRATION_ONBOARDING_CLIENT`. Origin/Client sind der freigegebene
   OIDC-Client mit erlaubter Rueckkehradresse
   `https://<instanz>/vereinslogin/oidc/start`. Vorhandene Servicecredentials und
   Keycloak-SMTP privat pruefen; keine Passwort-API oder allgemeinen Einladungen einschalten.
   Versand separat ueber `CLUBUNIO_REGISTRATION_ONBOARDING_SEND_ENABLED` sperren;
   `CLUBUNIO_REGISTRATION_MESSAGES_ENABLED=false` haelt bestehende Anmeldungs-
   Outboxen an. `CLUBUNIO_REGISTRATION_ONBOARDING_TEST_ONLY=true` verlangt auch
   auf PROD eine explizite Testmailbox. Alle drei Werte sind aktuell so gesetzt.
4. Ausserhalb production ist `CLUBUNIO_REGISTRATION_ONBOARDING_TEST_RECIPIENTS`
   zwingend: ohne explizite Testmailbox weder Versand noch externe Kontoanlage.
   Ausschliesslich neue isolierte Testidentitaeten; danach deaktivieren.
5. `clubunio:registration-invitations --limit=20` ist minutenweise ohne
   Scheduler-Ueberlappung registriert, maximal 50 je manuellem Lauf. Ohne Flag
   keine Wirkung. Scheduler und echten Testlink, Web/App-Anmeldung, Fremdmandant
   und gesperrte Module pruefen. Storelinks werden nicht erfunden.
6. Erst nach Abnahme produktiv aktivieren. Jeder PROD-Release einschliesslich
   Konfigurationspromotion verlangt das verbindliche Importvertrags-Gate.

Rueckweg: Flag aus, Scheduler wirkungslos und neue Statuszuordnungen gesperrt.
Evidenz behalten; keine Konten/Tabellen blind loeschen. Gemeinsames Keycloak-Theme
separat aus gesichertem Stand restaurieren.

## Abnahme

Gezielter Abschlusslauf:120 Tests,529 Assertions,9 opt-in PostgreSQL-Alttests
uebersprungen (111 bestanden).18 Diensttests einschliesslich deterministisch
verschachtelter Widerrufe waehrend Kontoanlage/Mailannahme. Keine echten
Provideraufrufe. Native parallele PostgreSQL-Sperren sind separat abzunehmen.

Isolierte PHP-Tests fuer Dienst, Gateway, OIDC, echte mobile Kopplung/Einloesung,
Modulsperren und DE/EN Java-Properties/MessageFormat; keine externen IO.
Neue PHP-Kataloge separat auf Schluessel/Platzhalter geprueft, Hauptkataloge mit
`php tools/check-translations.php`. App-Statusoberflaeche mit neun Flutter-Tests
und gezielter Dart-Analyse geprueft. PostgreSQL-abhaengige Alttests ohne Opt-in uebersprungen.

**Offen vor Versandfreigabe:** echte kontrollierte Testmail und
Aktionslink inklusive wirksamem Theme-Cache; Desktop-/Mobile-Sichtpruefung; physische iOS-/Android-
Abnahme durch Benutzer. Bestehende zentrale, lokal unverknuepfte Identitaeten
bleiben ein manueller Sicherheitsprozess. Automatischer Neuversand abgelaufener
oder unklar zugestellter Links ist bewusst nicht freigegeben.

English summary: application-specific onboarding and verified new Keycloak
binding provide status-only web/app access. Representatives require office
review; existing identities need explicit linking. Runtime/schema deployed to
DEV/Stage/PROD and historical applications migrated; delivery remains disabled.
No member roles, real mail or new accounts. Real invitation/device acceptance
remains required before enabling delivery.
