# Zentrale Redaktion auf DEV und Stage

26.12.2026 · [Bisheriger Lesezugriff](../../CLUBUNIO-SUPPORT-KB-ACCESS-20261226.md)

Die beiden privaten Frappe-Wiki-Sites auf dem Test-Pi enthalten je vier
unveröffentlichte Entwürfe. Für den Pilot erhielten die bereits über
Keycloak gebundenen und aktiven Plattformadministratoren je eine separate
pseudonyme Redaktionsidentität. Das betrifft eine Identität auf DEV und
zwei auf Stage. Die bisherigen Leser behalten ihre Leserechte. Die neuen
Identitäten tragen nur die Fachrolle `ClubUnio Wiki Editor`, ohne Desk-Zugang.
Der Wiki-Server ist kein öffentlicher Login. Die Anwendungsserver prüfen die
persönliche Plattformanmeldung. Für eine Übernahme in den Regelbetrieb sind
die Redaktion und die spätere Veröffentlichungsfreigabe separat zu benennen.

## Grenzen

- Die Berechtigungsmatrix für Wiki Document übernimmt die Standardrechte
  und ergänzt Lesen und Schreiben für die Redaktionsrolle. Die beiden
  privaten Wiki Spaces gewähren dieser Rolle Schreibzugriff. Die
  [Schnittstelle](wiki_editor.py) beschränkt Änderungen auf Titel und Text
  der vorhandenen Plattform- und Vereinsanleitung in Deutsch und Englisch.
  Jeder Zugriff kontrolliert Rolle, aktiven Benutzer, Bereich, Sprache,
  Dokumentroute und unveröffentlichten Status. Ein Anlegen, Verschieben,
  Hochladen oder Publizieren ist über die Schnittstelle ausgeschlossen.
- Getrennte Editor-Schlüssel pro Umgebung. Ein per HMAC abgeleitetes
  Pseudonym bindet den Keycloak-Benutzer an das betreffende Wiki-Konto.
  Der Pi nimmt nur authentifizierte, verschlüsselte Nachrichten per HTTPS
  POST auf `/clubunio-kb/edit-dev` und `/clubunio-kb/edit-stage` entgegen.
  Die beiden Prozesse nutzen getrennte Unix-Sockets im internen Netz.
  Das Zeitfenster beträgt 30 Sekunden. Redis sperrt wiederholte
  Anfragenummern für 90 Sekunden. Keine Keycloak-Tokens im Wiki.
- Die Versionsprüfung vergleicht unter Sperre SHA-256 über UTF-8-Titel,
  NUL und UTF-8-Text. Eine konkurrierende inhaltliche Änderung ergibt 409.
  Identischer Inhalt erzeugt keine Revision. Änderungen müssen als neue
  native Wiki-Revision und mit der korrekten Identität nachweisbar sein.
  Die Prüfung bezieht sich auf den aktuellen Inhalt. Wenn zwischenzeitlich
  ein früherer Inhalt exakt wiederhergestellt wurde, gilt dessen Hash erneut.
  Der Rückweg für Texte besteht aus einer neuen Revision des vorigen Inhalts.

## Installation vom 26.12.2026

Vor der Einrichtung wurden beide Datenbanken per konsistentem Dump gesichert
und die authentifizierte Entschlüsselung getestet. Der private Ordner ist
`/root/clubunio-releases/owner-wiki-editor-20261226` auf dem Pi.
Er umfasst Sicherung, Schlüssel, Servercode und den Nginx-Vorherstand.
Kein Wiederherstellungstest des Wiki-Dumps. Für eine neue Installation
muss der Release-Ordner noch unbenutzt sein.

1. Lokal aus diesem Ordner `py -3.12 -B manage.py backup` ausführen.
   Der ursprüngliche Pilotschritt wurde während des Aufbaus in die Sicherung
   mit [gateway.py](gateway.py) und das Hochladen des geprüften Editorcodes
   aufgeteilt. Die Schlüsselübergabe läuft über SSH-Standardeingabe.
2. Für jede Umgebung `py -3.12 -B manage.py dev rehearse`, danach
   `apply` und `verify` statt `rehearse`. Für Stage `dev` durch `stage`
   ersetzen. Die Probe prüft Änderungen mit Rollback, die Installation
   legt die Berechtigungen und Redaktionskonten an. Keine Einladung.
3. Auf dem Pi im privaten Ordner `python3 gateway.py start dev` und
   `python3 gateway.py start stage` anwenden. Nach Start der Sockets
   einmal `python3 gateway.py ingress` für die beiden Nginx-Pfade ausführen.
   Der Vergleich mit dem gesicherten Vorherstand, Konfigurationstest und
   Reload sind im Runner enthalten.
4. Nach Pi-Neustart zuerst den Wiki-Stack und die bisherigen Lesedienste
   starten. Dann mit `python3 gateway.py resume dev` und
   `python3 gateway.py resume stage` die bestehenden Editorcontainer
   wieder starten. Die Prüfungen unten wiederholen.

## Kontrollen für den laufenden Pilot

Die folgenden Befehle aus diesem Ordner ersetzen für den neuen Stand die
frühere Prüfung `wiki-init.py verify-readers`. Die ursprüngliche Prüfung war
an exakt zwei Rollen und den unveränderten Ausgangstext gebunden.

| Kommando auf dem Arbeitsrechner | Nachweis auf beiden Umgebungen |
| --- | --- |
| `py -3.12 -B manage.py dev verify` | Rollen, vier Entwürfe, Gast-API 403, Gastseiten 404, keine schreibenden Leser, keine Mail |
| `py -3.12 -B manage.py dev probe` | Unverändertes Speichern 200, veraltete Fassung 409, unzulässige Identität, Wiederholung, fremde Umgebung und falscher Bereich 403. Eigene Teständerung mit neuer Revision und Rollback |
| `py -3.12 -B manage.py dev https` | Nativer HTTPS-Rundlauf über die reale Leser- und Editor-Anbindung mit identischem Inhalt, Antwort 200 und bestätigter Version |

Alle drei Befehle wurden für DEV und erneut mit `stage` für Stage erfolgreich
ausgeführt. Die Probe verändert keine vorhandenen Texte dauerhaft.

## Entzug und Rückweg

Zum sofortigen Sperren beide Editorcontainer stoppen. Bei unverändertem
Nginx-Folgestand kann der gesicherte Vorgänger eingespielt werden. Bei
Abweichungen nur die zwei exakten Editorpfade entfernen. Anschliessend
`nginx -t` und erst bei Erfolg Nginx neu laden. Die bisherigen Lesepfade
bleiben bestehen. Bei persönlichem Entzug Plattformzugang und Sitzungen
sperren und die jeweilige pseudonyme Editoridentität deaktivieren.
Bei endgültigem Rückbau zusätzlich die Redaktionszuweisungen entziehen,
beide neuen Space-Rollenzeilen und die zugehörige eigene DocPerm-Regel
nach Abgleich entfernen und die Editorrolle deaktivieren. Standardrechte,
Benutzerhistorie und erstellte Revisionen erhalten. Die frühere
Gesamtsicherung nicht über zwischenzeitlich bearbeitete Daten legen.
