# Fallbearbeitung für SV Sissach in der ClubUnio-Plattform

26.12.2026 · [Supportkette](../svs-chain/README.md) · [ERP-Rollen und Grenzen](../rights.md)

Die benannte Bearbeitungsadresse stimmt je Umgebung mit genau einem aktiven
Plattformkonto und genau einer bestehenden Keycloak-Zuordnung überein.
Die Supportberechtigung wurde über `SupportAccess::platform` für die jeweilige
Plattformdomain geprüft. Die Person arbeitet mit ihrer bisherigen
Keycloak-Anmeldung und MFA im Plattform-Support auf [DEV](https://dev.clubunio.ch/platform/support)
bzw. [Stage](https://stage.clubunio.com/platform/support).

Die [Standardzuweisung](../../../app/ClubUnio/Services/SupportPilotAssignment.php)
gilt ausschliesslich für **neue** SV-Sissach-Eskalationen. DEV nutzt Verein 4,
Stage Verein 3. Der lokale Vereinsfall behält seine Zuständigkeit.
Die beiden geschlossenen Testfälle bleiben geschlossen. Bei Aktivierung
waren keine offenen SVS-Eskalationen vorhanden. Die manuelle Umverteilung
durch Plattformpersonen bleibt möglich.

Die Prüfungen `check`, `apply` und `verify` waren für beide Instanzen erfolgreich.
Je ein neuer synthetischer Plattformfall wurde dem richtigen Plattformkonto
zugewiesen. Nach dem Rollback fehlten Prüfbenutzer und Testfall, die
Standardzuweisung blieb aktiv.

Die Zuweisung verändert keine Zugriffsrechte. Die bisherigen Plattformrechte
einschliesslich direkter ClubUnio-Antworten bleiben bestehen. Im ERP-Desk
existiert für die benannte Person kein bestätigter persönlicher SSO-Zugang.
Die dortige Vormerkung bleibt deshalb separat erhalten. Keine neue
ERP- oder Plattformrolle, kein separates Passwort, keine Einladung und
keine personelle Besetzung der ERP-Antwortfreigabe.

## Einrichtung und Rückweg

[run.py](run.py) gleicht die vom Betreiber bestätigte Adresse über SSH mit der
privaten Vormerkung auf dem Pi ab. Die Adresse nur auf der Standardeingabe
bereitstellen. [binding.php](binding.php) kontrolliert unter der nativen
App-Identität Datenbank, Vereinsdomain, bestehenden Betreiberkunden,
Plattformzugang und Keycloak-Client. Jede Instanz hält nur ihre eigene
Datei `storage/app/private/owner-support-editor.json` mit Modus 0400.
Sie enthält Client, Vereins-ID, Konto-ID und eine Prüfsumme einschliesslich
Benutzername und Keycloak-Subject. Keine personenbezogenen Werte einchecken.

1. Vom Projektstamm `py -3.12 -B deploy/owner-support-pilot/activate/run.py dev check`
   und anschliessend `dev apply` ausführen. Für Stage analog mit `stage`.
   Eine abweichende Bindung wird nicht überschrieben.
2. Nach dem Anwendungsrelease `dev verify` und `stage verify` aufrufen.
   Die Prüfung erstellt innerhalb einer zurückgerollten Transaktion
   ein synthetisches Vereinsbüro-Konto, einen Vereinsfall und eine Eskalation
   über den Support-Controller. Sie prüft die exakte Plattformzuweisung,
   unveränderte lokale Zuständigkeit und Ausbleiben der Zuweisung bei
   entfernter Keycloak-Bindung. Keine dauerhafte Anmeldung und kein
   persönlicher Browserdurchlauf. Die KI-Triage ist nur im Prüfprozess aus.
3. Zum Abschalten `dev rollback` bzw. `stage rollback` mit derselben bestätigten
   Adresse ausführen. Der Befehl entfernt nur die exakt passende Datei.
   Bei Identitätswechsel die alte Datei vorab kontrolliert ausser Betrieb
   nehmen und bereits zugewiesene offene Fälle einzeln prüfen.

Fehlende oder mehrdeutige Zuordnung, geänderte Identität, ausgeschaltetes
Konto, weggefallene Plattformrechte oder eine abweichende Vereinsdomain
lassen neue Fälle ohne automatische Zuweisung in der Plattform-Inbox.
Die [Offline-Tests](../../../tests/Feature/SupportPilotAssignmentTest.php)
prüfen beide Instanzen, fremde Vereins-IDs und diese Entzugsszenarien.
