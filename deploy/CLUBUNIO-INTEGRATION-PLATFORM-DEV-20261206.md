# Integrationsplattform und App Zahlungen auf DEV

Stand 06.12.2026. DEV-Auslieferung fuer den unten beschriebenen Simulationsumfang abgeschlossen.
Abschliessende Gesamttests und Commit-Synchronisation laufen noch; Stage und PROD
sind nicht Bestandteil dieses Pakets.

## Umgesetzter Umfang

Die Plattformverwaltung kann Integrationsverbindungen je Mandant einrichten,
aktivieren/deaktivieren und mit begruendeter Revision aendern. Der Katalog umfasst
Bexio, ERPNext, RaiseNow, Stripe, Payrexx, SumUp und Worldline Saferpay.
Zugangsdaten sind verschluesselt und werden nicht an die App ausgeliefert. Der neue
Bereich ist mit Entwicklungsflags standardmaessig abgeschaltet. Die Finanzkonten
und bestehenden Freigaben eines Vereins bleiben erhalten.

Bexio und ERPNext besitzen einen gemeinsamen Rechnungsentwurfsvertrag. Die Adapter
delegieren an die vorhandenen Transferdienste und verlangen deren bestehende
Anbieterauswahl. Claims, Empfaenger-/Betragspruefungen und Finanzrechte bleiben im
bestehenden Dienst. Dies ist eine geschuetzte Adapterbruecke; die gesamten
Bestandsablaeufe wurden damit noch nicht in eine neue Jobarchitektur migriert.
Die Betreiberanbindung von ERPNext bleibt separat.

Fuer Stripe, Payrexx, SumUp und Saferpay existieren dokumentierte Request- und
Statussimulationen. Betrag, Referenz und Waehrung werden geprueft; unbekannte
Statuswerte benoetigen Klaerung. Stripe-Signaturen und Payrexx-HMAC werden rein
lokal verifiziert. Bei SumUp wird eine synthetische API-Leseantwort nach der
Benachrichtigung verlangt. Rueckerstattungsrequests fuer die vier Anbieter sind
simulierbar, auf den verbleibenden erstattbaren Betrag begrenzt und fuehren keine
Finanzaktion aus.

RaiseNow ist priorisiert und besitzt einen aktuellen dokumentierten
Hub/EPMS-Zahlungseingangsvertrag mit Minor-Unit-Betrag, Waehrung, UUID, Status,
Custom-Reference sowie Account-/Organisationspruefung. Auch dessen X-Hmac
(Base64 SHA512) ist offline geprueft. Die offizielle OpenAPI und Markdownseiten
waren abrufbar; die zunaechst beobachteten defekten extensionlosen Links sind
keine externe Implementierungsblockade. Ein RaiseNow Hosted Checkout wird
weiterhin nicht behauptet; RaiseNow allein schaltet den App-Checkout nicht frei.
Der begrenzte zweite DEV-Codeabgleich fuer diesen Eingangskontrakt wurde mit
19 nativen Rollbackchecks abgenommen. Der abschliessende Fassadenabgleich
trennt Eingangssimulation und Checkout ausdruecklich und ist mit 20 nativen
Rollbackchecks auf DEV abgenommen.

## App und Design

Die mobile Rechnungsprojektion liefert serverseitige Payment-Metadaten. Offene,
fachlich berechtigte Rechnungen erhalten den Button Jetzt zahlen / Pay now.
Fehlt eine freigegebene Verbindung oder ein sicher ermittelbarer Restbetrag,
bleibt die Aktion mit verstaendlichem Hinweis deaktiviert. Die App leitet keine
Berechtigung aus uebersetzten Statustexten ab.

Der persoenliche API-Endpunkt
`POST /api/mobile/v1/clubs/{tenant}/invoices/{invoice}/payment` verwendet echte
Session-, Vereins- und Rechnungsberechtigungen. Betrag, Anbieter und Verbindung
werden vom Server bestimmt. Die App sendet keine dieser Auswahlwerte.

Eine Simulation liefert ausschliesslich pending ohne Checkout-URL. Die App zeigt
an, dass keine Zahlung stattgefunden hat. Mehrfachklicks werden abgefangen;
Antworten nach einem Sitzungswechsel werden verworfen. Rechnungen werden nicht
auf bezahlt gesetzt und keine Zahlungsseite wird geoeffnet.

Gestaltung mit bestehenden AppTheme-Tokens und einer 48-Pixel-Aktion; abgestimmt
mit [Figma ExpenseAction](https://www.figma.com/design/0uFRj7qf4SmdSPB54cafto?node-id=42-2492).
Die Figma-Referenz ist eine bestehende wiederverwendete Komponente, keine neu
erstellte Integrationsoberflaeche.
Mobile Details: `mobile/docs/INVOICE-PAYMENTS-20261206.md` im Mobile-Repository.

## Persistenz und Schutz bestehender Daten

Die additiven Migrationen `2026_12_06_010000_integration_platform.php` und
`2026_12_06_010010_integration_payment_attempts.php` ergaenzen Verbindungen und
dauerhafte Simulationsversuche. Derselbe Mandant, dieselbe Verbindung und Referenz
liefern dieselbe Versuch-ID. Abweichende Rechnung/Betrag/Waehrung erzeugen einen
Konflikt. Vor Speicherung wird die Verbindung unter Zeilensperre erneut geprueft.
Gespeichert werden keine Requests, Secrets oder echten Zahlungseingaenge.

Teilzahlungen werden nur mit passendem frischem Bexio-Restbetrag simuliert;
ERPNext-verknuepfte Rechnungen bleiben ohne gemeinsamen Restbetragsvertrag gesperrt.
Es gibt keinen Import, kein Refresh von Vereinsdaten und keine echten Bankzahlungen.

## Lokale Abnahme

- Neue Framework-, Buchhaltungs-, Zahlungs-, Ledger- und Mobile-Endpunkttests:
  40 Tests mit 231 Assertions erfolgreich.
- Endpointtests pruefen echte mobile Tokens, widerrufene Sessions und
  Vereinsmitgliedschaften, fremde Rechnungen, manipulierte Betrag-/Anbieterfelder
  und ausbleibende HTTP-Aufrufe/Rechnungsaenderungen.
- Flutter gezielt: 24 Tests erfolgreich; Analyse ohne Befund. Vollstaendige Flutter-Suite:
  1386 bestanden, ein bestehender Skip; Sprachpruefung 2580 Texte in fuenf Katalogen.
  App-Quellcommit 5076e36 ist synchronisiert; separater DEV-Demobuild in Vorbereitung.
- Erster isolierter Gesamtlauf: 2565 bestanden, 1296 bestehende Opt-in-Skips;
  eine exakte API-Feldpruefung musste um das neue Payment-Feld ergaenzt werden.
  Die Pruefung kontrolliert zusaetzlich dessen gesperrten Standardzustand.
  Vollstaendige Wiederholung und Pre-Push-Nachweis fuer den korrigierten Commit
  erfolgen vor Synchronisation.

Die Zahlen bezeichnen lokale Tests und keinen Provider-Sandboxnachweis.
[API-Quellen und Vertragstests](CLUBUNIO-PAYMENT-ADAPTER-CONTRACTS.md).

## Native DEV Auslieferung

36 Runtime-Dateien und zwei additive Migrationen sind auf DEV installiert.
Die verschluesselte Sicherung wurde mit 350 Tabellen restauriert, die DDL vorab
mit Rollback geprobt. 14 native Rollbackchecks bestanden; HTTPS-Einstieg DE/EN
lieferte 200, der unauthentifizierte Zahlungsendpunkt 401. Nur FC Horizon DEMO
(Mandant 19490) besitzt eine aktive Stripe-Simulationsverbindung. Echte Vereine
bleiben unkonfiguriert. [Abnahmebeleg](evidence/integration-platform-dev-20261206/release.json).

Der erste Dateiversuch wurde automatisch zurueckgenommen, weil der native
Pruefhelfer eine auf DEV fehlende PHPUnit-Funktion verwendete. Nach Korrektur
bestand ein neu gepinnter Versuch. Die DEV-Freischaltung liegt nur im Configcache
und faellt bei dessen Neuaufbau auf den deaktivierten Standard zurueck.
Private Rueckwegbestaende liegen auf dem Pi unter
`/root/clubunio-integration-platform-20261206-retry1` und die Datenbanksicherung
auf dem VPS unter `/root/clubunio-releases/integration-platform-dev-20261206`.
Auf DEV werden ausschliesslich Simulationen freigegeben; Testzugang beim Anbieter
oder ein realer Zahlungsauftrag wird dadurch nicht erzeugt. App-Build und echte
Geraeteabnahme sind eigenstaendige Schritte.

## Rueckweg

Die Entwicklungsflags deaktivieren den neuen Bereich und die verfuegbare
Checkoutaktion. Simulationsversuche und Verbindungen bleiben fuer Nachvollziehbarkeit
bestehen; additive Tabellen muessen nicht geloescht werden. Vorhandene Bexio- und
ERPNext-Transferdienste sowie ihre Konfiguration werden nicht zurueckgesetzt.
Eine vorherige App vertraegt fehlende Payment-Metadaten weiterhin.

## Offener Ausbau

Noch offen sind echte Anbietertransporte, Zugangsdaten-/Partnerfreigaben, native
Sandboxabnahmen, die produktive RaiseNow-Konto-/Produktbindung, oeffentliche Webhookrouten,
Settlementabgleich und produktive Rueckerstattungen. Eine generische Queue/Outbox,
automatische Wiederholung mit Rate Limits und universelle bidirektionale
Buchhaltungssynchronisation sind durch dieses Paket nicht implementiert.

Die vollstaendige Offline-Regression vor Push und Kontrolle des neuen GitHub-Laufs
bleiben Pflicht. Fuer spaetere PROD-Promotion gilt unveraendert das
[PROD-Release-Gate](CLUBUNIO-PROD-RELEASE-GATE.md).
