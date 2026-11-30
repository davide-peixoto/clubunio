# Sichere Legacy-Rechnungsempfaengermigration, 30.11.2026

## Aktueller DEV-Stand

Nach ausdruecklicher Benutzerfreigabe durch den Hauptagenten auf DEV ausgefuehrt:
020070 nach gepruefter verschluesselter Vollsicherung, 25 Vorschauseiten,
1369 eindeutige Zuordnungen, 1071 Review, kein Konflikt. Getrenntes Verify ohne
weitere Aenderungen, Vertreterfeature nur fuer Mandant4 aktiviert. Die 485
uebernommenen Elternkontakte haben kein Login und keine right_*-Berechtigung.
Stage/PROD unveraendert. [Serverbelege und verbleibende Abnahmegrenzen](CLUBUNIO-REPRESENTATIVE-BILLING.md).

## Stand und Ownership der Implementierungsphase

Eigener LegacyBillingRecipientMigrationService, Command und Tests implementiert.
Keine DDL, kein Live-/DEV-Schreibzugriff und keine Featureaktivierung. Parent
besitzt 2026_11_30_020070_representative_billing.php und beide Sprachkataloge.
Die folgenden Arrays sind nur redaktionelle Vorlagen, keine neuen Katalogdateien.
Die beiden echten billing_recipients-Kataloge wurden inzwischen gemeinsam
ergaenzt, einschliesslich lokalisierter Reviewgruende im Vorschauergebnis.
Lokaler Nachlauf: 17 Tests / 188 Assertions bestanden. Native DDL: 21/21
Negativfaelle in neuer leerer QA-Datenbank bestanden, alle synthetischen Zeilen
zurueckgerollt; kein DEV-Fachdatenzugriff oder Apply. Gemeinsamer Stand:
[Rechnungsempfaenger](CLUBUNIO-REPRESENTATIVE-BILLING.md).

Preview verlangt ALLE neuen Memberspalten und Ledger-/Vertreter-/Kontakt-
Tabellen. Ohne geprueftes Schema fail-closed; keine eingeschraenkte Legacy-
Vorschau, die spaeter einen andersartigen Plan anwenden koennte. DEV-Preview
fruehestens durch Parent nach DDL-QA bzw. freigegebenem additivem DEV-Schema.

## Katalogvorlage DE

In lang/de/billing_recipients.php durch Parent einfuegen; bestehende Keys erhalten.

```php
'migration' => [
    'description' => 'Einmalige sichere Bestandsmigration der Rechnungsempfaenger; standardmaessig nur Vorschau',
    'invalid_input' => 'Ungueltiger Migrationsbereich oder zu viele verknuepfte Datensaetze.',
    'schema_unavailable' => 'Das vollstaendige gepruefte Schema fuer die Rechnungsempfaengermigration fehlt.',
    'unauthorized' => 'Aktuelle Geschaeftsstellenberechtigung und Mitglieder-Schreibrecht im Zielverein erforderlich.',
    'plan_changed' => 'Plan oder Quellen wurden geaendert. Neue Vorschau erstellen; nichts wurde angewandt.',
    'apply_requires_hash' => 'Anwenden erfordert den gueltigen unveraenderten Hash derselben Vorschau.',
    'failed' => 'Migration fehlgeschlagen. Referenz: :reference',
    'reason' => [
        'self' => 'Expliziter Eigenempfaenger eines volljaehrigen Mitglieds.',
        'copy_mother' => 'Eindeutige Legacy-Mutter ohne Login- oder Zugriffsrechte uebernehmen.',
        'copy_father' => 'Eindeutigen Legacy-Vater ohne Login- oder Zugriffsrechte uebernehmen.',
        'reuse_mother' => 'Eindeutig passende gesetzliche Mutter unveraendert wiederverwenden.',
        'reuse_father' => 'Eindeutig passenden gesetzlichen Vater unveraendert wiederverwenden.',
        'archived_member' => 'Archiviertes Mitglied manuell pruefen.',
        'already_canonical' => 'Kanonische Empfaengerauswahl bereits vorhanden; unveraendert lassen.',
        'inconsistent_selection' => 'Widerspruechliche Empfaengerauswahl manuell pruefen.',
        'missing_billing_recipient' => 'Expliziter aktiver Legacy-Rechnungsempfaenger fehlt.',
        'invalid_email_field' => 'Die Legacy-Auswahl hat keine unterstuetzte explizite E-Mail-Quelle.',
        'missing_name' => 'Ein eindeutiger gueltiger Empfaengername fehlt.',
        'invalid_email' => 'Eine gueltige E-Mail-Adresse des expliziten Empfaengers fehlt.',
        'invalid_birth_date' => 'Volljaehrigkeit ist anhand des Geburtsdatums nicht sicher belegbar.',
        'minor_self' => 'Eigenempfaenger bei Minderjaehrigen manuell pruefen; nicht auf Eltern umstellen.',
        'ambiguous_legacy_parents' => 'Gleichnamige Legacy-Eltern lassen keine eindeutige Zuordnung zu.',
        'missing_relation_type' => 'Aktiver passender Mutter-/Vater-Beziehungstyp fehlt.',
        'ambiguous_relation_type' => 'Der passende Beziehungstyp ist nicht eindeutig.',
        'invalid_representative_reference' => 'Kontakt- oder Beziehungstypreferenz ist nicht sicher zuordenbar.',
        'representative_conflict' => 'Bestehende Vertretung stimmt nicht eindeutig mit der Legacy-Auswahl ueberein.',
        'ambiguous_representatives' => 'Mehrere Vertretungen passen zur selben Elternrolle; manuell pruefen.',
        'relation_conflict' => 'Dieselbe Kontaktidentitaet ist einer anderen Eltern-/Vertreterrolle zugeordnet.',
        'invalid_mobile' => 'Die zu kopierende Telefonnummer ist ungueltig.',
        'ledger_source_changed' => 'Quelle wurde nach dem einmaligen Migrationsnachweis geaendert; nicht erneut migrieren.',
        'ledger_canonical_changed' => 'Kanonische Auswahl oder uebernommene Vertretung wurde geaendert; manuell pruefen.',
    ],
],
```

## Katalogvorlage EN

In lang/en/billing_recipients.php durch Parent einfuegen; bestehende Keys erhalten.

```php
'migration' => [
    'description' => 'One-time safe migration of legacy invoice recipients; preview by default',
    'invalid_input' => 'Invalid migration scope or too many related records.',
    'schema_unavailable' => 'The complete reviewed invoice recipient migration schema is unavailable.',
    'unauthorized' => 'Current office authority and member update permission in the target club are required.',
    'plan_changed' => 'The plan or its sources changed. Create a new preview; nothing was applied.',
    'apply_requires_hash' => 'Applying requires the valid unchanged hash of the same preview.',
    'failed' => 'Migration failed. Reference: :reference',
    'reason' => [
        'self' => 'Explicit self recipient for an adult member.',
        'copy_mother' => 'Copy the unambiguous legacy mother without login or access rights.',
        'copy_father' => 'Copy the unambiguous legacy father without login or access rights.',
        'reuse_mother' => 'Reuse the uniquely matching legal mother without changes.',
        'reuse_father' => 'Reuse the uniquely matching legal father without changes.',
        'archived_member' => 'Review the archived member manually.',
        'already_canonical' => 'A canonical recipient selection already exists; leave it unchanged.',
        'inconsistent_selection' => 'Review the inconsistent recipient selection manually.',
        'missing_billing_recipient' => 'An explicit active legacy invoice recipient is missing.',
        'invalid_email_field' => 'The legacy selection has no supported explicit email source.',
        'missing_name' => 'An unambiguous valid recipient name is missing.',
        'invalid_email' => 'A valid email address for the explicit recipient is missing.',
        'invalid_birth_date' => 'Adulthood cannot be safely established from the birth date.',
        'minor_self' => 'Review a minor\'s self recipient manually; do not switch to a parent.',
        'ambiguous_legacy_parents' => 'Identically named legacy parents prevent an unambiguous match.',
        'missing_relation_type' => 'The matching active mother/father relationship type is missing.',
        'ambiguous_relation_type' => 'The matching relationship type is ambiguous.',
        'invalid_representative_reference' => 'The contact or relationship reference cannot be safely resolved.',
        'representative_conflict' => 'The existing representative does not unambiguously match the legacy selection.',
        'ambiguous_representatives' => 'Multiple representatives match the same parent role; review manually.',
        'relation_conflict' => 'The same contact identity is assigned to a different parent/representative role.',
        'invalid_mobile' => 'The phone number to be copied is invalid.',
        'ledger_source_changed' => 'The source changed after the one-time migration record; do not migrate again.',
        'ledger_canonical_changed' => 'The canonical selection or copied representative changed; review manually.',
    ],
],
```

## Schnittstelle

```php
$service->preview($actor, $tenant, afterId: 0, limit: 100);
$service->apply($actor, $tenant, $planHash, afterId: 0, limit: 100);
```

```text
php artisan clubunio:legacy-billing-recipients <tenant-id> <account-id> --after=0 --limit=100
php artisan clubunio:legacy-billing-recipients <tenant-id> <account-id> --after=0 --limit=100 --apply --plan-hash=<64-hex>
```

Standard ausschliesslich Preview. Keine echten Befehle gegen Live-/DEV-Daten
hier ausgefuehrt. Actor muss persoenliches aktives Office-/Adminkonto mit
members.update im exakt angegebenen Tenant sein; Profil-/Trainer-/API-only-
Konten reichen nicht. Beide Wege pruefen frisch, ohne alten POST-Renderkontext.
Apply sperrt Tenant, Mitgliedszeilen und relevante Quellen; Account/Membership
werden auch innerhalb der Transaktion nochmals frisch und gesperrt geprueft.

## Migrationsregeln

- Ausschliesslich BillingRecipient.email_field entscheidet. Anzeigename,
  Reihenfolge und eine allein passende E-Mail sind keine Autoritaetsquelle.
- email: Name, gueltige E-Mail und belegte Volljaehrigkeit erforderlich.
  Minderjaehrige erhalten minor_self-Review, niemals automatischen Elternersatz.
  Fehlendes/ungueltiges/kuenftiges Geburtsdatum bleibt Review.
- mother_email/father_email: exakter zugehoeriger Legacy-Name plus gueltige
  E-Mail. Vergleich nur konservativ Gross-/Kleinschreibung/Leerraum, keine
  unscharfe Suche, Transliteration oder Ableitung aus der Familienmailbox.
- Eindeutig passende aktuelle approved/is_legal-Vertretung mit passendem
  Mutter-/Vater-Typ kann unveraendert wiederverwendet werden. Bestandsperson,
  Login, Rechte, Revisionen und Kontaktwerte werden nicht veraendert.
- Mehrdeutige, widerspruechliche, pending/revoked, abgelaufene, fremdmandantige
  oder bereits kanonisch nominierte Datensaetze bleiben Review.
- Fehlt die eindeutige ausgewaehlte Mutter/der Vater, werden ein neuer eigener
  Kontakt und approved/is_legal-Vertretung durch den autorisierten Actor
  erzeugt. login_email=null, login_enabled=false, ALLE im Schema vorhandenen
  right_*-Spalten explizit false, auch zukuenftige Spalten mit anderem Default.
- Der ANDERE Legacy-Elternteil wird nicht kopiert oder als gesetzlich
  freigegeben. Das rohe Elternfeld allein belegt keine aktuelle Legalstellung.
  Eine spaetere Erweiterung benoetigt ausdrueckliche Freigabe und eigenes
  rollenbezogenes Ledgerdetail mit contact_id/representative_id/source_hash;
  kein stilles Erweitern des bereits gebundenen Billingplans.
- Mutter-/Vaterfelder, bisherige billing_recipient_id, Bexio-IDs, Rechnungen
  und Snapshots bleiben unveraendert. Nur die drei neuen kanonischen
  Memberspalten werden bei erfolgreicher Nominierung aktualisiert.
- Direkte lokale Query-Builder-Writes umgehen absichtlich RepresentativeService-
  Freigabe/Login-Synchronisation und Member-/Kontakt-Save-Observer. Kein
  ParentAccess.synchronize, kein Loginlink, keine Mail/Push-/Queue-/SyncWork-
  Erzeugung und kein externer Aufruf. Ledger/Audit enthalten nur Metadaten/IDs.

## Planhash, Ledger und Konflikte

Preview ist auf 1..100 Mitglieder nach after_id begrenzt. Zugehoerige Vertreter
und Typen sind zusaetzlich hart begrenzt, niemals fuer eine scheinbar eindeutige
Entscheidung abgeschnitten. Ausgabe: IDs, Counts, Aktions-/Reason-Codes und
HMAC-SHA256-Hashes, keine Namen, E-Mails, Telefonnummern oder Bexio-IDs.
Die lokale APP_KEY muss vorhanden sein; der HMAC vermeidet ungeschuetzte
E-Mail-/Namens-Dictionaryhashes. Schluesselrotation invalidiert alte Planhashes
und fuehrt beim Nachweisabgleich zu Konflikt/Review, nicht zur Neumigration.
Keine PII oder Keys im allgemeinen Logger.

Apply rekonstruiert den Plan unter Sperren. Hash bindet Tenant, Actor,
Cursor/Limit, Evaluierungstag, Mitgliederumfang, Entscheidungen und komplette
relevante Legacy-/Vertreter-/Kontakt-/Typquellen. Aenderung oder Tageswechsel
verwirft den Batch atomar vor Commit. next_after_id/has_more erlauben bewusst
kontrollierte Folgepraeviews; kein automatischer Gesamt-/Live-Lauf.

Pro Mitglied entsteht einmalig ein unveraenderter Ledger, state=migrated oder
review. Originalplan-Replay schreibt weder Kontakte noch Ledger/Audit erneut.
Nur eigene erwartete Migrationsaenderungen werden zur Replaypruefung
rekonstruiert; kopierte Vertreter werden separat gegen die erwarteten Werte,
Flags, Revisionen und Approver-/Zeitprovenienz geprueft.

Nachtraeglich geaenderte Quellen, kanonische Auswahl, Rechte oder Kontakte
werden als ledger_source_changed/ledger_canonical_changed gemeldet. Kein
erneutes Migrieren, keine Aenderung des urspruenglichen Nachweises. Auch
review-Ledger sind fuer diesen Einmallauf terminal; spaetere Korrekturen
benoetigen die explizite kanonische Officeauswahl, keinen Migrations-Replay.

CLI: Erfolg/Preview Exitcode 0, aktuelle Ledgerkonflikte oder verweigerter
Zugriff 1, ungueltiger Bereich/fehlender bzw. veralteter Planhash 2. Unerwartete
Fehler nur mit Referenz, internen Tenant-/Account-IDs und Exceptionklasse
loggen; keine Rohmeldung/SQL-Payload. Ganze Schreibtransaktion rollt zurueck.

## Ausgefuehrte Tests

php vendor/bin/phpunit tests/Feature/LegacyBillingRecipientMigrationTest.php
--do-not-cache-result: finaler Nachlauf 17 Tests / 188 Assertions bestanden,
einschliesslich finaler Tageswechsel-Endkontrolle im Service.
PHP-Lint fuer Service, Command und Tests bestanden. Allgemeiner
php tools/check-translations.php gruen (3075 JSON-Schluessel plus vorhandene
PHP-Gruppen); neue Migrationsdiagnosen separat durch Parent uebernehmen.
Die sieben Basisdiagnosen sind inzwischen in beiden Parent-Katalogen gelesen.
Das reason-Unterarray mit den 24 stabilen Codes steht oben vollstaendig DE/EN
bereit und ist im gelesenen Katalogstand noch nicht uebernommen.

Alle Fixtures in angehaengter SQLite-:memory:-Datenbank. Keine Migration oder
Produktiv-/DEV-Abfrage. Preview ohne Writes, explizite Mutter/Vater/Self-
Auswahl, minor_self, Geburtstagsgrenze, ungueltige/mehrdeutige Quellen,
Rechte-/Loginerhalt, zusaetzliche right_future-Spalte default=true wird false,
Mandanten-/Rollen-/Renderkontextgrenzen, HMAC-Actor/Tag/Scope-Bindung,
Originalplan-Replay, Quell-/Rechteaenderungen, immutable Reviewledger,
kuenstlicher Ledger-Schreibfehler mit komplettem Rollback und sanitisiertem
CLI-Logging. Historische Rechnungen/Bexio-IDs/Parentfelder unveraendert;
Http/Mail/Notification/Queue/SyncWork bleiben leer. Vertreterflag bleibt aus.

Offen: native PostgreSQL-FK-/Lock-/Parallelabnahme durch Parent nach dessen
DDL-QA sowie redaktionelle Uebernahme/Pruefung des DE/EN-reason-Unterarrays.
Keine Vollstaendigkeits-/Live-Abnahme und keine Aktivierung behauptet.

## Eigene Dateiliste

- app/ClubUnio/Services/LegacyBillingRecipientMigrationService.php
- app/Console/Commands/LegacyBillingRecipientMigrationCommand.php
- tests/Feature/LegacyBillingRecipientMigrationTest.php
- deploy/CLUBUNIO-LEGACY-BILLING-RECIPIENT-MIGRATION-20261130.md

Keine DDL, Modelle, bestehenden Fachservices, Routes, Provider oder gemeinsamen
Kataloge durch diesen Auftrag editiert. Rollback von Bestandsdaten nur nach
separater Freigabe, unter Erhalt des einmaligen Ledgers; kein automatisches
Loeschen neu erzeugter Kontakte/Vertreter.
