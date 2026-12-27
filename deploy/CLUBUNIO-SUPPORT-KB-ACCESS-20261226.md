# Support und Wissensbasis auf DEV und Stage

**Historischer Lesepilot.** Ab der [Einrichtung der Redaktion und des SVS-Pilots](CLUBUNIO-SUPPORT-SVS-20261226.md)
gelten die dort genannten Prüfungen und Schritte zum Wiederanlauf. Die alte
Rollenmatrix und die Hashes des zweiten Schritts sind überholt.

26.12.2026 · [Umsetzungsplan](CLUBUNIO-PLATTFORM-VEREINE-PLAN.md) · [Ersteinrichtung](CLUBUNIO-SUPPORT-KB-PILOT.md) · [Rollen und ERP-Erweiterung](owner-support-pilot/rights.md)

| Plattform | Dashboard | Interne Wiki-Vorschau | Zugeordnete Plattformidentitäten |
| --- | --- | --- | ---: |
| DEV | [Supportfälle](https://dev.clubunio.ch/platform/support?tab=dashboard) | [Wissen](https://dev.clubunio.ch/platform/support?tab=knowledge) | 1 |
| Stage | [Supportfälle](https://stage.clubunio.com/platform/support?tab=dashboard) | [Wissen](https://stage.clubunio.com/platform/support?tab=knowledge) | 2 |

Der Pilot umfasst den ClubUnio-Plattformmandanten. Die getrennten Vereins-Sites
und PROD bleiben unverändert. Beim Abgleich gab es in beiden Anwendungen
null verknüpfte Betreiberkunden und null eskalierte Fälle. Die erste vollständige
Eskalation mit anschliessender Freigabe bleibt Teil der fachlichen Abnahme.

## Fallbearbeitung und Freigabe

Im gemeinsamen ERPNext auf dem Test-Pi gelten getrennte Rollen für die
Bearbeitung und für das Einreichen von Antworten. Die vom Betreiber benannte
Adresse ist für beide Umgebungen privat zur Bearbeitung vorgemerkt. Die
Freigabe bleibt unbesetzt. Es gab keine Einladung oder persönliche Vergabe.
Die Verknüpfung mit dem individuellen Login und den zulässigen Fällen fehlt noch.
Eine isoliert vergebene Rolle würde den Bestand zu weit öffnen. Die
[Fallrechte und die Reihenfolge beim Entzug](owner-support-pilot/rights.md)
sind daher vor jeder Zuweisung zu prüfen.

Die [Frappe-App 1.0.0](owner-support-pilot/issue-app/app/cu_owner_issue/binding.py)
prüft beim Anlegen per Betreiber-API das technische Konto, den Namensraum,
den Rücklink und die eindeutige Zuordnung des Kunden zum Verein. Sie erhält
diese Bindung über die Standardvalidierung von Website-Benutzern hinweg.
Die REST-Probe auf der isoliert wiederhergestellten Site hat beide
Namensräume sowie die Ablehnung inkonsistenter Zuordnungen und unzulässiger
Aktionen geprüft. Auf dem verbundenen System wurden keine Testkunden angelegt.

Der erste Wechsel lief wegen einer veralteten Liste der Dokumentereignisse
im Installationsprozess kontrolliert zurück. Nach einer erneuten isolierten
Probe mit frischem Frappe-Kontext wurden die vier Python-Dienste in rund
37 Sekunden nacheinander umgestellt. Beide Ereignisse waren aktiv und die
Bestandsprüfung blieb unverändert. Anschliessend bestanden auf DEV und Stage
je vier lesende HTTPS-Abfragen mit den realen Anwendungskonten für Issue,
Customer, ClubUnio Support Reply und Comment. Der bestehende eingeschränkte
Datenbankzugang des ERP-Hintergrunddienstes ist gesondert zu klären.

## Dashboard und interne Reaktionsziele

Die [Konfiguration](../config/clubunio-support-metrics.php) gilt für den
Pilot. Montag bis Freitag zählen 08–12 Uhr und 13–17 Uhr in Europe/Zurich.
Als vorläufige Schliessungstage sind der 1. Januar, 1. August und 25. Dezember
für 2026 und 2027 hinterlegt. Vor dem Regelbetrieb den Dienstkalender abstimmen
und jährlich ergänzen.

| ERP-Priorität | Ziel für die erste fachliche Antwort in Dienststunden |
| --- | ---: |
| CU-P1 | 2 |
| CU-P2 | 4 |
| CU-P3 | 8 |
| CU-P4 | 24 |

Die Messung beginnt mit der Erstellung des eskalierten Plattformtickets.
Sie endet mit dem ersten Import einer eingereichten, für den Verein sichtbaren
Antwort. Für Empfangsbestätigungen das Präfix `[ACK]` der
[DE/EN-Vorlagen](owner-support-pilot/replies.json) beibehalten. Eine unmarkierte
Bestätigung würde als fachliche Antwort zählen. Interne Kommentare zählen nie.
Eine spätere Prioritätsänderung berechnet die Frist ab dem ursprünglichen
Start neu. Eine Prioritätshistorie und eine neue Frist pro Wiedereröffnung
sind noch offen. Es gibt keine globale ERP-SLA-Automatik und keine vertragliche Zusage.

Das Dashboard zeigt höchstens 100 Plattformtickets, aktive zuerst, mit acht
Filtern. Der Abruf prüft ERP-Herkunft, Ticket-, Kunden- und Vereinsreferenz.
Fehlende Daten bleiben erkennbar. Ohne bestätigte Priorität fehlt der SLA-Wert.
Die Übertragungszeit ist verstrichene Zeit bis zur ERP-Anlage. Antwort- und
Lösungszeiten zählen Dienstminuten. Für die Lösung braucht es einen Abschluss
und ein belastbares ERP-Datum. Arbeitsaufwand pro Verein bleibt bis zur
Anbindung einer Zeiterfassung offen. Automatische Zuweisungen sind aus.

## Was Keycloak schützt

Die [Zugriffsprüfung](../app/ClubUnio/Services/PlatformWiki.php) verlangt den
passenden HTTPS-Host, den jeweiligen Plattformclient, eine gültige Keycloak-
Sitzung mit MFA und genau eine hinterlegte Zuordnung zu einem aktiven,
berechtigten Plattformkonto. Vereinsansicht, Stellvertretungsmodus, JSON,
Mobile und der Assistent erhalten keine Wiki-Entwürfe. Es gibt keinen neuen
Realm, separaten Wiki-Login oder Schreibzugriff für Leser.

Pro Umgebung liefern die [Lesedienste](owner-support-pilot/wiki_reader.py)
zwei festgelegte Entwürfe in der gewählten Sprache. Die Wiki-Rolle
`ClubUnio Wiki Reader` darf lesen, keine Änderungen beitragen oder schreiben.
Jede Anfrage prüft die Wiki-Berechtigungen und den unveröffentlichten Status.
Die Vorschau gibt Inhalte als maskierten Text aus. Bei Ausfall bleibt die
lokale ClubUnio-Hilfe nutzbar. Es gibt keine automatische Veröffentlichung.

Der Server sendet eine umgebungsgebundene pseudonyme Kennung über HTTPS.
Getrennte Schlüssel schützen Anfrage und Antwort mit NaCl SecretBox.
Zeitfenster und einmalige Anfragenummern begrenzen Wiederholungen.
Die beiden exakten POST-Pfade auf dem Pi führen ausschliesslich zu
Unix-Sockets. Die Wiki-Sites bleiben intern. Die Schlüssel liegen ausserhalb
des Codes in privaten Dateien der jeweiligen App und im geschützten Pi-Ordner.
Bei Entzug die Plattformzuordnung entfernen, Sitzungen widerrufen und die
zugehörige Wiki-Rolle sowie den pseudonymen Benutzer kontrolliert entziehen.
Die Prüfung stoppt bei zusätzlichen Rollenträgern.

## Prüfung und Betrieb

- Vor der Änderung wurden beide Wiki-Datenbanken verschlüsselt gesichert und
  die Entschlüsselung geprüft. Die Nginx-Konfiguration wurde gesichert und
  vor dem Reload getestet. Der Wiederherstellungstest der Wiki-Daten steht aus.
- [Wiki-Zugriff](owner-support-pilot/wiki-access.py) in der Reihenfolge
  `backup`, je Umgebung `rehearse`, `apply`, `verify`. Die erstmalige Einrichtung
  der [Lesedienste](owner-support-pilot/wiki-gateway.py) auf dem Pi erfolgte
  mit `start dev`, `start stage` und einmalig `ingress`. Kein Mailversand.
  Alle drei Zuordnungen konnten beide Sprachfassungen lesen. Falsche Umgebung
  und wiederholte Anfrage lieferten 403. Für Gäste blieben die Dokumente über
  die Wiki-API gesperrt (403) und die Seiten unsichtbar (404).
- [Anwendungsrelease](owner-support-pilot/app-release.py) vom Projektstamm mit
  `dev check`, `dev apply`, `dev verify`, danach analog für Stage. Pro Ziel
  14 Dateien, Prüfung gegen den Stand `6e7d2325`, Sicherung der Vorgänger
  und Abgleich der nativen Namensräume. Keine Änderungen an Schema, Umgebung,
  Abhängigkeiten oder Konfigurations- und Routencaches. Für spätere Kontrollen
  nur `verify` mit dem ausgelieferten Stand ausführen.
- [Native Kontrolle](owner-support-pilot/app-check.php) unter der jeweiligen
  App-Identität mit PostgreSQL, DE/EN, beiden Ansichten und Frist über Neujahr.
  Die Verknüpfungsabfrage wurde zusätzlich mit einer leeren Test-UUID lesend
  ausgeführt. Beide Gesundheits- und CSS-Abrufe ergaben 200. Anonyme Anfragen
  liefen über die Plattformanmeldung zum richtigen Keycloak-Client. Ein
  persönlicher Browserdurchlauf mit echtem zweitem Faktor steht aus.
- Der Pilot startet nach einem Pi-Neustart manuell. Im Ordner
  `/root/clubunio-releases/owner-kb-20261226` zuerst
  `docker compose -f wiki-compose.yaml up -d --pull never` und nach
  Bereitschaft `python3 wiki-init.py verify-readers` ausführen.
  Dann im Ordner `/root/clubunio-releases/owner-support-access-20261226`
  mit `python3 wiki-gateway.py resume dev` und `python3 wiki-gateway.py resume stage`
  die bestehenden Lesedienste prüfen und bei Bedarf mit ihren Socket-Verzeichnissen
  starten. Beide Zugriffstests und beide Anwendungsprüfungen wiederholen.

## Rückweg und fachliche Abnahme

Bei Fehlern zuerst die Vorschau durch Stoppen der betroffenen
`cu-kb-reader-<Umgebung>` abschalten. Den Nginx-Vorgänger nur bei Übereinstimmung
mit dem gesicherten Folgestand zurückspielen. Sonst ausschliesslich die zwei
Pilotpfade entfernen, dann Konfiguration prüfen und neu laden.
Für die Anwendungen liegt je Ziel unter `owner-support-access-20261226/app-<Umgebung>/before-*`
ein Manifest. Nur bei passenden aktuellen Hashes die zwei geänderten Dateien
aus der Sicherung zurückholen und die zwölf Pilotdateien entfernen.
Den [ERP-Rückweg](owner-support-pilot/rights.md) separat behandeln.
Keine ganzen Datenbanken, fremden Änderungen oder Vereinsbestände zurücksetzen.

Als Nächstes pro Umgebung einen Testverein als Betreiberkunden verknüpfen,
das Bearbeitungskonto persönlich bestätigen, eine zweite Person für Freigaben
bestimmen und beide Rollen fallweise prüfen. Für je einen eskalierten Fall
Übertragung, Empfangsbestätigung, echte Antwort, Sichtbarkeit im richtigen
Verein und Dashboard-Frist abgleichen. Vor dem Ausbau zur zentralen Redaktion
Schreibrechte, Entzug, Versionen und den Freigabeweg für Vereine abnehmen.
