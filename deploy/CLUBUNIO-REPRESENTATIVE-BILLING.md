# Rechnungsempfaenger aus gesetzlichen Vertretungen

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
