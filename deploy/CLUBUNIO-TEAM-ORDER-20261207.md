# Teamreihenfolge und Staff (07.12.2026)

## Verhalten

My Teams zeigt eigene Mannschaften (aktive Staff-/Spielerzuordnung des eigenen
Mitglieds oder eines freigegebenen Kindes mit Terminrecht) zuerst. Danach gilt
die Vereinsreihenfolge. Die Automatik ordnet Aktivmannschaften, Junioren von
älter nach jünger, Senioren und Verwaltung; unbekannte Kategorien stehen vor
der Verwaltung. Gleiche Kategorien werden natürlich nach Namen sortiert,
beispielsweise D7a vor D7b. Namen sind eine Anzeigeheuristik, keine Berechtigung.
Andere Sportarten und individuelle Vereinsstrukturen können manuell sortieren.

Unter **Verein → Mannschaften → Teamreihenfolge in der App** können aktive
Admins und Geschäftsstelle auf manuelle Reihenfolge umstellen, Mannschaften
ziehen oder mit den Pfeilen verschieben und speichern. Die Automatik lässt
sich wiederherstellen. Eigene Teams bleiben pro Benutzer oben.

Staff: Trainer zuerst, Assistenten danach, übrige Funktionen nach Katalograng
und Namen. Semantische Funktionscodes haben Vorrang vor bekannten DE-/EN-
Funktionsbezeichnungen; keine fest angenommenen Funktions-IDs. `IsTrainer`
behält seine bisherige Bedeutung für Haupt- und Assistenztrainer. Die neue
Anzeigesortierung ändert keine Dossier-/Trainerrechte.

## Speicherung und API

Keine DDL-/Importvertragsänderung. Die zentrale Einstellung
`mobile/MY_TEAMS_DISPLAY_ORDER` in `clubora.tenant_settings` enthält verschlüsselt
eine JSON-Liste nativer Mannschafts-IDs, unabhängig von der Saison. Neue Teams
werden bei manueller Konfiguration hinten mit automatischer Unterreihenfolge
angefügt. Änderungen protokolliert `setting_changes`.

Die Schreibaktion prüft Rolle, aktives Konto, Mandant, vollständige aktive
Teammenge, Duplikate und einen Versionshash unter Mandantensperre. Änderungen
an Teams oder Einstellung verlangen ein erneutes Laden. Der allgemeine
Einstellungseditor darf diesen Schlüssel nicht schreiben. Profilkonten,
Trainer und technische Leitung erhalten keine Verwaltungsrechte dafür.

Die Summary-API bleibt stabil nach IDs paginiert und liefert `IsOwnTeam` und
`DisplayOrder`; erst die App sortiert die vollständig geladenen Summary-Seiten.
Keine zusätzlichen Detail-/Rosterabfragen je Mannschaft. Zusätzliche Abfragen
für Konfiguration und eigene Zuordnungen bleiben mengenunabhängig. Staff-DTOs
enthalten `StaffFunctionCode`, `StaffFunctionOrder`, `StaffDisplayPriority`.

## Prüfung / Auslieferung

Offline-Tests prüfen Staff-Priorität, automatische Kategorien, manuelle
Vereinsreihenfolge, Rücksetzen, Revisionen, Rollen, Fremd-IDs und Schutz des
allgemeinen Einstellungseditors. App-Tests prüfen zusätzlich unveränderte
Quelllisten, Berechtigungsmetadaten und Sortierung über Seitengrenzen ohne
Rosterzugriffe. Verbindliche vollständige Tests vor dem Push.

Quellcodeänderung: Backenddeployment und neuer nativer App-Build sind separat
bereitzustellen. Keine DEV-/Stage-/PROD-Einstellungen oder Vereinsdaten in diesem
Arbeitspaket verändert; keine native Geräte-/PostgreSQL-Liveabnahme behauptet.

## Stage-/PROD-Releasevorbereitung

Gezielter Zwölf-Dateien-Nachzug zusammen mit den bereits geprüften mobilen
Status-/Typ-Feldern. `tools/release-mobile-directory.py` erstellt native
Dreiwegvarianten; unbekannte Konflikte stoppen. Der Owner-Helfer
`deploy/mobile-directory-source-20261207.py` prüft jede Umgebung zuerst auf
einer frischen DB-Kopie, inklusive Speichern/Rücksetzen mit vollständigem
Rollback und Tabellenfingerprints. Live nur lesende QA als tatsächlicher
App-Benutzer, bestehende Konfiguration bytegleich erhalten, POSIX-ACLs sichern.
PROD ausschließlich inspect → versiegeln → apply über das vorgeschriebene Gate.
Keine DDL und keine bestehende Vereinsreihenfolge im Deployment ändern.
Abnahme und Releasebelege werden nach tatsächlicher Auslieferung ergänzt.
