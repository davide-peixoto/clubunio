# Zahlungsanbieter-Sandbox: DEV und kontrollierte Stage-Promotion (07.12.2026)

Stripe, SumUp und Worldline Saferpay nutzen die gemeinsame mandantengebundene
Konten-/Transaktionszuordnung und verschlüsselte dauerhafte Ereignis-Inbox.
Payrexx ist für dieses Paket zurückgestellt. Keine PROD-Freigabe, echten
Bankzahlungen, Rechnungsverbuchungen, Buchhaltungspostings oder Store-Releases.

## Ablauf und Grenzen

Zentrale Plattformadministratoren konfigurieren verschlüsselte Zugangsdaten je
Mandant und Umgebung. Verifikation läuft ohne Datenbanksperren gegen feste
Sandbox-Hosts. Revision, Plattformberechtigung und unveränderliche Kontenbindung
werden danach erneut geprüft. Explizite Zahlungsregeln je Verwendungszweck
bleiben Voraussetzung; aus hat Vorrang, es gibt keinen Ersatzanbieter.

Offene, fachlich zahlbare App-Rechnungen bieten den vorhandenen Jetzt-Zahlen-
Einstieg. Der Server bestimmt Zweck, Restbetrag und Anbieter; der Client liefert
nur eine UUID zur Wiederholungssicherheit. Der Versuch friert Rechnungsversion,
Betrag, Route und konkrete Kontenbindung ein. Unklare Create-/Capture-Ergebnisse
lösen keine blinden zweiten Schreibaufrufe aus. Sandbox-Erfolg ändert keine
Fachrechnung und keine Buchhaltung.

Stripe prüft jede Webhook-Signatur einschließlich Wiederholungszustellungen.
SumUp und Saferpay nehmen ausschließlich noncegebundene Hinweise entgegen;
anschließend wird der Anbieterstatus serverseitig neu gelesen. Öffentliche
Rücksprünge benötigen keinen OIDC-Login und stellen selbst keinen Zahlungsbeweis
dar. Der getrennte App-Link lautet
`clubunio-payments://return?tenant=...&invoice=...&attempt=...` und trägt weder
Token noch Zahlungsstatus. Die App fragt mit normalen Rechnungsrechten nach.

Der Worker `clubunio:payment-sandbox:process` verarbeitet dauerhafte Leases,
begrenzt Wiederholungen und behandelt Doppellieferungen. Vorläufige Ergebnisse
werden erneut gelesen. Saferpay Assert läuft ausschließlich nach Return/Notify;
spätere Folgeabfragen nutzen nur eine bekannte Transaktions-ID mit Inquire.
Capture-Absicht und Request-ID werden vor HTTP gespeichert. Ein unklarer Capture
wird vor einem weiteren Schritt abgeglichen.

## Anbieterunterlagen und Vertrag

- Stripe Checkout/Webhooks, API `2026-11-18.endive`; die neue Version verwendet
  `allowed_payment_method_types`: https://docs.stripe.com/webhooks
- SumUp Hosted Checkout: `redirect_url` ist Kundenzurück, `return_url` der
  serverseitige Callback: https://developer.sumup.com/online-payments/checkouts/hosted-checkout/
- SumUp Callback bleibt Hinweis: https://developer.sumup.com/online-payments/webhooks/
- Saferpay JSON API Spec1.55, Management-Header und Assert/Capture/Inquire:
  https://saferpay.github.io/jsonapi/

## Auslieferung und Nachweise

DEV: additive Tabelle `integration_sandbox_checkouts`, unveränderte Finanzdaten.
Verschlüsselte Sicherung mit vollständiger Restaurierung von357 Tabellen,
Migration und SQL-Rollback erfolgreich. Native QA50 Prüfungen mit synthetischen,
zurückgerollten Fixtures bestanden. Der Installer prüft Quellhashes und erhält
native Auth-Abweichungen. Bei fehlgeschlagener QA setzt er Code und Cache zurück;
zwei Fehler des nativen Prüfskripts wurden vor der erfolgreichen Abnahme behoben.

Stage besitzt die Grundlagen bisher nicht. Der Promotionpfad berücksichtigt
sechs additive Migrationen mit acht Tabellen, eigene Sicherung/Restoreprobe,
Owner/ACL, bestehende Stage-Quellen und getrennte Konfiguration. Kein DEV-Datenimport.
Die bestehende serverseitige Plattformdarstellung bleibt erhalten; kein React-
Upgrade ist für das Integrationspaket erforderlich.

Provider-E2E, abschließende vollständige Regression, finaler Stage-Release und
Commit-/CI-Belege werden nach Abschluss hier ergänzt. Bis dahin ist Stage nicht
als ausgeliefert oder als abgenommen ausgewiesen.

## Mobile

Die mobile Abnahme und der feste DEV-Build sind separat im Mobile-Repository
unter `docs/SANDBOX-INVOICE-PAYMENTS.md` dokumentiert. Ein generischer Scheme
unterscheidet parallele DEV-/Stage-Installationen nicht eindeutig; die App
wechselt deswegen keine Umgebung und keinen Mandanten automatisch.
