# SV Sissach: lokale Konten für die Einladungswahl aktivieren

Am 11.12.2026 wurden in ClubUnio PROD auf ausdrücklichen Auftrag genau 69
inaktive persönliche Konten des SV Sissach aktiviert. Geändert wurde das
lokale Feld `accounts.active`. Der Release prüfte die exakte Kontomenge
vorab. Die Konten hatten keine Passwörter, Keycloak-Verknüpfungen,
Migrationseinträge, Portalrechte oder Vereinszuordnungen ausserhalb des
SV Sissach. Alle anderen Felder der betroffenen Konten wurden in derselben
Transaktion verglichen. Rollen und Portalrechte bleiben wie bisher.

Die native App-Rolle bestätigte nach der Freigabe 67 Konten mit
Status für eine Ersteinladung. Die bisher erfassten Keycloak-Zuordnungen
und Migrationseinträge sind in gleicher Anzahl vorhanden. Die
Aktivierung lief ausschliesslich über PostgreSQL. Keycloak, E-Mail und
der normale Live-Import wurden dabei nicht aufgerufen.

Der einmalig erlaubte PHPMaker-Export las 100 Tabellen in
einer SNAPSHOT-Transaktion. 102 Dateien wurden
anhand ihrer Prüfsummen bestätigt und privat für den Kopietest bereitgestellt.
PROD-Release `be186c3dacc6420280888ce9af60de60` bestand
293 Erhaltungsprüfungen, der zweite Kopieabgleich
schrieb keine Daten. Schema und Runtime-Vertrag sind unverändert.
App und Vereinsdomain antworteten nach dem Release mit HTTP 200.
[Aggregierter Freigabebeleg](evidence/svs-local-account-activation-20261211.json).

Eine Rücknahme muss erneut durch den PROD-Release-Gate. Vor einer
Deaktivierung sind seit der Aktivierung hinzugekommene Einladungen,
Kontoverknüpfungen und Berechtigungsänderungen pro Konto zu prüfen.
