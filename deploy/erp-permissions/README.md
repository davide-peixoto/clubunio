# ClubUnio ERP-Berechtigungen am 26.12.2026

## PROD-Beleg

Release 1fd048e4e88148cd8e5624e348274afd aus a3a7834001d2cb01b9b3f2ae8157e11cb661e1a9. Plan SHA-256 719092b6ca354bda045ac477f10bd20e59199dd2df2169b13a8a63da6487de75. Schema e31667c3cf66c9776b3dae8861c1703c4eed183a5ef1301d8d4e543dd87e98e2. Inspect, Check und Apply je 370 Prüfungen, keine geänderten Bestandstabellen oder Runtime-Abweichungen. Die drei neuen Tabellen waren nach der Aktivierung leer. Die Anwendung hat Ausführungsrechte, keine direkten SELECT-, INSERT-, UPDATE- oder DELETE-Rechte. Die Lesekontrolle einer unbekannten Identität ergab null Zeilen.

## Migrationsplan

Einmalige additive Erweiterung ohne Übernahme von Stage-Daten oder Aktivierung eines Vereins. Für eine frische Datenbankprobe rehearse.sh als root im privaten Paketverzeichnis auf dem VPS ausführen. Es erzeugt eine temporäre Schemakopie ohne Bestandsdaten und testet mit synthetischen Konten und zwei Vereinen. Vor Veröffentlichung separat die DDL für das Gate mit dem Datenbankplatzhalter erzeugen und die ACL sowie alle Skripte versiegeln. install.py führt Schema und ACL atomar mit Gate-Ticket aus. Keine manuelle Wiederholung auf der laufenden Instanz.

Die zehn Fachrollen sowie erp_admin, Kombinationen, fremde Vereinsadmins, zweiter Mandant, geteilte Site, falscher Issuer und Subject, Sperre und Wiederfreigabe wurden in PostgreSQL geprüft. Die Lizenz bleibt nach Entzug an dieselbe Site gebunden. Frühere Rechte werden beim erneuten Aktivieren nicht wiederhergestellt.

## Integrationsgrenze

Datenbankfunktionen authentifizieren keinen HTTP-Benutzer. Der Server muss actor_id aus der authentifizierten Sitzung ableiten. Bei erp_authorize dürfen nur vertrauenswürdig verifizierte OIDC-Claims und eine unabhängig bestätigte Site übergeben werden. Eine Site-UUID provisioniert keine Site. Der zentrale Owner-Client ist für Vereine ausgeschlossen. Keine Freigabe eines Vereins ohne isolierte Site, eigenen Client, geprüfte Rollenabbildung, Sitzungsentzug und End-to-End-Test. Die Stage-IDs und Stage-URLs werden nicht übernommen. UI, Provisionierung und SSO-Anbindung sind nicht Bestandteil dieses Datenbankpakets.

## Rücknahme

Nur über neuen versiegelten Plan nach frischem Backup. Zuerst Funktionsaufrufe deaktivieren, Abhängigkeiten und Belegung prüfen. Nur bei weiterhin leeren Tabellen Funktionen und anschliessend erp_memberships, erp_permission_events und erp_entitlements ohne CASCADE entfernen. Bei vorhandenen Daten zunächst gesonderten Erhaltungsplan einschliesslich Auditverlauf prüfen.
