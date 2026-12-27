# Betriebsnachweis zur Datensicherung vom 25.12.2026

Der Release 1813482e2caf44508e716beff7ae3103 mit Quellstand f9a3eb610d2355234c13cb23f2d38c6e362cd621 wurde um 21:59 UTC über den versiegelten ClubUnio-Wrapper aktiviert. Der geprüfte Plan hat SHA-256 4d34e990a5ed81e9897ccf3c09e10f86a5d6d2226d8546cbc73c6f5576f43c56. Die frühere Planung ohne Mail wurde nicht ausgerollt. Inspect, Check und Apply des endgültigen Plans liefen jeweils mit 370 Prüfungen. Keine geänderten Anwendungstabellen, keine Abweichung der geschützten Runtime. Die installierten Units und Skripte wurden byteweise verglichen. Der Migrations- und Rücknahmeplan steht in [MONITOR.md](MONITOR.md).

## Erstabnahme

- Zwölf automatisierte Sicherungstests und der vollständige Offline-Lauf mit 3’053 bestandenen und 1’297 profilbedingt ausgelassenen Tests waren erfolgreich.
- Beide Timer sind aktiv. Der manuelle Start des wöchentlichen Dienstes unter systemd endete erfolgreich. Auch die anschliessende Viertelstundenprüfung war grün für die fünf ClubUnio-Sicherungen und den Wiederherstellungstest.
- Die aus Google Drive zurückgelesenen PostgreSQL-Sicherungen wurden in einem separaten Cluster ohne TCP-Zugriff wiederhergestellt. Der Test zählte 460 Tabellen in DEV, 474 auf Stage, 374 in PROD und 101 in Keycloak. Fünf weitere Archive wurden entschlüsselt und vollständig gelesen. Die Rollendatei wurde inhaltlich erkannt und nicht ausgeführt.
- ERPNext wurde in einem isolierten MariaDB-Container geprüft. Der Import ergab 806 Datenbankobjekte. Auch CRM und Index wurden entschlüsselt. Die temporären Systeme wurden entfernt. Kein Vereinsimport und kein Anbieterwechsel.
- Die alte Borg-Verbindung bleibt auf Wunsch offen. Der SMTP-Dienst bestätigte genau eine Warnung an die technische Plattformadministration. Die zweite Prüfung hat keine doppelte Warnung ausgelöst. Der generische MySQL-Host hat null Anwendungsdatenbanken. Die ERP-MariaDB wird separat geprüft.
- Der Aufbewahrungsplan markierte drei lokale PostgreSQL-Stände zur Sichtung. Keine Archive wurden gelöscht. Der Nachweis gilt für einen getrennten Cluster und Container auf dem vorhandenen Host. Er belegt keinen physischen Ersatzhost oder einen vollständigen externen Wiederanlauf.
