# Rechnungsempfaenger aus gesetzlichen Vertretungen

## DEV-Auslieferung und Bestandsmigration

30.11.2026 nach ausdruecklicher Ausfuehrungsfreigabe: auf DEV fuer SV Sissach
(Mandant4) aktiviert. Stage/PROD und andere DEV-Mandanten unveraendert; kein
Datenrefresh, keine echte Zahlung, kein Testversand und kein neuer App-Build.
Dieser Abschnitt ersetzt den vorbereiteten/nicht aktiven Stand weiter unten;
Fachvertrag und historische Testgrenzen bleiben nachvollziehbar erhalten.

### Ergebnis

- 2440 Mitglieder in 25 gebundenen Vorschauseiten vollstaendig geprueft.
- 1369 eindeutige Zuordnungen: 884 selbst, 334 Mutter, 151 Vater.
- 1071 Review ohne erfundene Kontaktdaten: 982 ungueltige/fehlende E-Mail,
  59 fehlendes/ungueltiges Geburtsdatum, 25 minderjaehrige Eigenempfaenger,
  drei fehlende explizite Empfaenger und zwei fehlende Namen.
- Davon urspruenglich 257 aktuell gefuehrte Datensaetze nach dem bestehenden Status-/
  Austritts-/Archivfilter: 187 E-Mail, 51 Geburtsdatum, 14 minderjaehrige
  Eigenempfaenger, drei Auswahl, zwei Namen. Diese Faelle fachlich ergaenzen,
  nicht durch Fallback oder Loeschen des Migrationsledgers umgehen.
- Apply: 1369 veraenderte Auswahlen, 2440 Ledger; keine Konflikte. Separates
  READ-ONLY-Verify: changed=0, ledger_created=0, identische 25 Seitenplaene.
- Alle 485 kopierten Vertretungen ohne Loginadresse, login_enabled=false und
  saemtliche right_*-Werte false. Keine neue Kinder-/Profilberechtigung.
- Native Policy vor und nach Kopien bei simulierter Aktivierung: 2 -> 2
  zulaessige Elternlinks, Verlust0; keine automatischen Legacy-Links betroffen.
- Andere Mandanten: null kanonische Bestandskonvertierungen.

### Auslieferung und Nachweise

36 Laufzeitdateien aus 2c251535..d7319d19, vier davon mit einzeln geprueften
DEV-Variantenpatches statt blindem HEAD-Ersatz. 15 bestehende Guardmethoden
bytegleich. Zusaetzlich fehlten im aelteren DEV-ModulePermissionService die
zwei bereits kanonischen oeffentlichen Rollen-Konstanten. Exakt diese beiden
Deklarationen ergaenzt; alle vorhandenen Methoden und Rechte unveraendert.
Die ersten Vorschauversuche verweigerten vor jedem Datenwrite; Diagnose nur
Fehlerklasse/Dateiname/Zeile, keine PII/SQL/Secrets.

Alle sechs abweichenden MFA-Dateien samt vorheriger Nichtexistenz erhalten.
Neue Rollen-MFA-Policy bleibt aus. Route-/Viewcache neu, PHP-FPM nach Quell-
und Cachekonfigurationswechsel geladen. Ausschliesslich die zwei eigenen
Representatives-Envwerte dauerhaft true / 4; alle fremden Umgebungsbytes,
Konfigurationswerte und bestehenden Dateieigenschaften erhalten.
Bestehende Datenbankeigentuemer unveraendert: DEV-Datenbank userunio,
Schema postgres; DDL ausschliesslich als lokaler postgres-Owner ausgefuehrt.

- Source-Manifest: 3363f206003f8e99e507e6acc6a0b0be6ed00177daed374177804b8ef0211348.
- DEV-DDL: 5e478089222015a8dfa7c18b623ad95759a48e83ada635b5ba5cc1a4ebc4be51;
  identisch zur bestandenen nativen QA ausser exaktem Datenbankziel.
- VPS: /root/clubunio-releases/representative-billing-db-20261130/preflight-6o1ewej8/.
  Voller Custom-Dump verschluesselt, Entschluesselungshash, Verzeichnis und
  vollstaendiges Offline-pg_restore-Lesen geprueft; kein Live-Restore.
- DB-Abschluss: bde7c191f51c924959229d408b1fcd2523d0568a432719504a0dd188a107f3ba.
- Pi: /root/clubunio-releases/representative-billing-code-20261130/ plus Manifest;
  billing-complete.json: 8764b38793f5ecd4fdba2f4d700edeb0b9672d8108012b37af2e7fee8f269ce4.
- Kompatibilitaet: /root/clubunio-releases/representative-billing-compatibility-20261130/.
  Permissiondienst vorher 0444f386a2d48679390e9dbdba06736e7365a26b58d623b087414b50caf1ab2d,
  nachher 20807e7810abe04077036beba0ce30976aefea817047e9a2e8ff722469bbf919.
- Private, signierte Plaene und Apply-/Verifyberichte ausserhalb Webroot:
  /root/clubunio-billing-migration-20261130/.
- Aktivierung mit verschluesseltem Env-/Cache-Rueckweg:
  /root/clubunio-releases/representative-billing-activation-20261130/preflight-i91ht2xb/.

### Abnahme und offene Grenzen

233 gezielte PHP-Tests / 2004 Assertions, acht DOM-Tests, vier Offline-Envtests
und DE/EN-Katalogpruefung (3075 Keys) bestanden. Vier Adapter: zehn Tests /
52 Assertions und 15 unveraenderte Guardmethoden. Kein Ersatz fuer persoenliche
Anmeldung, Signatur- oder Geraete-Endstrecke durch die lokalen Fixtures.

Nach Aktivierung oeffentliches Formular per HTTPS mit leerer eigener Sitzung
in DE und EN: 200, neuer Pflicht-Dropdown, alte Lookupauswahl entfernt,
korrekte Sprachbeschriftung; keine Anmeldung abgesendet und kein echtes Konto
benutzt. Health200, Login302, neue PATCH-Route und Mobile-Kontext ohne Token401.
Vollstaendige native READ-ONLY-Laufzeitpruefung nach Aktivierung bestanden:
2440 Ledger und nichtarchivierte Mitglieder, 1369 canonical_valid,
1071 legacy_blocked/review_blocked, invalid_canonical=0, ledger_mismatch=0,
failures=0. Der Zaehler active_members meint in diesem Diagnosetool
nichtarchiviert, nicht den strengeren fachlichen Status-/Austrittsfilter.
Keine offenen Kontakt-/Transfer-/Invoiceaktionsjobs oder unsicheren
Kontaktoperationen in dieser Momentaufnahme, kein HTTP/Mail/Push/Queueversuch.
Aggregatbeleg: private native-smoke.json im Aktivierungs-Verzeichnis.
Einzelne vorbereitete SELECTs ueber den vorhandenen Pi-/DB-Tunnel im separaten
Lesetest median98.94ms; daher ist die Vollpruefung vieler frischer Identitaeten
kein UI-Latenzbenchmark und braucht laenger. Keine Betriebs-/Treiberumstellung.
Angemeldete Chrome-Abnahme weiterhin durch DNS_PROBE_FINISHED_NXDOMAIN fuer DEV
blockiert, obwohl HTTPS per Konsole funktioniert. Keine Browserabnahme behaupten.
App-Code ist bereits im eigenen Mobile-Repository, neuer nativer Build fehlt.

Bewusste DEV-Testfreigabe MIT gesperrten Reviewfaellen: bei legacy bleibt die
kanonische neue Rechnungs-/Kontakterstellung fail-closed.
Beim Bearbeiten eines solchen Mitglieds die erforderliche neue Auswahl und
fehlende Kontaktdaten ebenfalls fachlich vervollstaendigen. Keine generelle
Finanz-/Produktivfreigabe daraus ableiten. Neue externe Bexio-Zustellung erst
nach kontrolliertem Remote-Projektionsabgleich. Historische Rechnungen und
deren Aktionen bleiben davon getrennt. Die bestehende Importwarteschlange lief
weiter: Attention im Messfenster 356 -> 357, keine Kausalitaet zur Migration
belegt. Keine Kontaktoperationen oder aktiven Kontakt-/Transferleases gemessen;
akzeptierte Dispatches/Finanzaktionen unveraendert. Nichts davon blind erneut senden.

Rueckweg: eigenes Feature fuer DEV wieder deaktivieren und nur anhand der
privaten Metadaten-/Hashbelege Code/Cache zuruecknehmen. Additive DDL und bereits
protokollierte Fachmigration NICHT durch down(), Ledgerloeschung oder pauschales
DB-Restore rueckgaengig machen. Erst sichern und fachlich entscheiden; alte
Empfaengerfelder und Original-Elterndaten sind erhalten.

## DEV-Folgekorrektur: Status und Firmen

Benutzerfreigabe 30.11.2026: nur DEV ausfuehren, Stage/PROD ausschliesslich
vorbereiten und dokumentieren. Keine fehlenden Status, Namen, E-Mails,
Geburts- oder Austrittsdaten erraten. Keine externen Sendungen, Bankzahlungen,
Kontaktsyncs oder Aenderungen an Login-/Profilzuordnungen.

Der bisherige aktuelle Filter umfasst bei den Reviewfaellen 150 mit Status
Mitglied, 88 Sponsor, neun Lieferant, sechs Verstorben und vier ohne Status.
Nicht alle 257 sind deshalb aktuell aktive Vereinsmitglieder. Beim geprueften
SVS-Lookup legacy_id=4 / code=legacy_4 / Verstorben fehlt ends_membership=true.
Die Regel betrifft insgesamt 30 zugeordnete Datensaetze; sechs werden bisher
noch als aktuell gezaehlt. Nur die zentrale Regel korrigieren, nicht individuelle
Status-IDs, Austrittsdaten oder historische Datensaetze umschreiben.

32 im privaten Audit explizit freigegebene Firmenfaelle haben Firma, gueltige
eigene E-Mail, ausdruecklichen alten Eigenempfaenger und kein Geburtsdatum.
Die kanonische Fachlogik erlaubt diesen Fall bereits. Der Legacy-Migrations-
Selbstzweig wird entsprechend angeglichen; ein vorhandenes ungueltiges,
zukuenftiges oder minderjaehriges Geburtsdatum bleibt unveraendert geschuetzt.
Fuer die bestehenden Review-Ledger kein erneuter alter Apply: ausschliesslich
die freigegebenen IDs kontrolliert auf self nominieren, Revision erhoehen und
neuen Objekt-Auditnachweis schreiben. Alte Ledger bleiben unveraendert erhalten.

BillingReviewRemediationService und clubunio:remediate-billing-reviews liefern
Preview mit HMAC, frischer persoenlicher Office-/Adminberechtigung sowie
Mitglieder- und Katalog-Schreibrecht. Apply bindet Status, Firma, Auswahl,
Kontaktdaten, Quellen und Tag unter Sperren erneut; alles in einer Transaktion.
Kein neuer HTTP-Endpunkt oder zusaetzlicher Tabellen-/Rechtezugriff. Nur
ends_membership/Statuszeitstempel, die drei kanonischen Empfaengerfelder und
PII-freie Objekt-Auditmetadaten schreiben. Kein save/remember/Observer-
Workflow fuer externe Kontakte, keine Login- oder Benachrichtigungskaskade.
Frische Vorschau nach erfolgreichem Lauf muss null weitere Aenderungen zeigen.

### Ausgefuehrt und nativ geprueft (30.11.2026)

- Verstorben: ends_membership=true, aktive Lookup-Auswahl bleibt erhalten.
  30 Datensaetze tragen diesen Status; die sechs zuvor mitgezaehlten Faelle
  entfallen jetzt im aktuellen Filter. Keine individuellen Status-/Austrittsdaten
  geaendert. Vier bisher fehlende Status bleiben unveraendert leer.
- Genau 32 freigegebene Firmen: self, keine Vertretung, Revision jeweils +1.
  Eigene bereits vorhandene E-Mail und Firma benutzt; keine Geburtstage,
  Namen, Adressen oder anderen Personendaten ergaenzt/veraendert.
- Eine Transaktion: eine Statuskorrektur, 32 Nominierungen, 33 PII-freie
  Objekt-Audits. Original-Ledger und deren Quellen bleiben unveraendert.
  Keine Kontaktoperation, Login-/Profilzuordnung oder externe Zustellung angelegt.
- Aktueller Filter gesamt: 988 -> 982. Historische Review-Kohorte darin:
  257 -> 251; davon 32 inzwischen korrigiert, **219 weiterhin offen**.
  Global 1401 kanonische Zuordnungen und 1039 legacy; die urspruenglichen
  1071 Review-Ledger bleiben historisch erhalten und sind kein Offen-Zaehler.
- Native READ-ONLY-Pruefung mit Runtime-Rolle: 32 frische Self-Identitaeten,
  zwei Rechnungssnapshots und ein offener Legacyfall, der sowohl Identitaet
  als auch Snapshot weiterhin verweigert. Frische CLI-Vorschau:
  company_changes=0, status_change_needed=false; kein zweites Apply noetig.
- Vorher-/Nachher-Hashes: alle Mitglieder ausser den drei erlaubten Billing-
  Spalten identisch; alle nicht ausgewaehlten Mitglieder vollstaendig identisch.
  Status bis auf erlaubte Regel/Zeitstempel, Ledger, Kontakte, Vertretungen,
  Account-Kinderlinks, Rechnungen/-positionen, Kontaktoperationen und mobile
  Inbox/Outbox unveraendert. Firmenmodus/-revision exakt wie vorher vorausberechnet.
- Gesamte Syncqueue NICHT hashgleich: bestehender invoice_import lief weiter.
  Separater Offline-Abgleich gegen die entschluesselte Vollsicherung zeigt
  alle 49 Nicht-Importjobs bytegleich; Aenderungen betreffen nur invoice_import.
  Kein Worker gestartet, gestoppt oder umgestellt, keine automatische Wiederholung.
- Fuenf Laufzeitdateien samt Hashen auf DEV geprueft. Keine DDL, kein neuer
  Schema-/Runtimegrant, keine Konfigurations-/Cache-/MFA-Aenderung.
  HTTPS /up200 / Login302, oeffentliches Formular in DE/EN200 mit kanonischer
  Pflichtauswahl geprueft; keine Anmeldung abgesendet. Keine erneute
  angemeldete Browserabnahme behauptet.

225 gezielte Featuretests / 1953 Assertions und DE/EN-Katalogpruefung bestanden.
Die SQLite-Tests decken u.a. fehlende/ungenaue Quellen, widerrufene Rechte,
Fremdmandanten, Planveraltung, spaeten Transaktionsfehler, Idempotenz und
ausbleibende HTTP-/Mail-/Queueeffekte ab; sie ersetzen keine PG-Sperrenabnahme.
Die begrenzte native DEV-Lesepruefung und Quellenhashes ergaenzen sie.

Private Nachweise, keine Mitgliederlisten oder Zugangsdaten im Repository:

- VPS: /root/clubunio-releases/billing-remediation-db-20261130/.
  Verschluesselte Vollsicherung mit geprueftem Entschluesselungshash, TOC und
  vollstaendigem Offline-Archivlesen; kein Live-Restore.
  complete.json SHA256: 0c9f2e7be454c97aa28342ffbc4c5cc8cee36aa0a3bfe4b40a4f71805ea99369.
  source-before.json: 7cf461b34b6737f0089e493b69c0b6f3922a84abc13c8a9f3bd6fabdcc8d51e7.
  source-after.json: 742fda28a655bb320c00f5ee685cd1fc31c46226288c62e18020c4172dac481c.
  queue-difference-proof.json haelt den gesonderten Importjob-Abgleich fest.
- Pi: /root/clubunio-releases/billing-remediation-code-20261130/ plus Manifest
  e849759bd67f2887f093f4627981c11d694007393ada3dc8da595ddd4d87559b.
  Code-Abschluss: c7734452db59a2858cc1d04ca5d04685fe922d3be98602412a0767a44ea99060.
  data-apply.json: aba90747481463218037ed0fa9ceac50df8f4aa3bbc0b621c3296d63f0d215d7.
  data-verify-preview.json und data-readonly-smoke.json sind separat hinterlegt.
  Rueckweg fuer genau diese fuenf Dateien samt POSIX-Metadaten gesichert;
  keine Ruecknahme fremder Aenderungen oder kompletter DB-Restore.

Werkzeuge: prepare-billing-review-remediation.py, deploy-billing-remediation-code.py,
backup-billing-remediation-dev.py, check-billing-remediation-source-proof.sql und
run-billing-review-remediation-dev.php. Die Installer/Pruefer sind bewusst an
DEV gebunden, der letzte PHP-Pruefer kann ausschliesslich lesend verifizieren.

## Stage und PROD: Verbindlicher Migrationsschritt, Noch Nicht Ausgefuehrt

Diese Umgebungen bleiben in diesem Auftrag unveraendert. Keine DEV-Datenbank,
Env-Datei, Zugangsdaten, Actor-/Tenant-/Status-/Member-IDs oder Root-Plaene
kopieren. DEV-Installer und DEV-Pruefskripte absichtlich NICHT entsperren oder
gegen Stage/PROD umbiegen. Spaetere Ausfuehrung braucht eigene Freigabe.

1. Pro Umgebung Releasepfad, APP_URL, native Datenbank/Runtime-Rolle und
   Mandant ermitteln. Den persoenlichen berechtigten Actor und echten
   Verstorben-Lookup anhand gepruefter Legacy-ID, Code UND Bedeutung bestimmen.
   Doppelte/abweichende Zuordnungen, aktivierter Wiedereintritt, unbekannter
   Status oder widerspruechliche Firmenklassifikation: keine Vermutung, stoppen.
2. Verschluesselte eigene Vollsicherung und Datei-/Konfigurationsrueckweg
   erstellen; Entschluesselung, Archivverzeichnis und vollstaendiges Offline-
   Lesen pruefen. Keine blinde Wiederherstellung oder Refresh vorhandener Daten.
3. Vertreter-Grundschema 020010 und Rechnungsempfaenger-DDL 020070 samt jeweils
   benoetigten Abhaengigkeiten, Migrationledger und minimalen Runtime-Rechten
   geprueft bereitstellen. Vorhandene MFA-/OIDC-/API-/Berechtigungsvarianten
   gezielt erhalten; insbesondere keine deaktivierten DEV-MFA-Flags uebernehmen.
   Korrigierte Firmenregel und Korrekturdienst vor der Datenuebernahme ausliefern.
4. Bei einem FRISCHEN Basisimport die Stammdatenregel Verstorben zwingend
   kontrollieren: MemberDetailsImporter setzt bisher nur legacy_1 als Austritt
   und legacy_2 als Wiedereintritt. Den Importer NICHT nochmals gegen bestehende
   Daten starten. Verstorben nach dem Import im eigenen geprueften Schritt
   ends_membership=true setzen; aktive Lookup-Auswahl selbst nicht deaktivieren.
5. Wenn die Basisuebernahme noch nicht lief: vollstaendige, gebundene Vorschauen
   des LegacyBillingRecipientMigrationService je max.100 erstellen und pruefen.
   Die korrigierte Regel kann explizite, gueltige Firmen-Selbstempfaenger ohne
   DOB direkt uebernehmen. Reviewfaelle unveraendert protokollieren. Kein
   Mother/Father-/Login-/E-Mail-Fallback, keine zweite Zuordnung nach Etikett.
6. Wenn alte Review-Ledger bereits bestehen: neu lesend ermitteln, welche
   Firmenfaelle tatsaechlich alle Korrekturkriterien erfuellen. Private, explizit
   freigegebene ID-Auswahl je max.100 verwenden, keine DEV-Liste uebertragen.
   Vertreterfeature muss fuer diese Firmennominierungen im Zielmandanten bereits
   geprueft aktiviert sein. Reine Statuskorrektur erlaubt eine leere Firmenliste.
   Planhash aus GENAU dieser Vorschau fuer Apply verwenden:

   ```text
   php artisan clubunio:remediate-billing-reviews <tenant> <actor> <status-id> --members=<freigegebene-ids>
   php artisan clubunio:remediate-billing-reviews <tenant> <actor> <status-id> --members=<dieselben-ids> --apply --plan-hash=<vorschau-hash>
   ```

7. Alte Review-Ledger und Quellen nicht loeschen/umschreiben, keine Revision
   zuruecksetzen. Bei wiederholtem Legacy-Preview sind nachtraeglich fachlich
   korrigierte Quellen kein Anlass, einen Konflikt zu uebergehen. Neue
   Korrektur-Audits erklaeren die spaetere Nominierung. Review im alten Ledger
   ist nicht automatisch noch offen: aktuellen Modus/Gueltigkeit mitpruefen.
8. Nativ pruefen: Verstorben nicht mehr im aktuellen MemberAccess-Scope;
   gewaehlte Firmen gueltige Self-Identitaet ohne DOB, alter Ledger und alle
   persoenlichen Felder unveraendert. Fehlende Status unberuehrt, ebenso
   Kontakte/Vertreter, Rechte/Links, Rechnungen und Anbieter-/Nachrichtenjobs.
   Zweite frische Vorschau: null weitere Aenderungen. Keine teure N+1-
   Vollpruefung aller Datensaetze als Ersatz fuer gezielte Quellen-/Scopebelege.
9. DE/EN, HTTPS und persoenliche Web-/App-Endstrecke separat abnehmen, reale
   Sendungen/Providerkontakt erst nach eigener Freigabe. Empfaengerkorrektur
   ist keine Remote-Zustellfreigabe. Stand mit Zielumgebung, Counts, Hashes,
   Backup-/Auditverweisen und offenen Faellen dokumentieren.

Rueckweg: bei Fehler alles innerhalb des Korrektur-Apply zurueckrollen. Nach
Commit ausschliesslich gepruefte Gegenkorrektur mit neuem Audit und monotoner
Empfaengerrevision; nicht Ledger loeschen, Quellen erfinden oder eine alte
Gesamtdatenbank ueber zwischenzeitliche Benutzerarbeit zurueckspielen.

## Fachvertrag der Grundimplementierung

30.11.2026: Benutzerfreigabe fuer ausdrueckliche Kontaktwahl und einmalige
saubere Bestandsmigration. Lokale Folgeimplementierung der Vertreterpakete;
kein automatisches Aktivieren von DEV, Stage oder PROD durch diesen Code.

Gemeinsamer MemberBillingRecipientService fuer alle Erfassungswege:

- Gefuehrte Web-Erfassung: Kontakte und Dropdown, Auswahl in der Pruefuebersicht.
- Normale Mitgliedermaske: neue Kontakte direkt erfassen und Empfaenger waehlen;
  bestehende Kontakte im Dossier pflegen und im Mitgliedsformular auswaehlen.
- Oeffentliche Anmeldung und interne Antragspflege: Dropdown aus den soeben
  erfassten gesetzlichen Vertretungen, statt fester Mutter-/Vater-Auswahl.
- Annahmedialog: Auswahl erneut pruefen/bei Bedarf aendern. Neue Mitglieder-ID
  oder Wiedereintritt: erst Kontakte zuordnen, dann die neue Nominierung in
  derselben Transaktion setzen. Alte Auswahl nicht ungefragt wiederverwenden.
- App: Anmeldeeditor und berechtigte Vertreterpflege mit demselben Vertrag.

Auswaehlbar sind gesetzliche Vertretungen mit aktueller Freigabe/Geltungsdauer,
aktivem Beziehungstyp und gueltiger Kontakt-E-Mail. Unter18 kein Eigenempfang;
Erwachsene mit belegtem Geburtsdatum oder Firmen koennen sich selbst waehlen.
Leere/mehrdeutige/entfernte Auswahl ist ein Fehler, nie automatisch der erste
Kontakt. Die Auswahl erzeugt weder Login, Rechnungseinsicht noch Zahlungsrechte.
Loginadressbeweis und kanalspezifische Versandzustimmung bleiben unabhaengig.

## Identitaet und Konkurrenzschutz

`billing_recipient_key=self` oder `representative:<client_key>` im Intake.
Jede Formularzeile hat eine eindeutige UUID; Umordnen darf keine Auswahl auf
eine andere Person umlenken. Loeschen macht die Auswahl ungueltig. Pending-
Antraege speichern Zeilen und Nominierung verschluesselt, ohne Dossier-/Kinderrechte.
Bei Annahme wird die UUID auf die tatsaechliche neu gespeicherte Vertretungs-ID
abgebildet. UUIDs werden nicht als frei gewaehlte Datenbankschluessel verwendet.

Im Mitglied: `billing_recipient_mode=legacy|self|representative`,
`billing_representative_id` und positive `billing_recipient_revision`.
Dreispaltiger FK bindet Vertreter-ID an dasselbe Mitglied UND denselben Mandanten.
Optimistische Version bindet alle Dropdownkontakte, Freigaben, Relationstypen,
Revisionsstaende und aktuellen Zuercher Kalendertag. Frische Rechte/Locks bei
Speicherung; keine Pflege waehrend Benutzersimulation oder durch API-only-Konten.

Persoenlicher API-Vertrag, bestehende authentifizierte Mandanten-Middleware:

```text
GET   /api/mobile/v1/clubs/{tenant}/members/{member}/representatives
PATCH /api/mobile/v1/clubs/{tenant}/members/{member}/billing-recipient
```

GET ergaenzt `BillingRecipient={selection,options,version}`. PATCH erwartet genau
`{billing_recipient_key,version}`; im Dossier `representative:<persistierte ID>`.
Private no-store-Antworten, keine Erweiterung technischer allgemeiner API-Profile.
Der generische technische Mitgliederadapter erhaelt aus diesem Paket keine neue
Vertreter-/Berechtigungsmutationsflaeche.

## Finanzen und Rueckweg

Kanonische Nominierung liefert die Zustellidentitaet. Bexio-Kontaktinhaber bleibt
das Mitglied; keine Vertreter-Kontakt-ID als Rechnungsinhaber einsetzen. Neue
Kontaktprojektionen und Rechnungsvorschauen binden die Nominierung/Revisionen;
ungueltige Empfaenger sperren die Zustellung statt auf alte Felder zurueckzufallen.
Normale Aenderungen koennen bestehende interne Synchronisationsarbeit vormerken,
Migration selbst tut dies ausdruecklich NICHT. Keine externen Testsendungen.
Historische Rechnungen, Gutschriften, Snapshots und Bexio-IDs unveraendert lassen.
Kampagnen-/Marketingempfaenger nicht aus Rechnungsrechten oder der neuen Wahl ableiten.
[Finanzadapter und Grenzen](CLUBUNIO-BEXIO-CANONICAL-BILLING.md).

Bei deaktiviertem Vertreterfeature bleibt der bestehende Legacy-Vertrag erhalten;
neue Intake-Schluessel sind dann nicht freigegeben. Rueckweg Feature abschalten,
additive Daten/Belege erhalten. Keine Loeschmigration und kein historischer Refresh.

## Einmalige Bestandsmigration

Additive Owner-Migration `2026_11_30_020070_representative_billing` erzeugt nur
Spalten/FKs und die Tabelle `representative_billing_migrations`; keine direkte
Fachdatenkonvertierung in `up()`. Neue Bestandsfelder starten mit `legacy`.

Separater Dienst/Command: zuerst begrenzte, personenbezugsarme Vorschau mit
Mitglieder-IDs, Entscheidung, technischen Gruenden und HMAC-Pruefwert. Nur der
unveraenderte gepruefte Plan kann in einer Verwaltungstransaktion angewendet werden.
Der bisher ausdruecklich konfigurierte `email_field` entscheidet, NICHT ein
Lookupname oder die erste nichtleere Adresse. Eindeutige vorhandene Vertretung
wiederverwenden; eindeutigen bisher gewaehlten Elternkontakt bei Bedarf kopieren.
Kopierte Kontakte erhalten KEIN Login und saemtliche `right_*` bleiben false.
Kein stilles Reaktivieren widerrufener/abweichender bestehender Kontakte.
Fehlende Namen/Adressen, unklare Zuordnung, minderjaehriger Eigenempfaenger oder
abweichende Quellen bleiben als Review/Konflikt erhalten. Einmaliger Ledger je
Mitglied verhindert Doppelkopien und unkontrollierte Wiederholung.

Diese Migration nominiert den bisherigen Rechnungsempfaenger. Eine pauschale
Migration saemtlicher weiterer Mutter-/Vaterkontakte oder alter Loginrechte ist
damit nicht freigegeben; Originalfelder bleiben unveraendert. Vor breitem
Vertreter-Cutover alle verbleibenden Kontakt-/Kanalzuordnungen separat pruefen.
[Command, Reviewgruende und Grenzen](CLUBUNIO-LEGACY-BILLING-RECIPIENT-MIGRATION-20261130.md).

## Nachweise und Auslieferungsgates

- Lokale Fachtests fuer neuen Member-Servicepfad, Wizardpayload, explizite Wahl,
  Rechteunabhaengigkeit, Widerruf/Ablauf, konkurrierende Kontakte und Rollback.
- Gemeinsamer PHP-Nachlauf: 270 Tests / 2267 Assertions bestanden. Zusaetzliche
  Formularregression prueft englische E-Mail-Beschriftungen gegen doppelte
  Uebersetzung; echte Filament-/Livewire-Felder, keine Mock-Dropdownkopie.
- Oeffentlicher DOM-Vertrag: sieben Faelle in lokalem Chromium-Fallback
  bestanden (acht Tests inklusive Runner), keine Abhaengigkeiten installiert.
- Backend-DE/EN-Pruefung und 2371 App-Nachrichten in fuenf Quellkatalogen gruen.
- App-Nachlauf: 59/59 Tests, darunter 14 Billing-Widgettests, sowie gezielte
  Analyse ohne Befund. Neuer nativer Build und echter Endgeraetetest noch offen.
- Native PostgreSQL-DDL in neuer isolierter leerer Datenbank
  `clubunio_billing_qa_20261130`: 21 negative SQLSTATE-Pruefungen und Positivfaelle
  bestanden, synthetische Zeilen zurueckgerollt. DEV nur als Schemaquelle gelesen.
- DDL-Pin `f96b64bf95e99bede32e0228be3bd98f4ff9e9db833bebb5381d1ba6cf213093`;
  Pruef-Pin `558777e836dd0a63ce6a4684dc52e005b543b3250c8fddf5a504de39a60106c7`.
- Root-Belege auf VPS: `/root/clubunio-billing-qa-20261130._f4mg1ip`.

Keine DEV-Fachdaten konvertiert und Vertreterfeature dort weiterhin aus.
Vor Aktivierung: gesicherte DEV-DDL, Bestandsvorschau fachlich freigeben,
vier abweichende DEV-Adapter abgleichen und angemeldete Web-/App-Gesamtstrecke
abnehmen. MFA ist ein getrenntes Paket; Stage/PROD bleiben unveraendert.
