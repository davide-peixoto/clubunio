# SV Sissach: Registrierung auf Stage — 08.12.2026

Nachtrag09.12.2026: Registrierung fuer aktuelle eindeutige Mitglieder/Eltern
und Rollenabgleich beim Login automatisch, inklusive technischer Leitung.
Kein Konto/Mail bei unbekannten Angaben; Admin/Office/Clubhaus manuell.
[Automatische Zuordnung und Grenzen](CLUBUNIO-AUTOMATIC-IDENTITY-STAGE-20261209.md).

Benutzerauftrag: Registrierung fuer SV Sissach auf Stage fuer einen eigenen
Prozesstest freigeben. DEV und PROD bleiben unveraendert.

## Korrigierter Mandant und Freigabe

Der Benutzer-Screenshot zeigte den Fehler der ersten Freigabe: Mandant `1`,
Slug `sv-sissach`, heisst inzwischen **SV Sissach(old)**. Der aktuelle Verein
ist Mandant `3`, Slug `sv-sissach-refresh`, Name **SV Sissach**. Die erste
Abnahme pruefte ausschliesslich den historischen Mandanten; die urspruenglichen
sechs HTTP200-Pruefungen waren deshalb kein Nachweis fuer den gewuenschten Verein.

Korrektur auf Stage:

- In `CLUBUNIO_MOBILE_IDENTITY_TENANT_SLUGS` und aktivem Konfigurationscache
  `sv-sissach` durch `sv-sissach-refresh` ersetzt. Mobile Stage Test bleibt
  erhalten. App-Auswahl enthaelt IDs2/3, historischen Mandanten1 ausgeschlossen.
- Vorhandene Einstellung110, Mandant3, `public.REGISTRATION_PUBLIC_ENABLED`:
  ausschliesslich `enabled=false` auf `true`. Verschluesselter Wert1 unveraendert.
- Kontoregistrierung und Mitgliedsanmeldung fuer Mandant3 aktiv. Andere
  Konfigurationswerte strukturell unveraendert; Stage-PHP-FPM neu geladen.
- Keine Quellcode-/Schemaaenderung und keine Migration von Antraegen, Konten
  oder Bestandsdaten zwischen Mandanten. Keine Umbenennung alter Mandanten.
- Passwortreset/E-Mail-Enrollment ueber lokale API weiter aus, Keycloak bleibt
  Kontoregistrierungs-/Loginweg; kein eingebettetes lokales Konto beim
  Mitgliedsantrag (`CreateAccount=false`). Keine allgemeine Versandfreigabe.

## Richtiger Testzugang und Abnahme

- App: **Stage**, Vereinsdialog schliessen und **Registrieren** erneut oeffnen;
  **SV Sissach** waehlen. **Neue Mitgliedschaft** ist fuer denselben Verein aktiv.
- Browser: [Aktueller SV Sissach auf Stage](https://stage.clubunio.com/join/sv-sissach-refresh).
- Native App-Benutzerpruefung `clubunio-stage`: Vereinsliste IDs2/3, alter Verein
  ausgeschlossen, Konto-/Mitgliedsanmeldung und Intake-Optionen fuer Mandant3
  verfuegbar. Keine Kontoanlage oder echte Provideranfrage.
- Elf echte HTTP-Pruefungen: je DE/EN Vereinsliste mit exaktem Namen/ID,
  Bootstrap, Optionen fuer Mandant3 und korrekt gebundenes Webformular HTTP200.
  Optionen fuer historischen Mandanten1 HTTP404. Leere Registrierungs- und
  Mitgliedsantrags-POSTs fuer Mandant3 erreichen erwartete Eingabevalidierung
  HTTP422; keine gueltige Anmeldung oder echte Nachricht erzeugt.
- PROD-ENV/-Konfigurationscache unveraendert; DEV nicht angefasst.
  Ende-zu-Ende-Benutzertest mit eigenen Eingaben bleibt offen.

[Aktueller Korrekturbeleg](evidence/stage-svs-registration-20261208/current-tenant-correction.json).
Der [erste Beleg](evidence/stage-svs-registration-20261208/release.json) bleibt
als historischer Nachweis der falschen Mandantenauswahl erhalten und ist keine
Abnahme des aktuellen SV Sissach. Vor jedem Push voller isolierter Gesamtlauf;
GitHub-Status danach kontrollieren, auch fuer Dokumentationsaenderungen.

## Fehler im vollstaendigen Pre-Push-Lauf

Der erste Gesamtlauf des Korrektur-Commits stoppte mit einem Fehler in
`DashboardAggregateTest`: Die isolierte SQLite-Fixture hatte nach dem separaten
Rechnungsabgleich noch keine `bexio_balances.remote_status`-Spalte. Fixture an
bestehendes Schema angepasst und positive Restbetraege fuer Remote-Entwurf,
Storno, bezahlt und teilbezahlt ergaenzt. Liste und Aggregat muessen die drei
geschlossenen Status ausschliessen und fuer teilbezahlt exakt den Restbetrag
zaehlen; bisherige Rundungs-/Mandantenfaelle bleiben erhalten. Gezielte Probe:
ein Test, fuenf Assertions bestanden. Keine Runtime-Aenderung auf Stage oder
PROD durch diese Testkorrektur. Danach erneut vollstaendiger isolierter Lauf.

## Rueckweg

Root-private Sicherung von Stage-ENV/Cache und Einstellung110:
`/root/clubunio-releases/stage-svs-current-registration-20261208/1796758175213402129/`.
Bei Bedarf ausschliesslich den eigenen Slugtausch in ENV/Cache zuruecknehmen
und Einstellung110 wieder deaktivieren; Stage-PHP-FPM neu laden. Die erste
Sicherung bleibt separat unter
`/root/clubunio-releases/stage-svs-registration-20261208/1796755250433318055/`. Vorher aktuelle
Konfiguration auf konkurrierende Aenderungen abgleichen. Keine Datenbank oder
gesamte veraltete Konfiguration zuruecksetzen; inzwischen erfasste Antraege
bleiben erhalten. Sicherungsdateien enthalten private Konfiguration und werden
nicht ins Repository uebernommen.
