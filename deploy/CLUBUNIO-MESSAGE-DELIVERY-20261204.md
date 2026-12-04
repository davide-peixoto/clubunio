# Nachrichtenversand vor dem Plattformwechsel

Betreiberauftrag vom04.12.2026: selbststaendige Arbeiten bis PROD abschliessen,
vor dem Wechsel am10.12.2026 keine echten Nachrichten versenden.

`MessageDeliveryGate` sperrt Mailtransporte, externe Laravel-Notifications,
Kampagnen, Test-Outbox, Push-Outbox/FCM und beide Keycloak-Einladungspfade.
Array-/Log-Mailtransporte bleiben fuer lokale Vorschauen moeglich; die bisherigen
Empfaenger- und Datenschutzregeln gelten zusaetzlich. Datenbank-Notifications
bleiben interne Ereignisse. Gesperrte Worker beanspruchen keine Outbox-Eintraege.

Die Freigabe erfordert gleichzeitig `enabled=true` und den Zeitpunkt
10.12.2026,00:00Europe/Zurich. Standard ist false, auch wenn ein bestehender
Konfigurationscache den neuen Schluessel noch nicht kennt. Keine automatische
Datumsfreigabe. Vor einer spaeteren Freigabe vorhandene Warteschlangen separat
pruefen; sie werden durch die Sperre nicht geloescht. Die Betriebsfreigabe
ist ein gesonderter gepruefter Konfigurationsrelease. Keine Secrets/ENV-Aenderung
oder Datenmigration fuer diese Sperre.

Sieben bestehende Runtime-Dateien werden gezielt ergaenzt, fuenf Dateien neu
bereitgestellt. Native Varianten und ACLs bleiben erhalten. Owner-Adapter sichert
Vorherbilder, prueft genaue Vorher-/Nachherhashes und geschuetzte Konfiguration,
fuehrt die Read-only-Abnahme als App-Benutzer aus und nimmt bei Fehlern nur seine
eigenen Dateien zurueck. PROD ausschliesslich ueber den SVS-Release-Gate.

Die Offline-Testsuite simuliert bereits freigegebene Transporte mit Array-Mail
und gefakten Providern; nur in dieser Testumgebung wird die Zeit-/Freigabehuelle
explizit geoeffnet. Native Tests verwenden diese Ausnahme nicht. Eigene
Sperrtests pruefen Default, Stichtag, manuelle Freigabe, kaputte Konfiguration,
SMTP-/Provider-Ausnahmen, beide Einladungen und Worker ohne Datenbankzugriff.

DEV, Stage und PROD abgeschlossen: je18 Read-only-Checks als tatsaechlicher
App-Benutzer bestanden, HTTPS /up jeweils200, Versand0. Sieben gezielte
Sperrtests/30 Assertions lokal erfolgreich; DE/EN3086 Schluessel konsistent.
PROD-Gate5293443095fc4d4d8c062cea699610fc aktiviert,272 native
Erhaltungspruefungen, Wiederholung0Writes, unveraendertes Schema191. Kein
Live-Deltaimport und keine Daten-/ENV-/Cachemigration.

[Sanitisierte Livebelege](evidence/message-delivery-20261204/live.json).
Vorherbilder liegen je Instanz im dort ausgewiesenen privaten Releaseordner.
Eine spaetere Quellruecknahme auf PROD benoetigt wieder den verpflichtenden Gate.
Kein echter Versand ist Bestandteil dieser Abnahme.


## Direkte Wallet- und Meta-Transporte

Nachinventur: AppleWalletPush verwendet direkt cURL, der DEV-Meta-Testpublisher
direkte Graph-API-Aufrufe. Daher auch diese Wege vor Credentials/HTTP sperren.
Der Walletworker beendet vor Pass-/Registrierungszugriff; Revisionen,
Registrierungen, Versuche und Wiederholzeiten bleiben erhalten. Meta-Ziel bleibt
unsichtbar, publish und der separat aufrufbare Transport pruefen unabhaengig.
Bestehende Plattform-/Providerfreigaben werden dadurch nicht erweitert.

Zwei neue Offlinefaelle pruefen verbotene Walletmethodenaufrufe sowie direkte
Transportaufrufe vor Datenbank/Netzwerk. Zusammen mit Walletregression21 Tests/
109 Assertions bestanden, DE/EN3086 Schluessel unveraendert. Native Probe erweitert
um vier Read-only-Pruefungen. DEV/Stage je vier gezielte Dateien, PROD sieben
einschliesslich des folgenden Bexio-Deltas installiert. Alle Instanzen je22
Read-only-Checks, HTTPS200, Versand0. Kein Schema-, ENV- oder Cachewechsel.


Beim PROD-Nachtrag ausserdem das bereits auf DEV/Stage gepruefte minimale
Bexio-Unterkontakt-Delta ab72e4d0 uebernommen: explizit contact_sub_id=null,
fehlende/abweichende Remote-Werte blockieren die Vollbestaetigung. Drei weitere
Dateien, Dreiwege-Abgleich gegen3c1f5ddf mit Erhaltung der PROD-Varianten.
Erweiterte native Rechnungspruefung bleibt vollstaendig simuliert und rollt alle
Fixtures zurueck. Keine erneute Ledger-Migration oder externe Freigabe.


PROD-Gate6f613cf7cbda43008b319ad17e070257 aktiviert am04.12.2026,
16:40 CET:273 Erhaltungschecks, Konflikte0, Delta-/Wiederholung0Writes,
Schema192 unveraendert. Zusaetzlich55 native Rechnungschecks mit Rollback,
persistente Fixtures0, reale externe Transferfunktion weiterhin gesperrt.
[Abschliessender sanitiserter Livebeleg](evidence/message-delivery-direct-20261204/live.json).
Vorherbilder der Nachtraege stehen in diesem Beleg. Ruecknahme dieses Nachtrags
zuerst aus dessen eigenen Sicherungen, dann gegebenenfalls die anfaengliche
Versandsperre; PROD jeweils nur ueber einen neuen verbindlichen Release-Gate.
Keine ganze Datenbank zurueckspielen und keine wartenden Ereignisse loeschen.
