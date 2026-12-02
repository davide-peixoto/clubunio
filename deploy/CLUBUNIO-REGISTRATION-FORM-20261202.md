# Mitgliederanmeldungen: Bearbeiten und Auswahlfelder

Stand: 02.12.2026. Vier-Dateien-Korrektur auf ClubUnio DEV, Stage und PROD.

**Nachtrag:** Originalkataloge anschliessend gefunden;95 PROD- und81 Stage-
Anmeldungen gezielt repariert. Die unten beschriebene manuelle Nacharbeit fuer
die22 Lookupfaelle ist damit entfallen.
[Datenwiederherstellung und separater Import-Nachlauf](CLUBUNIO-REGISTRATION-LOOKUP-RECOVERY-20261202.md).

## Bedienung und Grenzen

- In der Anmeldeliste und den bestehenden Dossier-Untertabellen steht jetzt
  ein beschrifteter Stiftknopf **Bearbeiten** statt des unauffaelligen
  Personensymbols **Formulardaten**. Der interne Aktionsname `applicant`
  bleibt fuer Rechtepruefung und bestehende Direktlinks erhalten.
- Der Dialog heisst **Anmeldedaten bearbeiten**, der Abschluss **Speichern**.
  Er verwendet unveraendert RegistrationDataService und FormMutation:
  Mandant, Update-Recht, Revision, Vertretungen, Rechnungsempfaenger und Verlauf.
- Aktive, nicht akzeptierte Anmeldungen mit Update-Recht sind bearbeitbar.
  Akzeptierte Anmeldungen bleiben als Aufnahmebeleg gesperrt; Korrekturen
  erfolgen am uebernommenen Mitglied. Inaktive/fremde Datensaetze bleiben gesperrt.
- Land/Nationalitaet laden den vollstaendigen aktuellen Vereins-Laenderkatalog
  mit Suche und lokalisierten Namen. Die bisherige Ergebnisgrenze von 50 wird
  fuer diese kleinen Kataloge auf 1000 angehoben; 250 Laender wurden geprueft.
  Geschlecht und der gegebenenfalls vorhandene alte Rechnung-an-Lookup
  verwenden dieselbe Auswahlbehandlung.
- Aktive Optionen und die eigene gespeicherte inaktive Option sind sichtbar.
  Andere inaktive Optionen oder Optionen anderer Mandanten sind nicht waehlbar.
- Existiert eine gespeicherte ID nicht mehr, ist das Feld im Dialog leer und
  zeigt einen DE/EN-Hinweis. Eine ausdrueckliche gueltige Auswahl ist Pflicht.
  Oeffnen, Suchen und Abbrechen schreiben keine Anmeldedaten.

## Befund und Migrationsplan

PROD enthielt in den verschluesselten Details alte Katalog-IDs, fuer die im
aktuellen eigenen Mandantenkatalog keine Datensaetze mehr existieren. Der alte
Select zeigte deshalb lediglich Zahlen, beispielsweise `43`, statt Laendernamen.
Dies ist neben der unklaren Bearbeitungsaktion ein Datenreferenzproblem,
nicht ein leerer Laenderkatalog: 250 aktive Laender sind vorhanden.

Rein lesende Bestandspruefung auf PROD: **22 aktive, nicht akzeptierte
Anmeldungen**, jeweils **22 nicht aufloesbare Land-, Nationalitaets- und
Geschlechtsreferenzen**. Es wurden keine Personenangaben aus Logs oder
Anhaengen geraten und keine ID-Offsets als Zuordnung verwendet.

Fuer diese bestehenden Anmeldungen bleibt eine fachliche Nacharbeit offen:
Land, Nationalitaet und Geschlecht im neuen Bearbeitungsdialog anhand der
belegten Angaben auswaehlen und speichern. Die Korrektur erhoeht dann wie
bisher die Revision und schreibt den bestehenden Aenderungsverlauf.
Akzeptierte Anmeldungen und Mitgliederdaten wurden nicht umgeschrieben.

Bei einer kuenftigen Datenuebernahme ist vor Freigabe explizit zu pruefen:

1. Lookup-IDs erhalten oder alte und neue IDs ueber belegte fachliche Schluessel
   wie ISO2/ISO3 zuordnen. Numerische Naehe oder konstante ID-Offsets sind kein Beleg.
2. Auch IDs innerhalb verschluesselter Anmeldedetails erfassen, nicht nur
   relationale Fremdschluessel. Ein frueheres Originalformular allein darf
   keine spaeter manuell geaenderten Angaben ueberschreiben.
3. Nicht aufloesbare/mehrdeutige Faelle in die Nacharbeit geben. Kein erneuter
   Import und kein pauschales Auffrischen einer bestehenden Instanz.
4. Vor Anwendung Vorschau, Sicherung, Versionspruefung und Audit vorsehen.

Dieses Release fuehrt **keine DDL, keinen Backfill und keine Datenkorrektur**
aus. Bestehende Benutzerrechte, Env-/Configcache und Composer-Lock bleiben erhalten.

## Tests und Auslieferung

- RepresentativeBillingFormsTest: 41 Tests / 330 Assertions, darunter sieben
  neue DE/EN-, Vollkatalog-, Alt-ID-, inaktive-Auswahl- und Aktionsrechtetests.
- RepresentativesTest und MemberProfilePermissionTest: 72 Tests / 393 Assertions,
  davon neun bestehende native Opt-in-Tests ausgelassen. Keine Live-DB-Opt-ins lokal.
- Sprachpruefung: 3078 identische DE/EN-Schluessel, kein offener Literaltext-Backlog.
- `tools/registration-form-native-qa.php`: je 19 echte PostgreSQL-Pruefungen
  auf DEV, Stage und PROD. Synthetische Mandanten/Konten/Anmeldungen im Rollback:
  Formularaufbau DE/EN, echte Speicherung, Detailerhalt, Audit, veraltete Revision,
  akzeptierter Status, Rechteentzug und keine externen Aufrufe. Keine echte
  Anmeldung gespeichert, keine Nachricht versendet, keine Benutzerrechte geaendert.
- Angemeldeter Chrome auf Stage und PROD: Bearbeiten, Dialog und Suchtreffer
  Schweiz/Tuerkei in Land/Nationalitaet geprueft; ausschliesslich Abbrechen.
  PROD zeigt den neuen Hinweis statt der unbekannten IDs.
- DEV nativ geprueft; seine angemeldete Browserabnahme ist blockiert, weil
  `dev.clubunio.ch` beim Pruefversuch im Browser DNS_PROBE_FINISHED_NXDOMAIN
  lieferte. Das ist keine erfolgreiche DEV-Webabnahme und keine neue DNS-Freigabe.

Installation ueber `deploy/release-registration-form.py`: zwei gepinnte native
Resource-Dateien und ausschliesslich die beiden neuen Sprachschluessel je Katalog.
Native Schema-Namen, sonstige Sprachwerte, Dateibesitzer und ACLs erhalten.
Keine Cache-/Poolneustarts erforderlich; neue Browserrequests laden die Korrektur.

## Sicherungen und Rueckweg

- DEV: `/var/backups/registration-form-dev-20261202-1796213673029379209`
- Stage: `/root/clubunio-releases/registration-form-stage-20261202-1796213773129359175`
- PROD: `/root/clubunio-releases/registration-form-prod-20261202-1796213875071137873`

Jeweils `before/`, `candidate/` und `installed.json`. Vor Ruecksetzen aktuelle
Hashes gegen `installed.json` pruefen und zwischenzeitliche Aenderungen erhalten.
Nur die betroffenen vier Dateien beziehungsweise die beiden neuen Sprachkeys
zuruecknehmen, mit bestehenden Besitzern/ACLs. Kein Datenbank-Rollback erforderlich.
