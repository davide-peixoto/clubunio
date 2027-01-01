# Betrieb und Wiederherstellung der Meta-Lead-Anbindung

## Geltungsbereich

Nur ClubUnio-Seite `1519240217937708`, Demo-Formular `1172330568829986`,
Pilotformular `921305237728072`,
Betreiber-CRM `erp.clubunio.com`. Kein Anschluss von Vereinsmandanten und
keine Kampagnen-, Budget-, Newsletter- oder Zahlungsaktionen.

Seit der Pilot-Erweiterung enthält `health.json` zusätzlich `forms` mit
Abrufzahl, Vollständigkeit und festen Fehlercodes je Formular. Beide IDs
müssen vorhanden sein und `complete: true` zeigen. Null Pilotanfragen ist
kein Fehler. Telefon/Funktion fehlen im Pilotformular absichtlich; bestehende
Kontaktdaten bleiben erhalten. Die bisherigen fünfminütigen Abrufe und die
Sicherung laufen weiter. [Umstellung und Rückweg](PILOT-ROLLOUT.md).

Der Dienst ist ein privater, serverseitiger Poller. Er verwendet nur ein
Page-Token der eigenen Seite. Das weiterreichende Bootstrap-Nutzer-Token
gehört nicht auf den Server und nicht ins Backup. Die Meta-App bleibt
unveröffentlicht, solange der freigegebene eigene Zugriff funktioniert.

## Laufende Kontrolle

Auf dem bestehenden VPS, als berechtigter Betreiber:

```sh
systemctl status clubunio-meta-leads.timer
systemctl status clubunio-meta-leads.service
python3 -B /opt/clubunio-meta-leads/health.py
journalctl -u clubunio-meta-leads.service --since today
```

Der Timer läuft alle fünf Minuten. Der Worker schreibt ausschliesslich Zähler,
feste Fehlercodes und Zeitpunkte. Die Gesundheitsprüfung läuft nach jedem
Zyklus als `ExecStartPost`; sie markiert eine ausstehende Übernahme, Fehler,
einen veralteten Worker oder fällige Zugangserneuerung als fehlgeschlagen.
Die Nachprüfung und Protokolle lösen keine neuen E-Mails oder Kontakte aus.
Ohne zusätzlich beauftragte externe Alarmierung muss der Betreiber diese
Kontrolle selbst auswerten; eine Zustellgarantie wird daraus nicht abgeleitet.

Der aktuelle Datenzugang läuft am **31.03.2027 um 21:32:32 UTC** ab. Die lokale
Prüfung meldet die Erneuerung ab 14 Tagen vorher. Meta kann den Zugriff schon
früher entziehen. Bei Erneuerung nur dieselben vier genehmigten Rechte und
dieselbe eigene Seite verwenden. Zugang privat austauschen, Page-Identität,
Formularabruf und Ablaufdaten erneut prüfen. Keine Zugangsdaten in Logs,
Tickets, Git oder unverschlüsselte Cloud-Dateien kopieren.

## Fehler und Wiederholung

`/var/lib/clubunio-meta-leads/*.pending` enthält verschlüsselte, noch nicht
übernommene Anfragen. Nicht löschen. `.sent` ist ein Zustellbeleg ohne
Kontaktantworten. Im CRM trägt die zugehörige Notiz eine eindeutige technische
Kennung; eine verlorene Quittung führt deshalb nicht zu einer zweiten Notiz.

```sh
systemctl stop clubunio-meta-leads.timer
systemctl stop clubunio-meta-leads.service
```

Diese Befehle halten den Import an. Queue, Schlüssel, Zugang und CRM-Notizen
bleiben erhalten. Fehler zuerst anhand fester Codes eingrenzen. Bei fehlender
oder mehrdeutiger E-Mail keine Kontakte automatisch zusammenführen. Nach
geprüfter Korrektur den Dienst einmal ausführen und den Timer wieder starten.
Ein Ausfall über Metas Aufbewahrungsfrist kann nicht nachträglich geheilt werden.

## Verschlüsselte Sicherung und Rückweg

Das vorhandene stündliche Website-CRM-Archiv wird um `meta-runtime` und
`meta-outbox` erweitert. Es enthält den privaten Page-Zugang, Queue-Schlüssel,
Konfiguration, Code, Warteschlange und Belege. `runtime` und `outbox` der
Website bleiben erhalten. Die bestehende tägliche, verschlüsselte Übertragung
und vollständige Rücklesung auf das eingerichtete ClubUnio-Google-Drive-Ziel
übernimmt das gesamte Archiv. Kein neuer Empfänger und kein neuer Schlüssel.

Für eine Wiederherstellung den Timer zunächst anhalten. Dateilänge und
SHA-256 des Archivs prüfen, mit dem separat verwahrten ERP-Backup-Schlüssel
und Kontext `clubunio-website-crm-backup-v1` entschlüsseln. Die ersten zwölf
Bytes sind die Nonce. Ausschliesslich in ein privates, isoliertes Verzeichnis
extrahieren; keine beliebigen Archivpfade ungeprüft als root übernehmen.
Zugang, Queue und `queue.key` gehören zum selben Sicherungsstand. Dateien
0600 und Verzeichnisse0700, root-eigen; wiederhergestellte Tokens auf Gültigkeit
prüfen. Vor Freigabe die nativen CRM-Notizkennungen auf Wiederholbarkeit prüfen.

Das Releaseverzeichnis enthält das ursprüngliche Website-Backupskript in
`before/website-backup.py`. Bei Rücknahme zuerst den neuen Timer anhalten und
alle neuen privaten Daten gesichert erhalten. Die erweiterte Sicherung sollte
weiterlaufen, solange diese Daten vorhanden sind. Eine Code-Rücknahme erfolgt
über einen neuen geprüften Releaseplan; keine Kontakte oder Notizen entfernen.
Es gibt keine PostgreSQL-DDL und keine Vereinsdatenmigration. Die einzige
Einrichtung im ERP ist die idempotente Quelle `Meta Lead Ads`.
