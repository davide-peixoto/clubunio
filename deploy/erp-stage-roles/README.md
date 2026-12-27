# ERPNext-Rollen im Stage-Pilot 253 · 25.12.2026

Nur für die isolierte Site des SV Sissach auf Stage. Keine Freigabe für andere Sites oder PROD.
Die bisherige Finanzleitung behält intern den Schlüssel admin. Nur die zusätzliche
Rolle erp_admin öffnet Einrichtung und sämtliche Fachmodule. Nur aktive persönliche
Vereinsadmins dürfen sie zugewiesen erhalten. Die Benutzerverwaltung bleibt in
ClubUnio. Keine System-Manager- oder Administrator-Rechte in Frappe.

## Umfang

Die Checkboxen werden pro Vereinsmitglied versioniert und als sortierte
Rollenschlüssel in module_roles gespeichert. NULL verwendet die Bestandsrolle.
Leere Auswahl entzieht den Zugang. Der bisherige Keycloak-Client behält seine
einzelne Zugangszuordnung. Bei reinen Fachrollen ist das office. Der Pilot
verwendet für seine Frappe-Rechte die vollständige Rollenliste aus dem
geschützten ClubUnio-Dienst. Abgleich und SSO nutzen dieselbe Zuordnung.
Änderungen erfordern einen neuen Einstieg. Bei Entzug der Vereinsadminrolle
wird eine vorhandene ERP-Admin-Zuweisung für den Zugriff gesperrt.

Die Navigation zeigt die Vereinigung der erlaubten Module. Die erste Rolle
in der Reihenfolge Finanzen, Vertrieb, Einkauf, Lager, Projekte, Fertigung,
Qualität, Anlagen bestimmt den Einstieg. ERP-Admins starten in /desk/setup/home.
Einzelbelege bleiben als Direktziele erhalten. Die serverseitigen Rechte beruhen
auf Frappe-Rollen und zusätzlichen Dokumentrechten für Ausgangsrechnungen,
Eingangsrechnungen und Anlagen. Native Rollen enthalten modulübergreifende
Rechte, etwa auf Stammdaten. Die Navigation ist keine Sicherheitsgrenze.

Die Site muss genau die konfigurierte Firma enthalten. Anmeldung, geschützte
Anfragen und Abgleich prüfen diese Bedingung. Bei Umbenennung oder zusätzlicher
Firma sperrt der Pilot. Keine gemeinsame Site für mehrere Vereine verwenden.
Die Texte in setup.py verwenden englische Originalschlüssel. Bestehende
Übersetzungen bleiben erhalten, fehlende Übersetzungen fallen auf das Original
zurück. Geschäftsdaten werden nicht übersetzt.

## Einmalige Migration des bestehenden Pilotstands

Die laufende Stage-Integration war noch nicht vollständig im Repository.
club.py und install.py bilden die Änderungen am vorhandenen Stand ab. Nur auf
dem unveränderten Ausgangsstand ausführen. ClubUnio lokal verwendet clubora,
ClubUnio Stage verwendet clubunio. Keine privaten Konfigurationen kopieren.

1. Bestehende Stage-Dateien und Daten sichern. stage.sql nur auf clubunio_stage
   anwenden. Für lokale SQLite-Proben das Schema aus probe.php verwenden.
2. setup.py in der Bench-Umgebung aus sites ausführen. install.py und
   policy253.py zusammen auf dem Pi bereitstellen. install.py sichert SSO,
   Hooks und access253.py im geschützten Pilotverzeichnis vor der Änderung.
3. Nur den Gunicorn-Master von clubunio-erp-stage-253-web-1 per HUP neu laden,
   Site-Cache leeren und Probe ausführen. Dann club.py mit dem Stage-Webroot
   als Argument ausführen und den Blade-Cache dieser Instanz leeren.
4. Über ERPNext-Zugriffe Rollen zuweisen. Abgleich, neue Anmeldung und
   Rollenzugriff kontrollieren. Bei Rollenänderungen das Ziel neu öffnen.

Rückbau nur bei gesperrtem Einstieg und pausiertem Rollenabgleich. Zuerst
neue Mehrfachrechte explizit entziehen, Sitzungen beenden und Abgleich prüfen.
Keinesfalls eine reine Fachrolle als alte Leseberechtigung übernehmen.
Gesicherte PHP-, Blade-, Sprach- und Python-Dateien zurückspielen, Hook-Cache
leeren und Webworker neu laden. Neue Rechte nach Prüfung der Zuordnungen
entfernen. Protokoll und additive Spalte für die Nachvollziehbarkeit behalten.

## Nachweise

- probe.php prüft mit SQLite Zugriff, falschen Verein, veraltete Version,
  Rollenentzug, unberechtigte Administration und Verlust der Vereinsadminrolle.
- probe.py prüft zwölf Kombinationen mit temporären Frappe-Benutzern und
  Rollback, darunter Vertrieb und Einkauf mit den zugehörigen Rechnungslinks.
  Die zweite Firma wird simuliert. Keine produktiven Firmen anlegen.
- PostgreSQL-Test mit zwei Rollen und anschliessend verifiziertem Rollback.
  Edge zeigte die Mehrfachauswahl und die übersetzten Startkarten. Die
  Finanzleitung erhielt als Boot-Daten Accounts und Swiss Finance.
- Vor breiter Freigabe vollständige Geschäftsabläufe einschliesslich
  Buchungsrechten, API- und Berichtszugriffen sowie zwei echten isolierten
  Testvereinen prüfen. Kein Beleg und keine Zahlung wurde ausgelöst.
