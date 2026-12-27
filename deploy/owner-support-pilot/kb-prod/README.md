# PROD-Freigabe der SVS-Vereinshilfe

Nur für den in [der Releaseprüfung](../../CLUBUNIO-PROD-RELEASE-GATE.md)
beschriebenen Wrapper. Voraussetzung ist der auf DEV und Stage abgenommene
Stand einschliesslich der Freigabeentscheidung zu den sechs Sprachfassungen.

1. Im Projektstamm `py -3.12 -B deploy/owner-support-pilot/kb-prod/build.py COMMIT`
   mit vollständiger Commit-ID ausführen. `--stage` stellt das private Paket
   auf dem VPS bereit und prüft die vier Vorgänger, fünf neuen Dateien,
   Syntax und Blade-Kompilierung. Der Code verwendet die nativen
   PostgreSQL-Namensräume. Nur die Änderungen der Vereinshilfe werden auf
   die bestätigte PROD-Fassung übertragen. DEV-/Stage-Dashboard, Frappe-Wiki
   und Pilotzuweisungen werden nicht nach PROD übernommen.
2. Den ausgegebenen Plan mit `inspect` prüfen. Die DDL legt nur
   `club_knowledge_categories` und `club_knowledge_articles` an. Die
   Ersteinträge müssen zu Verein 12 und den geprüften Sprachfassungen passen.
   Keine bestehende Tabelle darf sich ändern. Kopie- und Live-SQL sind bis
   auf den Namen der Zieldatenbank identisch. Den geprüften Schemahash in
   den Plan übernehmen und `check` auf einer weiteren frischen Kopie starten.
3. Erst nach erfolgreicher Abnahme und bestätigtem Auftrag das unveränderte
   Paket über `apply` aktivieren. Der Gate-Aufruf autorisiert den
   [Owner-Befehl](owner.py) über ein zeitgebundenes Ticket. Er erhält ACLs
   und prüft die Dateihashes. Die [Leseprobe](probe.php) prüft Keycloak,
   Sichtbarkeit der Ersteinträge und die exakten Antworten des Assistenten
   sowie Ausschluss anderer Vereine, Nicht-Mitarbeitender und Plattformrollen.
   Danach im privaten Paketordner `python3 owner.py verify`, HTTPS-Prüfung
   und Kontrolle der Aktivierungsbelege ausführen. Die Probe ist für den
   Erststand vor späteren redaktionellen Änderungen ausgelegt.

Bei einem Dateifehler werden nur die durch diesen Lauf veränderten Dateien
mit weiterhin passendem Hash zurückgenommen. Die additive DDL bleibt erhalten.
Bei einem Fehler nach dem SQL-Commit den Betrieb und den Gate-Zustand prüfen.
Keine Baseline manuell ändern. Eine spätere Rücknahme braucht einen eigenen
geprüften Releaseplan, der die vier Vorgänger aus `before/` wiederherstellt
und die fünf neuen Dateien anhand des Manifests zurücknimmt. Tabellen und
redaktionelle Inhalte erhalten. Bei einem fehlgeschlagenen Gate zuerst die
Abweichung zwischen der tatsächlichen und der bestätigten Datenbank klären.
