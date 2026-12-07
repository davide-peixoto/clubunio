# ClubUnio Integrationsplattform und Adapter Startpaket

## Abgenommener Accounting-Stand (07.12.2026)

Die erste zentrale Buchhaltungsverwaltung ist auf DEV, Stage und PROD
abgenommen. Der folgende Entwicklungsplan dokumentiert zusätzlich frühere
Ausbaustände und noch offene Adapterziele; diese sind keine allgemeine
Produktionsfreigabe für Zahlungsanbieter.
[Verbindlicher Accounting-Vertrag und Abnahme](CLUBUNIO-ACCOUNTING-PLATFORM-20261207.md).

### Kanonische Referenzen im Modus `accounting`

Die Plattform übernimmt den bereits gewählten Vereinsanbieter als Referenz;
`tenant_settings` bleibt die einzige kanonische Credentialquelle. Keine
Secretkopie, automatische Neuautorisierung oder Anbieterumschaltung findet statt.
Adapter delegieren erste fachlich erlaubte Übertragungen an die bisherigen
Dienste; deren Firmenbindungen, Rollen, Claims, Journale und Wiederholungsregeln
bleiben erhalten. Die Anzeige prüft die lokale Referenz, keine Liveverbindung.

Allgemeines Framework und Accounting haben getrennte Freigaben. Die Release-CLI
kann vor Aktivierung des Accounting-Schalters übernehmen; identische Wiederholung
ändert weder Revision noch Audit. Die UI benötigt Accounting-Freigabe,
Plattformadministration und Begründung. Eine manuelle erneute lokale Prüfung
einer unveränderten übernommenen Verbindung erzeugt einen eigenen Auditbeleg
in derselben Transaktion, ohne Credential-/Revisionsänderung. Ohne aktiven
Anbieter wird keine erfolgreiche Neuprüfung vorgetäuscht.

Normale Bexio-Tokenrotation erhält die Referenz; neue Autorisierung oder geänderte
Quellenbindungen benötigen ausdrückliche Prüfung. Rücknahme entfernt nur die
neue Referenz, niemals setzt sie ältere OAuth-Tokens zurück. ClubUnio-eigenes
ERPNext bleibt ein eigener Plattformdienst mit lesender Konfigurationsanzeige,
keine künstliche Vereinsverbindung. PROD-Frameworkaktivierung öffnet weder
Simulationen noch Zahlungs-Sandbox oder Paygates.

## Frühere Entwicklungsplanung und weitere Ausbaustufen

Stand: 07.12.2026. Status: Technischer Entwicklungsplan; unabhaengig vom Go-live.

Erster lokaler Implementierungsstand: zentrale Verbindungen, persistente
Simulationsversuche, Bexio-/ERPNext-Adapterbruecken und vier Zahlungsadapter mit
Offlinevertraegen sowie App-Aktion umgesetzt. RaiseNow-Hub-Eingangsvertrag und
HMAC zusaetzlich offline geprueft; keine Hosted-Checkout-Freigabe. Native DEV-Auslieferung abgenommen; Gesamtpruefungen laufen.
[Exakter Umfang und verbleibende Arbeit](CLUBUNIO-INTEGRATION-PLATFORM-DEV-20261206.md).
Die folgenden Zielpakete bleiben massgeblich; eine Simulation erfuellt keine
Sandbox- oder Produktivabnahme.

## Gemeinsames Zahlungsfundament auf DEV (07.12.2026)

Kontenbindung, unveraenderliche Transaktionszuordnung und dauerhafter
Ereigniseingang fuer Stripe/Payrexx sind im Simulationsmodus implementiert.
Rechnungsversuche sind optional angebunden; Lease, Wiederholung, Konflikte,
Absturz-Rollback und zentraler Replay sind geprueft. Echte HTTP-Transporte und
oeffentliche Webhooks folgen separat.
[Implementierung und Abnahme](CLUBUNIO-PAYMENT-EVENTS-DEV-20261207.md).

## Verbindliche Erweiterung: Verwendungszwecke (07.12.2026)

Zahlungsanbieter und Onlinezahlungsfreigabe werden je Mandant, Umgebung und
Verwendungszweck getrennt eingestellt. Ein globaler Zahlungsanbieter pro Verein
genuegt nicht. Mitgliederbeitraege, allgemeine Rechnungen und Sponsorenlauf
muessen verschiedene Anbieter verwenden oder Onlinezahlungen einzeln ausschalten
koennen. Zweck-Policies, zentraler Resolver, DE/EN-Konfiguration und die bestehende
App-Rechnungssimulation sind auf DEV implementiert. Sponsorenlauf hat einen eigenen
konfigurierbaren Zweck; sein aktiver Onlinezahlungsablauf folgt separat.
Details, Grenzen und Abnahmekriterien stehen in Abschnitt3.1.

## Aktueller Entwicklungsfokus

Vorrang haben Framework, zentrale Integrationsverwaltung pro Mandant und technisch
pruefbare Adapter. Anbieter-Testzugaenge sind keine Voraussetzung fuer die
Offline-Entwicklung. Am07.12. wurde SumUp separat mit bestaetigtem Sandboxkonto
auf Erfolg und Ablehnung geprueft; der Payrexx-API-Zugang funktioniert, seine
Zahlungsmethoden melden jedoch prod. Damit ist keine Payrexx-Zahlungssandbox oder
App-Transportfreigabe belegt. Secrets gehoeren nicht in diesen Plan.
Salesmaterial, Vertragsabklaerungen,
native Anbieterabnahmen und produktive Aktivierungen sind nachgelagert. Fuer den
Go-live von SV Sissach entsteht daraus keine Abhaengigkeit.

Die Plattformverwaltung richtet Verbindungen, Zuordnungen, Routing und erlaubte
Faehigkeiten je Mandant ein. Vereine erhalten eine lesende Statusansicht und nutzen
freigegebene Fachaktionen gemaess ihren Rechten. Technische Selbstverwaltung durch
Vereine ist im Startpaket nicht vorgesehen. Eine spaetere persoenliche
Anbieterautorisierung durch den Verein bleibt moeglich; Vertrags- und
Auszahlungskonten gehoeren weiterhin zum jeweiligen Verein.

Naechste technische Schritte:

1. Bestehende Dienste, Rechte, Transferledger und Datenmodelle inventarisieren.
2. Fachvertraege, Faehigkeiten und getrennte Verbindungszustaendigkeiten definieren.
3. Additive Persistenz, Auftragsverarbeitung und zentrale Mandantenverwaltung bauen.
4. Bexio und ERPNext schrittweise unter Erhalt ihrer Schutzregeln adaptieren.
5. RaiseNow zuerst mit synthetischen Eingangsdaten implementieren; Stripe als
   zweiten Architekturtest, danach Payrexx, SumUp und Worldline Saferpay.
6. Gemeinsame Offline-Vertragstests und DE/EN-Abnahme abschliessen.

Ohne Testzugaenge werden Providertransporte simuliert. Adapter erhalten maximal
den belegten Status implementiert/offline geprueft. Nicht bestaetigte API-Details
werden als offene Adaptervoraussetzungen dokumentiert. Keine Livezugriffe als
Ersatz fuer fehlende Testumgebungen und keine automatische PROD-Aktivierung.

ClubUnio soll Vereinen die freie Kombination ihrer Buchhaltung und Zahlungsanbieter
ermoeglichen. Das Startpaket umfasst Bexio, ERPNext sowie RaiseNow, SumUp, Stripe, Payrexx und
Worldline Saferpay. Der Aufbau erfolgt parallel zum Kundenstart von SV Sissach.
Bestehende Ablaufe bleiben bis zu einer separat abgenommenen Migration erhalten.

Die vermutete Abdeckung von 60 Prozent der Vereine ist eine Vertriebshypothese,
keine belegte Marktkennzahl. Sie wird anhand qualifizierter Interessenten geprueft.
Dieser Plan ist keine Freigabe fuer SaaS-Betriebsumstellungen, externe Schreibaktionen,
echte Bankzahlungen oder produktive Aktivierungen.

## 1 Ausgangslage und Zielumfang

| Baustein | Dokumentierter Bestand | Ziel im Startpaket |
| --- | --- | --- |
| Bexio | Kontakte, Katalog, Rechnungsimport, Abgleich und geschuetzte Transferablaeufe; echte Stage-Transferabnahme und produktive Freigabe noch offen | Bestehende Dienste hinter gemeinsamen Adaptervertrag stellen und dokumentierte Schutzpruefungen erhalten |
| ERPNext Vereinsbuchhaltung | DEV-Sandbox fuer Kontakte, Rechnungsentwuerfe, steuerfreie Spesen und Teilzahlungsstatus vorhanden | Vereinsadapter mit Versionen, Gesellschaftsbindung und expliziten Faehigkeiten |
| ERPNext ClubUnio Betrieb | Eigene Kunden- und Supportanbindung | Eigenstaendiger Betreiberbereich; keine Vererbung von Zugangsdaten oder Finanzrechten an Vereine |
| Fuenf Zahlungsadapter | In diesem Plan neu vorgesehen; keine Verfuegbarkeitszusage | Einheitlicher Online-Zahlungsablauf, verifizierte Statusverarbeitung und kontrollierte Rueckerstattung |

Lokale Grundlagen: [Bexio-Transfer](CLUBUNIO-AGENT-BEXIO-20261204.md),
[PROD-Rechnungspruefung](CLUBUNIO-AGENT-BILLING-PROD-20261204.md),
[ERPNext Vereinsbuchhaltung](CLUBUNIO-ERPNEXT.md),
[ERPNext Betreiberanbindung](CLUBUNIO-OWNER-ERPNEXT-SUPPORT-20261204.md).
Bestandsabnahmen gelten jeweils nur fuer die dort beschriebenen Umgebungen und Funktionen.

SV Sissach verwendet RaiseNow bereits laut Betreiberangabe. RaiseNow wird deshalb
als erster Zahlungsadapter priorisiert. Die vom Betreiber als interessant bewerteten
Kosten werden in P0 anhand des bestehenden Vertrags, der Gebuehren und des
benoetigten Schnittstellenzugangs geprueft; daraus folgt keine allgemeine Preiszusage.

Das erste Paket konzentriert sich auf Vereinsrechnungen, einmalige Spenden und Online-Zahlungen
in CHF. Waehrung und Land werden im Kern explizit modelliert; weitere Waehrungen
werden erst nach eigener Abnahme aktiviert. Abonnemente, Terminalsteuerung,
automatische Bankauszahlungen, vollstaendige Finanzbuchhaltung und universelle
bidirektionale Synchronisation sind spaetere Ausbaustufen.

## 2 Architektur des Frameworks

Die Umsetzung bleibt als abgegrenztes Modul im bestehenden Laravel-Backend.
App, Web und Assistent verwenden gemeinsame Fachaktionen; Anbieterlogik bleibt
in Adaptern. Es entstehen keine separaten Projektkopien und zunaechst kein Microservice.

| Schicht | Verantwortung |
| --- | --- |
| Fachkern | Rechnungen, Beitraege, Zahlungsverpflichtungen und fachliche Freigaben |
| Integrationsdienste | Datenhoheit, Routing, Berechtigungen, dauerhafte Auftraege und Konflikte |
| Adapter | Authentifizierung, Payloads, Statusmapping und Anbieterbesonderheiten |
| Infrastruktur | Queue, Outbox, Ereigniseingang, Rate Limits, Wiederholungen und Monitoring |

Zahlungs- und Buchhaltungsvertraege bleiben getrennt. Der gemeinsame Teil umfasst
Verbindungstest, Faehigkeiten, Diagnose und Versionsangaben. Beispielhafte
Faehigkeiten sind `accounting.invoice.create_draft`, `accounting.invoice.read`,
`accounting.contact.upsert`, `payment.checkout.create`, `payment.read`,
`payment.refund`, `payment.settlement.read` und `payment.incoming.read`.
Fundraising-Merkmale wie Kampagnenbezug sind getrennte optionale Faehigkeiten.

Eine Faehigkeit traegt Einschraenkungen zu Waehrung, Land, Dokumenttyp,
Uebertragungsrichtung, API-Version und benoetigten Haendlerrechten. Ein Adapter
unterstuetzt nur ausdruecklich implementierte und abgenommene Kombinationen.

## 3 Verbindungen und Datenmodell

Ein Adapter ist eine Produktintegration; eine Verbindung bindet ein konkretes
Vereinskonto ein. Mehrere Zahlungsanbieter je Verein sind vorgesehen. Fuer den
Start bleibt genau ein aktives Buchhaltungsziel je Rechnungsbereich erhalten.
Historische Verbindungen bleiben fuer bestehende Belege lesbar.

### 3.1 Verbindliches Routing je Verwendungszweck

Zunaechst werden die sprachunabhaengigen Zwecke `membership_fee`,
`general_invoice` und `sponsor_run` eingefuehrt. Weitere Module registrieren
eigene stabile Zwecke am gemeinsamen Vertrag. Die Auswahl erfolgt serverseitig
aus der belegten Fachquelle, niemals aus Freitext, dem Buchhaltungsanbieter oder
einem vom Client frei gewaehlten Provider. Unbekannte oder gemischte Quellen
brauchen eine eindeutige fachliche Zuordnung und werden bis dahin gesperrt.

| Beispielkonfiguration eines Mandanten | Onlinezahlung | Zahlungsziel |
| --- | --- | --- |
| Mitgliederbeitraege | Aus | Kein Online-Checkout; bestehender Rechnungs-/Ueberweisungsweg |
| Allgemeine Rechnungen | Ein | Eigene SumUp-Verbindung |
| Sponsorenlauf | Ein | Eigene Payrexx-Verbindung, nur fuer abgenommene Faehigkeiten |

Alternativ koennen Mitgliederbeitraege und allgemeine Rechnungen denselben
Anbieter verwenden, waehrend Sponsorenlaeufe einen anderen erhalten. Derselbe
Anbieter darf mehreren Zwecken zugeordnet sein; die Regeln bleiben unabhaengig.
Die Anbieternamen im Beispiel sind keine Freigabe konkreter Zahlungsfunktionen.

Geplanter Policy-Schluessel ist `(tenant_id, environment, purpose, capability)`.
Zahlungsregeln enthalten Onlinezahlungsmodus, konkrete `connection_id`, erlaubte
Zahlungsarten und Aktionen, Gueltigkeit und Revision. Verbindungen und Secrets
werden wiederverwendet statt fuer jeden Zweck kopiert. Die Buchhaltungszuordnung
wird unabhaengig davon nach Rechnungsbereich aufgeloest; ein PSP-Wechsel aendert
keine Bexio-/ERPNext-/weitere Buchhaltungsverbindung. Pro Beleg bleibt genau ein
fuehrendes Rechnungssystem festgelegt.

Verbindliche Aufloesung:

1. Globale Betriebs-/Umgebungssperren und Rechte pruefen.
2. Explizite Zweckregel auswerten: `disabled` sperrt jede neue Onlinezahlung,
   `enabled` verlangt eine konkrete passende Verbindung. Optionales `inherit`
   uebernimmt einen ausdruecklich konfigurierten Mandantenstandard.
3. Ein fehlender oder deaktivierter Standard bedeutet aus. Explizites `disabled`
   darf niemals auf den Standard oder einen anderen Anbieter zurueckfallen.
4. Mandant, Umgebung, Status, Haendlerkonto, Waehrung, Zahlungsart und benoetigte
   Faehigkeit der Verbindung pruefen. Ein fehlendes/ungeeignetes Ziel sperrt den
   Vorgang mit fachlichem Handlungsbedarf statt einen anderen Provider zu waehlen.
5. Effektive Regel, Zweck, Policy-Revision, Verbindung und externe Kontenbindung
   beim Zahlungsversuch dauerhaft speichern. App, Web, Public-Zusage und Worker
   benutzen denselben Resolver. Ein ausgeblendeter Button ersetzt keine POST-Pruefung.

Ein fachlich bestaetigter Rundenbeitrag benoetigt je nach Variante Checkout,
Zahlungsmittelfreigabe oder Betragsreservierung samt spaeterer Belastung. Ein
bereiter einfacher Checkout allein belegt diese Faehigkeiten nicht. Formel,
Obergrenze, Zeitpunkt und Zahlungsfreigabe werden an die konkrete Verbindung und
das Haendlerkonto gebunden. Ohne passende Faehigkeit bleibt der offen ausgewiesene
Rechnungs-/Zahlungslinkweg; keine stillschweigende automatische Belastung.

Eine Konfigurationsaenderung gilt fuer neue Versuche. Bereits gestartete Checkouts,
Zahlungsfreigaben, Reservierungen und Zahlungen bleiben ihrer urspruenglichen
Verbindung zugeordnet; Wiederholungen wechseln den Anbieter nicht. Vor einem noch
nicht ausgefuehrten Zahlungs-POST prueft der Worker Rechte und aktuelle Sperren
erneut. Ein Providerwechsel erfordert gegebenenfalls eine neue Sponsorfreigabe,
kein Uebertragen eines gespeicherten Zahlungsmittels auf ein anderes Konto.
Verifizierte Rueckmeldungen, Abgleich und Historie bleiben auch nach Abschalten
der neuen Onlinezahlungen verfuegbar. Freigabe von Reservierungen und Erstattungen
folgen eigenen Rechten und Workflows.

Onlinezahlung aus beendet weder Beitragserhebung noch Rechnungsstellung,
Buchhaltungsabgleich oder den vorgesehenen Offline-Zahlungsweg. Eine spaetere
anlassbezogene Ausnahme ist eine ausdrueckliche, berechtigte und auditierte
Erweiterung; sie darf die uebergeordnete Sperre nicht unbemerkt umgehen.

Implementiert auf DEV: `PaymentRouting` ersetzt die Auswahl nach Verbindungs-ID.
Ohne ausdruecklichen Zweck liefert auch `IntegrationConnections::readyPayment`
kein Ziel. `InvoicePaymentPurpose` liest die echte Rechnungskategorie und aktive
Beitragsmarkierungen; leere, gemischte, fremde oder unbekannte Quellen bleiben
gesperrt. `InvoicePaymentService` verwendet fuer Metadaten und POST dieselbe Policy.
`RoutedPaymentAttempts` prueft unter Mandanten-/Policy-/Verbindungs-/Konten- und
Quellsperren erneut die Bindung, Rechnungsrevision und den frischen Zahlbetrag.
Eine separate verschluesselte, unveraenderliche Zuordnung sichert den urspruenglichen
Versuch. Nach Routing-, Konten-, Rechnungs- oder Betragswechsel bleibt ein bereits
gebundener Vorgang zur Klaerung gesperrt; es entsteht kein zweiter Versuch. Alte
Versuche ohne Zuordnung werden ebenfalls nicht automatisch neu gestartet.

Migrationen `2026_12_07_020000_payment_routing` und `020010_payment_attempt_routes`
legen zwei Tabellen und zusammengesetzte Scope-Constraints an. Der Altledger
behaelt SELECT/INSERT; die neue Zuordnung ebenfalls. Rueckbau mit gespeicherter
Policy-/Versuchshistorie ist bewusst gesperrt. Bestehende Verbindungen erzeugen
keine automatischen Freigaben; jede Zuordnung braucht eine explizite Einrichtung.

Der aktuelle Umfang ist Simulation: keine neuen Anbietertransporte, keine echte
Belastung, keine Rechnungserstellung, kein Buchhaltungswechsel und kein Versand.
Reservierung, Tokenisierung, Capture und spaetere Belastung werden mangels
implementierter Faehigkeit abgewiesen. Zahlungsartenfilter und zeitlich gueltige
Policies bleiben weitere Ausbauschritte. Der gemeinsame Guard ist fuer kuenftige
Public-/Worker-Zahlungsablaeufe vorbereitet; solche neuen Transporte sind nicht
Teil dieser Auslieferung. Fachberechtigungen bleiben Pflicht des aufrufenden Dienstes.

| Geplanter Baustein | Inhalt |
| --- | --- |
| Adapterkatalog | Stabile Kennung, Version, Konfigurationsschema und Faehigkeiten |
| Verbindungen | Verein oder expliziter Betreiberbereich, Umgebung, externe Firma, Status, verschluesselte Credentials |
| Routing | Verbindung je Zweck, Gueltigkeit und erlaubte Aktionen |
| Objektzuordnungen | Interne ID, externe ID, Verbindung, Objekttyp, unveraenderliche Referenz |
| Auftraege und Versuche | Auftragsschluessel, Payload-Version, Hash, Status, Fehlerklasse, Wiederholung und Korrelation |
| Ereigniseingang und Outbox | Dauerhafte Annahme, Dublettenschutz und nachholbare Verarbeitung |
| Abgleich und Konflikte | Erwarteter/ermittelter Stand, Ursache, Bearbeitung und Audit |
| Zahlungstransaktionen | Brutto, Waehrung, Rueckerstattung, Gebuehren und Auszahlungszuordnung mit Herkunft |

Bestehende Transferledger werden zuerst angebunden, nicht durch einen zweiten
unabhaengigen Schreibpfad ersetzt. Eindeutigkeit gilt mindestens pro Verbindung,
Objekttyp und externer ID. Geld wird mit festgelegter Dezimalpraezision beziehungsweise
kleinsten Waehrungseinheiten verarbeitet; keine Float-Arithmetik.

## 4 Datenhoheit und sichere Ausfuehrung

Im Startmodell fuehrt ClubUnio Mitgliedschaft, Beitragsentscheid und freigegebenen
Rechnungsinhalt. Die Buchhaltung fuehrt externe Belegnummer und Buchungsstatus.
Der Zahlungsanbieter bestaetigt die Zahlung; die Buchhaltung bestaetigt deren Verbuchung.
Importierte externe Rechnungen behalten ihre externe Datenhoheit. Bezahlstatus,
Buchungsstatus und Auszahlung werden getrennt angezeigt.

Auftrag und lokale Aenderung werden transaktional mit einer Outbox gespeichert.
Nach Timeout oder unklarem Ergebnis wird zuerst anhand der stabilen Referenz
gesucht. Ohne sichere Klaerung bleibt erneutes Erstellen gesperrt. Rueckmeldungen
werden signaturgeprueft oder anhand der Anbieter-API verifiziert; eine Browserrueckkehr
setzt niemals allein den Bezahltstatus. Periodischer lesender Abgleich faengt
fehlende oder falsch geordnete Ereignisse auf, soweit der Anbieter diesen erlaubt.
Saferpay untersagt kontinuierliches Polling: PaymentPage Assert wird gezielt durch
Browserrueckkehr oder die serverseitige Benachrichtigung ausgeloest. Fehlerbehandlung
und gezielte Wiederaufnahme folgen den dokumentierten Behavior-/RetryIndicator-
Regeln; kein generischer Pollingjob fuer diesen Adapter.

Ein Vorgang besitzt genau einen aktiven Ausfuehrer, auch beim Wechsel vom Altpfad
zum Framework. Rueckerstattungen erfordern eine eigene Berechtigung, Bestaetigung
und Pruefung des noch erstattbaren Betrags. Mehrfachzahlungen, Teilzahlungen,
Rueckbuchungen und widerspruechliche Quellen erzeugen nachvollziehbare Fachfaelle.
Ein PSP-Zahlungseingang erzeugt nicht automatisch eine zweite Buchhaltungszahlung,
wenn deren Bankimport denselben Eingang bereits verbucht hat.

Extern gestartete Zahlungen, etwa ueber bestehende RaiseNow-QR-Codes oder PayLinks,
werden auch ohne vorherigen ClubUnio-Zahlungsauftrag angenommen. Ihre Herkunft
und Referenzen bleiben erhalten. Beitraege, Spenden und Veranstaltungseinnahmen
werden getrennt klassifiziert. Nur eine eindeutige bestaetigte Zuordnung darf eine
Rechnung ausgleichen; unbekannte Eingaenge landen zur manuellen Klaerung.
Spenderdaten erzeugen weder automatisch Mitgliedschaften noch ersetzen sie Stammdaten.

## 5 Buchhaltungsadapter

### Bexio

1. Bestehende Verbindungs-, Kontakt-, Rechnungs- und Abgleichdienste inventarisieren.
2. Vorhandene Firma, OAuth-Bindung, externe IDs und Transferclaims unveraendert uebernehmen.
3. Kontaktzuordnung, vollstaendig geprueften Rechnungsentwurf und Statuslesen anbieten.
4. Vorhandene Importablaeufe mit Herkunft und Konfliktregeln einordnen.
5. Gutschriften, Zahlungsbuchungen und Versand als getrennte Faehigkeiten behandeln;
   sie gehoeren erst nach eigener Abnahme zum freigegebenen Umfang.

Abnahme: vollstaendiger Empfaenger-/Positions-/Steuer-/Betragsvergleich, falsche
Firma, abgelaufener Token, Timeout nach Anlage, Mehrfachtreffer, Teilzahlung und
unveraenderte Altbelege. Bestehende Schutzregeln duerfen nicht vereinfacht werden.

### ERPNext Vereinsbuchhaltung

1. Vorhandene Vereinsdienste hinter den Buchhaltungsvertrag stellen.
2. Gesellschaft, Namespace, ERPNext-/Frappe-Version, Konten, Artikel und Steuern binden.
3. Kunden/Lieferanten, Rechnungsentwurf und Statusabgleich fuer vorhandenen CHF-Umfang integrieren.
4. Bestehende steuerfreie Spesen als optionale, getrennt abgenommene Faehigkeit anbieten.
5. Eindeutige Referenzfelder und Schweizer Erweiterungen beim Verbindungstest pruefen.

Abnahme: falsche Gesellschaft, fehlende eindeutige Felder, Referenzsuche nach Timeout,
QR-Referenzerhalt, Teilzahlung, zurueckgenommene Zahlung und getrennte Betreiberrechte.
Der Adapter verspricht keine Kompatibilitaet mit jeder ERPNext-Installation.

## 6 Zahlungsadapter

Alle fuenf Adapter erhalten einen gemeinsamen Basistest fuer ihre freigegebenen
Faehigkeiten: Checkout oder extern gestarteter Zahlungseingang, Rechnungs-/Zweckbezug,
erfolgreich/fehlgeschlagen/abgebrochen/ausstehend, verifizierte Rueckmeldung,
Wiederholung, doppelte Ereignisse und kontrollierte volle/teilweise Rueckerstattung,
soweit das konkrete Produkt diese unterstuetzt. Gebuehren und Auszahlungen werden
nur als verfuegbar angeboten, wenn deren API-Abgleich tatsaechlich implementiert ist.

| Adapter | Geplanter erster Umfang | Besondere Klaerung vor Pilot | Spaeter |
| --- | --- | --- | --- |
| RaiseNow | Zuerst lesender Eingang-/Referenzabgleich, danach eindeutige Zuordnung von Beitraegen, Spenden und Veranstaltungseinnahmen; Zahlungslinks nach Produktabnahme | Bestehenden SV-Sissach-Vertrag, Hub-/Touchpoint-Produkt, API-/Webhook-Zugang, Referenzen, Gebuehren, Auszahlungen und Rueckerstattungsweg pruefen | Wiederkehrende Spenden und weitere Fundraising-Funktionen |
| SumUp | Hosted Checkout, Statusabruf, verifizierte Webhooks und Rueckerstattung | Schweizer Online-Zahlungsarten inklusive TWINT, API-Konditionen und Kontoberechtigungen separat bestaetigen | Solo/Cloud-API und Terminalablaeufe |
| Stripe | Hosted Checkout, Zahlungsstatus, signierte Ereignisse und Rueckerstattung | Kontomodell fuer mehrere Vereine, benoetigte Connect-/OAuth-Freigaben und lokale Methoden pruefen | Wiederkehrende Zahlungen und Terminal |
| Payrexx | Gateway-Checkout, Statusabruf, verifizierte Ereignisse und Rueckerstattung | Verfuegbare Methoden je Instanz, Tarif und Vertrag pruefen | Weitere Gateway-Funktionen und Abonnemente |
| Worldline Saferpay | Payment Page, Assert, Capture soweit erforderlich, Status und Refund | Exaktes Saferpay-Produkt, Customer-/Terminal-Bindung, Lizenz und Akzeptanzvertraege pruefen | Weitere Worldline-Produkte und physische Terminals |

Die Bezeichnung SIX Payments wird im Verkauf aufgenommen und dem tatsaechlichen
Vertrag/Produkt zugeordnet. Ein Saferpay-Adapter deckt nicht automatisch saemtliche
Worldline-/SIX-Vertraege oder Terminals ab. TWINT ist eine Zahlungsmethode und
keine pauschal zugesicherte Faehigkeit aller fuenf Adapter.

Die Auszahlung soll direkt vom Anbieter an den Verein erfolgen. Der technische
Autorisierungsweg wird pro Anbieter geprueft; direkte Auszahlung schliesst die
Notwendigkeit einer Plattformregistrierung beim Anbieter nicht aus.

### RaiseNow als erster Praxisfall

P0 erfasst vorhandene QR-Codes, Zahlungslinks, Zweckreferenzen und Buchhaltungsablaeufe
von SV Sissach. Bestehende Links werden nicht ersetzt. Der erste Prototyp arbeitet
mit bereinigten Beispielen und synthetischen Daten. Ein spaeterer lesender
Bestandsabgleich benoetigt eine gesonderte Zugangsfreigabe und aendert keine
Buchungen oder Zahlungseinstellungen. Die Umsetzung klaert auch, welche Daten
der vorhandene Tarif tatsaechlich bereitstellt.

Vor dem Pilot werden doppelte Ereignisse, fehlende Referenzen, anonyme Spenden,
abweichende Betraege und Nettoauszahlungen mit Gebuehren getestet. Ein zweiter
Adapter, vorgeschlagen Stripe, prueft danach die Unabhaengigkeit des Frameworks.
SV Sissach bleibt ein moeglicher, separat freizugebender Pilot; sein Kundenstart
ist nicht vom Adapter abhaengig.

### RaiseNow Erweiterung anhand der Integrationsdokumentation

Der bestehende DEV-Adapter simuliert eingehende Zahlungen. Die offizielle Anleitung
beschreibt darueber hinaus `POST /payments` fuer die Zahlungsinitialisierung.
Dieser aktive Ablauf ist inzwischen als separate Offline-Simulation implementiert
und wird nicht mit dem vorhandenen lesenden Vertrag gleichgesetzt. Tokenverwaltung
und zentraler DEV-Simulator sind ebenfalls implementiert. Produktive Transporte,
Webhook-Inbox und Backoff bleiben offen.
[Umsetzung und Abnahme](CLUBUNIO-RAISENOW-INITIALIZATION-DEV-20261206.md).

- Initialisierungsvertrag mit explizit gebundenen `account_uuid` und `profile`,
  passendem `test_mode`, Betrag in Minor Units, Waehrung und Rueckkehradresse.
  Die Referenz bleibt in dokumentierten Custom Parameters erhalten.
- Antwortvertrag fuer `objects.payment_uuid`, `payment_status` und `reason` sowie
  `action.action_type=none` oder `redirect`. Redirectziele brauchen vor einer
  spaeteren App-Freigabe eine gepruefte Vertrauensregel. Rueckkehr-Queryparameter
  bestaetigen keine Zahlung; dafuer werden verifizierte Ereignisse/Statusabfragen verwendet.
- Transportvorbereitung mit HTTPS und `Accept-Encoding: gzip`. Client Credentials
  bleiben serverseitig. Bearer Tokens werden pro autorisiertem Credential-Kontext
  gecacht, anhand von `expires_in` rechtzeitig erneuert und nach 401 kontrolliert
  ersetzt. Kein OAuth-Refresh-Token-Grant und keine Tokenanforderung je API-Aufruf.
- Webhooks werden bevorzugt. Suchabfragen sind eventual consistent und daher
  keine sichere Sofortbestaetigung nach einer Anlage. Ein Abgleich wird gezielt,
  paginiert und mit begrenzter Parallelitaet ausgefuehrt; temporaere Fehler
  erhalten zunehmende Wartezeiten statt enger Wiederholungsschleifen.
- Authentifizierungserneuerung und Wiederholung eines Zahlungsvorgangs bleiben
  getrennt. Nach unklarem Ergebnis darf kein blinder zweiter Zahlungs-POST entstehen.
  Die Anfangsstufe startet weder automatische erneute Belastungen noch Abonnemente.

Offline-Abnahme: Token-Wiederverwendung/-Ablauf/401, Pflichtheader, fremdes
Konto/Profil, Testmodus, Minor Units, Pending ohne Aktion, Redirect, Succeeded,
Failed, ungueltige Rueckkehrparameter, doppelte Ereignisse, verzoegerte Suchtreffer
und Backoff. Die Simulation verarbeitet keine echten Karten-/Bankdaten und ruft
keinen Zahlungsanbieter auf. Die vorhandene App-Checkout-Sperre fuer RaiseNow
bleibt bis zur separaten Implementierung und Abnahme erhalten.

Aktuelle Grundlagen: [Payment APIs](https://docs.raisenow.com/partner-integrations/payments.md),
[Authentifizierung](https://docs.raisenow.com/partner-integrations/authentication.md),
[Pflichtheader](https://docs.raisenow.com/partner-integrations/important-headers.md),
[Integrationsstrategien](https://docs.raisenow.com/partner-integrations/integration-strategies.md)
und [Fair Use](https://docs.raisenow.com/partner-integrations/fair-use.md).

## 7 Verwaltung und Betrieb

Unter Plattform / Mandant / Integrationen verwalten berechtigte Plattformpersonen
Katalog, Verbindungen, Einrichtungspruefung, Aufgabenverteilung, Uebertragungen und
Handlungsbedarf. Vereinsverantwortliche sehen Verbindungsstatus, freigegebenen
Funktionsumfang und fachlichen Handlungsbedarf, ohne technische Konfiguration
oder Zugangsdaten bearbeiten zu koennen.
Konfiguration, Finanzaktionen und Supportdiagnose besitzen getrennte Rechte.
UI, Validierungen, Hilfetexte und Nachrichten werden in DE/EN umgesetzt.

Die zentrale Maske zeigt pro Verwendungszweck Onlinezahlung aus/ein/Standard,
konkrete Verbindung, Zahlungsarten und erlaubte Aktionen. Eine Vorschau zeigt die
effektive Regel einschliesslich geerbtem Standard und erklaert Sperrgruende.
Aenderungen brauchen passende Plattformrechte, Revision und Audit; Vereine sehen
den fuer sie freigegebenen Stand. Zahlungs- und Buchhaltungsrouting bleiben separat.

Credentials bleiben verschluesselt und werden weder in Logs noch in Browser/App
ausgegeben. Tokenrotation, Widerruf und Verbindungsstilllegung erhalten eigene
Ablaeufe. ERPNext-Zieladressen benoetigen Schutz gegen unerlaubte interne Zugriffe.
Logs enthalten nur erforderliche Daten; Aufbewahrung und Loeschregeln werden vor
dem Pilot festgelegt. Pro Verbindung gelten Rate Limits, Backoff und eine Sperre
bei anhaltenden Fehlern. Support sieht letzte erfolgreiche Verarbeitung, Queuealter
und konkrete Fehlerursache, ohne Zugangsdaten offenzulegen.

## 8 Arbeitspakete und Reihenfolge

| Paket | Ergebnis | Abhaengigkeit und Abschlusskriterium |
| --- | --- | --- |
| P0 Bestand und Salesgrundlage | Bestandsmatrix, RaiseNow-Vertrags-/Kostenpruefung, Rechnungs- und Spendeneingangsablaeufe, Produktkarten DE/EN und Fragenkatalog | Istumfang und geplante Funktionen klar getrennt |
| P1 Framework | Adaptervertraege, Verbindungen, Zweck-Policies, gemeinsamer Resolver, Auftraege, Ereignisse und Testadapter | Zwei synthetische Vereine bleiben isoliert; Mitgliedsbeitrag, allgemeine Rechnung und Sponsorenlauf unabhaengig routbar und abschaltbar |
| P2 Buchhaltung | Bexio und ERPNext hinter gemeinsamem Vertrag | Identische Vertragstests plus jeweilige Bestandsschutztests bestanden |
| P3 Erster Zahlungsadapter | RaiseNow zuerst: lesender Abgleich und Zuordnung, danach freigegebene Zahlungsfunktionen | Simulierte Eingangsszenarien und verfuegbare Sandbox-/Testablaeufe abgenommen; Bestandslinks erhalten |
| P4 Weitere Zahlungsadapter | Stripe als zweiter Architekturtest, danach Payrexx, SumUp und Worldline Saferpay | Gleicher Kernvertrag ohne anbieterabhaengige Sonderpfade im Fachkern |
| P5 Gesamtabnahme und Demo | Einrichtung, Fehlerbearbeitung und Kombinationen vorfuehrbar | Buchhaltungs-/PSP-/Zweck-Matrix einschliesslich Onlinezahlung aus, DE/EN und Rueckweg abgenommen |
| P6 Pilot und Migration | Ausdruecklich freigegebene Verbindung im kontrollierten Betrieb | Produktiver Releasebeleg und betrieblich gepruefter Rueckweg |

Fuer die aktuelle Entwicklung wird P0 auf die technische Bestandsaufnahme begrenzt;
Produktkarten und Vertrags-/Kostenpruefungen werden nachgelagert. P1 bis P5 werden
zunaechst mit simulierten Transporten offline entwickelt. Die dort genannten
Sandbox-Abschlusskriterien bleiben bis zu verfuegbaren Zugangsmoeglichkeiten offen;
sie blockieren nicht die technische Implementierung. P6 ist nicht Teil dieser Phase.

P0 kann sofort ohne Runtime-Aenderung entstehen. Nach P1 lassen sich die beiden
Buchhaltungsadapter sowie die Zahlungsadapter organisatorisch getrennt bearbeiten.
Providerregistrierungen, Testkonten und Vertragspruefungen koennen bereits waehrend
P0/P1 vorbereitet werden. SV-Sissach-Startkorrekturen haben Vorrang und duerfen
nicht vom Abschluss dieser Pakete abhaengen. Termin- und Aufwandsschaetzungen
folgen nach P0 und geklaerten Sandbox-/Partnerzugaengen; vorerst keine Sales-Termine versprechen.

## 9 Tests und Freigaben

Gemeinsame Vertragstests pruefen Mandantentrennung, falsche Firma, Betrag/Waehrung,
Tokenfehler, Timeout, Deduplizierung, Reihenfolgefehler, Wiederanlauf und Entzug der
Berechtigung zwischen Auftrag und Ausfuehrung. Adaptertests ergaenzen native
Status-/Steuer-/Rundungs- und Produktbesonderheiten.

Zusaetzliche Routingabnahme fuer den aktuellen Simulationsumfang:

- Ein Mandant: Mitgliederbeitraege und allgemeine Rechnungen verwenden AnbieterA,
  Sponsorenlauf AnbieterB; Belege bleiben im separat konfigurierten Buchhaltungssystem.
- Mitgliederbeitraege aus, Sponsorenlauf ein; kein Jetzt-zahlen-Button und kein
  Checkout-/Freigabe-/Belastungs-POST fuer Mitgliederbeitraege, weiterhin Rechnungen.
- Explizites aus trotz aktivem Standard; ein ohne Ziel; fehlender Standard;
  unbekannter/gemischter Zweck; fremde/inaktive Verbindung oder falsche Umgebung.
- Fehlende Reservierungs-/Tokenisierungsfaehigkeit erlaubt keinen solchen Auftrag,
  auch wenn einfache Onlinezahlung fuer den Zweck eingeschaltet ist.
- Anbieterwechsel und Abschalten zwischen Auftrag und Worker; keine neue Belastung
  ueber ein Ersatzkonto, keine zweite Zahlung, alte Ereignisse bleiben zuordenbar.
- Derselbe Anbieter fuer mehrere Zwecke, zwei Mandanten mit unterschiedlichen
  Regeln und kuenftiger weiterer Zweck ohne Aenderung der bestehenden Fachmodule.
- App/Web/Public/Worker liefern dieselbe Entscheidung; parallele Aenderungen
  werden ueber Revision erkannt; Status, Hilfetexte und Sperrgruende in DE/EN.

69 gezielte Tests mit515 Assertions pruefen Resolver, zentrale DE/EN-Formulare,
App-POST, Quellklassifikation, Bindung und fortbestehende Ereignisverarbeitung.
Die Public-/Worker-Anforderung gilt fuer weitere Transporte; aktuell sind der
gemeinsame Guard und dessen erneute Bindungspruefung getestet. Neue externe
Zahlungsfunktionen benoetigen eigene Vertrags- und Sandboxabnahmen.

Zwei Buchhaltungsadapter und fuenf Zahlungsadapter ergeben zehn Kombinationen.
Der fachliche Kernablauf wird fuer alle zehn offline geprueft, einschliesslich
extern gestarteter RaiseNow-Eingaenge ohne doppelte Verbuchung. Fehlt eine
Anbieter-Sandbox, wird die Abnahmeluecke dokumentiert; reale Zahlungen ersetzen
keinen freigegebenen Testablauf. Native Sandboxchecks
erfolgen je Adapter und fuer freizugebende Kombinationen; ein bestandener Mocktest
gilt nicht als Anbieterabnahme. Terminalfunktionen erhalten spaeter eigene Geraetetests.

Vor jedem Push: `python tools/pre-push-checks.py`, einschliesslich vollstaendiger
Offline-Regression und Sprachpruefung, auch fuer Dokumentation. Lokalen Pre-Push-Hook
aktivieren und nach jedem geaenderten Commit erneut pruefen. GitHub-Status nach Push
kontrollieren. Mobile-Aenderungen brauchen zusaetzlich die vorgeschriebenen
vollstaendigen Flutter-, Analyse- und Sprachpruefungen.

PROD-Promotion erfolgt ausschliesslich mit
[Release-Gate](CLUBUNIO-PROD-RELEASE-GATE.md), frischer Kopie und geprueftem Wrapper.
Allgemeine Versand- und Zahlungsfreigaben bleiben unveraendert. Keine echten
Bankzahlungen fuer Tests.

## 10 Migration und Rueckweg

Neue Tabellen und abgeschaltete Faehigkeiten werden additiv eingefuehrt.
Bestandsverbindungen werden ohne neue externe Belege inventarisiert und zugeordnet.
Ein lesender Vergleich prueft IDs, Rechnungsinhalt und Status. Vor Umschaltung
werden offene Auftraege abgearbeitet oder kontrolliert gesperrt und Webhooks eindeutig
geroutet. Danach besitzt nur der neue Pfad Schreibrecht fuer diese Verbindung.

Bei Fehlern wird die Verbindung fuer neue Schreibauftraege angehalten. Entstandene
externe Belege werden zuerst abgeglichen; ihr Mapping bleibt erhalten. Ein Rueckweg
auf den Altpfad ist nur erlaubt, wenn dieser auch die inzwischen entstandenen
Objekte und Claims sicher erkennt. Andernfalls bleibt die Verbindung lesend bis
zur Korrektur. Historische Daten und Schemas werden nicht pauschal zurueckgesetzt.

## 11 Salespaket und belegbare Aussagen

Sofort nutzbare Gespraechsformulierung:

> ClubUnio plant eine offene Integrationsplattform fuer Vereinsbuchhaltung und
> Zahlungsverkehr. Das erste Ausbaupaket umfasst Bexio und ERPNext sowie RaiseNow, SumUp,
> Stripe, Payrexx und Worldline Saferpay. Der fuer Ihren Verein passende Umfang
> wird anhand Ihres Produkts, Vertrags und benoetigten Ablaufs geprueft.

English:

> ClubUnio is planning an open integration platform for club accounting and
> payments. The initial package covers Bexio and ERPNext, plus RaiseNow, SumUp, Stripe,
> Payrexx and Worldline Saferpay. Scope for your club depends on your product,
> contract and required workflows.

Pro Adapter entsteht eine Produktkarte mit Nutzen, Funktionsumfang, Voraussetzungen,
Grenzen, belegtem Status und naechstem Meilenstein. Statuswerte: geplant,
implementiert, offline geprueft, Sandbox abgenommen, Pilot freigegeben und produktiv
abgenommen. Der Status gilt je Faehigkeit, Produktversion und Umgebung.
Ein Logo allein bedeutet keine verfuegbare Integration und keine Anbieterpartnerschaft.

Nach P1 wird eine als Simulation gekennzeichnete DE/EN-Demo mit Verbindungswahl,
Rechnungsuebertragung, Zahlungsstatus und Fehlerbearbeitung vorbereitet. Nach P5
stehen die abgenommenen Sandboxablaeufe zur Vorfuehrung bereit. Oeffentliche Website-
und Kampagnenaussagen werden erst mit dem belegten Status nachgefuehrt.

Zur Pruefung der 60-Prozent-Hypothese werden bei zunaechst 20 qualifizierten
Zielvereinen Buchhaltung, PSP-Produkt, Vertrag, Terminalbedarf und Mussablaeufe
erfasst. Gemessen wird der Anteil, dessen saemtliche Mussablaeufe durch den
abgenommenen Paketumfang gedeckt sind. Logo-Uebereinstimmung allein zaehlt nicht;
die kleine Stichprobe wird nicht als allgemeiner Marktanteil veroeffentlicht.

## 12 Offizielle technische Ausgangspunkte

- [Bexio API](https://docs.bexio.com/)
- [Frappe REST API](https://docs.frappe.io/framework/user/en/api/rest)
- [RaiseNow fuer Vereine](https://www.raisenow.com/de-ch/produkte/twint/vereine)
- [RaiseNow Loesungstypen](https://support.raisenow.com/hc/de/articles/15854777896861)
- [RaiseNow Tarife und Schnittstellenumfang](https://www.raisenow.com/de-ch/preise)
- [SumUp Online Payments](https://developer.sumup.com/online-payments/)
- [SumUp Webhooks und notwendige API-Verifikation](https://developer.sumup.com/online-payments/webhooks/)
- [Stripe Checkout](https://docs.stripe.com/payments/checkout)
- [Payrexx Gateway](https://developers.payrexx.com/docs/payrexx-gateway)
- [Payrexx Webhooks](https://docs.payrexx.com/developer/guides/webhook)
- [Saferpay JSON API](https://saferpay.github.io/jsonapi/)

Diese Schnittstellen sind Ausgangspunkte fuer die Implementierung. Freigaben,
Tarife, Laender und konkrete Haendlerprodukte werden vor der jeweiligen Abnahme
erneut geprueft und als Adaptervoraussetzungen dokumentiert.
