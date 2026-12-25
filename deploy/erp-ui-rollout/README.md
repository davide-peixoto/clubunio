# ERPNext auf erp.clubunio.com am 25.12.2026

Technische Freigabe aus 785b422c5a956bed85974b54dcc8283fbdd04661. Release 2ffeb298e5b14ed0b8be5b728e9f74cf um 22:54 UTC, Plan SHA-256 5605a7271475b30755700b0d6e844eba1431d3978dfef8c5ae159e8db0ccb6a0.

## Migrationsplan und Nachweis

Vorab verschlüsselte Sicherung und isolierte Wiederherstellung mit produktivem Image und kompiliertem deutschem Frappe-Katalog. 48 Layoutprüfungen in der Browser-Testumgebung. Für eine erneute Prüfung einen frischen privaten Releaseordner und eine neue isolierte Probe verwenden. Die Quelldateien für den versiegelten Plan sind wie folgt zu benennen.

- deploy/erpnext-theme/desk.css als clubunio-desk-v5.css
- public/brand/blue-v1/clubunio-symbol.svg als clubunio-symbol-v1.svg
- public/brand/blue-v1/clubunio-logo-horizontal.svg als clubunio-horizontal-v3.svg
- public/brand/blue-v1/clubunio-logo-horizontal-white.svg als clubunio-white-v3.svg
- resources/brand/blue-v1/clubunio-app-icon-32.png als clubunio-app-icon-32.png
- deploy/erp-readiness/design/de.json als de.json
- deploy/erp-readiness/design/catalogue.py als catalogue.py

Inspect, Check und Apply über den Release-Wrapper. 370 Prüfungen im Apply, keine ClubUnio-Tabellenänderung oder Runtime-Abweichung. In ERPNext wurden 146 technische Übersetzungen ergänzt, fünf bereits vorhandene Zuordnungen erhalten. Insgesamt 164 Translation-Einträge. CSS in app_include_css und Favicon in Website Settings bestätigt. Alle fünf Dateien per HTTPS bytegleich geprüft. Keine Anmeldung im produktiven Desk geprüft. Keine Aussage über vollständige Übersetzung sämtlicher Frappe-Apps.

Keine Vereinsmigration und keine Änderungen an Rollen oder Lizenzzuweisungen. Eine Firma, null Hauptbuchzeilen vor und nach der Installation. Die Stage-spezifische Mandantenverwaltung, Lizenzierung und SSO-Zuordnung einschliesslich des Standardabsprungs bleiben ausgenommen. Voraussetzung für diese getrennte Freigabe sind produktionsfähige Zuordnungen, eine Genehmigung der notwendigen Schemaänderungen und erneute Nachweise zur Mandantentrennung.

## Rücknahme

Über neuen geprüften Plan und nach aktueller Sicherung nur unveränderte neu angelegte Übersetzungen anhand des privaten added.json entfernen. CSS-Eintrag gegen site_config.before abgleichen und selektiv zurücknehmen. Favicon auf den vorherigen leeren Wert zurücksetzen, sofern unverändert. Nur unveränderte neue Assets entfernen. Cache leeren und Einstellungen sowie Desk nachprüfen. Private Sicherungen und Belege bleiben auf dem Server.
