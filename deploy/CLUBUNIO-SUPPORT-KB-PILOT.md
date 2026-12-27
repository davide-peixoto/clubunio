# ERPNext Support und Knowledge Base auf DEV und Stage

26.12.2026 · [Plan und Abnahme](CLUBUNIO-PLATTFORM-VEREINE-PLAN.md) · [Roadmap](CLUBUNIO-ROADMAP.md) · [Bisherige Anbindung](CLUBUNIO-OWNER-ERPNEXT-PI-20261204.md)

**Stand nach diesem ersten Schritt** · [Fallrechte, Kundenbindung, Dashboard, SLA und Keycloak-Zugriff](CLUBUNIO-SUPPORT-KB-ACCESS-20261226.md).
Für den aktuellen Wiki-Bestand gilt die [Redaktionsprüfung](owner-support-pilot/editor/README.md). Die folgenden
Rollen und Prüfschritte beschreiben die ursprüngliche Einrichtung.

## Was der erste Schritt bereitgestellt hat

Unter [DEV → Plattform → Support](https://dev.clubunio.ch/platform/support?tab=knowledge) und
[Stage → Plattform → Support](https://stage.clubunio.com/platform/support?tab=knowledge) liegen je
zwei unveröffentlichte Plattformartikel. Die Redaktion findet «Eine Vereinsanfrage
in ERPNext beantworten» und «Reply to a club request in ERPNext». Die Anleitung
für Vereinsadministratoren zur Eskalation bleibt als DE/EN-Vorlage im Pilot.
Es wurde kein Verein als Empfänger vorausgewählt. Die öffentliche Hilfe bleibt gleich.

In der bestehenden Betreiber-Site `erp-dev.clubunio.com` stehen beim Issue die
[Kategorien CU-S01 bis CU-S13 und Prioritäten CU-P1 bis CU-P4](owner-support-pilot/support.py)
zur manuellen Auswahl bereit. Die drei bisherigen Prioritäten bleiben erhalten.
Issue Type zeigt im Linkfeld den technischen Schlüssel. Die Beschreibung führt
beide Sprachen. Für alle 17 Werte liegen DE/EN-Übersetzungen vor. Die native
Übersetzung von CU-P1 und CU-S01-SUPPORT wurde in beiden Sprachen geprüft.
Automatische Zuweisung, SLA und Versand bleiben aus.

Vier [DE/EN-Antwortvorlagen](owner-support-pilot/replies.json) liegen zur
redaktionellen Prüfung vor. Für Eingang, Rückfrage, Zwischenstand oder Lösung
alle Platzhalter vor einer manuellen Verwendung ersetzen und die nächste
Rückmeldung individuell festlegen. Die Vorlagen sind noch nicht in ERPNext
eingespielt. Eine Empfangsbestätigung gilt nicht als fachliche Erstreaktion.

**Zugriff vor dem ersten betreuten Fall klären.** Die aktive benutzerdefinierte
Issue-Berechtigung enthält nur die technische Schnittstellenrolle. Kein aktives
persönliches Systemkonto ausser Administrator hat Schreibzugriff auf Issues.
Die Schnittstelle darf keine Antworten veröffentlichen. Vor dem Funktionstest
eine eigene Bearbeiterrolle mit Zugriff auf die zugewiesenen Fälle und eine
separate Freigaberolle für «ClubUnio Support Reply» auf einer isolierten Probe
abnehmen. Keine pauschale Vergabe von System Manager. Die persönlichen Konten,
bestehende Rechte und die Trennung der API-Konten bleiben unverändert.

## Ausführung und Nachweis

Beide Timer waren aktiv. Vor und nach der Einrichtung waren je vier lesende HTTPS-Prüfungen mit der tatsächlichen
App-Identität für Customer, Issue, Comment und freigegebene Antwort erfolgreich.
DEV und Stage verwenden verschiedene Namensräume und dieselbe Betreiber-Site
mit ERPNext 16.55.0, Frappe 16.56.0 und ERPNextSwiss 1.34.1. Die drei
Verknüpfungstabellen waren je Instanz leer. Keine Testkunden, Issues,
Vereinsdaten, Finanzbelege oder Nachrichten angelegt. PROD blieb unberührt.

Beide Health-Endpunkte antworteten mit HTTP 200. Ohne Anmeldung leiteten
beide Redaktionsseiten mit HTTP 302 weiter und gaben keine Entwurfstitel aus.
Der Offline-Test mit zwei synthetischen Vereinen prüft zusätzlich für alle vier
Sprachvarianten die Sicht von Gästen, Mitgliedern, Geschäftsstelle und Plattform
vor und nach simulierter Freigabe. Der gezielte Supportlauf bestand mit
79 Tests und 7’266 Assertions. Fünf bestehende Opt-in-Tests blieben offline
ausgeschaltet. Vier weitere Python-Tests prüfen das ERP-Katalogverfahren.

Vor dem Katalogimport wurde der [Pi-Sicherungsablauf](owner-support-test/pi-backup.py)
ausgeführt und die authentifizierte Entschlüsselung geprüft. Root-privater
Arbeitsordner auf dem Pi ist `/root/clubunio-releases/owner-kb-20261226/`.
Die lokale Sicherung ersetzt keinen Offsite- oder Wiederherstellungstest.

| Ziel | Probe mit Rollback | Einrichtung | Erneute Prüfung |
| --- | --- | --- | --- |
| Betreiber-ERP | 51 Einträge angelegt, zweiter Lauf ohne Ergänzung, nach Rücknahme wieder 51 offen | 13 Typen, 4 Prioritäten, 34 Übersetzungen | 0 fehlend, 0 weitere Schreibvorgänge |
| ClubUnio DEV | 2 Entwürfe, nach Rücknahme wieder 2 offen | 2 Plattformartikel | 8 Sichtprüfungen bestanden, 0 fehlend |
| ClubUnio Stage | 2 Entwürfe, nach Rücknahme wieder 2 offen | 2 Plattformartikel | 8 Sichtprüfungen bestanden, 0 fehlend |

Der [Runner](owner-support-pilot/pilot.py) nimmt nur `owner`, `dev` oder `stage`
und je einen Modus `check`, `rehearse`, `apply`, `verify` entgegen.
Für eine Bestandsprüfung aus dem Projektordner genügt beispielsweise
`python -B deploy/owner-support-pilot/pilot.py stage verify`.
Vor einer Wiederholung die Betreiber-Site sichern, zuerst die Vorprüfung und
Rücknahmeprobe ausführen und erst nach Vergleich den jeweiligen Apply-Lauf
starten. Die native Datenbank verwendet `clubunio.support_articles`, das
Offline-Modell `clubora.support_articles`. Der Import prüft Ziel, Titel,
Sprache, Inhalt und Sichtbarkeit. Bei einem geänderten gleichnamigen Eintrag
bricht er ab. Nach redaktionellen Änderungen keine erneute automatische
Übernahme ohne Vergleich, da der Artikelbestand keine externe Schlüsselspalte hat.

## Private Wiki-Probe auf dem Pi

Die [Compose-Konfiguration](owner-support-pilot/wiki-compose.yaml) verwendet
eine separate MariaDB, Redis und ein isoliertes Netz. Der Webprozess lauscht
im Container nur auf Loopback. Es existiert kein Host-Port, kein öffentlicher
DNS-Eintrag und kein Anschluss an den ERP- oder ClubUnio-Datenbestand.
Die logischen Wiki-Ziele heissen `kb-dev.clubunio.invalid` und
`kb-stage.clubunio.invalid`. Sie haben eigene Site-Verzeichnisse, Administrator-
Zugänge und Datenbanken, teilen jedoch das interne Testnetz und den Wiki-Prozess.
Anmeldung über Keycloak und der Redaktionszugang für persönliche Konten stehen aus.

**Ergebnis auf beiden Sites.** In `cu-platform` und `cu-club` liegen jeweils die
deutsche und englische Fassung der betreffenden Anleitung. Die zwei Bereiche
sind unveröffentlicht und auf Wiki Manager sowie die systemweiten Administratoren
beschränkt. Jede Site hat vier Seiten mit eigenständigen IDs. Der zweite Import
lieferte denselben Bestand. Beide Bereiche haben eine Hauptrevision.
Die Rollenprüfung verweigerte Gast und temporärem Fremdkonto Lesen und Schreiben.
Je Site war der interne Ping erfolgreich. Die vier anonymen API-Aufrufe ergaben
HTTP 403 und die vier Seitenaufrufe HTTP 404. Kein Testkonto blieb zurück,
keine E-Mail wurde eingereiht. Die Artikel sind Testfassungen ohne Kundendaten.
Für das einmalige Schema-Setup der isolierten Pilotdatenbank wurde
`innodb_flush_log_at_trx_commit` temporär von 1 auf 2 und vor dem Stage-Artikelimport
nachweislich wieder auf 1 gesetzt. Die ERP-Datenbank war davon unabhängig.

Vor einem redaktionellen Regelbetrieb sind das Wiederherstellen des Wiki-Bestands,
die Prüfung persönlicher Rollen im Browser, getrennte Freigaben und der
Abgleich mit den ClubUnio-Entwürfen noch nachzuweisen.

### Betrieb und Wiederholung

1. Auf dem Pi im privaten Arbeitsordner ausschliesslich die [Build-Datei](owner-support-pilot/Wiki.Dockerfile)
   über die Standardeingabe an Docker übergeben. Kein Verzeichnis mit Schlüsseln
   als Build-Kontext verwenden. Basis ist das lokale ARM64-Image
   `clubunio-erp-dev:v16` (ID beginnt mit `21f0bb2bae99`), dazu
   [Frappe Wiki 3.7.0](https://github.com/frappe/wiki/tree/4ddc7dc06fcc4585eb293f5d3a5932abe43ab35c).
   Der erste Build benötigte die Socket.IO-Portangabe für Vite und mehr
   Node-Arbeitsspeicher. Der erfolgreiche Durchlauf verwendete die bereits
   installierten Abhängigkeiten aus dem isolierten Zwischenschritt, 3’600 MiB
   Containerlimit und 2’752 MiB für den JavaScript-Heap. Zielimage ist
   `clubunio-kb-pilot:4ddc7dc` (lokale ID beginnt mit `7b5f71a2863b`).
2. Compose-Datei, [Initialisierung](owner-support-pilot/wiki-init.py),
   [Artikelprüfung](owner-support-pilot/wiki-content.py) und
   [Artikel](owner-support-pilot/articles.json) im privaten Ordner ablegen.
   Nur bei einer neuen Installation eine zufällige `db.key` root-privat anlegen.
   Bestehende Schlüssel nie überschreiben. `docker compose -f wiki-compose.yaml up -d --pull never`
   startet ausschliesslich diesen Pilot. Keine produktiven Volumes verbinden.
3. `python3 wiki-init.py init` erstellt die beiden neuen Sites bei fehlendem
   Site-Verzeichnis. Bei unvollständiger Installation zuerst das private
   Fehlerprotokoll prüfen. Keine bestehende Site erzwingen oder zurücksetzen.
4. `python3 wiki-init.py seed --only dev` und danach
   `python3 wiki-init.py verify --only dev` verwenden. Erst nach Erfolg für
   `stage` wiederholen. Die Prüfung legt ein vorübergehendes Testkonto in
   einer zurückgerollten Transaktion an. Die Vorlage für die Vereinsredaktion
   bleibt ebenso geschützt wie das interne Handbuch. Abweichende Seiteninhalte
   führen zum Abbruch. Es gibt keinen automatischen Rückschreibweg.

## Rückweg und nächste Abnahme

Der Import ändert keine App-Dateien oder Standards. Bei Abbruch innerhalb der
Transaktion die neuen Einträge zurückrollen. Nach Commit die Lookup-Werte für
bestehende Verweise erhalten und ihre Auswahl einstellen. Unveröffentlichte
Entwürfe intern lassen. Keine fremden Inhalte überschreiben, keine Tabellen
zurücksetzen. Bei Problemen mit dem Wiki den isolierten Compose-Stack stoppen
und seine Volumes behalten. ClubUnio benutzt weiterhin die bisherige Hilfe.

Noch offen sind persönliche Rollen, je ein synthetischer Fall von der Eskalation
bis zur einmalig zugestellten Antwort, Freigabe und Widerruf in zwei Vereinen,
Zeitmessung, Dashboard und der Übertragungsweg vom Wiki zur ClubUnio-Hilfe.
Die Auslieferung an Web, App oder KI erfordert eine eigene Abnahme.
