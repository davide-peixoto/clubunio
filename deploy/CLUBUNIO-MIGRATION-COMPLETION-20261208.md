# Rechnungsempfaenger-Fallback und Altplanstatus

Betreiberfreigabe 08.12.2026: Wenn fuer einen offenen SV-Sissach-Migrationsfall
keine nutzbare Vertretung ermittelt werden kann, Rechnung an das Mitglied selbst.
Alle Instanzen, PROD zuerst auf frischer Kopie. Keine bestehenden kanonischen
Zuordnungen ersetzen. Fehlende Kontakt-/Geburtsdaten nicht erfinden; die normale
Zustellungsvalidierung bleibt bestehen. Keine Nachricht, Einladung oder Zahlung.

## Fachregel und Wiederholung

MigrationCompletionService bearbeitet nur aktive, nicht archivierte Mitglieder
mit bestehendem Reviewjournal, legacy-Auswahl und ohne nominierte Vertretung.
Nutzbare bestaetigte Vertreter bleiben unberuehrt. Noch anwendbare bestehende
Elternregeln stoppen den Fallback, statt vorhandene Elternbelege zu ignorieren.
Bei den verbleibenden Faellen werden ausschliesslich Empfaengermodus self,
Vertreter-ID null und erhoehte Empfaengerrevision mit Objektaudit gespeichert.
Das unveraenderliche Reviewjournal und alte Kontaktdaten bleiben erhalten.
HMAC-Vorschau bindet aktuelle Daten, Vertreterversionen, Datum und Berechtigung;
Mandanten-/Mitgliedersperren, Rechte am Transaktionsende und Wiederholung0Writes.
Neuanmeldungen behalten ihre bestehende Datenerfassung und Validierung.

## Trainingsplaene: keine erneute Migration

PROD hatte vor diesem Auftrag bereits34 native Trainingsplaene, alle privat
und archiviert,19 mit offener Qualitaetspruefung. Alle34 entsprechen den
Altplaninhalten und urspruenglichen Besitzern. Die historische Tabelle zeigt
weiter review und leere Rueckverweise: Ihre Unveraenderlichkeit ist beabsichtigt.
Die erste Diagnose hatte diese Rohwerte faelschlich als kaputten Uebernahmestatus
interpretiert; die native PROD-Oberflaeche beruecksichtigte den Gegenverweis schon.

Kanonisch ist training_plans.legacy_source_id. Das Modell verwendet diesen
eindeutigen, mandantengeprueften Gegenverweis auch fuer Status, Zielplan,
Besitzer und Team. Mehrdeutige/fremde Ziele oder widerspruechliche Rueckverweise
werden abgewiesen. Der automatische historische Uebernehmer schliesst bereits
vorhandene Ziele vor der Kandidatenplanung aus. Lokale UI-Filter beruecksichtigen
denselben Gegenverweis; bestehende native Filter und Archivlinks bleiben erhalten.
Keine neue Tabelle, kein Aufheben der History-Trigger, keine neue Zuordnung,
Freigabe oder Qualitaetsabnahme und keine Aenderung eines Trainingsinhalts.

## Auslieferung

tools/migration-completion-owner.py: genaue Dateipins, geschuetzte Konfiguration,
verschluesseltes frisches Vollbackup, echter Restore auf isolierter Kopie,
normaler PHP-Transport mit beschraenkter Kopierolle, echte Fachprobe und Wiederholung.
Saemtliche Tabellenhashes muessen nach QA-Rollback identisch sein. UNION ALL
wird nach Tabellennamen sortiert, damit parallele PostgreSQL-Ausgabe kein
falsches Ergebnis erzeugt. PHPUnit steht in der Produktivruntime nicht zur
Verfuegung; native Pruefungen verwenden echte Sammlungs-/Bedingungspruefungen.
Live-Apply ist an exakt die auf der Kopie geprueften Vorschauhashes gebunden.

DEV-PHP laeuft am Pi, seine PostgreSQL-Datenbank auf dem VPS. Die exakte private
Pi-Runtime wird neben einer isolierten DEV-DB-Kopie geprueft; der Pi-Apply verlangt
den dazu gebundenen Beleg. Stage/PROD haben jeweils eigene frische Kopien.
PROD-Apply ausschliesslich ueber den bestehenden Release-Gate und dessen Ticket;
Schema, Mapping und Feldbaseline bleiben unveraendert. Der 12-Stunden-Runner
wird nicht fuer eine Reparatur oder einen vorgeschalteten Liveimport gestartet.

Private Akte: /root/clubunio-releases/migration-completion-20261208 je Instanz.
## Erfolgreich angewandt und nachkontrolliert

| Ziel | Fallback auf Mitglied | Offene Mitgliederfaelle danach | Verifizierte vorhandene Altplaene |
| --- | ---: | ---: | ---: |
| DEV / SV Sissach4 |47|0|20|
| Stage / SV Sissach1 |44|0|0|
| Stage / SV Sissach Refresh3 |44|0|0|
| PROD / SV Sissach12 |39|0|34|

Alle Wiederholungen0Writes, alle drei HTTPS-/up-Pruefungen200. PROD zeigt ueber
das korrigierte Modell34 uebernommene und14 ausgeschlossene Altplaene, keinen
offenen Zuordnungsfall. Die34 sind weiterhin privat/archiviert. DEV besitzt
zusaetzlich10 bisher nicht zugeordnete Altplaene; diese sind keine verlorenen
Uebernahmen. Stage enthaelt keinen Altplanbestand. Keine Uebertragung oder
Auffrischung von Trainingsdaten zwischen Instanzen durch diesen Release.

Native Vollkopien: DEV358, Stage361, PROD362 Tabellen nach QA-Rollback exakt
unveraendert. Der PROD-Gate bestaetigt199 unveraenderte Migrationen,284 native
Erhaltungspruefungen, Delta0Inserts/0Updates/0Konflikte, Wiederholung0Writes,
keine ungepruefte Runtimeabweichung und keine offenen Cleanupdatenbanken.
Die Importer-Mapping-/Feldbaselineversion bleibt unveraendert; kein Live-Delta
als Teil dieses Releases. Trainingsevents/-zeiten und Platzaufteilungen bleiben
erhalten. Keine Vertreterrechte, Konten oder Providerjobs aktiviert.

Quellcommit dbb18c7173f9e5806ce3e41a6cb8fe078fd7407c. Release-ID
a83708f7f7ad4a4a8c8dd0e591c97bc0, Apply
apply-0e319be225694aa988a02a03e77a71f4. Privater Gate-Beleg unter
/root/clubunio-svs-production/release-checks/a83708f7f7ad4a4a8c8dd0e591c97bc0/apply-0e319be225694aa988a02a03e77a71f4/proof.json.
45 gezielte Offline-Tests/378Assertions und3092 DE/EN-Schluessel bestanden.
Vollstaendige isolierte Regression vor jedem Push und exakter neuer GitHub-
Commitstatus bleiben verbindlich; keine Befreiung fuer diesen Nachweiscommit.
