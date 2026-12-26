# Supportrechte im Betreiber-ERP auf DEV und Stage

26.12.2026 · [Pilot](../CLUBUNIO-SUPPORT-KB-PILOT.md) · [SUP-01/02](../CLUBUNIO-PLATTFORM-VEREINE-PLAN.md)

## Eingerichtet und geprüft

Auf der gemeinsamen Pi-Site `erp-dev.clubunio.com` sind zwei Rollen mit vier
DE/EN-Übersetzungen und sechs zusätzlichen Berechtigungszeilen aktiv. Die
Rollen sind **keiner Person zugeordnet**. Der Bestand umfasste Administrator,
Guest und drei technische Website-Konten, kein persönliches Systemkonto und
keinen aktiven Social-Login. Die Wiki-Anmeldung ist davon unabhängig.

Für DEV und Stage wurde die vom Betreiber benannte Adresse ausschliesslich
für die Fallbearbeitung vorgemerkt. Die [Vormerkung](rights_reservation.py)
liegt als `rights-reservation.json` im unten genannten privaten Pi-Ordner
mit Modus 0600. Der Vergleich gegen die bestätigte Adresse und beide
Namensräume war erfolgreich. Die Freigaberolle bleibt offen. Kein Konto,
Passwort, Login, E-Mail-Versand oder Berechtigungseintrag wurde angelegt.
Es gibt noch keine Fälle. Keine personenbezogenen Adressen ins Repository
übernehmen.

Der Pi-Befehl kennt nur `reserve` und `verify` und liest die Adresse von
der Standardeingabe. Er überschreibt eine abweichende Vormerkung niemals.
Für eine spätere manuell freigegebene Erstzuordnung ist die Funktion
`bind_confirmed_editor` vorbereitet. Sie ist an keinen automatischen Aufruf
angeschlossen. Erst nach unabhängiger Bestätigung eines persönlichen Logins
mit übereinstimmender Anbieterkennung, Benutzer-ID, verifizierter Adresse
und Plattformberechtigung darf eine konkret bestätigte Fallliste geprüft
werden. Die Adresse allein genügt nicht. Eine vorhandene Zuweisung wird
auch bei Wechsel des Namensraums nicht überschrieben. Für eine gleichzeitige
Zuständigkeit in beiden Umgebungen braucht es eine separat geprüfte gemeinsame
Fallliste. Ein Entzug einer noch ungenutzten Vormerkung betrifft allein die
private Datei. [Offline-Prüfung](rights_reservation_test.py) mit
`python -B deploy/owner-support-pilot/rights_reservation_test.py`.

| Recht | ClubUnio Issue Editor | ClubUnio Reply Approver |
| --- | --- | --- |
| Issue | Lesen und Bearbeiten | Lesen |
| Issue Type, Issue Priority | Auswählen | Kein zusätzliches Recht |
| ClubUnio Support Reply | Lesen, Anlegen und Bearbeiten | Lesen, Bearbeiten und Einreichen |

Die Freigaberolle kann einen bestehenden Entwurf ändern und einreichen.
Sie kann selbst keinen neuen anlegen. Keine zusätzlichen Finanz-, Export-,
Lösch-, Druck-, Freigabe-an-Dritte- oder E-Mail-Rechte. Frappe ersetzt beim
ersten Custom DocPerm die Standardmatrix. Deshalb wurden für Issue Type,
Issue Priority und ClubUnio Support Reply je zwei bisherige Standardzeilen
übernommen und ihre effektiven Rechte vor und nach der Änderung verglichen.
Bei Issue blieb die vorhandene technische Regel erhalten. Im neuen Prozess
wurden die Rechte aller sechs neuen Zeilen sowie die Rollentitel in beiden
Sprachen nachgelesen. Beide API-Konten dürfen weiterhin keine Antwort
einreichen. Die Zahl der Issues, Antworten und ausgehenden Mails blieb null.

## Grenzen und nächste Freigabe

**Keinesfalls eine Rolle einzeln im Desk vergeben.** In Frappe v16 schränkt
eine User Permission die Rollenrechte ein. Fehlt die letzte Einschränkung,
wirkt die Rolle auf den Gesamtbestand. Die Einrichtung verweigert eine
Wiederholung bei schon zugeordneten Rollen. Sie enthält keinen Aufruf zur
persönlichen Vergabe auf der verbundenen Site.

Die [Zuordnungslogik](rights.py) wurde ausschliesslich mit synthetischen
Personen auf der isolierten Kopie erprobt. Vor einer persönlichen Nutzung
muss der Plattformbetrieb die persönliche Identität, den Namensraum und
die Rolle in ClubUnio verbindlich bestätigen. Ein späterer autorisierter
Vergabeprozess muss die Freigabe serverseitig aus dieser Quelle laden.
Die Fallmenge je Person wird vollständig ersetzt. Jede Issue-Berechtigung
gilt auch für die verknüpfte Antwort. Zuerst die User Permissions anlegen,
danach die Rolle in derselben Transaktion setzen. Beim letzten Entzug zuerst
die Rolle entfernen. Manuelle Rollenänderungen, DocShares, Löschung der
letzten User Permission und nicht geprüfte Regelzuweisungen vor einem
Regelbetrieb zusätzlich technisch unterbinden. Eine Stellvertretung braucht
eine eigene geprüfte Identität und ausdrücklich zugeordnete Fälle.

**Kundenbindung für neue Betreiberfälle.** Auf ERPNext 16.55.0 löscht
`Issue.validate → restore_staff_only_fields` bei neuen Fällen von Website-
Konten das übergebene Kundenfeld. Beide technischen Konten haben diesen
Kontotyp. Dadurch kann ClubUnio den erwarteten Kunden nach der Anlage nicht
bestätigen. Die vorherigen reinen API-Lesetests konnten das nicht zeigen.
Keine Änderung der API-Rollen und keine Aufweichung des Kundenabgleichs.

Der [native Test](rights_probe.py) reproduzierte den Fehler. Die
[Frappe-App](issue-app/README.md) prüft im Ereignis `before_validate`
die technische Identität, die REST-Anlage, die Ticket-ID, den Namensraum,
die URL sowie die Vereinsreferenz des lesbaren aktiven Kunden.
`before_save` übernimmt nur diesen Kunden für denselben neuen Fall.
Ein Widerspruch bricht die Anlage ab. Die [REST-Probe](issue-app/native.py)
auf der isolierten Wiederherstellung bestätigte beide Namensräume und
die Ablehnung unpassender Verknüpfungen. Der vollständige fachliche
Durchlauf einer Eskalation aus ClubUnio steht noch aus.

**Vorbestehende Einschränkung der Hintergrundverarbeitung.**
Der folgende Befund wurde anschliessend [für beide Worker behoben](queue-fix/README.md).
Der Scheduler bleibt für ungeprüfte Aufgaben pausiert.

Die Datenbank erlaubt den Site-Zugang des Backends über dessen bisherige
Containeradresse. Bereits vor dem Wechsel verweigerte sie den Zugriff aus
`queue-short` und aus einem zusätzlichen Prüfcontainer. Die Anlage über
die synchrone REST-Schnittstelle ist davon unabhängig. Die Ausführung
zeitgesteuerter Aufgaben und der Versand über Hintergrundjobs dürfen
bis zur getrennten Prüfung der Datenbankzugänge und einer erfolgreichen
Job-Probe nicht vorausgesetzt werden. Keine Datenbankrechte verändert.

Alle vier Python-Dienste lesen dieselbe App-Liste. Ein alleiniger
Backend-Wechsel könnte bei den anderen Prozessen zu Importfehlern führen.
Deshalb wird jeder Dienst einzeln umgestellt und seine vorherige IP-Adresse
geprüft. Bei einer Abweichung bricht der Wechsel ab. Die App wird erst
nach dem Image-Wechsel aller vier Dienste aktiviert. Bei späteren
Container-Neuanlagen die Adressbindung erneut prüfen.

## Nachweis und Wiederanlauf

Die Pi-Sicherung im privaten Ordner
`/root/clubunio-releases/owner-rights-20261226/` wurde verschlüsselt,
authentifiziert entschlüsselt und in einem separaten internen Docker-Netz
mit eigener MariaDB, Redis und Site-Volume wiederhergestellt. Dort wurden
zwei Kunden und Fälle mit identischen lokalen IDs für DEV und Stage sowie
drei temporäre Testpersonen verwendet. Geprüft wurden die Sicht vor der
Zuweisung, verweigerte Zuordnung von Fremd- und technischen Konten, Trennung
der Umgebungen bei Einzelabruf und Listen, Priorität und Kategorie,
Entwurf und fremde Freigabe, fehlende Finanzrechte und Zugriffsverlust
nach Entzug. Die synthetischen Datensätze wurden zurückgerollt und die
temporäre Umgebung entfernt.

Zur Reproduktion nur auf dem Pi in einem neuen root-privaten Arbeitsordner
[pi-backup.py](../owner-support-test/pi-backup.py) vor der Erstinstallation
ausführen. Für [pi-copy.py](../owner-support-test/pi-copy.py) dient
`rights.py` als `configure.py`, `rights_probe.py` als `test-native.py` und
ein leeres JSON-Objekt als `translations.json`. Die Probe verlangt einen
Stand **vor** dem Einrichten der Rollen. Der [Pi-Runner](rights_pi.py) ist
an den oben genannten Einsatzordner gebunden und prüft Sicherung, getesteten
Code, Image und Kopienachweise. Ablauf im Einsatzordner mit
`python3 rights_pi.py rehearse`, dann `apply`, dann `verify`.
Die transaktionale Probe auf der verbundenen Site wurde vollständig
zurückgerollt. Die Installation und der zweite Aufruf ohne Neuanlagen
waren erfolgreich. Der Rollen-Runner ist an das ursprüngliche Image
gebunden. Seit dem Wechsel auf Version 1.0.0 gilt für den unmittelbaren
Bestandsabgleich die [Prüfung der Erweiterung](issue-app/README.md).

Bei Abweichungen die Vergabe sperren und beide neuen Rollen deaktivieren.
Vor einem Entzug persönliche Vergaben und deren Fallrechte separat prüfen.
Keine pauschale Rücksetzung von Benutzerrechten oder Datenbanken. Bestehende
Tickets, Antworten und technische Konten erhalten.
