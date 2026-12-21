# Spesen an die Buchhaltung übergeben

Die Zahlungsfreigabe legt im selben Datenbankvorgang einen Auftrag für den
aktuell gewählten Buchhaltungsanbieter des Vereins an. Der Scheduler verarbeitet
die Aufträge, prüft offene Belege alle fünf Minuten und übernimmt bestätigte
Vollzahlungen. Betrag und Währung müssen zum ClubUnio-Beleg passen.

- Bexio erhält eine Lieferantenrechnung als Entwurf mit den geprüften
  Beleganhängen. PROD benutzt die bestehende feste Firmen- und
  Verbindungsbindung. DEV und Stage verwenden die registrierte Testfirma
  und deren synthetischen Spesenlieferanten. Bei früher importierten Spesen
  wird auch die frühere Belegreferenz gesucht. Sind Ansprechpartner oder Frist
  leer, verwendet die automatische Übergabe wie bisher den konfigurierten
  Bexio-Benutzer beziehungsweise 30 Tage.
- ERPNext erhält über den bestehenden Spesentransfer einen
  Purchase-Invoice-Entwurf. Der vorhandene ERPNext-Belegtransfer überträgt
  Positionen, unterstützt aber noch keinen Datei-Upload. Der Rückfluss
  erfordert einen eingereichten Beleg mit Status Paid und Restbetrag null.
- Nach unklarem Ausgang sucht der Scheduler den bestehenden Beleg. Er stellt
  keinen zweiten Anlageauftrag. Die Spesendetailseite weist auf ungeklärte
  Aufträge hin.
- ClubUnio erzeugt keine Zahlungsaufträge. Das Datum im Spesenstatus ist
  der Zeitpunkt der bestätigten Übernahme in ClubUnio.

## Bereitstellung

Die additive Migration erstellt expense_accounting_work. Nach nativer Prüfung
und Providerabnahme kann CLUBUNIO_EXPENSE_ACCOUNTING_ENABLED in der jeweiligen
Umgebung gesetzt werden. Die Aktivierung übernimmt keine früher freigegebenen
Spesen automatisch. Der Bedienbefehl
clubunio:expense-accounting-enqueue nimmt den Vereins-Slug und genau eine
ClubUnio-Spesen-ID entgegen. Der Auftrag nutzt die gespeicherte Freigabe
und prüft die Belegreferenzen vor einer Neuanlage.

Bei Rücknahme zuerst die Aktivierung entfernen. Die Auftragstabelle und die
externen Referenzen für den Abgleich erhalten.
