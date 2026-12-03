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

Ausgangsstand vor der anschliessenden Freigabe: globale KI auf allen Instanzen verfuegbar,
Vereinsverbindung aber auf DEV/Stage/PROD deaktiviert, Datenschutzfreigabe und
Verifikation fehlen. DEV/PROD haben einen hinterlegten Schluessel, Stage nicht.
Keine Geheimnisse ausgegeben oder Konfiguration geaendert. Der Dialog verweist
bis zur regulaeren Vereins-KI-Freigabe auf deren Einrichtung; echte Bilder sind
deshalb noch nicht freigegeben. tools/inspect-clubhouse-menu-image-readiness.py
prueft ausschliesslich diese Statusflags und das Budget.

04.12.2026: Vereins-KI SV Sissach inzwischen auf DEV/Stage/PROD verifiziert,
Datenschutz bestaetigt und aktiviert. Auf ausdruecklichen Benutzerwunsch nutzen
alle dasselbe PROD-Projekt/denselben Key; USD30 Budget je Instanz erhalten.
Echte Verbindungspruefungen HTTP200 inkl. Bildmodell, keine bezahlten Testbilder.
[Aktivierungsbeleg und Migrationsplan](CLUBUNIO-SVS-AI-ACTIVATION-20261203.md).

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
- PROD:13 Dateien, Backup /root/clubunio-releases/clubhouse-signage-prod-1796336511778132373.
  Ebenfalls26 native Checks, null kostenpflichtige Aufrufe. Dateien und geschuetzte
  Konfiguration exakt nachgeprueft, oeffentlicher Screen DE/EN HTTP200.
- PROD-Gate aktiviert: Release addaee57422043d0b94e518de52ac269,
  inspect-310f2411e8844d15b9080f50dedb9a57 und apply-f2064771511f47d6ab2f38ad8a9ff635
  unter /root/clubunio-svs-production/release-checks/RELEASE/.
  Schema cc94b736fe23b479877d76b512a90ed9f9a01d9f188c32736aa78380b79ac6dc
  unveraendert,268 Erhaltungschecks, Wiederholung0Writes, keine Live-Importwrites,
  keine Runtime-Baselineabweichung. Planhash
  31897e0421495b1f255d50cca87bc60ba3d756fd0103facd2c324deb9e222213.
  Quelle vom03.12.2026 21:38:32UTC, Apply abgeschlossen22:21:51UTC.
  Kopie-Delta3 Inserts/98 Updates,0 Konflikte; ausschliesslich auf der Kopie.
  PROD weiterhin0 Menues/Sponsoren/ Demo-Foto; Stage3 Karten/20 Artikel/4 Logos.

Paketpins: DEV2c665ad5105aa176b6c15aef35610356ce756b2cd42a25a7d3bcb55800499bcd,
Stage082cd38c9b626ed8191150c0a8010c874f19330b417821120fed364cdf79200d,
PROD3ebc1808bd7b97a3d81d4d417b692a04dcdabdbba75fe2499b8036a8ef664fc7.

Quellstand10cf38ee; native Namespacenormalisierung clubora nach clubunio,
dreiseitiger Dateiabgleich und geschuetzte Konfigurationshashes vor Installation.
Rueckweg: exakte privaten Before-Dateien des jeweiligen Backups unter Erhaltung
von UID/GID/Mode/ACL wiederherstellen und Route-/Viewcache neu bauen; PROD nur
ueber erneut geprueften Release-Gate. Bereits akzeptierte Bilder/Metadaten vor
Code-Rollback separat pruefen, keine pauschale Datenloeschung.

API-Grundlagen: [Images API](https://developers.openai.com/api/reference/resources/images/methods/generate),
[Modell](https://developers.openai.com/api/docs/models/gpt-image-2.5-flare),
[Image generation](https://developers.openai.com/api/docs/guides/image-generation).
