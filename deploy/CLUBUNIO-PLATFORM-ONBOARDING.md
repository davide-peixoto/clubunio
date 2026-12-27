# Plattform: Einrichtung und Migrationscockpit

Stand 01.12.2026. Lokale Implementierung; kein Serverrollout durch dieses Dokument.

## ERPNext nach Pilotabnahme – Stage, 25.12.2026

Der Plattform-Wizard ist auf Stage unter `/platform/tenants/{id}/onboarding/erpnext` über Vereinsdetails und Onboarding erreichbar. [Figma-Entwurf](https://www.figma.com/design/1LHDIF65vKnKoADtmZ6dmj). Ausgeführt wurden die additive Migration 2026_12_25_220000 (SQL-Teil, Schema clubunio, SELECT/INSERT/UPDATE für die Stage-App), die gezielte Dateiverteilung und der Neuaufbau des Routencaches. Keine Migration ein zweites Mal ausführen. Bei Rückbau die drei geänderten Dateien aus /var/lib/cu-stage-253/before-erp-setup-20261225 vergleichen und nur die neuen Einstiege und Route entfernen. Routencache neu bauen, verschlüsselte Aufträge und Audit erhalten.

Die Schritte 1–4 speichern Vereinsdaten, Übernahmemodus, Geschäftsjahr und Bankoption. Die folgenden Schritte warten auf technische Nachweise. Der Pilot 253 ist vor Neuanlage geschützt. Stage hat aktuell keinen allgemeinen ERPNext-Connector und keinen angeschlossenen mandantenfähigen Provisionierungsdienst. Keine Aktivierung des globalen Origins für mehrere Vereine. Es wurden keine weiteren Sites angelegt, Buchungen importiert oder Anbieter umgeschaltet.

Die lokale CLI-Schnittstelle auf dem Stage-VPS ist aus dem Stage-App-Verzeichnis als Anwendungsbenutzer mit `php /var/lib/cu-stage-253/setup-worker.php list` abrufbar. Für `read` die Werte tenant, request und revision über STDIN als JSON übergeben (aus tenant_id, request_id und revision). Die Antwort enthält private Einrichtungsdaten und darf nicht protokolliert werden. Für `confirm` zusätzlich provider, step (Wert von stage), site (UUID), company, origin und checks gemäss PlatformErpSetup übergeben. Nur tatsächliche Nachweise des geschützten Dienstes verwenden. Keine Bestätigung aus dem Browser. Bei Übernahme verlangt die Kontrolle zusätzlich difference_cents gleich 0. Aktivierung nur durch einen berechtigten Plattform- und Vereinsadmin innerhalb von 30 Minuten nach Kontrolle. Bei Ablauf im Wizard eine erneute Kontrolle anfordern.

Native Stage-Prüfung mit transaktional zurückgerollten Testvereinen für none und bexio bis Schritt 5, geschützter Pilot und leere Warteliste. Nachweisverarbeitung und Anbieterwechsel wurden offline mit simulierten Systemen getestet.

### Zielumfang und verbleibende Automatisierung

Die folgenden Punkte beschreiben den angestrebten Gesamtablauf.

### Zwei Einstiege in dieselbe Einrichtung

- Bei der Vereinsanlage bietet der Wizard nach der Paketwahl die Optionen „Jetzt einrichten“ und „Später entscheiden“. Der Abschluss der sechs bisherigen Schritte bleibt unabhängig davon möglich. Bestehende Abschlüsse behalten ihre Gültigkeit.
- In der Plattform unter Vereine → Vereinsdetails → Buchhaltung führt „ERPNext einrichten“ für einen bestehenden Verein direkt zur gleichen Einrichtung. Bei laufender Einrichtung erscheint „Fortsetzen“, nach Aktivierung „Verwalten“. Eine spätere Modulfreischaltung bietet diesen Einstieg an. Sie löst keinen Anbieterwechsel aus.
- Vorhandene Vereinsdaten, Logo, Sprache, Kontakt und Verweise auf SMTP übernehmen und nur Lücken abfragen. Weder Verein noch Mitglieder neu anlegen. Die ERPNext-Kundenverwaltung des Plattformbetreibers bleibt separat.

### Ablauf und Freigabe

1. Plattformrechte, Modulberechtigung, Mandant, aktuellen Anbieter und mögliche bestehende Site prüfen. Bei bereits verknüpfter Site zuerst die Eigentümerschaft verifizieren. Unklare Zuordnungen blockieren die Anlage.
2. Neue Buchhaltung oder Übernahme wählen. Geschäftsjahr, Stichtag, Kontenplan, Bankverbindungen, QR-Rechnung und Absender prüfen. Bei Bexio zwischen Stichtagswechsel und laufendem Geschäftsjahr unterscheiden.
3. Eigene Site mit versionierter Schweizer Vorlage, DNS/TLS, eindeutiger Firmenzuordnung, Drucklayout und gesperrtem Versand vorbereiten. Keine Vereinsdaten oder Schlüssel des Piloten kopieren. Vor einer Wiederholung vorhandene Ressourcen abgleichen.
4. Eigenen Keycloak-Client, Rollen und auf den Verein begrenzten Dienstzugang einrichten. Vor Freigabe die manuelle Benutzerfreigabe des Piloten ablösen oder als offenen Schritt ausweisen. Persönliche Zugriffe über die Vereinsverwaltung festlegen. SSO, Rollenwechsel, Entzug, Sitzungssperre und die Abweisung eines fremden Mandanten prüfen.
5. Mitglieder mit stabiler Zuordnung und ERPNext-Nummer im Dossier abgleichen. Bei Übernahme zuerst eine Vorschau mit Konten, Kunden, Lieferanten, Artikeln, Belegpositionen, Zahlungen und Gutschriften erzeugen. Differenzen je Konto und Beleg ausweisen. Saldovortrag und offene Posten erst nach erfolgreichem Abgleich und Freigabe buchen. Bereits importierte Belege nicht doppelt berücksichtigen.
6. Rechnungs- und QR-Vorschau, Vereinsversand im Testmodus, CAMT-Test und Finanzdashboard prüfen. Fehlende Original-Bankdateien als offenen Banktest kennzeichnen. Vor dem Wechsel ausstehende Übertragungen und Änderungen seit der Vorschau abgleichen. Erst nach expliziter Freigabe durch einen berechtigten Benutzer über `AccountingProvider::choose` mit geprüftem bisherigem Anbieter umschalten. Bei Konflikt neu prüfen. Keine parallelen Buchungen, echten Zahlungen oder automatischen Aussendungen während der Einrichtung.

### Umsetzung und Abnahme

Eigenen Fortschritt pro Umgebung und Verein mit Revision, Prüfnachweisen, Vorlagenversion, Fehlergrund und protokollierter Freigabe speichern. `PlatformOnboarding::STEPS` unverändert lassen. Ein aktiver Einrichtungsvorgang je Verein, Sperre gegen Doppelklick und eindeutige Auftragskennung pro Schritt. UI und JSON verwenden dieselben Statuswerte. Alle sichtbaren Texte in DE/EN pflegen. Secrets bleiben im geschützten Dienstspeicher.

Vor dem Rollout die festen Werte des `StageErpNextPilotController` und der Pilotdienste durch verifizierte mandantenspezifische Bindungen ersetzen. Bestehende Sites ohne Neuanlage zuordnen. Unbekannte Zuordnungen sperren. Abbruch vor der Umschaltung lässt den bisherigen Anbieter aktiv. Nach ersten Buchungen ist ein Rückwechsel nur mit erneutem Abgleich zulässig.

Abnahmetests auf Stage mit getrennten Testvereinen durchführen. Neuanlage mit und ohne ERPNext, nachträgliche Aktivierung ohne Anbieter und mit Bexio, bereits abgeschlossener Wizard, vorhandene Site, konkurrierende Anfragen, unterbrochene Anlage mit Wiederaufnahme, verweigerte Keycloak-Rechte, Entzug bei aktiver Sitzung und gesperrter Wechsel bei Saldenabweichung. Jeweils genau eine Site, unveränderte Vereins-ID, erhaltene Mitgliederdaten und keine Doppelbuchungen belegen.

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
