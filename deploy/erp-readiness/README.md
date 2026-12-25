# ERP auf Stage am 25.12.2026

[Aktueller Bericht](REPORT.md) mit Buchungsprobe und offenen Freigaben.

## Entscheid und Migrationsplan

Ausschliesslich Stage. SV Sissach ERPNext Pilot (253) und FC Auenblick Stage (264) haben je eine separate ERP-Testlizenz. Grundtarife und Anbieter bleiben unverändert. Nur Plattformadmins dürfen das Modul mit Begründung ändern und eine Einrichtung starten. Pro Verein gibt es einen Einrichtungssatz mit eindeutiger Site. Auch ein explizit berechtigter ERP-Admin darf keine Firma anlegen, löschen oder umhängen. Lizenzentzug widerruft Zuweisungen. Erneutes Aktivieren braucht neue Zuweisungen.

1. Vorhandene Stage-Basis mit Zugriffstabelle, Rollen und Einrichtung voraussetzen. Bindungen, Worker und Sicherung prüfen. Die allgemeine Migration legt das Modul standardmässig deaktiviert an. Auf diesen beiden Stage-Installationen wurde stattdessen einmalig license.sql auf der gemeinsamen ClubUnio-Datenbank ausgeführt. Nie beide DDL-Wege kombinieren. stage.sql erweitert die Rollenprüfung für die beiden Testvereine.
2. build.py erzeugt ein binäres Stage-Archiv auf stdout. Im geschützten Stage-Arbeitsverzeichnis apply.py check und danach apply verwenden. Abweichungen zur Basis vorher klären. Die Ergänzungen für Frappe und Operator gemäss [zweitem Verein](second/README.md), [Rollen](roles/README.md) und [Design](design/README.md) separat prüfen. Nach jeder Neuprovisionierung Cache-Trennung und Rollen erneut prüfen.
3. verify.php und license-check.php im Stage-Anwendungskontext prüfen. Der Lizenztest läuft mit Rollback. Anschliessend beide Abgleichsdienste und den Einstieg in Edge prüfen. Bei Rückbau Zugriff zuerst sperren und Sitzungen entziehen, Abgleich prüfen, dann apply.py rollback aus dem gleichen Sicherungsverzeichnis. Die additive Spalte und Auditdaten bleiben erhalten. Vorversionen ohne Lizenzprüfung dürfen keinen Zugriff eröffnen.
4. Keine Übernahme der Testfreischaltungen, Hosts oder IDs in Produktion. Vor einer Freigabe sind die fachliche Bestätigung der für Stage geprüften Kontenwahl, frische MFA-Anmeldungen und Abschluss der offenen Einrichtung von 264 erforderlich. Erst nach ausdrücklicher Erlaubnis den separaten PROD-Releaseplan und Wiederherstellungstest gemäss CLUBUNIO-PROD-RELEASE-GATE.md durchführen.

## Prüfumfang

Edge mit bestehender Sitzung erreichte bei beiden Vereinen die Buchhaltung. Die Finanzleitung sah keine Einrichtung, die Leserolle bei 264 keine Anlageaktionen für Ein- oder Ausgangsrechnungen. Beide Lizenzanzeigen waren aktiv. Geprüfte Breiten bei 253 lagen zwischen 320 und 1792 Pixeln. Die Rollenmatrix verwendet synthetische Identitäten und simuliert Teile des SSO. Keine echten Buchungen oder Zahlungen. Der deutsche Ergänzungskatalog umfasst 151 Paare. Er deckt die geprüften Oberflächen ab, eine vollständige Übersetzung aller ERPNext-Erweiterungen ist offen.
