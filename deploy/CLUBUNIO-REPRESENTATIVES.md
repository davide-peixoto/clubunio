# Vertretungen: Grundpaket 2+3

## Folgepaket Rechnungsempfaenger

Die Benutzerentscheidung ist inzwischen gefallen: ausdruecklicher Dropdown aus
gesetzlichen Vertretungen, Erwachsene/Firmen alternativ selbst. Lokal in Wizard,
Mitgliedsmaske, Anmeldung und Annahme umgesetzt und inzwischen auf DEV fuer
Mandant4 aktiviert. Gesicherte Bestandsmigration: 1369 uebernommen, 1071 Review;
keine erratenen Kontakte oder Loginrechte. Vier Adapter gezielt zusammengefuehrt.
Stage/PROD unveraendert; persoenlicher Login, native Signatur-Endstrecke und
neuer App-Build bleiben separat abzunehmen. Nachweise im folgenden Vertrag;
die nachstehenden Implementierungs-/Preflightabschnitte sind historisch.
[Aktueller Vertrag und Migrationsabnahme](CLUBUNIO-REPRESENTATIVE-BILLING.md).

Stand: 30.11.2026. Lokale Implementierung, kein Release durch diesen Agenten.
Keine Git-Aktionen, Live-Migration, externen Sendungen oder Stage-/PROD-Eingriffe.
Gesamtintegration und DEV-Abnahme liegen beim Hauptagenten.

## Historischer DEV-Preflight: Vier Adapter zurueckgestellt

Laut Hauptagent sind folgende Dateien ausdruecklich **DEFERRED** vom aktuellen
DEV-Release. Der vollstaendige lokale Quellstand bleibt erhalten; dies ist keine
Anweisung, lokale Weiterentwicklungen zu entfernen oder blind nach DEV zu kopieren.

| Lokaler Adapter | Zu erhaltende DEV-Variante / Merge-Gate |
| --- | --- |
| `Mobile/MobileAccess.php` | DEV hat Admin-only-Rechnungsgates; lokaler neuerer `canViewAllInvoices`-Vertrag nicht pauschal promoten. |
| `Mobile/MobileInvoiceController.php` | Gleiches Rechnungs-Gate gezielt mit der DEV-Baseline abgleichen; keine unbeabsichtigte Rechteerweiterung. |
| `Mobile/MobileMemberData.php` | Dossier-/Rechnungsflags und neuerer Leserechtevertrag brauchen zielgerichteten Variantenmerge. |
| `Mobile/MobilePublicIntake.php` | Aeltere DEV-AAD-/Identitaetsguards erhalten; Vertreterfelder nicht durch Austausch der gesamten Datei uebernehmen. |

Vertreterfeature bleibt fuer DEV **false als Betriebsgate**. Keine Aktivierung
aus erfolgreichen lokalen Tests, DDL-QA oder EXPLAIN ableiten. Vor einer spaeteren
Freigabe sind Rechnungsempfaengernominierung und gepruefte Bestandsuebernahme,
Signaturabnahme und gezielter Vier-Dateien-Variantenmerge gemeinsam abzuschliessen.
Lokaler Abschluss: RepresentativesTest mit **43 Tests / 270 Assertions** gruen,
einschliesslich Feld-/Intake- und Signaturfaellen. Kein eigener Git-/Release-/
Servereingriff, keine Live- oder DEV-Aktivierung.

## Aktivierung und Migration

- Migration `2026_11_30_020010_member_representatives.php` liefert `sql(): string`
  ohne PDO, Umgebungsabfragen oder DML-Bindings beim SQL-Abruf. Kein SchemaBuilder.
  `up()` hat die vorhandenen CLI-/Ziel-/PostgreSQL-Guards und ruft `unprepared()`.
- Drei neue Tabellen: `canonical_contacts`, `member_representatives`,
  `representative_relation_types`. Additive `representative_id` an bestehenden
  `account_member_links`. Keine Loeschung oder Umschreibung von mother/father.
- Composite-FKs fuer Mitglied, Anmeldung, Kontakt, Beziehung und genehmigendes
  Mandantenkonto. Der Link-FK enthaelt Mandant, Kind UND Vertreterreferenz.
- Initiale Lookups je bestehendem Mandanten: Mutter, Vater, Grossmutter,
  Grossvater, Pflegefamilie, Organisation/Heim, weitere berechtigte Kontaktperson.
  Beide Bezeichnungen liegen getrennt in `name_de` / `name_en`; unbekannte
  Locale oder leere Variante verwendet `name_de`, niemals ersetzte Freitexte.
- Default deaktiviert. Aktivierung braucht BEIDE Parameter:
  `CLUBUNIO_REPRESENTATIVES_ENABLED=true` und eine explizite kommagetrennte
  `CLUBUNIO_REPRESENTATIVES_TENANT_IDS`-Liste. Leere Liste aktiviert keinen Verein.
  Login-Automatik benoetigt zusaetzlich den bestehenden ParentAccess-Schalter.
- Owner-DDL, Schemaumschreibung clubora -> Ziel und minimale Runtime-Rechte
  inklusive Sequenzen durch Hauptagenten. Vor Aktivierung separat sichern und
  native PostgreSQL-Constraints/Scopes abnehmen. Keine automatische Live-Ausfuehrung.
- Neue Mandanten nach dieser Migration erhalten keine stillen Default-Inserts:
  Beziehungen explizit ueber `RepresentativeService::saveRelation()` einrichten.

## Fachvertrag

Kanonischer Kontakt ist entweder Person oder Organisation mit BENANNTER Person.
Kontaktdaten und persoenliche Login-Adresse sind getrennt. Personen verwenden
ihre eigene Kontaktadresse; bei Organisationen darf die Login-Adresse nicht die
Organisations-Kontaktadresse sein. Ein gemeinsames Organisationskonto ist kein Grant.

Eine Kindbeziehung besitzt `is_legal`, fuenf unabhaengige `right_*`-Werte,
`valid_from` / `valid_until` (inklusive), `login_enabled`, state, Revision und Audit.
Revisionsgepruefte Aenderungen sperren zuerst Mandant, dann Mitglied/Beziehung.
Audit protokolliert Grant und Kontaktrevision, kopiert keine Kontakt-PII ins Log.
Widerruf ist fuer diesen Grant terminal; Notfallsperre ist auch bei der letzten
gesetzlichen Vertretung ueber `login_enabled=false` moeglich. Die letzte aktuell
gueltige gesetzliche Vertretung eines Minderjaehrigen darf nicht entfernt werden.

Die U18-Regel gilt bei optierten Mandanten in `RegistrationDataService::persist()`
fuer oeffentliches Formular, Backend, Mobile- und Private-API sowie in
`MemberService` fuer direkte Mitgliedermutationen und Annahmen. Erwachsene brauchen
keine Vertretung. Legacy-Eingaben bleiben kompatibel: mindestens EIN benannter
Mutter-/Vaterkontakt gilt im bisherigen Formularvertrag als gesetzliche Vertretung;
nicht beide erforderlich. Explizites `representatives=[]` umgeht die Regel nicht.
Bei bereits kanonisch gepflegtem Mitglied gibt es keinen Rueckfall auf Legacy-Felder.

Intake akzeptiert nur Kontakt-/Beziehungsdaten, keine Rechte, Freigabe, IDs oder
Reviewfelder. Die Daten bleiben verschluesselt in `applicant_encrypted`. Erst
`RegistrationParentService` in der Annahmetransaktion erzeugt genehmigte Vertreter.
Annahme vergibt vorsichtig nur `right_view`; weitere Rechte setzt die berechtigte
Geschaeftsstelle explizit. Keine Freigabe aus pending-Anmeldungen oder Benutzernamen.

Bestehender unabhaengiger OIDC-/E-Mail-Challenge-Nachweis wird beim verifizierten
Login, bei Kontaktgenehmigung und bei Annahme mit der bestehenden
`ParentAccessService` synchronisiert. Keine zweite manuelle Loginfreigabe noetig.
OIDC-Signatur, Issuer und Subjectbindung bleiben Aufgabe des unveraenderten
Loginvertrags; MFA/Keycloak wurden von diesem Paket nicht bearbeitet.

Bei mehr als einem aktiven persoenlichen Konto mit gleichem verifiziertem E-Mail-
Nachweis oder mehreren genehmigten Vertretern desselben Kindes mit derselben
Login-Adresse gilt fail-closed, auch fuer bereits angelegte Links. Nachweisentzug,
Kontaktwechsel, Ablauf, Sperre, inaktive Mitgliedschaft und Widerruf wirken frisch.
Am 18. Geburtstag endet die Automatik ohne konkrete bestehende Erwachsenenfreigabe.

Manuell genehmigte Legacy-Links bleiben erhalten und werden nicht global
umgestellt. Erst bewusste kanonische Pflege eines Kindes markiert seine alten
UNGEPRUEFTEN automatischen Links als kanonisch und bindet passende Links neu.
Markierung ist auditiert und verhindert Wiedereroeffnung durch Feature-Rollback.
Vorhandene Widerrufe, Pruefentscheidungen, Rollen und Portalsperren bleiben bestehen.
Familienrabatte und Familienmitgliedschaften sind unveraendert und unabhaengig.

## Rechte und Integration

Es gibt KEINE zweite Berechtigungsengine. `ParentAccessPolicy` ist der gemeinsame
SQL-/Objektvertrag. `representativeQuery()` dient derselben Policy und Synchronisation.

```php
$access->represented($actor, $tenant, false, 'documents');
$access->visibleMembers($actor, $tenant, 'view');
$policy->scope($query, 'link_alias', 'member_alias', 'schedule');
$policy->scopePersonalLinks($query, $tenant, 'link_alias', 'billing');
$policy->effective($link, $member, 'update');
```

Gueltige Einzelrechte: `view`, `schedule`, `documents`, `billing`, `update`.
Ohne Rechtparameter gilt `legacy`: neue kanonische Vertreter brauchen ALLE fuenf
Rechte. Nicht umgestellte Module bleiben damit restriktiv statt Teilrechte zu
Vollrechten aufzuwerten. Dieser Default ist absichtlich keine globale Umschaltung.
Legacy-Links behalten ihren bisherigen Alters-/Consentvertrag.

Bereits gezielt umgestellt: Portal-Dokumentoeffnung (`documents`), persoenliche
Aenderungsantraege (`update`), mobile Mitgliederdossier-Flags und Options-/Rechnungs-
Gate (`view` / `documents` / `billing` / `update`), Rechnungs-Visibility (`billing`),
Portal-Eintritt und ParentAccess-Profilanzeige (`view`). Roster-/Office-Rechte bleiben.

Folgeintegration: bekannte verbleibende Aufrufer sind fachlich zugeordnet, nicht
pauschal auf `view` umgestellt. `legacy` bleibt nur als defensiver kompatibler
Default fuer unbekannte/zukuenftige Aufrufer, nicht als Ersatz der Integration.

| Aufrufer | Ausdruecklicher Vertrag |
| --- | --- |
| Mobile-Kontext, Mitgliederverzeichnis, Webportal, eigene Dossierkontakte/Ausweis | `view` |
| Portal-Bearbeitungsanzeige und persoenliche Aenderungsantraege | `update` |
| Teams, Einladungen, RSVP, Absenzen, Planungsstatistik und Kaderpush | `schedule` |
| Rechnungslisten, Zugriffsgate, PDF ueber InvoiceAccessService, InvoiceNotifications | `billing` |
| Private Dokumente, Serien, Dokumentmeldungen, Materialarchive/-quittungen | `documents` |
| Dokumentlisten | `documents`, auch fuer nichtgesetzliche genehmigte Kontakte |
| Unterschriften fuer Minderjaehrige | kanonisch NUR genehmigte, aktuell wirksame `is_legal`-Vertretung MIT `right_documents`; SELF und bisheriger Legacyvertrag bleiben getrennt erhalten |
| Direkte Chat-Entdeckung / persoenlicher Eintritt | frisches `view`; allgemeine Office-Kontakte bleiben richtungsgebunden |
| Teambezogene Chatkontakte, Trainer -> Vertreter, Teamchatberechtigung | frisches `schedule` ueber MobileAccess/TeamPlanning; keine Mitgliedschaft als Ersatz |
| Allgemeine Mitgliedermeldungen / gezielte Adminnotiz | `view`; Originalempfaenger- und Snapshotgrenzen bleiben |
| Sponsorenlauf: eigene Daten und bestehende Vertreteraktionen | `billing`, da finanzielle Verpflichtungen; keine neue Empfaengernominierung |
| Bankkonten, Speseninhaber, Busantragsteller, Funktionen/Systemchats, Event-Selbstcheckin | bisheriges `ownOnly=true` bzw. SELF bleibt; KEINE Ausweitung auf Vertreter |

Statische Vertragsregressionen sichern die Verdrahtung, SQL-Projektionstests
sichern das angeforderte Einzelrecht und lokale Zeilenfixtures die Policy.
Die komplette Ausfuehrung aller Fachablaeufe mit echten PostgreSQL-Zeilen ist
dadurch nicht ersetzt. Keine bestehenden Link-/Grantdatensaetze migriert.

## Web und API

- Oeffentliches Formular: eigener DE/EN-Vertretungsblock mit mehreren Kontakten,
  persoenlicher Login-Adresse, gesetzlicher Vertretung und Gueltigkeit. Browser-
  Pflicht fuer BEIDE Legacy-Eltern entfällt im neuen Formular; Server ist autoritativ.
- Backend-Anmeldung: eigener Filament-Repeater. Mitgliederdossier: eigener
  `RepresentativesRelationManager` mit Erfassung, Revision, Rechten und Widerruf.
  Verwaltung initial nur fuer persoenliche aktive Office/Admin-Konten; keine
  Selbstfreigabe oder Schreibrechte aus `members.update` allein.
- Beziehungstypen: DE/EN-Neuanlage im Dossier; `saveRelation()` erlaubt ebenfalls
  revisionsgepruefte Aenderung/Deaktivierung. Vollstaendige separate Lookupverwaltung
  und Bearbeitung deaktivierter Beziehungen in bestehenden Grants noch nicht UI-abgenommen.
- Neue UI-Texte ausschliesslich `trans('representatives.*')`; eigene PHP-Kataloge,
  keine neuen Namespace-Literale in JSON-Katalogen. Freitexte bleiben unveraendert.
- Mobile-Registrierung akzeptiert `Values.Representatives` und liefert
  `RepresentativeRelations` / `RepresentativesEnabled` in den Optionen.
- `MobileRepresentativesController`: Hauptagent hat GET/POST
  `members/{member}/representatives` und PATCH `.../{representative}` unter dem
  bestehenden persoenlichen Mobile-Middlewarevertrag registriert (lokal gelesen).
  Schreiben nutzt flache kanonische Felder und `revision=0` bei Neuanlage;
  Aktualisierung braucht die gelesene positive Revision. Reauthentifizierung erfolgt
  erneut innerhalb der Transaktion. Antworten sind privat/no-store.
- `RepresentativePrivateApi::dossier(ApiContext, memberId)` ist ein vorbereiteter
  READ-Adapter mit frischer `members:read`- und `members.view`-Pruefung. Zentrale
  Registry-/Routenanbindung dieses Adapters ist noch offen. Keine beliebige
  Vertreter-Freigabe ueber einen API-Grant fuer Mitgliederpflege allein.
- Bestehende Private-API-Anmeldemutationen nutzen wegen `RegistrationDataService::DETAILS`
  bereits das neue Intakefeld. Der Annahmeworkflow bleibt zentral berechtigt.
- Flutter-Folgeintegration: Kontakte mit gesetzlicher Vertretung/Gueltigkeit und
  separater persoenlicher Login-Adresse im bestehenden Anmeldeeditor. U18-Form-
  validierung fuer mindestens einen gueltigen gesetzlichen Vertreter; keine
  Freigabe-/Rechtefelder im Intake. Dossieraktion nur bei frischem
  `CanManageRepresentatives`, eigener Verwaltungsbildschirm mit Einzelrechten,
  Revision, Zustand, Laden/Fehler/Wiederholen. Server bleibt autoritativ.
- Eigener sitzungs-/mandanten-/mitgliedsgebundener Flutteradapter; spaete Antworten
  nach Kontextwechsel werden verworfen. Keine globalen App-/Navigation-/Transport-
  oder gemeinsam generierten Dateien durch diesen Agenten geaendert.
- 37 ARB-Schluessel unter `mobile/l10n_fragments/representatives`, alle
  fuenf Fassungen. Aktive Sprache kommt weiter aus dem bestehenden App-Kontext,
  aktuell DE/EN. Feature-lokale reine Generierung aus denselben Fragmenten vermeidet
  gemeinsame Katalogaenderungen; kein zweiter redaktioneller Textbestand und keine
  eigene Sprachfreigabe. Zentraler Merge/gen-l10n bleibt beim Hauptagenten.

## Signaturgate (Reviewkorrektur)

Dokument-READ ist keine rechtliche Unterschriftsberechtigung. Die bisherige
Gleichsetzung in MobileMemberDocuments wurde korrigiert, einschliesslich
Listenprojektion, Einzelansicht, normaler Signatur und Archivfortfuehrung.
Ueberzaehlige Argumente am privaten Zwei-Argument-Lesehelper sind entfernt.

`MemberAccessService::documentSigners()` nutzt denselben ParentAccess-Vertrag,
mit `ParentAccessPolicy::scopeDocumentSigning()` bzw. `effectiveDocumentSigning()`.
Kein sechstes allgemeines Recht und keine zweite Rechteengine. Der kanonische
Signierzweig verlangt `right_documents`, `is_legal`, aktuellen verifizierten
persoenlichen Zugriff und aktuelle Minderjaehrigkeit. Rechts-/Datums-/Konto-/
Portalwiderrufe wirken auch nach zuvor angezeigtem `CanSign`. Erwachsenenconsent
fuer Dokumentlesen ist keine neue delegierte Signaturvollmacht. Bereits bestehende
SELF- und Legacy-Signaturvertraege werden nicht auf weitere Kontakte ausgeweitet.

Nichtgesetzliche Kontakte koennen genehmigte Dokumente ansehen/herunterladen,
aber weder direkt noch ueber Archivfortfuehrung signieren oder einen Forward-Proof
erzeugen. Kein Office-/Admin-Leserecht ersetzt die persoenliche Signierbefugnis.
Die Laufzeit prueft diese vor PDF-/Signaturarbeit erneut innerhalb der vorhandenen
Schreibtransaktion. `CanSign` verwendet den gleichen Signier-Scope; Listen werden
gebuendelt nach Signierbefugnis statt nach Lesebefugnis projiziert.

Zusaetzlich bleiben `Accepted === true` (explizite Benutzerzustimmung), nichtleere
gueltige Strokes, Originalhash, konkrete Revision, Zustandspruefung und Audit
erforderlich. Zustimmung oder Signatur werden nicht aus einem READ/Legal-Grant
abgeleitet. Roh-PDF, Signername und Striche bleiben in der privaten verschluesselten
Ablage und gelangen nicht in die Dokument-DTO. Keine Aktivierung und keine DDL.

Fuenf gezielte lokale Signaturfaelle pruefen Policy/SQL-Vertrag, nichtgesetzlichen
Leser mit Download aber verweigerter Signatur, gesetzlichen Vertreter mit
ausdruecklicher Zustimmung, geaenderten Legalstatus nach Anzeige, SELF-Erhalt,
gebuendelte CanSign-Anzeige, Datenschutz sowie Archivfortfuehrung ohne Aenderung
des historischen Originals. Die SQL-Tests kompilieren PostgreSQL-Syntax; die
ausfuehrbaren In-Memory-Servicefixtures verwenden die echte frische Objektpolicy
und synthetische PDF-Ausgabe. Sie ersetzen keine native PDF-/Middleware-/Lock-QA.

## Getrenntes Rechnungsempfaenger-Gate

`right_billing` erlaubt Rechnungszugriff, NICHT die Benennung des Schuldners,
Zahlungsempfaengers oder einer Zustelladresse. Keine Vertreteradresse wird nach
mother/father kopiert. Keine Finanz-DDL, kein neuer Bexio-Kontaktinhaber.

Neue Intake-/Mitgliedermutationen optierter Mandanten pruefen ausdruecklich:
bekannte Quelle `email`, `mother_email` oder `father_email`, gueltige Adresse und
bei Legacy-Eltern auch einen separat eingegebenen Namen. Ein Vertreterarray,
`login_email`, beliebige Lookupfelder oder `right_billing` koennen diese Auswahl
nicht vortaeuschen. Fehlende/unklare Zuordnung endet mit lokalisierter Meldung
`representatives.billing_nomination_required`, ohne Speicherung oder stillen Ersatz.

Review der verbleibenden Legacy-Verbraucher (keine stille Migration):

| Verbraucher | Erhaltener Bestand / ausdrueckliches Restgate |
| --- | --- |
| BexioBillingRecipientService | Zustellidentitaet weiter aus expliziter Legacy-Rechnungsempfaengerauswahl; Mitglied bleibt Kontaktinhaber. Kanonische Vertreter sind kein Ersatz fuer nomination/version/confirmation. |
| BexioContactPayload | Kontakteigentum bleibt Mitglied; Zustellmail weiter ausgewaehlte Legacyquelle. Keine Auswahl nach Loginrechten, keine automatische Kopie. Kanonische Rechnungsempfaengernominierung vor breitem Cutover gesondert fachlich/API-seitig abzunehmen. |
| CampaignContact / MemberCampaignService | Bestehende separat belegte Mutter-/Vater-Kampagnenkontakte und Baselines bleiben Legacy. Kanonische gesetzliche Vertretung und Loginbeweis sind KEIN Post-/Mailversandauftrag und kein Nachweis fuer alte Kampagnentoken. Bestandszuordnung, Widerruf-/Revisionsbezug und neue nominierte Kanaladresse vor Nutzung kanonischer Kontakte gesondert pruefen; keine Freigabe fuer automatische Kampagnenmigration/Sendungen aus diesem Paket. |
| ReportExportService | Alte Mutter-/Vaterspalten bleiben historische explizite Daten; leere Felder werden nicht mit neuen Kontakten aufgefuellt. Kanonischer Mehrkontakt-Export braucht eigenes Format, Spalten-/Datenschutz- und Berechtigungsabnahme. |

Diese Restgates sind keine Behauptung, dass saemtliche Legacy-Empfaenger bereits
kanonisch verifiziert seien. Fuer einen Bestandscutover braucht es eine explizite
Nominierung/Abnahme je Kanal und Umgang mit unklaren oder abgelaufenen Zuordnungen.
Keine unaufgeforderte Bereinigung, Mail-/Providerarbeit oder Ausweitung alter Grants.

## Abnahmematrix

| Bereich | Lokaler Nachweis | Restabnahme |
| --- | --- | --- |
| U18 / Erwachsene / nur ein gesetzlicher Kontakt | In-Memory-Services einschliesslich echter RegistrationData-/MemberService-Ablehnung | Komplette HTTP-Public-Uploadstrecke auf DEV |
| Pending-Intake | Verschluesselt, keine Kontakte/Links/Zugriffe | Bestehende Live-Anmeldefixtures |
| Annahme | Genehmigte Vertreter, vorhandener Proof, kompletter Rollback | Vollstaendiger nativer PG-Reviewworkflow |
| Verifizierter Login / E-Mail-Challenge | Auto-Link vor/nach Genehmigung, kein Username-Beweis | Echte OIDC-Anmeldung nach zentraler MFA-Integration |
| Rechte | Einzelrechte, bekannte Downstream-Vertraege und SELF-Grenzen lokal; Hauptagent meldet 36 native EXPLAIN-Kombinationen bestanden | Vollstaendige native Zeilen-/Fachablaufentscheidungen |
| Sperren / Widerruf / Volljaehrigkeit | Frische DB-Rechecks, Consent, Portal/Konto, Ablauf | Parallele Requests / Lockverhalten PostgreSQL |
| Organisation / ambige E-Mail | Getrennte persoenliche Adresse, benannte Person, Konflikte fail-closed | Fachliche Kontaktqualitaet bestehender Daten |
| Legacy / Opt-in / Rueckweg | Manuelle Rechte erhalten, explizite Mandantenliste, Cutovermarkierung | Kontrollierter DEV-Pilot ohne globale Bestandsmigration |
| DE/EN / Freitext / Web | Blade-Render beider Sprachen, XSS-Escaping, keine Intake-Rechte | Angemeldete Filament-Bedienung, Desktop/Mobil, JS-Interaktion |
| Mobile-/Private-API | Controller direkt auf Office-/Parent-Grenze und no-store getestet, zentrale Mobile-Routen gelesen | Authentifizierte Middleware-/HTTP-Abnahme, API-Registry/Swagger |
| Flutter | Lokale Repository-/Form-/Dossier-/DE/EN-/Schmalansichttests; fuenf ARB-Fassungen | Zentraler Transport-/Katalogabgleich, physisches Geraet |
| Dokumentunterschriften | Gesetzlich + documents + Minor getrennt von READ; beide Signaturpfade, explizite Zustimmung und private Evidenz lokal getestet | Neuer Signier-Scope separat nativ pruefen; alter 36er-EXPLAIN-Nachweis deckt ihn nicht ab |
| Rechnungsempfaenger | Getrennte Quellpruefung, keine Ableitung aus Vertreterrechten | Explizite kanonische Nominierung und Bestandsabnahme je Kanal |
| Migration | Offline-SQL/FK-Vertrag lokal; Hauptagent meldet native DDL-QA aller sechs Pakete bestanden | Ausfuehrliche native Constraint-Negativfaelle und freigegebener Rollout |

Eigenes Paket: `php vendor/bin/phpunit tests/Feature/RepresentativesTest.php`:
Grundpaket zuletzt **33 Tests / 155 Assertions** erfolgreich. Folgeintegration
einschliesslich Public-App-Intake und getrenntem Rechnungsempfaenger-Gate:
kombiniert mit ParentAccess, ChatAccessPolicy, MemberInvoiceContactUi,
BexioContactPayload, PublicRegistrationCopy und MemberChangeConflicts zuletzt
**77 Tests / 458 Assertions** erfolgreich. Flutter-Fokuslauf und finaler Stand:
siehe `mobile/docs/REPRESENTATIVES.md` und Agentenuebergabe.
Signaturreview ergaenzt fuenf Faelle: abschliessend **82 Tests / 509 Assertions**
im kombinierten Fokuslauf bestanden. Hauptagent meldet inzwischen zentralen Merge aller
fuenf ARB-Kataloge und gen-l10n mit insgesamt 2365 Nachrichten; dieser Agent hat
keine gemeinsam generierten Dateien bearbeitet.
`php tools/check-translations.php`: 3075 JSON-Schluessel DE/EN sowie PHP-Gruppen
konsistent, kein Literalrueckstand. PHP-Lint der neuen Kernklassen/Migration und
`node --check` beider Formularskripte erfolgreich. Keine externe DB-Testfreigabe
aktiviert, keine Gesamt-/Live-/Geraeteabnahme behauptet. Auch ein veraltetes
Link-/Mitgliedsobjekt umgeht weder aktuellen Widerruf noch aktuelle Altersgrenze:
die kanonische Objektentscheidung liest den konkreten Link und das Mitglied frisch.

Zusaetzlicher Nachweis laut Hauptagent am 30.11.2026: isoliert erzeugte Scopes
mit PostgreSQL `EXPLAIN` in 36 Kombinationen (fuenf Rechte plus legacy,
representativeQuery/scope, Feature-/ParentAccess-Matrix), alle bestanden.
Gemeldetes Pruefskript `check-representative-scopes.py`, Source-Hashpraefix
`c4ec08d65...`. Keine Quelldatensaetze und keine DEV-Schreibzugriffe. Native
DDL-QA aller sechs Pakete ebenfalls als bestanden gemeldet. Dieser Fremdnachweis
ist ein Syntax-/Plan-/DDL-Nachweis, KEINE native Zeilenentscheidungs-, Lock-,
Ende-zu-Ende- oder Live-Abnahme; diese Grenzen bleiben offen.

## Rueckweg

Feature und Mandantenfreigabe deaktivieren, additive Daten/Tabellen erhalten.
Kanonisch markierte Links bleiben dann gesperrt; keine automatische Wiederbelebung
alter E-Mail-Automatik und kein Rueckschreiben nach mother/father. Alte manuell
genehmigte Rechte bleiben nach bisherigem Vertrag bestehen. `down()` verweigert
destruktiven Rueckbau. Kein pauschaler Restore und kein globaler Datenimport.
