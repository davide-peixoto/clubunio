# Zahlungsadapter und Offlinevertraege

Stand 06.12.2026. Die Klassen unter `app/ClubUnio/Integrations/Payments` sind ein
Offline-Vertragslabor. Sie verwenden keine Credentials, fuehren keine HTTP-Anfragen
aus und liefern keine nutzbare Checkout-URL. Die Simulation erzeugt keinen
Zahlungseingang und setzt keine Rechnung auf bezahlt. Produktivtransporte,
produktive Webhookrouten, Rueckerstattungen und Settlementimporte sind noch offen.
Reine Signaturpruefungen und Refund-Requests werden bereits offline getestet.

## Dauerhafte Konto- und Ereigniszuordnung (07.12.2026)

Stripe-/Payrexx-Fixtures verwenden kontextgebundene externe IDs. Persistente
Anbieterkonten, Transaktionen und verschluesselte Ereignishinweise bilden das
neue Simulationsfundament. Zustandsaenderung und Quittierung sind Lease-geschuetzt
und atomar. Signierte Payloads bleiben reine Abgleichsausloeser.
[Vertrag, App-Bruecke, Tests und DEV-Abnahme](CLUBUNIO-PAYMENT-EVENTS-DEV-20261207.md).

## Gemeinsame Schnittstelle

### Zweck-Policy vor Adapteraufruf (07.12.2026, DEV-Simulation)

Ein Mandant kann verschiedene Zahlungsanbieter fuer Mitgliederbeitraege,
allgemeine Rechnungen und Sponsorenlauf verwenden oder Onlinezahlungen je Zweck
abschalten. Der gemeinsame Resolver prueft Mandant, Umgebung, belegte
Fachquelle, ausdrueckliche Onlinezahlungsfreigabe und benoetigte Faehigkeit vor
jedem neuen Auftrag. Ein bereiter Adapter allein ist keine Freigabe.

Explizites aus gewinnt gegen einen Mandantenstandard; fehlende oder ungeeignete
Ziele bleiben gesperrt. Kein automatischer Ersatzanbieter. Zahlungsversuche
speichern Zweck, Policy-Revision, Verbindung und Konto unveraenderlich. Bestehende
Ereignisse und Abgleiche verwenden diese Bindung auch nach einem Routingwechsel.
Noch nicht ausgefuehrte Zahlungs-POSTs brauchen eine erneute Sperren-/Rechtepruefung.
Rechnungsstellung und Buchhaltung bleiben unabhaengig von der Onlinezahlungsregel.

`PaymentRouting`, `InvoicePaymentPurpose` und `RoutedPaymentAttempts` setzen dies
in der bestehenden App-Rechnungssimulation um. Der folgende Adapterkontext bleibt
unveraendert; Policy und externe Kontenbindung werden im vorgelagerten Guard und
einem verschluesselten, unveraenderlichen Versuchsnachweis gespeichert. Ohne
expliziten Zweck liefert die bisherige Verbindungsauswahl kein Ziel mehr.
Neue Sponsorenlauf-/Public-/Transportworker sind damit vorbereitet, aber nicht
implementiert. Reservierung/Tokenisierung/Belastung bleiben gesperrte Faehigkeiten.
[Konfiguration, Migration und Abnahmematrix](CLUBUNIO-INTEGRATION-PLATFORM-PLAN.md#31-verbindliches-routing-je-verwendungszweck).

`PaymentAdapterRegistry::simulateCheckout(provider, context)` erwartet serverseitig
bestimmte positive Integer fuer `tenant_id`, `connection_id`, `invoice_id` und
`amount_minor` sowie `currency=CHF` und eine stabile `reference`. Nur der Modus
`simulation` ist erlaubt. Die zurueckgegebene Pending-Simulation enthaelt
`request`, `response`, `checkout_url=null`, `contract_status` und Dokumentationsquelle.

`simulateIncoming('raisenow', context)` liefert den lesenden Hub-Vertrag fuer
extern gestartete Zahlungseingaenge. `simulateCheckout('raisenow', ...)` ist
explizit gesperrt; ein GET-Request wird nicht als Checkout ausgegeben.

`simulateSnapshot` prueft synthetische API-Leseantworten gegen erwartete Referenz,
Betrag und Waehrung. Es ist kein Webhookeingang und kein Nachweis einer Zahlung.
Der aufrufende Dienst muss Mandant und Verbindung autorisieren und die externe ID
gegen die persistierte Zuordnung pruefen, bevor reale Providerdaten verarbeitet
werden koennten. Unbekannte Statuswerte werden als `review` behandelt.

## RaiseNow Initialisierungs- und Authentifizierungssimulation

`simulateInitialization` bildet den dokumentierten Zahlungs-POST mit synthetischen
TWINT-Profilen ab. Der feste Fixturetransport fuehrt keinen HTTP-Aufruf aus.
Verschluesselte Tokens, fruehe Erneuerung, isolierte Cache-Keys und begrenzte
401-Behandlung werden offline geprueft. Die App-Checkout-Sperre bleibt erhalten.
[Umfang, OpenAPI-Typabgleich und Abnahme](CLUBUNIO-RAISENOW-INITIALIZATION-DEV-20261206.md).

## Dokumentierte Formate

Saferpay wurde gegen die vom Betreiber verlinkte Worldline-Integration und die
aktuelle Spec 1.55 erweitert: ReturnUrl-Objekt, kurze mandantengebundene OrderId,
Initialize/Assert/Capture, strikte PAYMENT-Pruefung und zentrale DE/EN-Simulation.
Benachrichtigungen loesen nur Assert aus; kontinuierliches Polling ist ausgeschlossen.
[Abgleich, Tests und Auslieferungsgrenzen](CLUBUNIO-SAFERPAY-DEV-20261206.md).

| Adapter | Nachgebildeter Vertrag | Gepruefte Besonderheit |
| --- | --- | --- |
| Stripe | Checkout Session Create und synthetisches Sessionobjekt | `unit_amount` in kleinster Einheit, `client_reference_id`, `payment_status`; `status=complete` allein ist nicht bezahlt |
| SumUp | Create Checkout mit Hosted Checkout und synthetischer Leseantwort | `amount` ist JSON-Zahl in Haupteinheiten, `checkout_reference`, `status`; interne Umrechnung nutzt Integer/Dezimaltext ohne Float-Arithmetik |
| Payrexx | Gateway v1.19 Create sowie synthetisches Transaction-Ereignisformat | `amount` in kleinster Einheit, `referenceId`, `invoice.currency`, `mode=TEST`; Autorisierung/Reservation ist nicht bezahlt |
| Saferpay | JSON API 1.55 PaymentPage Initialize und synthetischer Assert-Transaktionsausschnitt | String `Amount.Value` in kleinster Einheit; AUTHORIZED bleibt ausstehend, CAPTURED ist bezahlt |
| RaiseNow | Aktuelle Hub/EPMS API Get Payment und synthetisches Paymentobjekt | `amount` in Minor Units, `currency_identifier`, `uuid`, `last_status`, `custom_parameters.clubunio_reference`; Account und Organisation mandantenbezogen geprueft |

Synthetische IDs und Haendler-/Terminalwerte sind ausschliesslich Platzhalter.
Antworten sind gezielte Ausschnitte der dokumentierten Objekte, keine vollstaendigen
API-Konformitaetsnachweise. Ein zweiter Provider verbindet diese Ausschnitte nicht
mit realen Haendlerkonten.

## RaiseNow Hub und EPMS

Die aktuelle offizielle OpenAPI ist unter
[api-public.json](https://assets.raisenow.io/specs/api-public.json) oeffentlich
verfuegbar. Die Detailseiten lassen sich mit `.md` abrufen, obwohl ihre
extensionlosen Links 404 zurueckgeben. Der Adapter verwendet den dokumentierten
lesenden Vertrag `GET /payments/{payment-uuid}`; es wird kein Hosted Checkout
fuer RaiseNow zugesichert. Die gesonderte Eingangssimulationsfassade liefert in diesem
Fall einen lesenden Request und ein synthetisches Zahlungseingangsobjekt.

Der Vertrag enthaelt Betrag in Minor Units, ISO-Waehrung, Payment-UUID,
Organisation-/Accountbindung, Testmodus, `last_status` und stringbasierte
Custom Parameters. `clubunio_reference` ist ein von ClubUnio gewaehlter Schluessel
innerhalb dieser dokumentierten Custom Parameters. Eine fehlende oder unbekannte
Referenz kann keine Rechnung ausgleichen. Simulierte Organisation und Account
werden deterministisch aus Mandant und Verbindung erzeugt und beim Normalisieren
geprueft. Echte Zuordnungen benoetigen spaeter explizite Verbindungsdaten.

Der produktive API-Zugriff erfolgt nach offizieller Dokumentation mit OAuth2
Client Credentials und Bearer Token, nicht mit dem persoenlichen Hub-Passwort.
Zugangs-/Tarif-/Partnerfreigabe, konkrete Produktprofile und native Sandboxabnahme
bleiben offen. Bestehende SV-Sissach-QR-Codes und Links werden nicht veraendert.

## Signatur und Statusverifikation

`PaymentWebhookVerifier` prueft Stripe mit HMAC SHA256 ueber Timestamp und
unveraenderten Requestbody, allen v1-Signaturen und einem Zeitfenster von 300 Sekunden.
Payrexx nutzt den dokumentierten HMAC SHA256 ueber den unveraenderten Body. Dessen
Signatur besitzt hier keinen erfundenen Timestamp; dauerhafter Dublettenschutz
bleibt Aufgabe des Ereigniseingangs. RaiseNow nutzt gemaess aktueller Hub-Dokumentation Base64-kodierten SHA512-HMAC
ueber den unveraenderten Body im Header X-Hmac; dies wird ebenfalls rein lokal
getestet. Kein oeffentlicher Webhook wird aktiviert.

Bei SumUp wird keine Signatur erfunden. Die simulierte Benachrichtigung muss eine
bekannte externe Checkout-ID enthalten; der Verifikator liest deren Stand ueber
einen injizierten Offline-Transport erneut. Nur diese Antwort wird gegen Referenz,
Betrag und Waehrung geprueft. Eine im Event behauptete PAID-Angabe wird ignoriert.
Der Test demonstriert Pending und danach Paid ausschliesslich anhand der
nachgelesenen Antwort, ohne Datenbank- oder Rechnungsmutation.

## Rueckerstattungen

`PaymentRefundSimulation` baut dokumentierte POST-Requests fuer Stripe PaymentIntent,
Payrexx Transaction, SumUp Merchant Payments und Saferpay CaptureReference.
Rueckerstattungsbetrag muss positiv sein und darf den erfassten Betrag abzueglich
bereits erstatteter Betraege nicht uebersteigen. Saferpay setzt zusaetzlich
`RestrictRefundAmountToCapturedAmount=true`. Eine Requestsimulation bestaetigt keine
Erstattung; ihr Status bleibt pending. Live-Ausfuehrung, finanzielle Berechtigung,
Transaktionszuordnung und konkurrierende Reservierung des Restbetrags muessen vor
einer spaeteren Freischaltung gesondert implementiert werden.

## Dauerhafte Simulationsversuche

Migration `2026_12_06_010010_integration_payment_attempts.php` speichert pro Mandant,
Verbindung und Referenz genau einen Simulationsversuch. `PaymentSimulationAttempts`
prueft die Verbindung innerhalb derselben Transaktion erneut mit Zeilensperre.
Wiederholungen liefern dieselbe ID; abweichende Rechnung, Betrag oder Waehrung
unter derselben Referenz erzeugen einen Konflikt. Es werden ausschliesslich
Referenz, Zuordnung, Betrag, Provider und `simulated_pending` gespeichert; keine
Credentials, Requestbodies oder echten Zahlungsbuchungen.

## Tests

`php vendor/bin/phpunit tests/Unit/Integrations/PaymentAdapterRegistryTest.php`
`php vendor/bin/phpunit tests/Unit/Integrations` fuehrt beide Testsuiten aus und
prueft Einheiten, stabile Referenzen, ausstehende Simulationen ohne URL, Sperre
fuer Livemodus, ungueltige IDs/Betragswerte, abweichende Snapshots, Stripe- und
Saferpay-Zwischenzustaende sowie die RaiseNow-Status-/Organisations-/Accountzuordnung.
`tests/Feature/MobileInvoicePaymentEndpointTest.php` prueft die echte mobile
Session-/Mandanten-/Rechnungsautorisierung, widerrufene Sessions und Mitgliedschaften,
Manipulationsversuche und ausbleibende Rechnungs-/HTTP-Aktionen.
`tests/Feature/PaymentSimulationAttemptsTest.php` prueft persistente Wiederholung,
Referenzkonflikte, Mandantentrennung und eine nach Laden deaktivierte Verbindung.
Die vollstaendige Offline-Regression vor Push bleibt zusaetzlich verbindlich.

## Offizielle Quellen

- [Stripe Session Create](https://docs.stripe.com/api/checkout/sessions/create)
- [SumUp Create Checkout](https://developer.sumup.com/api/checkouts/create/)
- [SumUp Webhooks mit API-Verifikation](https://developer.sumup.com/online-payments/webhooks/)
- [Payrexx Create Gateway](https://developers.payrexx.com/reference/create-a-gateway)
- [Payrexx Transaction](https://docs.payrexx.com/developer/guides/webhook/transaction)
- [Saferpay JSON API](https://saferpay.github.io/jsonapi/)
- [RaiseNow OpenAPI](https://assets.raisenow.io/specs/api-public.json)
- [RaiseNow Paymentobjekt](https://docs.raisenow.com/concepts/payments.md)
- [RaiseNow Authentifizierung](https://docs.raisenow.com/partner-integrations/authentication.md)
- [RaiseNow Webhook HMAC](https://docs.raisenow.com/partner-integrations/webhooks.md)
- [RaiseNow Hub Webhooks](https://support.raisenow.com/hc/en-us/articles/28938583912733-Webhooks-and-events-in-RaiseNow-Hub)

Weitere Quellen fuer die Offlineverifikation:

- [Stripe offizielle Signaturimplementierung](https://github.com/stripe/stripe-php/blob/master/lib/WebhookSignature.php)
- [Payrexx Webhook HMAC](https://docs.payrexx.com/developer/guides/webhook)
- [Stripe Refund Create](https://docs.stripe.com/api/refunds/create)
- [SumUp Refund Transaction](https://developer.sumup.com/api/transactions/refund/)
- [Payrexx Refund Transaction](https://developers.payrexx.com/reference/refund-a-transaction)
