# Fallzuweisung, Wartung und Vereinswissen

26.12.2026 · [Roadmap](CLUBUNIO-ROADMAP.md) · [SVS-Supportkette](CLUBUNIO-SUPPORT-SVS-20261226.md)

| Instanz | Fallbearbeitung | Wiki-Redaktion | Berechtigte Redaktionskonten |
| --- | --- | --- | ---: |
| DEV | [Plattform](https://dev.clubunio.ch/platform/support) | [Wissen](https://dev.clubunio.ch/platform/support?tab=knowledge) | 1 |
| Stage | [Plattform](https://stage.clubunio.com/platform/support) | [Wissen](https://stage.clubunio.com/platform/support?tab=knowledge) | 2 |

## Betrieb

- [Fallbearbeitung](owner-support-pilot/activate/README.md). Die bestätigte
  Keycloak-Identität erhält neue SVS-Eskalationen in der Plattform-Inbox
  automatisch. Die beiden abgeschlossenen Testfälle bleiben geschlossen.
  Der Ablauf wurde mittels temporärer Eskalation je Instanz geprüft.
  Vorhandene direkte Plattformantworten bleiben möglich. Persönlicher
  ERP-Desk-Zugang und ERP-Antwortfreigabe sind weiterhin separat.
- [Einzelprüfung der 89 Aufgaben](owner-support-pilot/jobs89/matrix.md).
  [Zwei gezielte Timer](owner-support-pilot/jobs89/README.md) übernehmen
  lokale Ansichtseinstellungen und Anzeigezähler. Die automatische
  Gesamtplanung bleibt gesperrt. Beide Methoden wurden auf einer isolierten
  Wiederherstellung und danach auf dem gemeinsamen Test-Pi ausgeführt.
- [Wiki-Rechte und Dienstprüfung](owner-support-pilot/editor/README.md).
  Die Plattform prüft HTTPS, Keycloak-MFA und aktiven Plattformzugriff.
  Die Redaktion arbeitet weiterhin in getrennten Wiki-Beständen.
  Für die Pilotverteilung sind mit dem jeweiligen Betreiber-ERP verbundene
  Vereine vorgesehen. Aktuell ist das SV Sissach auf DEV 4 und Stage 3.

## Eine Fassung veröffentlichen

1. In «Wissen» die Sprache und die Vereinsvorlage prüfen. Für den gewünschten
   Verein «Zur Prüfung einreichen» wählen. Das interne Plattformhandbuch
   ist für diesen Ablauf ausgeschlossen.
2. Eine zweite Person prüft Titel und Text im Bereich «Vereinsvorlage
   freigeben». Letzte Bearbeitung und Einreichung schliessen eine
   Selbstfreigabe aus. Der Wiki-Dienst prüft bei Freigabe und Veröffentlichung
   jeweils die aktuelle Fassung und die letzte Bearbeitung.
3. Die freigebende Person wählt anschliessend «Für diesen Verein veröffentlichen».
   Erst jetzt sieht die berechtigte Geschäftsstelle diese Sprachfassung in
   der Vereins-Webhilfe. Die Vereinsredaktion kann sie nicht überschreiben.
   Sie gelangt weder in öffentliche Seiten noch in App, API oder KI-Assistent.
4. Eine neue Bearbeitung lässt die letzte veröffentlichte Fassung bestehen.
   Eine neu veröffentlichte Version löst sie je Verein und Sprache ab.
   «Zurückziehen» entfernt die ausgewählte Fassung aus dem Ablauf oder aus
   der Hilfe. Versionskennung und Akteure bleiben nachvollziehbar.

Für den Live-Pilot wurde kein Inhalt dauerhaft freigegeben. Die native
Datenbankprobe prüfte Einreichen, Selbstfreigabesperre und Rücknahme in DE/EN
auf beiden Instanzen. Auf Stage wurden zusätzlich Freigabe, Veröffentlichung
und Vereinstrennung geprüft. Danach wurden beide Transaktionen zurückgerollt.
Für die reale Zweitprüfung auf DEV fehlt eine zweite zugeordnete Person.
Ein persönlicher Browserdurchlauf mit MFA steht aus.

## Installation und Rückweg

Die [SQL-Datei](owner-support-pilot/wiki-release.sql) legt pro Pilotdatenbank
ausschliesslich die neue Tabelle `clubunio.support_wiki_releases` mit genau
einer aktiven Fassung pro Verein und Sprache an. Auf dem VPS per psql
mit `-X -v ON_ERROR_STOP=1 -v apply=0` zuerst in einer Transaktion prüfen,
dann mit `apply=1` installieren. Aktionen werden zusätzlich in
`platform_changes` protokolliert. Keine Entwürfe in den Vereinsartikeln.

Die [Anwendung](owner-support-pilot/publish-release.py) verwendet den Stand
`9f2a81e0` als Vorgänger. Pro Instanz `check`, `apply`, `verify`.
Die Erstprüfung setzt extern erstellte Ausgangstexte voraus. Nach persönlichen
Bearbeitungen ist eine abgewiesene Selbstfreigabe beabsichtigt.
Für die Rücknahme zuerst Veröffentlichungen zurückziehen und Kontobindungen
gemäss Einzelanleitung deaktivieren. Unter
`owner-support-access-20261226/app-<Umgebung>/before-*` das passende Manifest
mit neun Dateien prüfen. Bei unverändertem Folgestand sechs Vorgänger
wiederherstellen und drei hinzugefügte Dateien entfernen. Tabelle und
Prüfjournal erhalten. Die Timer und den Wiki-Dienst separat gemäss
Betriebsanleitung zurücknehmen. PROD und Vereins-ERP bleiben unberührt.
