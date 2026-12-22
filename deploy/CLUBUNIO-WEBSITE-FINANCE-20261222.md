# Website: Vereinsfinanzen und aktuelle Funktionen (22.12.2026)

Die DE/EN-Startseite bündelt die Finanzvorteile unter ClubUnio. Der Name des
intern angebundenen ERP-Produkts erscheint im Marketingtext nicht. Die bestehende
Themenwelt «Finanzen & Organisation» enthält eine aufklappbare Übersicht:

- Mitgliederbeiträge und Schweizer QR-Rechnungen.
- Mitglieder-, Kunden- und Lieferantenkontakte.
- Mobile Spesen und Belege mit Prüfung und Freigabe.
- Übergabe freigegebener Rechnungen und Spesen als Buchhaltungsentwürfe.
- Offene Posten sowie bestätigte Teil- und Vollzahlungen.
- Finanzübersichten, Filter und Exporte.

Umfang und Einrichtung werden im persönlichen Angebot besprochen. Die Seite
behauptet weder vollständige Anbieterparität noch automatische Bankzahlungen,
Steuer-/Lohnbuchhaltung oder bereits allgemein bereitgestellte Vereinssites.
Budgets, Kostenstellen und Bilanz werden nicht aus dem reinen Entwicklungsplan
als bestehende ClubUnio-Funktion abgeleitet. Quellen: Vereinsconnector,
Mitgliedersynchronisation, QR-Referenzservice, Finanzexport und Spesenübergabe
einschliesslich Release vom 21.12.2026. Betreiber-CRM wird nicht als allgemeine
Vereinsfunktion ausgegeben.

Anmeldungen und aktuelle App-Nutzungen werden in den vorhandenen Texten
berücksichtigt. Cloudflare wird gemäss dem abgenommenen Sicherheitsrelease
vom 13.12.2026 als bestehender Schutz beschrieben, ohne interne Regeln oder
Schwellenwerte zu veröffentlichen. Rollenbezogene Anmeldeverfahren sind
berücksichtigt. Drei sichtbare Demoaufnahmen, Lightbox und kompakter Aufbau
bleiben bestehen; keine öffentliche technische Roadmap oder Entwicklungshinweise.

## Veröffentlichung und Erhaltung

Das Paket enthält nur Root/DE/EN-Startseiten und Relaunch-CSS. Anfrageformular,
ERP-Übergabe, Intake-/Outbox-Code, Mail-/CAPTCHA-/Consent-Einrichtung,
Datenschutzseiten und Bilder bleiben byte- und ACL-geschützt. Fremde laufende
Datenschutz-/ERP-/Pfadänderungen gehören nicht in diesen Commit oder Release.

Der versiegelte Release verwendet Gateformat2 und ausschliesslich eine frisch
wiederhergestellte ClubUnio-PROD-Kopie, ohne Legacyexport oder -import. Schema,
Bestandsdaten und geschützte Runtime werden vor der Veröffentlichung geprüft.
Der Installer erhält POSIX-ACLs und weist Lesezugriff für Nginx/PHP-FPM nach.
Rückweg: private Vorherbilder und Dateimetadaten über einen neu geprüften
Release wiederherstellen; keine Datenbankrücksetzung.

Private Plan-, Prüf-, Veröffentlichungs- und HTTPS-Belege liegen unter
`/root/clubunio-releases/website-finance-20261222/`. Die vollständige isolierte
Offline-Regression ist vor jedem Push verbindlich; neue GitHub-Läufe werden
am tatsächlich synchronisierten Commit kontrolliert.
