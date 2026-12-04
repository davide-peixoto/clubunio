# Aufnahmeprozess: Bestandsmigration ohne Benachrichtigungen

Betreiberauftrag04.12.2026: DEV/Stage/PROD aktualisieren, alle bestehenden
SV-Sissach-Anmeldungen in den gefuehrten Prozess uebernehmen. Bereits akzeptierte
Antraege explizit historisch abschliessen, ohne neue Lizenz-/Einwilligungsbelege
zu erfinden oder Beitragsentscheidungen/Rechnungen zu erzeugen.

Vorabinventur: DEV69 reale Antraege/55 akzeptiert; Stage162/112 (beide bestehenden
SVS-Mandanten); PROD96/73. Isolierte alte QA-Mandanten bleiben unveraendert.
Anmeldungen, Mitglieder, Kontakte, Rechte, Dokumente und Providerdaten erhalten.

Additive Migrationen000600 (Einladungsabsichten) und000610 (Abschlussnachweis).
Explizite Owner-Datenmigration mit Statusmapping, Quellfingerprint, Vereinssperre,
vollstaendiger Kopieprobe, Wiederholung und verschluesseltem DB-Backup.
Keine Intake-/Acceptance-/Message-/Provider-Services zur Bestandsmigration aufrufen.

Versand getrennt vom Prozess sperren: send_enabled=false, messages_enabled=false,
test_only=true. Einziger erlaubter kontrollierter Testempfaenger ist
admin@svsissach.ch. Die Zeichenfolge infoclubunio.com ist keine gueltige Adresse
und wurde nicht als E-Mail interpretiert. Keine Bestandskonten einladen/resetten;
keine historischen Einladungen in die Warteschlange stellen.

Native Variante jeder Instanz per geprueftem Dreiwege-Abgleich erhalten.
Parallel laufende ERPNext-/Support-/Marketing-Aenderungen nicht mitausliefern.
PROD ausschliesslich ueber den verpflichtenden Importvertrags-Release-Gate,
mit frischem autorisiertem Lesesnapshot und exaktem Schema-/Runtime-Pin.

Stand vor Rollout:119 lokale Fach-/Onboardingtests,525 Assertions erfolgreich;
DE/EN-Katalogpruefung erfolgreich. Native Auslieferungsbelege folgen separat.
