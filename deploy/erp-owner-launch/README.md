# Eigener ClubUnio-Desk

Stage vom 27.12.2026. Der Link in der Plattformnavigation und im Kopf von ERPNext · Kunden und Support nutzt die vorhandene ERPNext-Route. Kein Wechsel des Vereinskontexts. Eingrenzung auf das aktive Plattformkonto info@clubunio.com mit eindeutiger Zuordnung zur bestehenden Owner-Identität, MFA, Host, Datenbank und passender ERPNext-Umgebung. Keine Impersonation. Der Server prüft die native Frappe-Autorisierungsadresse und übernimmt nur den Einmalwert. Keine Übergabe von Plattformtokens. Das geschützte Protokoll erp-owner.jsonl enthält Zeitpunkt, Konto und Umgebung.

Stage verwendet erp-dev.clubunio.com mit der vorhandenen ClubUnio Testfirma. Vorab Bench-Sicherung und Rollback-Probe. Eigener Keycloak-Client clubunio-erp-owner-stage, exakter Callback, Mindest-ACR clubunio-mobile-mfa, keine Passwort- oder Dienstanmeldung. Die einmaligen Stage-Skripte nur für die Erstinstallation verwenden. Der Zugang der Testfirma enthält System Manager, Accounts Manager, Sales Manager und Purchase Manager. Selbstregistrierung gesperrt. Keine Übernahme von Vereinsdaten. Keine Änderungen an produktiven ERP-Benutzern. Die Stage-Clientquittung liegt nur im geschützten Registrierungsverzeichnis und wird mit diesem gesichert.

Die native Probe vergleicht DE und EN, die Owner-Zuordnung, die Ablehnung ohne Sitzung, unabhängige OAuth-Starts, Callback, Client und MFA. In Edge wurde das persönliche Stage-Konto korrekt ausgeschlossen. Positive Abnahme mit der Owner-Sitzung vor PROD erforderlich.

Migrationsplan ohne DDL. Für PROD nur den Webanteil mit build.py prod vorbereiten, die sieben Dateien und den Owner-Wrapper versiegeln. Neue Prüfung auf wiederhergestellter PROD-Kopie über inspect, check und apply. Der produktive Keycloak-Client clubunio-erp-prod und die bestehende ERPNext-Site bleiben unverändert. Rücknahme mit freigegebenem Plan anhand der Versionen unter before und der neuen Einträge im Manifest. Bei Rücknahme der Stage-Anbindung den dedizierten Testclient und die Testverknüpfung separat deaktivieren.

## Release und Migrationsplan vom 27.12.2026

Die positive Abnahme in Edge mit der bestehenden MFA-Sitzung des Owners ist abgeschlossen. Auf Stage öffneten Navigation und Seitenkopf die Startseite unter /desk/setup/home. Die ClubUnio Testfirma war sichtbar. Nach dem Rollout öffnete der produktive Navigationslink dieselbe Route auf erp.clubunio.com. Keine erneute MFA-Eingabe im Browser. Die native Probe bestätigte die MFA-Anforderung. Anonyme Anfragen gehen zur Plattformanmeldung.

Release 9dc70a102e6e4465a8320828d85301dd mit Plan-SHA256 a49b31fb72054693a912cfe25f0d29338a4ad6bec32ab79fedf5beaa6cb5a8cc. Inspect, check und apply bestanden mit jeweils 377 Prüfungen. Alle sieben Webdateien entsprachen dem Stage-Manifest. Die Nachprüfung auf PROD war erfolgreich. Keine Schemaänderung, keine Vereinsmigration, keine Übernahme von SV Sissach. Der oben beschriebene Rücknahmeplan bleibt gültig.
