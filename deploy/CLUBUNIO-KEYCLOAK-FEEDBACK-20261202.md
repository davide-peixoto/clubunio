# Keycloak: Verknuepfungs- und Fehlerseiten (02.12.2026)

Auf DEV geprueft, danach fuer Stage und PROD ausgeliefert. Das zusaetzliche
Stylesheet `clubunio-feedback-v1.css` steht jeweils am Ende der vier
Glass-Theme-Styleslisten. SV Sissach erbt das Blatt vom jeweiligen ClubUnio-
Glass-Parent; Farben kommen weiterhin aus den Vereinsvariablen.

## Aenderungen

- Dunkle Hinweisflaechen mit hellen Texten fuer Fehler, Warnung, Info und Erfolg.
- Lesbare Anleitungstexte mit 16px, Zeilenabstand und umbrechenden Adressen.
- Native Broker-Buttons im Glass-Design, primaere Verknuepfungsaktion in Vereinsfarbe.
- Sichtbarer Tastaturfokus, mobile Umbrueche und Forced-Colors-Unterstuetzung.

Keine FTL-Formulare, Submit-Werte, Provider-, MFA- oder SSO-Einstellungen geaendert.
CSS v10 und JavaScript v8 samt Ecken-/OTP-Animation bleiben erhalten.
Keine neuen Produkttexte; bestehende Keycloak-Uebersetzungen bleiben massgeblich.

## Pruefung und Grenzen

Die Templates wurden gegen das installierte Keycloak 26.8.2 geprueft.
`tools/keycloak-feedback-preview.py` bietet ausschliesslich auf 127.0.0.1:8826
synthetische Verknuepfungs-, Link-E-Mail- und Fehlerseiten mit den oeffentlichen
Originalressourcen an. POST ist gesperrt. Sechs DE/EN-Kombinationen bei 390px
wurden ohne horizontalen Ueberlauf geprueft; Buttons mindestens 49px hoch.
Desktop und Mobilansicht visuell geprueft. Diese Vorschau ist kein echter
Social-Login-/Kontoverknuepfungstest; keine Benutzerkonten wurden veraendert.

Live wurden die Fehlerseiten fuer DEV-, Stage- und PROD-Clients im Browser
geprueft: richtige Marke, 16px Anleitungen, heller Text und neues Stylesheet.
Ein absichtlich ungueltiger Redirect erzeugt dabei erwartungsgemaess HTTP 400.
Alle drei CSS-Assets liefern HTTP 200 und den erwarteten SHA256.
`php tools/check-translations.php`: 3076 Schluessel DE/EN erfolgreich.
Python-Syntaxpruefung erfolgreich. Belege: `evidence/keycloak-feedback-20261202/`.

## Betrieb und Rueckweg

Theme-Verzeichnis: `/opt/keycloak/themes` auf `vps.clubunio.com`.
Installiert in zwei Phasen mit `deploy/install-keycloak-feedback.py`:
DEV zuerst, anschliessend Stable (Stage/PROD). Pro Phase drei Dateien,
SHA-Vorbedingung, Metadaten erhalten, Sicherung und automatischer Rueckweg
bei fehlender Dienstbereitschaft. Je ein Keycloak-Neustart fuer Theme-Caches;
OIDC-Discovery nach beiden Neustarts erfolgreich.

Rootgeschuetzte Payloads, Sicherungen und Installationsbelege liegen unter
`/root/clubunio-releases/keycloak-feedback-20261202/`.
Die genauen Sicherungspfade stehen in den beiden `*-installed.json`-Belegen.
Manueller Rueckweg: die zwei gesicherten theme.properties der betreffenden
Phase wiederherstellen, deren neues Feedback-CSS entfernen, Keycloak neu
starten und Discovery sowie die bisherige Theme-Darstellung pruefen.
Die vorherigen Dateimetadaten stehen in `metadata.json` der Sicherung.
Keine Datenbankmigration oder Aenderung der App-Releases notwendig.
Das Stable-Manifest `keycloak/glass-stable-release.json` wurde nachgefuehrt.
