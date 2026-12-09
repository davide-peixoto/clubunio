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

## Abgeschlossen

PROD:19 abgeglichene Dateien, Migration192 und leeres Ledger bereitgestellt.
54 native Checks DE/EN als echte Runtime-Rolle bestanden, vollstaendiger
Fixture-Rollback und persistente Testdaten0. Zusaetzlich18 Read-only-Pruefungen
der zentralen Versandsperre, HTTPS200, externe Transfers weiterhin gesperrt.
Keine Rechnung, Zahlung, Kontaktaenderung oder echte Nachricht ausgeloest.

Gate3cc239e5a69045bd97155491ede9543a aktiviert:273 native
Erhaltungschecks, Delta-/Wiederholungskopie ohne Konflikte und Wiederholung0Writes.
Schema SHA256:
2c27ea69429a43833bbc55b8cbdf1f4f7aa6a91d3efdc58630016c7c183865f1.
Alle Kopiedatenbanken entfernt, Importfreigabe wieder gueltig an den exakten
Schema-/Runtime-Stand gebunden. Kein Live-Deltaimport. Konfiguration erhalten.

Der alte Lesesnapshot lief waehrend der Arbeiten aus. Ausschliesslich den
bestehenden autorisierten Read-only-Exporter erneut ausgefuehrt:100 Tabellen,
56353 Zeilen, SNAPSHOT-Quelltransaktion zurueckgerollt, abgeschlossener Export
04.12.2026,14:38:23UTC privat hashgeprueft uebertragen. Keine neuen Providerjobs.

Ein Vorlauf stoppte vor jeder Live-DDL, weil postgres die root-private SQL-Datei
nicht direkt lesen durfte. Der korrigierte Owner uebergibt dieselben versiegelten
Bytes ueber stdin; Dateirechte bleiben privat. Zuvor einen Kopie-Rollengrant
korrigiert, der irrtuemlich den Kopiedatenbanknamen als Rollenpraefix verwendete.
Kein Vorabfehler veraenderte den Live-Code oder das Live-Schema.

Der Wrapper sperrte nach dem Ownerfehler korrekt den Import. Wiederanlauf:
exakte vorherige aktivierte Vertrags-/Importer-/Runtimehashes und das alte
Live-Schema verifiziert, danach vollstaendige frische Kopie mit272 Erhaltungschecks
und Wiederholung0Writes. Zwischenzeitliche automatische Planungsstatusaenderung
erhalten. Erst dann die unveraenderte bereits freigegebene Permit-Datei aus dem
Wrapper-Fehlerbeleg wiederhergestellt; keine neue Freigabe konstruiert. Anschliessend
erneut regulaeres inspect/seal/apply mit der additiven Migration durchgefuehrt.
Wiederanlaufhelper verweigert veraendertes Schema/Runtime und erzeugt selbst
weder Permit, Vertrag noch Live-Datenimport.

Lokale vollstaendige Offline-Grundregression des Codes:2507 Tests/149972
Assertions bestanden,1296 ausdrueckliche native Opt-ins uebersprungen.
Verbindliche Pruefung des tatsaechlichen Push-Commits bleibt zusaetzlich aktiv.
[Sanitisierter Livebeleg und Rueckwegpfad](evidence/agent-billing-prod-20261204/live.json),
[Wiederanlaufbeleg](evidence/agent-billing-prod-20261204/recovery.json).


## Abschliessender Unterkontakt-Abgleich

Bexio-Unterkontakt muss explizit null sein; fehlende oder abweichende Remote-
Angaben blockieren die volle Empfaengerbestaetigung. Drei gezielte Dateien aus
ab72e4d0 am04.12.2026 nachgezogen, bestehende PROD-Varianten erhalten. Jetzt55
native Rechnungschecks, Rollback und persistente Fixtures0, kein echter POST.
Code-only-Gate6f613cf7cbda43008b319ad17e070257:273 Erhaltungschecks,
Wiederholung0Writes, Schema192 unveraendert. Externe PROD-Transfers bleiben aus.
[Exakter kombinierter Code-Nachtrag und aktuelle Belege](CLUBUNIO-MESSAGE-DELIVERY-20261204.md#direkte-wallet--und-meta-transporte).
