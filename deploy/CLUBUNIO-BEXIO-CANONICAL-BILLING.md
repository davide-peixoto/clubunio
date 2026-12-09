# Bexio: kanonischer Rechnungsempfaenger

Gemeinsame Folgeintegration abgeschlossen: MemberService nominiert vor Remember,
RepresentativeService verwendet den Shared-Contact-Hook, Invoice-Snapshot bindet
die neue Version. Inzwischen auf DEV/Mandant4 aktiviert und gesichert migriert:
1369 kanonische Auswahlen, 1071 bewusst gesperrte Reviews. Vollstaendiger
nativer READ-ONLY-Smoke ueber 2440 Mitglieder/Ledger bestanden, null ungueltige
Auswahlen oder Ledgerabweichungen. Kein externer Versand oder Remoteabgleich.
Stage/PROD unveraendert; nachfolgende Agenten-/Vorbereitungsnotizen historisch.
[Aktueller Gesamtvertrag](CLUBUNIO-REPRESENTATIVE-BILLING.md).

Stand: 30.11.2026. Finanzadapter lokal umgesetzt; keine externen Aufrufe,
Auslieferung, Migration oder Git-Schreiboperation durch diesen Auftrag.
MemberBillingRecipientService, UI, einmalige Migration, Vertreter-Hooks und
DE/EN-Kataloge liegen beim Parent bzw. deren separaten Ownern.

## Adapter und Invarianten

- Bei deaktivierten Vertretungen oder nicht freigegebenem Mandanten bleibt
  der bisherige Pfad erhalten: Legacy-Identity, Versionshash, Kontaktprojektion
  und Payload-Feldmenge. Keine neuen Spalten/Tabellen fuer diesen Pfad noetig.
- Bei aktivem Mandanten entscheidet der echte
  `MemberBillingRecipientService::enabled(Tenant)`. Identity wird frisch aus
  dessen `identity(Member)` bezogen. Ungepruefter Modus `legacy` ist gesperrt,
  kein Rueckfall auf Mutter-/Vaterfelder. Recht `right_billing` und Login sind
  keine Nominierung und werden nicht durch eine Nominierung vergeben.
- Bexio-Kontaktinhaber bleibt das Mitglied: Mitgliedsnummer, `name_1`,
  `name_2`, Anschrift, Telefonnummern und `bexio_contact_id` bleiben ihm
  zugeordnet. Der nominierte Kontakt liefert nur `mail` und im kanonischen
  Modus die Zustellzeile `address_addition`. Bei Wechsel zu `self` wird diese
  Zeile explizit auf `null` gesetzt, damit keine alte Vertreterzeile bleibt.
  Das ist eine bewusst neue ClubUnio-Feldzustaendigkeit nur im aktivierten
  Modus; eine providerseitig manuell gepflegte Zusatzzeile wird dann ersetzt.
- Die bisherige manuelle `billing_bexio_contact_id` ist niemals die Ziel-ID
  einer Rechnung. Im kanonischen Modus kann sie nicht neu gesetzt werden;
  ein explizites Leeren zum Bereinigen bleibt mit bisherigen Rechten/Audit
  moeglich. Bereits vorhandene Rechnungen/Buchungen werden nicht geaendert.
- Formular-/Invoice-Version bindet die frischen Fakten der Parent-Version,
  einschliesslich aller Vertreter-Auswahloptionen und Datum. Die separate
  Kontaktprojektion bindet nur die aktuelle Nominierung, gewaehlte Vertreter-/
  Kontaktrevision und relevante Relationstyp-Fakten. So verwerfen neue
  ungewaehlte Auswahloptionen oder ein unveraenderter Tageswechsel keine
  Kontaktarbeit ohne Ersatz. Zusaetzlich wird aktuelle
  Zulaessigkeit gebunden: Ablauf des Geltungsdatums ohne Datensatzmutation
  invalidiert eine vorbereitete Kontaktmutation. Veraltete geladene Relations
  koennen diese Pruefung nicht umgehen.
- `version()` bleibt fuer widerrufene/abgelaufene Nominierungen berechenbar.
  Damit kann der Widerruf selbst gespeichert und interne Reparaturarbeit
  aufgezeichnet werden; `identity()` und `invoiceSnapshot()` sperren danach
  die Zustellung. Unlesbare Bexio-Aktivierung verhindert nicht die bisherige
  Aufzeichnung reparierbarer Arbeit bei einem Bexio-Mandanten.
- Neue kanonische Mitgliedsmutationsfelder fuer `remember()`:
  `billing_recipient_mode`, `billing_representative_id`,
  `billing_recipient_revision`, ausserdem die fuer Zulaessigkeit relevanten
  `birth_date`/`archived_at`. Rohe und gecastete Datumswerte werden fuer den
  Mutationsvergleich normalisiert; unveraenderte Daten erzeugen keinen
  zusaetzlichen Job. Die Flag-off-Projektion verwendet bewusst die alte
  Feldliste, damit ihr bisheriger Hash unveraendert bleibt.

## Exakte Parent-Integration

### Rechnungsvorschau

Der Parent hat `BexioDispatchTrialService::snapshot()` im Invoice-Zweig
nach Aufbau von `$snapshot` und vor Berechnung seines Hashs angebunden
(diese gemeinsame Datei wurde hier NICHT bearbeitet):

```php
if ($type === 'invoice') {
    $snapshot += app(BexioBillingRecipientService::class)->invoiceSnapshot($member);
}
```

`invoiceSnapshot()` liefert bei Flag off exakt `[]`; bei Flag on prueft es
die aktuelle kanonische Identity und liefert `billing_recipient_version`.
Damit werden auch kontrollierte Sandbox-Empfaengeruebersteuerungen nicht zu
einer Umgehung der kanonischen Nominierungspruefung. Keine neue/fremde
Kontakt-ID und kein neues Provider-Payloadfeld fuer Rechnungen erforderlich.

Die vorhandene `validatedRequest()` berechnet den Fingerprint vor Uebernahme
erneut. Der Sandboxversand mit `source_trial_id` ruft diese Pruefung bereits
auf. Die neue Adapter-Suite prueft den echten Trial-Snapshot und
`validatedRequest()`: identischer Bexio-Request und unveraenderte Mitglieds-
Kontakt-ID, aber geaenderte Kontaktrevision ergeben einen anderen Fingerprint
und HTTP409 fuer die alte Vorschau. Widerruf sperrt den Snapshot. Keine
Provider-Anfrage und keine Veraenderung der vorhandenen Rechnung im Test.

### Vertreter-/Kontaktmutation

Der aktuelle Parent-Save-Pfad ruft nach der Mutation innerhalb derselben
Mandanten-Transaktion den neuen Shared-Contact-Hook auf. Diesen Call auch
fuer den Widerrufspfad verwenden (Widerruf ueber denselben Save-Zustandswechsel
wird bereits erfasst):

```php
app(BexioContactSyncService::class)->rememberContact($actor, $tenant, (int) $contact->id);
```

Der Hook selektiert frisch aus SQL nur nicht archivierte Mitglieder desselben
Mandanten mit `billing_recipient_mode=representative`, deren nominierte
Vertreterzeile zu diesem Kontakt gehoert. Mandant UND Mitglied werden im
EXISTS gegen die Vertreterzeile korreliert; gecachte Relations zaehlen nicht.
Die Auswahl ist auf 500 Mitglieder begrenzt (501 als Ueberlauf-Nachweis),
darueber HTTP422 ohne Teilqueue. Mandantensperre, Mitgliedssperren und Arbeit
liegen in derselben Transaktion.
Er verwendet normale interne `SyncWorkService`-Arbeit, keine Provider-HTTPs,
keinen neuen Queue-/Schedulermechanismus und keine Aktivierung von Schreibflags.
Bei deaktiviertem Feature/Kontaktsync bleibt er ohne Queueeffekt.

Damit werden GETEILTE Kontakte nachgefuehrt, auch wenn die konkret bearbeitete
Vertreterzeile nicht selbst nominiert ist und nur ein Geschwister diese Adresse
nominiert hat. `rememberRecipient($actor,$tenant,$repId)` bleibt als begrenzte
Alternative fuer gezielt zeilenbezogene Aufrufer verfuegbar; Shared-Contact-
Mutationen duerfen nicht nur diese Alternative nutzen.

Relationstyp-Deaktivierung wird durch frische Identity, Invoice-Version und
Prepared-Pruefung fail closed erfasst. Auf Wunsch des Parents derzeit KEIN
proaktives Queueing fuer Lookup-/Relationstyp-Edits. Reine Lookupbeschriftungs-
oder Auswahloptionsaenderungen verwerfen nicht unnoetig Kontaktarbeit.

Standard-Mitgliedsmutation: kanonische Nominierung vor dem bestehenden
`remember()` anwenden und vorherige kanonische Felder im Before-Snapshot
mitfuehren. Der Parent-Service `save` und `acceptRegistration` rufen den
vorhandenen internen Remember-Pfad bereits auf.

Die einmalige Migration darf diesen Hook NICHT aufrufen oder direkt
Providerarbeit aufzeichnen. Nach Migration/Aktivierung erforderlichen
Kontaktabgleich explizit im freigegebenen Workflow pruefen, insbesondere wenn
die kanonische Zustelladresse vom bisherigen Providerkontakt abweicht.

### DE/EN-Key durch Parent

Bereits verwendet: `billing_recipients.migration_required`.
Der Parent hat den zusaetzlichen Key inzwischen in beiden Katalogen ergaenzt:

- `billing_recipients.provider_contact_mapping_forbidden`
- DE: `Die gesetzliche Vertretung ist eine Zustelladresse. Der Bexio-Kontakt bleibt dem Mitglied zugeordnet.`
- EN: `The legal representative is a delivery recipient. The Bexio contact remains assigned to the member.`

Die Sprachdateien wurden nicht in diesem Auftrag bearbeitet. Beide Adapter-
Ablehnungen werden in der neuen Suite mit den echten DE/EN-Katalogen geprueft.

## Kampagnen: separates Freigabegate

Review von `MemberCampaignService`, `CampaignOperations`, `CampaignContact`,
`CampaignMailQueue` und der Kampagnenliste: `email()` und die Listenprojektion
verwenden weiterhin `billingRecipient.email_field` mit Legacy-Mutter-/Vater-
oder eigener E-Mail. Kampagnen-Baseline/Fingerprints binden keine kanonische
Rechnungsnominierung. Die bisherige Guardianpruefung und manuelle
CampaignContact-Freigabe sind eigenstaendige Kanal-/Kontaktentscheidungen.

Diese Dateien wurden bewusst NICHT umgestellt. Eine BillingChoice ist weder
Marketingopt-in noch eine bestaetigte Kampagnen-Kanalnominierung. Kein
automatisches Kopieren kanonischer Adressen in Kampagnen, kein pauschales
Ersetzen der Legacy-`email()`-Methode und kein Vergeben von Kampagnenrechten.

Aktuell gibt es dort keinen dedizierten Finanzkampagnen-Kind; die sichtbaren
Kinds sind `member_update`, `acknowledgement`, `event`, `sponsor`. Die
vorhandenen Pilot-/Testempfaengergates bleiben bestehen. Falls diese Wege fuer
Rechnungs-/Finanzinhalte verwendet werden sollen, ist vor Freigabe ein
separater, vom Kampagnen-Owner umzusetzender Gate noetig: bei aktivem
kanonischem Rechnungsmodell keine Finanzzustellung an eine lediglich aus
Legacy-Feldern abgeleitete oder von der aktuellen Rechnungsidentitaet
abweichende Adresse. Ohne ausdruecklich freigegebene, versionsgebundene
Finanz-Kanalnominierung fail closed; NICHT still auf die kanonische Adresse
umschalten. Dieses Gate ist hier nur ausgewiesen, nicht implementiert.

Der neue Adaptertest charakterisiert diese Trennung: eine kanonische
Kontaktmutation aendert die Finanzidentitaet, nicht die Kampagnenadresse;
der Finanzhook legt ausschliesslich `member_contact`-Arbeit an.

## Rechnungsbenachrichtigungen: separates Review

`App\ClubUnio\Mobile\InvoiceNotifications::confirmed()` versendet keinen Rechnungsbeleg
an eine E-Mail. Es erzeugt nach frischem, angewandtem Providercheck und
passendem lokalen Bexio-Saldo einen idempotenten Inbox-/optionalen Pushhinweis.
Die Empfaenger stammen aus genehmigten Account-/Mitgliedslinks und werden
erneut mit `ParentAccessPolicy`-Recht `billing`, `represented(..., 'billing')`
und `MobileAccess::invoice()` geprueft. Kein Zugriff auf Legacy-Eltern-E-Mails
oder die kanonische Zustellnominierung in dieser Klasse.

Damit sind Hinweisempfaenger derzeit NICHT auf den nominierten
Rechnungsempfaenger reduziert. Das bleibt bewusst eine Rechnungszugriffs-
Entscheidung, nicht dieselbe Sache wie Bexio-Zustellung: Nominierung verleiht
keinem Vertreter Login, Rechnungsleserecht oder Pushfreigabe. Umgekehrt darf
ein berechtigter Rechnungsleser nicht als Rechnungs-/Marketing-Zustelladresse
interpretiert werden. Soll der Hinweis fachlich nur an den nominierten Kontakt
gehen, ist eine gesonderte Policyentscheidung und Abnahme beim Notification-
Owner erforderlich; keine automatische Ausweitung durch diesen Adapter.

Hier nur Quellreview, keine Laufzeit-/Pushabnahme und keine Aenderung der
Notification-Klasse. Die eigentliche Rechnungszustellung bleibt an die
frisch validierte Bexio-Rechnungsempfaengeridentitaet gebunden.

## Dateiliste

- `app/ClubUnio/Services/BexioBillingRecipientService.php`
- `app/ClubUnio/Services/BexioContactPayload.php`
- `app/ClubUnio/Services/BexioContactSyncService.php`
- Neu: `tests/Feature/BexioCanonicalBillingRecipientTest.php`
- Neu: `deploy/CLUBUNIO-BEXIO-CANONICAL-BILLING.md`

Keine Bearbeitung von MemberService, RepresentativeService, UI, Migrationen,
Dart, Providern, globalen Katalogen oder bestehenden Testdateien.

## Tests und Grenzen

Gezielter lokaler Lauf:

```powershell
php vendor/phpunit/phpunit/phpunit tests/Feature/BexioCanonicalBillingRecipientTest.php tests/Unit/BexioContactPayloadTest.php tests/Feature/BexioContactSyncTest.php
```

Ergebnis: 59 Tests, 390 Assertions gruen. 27 neue Adaptertests gegen den echten
Parent-Service plus die 32 bisherigen Payload-/Sync-Tests. DE/EN-Adapterfehler
geprueft; `php tools/check-translations.php` mit 3075 Schluesseln/0 offenen
Literaltexten gruen. Keine globalen Kataloge durch diesen Auftrag erzeugt.

Erweiterter Integrationslauf zusaetzlich mit
`tests/Feature/MemberBillingRecipientTest.php` und
`tests/Feature/LegacyBillingRecipientMigrationTest.php`: 100 Tests,
637 Assertions gruen. Diese Parent-Testdateien wurden nur ausgefuehrt,
nicht bearbeitet. PHP-Syntax/Pint nur fuer die drei eigenen Adapter und
die neue Testdatei geprueft; kein appweiter Lint.

Die neue Suite verwendet den echten Parent-MemberBillingRecipientService und
isolierte SQLite-In-Memory-Tabellen. Kein echter DB-Zugang, keine HTTPs,
Mails, Queuezustellungen oder Provider-Operationen. Die bisherigen Payload-
und Sync-Tests bilden den Flag-off-Vertrag mit kleinen SQL-Fixtures ab.

Geprueft: Legacy-Tiny-Schema ohne neue Spalten/Tabellen, Mandantengate,
Mitglieds-Kontaktinhaber, kanonische Zustelldaten, ungepruefte Legacy-
Nominierung, Minderjaehrigen-Self-Verweigerung, frische Kontaktmutation,
Approval/Legalitaet/Geltung, fremde Kontakte/Mitglieder, Tagesablauf ohne
Zeilenmutation, Shared-Contact-/Geschwisterauswahl, Grenze501 ohne Teilqueue,
interne Hook-Arbeit mit Transaktionsrollback, Prepared-
Operation-Superseding vor Providerzugriff, fehlende Mitgliedskontakt-ID,
Pending-Sync-Sperre, Verbot fremder Bexio-Kontaktzuordnung, unveraenderte
bestehende Rechnung und echte integrierte Invoice-Snapshot-/Stale-Trial-Pruefung.

Offen: komplette Parent-Save/Revoke-/Shared-Contact-Ende-zu-Ende-Abnahme sowie
native PostgreSQL-/Provider-/Browserabnahme und das separate Finanzkampagnen-
Gate. Kein Nachweis paralleler Providerwrites
oder Freigabe fuer Migration/Deployment/externe Sendungen durch diesen Auftrag.

## DEV-Aktivierung: Betriebsreview

Die neue Benutzerfreigabe erlaubt Main die DEV-Auslieferung und Peirce die
koordinierte einmalige Bestandsanwendung. Dieser Review fuehrt selbst KEINE
Liveabfrage, Migration, Konfigurationsaenderung oder Provideraktion aus.
Nur DEV/Mandant4; keine Ableitung fuer Stage/PROD oder allgemeine Zustellungen.

- Erst additive DDL und freigegebenen, frischen Legacy-Plan vollstaendig anwenden;
  danach `clubunio-representatives.enabled=true` und Mandantenliste `[4]`
  durch Main aktivieren. Konfigurationscache/Workerprozess muessen denselben
  neuen Code und Konfigurationsstand sehen. Kein blosses In-Process-Flag reicht.
- Nicht aufgeloeste `review`-Ledger bleiben `legacy`. Finanz-`identity()`,
  `invoiceSnapshot()` und Kontaktpayload verwerfen sie bei aktivem Flag;
  kein Rueckfall auf alte Elternfelder. Das ist beabsichtigte Nichtverfuegbarkeit,
  keine erfolgreiche Zustellmigration. Korrektur nur durch explizite Nominierung.
- DDL, direkte Bestandsanwendung und Flagwechsel erzeugen KEINE Kontaktarbeit.
  `runOne()` waehlt nur bereits vorhandene `pending/member_contact`-Arbeit.
  Normale spaetere Member-/Vertretermutationen bleiben hinter bestehenden Hooks.
- Alte Prepared-/Pending-Projektionen werden unter neuer kanonischer Projektion
  verworfen. Der Migrationspfad erzeugt dafuer bewusst KEINEN Ersatzauftrag.
  `writing`/`uncertain` werden davor mit Provider-GET reconciled; ein schon
  laufender HTTP-Write ist durch Flagwechsel nicht rueckholbar. Bestehende
  Sandboxworker koennen unabhaengig von diesem Smoke externe Arbeit ausfuehren.
  Main muss deshalb vorher laufende/geleaste Arbeit und fremde Workerprozesse
  inventarisieren und einen kontrollierten Stillstands-/Abgleichpunkt herstellen.

**Separates Zustellgate:** Eine gueltige lokale Nominierung beweist NICHT, dass
der bereits vorhandene Bexio-Mitgliedskontakt den neuen Zustellnamen/die neue
Mailadresse traegt. `resolve()` validiert lokal und sperrt offene Kontaktarbeit,
fordert aber keinen akzeptierten aktuellen kanonischen Remote-Projektionsstand.
Der Invoice-Payload uebergibt weiterhin nur dessen Mitglieds-`contact_id`.
Ohne gesonderten kontrolliert freigegebenen Kontaktsync/Remoteabgleich kann eine
neue Rechnung sonst einen veralteten Providerkontakt verwenden. Deshalb keine
neue externe Finanzzustellung nur wegen Apply/Flag/Smoke freigeben. Keine
automatische Backfillqueue oder Provideranfrage durch die Migration einfuehren;
Main entscheidet einen gesonderten Sync und dessen Abnahme. Historische
Rechnungen bleiben unveraendert, Marketing-/Kampagnengate bleibt separat offen.

Die Fail-closed-Aussage gilt fuer neue kanonische Identitaets-/Preview-/Transfer-
und Kontaktpayloadpfade, NICHT als globale Sperre aller Finanzoperationen.
`BexioInvoiceActionService`/`BexioFinancialActionService` arbeiten bei bereits
akzeptierten Sandboxbelegen mit deren gespeicherter Dispatch-/Kontaktbindung;
sie validieren dabei nicht erneut die heutige kanonische Nominierung. Status,
Issue/Cancel und Buchungsabgleich historischer Belege sind deshalb separat zu
inventarisieren, nicht durch einen erfolgreichen Review-Blocktest abgedeckt.
Diese fremden Finanzaktionsdateien bleiben unveraendert; keine neue Zustell-
oder Zahlungsfreigabe daraus ableiten.

## Lesender Aktivierungs-Smoke

Neu: `deploy/check-representative-billing-activation.php`. Main kann die
gepruefte Datei separat auf DEV ausfuehren, nachdem Peirce Apply und Main
Aktivierung bestaetigt haben, etwa aus einem geprueften privaten Artefakt:

```sh
php /root/check-representative-billing-activation.php /var/www/svs-laravel/releases/20261128-clubunio-bexio-members-v1
```

Kein Lauf durch diesen Agenten. Festes Ziel `https://dev.clubunio.ch`,
`pgsql/clubunio_dev`, Laufzeitschema `clubunio`, Mandant4. Keine generischen
Ziel-/Mandanten-/Flag-Overrides. Verwendet den vorhandenen Runtime-DB-Endpunkt
(gegebenenfalls PgBouncer), keine umgeschriebenen Credentials/Hosteinstellungen.
Vor Provider-Boot sind andere Treiber gesperrt; jede erlaubte Verbindung startet
eine PostgreSQL-`REPEATABLE READ READ ONLY`-Transaktion. Nur SELECT im
Anwendungspfad, lokale Statement-/Locktimeouts, Rollback auch bei Fehlern;
keine persistenten oder fremden DB-Settings, kein `FOR UPDATE`. Laravel-HTTP
wird verweigert, Mail/Queue/Notifications und Events abgefangen, Cache/Session
nur im Prozess auf Array umgestellt. Keine Worker-/Payload-/Provider-/Apply-
Methoden, keine Remotepruefung, kein Ledger-/Rechnungswrite, keine Dateiausgabe.

Prueft alle aktiven Mitglieder und den gesamten Mandantenledger (je maximal
10000, darueber Abbruch; leerer/doppelter Ledger ist Fehler). Frische kanonische
Identitaet muss Parent-Identitaet, gewaehlter Rep-ID und Invoice-Snapshot
entsprechen. Alle aktiven Legacy-Mitglieder muessen einen Reviewledger haben
und sowohl Identitaet als auch Snapshot verweigern. Manueller gueltiger
Reviewabschluss wird getrennt gezaehlt, nicht als weiterhin blockiert behandelt.
Migrierte Auswahlabweichung, ungueltiger kanonischer Empfaenger und fehlendes
Schema brechen den Erfolg ab. Archivierte Mitglieder werden nicht als aktive
Zustellziele aufgeloest; Ledgerzugehoerigkeit wird trotzdem geprueft.

Nur Aggregat-JSON, keine IDs ausser festem Mandant4, Namen, Adressen,
SQL/Bindings oder Konfiguration. Queuezaehler fuer Kontakt-/Invoicearbeit und
Prepared/Writing/Uncertain-Operationen sind eine konsistente Momentaufnahme,
kein Nachweis workerweiter Ruhe oder Parallelitaet. Exit0 = lokale Checks
bestanden (Review-Blockaden koennen dabei bewusst bestehen), Exit2 = fachlicher
Befund, Exit1 = Guard/Schema/Laufzeitfehler. `remote_contact_checked=false` und
`external_delivery_approved=false` bleiben immer ausdruecklich im Ergebnis.

Lokale Regression: Tiny-SQLite-Fixtures fuer korrekte Migration, Legacy-Review,
unvollstaendigen Apply, Auswahlabweichung, frischen Widerruf, doppelte/fehlende
Ledger, Fremdmandant und manuell aufgeloesten Review. SELECT-only-Pruefung im
Fixturelauf, keine HTTP/Mail/Queueeffekte; getrennte CLI-Guards scheitern vor
Bootstrap am nicht freigegebenen lokalen Pfad/zusaetzlichen Argumenten.
Das ist noch KEIN nativer Laufzeitnachweis auf DEV; diesen liefert erst Main
mit dem gesondert gesicherten Aggregatbeleg nach Apply/Aktivierung.

Aktueller gezielter Integrationslauf einschliesslich beider Parent-Suites und
CLI-Guardtests: **109 Tests / 746 Assertions bestanden**. Scoped Syntax/Pint und
Diff-Whitespacecheck bestanden. Keine Live-DB oder externen Dienste dabei benutzt.
Direkte Koordinationsnachricht an Main wurde durch die Chat-Tools als
Ancestor-Nachricht abgewiesen; Apply-/Worker-/Remote-Zustellgate daher im
Agentenabschluss konkret an Main/Peirce zurueckgegeben, nicht als bestaetigte
Abstimmung dargestellt.
