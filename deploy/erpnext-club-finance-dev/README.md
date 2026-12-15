# ERPNext-Vereinssites für ClubUnio DEV

Das Paket baut und prüft eine eigene ERPNext-Umgebung auf ARM64. Es nutzt
ERPNext 16.62.0, Frappe 16.62.1 und die ONFUSE-Quellen samt ClubUnio-Policy
aus dem dokumentierten Betreiber-Release. Der isolierte Compose-Stack
veröffentlicht keine Ports. Seine MariaDB, Redis, Netzwerk und Site-Volumes
sind von der gemeinsamen Pi-Site für DEV und Stage getrennt.

## Image und lokaler Test

Das Buildskript prüft das Archiv und verwendet zusätzlich die vorhandenen
Einzeldatei-Hashes aus der ClubUnio-Policy. Die Architektur, Basisimage-Digest
und Python-Abhängigkeiten sind festgelegt.

```bash
bash build-arm64.sh
python3 -B -m unittest discover -v
```

Den resultierenden Image-Digest für die Probe protokollieren. Der Operator
akzeptiert nur den Pool `clubunio-club-finance-dev`, die erwartete Bench-App-Liste
und das ONFUSE-Policy-Manifest mit ausgeschalteter Zahlungsautomatisierung.

## Native Probe

Die Schritte erzeugen zwei synthetische Vereinssites. Für eine neue Probe ein
privates Secret-Verzeichnis mit UID des Frappe-Nutzers anlegen. Die Datenbank
liest ihr Passwort über eine Compose-Secret-Datei. Beim Anlegen einer Site
liest der Operator dieselbe Datei und benutzt die native Frappe-Installations-API.
Das Administratorpasswort erscheint nicht in Prozessargumenten oder im Ergebnis.

```bash
umask 077
export CLUBUNIO_ERP_DEV_SECRETS="$(mktemp -d)"
export CLUBUNIO_ERP_DEV_IMAGE="$(docker image inspect clubunio/erpnext-finance-dev:arm64-16.62.0-48b8a086 --format '{{.Id}}')"
openssl rand -hex 32 > "$CLUBUNIO_ERP_DEV_SECRETS/database-password"
head -c 32 /dev/urandom > "$CLUBUNIO_ERP_DEV_SECRETS/request-key"

docker compose run --rm -T operator
for club in a b a; do
    python3 -B probe_requests.py "$CLUBUNIO_ERP_DEV_SECRETS/request-key" "$club" |
        docker compose run --rm -T operator /opt/clubunio/provision.py
done
docker compose run --rm -T operator /opt/clubunio/native_probe.py
docker compose run --rm -T operator /opt/clubunio/native_sso_probe.py
```

Der Versuch `a b a` prüft zwei Site- und Datenbankbindungen sowie einen
idempotenten Wiederanlauf. Bei einem Fehler nach Site-Anlage, aber vor
Fertigstellung bleibt die Site gesperrt und wird im privaten Laufprotokoll
geprüft. Die bestehende Site wird nicht mit `--force` ersetzt.

## Provisionierungsvertrag

Der private Operator liest das JSON-Objekt `{payload, signature}` von stdin.
`payload` enthält die Base64-kodierten UTF-8-JSON-Bytes. `signature` ist der
kleingeschriebene Hex-HMAC-SHA-256 über genau dieselben Bytes. Der Signaturschlüssel
liegt getrennt vom Repository und gehört nur in die Worker-Umgebung.

Nutzdaten sind `environment=dev`, `site_uuid` aus dem Laravel-ERP-Site-Register,
`template_version=ch-club-v1`, `legal_name`, `company_abbr`, `language` (`de`
oder `en`), `fiscal_year_start`, `fiscal_year_end` (ISO-Datum), `address` mit
`street`, `house_number`, `postal_code`, `city` sowie `tax_profile=non_vat`.
Der Host wird aus der Site-ID unter `clubs.erp-dev.clubunio.com` gebildet.

Die Antwort besteht aus Site-ID, Host, Origin, Gesellschaft, Template-Version
und den nicht geheimen Zuordnungen für ClubUnio. `awaiting_review` bedeutet
native Vorbereitung. Vor der Aktivierung stehen Browser-Abnahme und Routing.
Der Worker hält pro Site den Anlageschlüssel und die Connector-API-Anmeldedaten
in der mode-0600-Datei unter `$CLUBUNIO_ERP_DEV_SECRETS/sites/<site>.json`.
Die Secret-Infrastruktur bindet API-Key und Secret für den freigegebenen
Laravel-Dienst ein. Verwendete Serviceidentitäten sind mandantenspezifisch.

Das DEV-Template verwendet den ERPNext-Standardkontenplan als Basis und
ergänzt fachlich gruppierte Schweizer Vereinskonten. Es richtet eine Gesellschaft,
Geschäftsjahr, strukturierte Rechnungsadresse, Serviceartikel, Rollen sowie
eindeutige ClubUnio- und Schweizer Referenzfelder ein. QR-IBAN und MWST-Profil
brauchen eine separate fachliche Abnahme. Die Mailzustellung, geplante Jobs und
die Erzeugung automatischer Zahlungen bleiben ausgeschaltet.

## Automatische Anlage im DEV-Pilot

In der Plattformverwaltung kann die anlegende Person beim Erstellen eines
Vereins eine ERPNext-Site auswählen und die Schweizer Buchhaltungsdaten
erfassen. ClubUnio schreibt den Auftrag in derselben Transaktion wie die
Vereinsanlage. Der Auftrag enthält die Site-UUID, das Vereinsprofil und die
antragstellende Plattformidentität. Das zugewiesene ClubUnio-Administratorkonto
bleibt die Fachidentität für die Anschlusskonfiguration.

Der dedizierte Pi-Timer ruft `php artisan clubunio:erpnext-provision-dev` auf.
Der Befehl erfasst maximal einen fälligen Auftrag je Lauf. Ein unterbrochener
Vorgang kann nach Ablauf der Reservierung mit derselben UUID weiterlaufen.
Fehler erhalten einen späteren Wiederholungszeitpunkt. Der Operator prüft die
aktuelle Plattformberechtigung und die Vereinsrolle erneut. ClubUnio schaltet
den Buchhaltungsanbieter erst um, sobald die Site, der Connector, die
Keycloak-Bindung und der HTTPS-Gesundheitsendpunkt bestätigt sind. Solange
eine dieser Voraussetzungen fehlt, bleibt die Vereinsbuchhaltung inaktiv.

Der Pi-Dienst verwendet `/opt/clubunio-erp-pilot-dev/operator.env` und den
gepinnten ARM64-Image-Digest. `prepare_queued_site.py` läuft im separaten
Projekt `clubunio-erp-pilot-dev` und übergibt die registrierten Zusatzdaten an
`/usr/local/libexec/clubunio-erpnext-dev-bind`. Credential-Ausgaben bleiben
in den lokalen Prozess-Pipes und in den privaten Secret-Verzeichnissen.
Der Laravel-Webprozess startet weder Docker noch den Keycloak-Binder.
Neue Site-Clients werden mit `CLUBUNIO_ERP_DEV_KC_INITIAL_ACCESS_TOKEN`
registriert. Das Token wird vom Realm-Admin ausgestellt und gehört in die
private Dienstumgebung auf dem Pi. Die Parameter und der Ablauf bei einer
abgebrochenen Bindung stehen im
[DEV-Betriebsprotokoll](../CLUBUNIO-ERP-PILOT-DEV-20261213.md).

Die Runtime braucht die vier Migrationen aus dem DEV-Paket und die Schalter
`CLUBUNIO_ERPNEXT_SITES_ENABLED` und `CLUBUNIO_ERPNEXT_SITE_PROVISIONING_ENABLED`.
Die Rollback-Probe in `check-dev-provisioning.php` prüft die native DEV-Datenbank
mit synthetischen Rollen und simuliertem Connector- und Binder-Transport.
Die echte Site- und Keycloak-Abnahme erfolgt separat.

DEV-Release `20261213-clubunio-erpnext-pilot` läuft auf dem Pi. Die vier
Migrationen wurden auf dem VPS nur in `clubunio_dev` nach einer verschlüsselten,
vollständig nachgelesenen Sicherung und einem SQL-Rollback-Probelauf angewandt.
Der neue Code wurde als Delta zum laufenden Release vorbereitet. Die
bestehende TLS-Einstellung für den PostgreSQL-Tunnel und 767 bestehende
Routen wurden geprüft. Hinzu kamen Absprung, Autorisierung und Finanzseite.
Die native Probe hat Vereinsanlage, zunächst fehlende Bindung, Wiederholung
und die Aktivierung mit absichtlich simulierten Gegenstellen zurückgerollt.
Der DEV-Timer ist aktiv. Die öffentlichen Gesundheits- und Zugangspfade
antworteten mit HTTP 200, 302 beziehungsweise 422. Bei einem Rückweg zuerst
den DEV-Timer stoppen und dann den vorherigen Laravel-Release aktivieren.
Die additiven Tabellen und gegebenenfalls vorgemerkten Aufträge bleiben
prüfbar erhalten.

## Keycloak und Finanzzugang

Der Frappe-Einstieg `/api/method/clubunio_accounting.sso.start` öffnet den
normalen Keycloak-Code-Flow mit PKCE und dem ClubUnio-MFA-ACR. Die
Rücksprungadresse lautet `/api/method/clubunio_accounting.sso.callback`.
Der Client ist vertraulich und trägt den Namen
`clubunio-erp-dev-<site_uuid>`; einzig die HTTPS-Adresse der erzeugten Site
ist als Callback zulässig.

Der Browser-Dienst benötigt je gerouteter Site die private Datei
`/run/clubunio-finance-sso/<site>.json` mit `client_id`, `client_secret`
und dem site-spezifischen `authorization_bearer` für die DEV-App. Die Datei
wird nur lesend eingebunden, ihre Werte gehören in die geschützte
Dienstumgebung. Ausgabe und Logformat des Reverse-Proxys müssen den
OIDC-Callback-Querystring auslassen.

Der Flow verwendet den gleichen Issuer wie ClubUnio, sodass Keycloak seine
Browser-Sitzung erkennen kann. ERPNext prüft Aussteller, Publikum, Signatur,
den MFA-ACR und den Nonce. ClubUnio bestätigt die aktuelle Rolle und den Verein.
Für Vereinsadmin und Geschäftsstelle wird beim ersten erlaubten Einstieg das
persönliche ERP-Konto mit begrenzten Rollen angelegt. Der authentifizierte
Zugriff wird bei Folgeaufrufen erneut geprüft. Bei Rollenentzug werden
ERP-Sitzungen am nächsten Zugriff beendet und das ERP-Konto gesperrt.
Die Integration verwendet getrennt davon einen Connector mit Entwurfsrechten.

Der Connector kann nach Einrichtung und Routing
`GET /api/method/clubunio_accounting.sso.health` authentifiziert aufrufen.
Für die Aktivierung zählen eine erfolgreiche Prüfung der exakten Site,
Gesellschaft und Referenzfelder sowie eine persönliche DEV-Browserabnahme.
Die native Python-Probe verwendet einen simulierten Identity-Transport und
echte RSA-Tokenprüfung. Ein echter Browserlauf prüft zusätzlich Cookie,
MFA-Weiterleitung, Firmenwechsel und Rollenentzug.

## ERPNextSwiss-Ablöseprobe

Die heutige Pi-Site bedient auch den Stage-Owner-Connector. Das Paket berührt
ihren laufenden Stack nicht. Für eine DEV-Ablöseprobe Daten und Dateien aus der
freigegebenen Quelle auf eine separate Rehearsal-Site
`migration-<32 hex>.localhost` restaurieren. Der Restore muss die isolierte
`db`-Adresse, die Pool-Markierung sowie Mail- und Scheduler-Sperre übernehmen.
Veränderte Referenzwerte werden über den Vertrag in `swiss_reference.py`
überführt. Das Skript akzeptiert ausschliesslich diesen isolierten Site-Typ.

1. Vor der Ablösung die installierten Apps, Felder, Firmen und Einträge
   inventarisieren. Original-PDFs, Anhänge, QR-Referenzen, Bankeinstellungen und
   Vorlagen mit dem Backup erhalten. Fehlende QR-Felder bei bereits versandten
   Belegen anhand des Originals prüfen.
2. In der restaurierten Kopie zuerst `swiss_reference.py snapshot` ausführen.
   Das Ergebnis enthält technische Beleg-IDs und gehört in den privaten
   Bereich. Abweichende, ungültige und mehrfach vergebene Referenzen klären.
3. Die Legacy-Erweiterung auf der Kopie anhand ihres nachgewiesenen Schemas
   ablösen und ONFUSE installieren. Erst danach `swiss_reference.py transfer`
   mit dem geprüften Wert `--manifest-sha256` ausführen. Der Transfer prüft
   Belegidentität, zentrale finanzielle Belegfelder und Eindeutigkeit,
   setzt ausschliesslich das ONFUSE-Referenzfeld und ist wiederholbar.
4. Dokumentzahlen, Buchungen, Originalanhänge, QR-PDFs und CAMT-Zuordnung
   getrennt prüfen. Eine gleiche Referenz allein belegt noch keine
   vollständige Datenübernahme. Durchführung und Rücksicherung protokollieren.

Auf dem Pi als Betreiber aus dem bereitgestellten Paket ausführen.

```bash
snapshot_path="$(python3 -B pi_snapshot.py | python3 -c 'import json,sys; print(json.load(sys.stdin)["private_directory"])')"
python3 -B pi_rehearsal.py "$snapshot_path"
```

`pi_snapshot.py` liest einen konsistenten MariaDB-Dump sowie öffentliche und
private Anhänge. Vor einer späteren Umschaltung müssen Schreibzugriffe während
des gemeinsamen Datenbank- und Datei-Backups pausieren. Die Sicherung enthält
Vereinsdaten und den Site-Verschlüsselungsschlüssel. Sie bleibt mit Manifest
und Laufprotokoll im privaten Betreiberverzeichnis. Die Skripte prüfen die
festgelegten Image-IDs, den Site-Namen und die Integrität der Sicherung.

`pi_rehearsal.py` erstellt zwei Datenbanken auf einer internen, kurzlebigen
Docker-Umgebung. Die zweite Kopie prüft den Rückweg mit dem alten Image. Auf
der ersten Kopie wird ERPNextSwiss aus der Liste aktiver Apps entfernt, wodurch
seine Datenbanktabellen erhalten bleiben. Anschliessend werden ERPNext und
Frappe migriert, ONFUSE installiert und die QR-Referenzen übernommen. Das
Skript prüft ausgewählte Beleg- und Buchungsfelder, die wiederhergestellten
Dateien, die Tabellenzahlen und die erneute Übernahme der QR-Referenzen.
Die Probe gibt nur aggregierte Ergebnisse aus.

Der Rückweg besteht aus dem geprüften alten Image und der dazugehörigen
Site-Sicherung. Eine tatsächliche Umstellung der gemeinsam genutzten Pi-Site
setzt die ausstehende Freigabe für den Stage-Anteil voraus.

### CAMT-Vorschau auf DEV

Die gepinnte ONFUSE-Version verarbeitet eigenständig CAMT.054. Der ClubUnio-
Hook ergänzt CAMT.053 und prüft bei beiden Formaten Schreibrechte auf dem
Importauftrag, Leserechte am XML-Anhang und Bankkonto sowie Gesellschaft,
IBAN und Währung. Das Ergebnis ist eine private CSV-Datei zur Kontrolle im
nativen Bankauszugimport. Den Import der Banktransaktionen startet die
Geschäftsstelle separat. Die Konvertierung erstellt keine Zahlungen oder
FiBu-Buchungen.

Für die Dateivorschau muss das Konto aktiv sein, der Gesellschaft gehören,
eine IBAN und ein ERPNext-Buchhaltungskonto mit Währung haben. Gruppierte
Positionen werden anhand der Einzelbeträge gegen die Buchungssumme geprüft.
Unterstützt sind auf CHF oder EUR lautende Auszüge in UTF-8 mit höchstens 8 MiB
und 10'000 Buchungszeilen. Die SIX-Variante für CAMT.054 ist berücksichtigt.
Zu den offenen fachlichen Vergleichen zählen CAMT.052, die MWST-
Spezialauswertungen und Zahlungsvorschläge aus ERPNextSwiss. Bankdateien und
Abstimmung aus dem konkreten Vereinsbetrieb sind Teil der Fachabnahme.

Vereinsadmins und Geschäftsstelle können die DEV-Vorschau über
`POST /api/method/clubunio_accounting.camt_endpoint.preview_statement`
nutzen. Die Anfrage enthält `bank_account` mit dem ERPNext-Kontonamen und
`statement` mit dem UTF-8-XML-Text. Die Antwort gibt die CSV als
`message` zurück. Der Endpunkt prüft die Finanzrolle und den Zugriff auf
Bankkonto und Gesellschaft. Er speichert weder das XML noch die CSV.
Bei bestehenden DEV-Sites den ursprünglich signierten
Provisionierungsauftrag mit dem aktuellen Paket erneut ausführen, um die
Leseberechtigung für Bankkonten zu ergänzen.

Das ERPNext-Formular für Bankauszugimporte bleibt für diese Rollen gesperrt.
Sein Schreibrecht würde auch den nativen Import freigeben. Für den
Vorschau-Endpunkt ist noch keine Upload-Maske im Desk oder in ClubUnio
hinterlegt.

## DEV-Prüfbeleg vom 13.12.2026

Der gepinnte ARM64-Build auf dem Pi ergab Image
`sha256:b1d6ea530584648368aa4bfeda933225e40ee44403f50002c464e753db5da454`.
Er meldete ERPNext 16.62.0 und Frappe 16.62.1. Das interne Probe-Netz hatte
eigene Site- und Datenbankressourcen und veröffentlichte keine Ports.

- Sieben Offlineprüfungen für signierte Einrichtung und Schweizer QR-Referenzen.
- Zwei synthetische Sites in separaten MariaDB-Datenbanken mit deutschem und
  englischem Template angelegt. Der Wiederaufruf lieferte dieselbe Site und
  dieselben Zuordnungen. Die DB-Konten wurden in der Probe auf die im Installer
  korrigierte Host-Freigabe gebracht. Je Konto blieben 20 Rechte auf der eigenen
  Datenbank und null globale Rechte. Lesen der anderen Vereinsdatenbank scheiterte.
- Beide Connector-Konten durften Rechnungsentwürfe anlegen. Buchung, Zahlung
  und Benutzerverwaltung blieben gesperrt. Onboarding erstellte keine Rechnungen
  oder Zahlungen.
- Native Referenzprobe mit einem zurückgerollten synthetischen Entwurf. Das
  alte Referenzfeld blieb unverändert. Der erneute Transfer schrieb nichts.
- Native Frappe-HTTP-Probe bestand mit simuliertem Identity-Transport und echten
  RS256-Signaturen. Abgedeckt waren Erstanlage, Wiederverwendung des persönlichen
  Kontos, Einmaligkeit des OAuth-State, Rollenänderung, Anmeldung trotz alter
  Cookie-Löschmarkierung und Sperre beim nächsten Zugriff nach Rollenentzug.

Die zusätzliche Ablöseprobe restaurierte die echte Pi-DEV-Sicherung zweimal.
Der Vorwärtslauf wechselte von ERPNext 16.55.0, Frappe 16.56.0 und
ERPNextSwiss 1.34.1 auf den isolierten ARM64-Kandidaten mit ONFUSE 0.0.6.
Die Prüfung erhielt zwölf Ausgangsrechnungen, zwei Eingangsrechnungen, fünf
Zahlungsbelege, 18 Hauptbuchzeilen und neun Zahlungsjournalzeilen sowie
78 Legacy-Tabellen. Ein Abgleich aller einbezogenen Felder und Dateihashes
bestand. Die Sicherung enthielt zwei File-Metadatensätze und keine lokalen
Anhangdateien. Bankkonten und Banktransaktionen waren in der Quellkopie leer.
ERPNext übernahm vier QR-Referenzen und änderte beim zweiten Lauf keine.
Die synthetische QR-Rechnung erzeugte native PDFs auf Deutsch und Englisch.

Die Ablöseprobe bestätigte das fehlende Budget-Feld für die Steuerziffer CH
nach Installation von ONFUSE und ergänzte es mit derselben Korrektur wie der
DEV-Vereins-Installer. Natives ONFUSE erzeugte für CAMT.053 keine Zeile.
Der ClubUnio-Hook erzeugte für beide CAMT-Formate jeweils eine native Vorschau
mit unverändertem Betrag, Datum und QR-Referenz. Die CSV blieb privat und
der Gastaufruf wurde abgewiesen. Die Testdaten änderten keine Banktransaktion,
keinen Zahlungsbeleg und keinen Hauptbucheintrag.
Ein synthetisches Geschäftsstelle-Konto prüfte CAMT.054 über den separaten
Vorschau-Endpunkt. Der Zugriff auf ein fremdes Gesellschaftskonto und der
Start des nativen Bankauszugimports wurden abgewiesen. Der Endpunkt legte
keinen Dateidatensatz an.
Die gemeinsame Pi-Site läuft weiter auf dem Quellimage.

## Native Gutschrift- und Steuerproben

### Kreditorengutschrift für Spesen

Die Aktion **ERPNext-Spesen vollständig gutschreiben** ist für berechtigte
Personen bei vollständig offenen, bereits gebuchten, steuerfreien
CHF-Spesenrechnungen auf einer verwalteten DEV-Site verfügbar. ERPNext
erzeugt eine separate Kreditorengutschrift mit Bezug zur ursprünglichen
Eingangsrechnung. ClubUnio prüft Verein, Gesellschaft, Lieferant,
Aufwandskonto, Betrag und Belegreferenz. Verknüpfte Zahlungen, weitere
Retouren sowie Bestell-, Waren- und Lagerbezüge sperren den Vorgang.

Die Migration `2026_12_17_100100_erpnext_expense_credits` ergänzt das
Buchungsdatum des Auftrags, die ERPNext-Belegnummer der Gutschrift und
den bestätigten Status **Gutgeschrieben**. Nach einem Verbindungsabbruch
verwendet ClubUnio beim erneuten Ausführen dieselbe Referenz und
dasselbe Buchungsdatum. ERPNext bestätigt die exakte Gegenbuchung im
Hauptbuch und die Zuordnung zur offenen Verbindlichkeit. Die Aktion
erzeugt keine Zahlung. Das ursprüngliche Spesendossier bleibt erhalten.

Die isolierte native Probe buchte für eine Rechnung mit zwei Positionen
eine Gutschrift von CHF 50.25. Der offene Betrag sank auf CHF 0.00. Ein
Wiederholungsaufruf bestätigte denselben Beleg. Die Probe rollte sämtliche
Testbuchungen zurück. Teilgutschriften für Spesen, steuerhaltige Spesen
und Guthaben aus bereits bezahlten Spesen brauchen eine gesonderte Prüfung.

### Artikel und Schweizer Ausgangssteuer

Ein Vereinsadmin hinterlegt auf der Seite **ERPNext-Verbindung** die
gewünschten ERPNext-Verkaufsartikel mit den zugehörigen Schweizer
Ertragskonten. Eine optional erfasste Bexio-Artikel-ID ordnet schon
vorhandene Rechnungspositionen dem ERPNext-Artikel zu. Im ERPNext-Modus
stehen die hinterlegten Artikel direkt in der Positionsmaske zur Wahl.

Für Bruttorechnungen setzt der Verein das CHF-Konto für die Umsatzsteuer und
je Steuercode die Steuerbehandlung, den Satz in Basispunkten und die in der
ERPNext-Gesellschaft eingerichtete Artikelsteuervorlage. Die ausdrücklich
freigegebene Gültigkeit muss Rechnungs- und Buchungsdatum abdecken. Die
Fachverantwortlichen prüfen die Zuordnungen und die Steuerdeklaration des
Vereins vor der Freigabe. Ein früher gespeicherter Bexio-Steuersnapshot kann
über Code, Behandlung und Satz zugeordnet werden. Neue Positionen können
eine ERPNext-Steuerzuordnung auch ohne Bexio-Verbindung erhalten.

Die Migration `2026_12_16_110000_erpnext_invoice_fiscal_snapshot` ergänzt
zwei optionale Spalten. Der Entwurf speichert die bestätigten Artikel,
Konten, Steuersätze und den erwarteten Steuerbetrag. ClubUnio und ERPNext
prüfen die Positionen und die Beträge vor der Buchung. Der Schweizer
QR-Zahlteil verwendet weiterhin den bestätigten CHF-Rechnungsbetrag und
die gespeicherte QRR. Die isolierte native Probe testete drei
Bruttopositionen, die Hauptbuchsteuer von CHF 10.70 bei CHF 310.70 brutto,
PDF-Ausgabe, Storno und die Abweisung eines abweichenden Steuerbetrags.

Bruttorechnungen mit einem Rundungsausgleich auf fünf Rappen bleiben
gesperrt, bis der Verein eine geprüfte Rundungs- und MWST-Buchungsregel
festgelegt hat. Die Probe deckt einen Umsatzsteuer-Sammelaccount, die
vereinbarten Artikelsteuervorlagen und den Buchungsbetrag ab. Sie dient
als technischer Nachweis für diesen Umfang. Steuerdeklaration und
Gutschriften auf steuerhaltige Rechnungen benötigen separate Prüfungen.

Die native Gutschriftprobe verwendet eine vollständig offene, steuerfreie
CHF-Rechnung mit zwei Positionen und einer QR-Referenz. ERPNext belässt die
Rechnung im Status «Gebucht», kehrt ihre Hauptbuchbeträge auf denselben Konten
um und reduziert die Forderung auf null. Die Gutschrift übernimmt keine
Zahlungsreferenz. Der zweite Aufruf liefert denselben Beleg. Ein zweiter
Gutschriftenschlüssel sowie falscher Betrag oder Mandant wurden abgewiesen.
[ERPNext-Dokumentation zu Gutschriften](https://docs.frappe.io/erpnext/credit-note)

Die Teilgutschriftprobe verteilte CHF 19.00 auf zwei Positionen einer
steuerfreien Rechnung von CHF 68.77. Die offene Forderung betrug danach
CHF 49.77. Für eine vollständig durch Bareingang ausgeglichene Testrechnung
war derselbe Teilbetrag nach der Buchung als Kundenguthaben im nativen
Zahlungsabgleich verfügbar. Der Beleg des ursprünglichen Zahlungseingangs
blieb erhalten. Die Gutschrift erzeugte keinen Zahlungsbeleg und löste keine
Rückerstattung aus. Ein erneuter Aufruf mit derselben Referenz prüfte den
gebuchten Betrag.

Die isolierte Probe für eine teilbezahlte Rechnung über CHF 68.77 mit
gebuchten CHF 20.00 bestätigte drei Fälle. Eine Gutschrift über CHF 19.00
liess CHF 29.77 offen. CHF 48.77 glichen die Forderung genau aus. Von
CHF 60.00 blieben nach dem Ausgleich CHF 11.23 als Kundenguthaben verfügbar.
Erneute Aufrufe lieferten denselben Beleg. Der Austausch des ursprünglichen
Zahlungsbelegs durch einen anderen Beleg mit gleichem Betrag machte den
Auftrag ungültig. Die Probe rollte alle Buchungen zurück. Der Ablauf
unterstützt eine Gutschrift pro Rechnung.

Eine separate ERPNext-Probe mit drei Artikeln prüfte inklusive 8.1 %, 2.6 %
und 0 % auf einer Rechnung. Der Betrag von CHF 310.70 enthielt CHF 10.70, die
ERPNext auf das Steuerkonto buchte. Für die Freigabe dieses Ablaufs in ClubUnio
stehen die verbindliche Zuordnung zum ERPNext-Katalog, Schweizer
Abrechnungskennziffern und der Abgleich der Fünfrappenrundung aus.
[ERPNext-Dokumentation zu inklusiver Steuer](https://docs.frappe.io/erpnext/tax-inclusive-accounting)

## Importierte Kundenvorschüsse zuordnen

Im isolierten DEV-Pool kann der Operator einen bereits gebuchten
Bexio-Kundenvorschuss anhand seines Eintrags im bestätigten Eröffnungsplan
zuordnen. Die gültige QRR- oder SCOR-Referenz muss im Plan genau eine positive
Rechnung desselben Kunden und Debitorenkontos identifizieren. ERPNext
gleicht den vollständigen verfügbaren Vorschuss mit dem offenen Betrag
dieser Rechnung ab.

Der Aufruf im DEV-Operator-Container zeigt die geplante Zuordnung und den
verbleibenden Rechnungsbetrag.

```sh
python /opt/clubunio/bexio_customer_advance.py \
  --site-id "$ADVANCE_SITE_UUID" --tenant "$ADVANCE_TENANT_ID" \
  --plan "$ADVANCE_OPENING_PLAN" --sha256 "$ADVANCE_PLAN_SHA256" \
  --advance "$ADVANCE_OPENING_JOURNAL"
```

Mit `--apply` schreibt ERPNext die Zuordnung im bestehenden Beleg und im
Zahlungsbuch. Eine Wiederholung liefert `already_allocated`, sobald beide
das bestätigte Paar und den genauen Betrag belegen.

Für die spätere Prüfung dieselben Site-, Mandanten- und Planparameter mit
`--verify-import` verwenden. Die historische Prüfung bezieht sich auf die
ursprünglichen Importbelege und akzeptiert eindeutig belegte Zuordnungen aus
diesem Ablauf. Unbekannte Änderungen am offenen Betrag blockieren die Prüfung.
Die Erstbuchung mit `bexio_opening_import.py` verlangt weiterhin einen leeren
Zielbestand und gleicht alle Eröffnungsbuchungen ab.
