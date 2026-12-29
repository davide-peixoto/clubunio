# Sicherheitsrelease ClubUnio vom 29.12.2026

DEV, Stage und PROD verwenden Livewire 4.4.14. Das behebt
[GHSA-cj62-77f8-5j8p](https://github.com/livewire/livewire/security/advisories/GHSA-cj62-77f8-5j8p).
Vorher war auf allen Instanzen 4.4.8 installiert. Materialrückgabe und
Filament-Tabellen verwenden WithPagination. Ein anonymer Zugriff auf eine
betroffene Komponente wurde weder nachgewiesen noch als Angriff getestet.

## Paketstand und Übernahme

Quellcommit `9647d1de91df834d7b5745ca74d707a6a7351edb` auf main.
Gegenüber dem bisherigen Lockfile wurden 89 Composer-Pakete aktualisiert
und symfony/polyfill-time ergänzt. Die Sicherheitskorrekturen erforderten
auch kompatible Minor-Updates. Unter anderem sind Laravel 12.78.0,
Filament 5.12.7, Sanctum 4.5.0 und Google Auth 1.56.1 installiert.
DEV enthält 139 Laufzeitpakete. Stage und PROD behalten zusätzlich
lbuchs/webauthn 2.2.0 aus dem bisherigen Paketstand, insgesamt jeweils 140.
Bei Folgeinstallationen auf dem VPS dieses Paket weiter berücksichtigen.

React und React DOM 19.2.9, Axios 1.23.0. Für die optionale Node-Abhängigkeit
von Fabric löst der Override auf jsdom 27.4.0 mit parse5 8.1.1 auf.
Bei einem Fabric-Update prüfen, ob der Override entfallen kann.
Die Vite-, React-, Filament- und Livewire-Dateien wurden neu bereitgestellt.
Die vorigen versionierten Browserdateien bleiben für offene Seiten erhalten.
Composer meldet keine offenen Patchstände, die Audits von Composer und npm
melden keine bekannten Sicherheitslücken für die geprüften Lockfiles.
Beide GitHub-Prüfungen des Quellcommits waren erfolgreich.
Keine Betriebssystem- oder separaten Dienstupdates in diesem Paket.

## Abnahme und Betrieb

- Vollständiger isolierter Pre-Push-Lauf mit 3’110 bestandenen Tests,
  165’607 Assertions und 1’297 vorgesehenen Opt-outs. 3’095 Sprachschlüssel DE/EN.
  Die Filament-Prüfungen kontrollieren das HTML-Attribut und den tatsächlichen
  Wechsel auf Seite drei und zurück sowie einen Callback ohne Sitzung und Cookie.
- Alle 75 Frontend-Tests bestanden. Der Rechnungsempfänger-Test berücksichtigt
  die [seit 03.12. geltende Altersregel](CLUBUNIO-BILLING-SELF-20261203.md)
  und prüft den Erhalt einer ausgewählten Vertretung. Keine geänderte Fachlogik.
- 93 KI- und Supporttests sowie acht synthetische Chrome-Prüfungen in Deutsch
  und Englisch bei 390 und 1’440 Pixeln erfolgreich. 14 Wrapper- und zwei
  Promotionstests bestanden. Keine echten Zahlungen oder Providertransaktionen.
- Je Instanz 18 native Prüfungen unter dem App-Konto, einschliesslich PostgreSQL
  im Lesemodus, Paketversionen, Sprachkatalogen, Routen und Pagination.
  /up 200 und /login 302. Livewire und React-Navigation intern und extern
  per HTTPS bzw. am lokalen Webserver mit Hashvergleich geprüft.
- Auf DEV konnte der ERP-Bereitstellungstimer nach der Installation vorübergehend
  zwei neue Cachedateien nicht lesen. Die bisherigen Eigentümer und Rechte
  für packages.php und routes-v7.php wurden wiederhergestellt. Laravel startet
  als admin und www-data. Der reguläre Timerlauf um 23:52 Uhr war erfolgreich.
  Bei Folgereleases beide Identitäten prüfen und
  private Paket- und Anwendungsrechte beim Cacheaufbau getrennt behandeln.

## Freigabe und Rückweg

Release `4c97ed95047a4835adaed691dc9194ef` über den ClubUnio-PROD-Wrapper.
Drei frische Wiederherstellungen mit je 377 geprüften Tabellen. Keine DDL,
keine geänderten Bestandstabellen und keine Abweichung bei 16 geschützten
Dateien. Aktivierung und neue Baseline bestätigt.

- `inspect-d8d072144b324f47a1aef5ce3eb2e012`
- `check-e855919d1c4f410ab1b0e99bbf2bb81b`
- `apply-ae6bf8acb6f649c18a7caa43bdc162ec`
- Schema SHA-256 `0a3f050c0c016c3a7078998f2489d3558c4869836abdc8b7b5201ee387b8e8ed`
- Plan SHA-256 `31dc4788b2733a725c27da88a93000f4e509aad7219761ef1f4dd8548e8e56b0`

Private Pakete unter `/root/clubunio-releases/patch-4c97ed95047a4835adaed691dc9194ef/`.
Nach erfolgreichem atomarem Tausch liegen die Vorversionen pro Umgebung
in candidate und die alten Cachedateien in cache-before. Vor einer Rücknahme
Iststand und Vorversionen mit manifest.json vergleichen. Neue versiegelte
Freigabe für PROD, alle 15 Pfade in umgekehrter Reihenfolge tauschen,
Cache und Dateirechte prüfen, PHP-FPM neu laden und HTTPS-Abnahme wiederholen.
Keine Daten zurücksetzen. Bei Rückkehr zu einem verwundbaren Stand Zugriff
bis zum erneuten Sicherheitsupdate beschränken.

## Protokollprüfung am 29.12.

Nginx einschliesslich Rotation und Laravel geprüft. Der verfügbare Webzeitraum
beginnt auf DEV am 15.12., auf Stage am 09.11. und auf PROD am 19.11.
Automatisierte Suchen nach Konfigurationen, Repository-Dateien und fremden
PHP-Skripten ergaben in der Stichprüfung keine 2xx-Treffer. Für die untersuchten
Livewire-Anfragen wurden auf Stage fünf 500er und auf PROD neun 500er sowie
zwei 502er gefunden, zuletzt am 17.12. Die 3’028 Stage-401-Antworten kamen
von einer Quelle. DEV zeigte im geprüften Zeitraum vor dem Patch keine
Livewire-Updates. Keine PHP-Dateien in den geprüften öffentlichen Uploadpfaden.
Kein bestätigter Missbrauch. Die Zugriffslogs enthalten keine vollständigen
Request-Bodies. Ein früherer Angriff lässt sich damit nicht ausschliessen.

SSH und Anmeldedienst zusätzlich über sieben Tage ausgewertet. Auf dem VPS
gab es viele fehlgeschlagene Passwortanmeldungen. Erfolgreiche SSH-Anmeldungen
nutzten ausschliesslich Schlüssel, ohne Überschneidung der Quelladressen mit
den Fehlversuchen. Keycloak protokollierte unter anderem unbekannte Nutzer,
ungültige Anmeldedaten und abgelaufene Codes. Fehlversuche weiter beobachten.
Keine Schlüsselrotation auf Basis dieses Befunds allein.

## Separate Dienste und Wartung

ERPNext, Frappe, Wiki, Keycloak, LibreChat, MongoDB und Ollama wurden
auf Erreichbarkeit bzw. Funktion geprüft. Die Dienste sind getrennt vom
Laravel-Paket zu aktualisieren. App-spezifische Images, Schweizer Erweiterungen,
Datenbanksicherungen und Anmeldeflüsse vor einem Wechsel prüfen.

| Dienst | Festgestellter Stand | Vergleichsstand am 29.12. |
| --- | --- | --- |
| Keycloak VPS und Pi-Pilot | 26.8.2 | [26.8.4 mit Sicherheitskorrekturen](https://github.com/keycloak/keycloak/releases/tag/26.8.4) |
| ERPNext DEV und Pilot/Stage/PROD | 16.55.0 und 16.62.0 | [16.64.1](https://github.com/frappe/erpnext/releases/tag/v16.64.1) |
| Frappe | 16.56.0 und 16.62.1 | [16.68.0](https://github.com/frappe/frappe/releases/tag/v16.68.0) |
| Wiki | 3.7.0 | [3.7.0](https://github.com/frappe/wiki/releases/tag/v3.7.0) |
| Redis ERP PROD | 8.6.8 | [8.6.10 mit Sicherheitskorrekturen](https://github.com/redis/redis/releases/tag/8.6.10) |
| MariaDB ERP PROD | 11.8.10 | [11.8.10](https://github.com/MariaDB/server/releases) |
| LibreChat DEV | 0.8.7 | [0.8.9](https://github.com/LibreChat-AI/LibreChat/releases/tag/v0.8.9) |
| Ollama DEV | 0.34.4 | [0.40.26](https://github.com/ollama/ollama/releases/tag/v0.40.26) |
| MongoDB KI DEV | 8.0.20 | [8.0.40](https://www.mongodb.com/docs/manual/release-notes/8.0/) |
| n8n auf dem Pi | 2.31.6 | [2.50.21 innerhalb der 2er-Linie](https://github.com/n8n-io/n8n/releases) |

Der PROD-Abruf der OpenAI-Kosten war bereits vor dem Patch fehlgeschlagen.
Timer aktiv, Ursache separat zu klären. Die ERP-Piloten auf Stage zeigten
Anmeldefehler. Die geprüften Frappe-Pings lieferten jeweils 200 und pong.
Eine erfolgreiche fachliche Anmeldung ist damit nicht nachgewiesen.

Hostwartung einmalig für 30.12.2026 um 03:00 Uhr Europe/Zurich geplant.
Zuerst Pi, danach VPS mit lokaler Lissabonner Zeit. Vor dem Neustart die
laufenden Dienste und Container erfassen. Auf dem Pi hatten 18 laufende
Container keine automatische Wiederanlaufrichtlinie. Nachher Vergleich mit dem Ausgangsstand und Funktionsprüfung. Das Ergebnis der Wartung steht separat aus.
