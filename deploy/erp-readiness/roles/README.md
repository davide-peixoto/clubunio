# ERPNext-Rollen auf Stage 253 und 264 · 25.12.2026

Diese Bausteine ergänzen die beiden isolierten Stage-Installationen.
Sie sind an deren Site-Namen, Mandant, öffentliche Hosts und Firmen gebunden.
PROD ist ausgeschlossen. Keine Schlüssel, Sitzungen, Benutzerlisten,
Zahlungsdaten oder Datenbanksicherungen sind Bestandteil des Pakets.

## Enthaltener Stand

Die beiden Unterordner enthalten den laufenden Python-Stand für die
jeweilige Stage-Site. Die Quelldateien wurden mit dem installierten Code
abgeglichen. Die Prüfsummen in SHA256SUMS beziehen sich auf LF-Zeilenenden,
ausgehend vom Repository-Stamm.

- Je Site liegen hooks.py und sso.py unter clubunio_accounting.
  navigation.py wird für beide als clubunio_accounting/cu_navigation.py
  installiert. Der Filter erkennt den Originalschlüssel Setup und sein
  lokalisiertes Label. Er entfernt bei fehlender ERP-Administration auch
  die zugehörigen Unterpunkte und Workspace-Karten.
- 253 verwendet zusätzlich deploy/erp-stage-roles/policy253.py unter
  clubunio_accounting sowie stage253/access253.py als cu253/access253.py.
  Der bestehende lokale Stage-Adapter stage253.py bleibt Voraussetzung.
- 264 verwendet stage264/stage_policy.py unter clubunio_accounting.
  Den separaten Abgleich, die Dienste und den Operator-Schutz dokumentiert
  das Paket für den zweiten Verein.
- add_navigation.py und reader_upgrade.py sind einmalige, hashgeprüfte
  Änderungen für die vorherigen Pilotstände. Die enthaltenen aktuellen
  Quelldateien umfassen beide Änderungen bereits.

## Rechte und Abfolge

Grundlage sind die ERPNext-16-Installation mit den bisherigen Stage-Rollen,
die Basisberechtigungen aus dem Stage-Rollenpaket und die site-spezifischen
Adapter. Nur bei gesperrtem Einstieg und pausiertem Rollenabgleich migrieren.
Vor Änderungen den vorhandenen App-Stand und die Site sichern. Die
Stage-spezifische Bereitstellung muss alle privaten Einstellungen beibehalten.

1. Die aktuellen Quelldateien der passenden Site übernehmen und die
   gegebenenfalls bereits vorhandenen Hooks abgleichen. Bei fremden
   Änderungen stoppen. SHA256SUMS und die Dateiberechtigungen prüfen.
2. Im zugehörigen Webcontainer unter /home/frappe/frappe-bench/sites mit
   der Bench-Python-Umgebung permissions.py über stdin ausführen. Die
   Argumente sind Mandant und Aktion, z. B. python - 264 plan.
   plan probt die Änderung mit Rollback. apply schreibt sie. verify
   vergleicht den installierten Stand mit dem lokalen Prüfbeleg.
   Auf der zweiten Site muss die erneute Einrichtung durch den Operator
   die Leserolle und den getrennten Web-Cache erhalten.
3. Die Webworker der jeweiligen Site sanft neu laden, den Site-Cache
   leeren, die geladenen auth_hooks, boot_session und doc_events prüfen.
   Der Webprozess braucht die vollständigen Hooks der jeweiligen Site.
4. Mit python - 253 beziehungsweise python - 264 den Quelltext von
   deploy/erp-stage-roles/probe.py über stdin ausführen. Nur nach
   erfolgreichem Test den zugehörigen Abgleich und Zugang wieder öffnen.
   Nach dem nächsten Timerlauf verify wiederholen.

Die Rollen werden beim Einstieg und bei laufenden Anfragen gegen den
aktuellen ClubUnio-Stand und die expliziten Frappe-Rollen geprüft.
264 verwendet CU264 Read Only, die frühere ClubUnio Finance Office ist nur
Migrationsquelle. Für die Leserolle sperren zusätzliche Schreibrechte oder
fehlende elementare Leserechte die Autorisierung. Die früheren Schreibrechte
des Operators auf Partner und Rechnungen wurden entfernt.

Die ERP-Administration erhält Fachrechte und darf die bestehende Firma
bearbeiten. Sie darf keine Firma erstellen, löschen, zusammenführen oder
umbenennen. Auch Vereinsadmins benötigen eine eigene ERP-Admin-Zuweisung.
Nur die separate Plattformverwaltung darf einen neuen Mandanten einrichten.
Anlagen und Berichte sind von fachfremden Standardrechten abgegrenzt.
Bei übergreifenden Tätigkeiten können zusätzliche Rollen nötig sein,
etwa Lager für Lagerbuchungen in der Fertigung.

## Rückweg

Bei Abweichungen Zugang sperren und Abgleich pausieren. Der nur lokal auf
der Site abgelegte Beleg .cu-stage-module-acl-v1.json enthält die Rollenrechte
vor und nach dem Abgleich. rollback stellt die ursprünglichen DocPerm- und
Berichtsrechte nur bei unverändertem Nachzustand wieder her. Eine neu
eingeführte Rolle bleibt bestehen und muss vor einem Rückbau nach Prüfung
der Benutzerzuordnungen separat entfernt werden. Den Rollback zusammen
mit dem vorherigen Code und den damaligen Zuordnungen behandeln.
Bei abweichenden Berechtigungen den Beleg manuell prüfen. Die
ungenügenden Altrechte dürfen nicht wieder für Benutzer geöffnet werden.

## Prüfumfang

Je Site liefen alle elf Einzelrollen und vier Kombinationen. Die
zugehörigen Protokolle nennen ausschliesslich Rollenschlüssel, sichtbare
Module und Zähler. Nach den Prüfungen wurde die Benutzertransaktion
zurückgerollt und der Bestand kontrolliert. Am 25.12.2026 um 20.18 Uhr MEZ
meldeten beide Abgleichsdienste Erfolg. verify bestätigte anschliessend
33 bzw. 39 Dokumenttypen und je zwei angepasste Berichtszuordnungen.

- Frappe-API v1 direkt im Container, Listen, vorhandene Einzeldokumente
  und der native Anlagehandler für Company. Die Daten wurden nicht exportiert.
- Die Löschberechtigungsprüfung und die Vorbedingungen für Umbenennung
  und Zusammenführung wurden ohne destruktive Ausführung aufgerufen.
- Der Berechtigungsweg für acht Berichte wurde über get_report_doc geprüft.
  Die Berichte selbst wurden nicht ausgeführt.
- Die realen SSO-Hooks liefen mit simuliertem Identitätsdienst,
  Sitzungsspeicher und Widerruf. Es wurden keine echten Sitzungen erzeugt.
- Ein- und Ausgangsrechnungen wurden an rein synthetischen Dokumenten im
  Speicher bis einschliesslich der Berechtigungsentscheidung für submit
  und dem Statusübergang von Entwurf zu Eingereicht geprüft. Wegen der
  erreichbaren externen Dienste und Benachrichtigungs-Hooks wurde keine
  Rechnung gespeichert oder verbucht. Für die vollständige Buchungsprobe
  bleibt ein Testsystem ohne ausgehende Verbindungen erforderlich.
