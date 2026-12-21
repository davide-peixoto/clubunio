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
  Die automatische Übergabe ergänzt die IBAN des im Spesenbeleg ausgewählten
  aktiven Mitgliedskontos und die Empfängeradresse im Bexio-Entwurf. Bexio
  verlangt dafür auch das konfigurierte Vereinskonto, den Betrag und ein
  vorgeschlagenes Ausführungsdatum. Diese Angaben gehören zum Belegentwurf.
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

Auf RunCloud übernimmt der dedizierte systemd-Timer die Ausführung, wenn kein
allgemeiner Laravel-Scheduler läuft. Die Vorlagen beider Units liegen unter
`deploy/systemd`. Zum Rückbau zuerst den Timer stoppen und deaktivieren.

## Release vom 21.12.2026

- Stage und PROD verwenden den Laufzeitstand `fbedbc28`. Die Migration
  `2026_12_21_200000_expense_accounting_work` ist additiv. Das PROD-Gate hat
  auf einer frisch wiederhergestellten PROD-Kopie 369 Bestandstabellen geprüft
  und keine Inhaltsänderung festgestellt. Release-ID
  `ebd186ece58b4700a0ee1044c35fb428`. In Stage wurden die Bestände der Spesen
  und Positionen sowie die Rechte des Laufzeitkontos auf einer Kopie geprüft.
- Die Bexio-Neuautorisierung für SV Sissach enthält `file`. Der Datei-Endpunkt
  antwortete mit HTTP 200 und der bisherige Bexio-Firmenfingerabdruck stimmte
  überein. Spese 996 wurde als Entwurf 01458 über CHF 128.00 mit einem Anhang
  angelegt, in ClubUnio verknüpft und zum Statusabgleich vorgemerkt.
- Im isolierten ERPNext-Stage-Pilot wurden nach einer Sicherung die fehlende
  Schweizer Budgetdimension und die eindeutige ClubUnio-Referenz für
  Kreditorenrechnungen ergänzt. Der native Test über CHF 10.00 bestätigte
  Entwurf, offen, teilbezahlt und bezahlt mit Restbetrag null. Die synthetischen
  Buchungen wurden zurückgerollt. Die ClubUnio-Stage-Verbindung zum Pilot ist
  deaktiviert. Der vollständige API-Rundlauf steht aus.
