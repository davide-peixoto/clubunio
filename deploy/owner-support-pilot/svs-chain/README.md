# SV Sissach · Abnahme der Supportkette am 26.12.2026

| Anwendung | Aktive Vereinsdomain | Verein | Kunde im gemeinsamen Betreiber-ERP | Testfall |
| --- | --- | ---: | --- | --- |
| DEV | dev-clubunio.svsissach.ch | 4 | SV Sissach [ClubUnio DEV] | ISS-2026-00001 |
| Stage | stage-clubunio.svsissach.ch | 3 | SV Sissach [ClubUnio STAGE] | ISS-2026-00002 |

Die Namenszusätze verhindern Kollisionen, da der Kundenname als Schlüssel
dient. Vereinsname, Slug und aktive Domain wurden vor jedem Anwendungslauf
abgeglichen. Auf Stage bestätigt auch die [App-Zuordnung](../../CLUBUNIO-SVS-TEST-BUILD.md)
Verein 3. Der alte Bestand 1 und der Buchhaltungspilot 253 blieben unberührt.
Kein Zugriff auf PROD oder auf eine Vereins-ERP-Site.

## Ablauf und Ergebnis

Beide nativen Anwendungen führten [club.php](club.php) unter ihrer jeweiligen
Betriebsidentität aus. Im ersten Durchlauf wurde die Vereinsanfrage inklusive
interner Notiz und Eskalation im Support-Controller ausgeführt und vollständig
zurückgerollt. Danach wurde je ein Testfall dauerhaft angelegt. Die
Betreiberkunden wurden mit dem jeweiligen ERP-Client angelegt, zurückgelesen
und per geprüftem Datenbankeintrag mit Auditvermerk verbunden. Der Lauf
verwendete keinen persönlichen Plattformadministrator. Nur die explizite
Testzusammenfassung gelangte per HTTPS als Issue und Kommentar ins ERP.
Die interne Vereinsnotiz blieb lokal. Die automatische KI-Triage war für
diese CLI-Prozesse aus.

[answer.py](answer.py) prüft ausschliesslich diese zwei Testfälle. Je Fall
wurde die [fallbezogene Rechtevergabe](../rights.py) auf zwei synthetische
Identitäten beschränkt. Die Bearbeitung kategorisierte die Anfrage als
CU-S01-SUPPORT mit CU-P3 und erstellte einen Entwurf. Eine getrennte
Testidentität reichte die sichtbare Antwort ein. Selbstfreigabe, Zugriff auf
den anderen Fall und Erstellen von Zahlungen waren gesperrt. Beide
Durchläufe wurden vorab transaktional zurückgerollt und der leere Ausgangsstand
bestätigt. Im finalen Lauf wurden die Rollen und Fallrechte jeweils vor dem
Commit entzogen und die Identitäten deaktiviert. Die einzige automatische
Freigabe auf das jeweilige eigene Testbenutzerdokument wurde ebenfalls entfernt.
Die vier deaktivierten ERP-Konten und je ein inaktives ClubUnio-Testkonto ohne
Vereinsrolle bleiben als Herkunftsnachweis erhalten. Keine dauerhafte
Freigabeperson, keine E-Mail und keine persönliche Anmeldung.

Die Synchronisierung importierte genau eine Antwort pro Fall, auch nach
Wiederholung. Der Controller lieferte die Antwort der Geschäftsstelle auf der
jeweiligen Vereinsdomain. Beide Testfälle und Ursprungstickets wurden
geschlossen. Das Dashboard zeigte je CU-P3, geschlossen und Reaktionsziel
erfüllt. Am Samstag fiel die gesamte Testdauer ausserhalb der Dienstzeit an.
Die Sichtprüfung erfolgte mit dem nativen Controller in einer lokalen
Transaktion. Der Browserlogin einer realen Person und externe Benachrichtigungen
waren nicht Teil des Tests.

## Nachkontrolle und Rückweg

Vom Projektstamm je Umgebung mit `py -3.12 -B deploy/owner-support-pilot/svs-chain/run.py dev inspect`
bzw. `stage inspect` den ERP-Beleg lesen. Die einmalige Einrichtung erfolgte
mit `check`, `start`, `rehearse`, `reply`, `inspect`, `sync`, `verify` und
erneutem `sync`. Die Betriebsprüfung `verify` verwendet vorübergehend die
Testmitgliedschaft und schliesst ein noch offenes Ursprungsobjekt.
Die Anlage ist gegen Wiederholung gesperrt. Die Schlüssel und Testinhalte
sind auf diesen Beleg begrenzt. Bei Abweichungen keine neuen Fälle anlegen.
Die geprüften Testkonten gesperrt und Vorgänge geschlossen lassen.
Bei Rücknahme zuerst neue Übertragungen für die genaue Kundenbindung
sperren, weitere Abhängigkeiten prüfen und die Verknüpfung nur nach
Abgleich mit der Auditspur kontrolliert stilllegen. Eingereichte Antworten,
Belegbeziehungen und bestehende Kunden nicht pauschal löschen.
