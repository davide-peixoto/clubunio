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
Auslieferungs- und Nachkontrollbeleg wird nach erfolgreichem Apply ergaenzt.
