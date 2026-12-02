# Einmalige Schnittstellen-Zugangsdaten auf PROD

Betreiberauftrag02.12.2026: PHPMaker-PROD-Zugangsdaten fuer Bexio, SFV,
Igloohome, Instagram/Meta sowie ausdruecklich OpenAI und Azure Blob uebernehmen.
Dies ersetzt die bisherige Sperre nur fuer diesen einmaligen Transfer.
Der12-Stunden-Delta-Importer bleibt dauerhaft ohne Secret-/Schluesselimport.

## Umfang und sichere Zuordnung

Frischer lesender SQL-Server-SNAPSHOT von iniApp/iniBexio/iniWhatsApp,
Azure-Account/-Key aus .env.prod.local. Igloohome-Client-ID belegbar aus dem
bestehenden Bus-Controller gelesen; igCode ist dessen Client-Secret.
Kein PHPMaker-Bootstrap, Quellschreibzugriff oder Aufruf externer Provider.

Transport ausschliesslich Sodium-Sealed-Box vor der Uebertragung, oeffentlicher
Schluessel lokal, privater Schluessel ausschliesslich root-privat auf dem VPS.
Keine Secretwerte in argv, Konsolenausgabe, Dokumentation, SQL-Klartext oder Git.
SQL enthaelt nur mit dem PROD-APP_KEY verschluesselte Secretwerte. Vorherbilder
und Verifikationsdaten ebenfalls verschluesselt und zurueckgelesen geprueft.

41 Einstellungswerte vorbereitet, sieben SFV-Werte bereits identisch vorhanden.
Vorhandenes neues OpenAI-Trainingsmodell erhalten, alten Quellwert separat
verschluesselt archiviert. Zugehoerige IDs/Verbindungsparameter werden mit den
Keys abgelegt; Aktivierungs-, Scheduler- und Cron-Konfiguration bleibt erhalten.
Interne PHPMaker-Cron-Tokens und abgelaufene SFV-Sitzungen werden nicht als neue
ClubUnio-Zugangskontrolle eingerichtet.

| Ziel | Behandlung |
| --- | --- |
| Bexio | Client-ID/-Secret/Scopes und Verbindungsparameter verschluesselt; alte Token/Refresh-Token nur als deaktivierte LEGACY-Werte, kein aktiver OIDC-Grant |
| SFV | Bereits gesondert autorisierte sieben Einstellungen erhalten; keine neue Providerpruefung in diesem Transfer |
| Igloohome | Native CLIENT_ID/CLIENT_SECRET plus verschluesselte bisherige Box-/Notfallkonfiguration; keine PIN-Erzeugung oder Boxaktivierung |
| Instagram / Meta | Vorhandene Token, Secrets und IDs verschluesselt gespeichert; keine Social-Verbindung oder Publikation automatisch aktiviert |
| OpenAI | API-Key auch in der nativen tenant_ai_connections-Konfiguration; disabled/unverifiziert, Projekt-ID weiterhin erforderlich |
| Azure Blob | Verschluesselte Settings und natives inaktives Storage-Profil fuer svs-prod-private; keine Umschaltung des Dokumentenroutings oder Blob-Operation |
| Firebase | Vorhandene Projekt-/Servicekonto-Daten verschluesselt vorbereitet; keine Push-Konfiguration oder Nachrichten geaendert |

Bestehende nichtleere PROD-Werte bleiben erhalten. Abweichende Altwerte werden
unter LEGACY-Schluesseln gesichert; bestehende LEGACY-Konflikte stoppen den Plan.
Keine Vermischung von App-, Benutzer- oder Keycloak-Anmeldedaten mit Providerkeys.

## Callbacks und Freigabe

Aus den tatsaechlichen PROD-Routen geprueft:

- Bexio: `https://app.clubunio.com/integrations/bexio/callback`
- Instagram/Facebook OAuth: `https://app.clubunio.com/social-connect/callback`
- SFV, Igloohome, OpenAI und Azure Blob benoetigen fuer die verwendete
  Schluessel-Anbindung keinen OAuth-Callback.

Bexio/Meta-URLs zusaetzlich in den Provider-Apps registrieren und die bestehenden
PHPMaker-URLs waehrend des Parallelbetriebs erhalten. Es wird keine neue
Provider-Registrierung oder OAuth-Zustimmung behauptet. WhatsApp-Webhooks sind
ein eigener Ablauf, nicht diese Social-OAuth-Callbackroute.

## Kopie, Release-Gate und Rueckweg

Separate verschluesselte Quell-/Vorherbilder und frischer vollstaendiger
PROD-Dump. Erst auf restaurierter Kopie: alle48 Zielwerte entschluesselt gegen
Quelle vergleichen, aktive Flags unveraendert, native KI-/Azure-Zuordnung
pruefen. Wiederholung des versiegelten Plans muss stale abweisen und0weitere
Writes erzeugen. Keine Quell-/Provider-/Benachrichtigungsaktion.

Die bereits zuvor laufende Association-Erweiterung hatte den Ausgangsstand183
auf184 erhoeht. Separater Review der genau zwei additiven Mitgliedsfelder,
zweier Formatchecks und eines eindeutigen Index, keine bestehenden Spalten
oder Mapping-/Baselineaenderungen. Auf frischer PROD-Kopie mit dem eingefrorenen
Importer, nativer Erhaltung und Wiederholung pruefen; erst danach Zielvertrag
184 pinnen. Keine Association-Daten erneut fuellen oder vorhandene Fachwerte
zuruecksetzen.

Anschliessend verpflichtender prod-release-svs-gate.py-Wrapper mit exakt
versiegelter Live-/Kopie-SQL, Verifikationsprogramm und geplantem Runtime-Stand.
Er testet vor dem Livekommando nochmals eine neue PROD-Kopie mit Delta und
Wiederholung. Ownerkommando verlangt gueltiges Wrapper-Ticket; SQL-Plan prueft
Vorherhashes unter Mandantenlock. Verschluesseltes Zuruecklesen erfolgt noch
innerhalb derselben Live-Transaktion, erst danach Commit.

Private Akte: `/root/clubunio-releases/provider-keys-20261202` sowie zugehoeriger
release-checks-Beleg. Kein Klartext in Rueckweg/Audit. Gezielte Datenruecknahme
nur aus before.enc und nur bei unveraendertem Importzustand; nachtraegliche
Benutzeraenderungen erhalten. Keine pauschale DB-Ruecksicherung. Nach Erfolg
Transport-Privatschluessel getrennt mit dem bestehenden Backupmaster verschluesseln.

## Erfolgreiche PROD-Uebernahme

02.12.2026:41 Settings neu gespeichert, sieben identische SFV-Werte erhalten;
alle48 Zielwerte entschluesselt gegen die Quelle geprueft. Nativer OpenAI-Key
hinterlegt (Projekt-ID fehlt, disabled/unverifiziert), Azure-Profil vorhanden
und inaktiv. Bestehendes Trainingsmodell erhalten. Alle aktiven Flags bleiben
wie vorher; keine Provideraufrufe, Jobs, Nachrichten oder Quellschreibzugriffe.

Separate Association-Ausgangspruefung183->184:257 native Erhaltungspruefungen,
Delta0 Inserts/0 Updates/0 Konflikte, Wiederholung0Writes; bestehende Fachwerte
erhalten. Credential-Kopie:48 verschluesselte Readbacks und abgewiesener
Stale-Replay ohne Writes. Danach erster fachlicher apply durch den neuen
Release-Wrapper: nochmals neue PROD-Kopie,257 Erhaltungspruefungen,95 native
Integrationstabellen,0 Konflikte/0 Wiederholungswrites; Ticket, Ownertransaktion
mit Readback vor Commit und exakter Schema-/Runtimeabgleich erfolgreich.

PROD gesund HTTP200. Delta-Ledger33 unveraendert, keine Benutzer-/Rollen-/
Trainings-/Hallenaenderungen. Importerrelease und Runtimehashes nachkontrolliert,
Ticket entfernt, eigene Kopie-DBs entfernt. Transport-Keypair mit bestehendem
Backupmaster verschluesselt, Ruecklesen geprueft und rohe temporaere Keypairdatei
entfernt. Verschluesselte Sicherungen/Nachweise privat behalten.

[Sanitisierter Nachweis](evidence/provider-credentials-prod-20261202.json).


## OpenAI-Projektzuordnung nachgetragen

02.12.2026: Benutzer hat getrennte Projekte fuer SV Sissach und ClubUnio Support benannt. Auf PROD-Kopie durch Release-Wrapper geprueft und auf PROD hinterlegt: Vereinsprojekt in tenant_ai_connections, Supportprojekt ausschliesslich in geschuetzter Supportkonfiguration. Vereins-Key erhalten; fuer Support fehlt noch ein eigener Key. Aktivierung, Privacy-Freigabe, Verifikation und Budget unveraendert;0 Provideranfragen. Kopie-/Dateitransformation und Live-Readback bestanden, HTTP200. Private Akte /root/clubunio-releases/openai-projects-20261202; [Nachweis](evidence/openai-projects-prod-20261202.json).

