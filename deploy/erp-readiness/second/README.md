# Zweite ERPNext-Site auf ClubUnio Stage

## Abnahme vom 25.12.2026

FC Auenblick Stage (264) war bereits als eigenständiger Testverein über das
Stage-Onboarding eingerichtet. Die separate Site besitzt ihre eigene Firma,
eigene synthetische Testbelege, Datenbank, Redis-Instanz, Volumes, App- und
Webprozesse und eine eigene OIDC-Bindung. Der technische Auftrag stand bei
Schritt 5, Revision 4. Die fachlichen Bestätigungen und der Anbieterwechsel
bleiben aus. Für die unabhängige Abnahme wurden keine Daten aus 253 kopiert.
Eine parallele Onboarding-Arbeit hat die öffentliche Stage-Adresse während
der Prüfung angeschlossen. Dieses Paket ändert weder Tunnel noch Realm.

- `public264.py` prüfte mit regulärer TLS-Validierung TLS 1.3, Start 302,
  anschliessend 303 an den eigenen OIDC-Client mit S256 und Callback auf
  erp-264-stage.clubunio.com. Ohne Anmeldung antworteten Desk, Einrichtung,
  Company-API, Theme-Datei und Callback ohne Zustand mit 403. Das Skript
  folgt der Anmeldung nicht. Ein persönlicher MFA-Durchlauf ist offen.
- `isolation.py` prüft getrennte Netze und Volumes der Web-, Redis- und
  Datenbankcontainer. Die Gateways nutzen für den öffentlichen Eingang ein
  gemeinsames Tunnelnetz. Je Site prüft ein synthetischer ERP-Admin im
  Rollback den eigenen und fremden Firmenzugriff sowie einen falschen Host
  und eine fremde OIDC-Identität. Die REST-v1-Funktionen werden direkt in
  Frappe mit echten Daten aufgerufen. Zu den positiven und negativen
  Listenproben gehören Ausgangs- und Eingangsrechnungen sowie Buchungssätze
  auf 253 und Zahlungen auf 264. In 253 war keine Zahlung vorhanden.
  Der 264-Client erhielt über HTTPS bei einem unberechtigten synthetischen
  Subject 403 und mit der eigenen Bindung am 253-Endpunkt 401. Es verlassen
  keine Beleginhalte die Container.
- `theme264.py` prüfte alle fünf statischen Dateien bytegenau über den
  internen Frontdoor-Server. Die Site verwendet CSS v5 und das blaue
  ClubUnio-Favicon. Der DE-Abgleich fand bei 577 Menü-, Arbeitsbereichs-
  und Berichtstexten und 4055 sichtbaren Feldkombinationen keine weiteren
  fehlenden Schlüssel. 127 DE-Einträge und englischer Fallback geprüft.
- `cu264-access.timer` ist auf dem Stage-Pi aktiv. Der erste Abgleich
  bestätigte einen gesperrten Zugriff, die Wiederholung blieb ohne Änderung.
  Während der parallelen Einrichtung wechselte die Zuweisung vorübergehend
  auf office (ERP-Zustand lazy) und wieder auf none (Version 7, ERP und
  Keycloak disabled). Die parallele Einrichtung aktivierte danach office
  erneut. Bei Version 10 waren ERP und Keycloak aktiv. Ein Benutzer hatte
  ausschliesslich CU264 Read Only. Die Rechteprüfung für beide Rechnungsarten,
  Kunden, Lieferanten, Adressen und Kontakte verweigerte Erstellen und
  Schreiben. `reconcile_probe.py` prüfte die Bereitstellung erst
  beim Login, Vertrieb und Einkauf zusammen, Wiederholung, Entzug und
  erneuten Lauf in einer zurückgerollten Transaktion. Die Rollen des
  bestehenden ClubUnio-Kontos wurden von diesen Proben nie geschrieben.

## Schutz vor erneuter Provisionierung

Ein paralleler Provisionierungslauf hatte dem früheren Office-Profil
Schreibrechte für sechs Dokumentarten zurückgegeben. Gleichzeitig waren
die Web-Hooks im gemeinsam genutzten Cache des Operators und des Webdienstes
zeitweise nicht geladen. Der SSO-Einstieg antwortete in dieser Phase mit
HTTP 500. Nach Cache-Neuaufbau, Hookprüfung und der folgenden Korrektur
bestanden interne und öffentliche Proben erneut.

- Die Web-App verwendet die eigenständige Rolle CU264 Read Only. Die
  bisherige Rolle bleibt ausschliesslich für die Migration zugelassen.
- `operator_guard.py` korrigiert die generierte Konfiguration in
  `operator/compose.yaml`, die frühere Berechtigungsvorlage in
  `operator/permissions.py` und die Erzeugung in `prepare.py` des
  264-Pi-Verzeichnisses. Der Zusatz zu `prepare.py` ist im Skript als
  NEW_WRITE reproduzierbar hinterlegt. Die gleiche Änderung wurde im
  lokalen noch nicht vollständig versionierten Onboarding-Stand angebracht.
  Den gemeinsamen Grundbestand des anderen Vereins nicht bearbeiten.
- `cache_probe.py` startete den echten 264-Operator ohne Aufruf der
  Provisionierung. Seine Cache- und Queue-Verbindungen nutzten Redis 14
  und 15, der Webdienst davor und danach 0 und 1. Ein synthetischer
  Schlüssel mit 120 Sekunden Lebensdauer blieb getrennt. Der isolierte
  Operator verwendete seinen eigenen Test-Hook. Der öffentliche Webdienst
  behielt OIDC, die beiden Rollen-Hooks und den geschützten Lesemodus.
  Das ist eine Trennung der Cache-Schlüsselräume im selben Testverein.
  Die zwei unterschiedlichen Vereine nutzen separate Redis-Container.
- Nach jeder neuen Generierung zuerst den Rechteabgleich des Rollenpakets
  und `operator_guard.py` auf der Site prüfen. Vor erneutem Operatorlauf
  die Cache-Trennung sicherstellen. Laufende Aufträge über die bestehende
  Stage-Sperre und Containerprüfung schützen. Bei Fehlern den Zugang bis
  zur erneuten Abnahme sperren.

## Installation und Reihenfolge

Nur für die vorhandene 264-Site und den bekannten Hashstand des öffentlich
konfigurierten Stage-Pakets. Neue Sites benötigen eigene Bindungen. Die
Onboarding-Anwendung, der bestehende 264-Keycloak-Client, die jeweilige
Stage-Bindung und die beiden Endpunkte authorize und access-sync müssen
bestehen. Das frühere Onboarding kann beim Neuerzeugen des öffentlichen
Pakets die generierten Hooks überschreiben. Vor erneuter Freigabe stets
den Abgleich der Hooks, Rechte und anonymen Sperren wiederholen.

1. Auf der lokalen Arbeitsstation `py -3 -B deploy/erp-readiness/second/render.py`
   ausführen und die UTF-8-Ausgabe per SSH an den Bench-Interpreter der
   Site leiten. Das erzeugt nur den Grundbestand der Rollen und DE-Texte.
2. `apply264.py` auf dem Pi als Eigentümer im Arbeitsverzeichnis
   `/opt/clubunio-erp-stage-264` per Python 3 mit Standardeingabe ausführen.
   Es prüft die ursprünglichen Prüfsummen, sichert drei Dateien in
   `before-readiness-264`, aktualisiert SSO und Hooks, leert den Cache
   und lädt nur den Gunicorn-Master der Site per HUP neu.
3. Die ergänzenden Rollenbegrenzungen aus dem Schwesterordner `roles`
   einschliesslich der Einschränkungen der ursprünglichen Office-Rolle
   installieren und prüfen. Vor dieser Prüfung keine Benutzer freischalten.
   Nach den ergänzenden Web-Hooks und dem Leserechte-Upgrade
   `operator_guard.py --apply` als admin mit Python 3 im Stammverzeichnis
   des Pi-Piloten 264 ausführen. Es prüft die Basis-Prüfsummen und sichert
   die Ausgangsdateien in `before-operator-guard-264`. Den erneuten Lauf
   ohne `--apply` sowie `cache_probe.py` im selben Arbeitsverzeichnis prüfen.
4. Lokal `py -3 -B deploy/erp-readiness/second/theme264.py` ausführen.
   Assets werden bei unverändertem Inhalt wiederverwendet. Unbekannte
   vorhandene CSS- oder Favicon-Konfigurationen stoppen den Vorgang.
5. `access264.py` im Pi-Verzeichnis `public-app` dieser Site mit Modus 0600
   für den bestehenden Eigentümer installieren. Der Dienst nutzt nur den
   eigenen geschützten Bindungsvertrag des Containers. Die zwei Unit-Dateien
   auf dem Pi als root mit Modus 0644 unter `/etc/systemd/system` installieren.
   Nach `systemctl daemon-reload` zuerst `systemctl start cu264-access.service`
   und das Ergebnis kontrollieren. Anschliessend
   `systemctl enable --now cu264-access.timer`. Die Routine prüft alle
   60 Sekunden, ob sich aktivierte Zuordnungen geändert haben, und erzeugt
   keine Benutzer vor deren erstem Login. Die SSO-Prüfung pro Anfrage bleibt
   unabhängig vom Timer.
6. Die beiden Skripte `render.py` (dessen Ausgabe) und `reconcile_probe.py`
   verwenden auf dem Pi jeweils folgenden Zielprozess. `isolation.py` wird
   dagegen auf dem Pi selbst als admin über `python3 -B -` ausgeführt.
   `public264.py` läuft lokal mit aktivierter Zertifikatsprüfung.

```sh
sudo docker exec -i -w /home/frappe/frappe-bench/sites clubunio-erp-stage-264-web-1 /home/frappe/frappe-bench/env/bin/python -B -
```

## Rückbau

Zuerst den Einstieg in die betroffene Stage-Site sperren, offene Sitzungen
beenden, Zugriffsrechte entziehen und den letzten Abgleich nachweisen. Nur
den 264-Timer deaktivieren und einen laufenden Dienst zu Ende laufen lassen.
Anschliessend die Erweiterungen des Rollenpakets in umgekehrter Reihenfolge
zurücknehmen. Die drei Dateien aus der 264-Sicherung nur bei geprüftem
Stand ohne spätere Änderungen wiederherstellen. Den Cache leeren und nur
den betroffenen Webworker neu laden. Die zuvor leeren Einstellungen für CSS
und Favicon zurücksetzen. Die geschützten Bindungsverträge, Geschäftsdaten
und Sicherungen bleiben erhalten. Ältere Hooks dürfen vor erneuter
Isolationsprüfung nicht öffentlich freigeschaltet werden.
