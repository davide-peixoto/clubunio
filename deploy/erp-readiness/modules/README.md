# Fachrollen am 25.12.2026

Die sieben Einzelrollen und eine Kombination bestanden den nativen ERPNext-Lauf
auf der einmaligen Wiederherstellung von FC Auenblick Stage (264). Der
Prüfcontainer hatte ausschliesslich Loopback. Es gab keine Zahlungen und keinen
externen Versand. Die Fachbelege wurden innerhalb einer Transaktion tatsächlich
gespeichert und über die regulären Frappe-Dokumentmethoden eingereicht.

| Rolle | Nachgewiesener Ablauf | Fehlende Einreichungsberechtigung geprüft für |
| --- | --- | --- |
| Vertrieb | Kundenauftrag über CHF 70 | Bestellung |
| Einkauf | Bestellung über CHF 100 | Kundenauftrag |
| Lager | Materialeingang 10 Stück, Bestand und Lagerjournal CHF 100, Hauptbuch Soll und Haben je CHF 100 | Fertigungsauftrag |
| Qualität | Prüfparameter angelegt, Stichprobe 2, Ergebnis akzeptiert und mit dem Materialeingang verknüpft | Anlage |
| Fertigung | Stückliste und Fertigungsauftrag für 2 Stück mit Bedarf 4 | Lagerbuchung |
| Fertigung und Lager | Materialtransfer und Herstellung abgeschlossen, 6 Rohteile, 0 im Zwischenlager, 2 Fertigprodukte | separat durch Einzelrollen abgedeckt |
| Projekte | Projekt angelegt, zugehörige Aufgabe abgeschlossen | Kundenauftrag |
| Anlagen | Bestehende Anlage CHF 500 erfasst, eingereicht und Standortwechsel gebucht | Qualitätsprüfung |

Die negativen Prüfungen verwenden die native Berechtigungsentscheidung für
submit. Die acht temporären Benutzer erhielten die Rollen aus der Site-Policy.
Administrator legte nur Benutzer und vorbereitende Stammdaten an und prüfte
abschliessend die Buchungen. Keine SSO- oder UI-Prüfung in diesem Lauf.
Projektabschluss, Abschreibung, Lieferung und Auftragsfakturierung sind durch
diesen Modultest nicht abgedeckt.

## Wiederholung

Nur in einer neu erstellten isolierten Stage-264-Wiederherstellung mit
identischem Rollenpaket, eigenem SQL und Redis sowie ohne externe Schnittstellen
aus dem Verzeichnis dieser Datei ausführen. Python ohne Optimierung verwenden.

```sh
sudo docker exec -i qa264-modules env/bin/python - < workflows.py
```

Der Schlusslauf endete mit Exitcode 0. Ein Commit ist im Test blockiert. Nach
dem Rollback waren alle 29 explizit angelegten Dokumente entfernt und die
Zeilenzahlen der 17 geprüften Tabellen unverändert. Auch vor dem Rollback
waren die Anzahlen der E-Mails in der Warteschlange und der Zahlungen identisch.
Die gesamte Testumgebung anschliessend verwerfen, einschliesslich der Caches.
