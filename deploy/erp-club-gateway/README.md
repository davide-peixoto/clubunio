# ERP-Zugriff auf ClubUnio PROD am 26.12.2026

## Umfang und Migrationsplan

Voraussetzung ist das freigegebene Paket in ../erp-permissions. Das Webpaket ergänzt die Versionsnummer der Zuweisung und die sitzungsbezogene Lesefunktion. Das laufende System hatte keine Zuweisungen. Der Installer bricht bei unerwartetem Bestand ab. Er sichert beide Routendateien und den Cache, prüft alle alten Routen und die vier Ergänzungen und aktiviert die SQL-Erweiterung mit gesondert versiegelten Ausführungsrechten in einer Transaktion. Keine Daten aus Stage übernehmen.

Das Paket ist als technisches Backend aktiv. Es erzeugt weder Lizenzen noch Sites oder Keycloak-Clients. Die Bedienoberfläche und die ERP-seitige Umsetzung müssen vor dem produktiven Vereinseinsatz getrennt abgenommen werden. Die zentrale Owner-Site bleibt ausgeschlossen.

- POST /platform/tenants/{tenant}/erp-license über die geschützte Plattformverwaltung. enable oder disable als action, bind nur mit geprüfter Site. Keine frei wählbare Site im Request.
- POST /integrations/erpnext/roles im aktiven Vereinskontext mit tenant, account und modules. Leere Liste entzieht die Zuweisung. Nur Vereinsadmins dürfen zuweisen. erp_admin erfordert zusätzlich die Vereinsadminrolle des Ziels.
- GET /integrations/erpnext/open verwendet /desk/setup/home. Der optionale Parameter next unterstützt /desk und Direktziele für einzelne Einkaufs- und Verkaufsrechnungen.
- POST /api/clubunio/erp-sites/{tenant}/authorize benötigt eine private Site-Zuordnung und deren separaten Bearer-Nachweis. Der ERP-Client muss die OIDC-Signatur, Client, MFA, State, Nonce und PKCE prüfen und den Zugriff fortlaufend gegen Rollen und Version abgleichen. Die Antwort ist keine eigenständige Anmeldung.

Für jeden neuen Verein eine eigene isolierte ERPNext-Site mit eingeschränkter Firmenverwaltung sowie eigenem OIDC-Client und eigener Bridge einrichten. Erst nach Prüfung der Identität, Mandantentrennung, automatischen Sicherung und Rollenabbildung darf die private root-verwaltete Zuordnung unter /etc/clubunio/erp-sites freigegeben werden. Vor Zugriff die Domain und das Zertifikat verifizieren. Keine realen Bindungen oder Secrets im Repository.

## Belege

Die erste Inspektion stoppte vor jeglicher Aktivierung wegen unterschiedlicher PostgreSQL-Klammerung bei BETWEEN. Die eng begrenzte Normalisierung im Releasewerkzeug besteht 14 Tests. Der Vergleich beider vollständiger Schemas ergab danach Gleichheit. Die ursprüngliche Baseline bleibt unverändert.

Release 92655481f1c041a8b6b6940579383bb3 aus a54c3d799cb760e1d1860cad55ef81f41f3fabd6 mit Plan 4f198d7f2691fa09c25f8b9464ff8730712cfb2009a9a900b859215784d281f9. Inspect, Check und Apply je 373 Prüfungen, keine Bestandsänderungen oder Runtime-Abweichungen. 779 statt 775 Routen. Externe Negativproben ergaben 401 am Einstieg, 419 bei beiden POSTs ohne CSRF und 403 für die ungebundene Bridge. CMS-Prüfsummen weiterhin HTTP 200. Keine aktive Lizenz, Zuweisung oder Auditzeile. Die isolierte SQL-Probe mit zwei synthetischen Vereinen bestätigte zusätzlich steigende Sitzungsrevisionen. Keine erfolgreiche persönliche Vereinsanmeldung auf PROD getestet.

## Rücknahme

Nur über einen neuen geprüften Release. Nach Vergleich mit receipt.json bei unveränderten Dateien die beiden Routendateien und den Cache aus before atomar mit originalen Berechtigungen wiederherstellen. Nur unveränderte neue Dateien entfernen. Die additive Datenbankerweiterung zunächst belassen. Für den Rückbau der Lesefunktion und der Versionsspalte zuerst Abhängigkeiten und Bestand separat prüfen. Keine pauschale Datenrücksicherung.

## Releasewerkzeug

Release ea37767dfaba42319169e35ee056456a aus 7589381fc05bc578aa3f58cb7c28fdc12a4b0617 mit Plan 8170fc63021ae25a67d37037ba14e266f77d5d99928da12996eb57020380b95f. Die bereits für das Webpaket geprüfte Werkzeugversion wurde mit eigener versiegelter Prüfung und je 373 Kontrollen am Standardpfad aktiviert. SHA-256 c9fd3e876f3600a20f167adbca0da48d6a1c4429b25f1cc451f711b4b556109e. Die Rücknahme erfordert einen separaten geprüften Austausch anhand der gesicherten original.py und einen erneuten Nachweis des PostgreSQL-Roundtrips. Die alte Version allein stoppt bei der bekannten Klammerung.
