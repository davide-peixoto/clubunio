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

Releasebelege und abschliessende native Pruefwerte folgen nach erfolgreichem
DEV-/Stage-/PROD-Rollout. Kein echter Versand ist Bestandteil dieser Abnahme.
