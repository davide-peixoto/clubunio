# ERPNext in der Vereinsverwaltung der Plattform

## Abnahme und Migrationsplan vom 27.12.2026

Über Plattform → Vereine stehen die Verwaltung und bei aktivem persönlichem ERP-Recht der direkte Einstieg bereit. Die Vereinsdetails bieten dieselben Aktionen. Berechtigte Vereinsadmins verwalten auf der ERPNext-Seite mehrere Rollen. Nur Vereinsadmins dürfen die gesonderte ERP-Administration erhalten. Der Plattformstatus allein gewährt weder Belegzugriff noch Rollenänderungen.

Der signierte Einstieg gilt zehn Minuten. Bei Ablauf die Plattformseite aktualisieren. Die Freigabe wird im Request neu beurteilt. Der Link enthält keine ERP-Zugangsdaten. Die Zieladresse stammt aus der geschützten Site-Bindung. Der Plattform-Controller unterbindet Impersonation. Bei bestätigter MFA und Vereinsrecht protokolliert die Anwendung vor dem Redirect Zeit, Konto, Verein und Site unter storage/logs/erp-support.jsonl. Dieses Ereignis belegt den Start, der Callback prüft die ERP-Identität unabhängig. Der Finanzrolle ist die Buchhaltung zugeordnet.

Bestehende Pilotvereine auf Stage verwenden ihre eigene Lizenz. Kein zweiter Auftrag für diese Sites. Neue private Sites durchlaufen den bestehenden Einrichtungsprozess. Eine betriebliche Freigabe mit DNS, TLS, SSO und Site-Bindung bleibt Voraussetzung für die Öffnung. Keine Datenmigration, kein Import, keine Lizenzänderung und keine Einrichtung von SV Sissach.

## Sicherungsanzeige

Auf PROD veröffentlicht status.py stündlich zur Minute 17 nur SHA-256 der Site-Namen und den Zeitpunkt des letzten bestätigten Drive-Satzes aus erp-crm-drive.json. Das Verzeichnis ist auf root und die PROD-Gruppe beschränkt. Zuordnung nur über die interne Site-UUID. Fehlende Daten und ein länger als zwei Stunden ausgebliebener Statuslauf liefern keinen aktuellen Nachweis. Nach 36 Stunden ist eine Sicherung veraltet. Der Nachweis betrifft den geprüften Upload. Ein vollständiger Restore ist separat zu prüfen. Auf Stage ist kein PROD-Status eingebunden. Die Crondatei verweist auf den dauerhaft aufzubewahrenden Releaseordner.

## Prüfung und Auslieferung

Stage und PROD haben unterschiedliche Ausgangsdateien. build.py erzeugt die Deltas aus der jeweiligen geprüften Basis und validiert den zuvor hinterlegten Owner-Wrapper anhand des Hashs. Die zehn Dateien umfassen Controller, Ansichten und zwei Sprachkataloge. Der bestehende ERP-Master-Endpunkt mit Plattform-Middleware bleibt erhalten. Auf Stage wurden das Formular durch den signierten Link ersetzt und die Berechtigungsprüfung nachgeschärft. probe.php auf Stage nur mit bestehendem Testverein und den vorgesehenen Testkonten ausführen. Der Test für zwei Rollen läuft mit Rollback. Mandantenabweichung, fehlende Berechtigung, fehlende MFA und manipulierte Signatur abgewiesen. 32 Übersetzungsschlüssel samt Platzhaltern geprüft.

Edge bestätigte die Aktionen in Vereinsliste und Details, die Mehrfachauswahl und den SSO-Absprung für FC Auenblick Stage (264). Buchhaltung mit zwei erwarteten Testbelegen. Drei protokollierte Einstiege. Finanzbüro nach Rollback unverändert. Die Statusprüfung schloss fremde Site und unbestätigtes Backup aus.

PROD-Release 5775ccd2eb9e405da762d62fd7be1c32 aus c221747c078fb9cd409c79a84ffc4ad04bd90e3d. Plan SHA-256 84e0f135ca907a477dcd572844d63f2186694ca37a37234fc9eda210dee91db6. Inspect, Check und Apply über den Release-Wrapper, 377 Kontrollen, keine Tabellenänderungen oder Runtime-Abweichungen. Anschliessend Hash- und native Abnahme, HTTPS 302 vor Anmeldung, inaktive Ansicht DE und EN erfolgreich geprüft. Keine aktiven ERP-Lizenzen oder Aufträge auf PROD. Kein öffentlicher PROD-Testmandant angelegt.

Rücknahme nur mit neuem versiegeltem Plan. Cronjob deaktivieren, nach Hashabgleich die Dateien mit Vorversion aus before zurückspielen und die im Manifest neu hinzugefügten Dateien entfernen. Blade-Ansichten neu kompilieren und den vorherigen Master-Endpunkt prüfen. Prüfprotokolle erhalten. Keine Datenbankrücksetzung erforderlich.
