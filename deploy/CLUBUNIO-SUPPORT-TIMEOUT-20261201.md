# DEV: Support-Einstieg ohne Gateway-Timeout (01.12.2026)

Der Support-POST war erfolgreich; die folgende Vereinsseite lief beim Aufbau
von Navigation und Berechtigungen ins Timeout. FPM-Slowlog zeigte wiederholte
OwnerSupport-/Plattformpruefungen. Zusaetzlich pruefte der Menueeintrag fuer
Mannschaftsmaterial alle 423 Vereinszuordnungen mit jeweils frischem Konto
und Teamdatensatz.

## Korrektur und Rechte

OwnerSupportMiddleware legt nach vollstaendiger Validierung fuer GET einen
anfragegebundenen Nachweis ab. Identitaet, Zielverein und konkretes Kontextobjekt
muessen weiterhin passen. Keine globale oder sitzungsweite Rechte-Zwischenspeicherung.
Mutationen bleiben frisch autorisiert; Widerruf greift bei der naechsten Anfrage.
Der Nachweis wird im finally entfernt, Benutzerdiagnosen bleiben getrennt.
Die Materialnavigation stoppt bei der ersten zugaenglichen Mannschaft; Listen,
Datensatzaktionen und deren Berechtigungen bleiben unveraendert.

## Abnahme

- OwnerSupportTest + TeamMaterialTest: 24 Tests, 549 Assertions erfolgreich.
- Zusaetzliche Materialnavigation-Regression: 1 Test, 4 Assertions erfolgreich.
- 100 wiederholte Support-Menuepruefungen ohne weitere Datenbankabfrage;
  falscher Verein und Widerruf werden abgewiesen.
- Nativer HTTP-Kernel auf DEV mit synthetischem Actor, echtem SVS-Zielverein,
  Datenbanktransaktion und vollstaendigem Fixture-/Auditrollback: HTTP200,
  Supportheader und Banner. Prozesslokale synthetische Auth-Konfiguration,
  keine Aenderung der installierten Auth-Policy oder realen Benutzersitzungen.
- Nach erster Korrektur 44,214s; nach Materialnavigation 2,724s.
  Kontoabfragen 434 auf 12 reduziert, 423 einzelne Teamabfragen entfallen.
- Bestehende angemeldete Chrome-Sitzung: SV-Sissach-Dashboard und Mitgliederliste
  mit Owner-Supportbanner sichtbar. Zeitweilige Chrome-DNS-Fehler separat beobachtet.
- DE/EN-Katalogpruefung: 3076 Schluessel erfolgreich, keine neuen UI-Texte.

## Auslieferung und Rueckweg

Drei gepruefte Quellen auf DEV ersetzt: OwnerSupport.php,
OwnerSupportMiddleware.php und TeamMaterialResource.php. Vorherige native Quellen
vor Ersetzung gegen Git (Schema clubora -> clubunio) verglichen und unter
/root/clubunio-support-timeout-20261201/ gesichert. Rueckweg: diese drei Dateien
in ihre bisherigen app/ClubUnio/Services, Http bzw. Resources-Pfade zurueckkopieren,
PHP-FPM neu laden. Keine DDL-/Env-/Routen-/Auth-Konfigurationsaenderung.
Diagnostische FPM-Slowlog-Konfiguration nach Messung auf exakten Vorzustand
zurueckgesetzt. Stage und PROD unveraendert.
