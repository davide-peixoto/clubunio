# Worldline Saferpay: Dokumentationsabgleich und DEV-Erweiterung

Stand 06.12.2026. Umfang: synthetische Offlineentwicklung nach Saferpay JSON API
Spec 1.55. Die vom Betreiber verlinkte Worldline-Seite beschreibt Saferpay;
andere Worldline-Produkte und reine Acquiring-Vertraege sind damit nicht abgedeckt.

## Befund und Korrekturen

| Bisheriger Stand | Umsetzung |
| --- | --- |
| `ReturnUrl` als String | Dokumentiertes Objekt mit `Url` |
| Interne Referenz unveraendert als OrderId | Deterministischer 43-Zeichen-Anbieterbezug, passend auch fuer TWINT/iDEAL; volle ClubUnio-Referenz bleibt erhalten |
| Globale synthetische Transaktions-ID | IDs und Token aus Mandant, Verbindung, Rechnung, Referenz, Betrag und Waehrung |
| Assert-Ausschnitt ohne Lifecycle | Initialize, ereignisgesteuertes Assert und Capture als getrennte synthetische Schritte |
| Keine Unterscheidung des Transaktionstyps | Nur `PAYMENT` kann einen synthetischen Zahlungserfolg ergeben; `REFUND` wird abgewiesen |
| Refund-RequestId nur aus Referenz | Verbindung, Rechnung, Capture, Betrag und bisheriger Erstattungsstand bilden die wiederholbare Operations-ID |
| Allgemeiner periodischer Abgleich im Plan | Saferpay-Ausnahme: kein kontinuierliches Polling |

`SaferpayAdapter` verwendet denselben Initialisierungsvertrag wie der neue
`SaferpayPaymentSimulation`. Betrag bleibt als Minor-Unit-String erhalten.
Synthetische Customer-/Terminalwerte sind pro Mandant und Verbindung getrennt.
Die Requests beschreiben Testbasis, JSON-Header, 100-Sekunden-Timeout und
ausgeschlossene Parallelitaet. Sie besitzen keinen ausfuehrbaren Transport.

Der Simulator umfasst Initialisierung, Autorisierung, Capture, bereits erfolgtes
Capture, Pending, Abbruch und Fehler. Bereits erfasste Zahlungen erhalten kein
zweites Capture. Capture-Antworten besitzen `Status` und `CaptureId` auf oberster
Ebene; sie werden nicht als Assert-Transaktion fehlinterpretiert.

Die Pruefungen binden Request-/Response-ID, Token, Transaktions-ID, Capture-ID,
OrderId, Betrag, Waehrung und erwarteten Schritt. Customer/Terminal werden im
Request geprueft; deren Echo wird nicht als erfundenes Antwortfeld verlangt.
Widerspruechliche Fehlerantworten mit angehaengter Autorisierung sowie manipulierte
Requestfelder koennen kein Capture ausloesen. Unbekannte Snapshotstatus ergeben
`review`; unbekannte Szenarien oder Lifecycle-Antworten werden abgewiesen.

Return und serverseitige Benachrichtigung sind ausschliesslich Ausloeser fuer
Assert. Es wird keine Saferpay-HMAC-Signatur erfunden und kein Callback-Endpunkt
freigeschaltet. Retry-Deskriptoren beachten `Behavior`, behalten die RequestId
und erhoehen den RetryIndicator bis maximal 9. Sie fuehren keine Wiederholung aus;
`RETRY_LATER` erfordert zusaetzlich eine geaenderte Bedingung.

## Zentrale Plattformoberflaeche

Bei einer bereiten Saferpay-Simulationsverbindung kann die Plattformverwaltung
die sieben Szenarien mit fest CHF 10.00 ausloesen. Route:
`POST /platform/tenants/{id}/integrations/saferpay/simulation`.
Featureflag, aktueller Plattformadministrator, Mandant und gesperrte Verbindung
werden erneut geprueft. Der Browser darf nur das Szenario bestimmen.

DE/EN-Texte verwenden die vorhandenen Plattformkomponenten. Oberflaeche und Audit
erhalten nur eine erlaubte Zusammenfassung; keine Token, Requestbodies oder URLs.
Auch ein synthetischer Erfolg liefert oben weiterhin `status=pending`,
`simulation=true` und `checkout_url=null`. Es werden keine Rechnungen gelesen,
keine Zahlung gebucht und keine Anbieterzugangsdaten verwendet.

## Abnahme und Rueckweg

Gezielte Tests decken Kontextwechsel, verfremdete Antworten, Fehler-/Erfolgsmischung,
doppeltes Capture, Retrygrenzen, kurze Referenzen, Refund-IDs, Plattformrechte,
abgelaufene Sessions und beide Sprachen ab. Keine neue Datenbankmigration und
kein Flutter-/APK-Wechsel erforderlich.

Der DEV-Helfer `tools/release-saferpay-dev.py` prueft die exakten Ausgangshashes
gegen die vorherigen Installationsbelege. Er liefert nur die fest aufgefuehrten
Runtime-Dateien und den Rollback-Pruefer aus. Der bestehende Installer sichert
Dateien und Caches privat, prueft die native DEV-Datenbank und stellt bei einem
Fehler den vorherigen Dateistand wieder her. Stage und PROD sind ausgeschlossen.

DEV-Auslieferung: 11 Runtime-Dateien, keine DDL; 39 native Rollbackchecks erfolgreich.
71 gezielte Tests / 718 Assertions und DE/EN-Sprachpruefung bestanden. Nur
FC Horizon DEMO19490 besitzt Saferpay-Simulationsverbindung12; die App-Auswahl
bleibt Stripe3. Ein synthetischer Capture-Ablauf mit drei Schritten wurde zentral
abgenommen. HTTPS-Login DE/EN jeweils 200, Zahlungsendpunkt ohne Session 401.
Private Dateisicherungen: `/root/clubunio-integration-platform-20261206-saferpay`.

Der abschliessende Auslieferungsbeleg steht unter
`evidence/integration-platform-dev-20261206/release.json`, Abschnitt `saferpay`.
Vor jedem Push ist der komplette isolierte Offline-Gesamtlauf verbindlich.

## Verbleibende Anbieterabnahme

Echte Testkundennummer, Terminal-ID und dedizierter JSON-API-Zugang fehlen noch.
Backoffice-Passwort und JSON-API-Zugang sind getrennt. Spaeter ist entweder Basic
Authentication oder ein Clientzertifikat einzusetzen; beides zusammen ist unzulaessig.
Konten-/Zahlungsmittelrechte, reale Sandbox-Zustellung, dauerhafter Ereigniseingang,
persistente Token-/Transaktionszuordnung, kontrollierte Wiederaufnahme und finanzielle
Verbuchung bleiben eigene Arbeitspakete. Erstattungsautorisierung mit gegebenenfalls
weiterem Capture ist noch kein implementierter Lifecycle. Die bestehende
Refund-Klasse erstellt nur synthetische Requestbeschreibungen.

## Offizielle Quellen

- [Worldline Integrationsablauf](https://worldline.com/de-ch/home/top-navigation/developers/e-commerce-developer/integration)
- [JSON API Spec 1.55](https://saferpay.github.io/jsonapi/)
- [Payment Page Integration](https://docs.saferpay.com/home/integration-guide/licences-and-interfaces/payment-page)
- [Fehlerbehandlung](https://docs.saferpay.com/home/integration-guide/licences-and-interfaces/error-handling)
- [Refunds](https://docs.saferpay.com/home/integration-guide/licences-and-interfaces/transaction-interface/refunds)
