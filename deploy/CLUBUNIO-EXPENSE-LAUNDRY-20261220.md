# Dressreinigung bei ausstehendem Upload

Die App speichert nach «Ja» zuerst den Schiedsrichterbeleg und dann die
Dressreinigung. Ein ausstehender Dokumententransfer blockierte bisher den
zweiten Aufruf mit HTTP 409.

Nur bei genau einem offenen Upload des gleichen Kontos für eine aktive
Schiedsrichterposition desselben Belegs und SFV-Spiels darf eine neue
Dressreinigung ohne Anhang dazukommen. Der normale Speicherdienst prüft
Schreibrechte, Belegrevision, Mannschaft und vereinsweite Doppelbelegung.
Die Transaktion schreibt die neue Belegrevision auch in die verschlüsselten
Upload-Metadaten. Die ursprüngliche Positionsrevision bleibt unverändert.
Eine gleichzeitige Übertragung mit altem Stand muss ggf. wiederholt werden.

Keine Schemaänderung und keine automatische Nachbuchung. Vorhandene
Fehlpositionen einzeln prüfen. Freigabe bei offenem Upload bleibt gesperrt.
Die Übertragung selbst erfordert einen eingerichteten Dokumentenspeicher.
Abnahme mit ExpenseMatchIntegrityTest und anschliessender Prüfung von
Positionen, Spielbelegung und Uploadrevision in der Zielumgebung.

## Release und Migrationsnachweis 20.12.2026

DEV, Stage und PROD haben identische Laufzeitdateien fuer Controller und
PendingRefereeLaundry aus fff5c52b mit der jeweiligen Schemaanpassung.
Beim SV Sissach war das verschluesselte Azure-Profil auf PROD bereits
migriert (siehe CLUBUNIO-PROVIDER-CREDENTIALS-20261202.md). Das Profil
und die Laufzeitfreigabe waren deaktiviert. Beide sind jetzt aktiv.
Kein erneuter PHPMaker-Import. DEV und Stage schreiben getrennt in
verwalteten privaten Speicher, ohne den produktiven Zugang zu kopieren.

PROD-Gate e2853f17ffea13845214b926819b9b10, inspect/check/apply auf frischen
Kopien, 369 Tabellen, Schema unveraendert. Einzige geplante Datenaenderung
war die Aktivierung des bestehenden Eintrags in tenant_storage_profiles.
Beleg im geschuetzten Release-Verzeichnis unter
e2853f17ffea13845214b926819b9b10/apply-1bc709162f9d42aa8f947e2965d17972/proof.json.

Alle drei /up liefern 200. Synthetisches Schreiben, Lesen und Aufraeumen
pro Umgebung erfolgreich. Stage pruefte in einer zurueckgerollten
Transaktion auch Schiedsrichterposition, Dressreinigung bei ausstehendem
Upload und abschliessende Publikation des Dokuments mit zwei Positionen.
Keine echten Spesen auf PROD erfasst oder freigegeben. Keine Geraeteabnahme.

Bei Ruecknahme neue Uploads zuerst absichern und Referenzen auf die
Profile pruefen. Laufzeitdateien und Konfiguration aus der Sicherung
nur ueber einen neuen geprueften Plan zuruecksetzen. Bereits verwendete
Profile und gespeicherte Dokumente fuer den Lesezugriff erhalten.
