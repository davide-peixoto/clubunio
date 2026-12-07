# Gemeinsame Zahlungskonten, Transaktionszuordnung und Ereignisverarbeitung

Stand 07.12.2026. Umsetzung des freigegebenen technischen Fundaments vor echten
Stripe-/Payrexx-Transporten. Der gesamte neue Pfad ist auf den vorhandenen
DEV-/Simulationsschalter begrenzt. Es werden keine Rechnungen bezahlt gesetzt,
keine Buchhaltungszahlungen angelegt und keine Anbieter-HTTP-Aufrufe ausgefuehrt.

## Datenmodell und Grenzen

| Tabelle | Verantwortung |
| --- | --- |
| `integration_payment_accounts` | Anbieteridentitaet pro Mandant und Verbindung; globale Eindeutigkeit von Anbieter, Modus und externer Konto-ID |
| `integration_payment_transactions` | Unveraenderliche Zuordnung von Referenz, Konto, Checkout-/Payment-ID, CHF-Betrag und optionalem bestehenden Rechnungsversuch |
| `integration_payment_events` | Dauerhafter Eingang, verschluesselte minimale Ereignishinweise, Konflikthash, Zustellzaehler, Lease, Wiederholung und Pruefstatus |

Zusammengesetzte Fremdschluessel verhindern eine falsche Kombination aus Konto,
Mandant und Verbindung. Bestehende Rechnungsversuche werden vor der Verknuepfung
erneut auf Mandant, Verbindung, Anbieter, Referenz, Betrag und Waehrung geprueft.
Historische Zuordnungen werden nicht fuer ein neues Konto ueberschrieben.

Die Projektion enthaelt ausschliesslich einen simulierten Anbieterstand. Die
Urspruenge `development_fixture` und `invoice_simulation` sind getrennt. Vollstaendige
Webhooks, Karten-/Kontaktinformationen, Signaturen und Signierschluessel werden
nicht gespeichert. Verschluesselt persistiert werden nur erlaubte Routingfelder
mit einem Hash der wesentlichen Ereignisbedeutung sowie normalisierte Teststaende.

## Ablauf

```mermaid
flowchart LR
    A[Signierte Testmeldung] --> B[Signatur und Kontenzuordnung pruefen]
    B --> C[Dauerhaften Eingang speichern]
    C --> D[Worker mit zeitlich begrenzter Lease]
    D --> E[Aktuell gespeicherten Anbieter-Teststand pruefen]
    E --> F[Simulationsprojektion und Quittierung atomar]
    D --> G[Wiederholung oder manuelle Pruefung]
```

Eine signierte Nachricht bestaetigt die Herkunft des Ereignishinweises. Ihr
behaupteter Zahlungsstatus wird nicht fuer die Projektion verwendet. Stattdessen
loest sie einen Abgleich mit dem aktuell hinterlegten, separat geprueften
Anbieter-Teststand aus. Dieser muss zur gespeicherten Konto-/Transaktionszuordnung,
Referenz, zum Betrag und zur Waehrung passen.

Der Eingang wird vor dem Workeraufruf gespeichert. Die eigentliche Projektion und
Quittierung verwenden dieselbe Transaktion und einen erneut geprueften Lease-Token.
Ein Absturz oder Leaseverlust kann deshalb keinen halb bestaetigten Stand hinterlassen.
Abgelaufene Leases sind wiederaufnehmbar; nach hoechstens fuenf Fehlversuchen bleibt
ein Eintrag zur Pruefung erhalten. Claims und Kommandoausfuehrung sind begrenzt.

Revisionspruefung und erlaubte Zustandswechsel verhindern ein Zuruecksetzen bereits
bestaetigter Staende durch Pending-/Fehlersnapshots. Rueckerstattungen und andere
abweichende Staende werden getrennt behandelt. Dispute-, Chargeback- und noch
offene Refund-Hinweise gehen im ersten Providerpfad zur Pruefung; sie buchen kein Geld.

## Stripe und Payrexx

Stripe verwendet die Event-ID zur Dublettenpruefung und die verbundene Konto-ID
zur Kontenzuordnung. Der erste Parser bildet ausdruecklich Connect-Testereignisse
mit `event.account` ab. Eigene Stripe-Webhookvarianten ohne dieses Feld benoetigen
spaeter eine explizite, vertrauenswuerdige Kontenkonfiguration.

Payrexx dokumentiert keine vergleichbare Event-ID; Transaktionszeit und UUID sind
keine eindeutige Version jedes Zustandswechsels. Der semantische Schluessel fasst
identische Zustellungen zusammen. Eine erneute Zustellung nach Verarbeitung kann
eine neue Quellenpruefung vormerken; parallele Zustellungen werden zusammengefasst.
Dadurch bleibt auch ein wiederkehrender Zustand bearbeitbar. Identische Belege
werden nicht mehrfach angelegt. Abweichende Inhalte unter derselben Ereignisidentitaet
werden als Konflikt abgewiesen.

Bei jeder Zustellung wird die dokumentierte Raw-Body-Signatur erneut geprueft.
Die Parser begrenzen Groesse und JSON-Tiefe und speichern keine PII. Alte, bereits
angenommene Belege koennen ohne erneute Pruefung einer inzwischen abgelaufenen
Transport-Signatur verarbeitet werden; sie wurden vor der Persistenz authentifiziert.
Es existiert weiterhin kein oeffentlicher Webhook-Endpunkt.

Stripe-/Payrexx-Fixture-IDs sind jetzt an den Zahlungskontext gebunden. Der bisherige
globale Stripe-Platzhalter und die konstante Payrexx-Transaktions-ID wurden ersetzt.
Snapshots einer fremden externen ID werden abgewiesen.

## App, Plattform und Worker

Die bestehende Aktion Jetzt zahlen bleibt eine Simulation ohne Checkout-URL.
Bei einem konfigurierten Konto wird der persistente Rechnungsversuch atomar mit
der neuen Transaktionsidentitaet verknuepft. Ohne neue Kontenkonfiguration bleibt
die bisherige Simulation verwendbar. Ein konfiguriertes deaktiviertes oder
mehrdeutiges Konto sperrt Button und POST; es gibt keinen stillen Rueckfall.

Die zentrale Plattformansicht bietet fuer bereite Stripe-/Payrexx-Verbindungen
fuenf feste CHF-10-Szenarien: Bestaetigung, Mehrfachzustellung, vertauschte Reihenfolge,
temporaerer Fehler und unbekannte Transaktion. Oberflaeche, Meldungen und Kommando
sind in DE/EN gepflegt. Angezeigt werden nur Status und Zaehler, keine Schluessel
oder Payloads. Letzte Belege und offene Prueffaelle bleiben sichtbar.

Plattformadministratoren koennen Retry-/Review-Belege mit begruendetem Audit erneut
vormerken. Rechte, aktive Verbindung und Status werden unter Sperre erneut geprueft.
Die Sperrreihenfolge entspricht der des Workers; fremde Mandanten und bereits
laufende/abgeschlossene Belege sind fuer diesen Bedienpfad ausgeschlossen.

```text
php artisan clubunio:payment-events:process --tenant=19490 --limit=50
```

Das Kommando verarbeitet nur faellige Simulationsbelege, maximal 100 pro Aufruf.
Es installiert keinen Timer, Dienst oder Queue-Worker. Saferpay tritt nicht in
diesen Parserpfad ein; dessen Verbot kontinuierlichen Anbieter-Pollings bleibt erhalten.

## Pruefung und DEV-Auslieferung

Gezielte Regression: 123 Tests / 1085 Assertions einschliesslich bisheriger
Rechnungs-/App-Simulation, RaiseNow und Saferpay. Unabhaengige Reviews prueften
Kontenbindung, semantische Payrexx-Wiederholungen, Absturz-/Lease-Fencing,
deaktivierte Konten, Replay-Rechte und Datenminimierung.

Die PostgreSQL-DDL wird aus der Laravel-Migration ohne PDO-Verbindung erzeugt,
exakt gehasht und vor Ausfuehrung mit der geprueften Datei verglichen. Verschluesselte
DEV-Sicherung und vollstaendiger Restore in eine private temporaere Datenbank mit
352 vorhandenen Tabellen bestanden. Die drei neuen Tabellen wurden dort sowie in
einem zurueckgerollten DEV-DDL-Lauf geprueft, bevor sie auf DEV angelegt wurden.

Runtime-Paket: `tools/release-payment-events-dev.py`; vorherige Dateihashes,
frische Datenbankfreigabe und lokale Quelldateien werden geprueft. Der Installer
sichert Dateien/Caches und stellt bei Fehlern den vorherigen Runtime-Stand wieder her.
Die additive Datenbankmigration bleibt dabei erhalten; kein automatischer Restore
oder Loeschen von Daten. Eine beim ersten Paketieren erkannte alte Staging-Adresse
wurde vor der Runtime-Installation korrigiert; der abgebrochene lokale Beleg bleibt
unter `storage/framework/testing/payment-events-dev-release-aborted-staging` erhalten.

Die erste native Abnahme erkannte ausserdem eine unnoetige Zeilensperre auf dem
vorhandenen unveraenderlichen Rechnungsversuch. Dessen App-Rolle besitzt absichtlich
nur SELECT/INSERT. Der Installer stellte die Runtime automatisch zurueck.
Die Zuordnungspruefung liest diesen Beleg jetzt unter der Verbindungssperre und
mit abgesicherter Fremdschluesselreferenz; die bestehenden Rechte wurden nicht
erweitert. Nach der Korrektur bestanden 28 gezielte Tests / 265 Assertions.

Zweiter Runtime-Lauf erfolgreich: 21 Dateien, 55 native Rollbackchecks.
Dateisicherungen und Installationsbeleg:
`/root/clubunio-integration-platform-20261207-payment-events-r1`.
Die drei additiven Tabellen und die Migration sind auf DEV vorhanden.
Nur FC Horizon DEMO19490: Stripe3 und Payrexx22 bereit; die App-Auswahl bleibt
Stripe. Je Anbieter sind fuenf zentrale Testablaeufe persistent abgenommen.
Ein separater Workerprozess hat beide faelligen Retry-Belege erfolgreich
verarbeitet. Zehn Belege sind verarbeitet, zwei absichtlich unbekannte Objekte
bleiben zur Pruefung erhalten. Bestehende Versuchstabelle weiterhin ohne UPDATE-
Recht fuer die App; HTTPS-Login DE/EN200 und Zahlungsendpunkt ohne Session401.


Abschlussbeleg: `evidence/integration-platform-dev-20261206/release.json`, Abschnitt
`payment_events`. Vollstaendiger isolierter Offline-Gesamtlauf vor Push und danach
GitHub-Status fuer die exakte Commit-ID bleiben verbindlich. Stage und PROD sind
nicht Bestandteil dieser Auslieferung.

## Naechste Transportstufe

Offen bleiben echte Anbieter-Testkonten, serverseitig gebundene Signierschluessel,
Authentifizierung/HTTP-Transport, oeffentliche Eingangsroute, echte API-Neuabfragen,
Backoff/Rate-Limits beim Anbieter und Sandboxabnahme. Vor einer finanziellen
Verbuchung sind deren eigene Berechtigungen, Abgleichvertraege und Freigaben
umzusetzen. Dieser Stand ist keine Freigabe fuer echte Zahlungen.

Quellen: [Stripe Webhooks](https://docs.stripe.com/webhooks),
[Stripe Direct Charges](https://docs.stripe.com/connect/direct-charges.md?platform=web&ui=stripe-hosted),
[Payrexx Webhooks](https://docs.payrexx.com/developer/guides/webhook),
[Payrexx Transaktionsformat](https://docs.payrexx.com/developer/guides/webhook/transaction).
Payrexx wurde zusaetzlich ueber den offiziellen Dokumentations-MCP abgeglichen.
