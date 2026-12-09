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

Stage besass vor der Promotion die Grundlagen nicht. Der Promotionpfad berücksichtigt
sechs additive Migrationen mit acht Tabellen, eigene Sicherung/Restoreprobe,
Owner/ACL, bestehende Stage-Quellen und getrennte Konfiguration. Kein DEV-Datenimport.
Die bestehende serverseitige Plattformdarstellung bleibt erhalten; kein React-
Upgrade ist für das Integrationspaket erforderlich.

DEV-Provider-E2E erfolgreich: Stripe10 bezahlt/11 Kartenablehnung und weiterhin
offener wiederverwendbarer Checkout; SumUp12 bezahlt/13 fehlgeschlagen; Saferpay21
3DS+Capture bestätigt/22 abgelehnt. Tatsächliche Webhooks und Browserhinweise
wurden vom dedizierten Worker verarbeitet, öffentliche Rücksprungseiten angezeigt.
Der Worker läuft als eigener systemd-Oneshot mit10s-Timer und einem Konto pro
Durchlauf; es wurde kein allgemeiner Scheduler und kein fremder Providerjob geändert.

Die echten Anbieterchecks fanden zwei Saferpay-Vertragsfehler: doppelter
Content-Type-Header sowie fehlende verpflichtende Payment.Description. Beides
ist korrigiert und regressionsgetestet. Nicht eindeutig beantwortete Testintents14/15
bleiben im Review; beobachtete HTTP400-Validierungsfehler16/17 wurden nach Fix
mit Audit geschlossen. Es gab keine blinden Create-/Capture-Wiederholungen.

Nur Demo19490: Sandbox allgemeine Rechnungen Stripe38; Standard, Mitglieder und
Sponsorenlauf ausdrücklich aus. Verifizierte weitere Verbindungen SumUp39 und
Saferpay44. Payrexx-Simulation und ihr Sponsorenlauf-Routing sind zurückgestellt.
Andere Mandanten wurden nicht konfiguriert.

Die Stage-Restoreprobe entdeckte breite DEFAULT PRIVILEGES auf neuen Tabellen.
Der Helper entzieht diese ausschließlich den acht NEUEN Frameworktabellen und
vergibt anschließend minimale Rechte. Historische ACLs bleiben unverändert. Neue öffentliche CSS-/JS-Dateien erhalten
Leserechte für den Stage-Webserver; neue private Quellen bleiben0640. Ein
Regressionstest prüft die Rechte und die Erhaltung vorhandener Metadaten.
Frische Sicherung/Restore/SQL-Rollback und32 Rechteprüfungen danach bestanden.

Codecommit12e09644: vollständiger isolierter Gesamtlauf bestanden (2781 Tests,
153266 Assertions;1296 unveränderte native Opt-in-Skips). Nach Zusammenführung
der kompakten Integrationsansicht fand der nächste Gesamtlauf einen veralteten
CSS-Klassentest. Dieser prüft nun Formularzuordnung, CSRF, geschlossene
Diagnosebereiche und alle Szenarien;36 betroffene Tests/1004 Assertions bestanden.
Die sieben öffentlichen DEV-Prüfungen und16 Release-/Worker-Tests sind grün.
Ein zusätzlicher Review fand einen Last-Retry-Race: frische Rückrufe während
des letzten Leseversuchs oder vor einem Worker-Ausfall konnten im Review enden.
Die Inbox erhält diese Hinweise nun unter derselben Sperre; alte Hinweise
verlängern das Budget nicht, explizite Sicherheitsreviews bleiben gesperrt.
Vier Regressionen plus Bestandsfälle:21 Tests/152 Assertions bestanden.
Der zusammengeführte Stand ef0a52ab bestand den vollständigen isolierten Lauf:
2797 Tests/154276 Assertions,1296 unveränderte native Opt-in-Skips,749,51s.
Der verpflichtende Pre-Push-Hook lief ohne Umgehung; Commit ist synchronisiert. Ein vorheriger
Arbeitslauf hatte2776 erfolgreiche Tests und einen Routing-Tamperfehler (302 statt
422). Der Controller wurde korrigiert,17 betroffene Tests/149Assertions bestanden;
keine Assertions oder Skips wurden abgeschwächt. Stage-Release und GitHub-Abnahme des finalen Runtime-Commits sind abgeschlossen.

## Mobile

Die mobile Abnahme und der feste DEV-Build sind separat im Mobile-Repository
unter `docs/SANDBOX-INVOICE-PAYMENTS.md` dokumentiert. Ein generischer Scheme
unterscheidet parallele DEV-/Stage-Installationen nicht eindeutig; die App
wechselt deswegen keine Umgebung und keinen Mandanten automatisch.

Der DEV-Android-Kandidat com.my.clubunio.dev0.1.0(1) wurde gebaut. Die echte
Stripe-Checkout-URL enthält einen opaken Fragmentteil; dieser wird in der App
für Stripe unverändert erlaubt und niemals als Zahlungsbeweis ausgewertet.
SumUp/Saferpay bleiben fragmentfrei. Der korrigierte APK-Hash lautet
bdd8cdc5fe3705f822ec6e1a303d0e376c2afc0ff64c07e06229b73d1db0904a.
Die native Intentdeklaration dieses APK wurde geprüft; Installation/Warm-Intent
waren beim davor gebauten kompatiblen Kandidaten erfolgreich. Ein sichtbarer
Kaltstart und der authentifizierte Rechnungsablauf des letzten Artefakts sind
noch nicht interaktiv abgenommen: die erneuten Installations- und Hashproben
auf dem wieder erreichbaren Emulator überschritten ihre Grenzen. Ein iOS-Build
wurde auf diesem Windows-Host nicht geprüft.
Die vollständige mobile Prüfung auf Commit5443462 ist bestanden:1460 Tests,
Analyse und Sprachprüfung; ein unveränderter Bestandsskip. GitHub bestätigt
denselben Commit: https://github.com/davide-peixoto/clubunio_mobile/actions/runs/47869239945.

## Secret-Scan: synthetische QA-Fixture (07.12.2026)

GitHub-Alarm1 bezog sich auf einen erfundenen nativen HMAC-Testwert, nie auf
ein von Stripe ausgestelltes Credential. Der echte verschlüsselt gespeicherte
DEV-Signaturschlüssel ist weder im gemeldeten Commit12e09644 noch im geprüften
HEAD-Dateibaum enthalten. GitHub-Alarm1 wurde mit exaktem Fixture-/Dateiabgleich
als `used_in_tests` geschlossen. Keine echte Credential-Rotation erforderlich.
Die QA erzeugt ihren Testwert nun pro Lauf zufällig und verwendet denselben
Wert für zurückgerollte Verbindung und HMAC. Assertions bleiben unverändert.
Die Wiederholungen vor Stage sind bestanden: native QA50 und vollständiger
isolierter Lauf2797/154276 auf Commit6cfd4981, unveränderte1296 Opt-in-Skips.
Beide GitHub-Prüfungen desselben Commits sind grün.

Alarm: https://github.com/davide-peixoto/clubunio/security/secret-scanning/1

## Stage-Abnahme abgeschlossen (07.12.2026)

Das versiegelte Paket aus Commit `6cfd498129dbb85a9287b8c3c4effd10d1f477cf`
ist auf https://stage.clubunio.com installiert: 80 Dateien, sechs additive
Migrationen und acht Tabellen. Native QA50 und HTTP7 sind grün. FPM wurde
explizit neu geladen; der eigene Sandbox-Timer ist aktiviert und sein letzter
Durchlauf erfolgreich. Neue öffentliche Assets sind für nginx lesbar;
vorhandene Dateirechte und ACLs wurden erhalten. Maintenance ist ausgeschaltet.

Alle acht neuen Tabellen sind nach zurückgerollter QA leer. Die fünf bestehenden
Stage-Mandanten haben weiterhin keine aktive Onlinezahlungsregel; es wurden
weder DEV-Daten, Demo-Mandant noch Provider-Zugangsdaten übertragen. Die globale
Sandbox-Freigabe ist im geprüften Konfigurationscache gesetzt, nicht durch eine
Kopie privater .env-Dateien. Ein künftiger Cache-Neuaufbau muss die freigegebenen
Umgebungsflags erneut berücksichtigen; der Worker prüft diese vor jedem Lauf.

Der finale isolierte Lauf bestand2797 Tests/154276 Assertions in694,49s, mit
1296 unveränderten nativen Opt-in-Skips. Zusätzlich16 Release-/Worker-Tests,
8 Frontend-Tests und3092 DE/EN-Schlüssel grün. GitHub für denselben Runtime-Commit:
[Offline-Regression](https://github.com/davide-peixoto/clubunio/actions/runs/47889220785),
[Plattform/PostgreSQL](https://github.com/davide-peixoto/clubunio/actions/runs/47889220546).

Zusätzlicher Core-Debug-Build aus dem geprüften Mobile-Commit5443462:
`com.my.clubunio.core`,0.1.0(29), SHA256
`5127c7048c6ab28cfd5f08ce81626fabb3e8c56ade6cb00f6a4bf1b00158cf61`.
Artefakt: `mobile/.dart_tool/clubunio-brand/clubunio/artifacts/clubunio-debug.apk`.
Vor dem Login Stage über die bestehende Umgebungsauswahl wählen; die
Standardumgebung dieses generischen Builds bleibt unverändert. Der feste
DEV-Build bleibt separat erhalten. Kein Store- oder Updatekatalog-Release.

Maschinenlesbarer, von Credentials und Checkout-URLs bereinigter
[Releasebeleg](evidence/payment-sandbox-dev-stage-20261207/release.json).
Die interaktive Geräte-E2E-Abnahme bleibt als offener Folgepunkt dokumentiert;
Stage enthält den geprüften Backend-/API-Stand, keine abgeschlossene Geräteabnahme.
