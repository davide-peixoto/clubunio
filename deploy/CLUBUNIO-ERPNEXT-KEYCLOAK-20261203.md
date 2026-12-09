# ERPNext: Keycloak und persoenlicher Systemadministrator (03.12.2026)

Betreiberauftrag: Keycloak-Anmeldung und `info@clubunio.com` als Superuser
aktivieren. Firmenkonfiguration und Websiteanbindung bleiben offen.

## Umsetzung

- Separater vertraulicher OIDC-Client `clubunio-erp-prod` im Realm `clubunio`.
  Nur Authorization-Code-Flow, keine impliziten Tokens, Passwort-Grants oder
  dauerhaften Service-Accounts. Eine exakte HTTPS-Callbackadresse:
  `https://erp.clubunio.com/api/method/frappe.integrations.oauth2_logins.login_via_keycloak`.
- Nativer Frappe-Keycloak-Provider, Scope `openid email profile` und derselbe
  MFA-ACR `clubunio-mobile-mfa` wie bei der vorhandenen Plattformanmeldung.
  Vorhandene Browserflow-/ACR-Zuordnung des Plattformclients wiederverwendet;
  bestehende Clients und globale Realmregeln nicht umgestellt.
- Bereits bestaetigte, aktive Keycloak-Identitaet aus dem Realm `clubunio`
  verwendet. Keine Passwort-/OTP-Zuruecksetzung, keine neuen menschlichen
  Keycloak-Rollen und keine E-Mail verschickt.
- Persoenlicher ERPNext-Systembenutzer `info@clubunio.com`, System Manager,
  Sales Manager und alle44 anwendbaren aktivierten Desk-Verwaltungsrollen.
  Mitarbeiterrolle `Employee` bleibt an einen echten Mitarbeiterdatensatz
  gebunden; keine kuenstliche Firma oder Personalanlage. Reservierter
  `Administrator` bleibt der separate geschuetzte technische Rueckweg.
- Social-Login-Verknuepfung mit unveraenderlicher Keycloak-Subject-ID `sub`.
  Die native Frappe-Anmeldung ordnet den vertrauenswuerdigen IdP-E-Mail-Claim
  dem Benutzer zu. Oeffentliche Registrierung und Social-Signup bleiben gesperrt.
  Keine automatische Rollenvergabe an andere Keycloak-Benutzer.

## Pruefung und Release

Auf einer aus der verschluesselten Sicherung wiederhergestellten, eigenen
ERPNext-Kopie getestet: Benutzer,44 Rollen, verschluesseltes Clientsecret,
OAuth-URL/Callback/MFA-ACR, Wiederholung ohne doppelte Social-Verknuepfung sowie
Abweisung abweichender E-Mail-/Subject-Konfiguration. Probe-Site und Probe-DB
anschliessend entfernt. Produktive Benutzerrechte wurden dabei nicht veraendert.

Konfigurationsrelease durch das verbindliche ClubUnio-PROD-Gate: frischer,
ausschliesslich lesender Export ueber den bestehenden Snapshot-Exporter,
frische PROD-Kopie, exaktes unveraendertes Schema und versiegelte Artefakte.
Kein Live-Deltaimport, keine ClubUnio-DDL oder ClubUnio-Anwendungsdateiaenderung.

Vor Aenderungen native ERPNext-Sicherung und verschluesselter Keycloak-Dump.
Offiziellen temporaeren Keycloak-Serviceadministrator fuer den Admin-API-Aufruf
verwendet; dazu kurzer Dienstneustart, anschliessend temporaeren Client entfernt.
Keine menschlichen Zugangsdaten ausgelesen. Clientsecret nur root-privat und
im verschluesselten Frappe-Passwordfeld, niemals in Git oder Chat.

Private Plaene/Belege: `/root/clubunio-releases/erpnext-sso-20261203/`.
Einrichtung ist wiederholbar auf der ERP-Kopie; Live-Clientanlage ist bewusst
einmalig und bricht bei einer vorhandenen Client-ID ab, statt sie zu ueberschreiben.

## Grenzen und Rueckweg

Der Firmenassistent wird nicht abgeschlossen. SMTP bleibt stumm, Site-Scheduler
pausiert. Das ist eine Login-Anbindung; native ERP-Sitzungen werden durch einen
spaeteren Keycloak-Logout nicht automatisch per Backchannel beendet.

Rueckweg: mit technischem Administrator den eigenen Social-Login-Key deaktivieren
und bei Bedarf den neu angelegten persoenlichen ERP-Benutzer sperren. Nur den
dedizierten Keycloak-Client deaktivieren; bestehende ClubUnio-Clients und
menschliche Realmrechte erhalten. Keine globale Datenbankwiederherstellung.
Quellen: [native Frappe-Social-Login-Konfiguration](https://docs.frappe.io/framework/user/en/guides/integration/social_login_key).

## Abnahme

PROD-Gate aktiviert:257 Erhaltungspruefungen, Wiederholung0Writes, unveraendertes
ClubUnio-Schema und Runtime. Native ERP-Kopie und HTTPS-Pruefung erfolgreich:
44 Rollen, benannter System-/Vertriebsadministrator, Subject-Verknuepfung,
exakter Callback und MFA-ACR. Technischer Wiederherstellungslogin weiterhin
funktionsfaehig; kein temporaerer Keycloak-Serviceadministrator mehr vorhanden.
Nach Einrichtung neue ERP-/Keycloak-Sicherungen. ERP-Sicherung mit797 Tabellen
wiederhergestellt, Probe-DB entfernt. Verschluesselte externe Einmalkopien im
geschuetzten Arbeitsplatzordner aktualisiert; automatisches Offsiteziel bleibt offen.
DE/EN-Pruefung und Python-Kompilierung pruefen; echte persoenliche
Browseranmeldung ist im maschinenlesbaren Beleg separat ausgewiesen.

[Releasebeleg](evidence/erpnext-sso-20261203/release.json).

## Anzeigename ClubUnio (03.12.2026)

Produktiv aktiviert:257 Gate-Erhaltungspruefungen, Wiederholung0Writes,
DE/EN-Texte auf der echten HTTPS-Loginseite erfolgreich geprueft.

Anmeldebutton DE: **Anmelden mit ClubUnio**, EN: **Login with ClubUnio**.
Nur `Social Login Key/keycloak.provider_name` auf `ClubUnio` gesetzt, ohne
die technischen IDs umzubenennen. Providertyp, Callback, Client-ID, MFA-ACR,
Signup-Sperre und verschluesselte Zugangsdaten bleiben identisch. Alle anderen
Providerfelder und dessen Auth-Datensaetze vor/nach dem Update exakt verglichen.
Bestehende Frappe-Uebersetzung `Login with {0}` verwendet; keine neuen UI-Literale.

`brand-login.py --check` prueft nativ beide Sprachvarianten ohne Schreibzugriff.
Der Livebefehl verlangt ein versiegeltes Gate-Ticket, aktualisiert nur den
Anzeigenamen und leert Dokument-/Website-Caches. HTTPS prueft beide Sprachseiten,
alle sichtbaren Providerlinks sowie Client, Callback und MFA-ACR. Kein Neustart.
Die initiale SSO-Einrichtung setzt den Anzeigenamen erst nach dem technischen
Autoname `keycloak`, damit auch neue Installationen denselben Callback behalten.

Release-ID `23873875e8a34b6cbefe5c40d907c706`, Quellstand
`e079e1ed6cb38b36785243240038ef247a84152a`. Frische ClubUnio-PROD-Kopie:
184 Migrationen, Schemahash `a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`,
keine Runtime-Abweichung. Rueckweg ausschliesslich den Anzeigenamen im
erneut geprueften Release auf `Keycloak` setzen; keine Benutzer-/IdP-Aenderung.
[Sanitisierter Nachweis](evidence/erpnext-login-label-20261203.json).
