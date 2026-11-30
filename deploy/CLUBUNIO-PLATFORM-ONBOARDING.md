# Plattform: Einrichtung und Migrationscockpit

Stand 01.12.2026. Lokale Implementierung; kein Serverrollout durch dieses Dokument.

## Einstieg und Einrichtung

`/platform/tenants/{id}/onboarding`, ausschliesslich persoenliche aktive
Plattformadministratoren auf zentral erlaubten Hosts. CSRF, Rate Limits,
private/no-store und erneute Freigabepruefung innerhalb jeder Schreibtransaktion.
Vereinsanlage, Design/Logo, Domains, Lizenz und Integrationszugang bleiben bei
den bestehenden Fachservices. Das neue Vereins-SMTP-Profil wird ausschliesslich
im separaten SMTP-Dienst verwaltet; der Wizard dupliziert keine Zugangsdaten.

Fortschritt, Kontakt und sechs Einrichtungsbestaetigungen werden pro Verein
gespeichert. Optimistische Revision verhindert paralleles Ueberschreiben.
Die Checkliste kennzeichnet Betreiberbestaetigungen ausdruecklich als solche.
Daneben stehen echte Datenbanknachweise fuer aktiven Vereinsadmin, Lizenz,
aktive Mitgliederstatus/-arten, gepruefte aktive Customdomain und Importanzahl.
Schlussabnahme verlangt alle Schritte, Kontaktname/-E-Mail, aktiven Vereinsadmin,
Lizenz und aktive Mitgliederstatus/-arten. Domains bleiben optional.
DNS/TLS, SMTP-Testversand und fachliche Abnahme bleiben bewusste Betreiberpruefungen;
kein behaupteter automatischer Verbindungsnachweis.

## Importvertrag v1

Vorlagen fuer Mitglieder, Mannschaften, Mitgliederstatus und Mitgliederarten.
XLSX mit stabilen technischen Spaltennamen, blauer fixierter Kopfzeile,
Textformat (fuehrende Nullen/ISO-Datum) und lesbaren Spaltenbreiten. Lokalisierte
Eingabehinweise enthalten Feldbezeichnung und synthetische Beispiele;
Textlaengen-Validierung hilft bei der Eingabe, Serverpruefung bleibt verbindlich.
Es werden keine importierbaren Beispieldatensaetze mitgeliefert.
Sprachunabhaengige Feldnamen sind Teil
des Importvertrags; Bedienung/Erklaerungen/Fehlermeldungen DE/EN.
Quellfreitexte bleiben unveraendert, abgesehen von dokumentiertem Rand-Whitespace.
Importierte Lookup-Namen werden nicht automatisch uebersetzt. Getrennte DE/EN-
Varianten werden danach in der bestehenden Lookup-Uebersetzungsverwaltung
gepflegt. Fehlt eine Variante, verwendet `LookupTranslations::label()` den
unveraenderten Basisnamen als dokumentierten Fallback.

- XLSX oder kommagetrennte UTF-8-CSV; maximal 2 MiB, 500 Datensaetze, 20 Spalten.
- OOXML entpackt maximal 8 MiB / 100 Eintraege; keine Extraktion ins Dateisystem.
- Keine Formeln, Makros, externen Verknuepfungen, DTD/Entities oder mehreren
  Datenblaetter; fuehrende Nullen bleiben als Text erhalten.
- Exakte Feldnamen oder explizite Zuordnung nach nullbasiertem Spaltenindex.
- `external_id` muss stabil und eindeutig sein; keine Verwendung als Datenbank-ID.
- Vorschau prueft Pflichtwerte, E-Mail/Datum, aktive vereinseigene Lookup-IDs,
  doppelte Quellreferenzen, E-Mails, Codes und Mannschaftsnamen.
- Vorschau schreibt keine Fachdaten. Downloadbare Fehlerdatei ist CSV mit
  DE/EN-Spalten und Schutz gegen Formelauswertung.
- Ausfuehrung nur nach ausdruecklicher Bestaetigung; erneute Validierung unter
  Vereinssperre, alle Zeilen in einer Transaktion. Fehler rollen alles zurueck.
- Ausschliesslich Neuanlage; kein automatischer Merge und keine Ueberschreibung.
- Stapel-Hash und angewandte externe Referenzen verhindern Wiederholungen.
- Mitgliederanlage verlangt passenden aktiven Owner-Support und verwendet
  `MemberService::create`: kanonische Berechtigungs-, Empfaenger- und
  Vertretungspruefungen bleiben wirksam und koennen einen Import zurueckweisen.

Mitglieder benoetigen vorhandene aktive Status-/Art-IDs; je nach Vereinsmodus
auch kanonische Rechnungsempfaengerangaben. Komplexe Vertretungsbeziehungen,
Teamzuordnungen und weitere Stammdaten besitzen hier noch keinen Importvertrag.
Sie duerfen nicht durch flache Dateien oder erratene Zuordnungen ersetzt werden.

Originaldateien werden nicht dauerhaft gespeichert. Aufbereitete Zeilen liegen
Laravel-verschluesselt in `platform_imports.payload`; Browserdaten erscheinen nur
in berechtigten privaten Ansichten. Historie/Journale enthalten Anzahl, Typ,
Stapel-ID und Zielreferenzen, keine Quellzeilen oder Secrets. Aufbewahrung und
gezielte Archivierung sind vor einem breiten Kundenbetrieb festzulegen;
es ist kein automatischer Loeschjob eingerichtet.

## OpenAI

Explizit bestaetigte, manuell eingetragene Spaltennamen werden ueber vorhandenen
`TenantAiGateway`-Task `assistant` mit Vereinsprojekt, Datenschutzfreigabe und
Budget gesendet. Keine Datensaetze, Datei oder Vereinsdokumente werden uebertragen.
`store=false`, keine Tools, begrenzte Ausgabe; Modellantwort wird auf erlaubte
Felder/Indizes/eindeutige Zuordnung geprueft. Vorschlag fuellt nur das Formular;
der Betreiber kontrolliert es vor einer neuen Vorschau. Fehlgeschlagene Calls
werden nicht automatisch kostenpflichtig wiederholt.

## Migration, Auslieferung und Rueckweg

Additive Migration `2026_12_01_030020_platform_onboarding.php` erstellt nur
`platform_onboarding` und `platform_imports` mit FKs/Unique-Index. Vorher
verschluesselte Sicherung und exakte Zielidentitaet pruefen. Nur diese gezielte
Owner-DDL und minimale Tabellenrechte anwenden; keine Gesamtmigration aus einem
parallelen Arbeitsstand. `StageMigrationTarget` schuetzt direkte Migration;
andere Instanzen benoetigen ihren dokumentierten geprueften Owner-DDL-Ablauf.

Route `routes/clubunio-platform-onboarding.php` im vorhandenen Webkontext laden,
geprueftes Delta auf aktuelle Instanzbasis anwenden, Route-/Viewcache erneuern.
Kein neues Paket, keine neuen Secrets oder externen Provisionierungsaktionen.
Rueckweg durch vorherige Quelldateien und Cacheaufbau; additive Tabellen und
Historien erhalten. Bereits importierte Fachdaten nicht durch `down()` loeschen.

## Gezielte Pruefung

`php artisan test --compact --filter=PlatformOnboardingTest` nutzt ausschliesslich
isoliertes SQLite im Speicher: Freigabeentzug, Mandantentrennung, atomare
Duplikatsperre, Idempotenz, Fortsetzen/Revision/Abnahmebedingungen, XLSX-Text-
Roundtrip/Formelsperre, Mapping und kanonische Mitglieder-Serviceuebergabe.
Der Mitgliedertest mockt den Fachservice, ersetzt keine native PostgreSQL-
Fachabnahme. Vor Serveraktivierung zusaetzlich Owner-DDL, realen Mitgliederpfad
mit synthetischen Daten/Rollback und angemeldete DE/EN-Browserbedienung pruefen.

Native Ergaenzung: GitHub-Lauf46536576805 pruefte inzwischen alle fuenf
Paketmigrationen und den echten Mitgliederimport ueber `MemberService` auf
isoliertem PostgreSQL16 ohne Service-Mocks erfolgreich. Alle Fixtures/DDL wurden
zurueckgerollt. Instanzinstallation und angemeldete Serverbedienung bleiben separat.
