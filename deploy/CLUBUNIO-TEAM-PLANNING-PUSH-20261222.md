# Push für Teamtermine und Erinnerungen

Teamtermine aus der regulären Teamplanung erzeugen bei Erstellung,
Änderung, Absage und den bestehenden 24-Stunden-Erinnerungen zusätzlich
einen Auftrag in der mobilen Versandwarteschlange. Die vorhandenen
Mandantenvorlagen in Deutsch und Englisch steuern den Text. Einladungen
an ein konkret ausgewähltes Vereinsdossier verwenden eine eigene Meldung
für das Konto und seine terminberechtigten Vertretungen. Frei erfasste
Gästenamen besitzen keine Kontozuordnung.

Ein Geräteauftrag setzt ein aktives Konto, Terminzugriff und eine
aktive App-/Gerätebindung voraus. Der Worker prüft Empfänger und
Terminstatus erneut. Ein abgesagter Termin löst keine Erinnerung aus.
Wiederholte Schedulerläufe und erneute Zustellanforderungen erzeugen
keine zweite Sendung für dieselbe Veröffentlichung und Gerätebindung.
Der Hintergrundimport im stillen Modus erzeugt weiterhin keine
Erstellungs- und Änderungsnachrichten.

## Auslieferung und Abnahme

Keine Schemamigration. Auf der aktuellen PROD-Kopie Terminänderungen,
Absagen, Erinnerungen, Fristen, Gastzuordnungen und Statuswechsel vor
dem Provideraufruf prüfen. Der PROD-Wrapper prüft die vollständige
Bestandserhaltung. Der SV-Sissach-Reminder läuft über
`clubunio-prod-svs-planning-reminders.timer`. Der bestehende
Push-Worker übernimmt die Geräteaufträge.

Für die zwei vor dem Release erfassten Ba-Absagen darf ein Nachversand
die bestehenden Absagebelege und aktuellen Empfängerrechte verwenden.
Die ursprünglichen Inbox-Mitteilungen bleiben erhalten. An Firebase
übermittelte Aufträge im Outbox-Beleg von der tatsächlichen Anzeige
auf einzelnen Geräten unterscheiden.

Zur Rücknahme Timer deaktivieren und die versiegelten Vorversionen
der Laufzeitdateien mit einem neuen Releaseplan einspielen. Bereits
an den Provider übergebene Nachrichten lassen sich nicht zurückholen.
