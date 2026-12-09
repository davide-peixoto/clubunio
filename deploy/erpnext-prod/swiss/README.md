# Schweizer Erweiterung fuer ERPNext 16

Upstream: [ONFUSE Swiss Accounting Software](https://github.com/onfuseag/swiss_accounting_software),
Version 0.0.6, Commit `48b8a0864179c6a47b76390cc098633209f56a9f`.
`upstream.json` bindet das Archiv und jede Quelldatei. Lizenz gemaess
Upstream-LICENSE: GPL-3.0. Kein Vendor-Verzeichnis im ClubUnio-Repository.

## Bewusst manueller Funktionsumfang

Schweizer QR-Rechnungswerkzeuge, QR-Einstellungen, Steuerziffern und manuelle
CAMT-Dateikonvertierung. QR-PDFs entstehen lokal; keine externe Zahlungs-API.
Fehlende Adresse, Steuerdaten, Bankkonto und produktive Beleggestaltung
werden erst nach Bereitstellung der Firmenangaben eingerichtet. Bereits
vorhandene Gesellschaften und Geschaeftsdaten werden vollstaendig erhalten;
die Installation setzt keinen leeren Mandanten voraus.

`patch.py` entfernt saemtliche Addon-Dokumentereignisse und Zeitplaene.
Die drei Funktionen fuer automatischen Bankabgleich bzw. Payment-Entry-Erstellung
werfen vor jedem DB-Zugriff einen Berechtigungsfehler. Verwandte Einstellfelder
sind verborgen und schreibgeschuetzt; automatischer QR-Anhang ist standardmaessig
ausgeschaltet. Eine Aktivierung erfordert einen neuen geprueften Image-Release.
Der globale ERP-Scheduler bleibt pausiert, Mailversand stummgeschaltet.
Keine Zahlungsanbieter, automatische Fakturierung, Mahnlaeufe oder Zahlungen.

109 statische Addon-Texte liegen in DE/EN vor; Schluessel und Platzhalter werden
beim Build und nativ auf der Kopie geprueft. IDs/Freitexte werden nicht uebersetzt.
Die drei bisher festen CAMT-Fehlermeldungen verwenden nun Frappe-Uebersetzungen.

## Reproduzierbarer Build und Abnahme

1. Gepinntes Archiv in ein privates temporaeres `vendor/` entpacken.
2. Diese Policydateien als `policy/` daneben ablegen. Dockerfile aus diesem
   Ordner verwenden; `docker buildx build --load` baut auf dem fixierten
   offiziellen ERPNext-Image. Python-Abhaengigkeiten anschliessend gegen das
   Basisimage vergleichen. Kein Betriebssystem-/DB-Upgrade.
3. Native verschluesselte ERP-Sicherung erstellen. `test-copy.py` installiert
   auf einer daraus restaurierten Datenbank mit eigenem DB-Benutzer, Redis,
   Site-Volume und internem Docker-Netz. Produktionsvolumes werden nicht gemountet.
   Die bestehende ERP-MariaDB wird lediglich an dieses Testnetz angeschlossen;
   Zugriff erfolgt ausschliesslich mit dem auf die Kopie begrenzten Benutzer.
4. Installation, Wiederholungsmigration, Identitaets-/Fachdatenerhaltung,
   DE/EN, drei harte Zahlungssperren und A4-QR-PDFs pruefen. Synthetische QR-Daten
   werden ausschliesslich im Speicher erzeugt und nicht als Beleg gespeichert.
   36 Upstream-Tests laufen mit einem ergaenzten Uebersetzungs-Testmock; die
   Testkopie ergaenzt allein `frappe._ = lambda text: text`, keine Assertions.
   ERPNext erzeugt bei `migrate` zwei interne Rollenzuordnungen neu. Nur bei
   `Has Role` werden deshalb zufaellige Zeilen-ID sowie Erstell-/Aenderungszeit
   normalisiert; Eltern, Rollennamen, Reihenfolge und alle weiteren Felder
   muessen identisch bleiben. Benutzer, SSO und Fachdaten werden komplett verglichen.
5. `activate.py`, `validate.py`, `copy-proof.json`, `check-sso.py`, Policy und
   Buildmanifest im PROD-Releaseplan versiegeln. `inspect` und anschliessend
   `apply` gemaess dem verbindlichen SV-Sissach-Releasegate. Der Installer
   fordert dessen Ticket vor jeder Liveaenderung an.
6. Der Installer sichert vorher/nachher, setzt Wartungsmodus, stoppt Appdienste,
   installiert nativ und startet alle sieben Appdienste mit dem getesteten
   Image. MariaDB/Redis-Digests bleiben identisch. HTTPS und SSO-Konfiguration
   werden nach dem Start geprueft; danach Backup erneut isoliert restaurieren.

## Rueckweg und Betriebsgrenzen

Vorherbild des Image-Locks und Sicherungsmanifest liegen im privaten
Releaseverzeichnis. Bei Installationsfehler bleibt der Wartungsmodus aktiv;
keinen alten Appstand gegen ein teilweise migriertes Schema starten. Zuerst
Fehlerprotokoll pruefen, kontrolliert vorwaerts reparieren oder ausschliesslich
die dedizierte ERP-Site/ERP-Datenbank aus der Vorhersicherung restaurieren und
das alte Image-Lock wiederherstellen. Keine ClubUnio-/RunCloud-Datenbank anfassen.
Auch eine solche Produktivwiederherstellung braucht das Releasegate. Bei
fehlgeschlagenem `apply` bleibt dessen Importfreigabe gesperrt, bis Schema,
Runtime und Kopieprobe erneut bestaetigt sind. Keine Delta-Guards abschalten.

Native Backups enthalten die neuen Tabellen und Einstellungen; Custom-Image,
Policy und Buildmanifest fuer Disaster Recovery ebenfalls aufbewahren.
Der bestehende taegliche Sicherungstimer bleibt erhalten. Ein einmaliges
verschluesseltes Workstation-Exemplar ersetzt keine automatische Offsite-Sicherung.
Die persoenliche Keycloak-Anmeldung bleibt gesondert vom technischen HTTP-Test
durch den Benutzer zu bestaetigen.
