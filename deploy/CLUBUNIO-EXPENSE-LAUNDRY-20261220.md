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
