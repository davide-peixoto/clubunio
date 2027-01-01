# ClubUnio-Pendenzen in ERPNext Projects

Stand 01.01.2027 · [Board öffnen](https://app.clubunio.com/platform/product/board) · [Produktübersicht](https://app.clubunio.com/platform/product)

## Bedienung im Betreiberportal

Im Plattformkonto die Produktübersicht und anschliessend **Pendenzenboard**
öffnen. Der Direktlink lässt sich auf dem Handy als Lesezeichen speichern.
Der Zugang gilt für aktive Plattformadministratoren auf der zentralen
ClubUnio-Domain. Eine Vereinsrolle allein genügt nicht.

- **Board** fasst die einzelnen Zustände in sechs Spalten zusammen. Auf dem
  Handy eine Karte antippen, den Status wählen und speichern. Am Desktop kann
  man eine Karte verschieben. Bei mehreren möglichen Zielzuständen öffnet
  sich der Dialog. Mit **Neue Pendenz** eine Aufgabe erfassen.
- **Zeitplan** zeigt Beginn und Fälligkeit. Einträge ohne Datum bleiben
  separat sichtbar. In der **Übersicht** lassen sich verbleibende Stunden,
  Story-Punkte, Fortschritt pro Sprint, Release, Epic und Zuständigkeit prüfen.
  Der aktuelle und der nächste Sprint umfassen je 14 Tage ab Montag.
- [Entscheide](https://app.clubunio.com/platform/product/board?focus=decision),
  [überfällige Pendenzen](https://app.clubunio.com/platform/product/board?focus=overdue)
  und [Chatvorschläge](https://app.clubunio.com/platform/product/board?focus=conflicts)
  sind direkt aufrufbar. Überfälligkeit wird beim Laden nach Zürcher Datum
  berechnet. Es gibt keinen automatischen Mailversand. Genaue Uhrzeiten im
  nächsten Schritt haben Vorrang vor dem Kalendertag auf der Karte.
- Eine geöffnete Karte hat einen eigenen Link. Filter lassen sich über die
  Adresse wieder aufrufen. Keine vertraulichen Suchtexte in Links weitergeben.
  Für die verknüpften Chats braucht es Codex und Gesprächszugriff.
- Technische und fachliche Abnahme, DEV, Stage, PROD und Zielrelease sind
  unabhängig. Eine Erledigung belegt für sich keine dieser Abnahmen.
  Bestätigte Termine wurden für ZU-09, VT-01, VT-18 und GR-02 hinterlegt.
  Weitere Termine nur bei belastbaren Angaben pflegen.
- Unter **Verknüpfungen** können die GitHub-Adresse eines Commits, Issues,
  Pull Requests oder Actions-Laufs der beiden ClubUnio-Repositories und
  eine ClubUnio-Wissensseite eingetragen werden. Aus Text erkannte
  Commitkürzel öffnen das Hauptrepository. Bei Mobile den direkten Link
  eintragen. Die Links lösen keinen Push, Release oder Wiki-Rollout aus.
- Das ERP-Projekt, native Kanban und die ERP-Aufgabe benötigen zusätzlich
  die vorhandenen ERP-Rechte. ERPNext bietet dort auch Unteraufgaben,
  direkte Zuweisungen, Anhänge, Kalender und Gantt. Das Portal nutzt die
  zuständige Rolle. Die ERP-Versionen ergänzen den Portalverlauf für
  Änderungen ausserhalb der Portalmaske.

## Chatabgleich und Betrieb

ERPNext ist für die operative Bearbeitung führend. Die bisherigen
Planungsdateien dokumentieren die Chatquelle. Die Produktübersicht liest die
Pendenzen aus dem ERP und verbindet sie über die Planungs-ID mit Chatlinks,
Modulen und Roadmap. Bei Ausfall erscheint der letzte Chatstand mit Warnung.
Das Board nimmt dann keine Änderungen an. Die Verträge werden separat und
nur lesend aus der Plattform ermittelt.

1. Die bestehende Automatisierung läuft um 07.00 und 18.00 Uhr Zürich.
   Sie berücksichtigt zugängliche Projektchats einschliesslich Archiv und
   Mobile, den letzten vollständig geprüften Zeitpunkt und eine Stunde
   Überlappung. Vor Änderungen liest sie den geschützten Ticketindex über
   `py -3 tools/publish-product-plan.py --review`.
2. Die stabile Planungs-ID bleibt erhalten. Neue Portalaufgaben tragen eine
   CU-ID, direkte ERP-Aufgaben eine ERP-ID. Diese bleiben im ERP. Entsprechende
   Chatfunde werden zur Zuordnung gemeldet. Keine zweite Aufgabe erzeugen.
   Manuelle Werte werden nicht zurück in die Chatquelle geschrieben.
3. Nach erfolgreicher Prüfung überträgt `py -3 tools/publish-product-plan.py`
   die vier bisherigen Quellen. Skriptfreigabe über Git-Blob
   `c68fb86542f37dafbba5a3d34336c3ec9a405c3e`.
   Der Empfänger validiert den Eingang, aktualisiert die ERP-Aufgaben
   transaktional und ersetzt danach die private Datei. SHA-256 und
   ERP-Anzahl werden beim Empfang geprüft. Die beiden Speicher haben keine
   gemeinsame Transaktion. Bei fehlender Bestätigung den bisherigen
   Prüfzeitpunkt beibehalten und denselben Stand erneut abgleichen.
4. Für jedes importierte Feld werden der letzte Quellwert, der heutige
   ERP-Wert und die neue Quelle verglichen. Abweichende manuelle Änderungen
   bleiben erhalten. In der Karte lässt sich pro Konflikt der ERP-Wert
   behalten oder der Chatvorschlag übernehmen. Bei veralteter Version
   neu laden und vor dem erneuten Speichern vergleichen.
5. Geplante Aufgaben werden nicht ausgeführt. Keine Nachrichten an Dritte.
   Die separate stündliche Sicherheitsüberwachung bleibt unverändert.

## Migration und Rückweg

Code `b4ea2d5dd88a586f60754651dcc3007cb209bc29`, einschliesslich
`3a3285e7`. Nur der ClubUnio-Betreibermandant auf der festgelegten ERP-Site.
Beim ersten Lauf muss der Projekt- und Aufgabenbestand leer sein.
`configure.py` ergänzt Felder, Übersetzungen, Änderungsprotokoll und
Schutzregeln für Projektzuordnung, Planungs-ID und Löschen. Projekt
`PROJ-0001` und Kanban `ClubUnio Product` sind auf das Betreiberprojekt
bezogen. Es werden keine Vereinsrechte eingerichtet.

Die PHP-Anwendung greift über einen privaten Unix-Socket mit Modus 0600
und Prüfung der Benutzer-ID des aufrufenden Prozesses auf die festgelegten
ERP-Operationen zu. Der Dienst ist über systemd socketaktiviert. Keine
öffentliche ERP-Schnittstelle und keine ERP-Zugangsdaten im Browser.
Die ERP-Ausführung erfolgt technisch als Administrator. Portaländerungen
tragen zusätzlich die interne Konto-ID als Bearbeitungsquelle.

Der Releaseplan enthält das geprüfte Paket, private Sicherungsbelege,
Vorbedingungen und den Rückweg. Bei Aktivierungsfehlern werden die
Webdateien und der Routencache auf die Vorversion zurückgesetzt und der
neue Dienst entfernt. ERP-Metadaten können unabhängig festgeschrieben sein.
Bei späteren Fehlern Schreibzugriffe stoppen, Daten erhalten, verschlüsselte
ERP-Sicherung isoliert wiederherstellen und vergleichen. Einen Rückbau nur
über einen neu geprüften Release durchführen. Keine fremden Daten ersetzen.

## Abnahme

- ERP-Probe aus verschlüsselter Sicherung vom 01.01.2027 um 21.02.21 UTC
  mit identischem Container-Image und isoliertem Netz. Erstimport, Wiederholung,
  Feldkonflikt, Versionsschutz, getrennte Abnahmen, Kommentare, Verlauf,
  Abhängigkeiten, Löschschutz und ausgeschlossene Website-Benutzer geprüft.
- Lokaler Browsercheck auf Deutsch und Englisch bei 320, 390 und 1’360 Pixeln
  mit simulierten Schreibantworten. Reale Schreibtests auf der ERP-Kopie.
- ClubUnio-PROD-Gate `1d71e7f38f804b35b040c9874c5d49a9`.
  Versiegelter Plan `6382f03c5504ba9e28688b016fcfdceb031acc11e4f98912a954c526985b6431`.
  Je 377 native Prüfungen bei inspect, check und apply, identisches
  PostgreSQL-Schema, keine geänderten Bestandstabellen oder Abweichungen
  an den 16 überwachten Laufzeitdateien. Aktivierung bestätigt.
- 3’068 bestandene Offline-Tests, 1’297 durch die bestehende Konfiguration
  übersprungene Tests, 164’449 Assertions. Übersetzungen und 124 Schlüssel
  der Board-Kataloge verglichen. GitHub-Läufe für
  [Regression](https://github.com/davide-peixoto/clubunio/actions/runs/53199923836),
  [Betreiberportal](https://github.com/davide-peixoto/clubunio/actions/runs/53199923795)
  und [KI-Plattform](https://github.com/davide-peixoto/clubunio/actions/runs/53199923781)
  bestanden.
- PROD-Lesetest über die Controller mit Testidentität in einer schreibgeschützten
  PostgreSQL-Transaktion. Zehn Ansichten mit DE und EN, 29 Module,
  256 Funktionen, Lizenz- und Chatverweise geprüft. HTTPS ohne Anmeldung
  führt zur Plattformanmeldung, POST ohne Sitzung liefert HTTP 419.
  CSS und JavaScript stimmen mit dem Commit überein. Kein interaktiver
  Login mit dem persönlichen Konto und kein manueller Schreibtest in PROD.
- PROD-Erstimport 143 Aufgaben, davon 105 offen, 15 offene Entscheide und
  38 erledigt. Erneute geschützte Übertragung mit demselben Quellstand
  bestätigt 143 importierte IDs, null Änderungen, null Konflikte.
  Prüfzeitpunkt der Chatquelle unverändert. Bestehende Automatisierung mit
  neuem Skripthash, Lesekontrolle und Empfangsprüfung aktualisiert und
  zurückgelesen. Der nächste zeitgesteuerte Lauf ist separat zu beobachten.
- Verschlüsselte ERP-Sicherung nach der Freigabe um 21.14.56 UTC erstellt
  und SHA-256 geprüft.
