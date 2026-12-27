# SV Sissach · Erste Anleitungen für die Geschäftsstelle

26.12.2026 · [Texte in Deutsch und Englisch](guides.json) · [Redaktionsplan KB-02 bis KB-04](../../CLUBUNIO-PLATTFORM-VEREINE-PLAN.md)

Die drei Anleitungen behandeln die Weboberfläche im Modul «Hilfe & Support».
Das Paket enthält je Artikel einen stabilen Schlüssel und zwei eigenständig
formulierte Sprachfassungen. Die Kategorie ist je Sprache ausgeschrieben.
Für alle sechs Fassungen gilt die Zielgruppe `club_staff` des SV Sissach.

| Schlüssel | Kategorie DE / EN | Beispiel für den Assistenten |
| --- | --- | --- |
| `svs-ticket-assignment` | Vereinstickets / Club tickets | Wie kann ich ein Ticket der Geschäftsstelle zuweisen? |
| `svs-internal-note` | Vereinstickets / Club tickets | Wie hinterlege ich eine interne Notiz? |
| `svs-platform-follow-up` | ClubUnio-Support / ClubUnio support | Wie beantworte ich eine Rückfrage von ClubUnio? |

## Prüfung der Ausgangstexte

Am 26.12.2026 wurden in einer lesenden Datenbanktransaktion die aktiven
Vereinsdomains und die zugehörigen Betreiberkunden bestätigt.

| Instanz | Vereins-ID | Webhilfe | Kundenstatus |
| --- | ---: | --- | --- |
| DEV | 4 | [dev-clubunio.svsissach.ch](https://dev-clubunio.svsissach.ch/support/club/4?tab=knowledge) | linked |
| Stage | 3 | [stage-clubunio.svsissach.ch](https://stage-clubunio.svsissach.ch/support/club/3?tab=knowledge) | linked |

- Drei eindeutige Schlüssel, je eine Fassung pro Sprache. Alle sechs Texte
  haben die vorgesehenen fünf Felder. Titel und Text liegen innerhalb der
  Grenzen von 160 und 10 000 Zeichen.
- Im [Vereinsfenster](../../../resources/views/clubunio/support/center.blade.php)
  wurden die Auswahl der zuständigen Person, das Kästchen für interne
  Notizen und das separate Antwortformular für eine offene Eskalation geprüft.
  38 zitierte Bedienelemente stimmen mit den Sprachkatalogen überein.
  Die beiden Beispielsätze zur Terminkontrolle sind erfunden.
- [SupportAccess](../../../app/ClubUnio/Services/SupportAccess.php) prüft
  Vereinszugang und Zuständigkeit. Die Rollen `admin` und `office` gehören
  zum Vereinsteam. Der [Controller](../../../app/ClubUnio/Http/SupportCenterController.php)
  filtert interne Notizen, prüft den Eskalationsstatus und begrenzt
  den Anhang auf eine Datei bis 4096 KiB in PNG, JPEG oder PDF.
  Die betreffenden Funktionen und Beschriftungen wurden mit den Dateien auf
  DEV und Stage verglichen. Kein persönlicher Browserlogin im Rahmen der
  redaktionellen Prüfung.

## Freigabe und Nachprüfung

Die JSON-Datei ist die Textvorlage für den Erstimport. Sie enthält keine
Konto-IDs, Freigaben oder Veröffentlichungszustände. Die
[bestehende Wiki-Freigabe](../../CLUBUNIO-SUPPORT-FREIGABE-20261226.md)
verlangt eine zweite Person mit eigenem Zugang. Die Prüfung dieser Texte
ersetzt keine persönliche Freigabe. Prüfungen und Publikationen je Artikel,
Fassung, Sprache und Zielverein gesondert protokollieren. Verantwortung
für den fachlichen Abgleich trägt die Plattformredaktion mit der
Geschäftsstelle. Vorgeschlagener nächster Prüftermin ist der 26.03.2027,
bei Änderungen an der Ticketansicht oder den Rechten bereits früher.

Bei der Abnahme mit den Beispielfragen die korrekte Quelle, Sprachfassung
und Version prüfen. Nach dem Entzug darf der Inhalt auch über den
Assistenten nicht mehr sichtbar sein. Mitglieder ohne Verwaltungsrecht,
fremde Vereine und öffentliche Hilfe dürfen diese Texte nicht erhalten.
