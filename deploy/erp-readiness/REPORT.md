# ClubUnio ERPNext · Entscheid vom 25. Dezember 2026

**NO-GO für PROD.** Der Stage-Pilot kann weiterlaufen. Die Eingangsrechnungen von SV Sissach funktionieren nach der Korrektur auf Stage. FC Auenblick steht nach technischer Prüfung bei Schritt 9 von 10. Die bisherige Anbieterwahl bexio ist unverändert. PROD wurde weder gelesen noch verändert.

## Nächste Entscheidungen

1. Das in Stage gewählte CHF-Konto 2001 «Wareneingang ohne Rechnung» unter Gruppe 200 ist für den Piloten eingerichtet und auf einer frischen Kopie geprüft. Die Übernahme in einen echten Kontenplan bleibt fachlich zu bestätigen. Siehe [Buchungsprobe](booking/README.md).
2. Persönliche Neuanmeldung mit MFA für beide Vereine prüfen. Edge forderte beim erneuten Einstieg eine Anmeldung. Die vorherige Abnahme mit bestehender Sitzung bleibt getrennt davon.
3. Jahresübernahme und offene Posten von 264 fachlich abnehmen. Vor einer Aktivierung Quelle, Übertragungswarteschlange und Dashboard erneut abgleichen. Die Prüfung in Schritt 9 gilt nur 30 Minuten. Schritt 10 wechselt den Anbieter und wurde nicht ausgeführt.
4. Die einmalige externe Sicherung beider Sites ist geprüft. Vor dem Betrieb regelmässige Sicherung, Aufbewahrung und Wiederanlauf bei Hostverlust festlegen und nachweisen. Erst bei ausdrücklicher Freigabe für den PROD-Zugriff den [verbindlichen Releaseablauf](../CLUBUNIO-PROD-RELEASE-GATE.md) mit versiegeltem Plan auf frisch wiederhergestellter Kopie durchführen. Die Stage-Skripte enthalten feste Testkennungen. Sie dürfen nicht auf PROD laufen.

## Technische Abnahme

| Bereich | Ergebnis und Grenze |
| --- | --- |
| [Buchhaltung](booking/README.md) | In der unveränderten Kopie 264 und der frischen Kopie des korrigierten Stage-Mandanten 253 ergaben CHF 125 Erlös und CHF 45 Aufwand jeweils CHF 80 Gewinn. Gutschriften, Storno und Rollback stellten die Ausgangswerte wieder her. Ohne MWST oder Zahlung. |
| [Fachmodule](modules/README.md) | Sieben Fachrollen in der Kopie 264, sieben Negativprüfungen und Kombination Fertigung mit Lager bestanden. 29 Dokumente zurückgerollt. Keine Abschreibung oder Auftragsfakturierung im Modultest. |
| [Zugriff](roles/README.md) | Vorlauf je elf Rollen und vier Kombinationen auf beiden Sites. Erneuter Stage-Test in ClubUnio mit elf Rollen und zwei Kombinationen, Lizenzentzug, gesperrtem Worker, erneuter Aktivierung ohne automatische Rechte und unverändertem zweiten Verein. Tests zurückgerollt. |
| [Trennung](second/README.md) | Getrennte Datenbanken, Dienste, Rollen und Firmen. Die früheren API-Prüfungen mit gespeicherten Belegen ergänzen die parallelen Transaktionstests. Testbelege in offenen Transaktionen allein würden die Trennung nicht beweisen. |
| Einrichtung 264 | Schritte 5 bis 8 über den autorisierten Worker bestätigt. Auftrag, Firmenbindung, CHF, Schweizer Vorlage, 105 Konten, Versandstopp und TLS geprüft. Synthetische Jahresdaten mit je einem Kunden und Lieferanten, vier Originalpositionen, CHF 150 Verkauf, CHF 10 Gutschrift, CHF 70 Einkauf, zwei vorhandenen Zahlungsbelegen, CHF 70 Kasse und null offenen Posten. SMTP nur über Loopback, keine ausgehende Mail. |
| [Wiederherstellung](recovery/README.md) | Sicherung in 3 s, zwei lokale Wiederherstellungen in 30 und 33 s. Je 799 Tabellen erfolgreich geprüft, SQL-Rückexporte bytegleich. Zusätzlich wurden beide verschlüsselten externen Archive auf dem Pi isoliert eingespielt. 800 bzw. 799 Tabellen wurden erfolgreich geprüft. Die wiederhergestellten Hauptbücher enthielten 3’891 bzw. 12 Einträge. Isolierte Testsysteme und temporäre Daten entfernt. |
| [Oberfläche](design/README.md) | 151 ergänzende Übersetzungspaare auf beiden Sites geprüft, davon acht neu. 48 lokale Layoutfälle bestanden. Die CSS-Dateien sind nach Normalisierung der Zeilenenden gleich. Keine Aussage zu allen dynamischen Texten oder echten Mobilgeräten. |

## Betrieb und Rücknahme

- performance.py mass je zwölf anonyme HTTPS-Einstiege ab dem Prüfgerät, ohne Weiterleitung. Alle 24 antworteten mit HTTP 302. Median und Maximum betrugen bei 253 rund 65 und 95 ms, bei 264 rund 68 und 84 ms. Kein Lasttest.
- Je 20 interne Lesezyklen über Firma, Ein- und Ausgangsrechnungen und Hauptbuch. Der erste Lauf dauerte 1,28 bzw. 1,31 s, der Median der Folgezyklen 2,88 bzw. 2,62 ms. Die Stichprobe umfasst weder Anmeldung noch Rendering.
- Web, Redis und Datenbank beider Sites liefen ohne Containerneustart oder Speicherabbruch. Beide Rollen- und Zugriffsabgleiche meldeten Erfolg.
- [Migrationsplan](README.md) und [Dateiprobe](rehearse_files.py) ergänzen die Wiederherstellung. Im Stage-Anwendungsverzeichnis auf dem VPS prüft das Skript den geschützten Archivstand, die 19 Zieldateien und deren Sicherungen. Wiederherstellung und erneutes Aufspielen einschliesslich PHP-Syntaxprüfung erfolgten ausschliesslich im temporären Verzeichnis. Kein Rücksetzen der laufenden Datenbank oder Caches.
