# SV Sissach: Zielvertrag 162, 01.12.2026

Betreiberauftrag: Importblockade beheben und ausstehenden Delta-Lauf ausfuehren.
Richtung ausschliesslich PHPMaker PROD nach ClubUnio PROD, Mandant sv-sissach.

## Geprueftes Schema

Die Sicherung des letzten erfolgreichen Laufs vom 30.11. reproduziert den alten
157er-Vertrag exakt. Vergleich mit restaurierter aktueller PROD-Sicherung:
keine bestehenden Spalten oder Constraints entfernt oder geaendert.

Fuenf neue Migrationen: Bexio-Kontaktoperationen, Bexio-Rechnungsspiegel,
App-Modulfreigaben, App-Teilfreigaben und Vorstand-Klassifizierung. Neue Tabellen:
bexio_contact_operations, bexio_invoice_import_cursors, bexio_invoice_import_runs,
bexio_invoice_imports und mobile_module_releases. Neues natives Feld:
club_functions.is_board, NOT NULL DEFAULT false. Zusaetzliche Eindeutigkeit
sync_work_items(tenant_id,id) sichert native Bexio-Referenzen.

Diese Daten bleiben ausserhalb des Imports. Quellvertrag, Feldmapping,
Projektionsversion, Ziel-IDs und dauerhafte Feldbaseline bleiben unveraendert.
Keine PROD-DDL, kein Neuimport, keine Provideraktivierung oder Schluesseluebernahme.

History-Runtime: ausschliesslich ein neuer Schluessel Vorstand je DE/EN gegen die
vorher akzeptierten Dateien; Entfernen genau dieser Zeile reproduziert beide
alten Hashes. Keine bestehenden Texte geaendert. 3101 Sprachschluessel geprueft.
Alle anderen Runtimehashes unveraendert; keine App-/prod-/stage-Promotion.

## Abnahme und Betrieb

Private Akte: /root/clubunio-svs-production/reviews/20261201-schema.
Restaurierte Kopie: 3 Inserts, 162 Updates, 0 Konflikte; Wiederholung 0 Writes.
Vor/nach unveraendert: Bexio-Daten, Modulfreigaben, Vorstand-Kennzeichnung,
Teilflaechen, Dokumentvorlagen, lokale Trainingsaufteilungen, Konten und
Vereinszuordnungen sowie verschluesselte Einstellungen.

Erweiterter Rollback-Integrationstest prueft zusaetzlich synthetische Bexio-
Rechnungshistorie/Cursor, Chat-Pilot und lokale Vorstand-Klassifizierung.
Bestehende Elternnachweise, Kontosicherheit, Winterperiode, Clubhaus-/Logoutdaten,
unabhaengige Feldmutationen und Konfliktrollback bleiben Teil der Abnahme.
Negative Tests: Live ohne Permit, alter Zielvertrag und absichtlich veraenderte
Betragspraezision werden weiterhin abgelehnt.

Nach Freigabe des separaten Importerrelease: neuer Quellsnapshot, frische
PROD-Sicherung, Kopie mit Merge/Wiederholung, gebundener Permit, Rollback-Vorschau
und atomarer Live-Commit durch unveraenderten Produktionsrunner.
12-Stunden-Automation bleibt erhalten; unbekannte kuenftige Aenderungen stoppen.

## Rueckweg

Livefreigabe entfernen, vorherige Vertrags-/Release-/Runtime-Manifeste aus der
privaten Reviewakte wiederherstellen. Alter Vertrag bleibt gegen neues Schema
bewusst gesperrt. Keine Feldbaseline, Rechte oder Sicherheitsmarkierungen
zuruecksetzen. Sicherungen/Nachweise behalten, nur eigene Reviewkopien entfernen.
