# Lokale Rechnungspruefung auf PROD

Auftrag04.12.2026: unabhaengige Pakete bis PROD fertigstellen, vor dem Wechsel
am10.12. keine echten Nachrichten. Dieses Paket liefert die auf DEV/Stage
abgenommenen Beitragspruefungen, bestaetigte lokale Entwuerfe und die
Bexio-Abgleich-/Claim-Infrastruktur additiv auf PROD.

Die reale externe Transferfunktion bleibt durch `AssistantBexioEnvironment`
auf DEV/Stage und die feste Testfirma begrenzt. Weder produktive Rechnungen
uebertragen noch Kontakte, Zahlungen oder Nachrichten erzeugen. Die zentrale
Versandsperre bleibt erhalten. Spaetere echte Bexio-Freigabe braucht den noch
ausstehenden kontrollierten Test und eine eigene fachliche Freigabe.

19 genau abgeglichene Dateien, ein neues leeres Transferledger und ein Eintrag
im Migrationsjournal. Dreiwege-Abgleich erhaelt native ERPNext-/Supportvarianten;
Kataloge werden schluesselweise ergaenzt. SQL prueft alle bisherigen
Fachtabellen in derselben REPEATABLE-READ-Transaktion auf Erhaltung. Runtime darf
Transferbelege nicht loeschen oder truncaten. Konfiguration bleibt unveraendert.

Vor Live-DDL: voller verschluesselter Dump, Entschluesselungs-/pg_restore-Pruefung
und verpflichtender SVS-Release-Gate mit exakt versiegelter Kopie-/Live-DDL.
Native QA nutzt synthetische Mandanten in einer aeusseren Rollbacktransaktion,
gefake Mail/Queue/Notifications und ausschliesslich simulierte Provider. Auf
PROD prueft sie zuerst die echte Transfersperre und ersetzt nur innerhalb ihres
kurzen CLI-Prozesses die Umgebungsgrenze fuer die synthetischen Abgleichtests.
Die reale Konfiguration und reale Providerclients werden nicht veraendert.

Bei Codefehlern nur eigene gepinnte Dateien mit ACLs zuruecknehmen. Additives
Ledger samt Journal erhalten; keine pauschale Datenbankruecknahme ueber neuere
Fachbearbeitung. Nach Fehlern Gate-Status pruefen und geprueft reparieren.

Abschliessender Livebeleg folgt nach erfolgreicher Promotion.
