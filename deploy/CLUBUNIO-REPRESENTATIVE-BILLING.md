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
- Davon 257 aktuell gefuehrte Mitglieder nach dem bestehenden Status-/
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

## Fachvertrag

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
