# KI-Menuebilder im Clubhaus (03.12.2026)

## Bedienung und Freigabe

Gespeicherte strukturierte Menuekarten bieten fuer menus.write die Aktion
«Menuebild mit KI erstellen». Gericht auswaehlen, optional Darstellung ergaenzen
und kostenpflichtigen Auftrag ausdruecklich bestaetigen. Ein einzelnes Bild
erscheint als private Vorschau mit Uebernehmen/Verwerfen. Uebernehmen aktualisiert
nur den Entwurf. Erst ein veroeffentlichter, gueltiger Signage-Snapshot stellt
das Bild ueber die oeffentliche Signage bereit; zurueckgezogene Bilder sind dort
nicht mehr abrufbar. Bestehende Menue-Revisionen bleiben erhalten.

Voraussetzung ist die bestehende Vereins-KI mit geprueftem Projekt,
Datenschutzfreigabe und Monatsbudget. Keine Zugangsdaten oder Freigaben werden
automatisch eingerichtet. DE/EN inklusive Kostenhinweis und Fehlertexten.

Read-only-Bestandspruefung SV Sissach: globale KI auf allen Instanzen verfuegbar,
Vereinsverbindung aber auf DEV/Stage/PROD deaktiviert, Datenschutzfreigabe und
Verifikation fehlen. DEV/PROD haben einen hinterlegten Schluessel, Stage nicht.
Keine Geheimnisse ausgegeben oder Konfiguration geaendert. Der Dialog verweist
bis zur regulaeren Vereins-KI-Freigabe auf deren Einrichtung; echte Bilder sind
deshalb noch nicht freigegeben. tools/inspect-clubhouse-menu-image-readiness.py
prueft ausschliesslich diese Statusflags und das Budget.

## Kosten, Datenschutz und Speicherung

Ein Auftrag reserviert USD2 im vorhandenen Vereinsbudget, maximal20 Auftraege
pro Monat fuer dieses Modell. Bekannte Tokenkosten werden konservativ verbucht;
bei unklarem Ergebnis bleibt die Reservierung bestehen. Keine automatische
Wiederholung. Gleiche Auftrags-ID loest keinen zweiten Provideraufruf aus.
Modell gpt-image-2.5-flare, ein PNG1024x1024, Qualitaet medium.

Nur Name/Beschreibung des gewaehlten Gerichts und die optionale Darstellungsangabe
gehen an den Bilddienst. Vorschauen liegen im privaten lokalen Storage unter
clubhouse-images/TENANT/UUID.png; Metadaten verschluesselt in bestehenden Settings.
Previewzugriff verlangt denselben Benutzer und aktuelle Menueberechtigung.
Uebernahme prueft Tenant, Menue und Revision erneut. Keine beliebigen Bildpfade
ueber Menueimport oder Editor. Verwerfen entfernt die unbenutzte Bilddatei.
Keine DDL: vorhandene tenant_ai_usage und Settings werden verwendet.

## Abnahme und Migrationsplan

- Lokal61 Tests/373 Assertions; DE/EN3079 Schluessel mit Platzhaltern geprueft.
- DEV:12 Dateien, Backup /root/clubhouse-signage-dev-1796335957141740605.
- Stage:13 Dateien, Backup /root/clubunio-releases/clubhouse-signage-stage-1796336011976953036.
- Je15 Signagechecks und11 Bildchecks, Transaktionsrollback und Dateibereinigung.
  Simulierter Provider, null kostenpflichtige Aufrufe; Menues/Settings erhalten.
- Demo-Menues und Sponsoren bleiben ausschliesslich DEV/Stage. Keine neuen
  Demo- oder Providerbilder werden mit diesem Release angelegt.
- PROD: ausstehend; verbindlicher Release-Gate mit frischer PROD-Kopie vor Deploy.

Quellstand10cf38ee; native Namespacenormalisierung clubora nach clubunio,
dreiseitiger Dateiabgleich und geschuetzte Konfigurationshashes vor Installation.
Rueckweg: exakte privaten Before-Dateien des jeweiligen Backups unter Erhaltung
von UID/GID/Mode/ACL wiederherstellen und Route-/Viewcache neu bauen; PROD nur
ueber erneut geprueften Release-Gate. Bereits akzeptierte Bilder/Metadaten vor
Code-Rollback separat pruefen, keine pauschale Datenloeschung.

API-Grundlagen: [Images API](https://developers.openai.com/api/reference/resources/images/methods/generate),
[Modell](https://developers.openai.com/api/docs/models/gpt-image-2.5-flare),
[Image generation](https://developers.openai.com/api/docs/guides/image-generation).
