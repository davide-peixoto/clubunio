# SV Sissach: Registrierung auf Stage — 08.12.2026

Benutzerauftrag: Registrierung fuer SV Sissach auf Stage fuer einen eigenen
Prozesstest freigeben. DEV und PROD bleiben unveraendert.

## Ausgangslage und Aenderung

Auf Stage ist SV Sissach der Mandant `1`, Slug `sv-sissach`. Das oeffentliche
Webformular und die getrennte App-Kontoregistrierung waren bereits aktiv.
Die App-Mitgliedsanmeldung war durch den historischen Filter
`registration_only_tenant_slugs = [sv-sissach]` gesperrt.

Nur `sv-sissach` wurde aus diesem Filter entfernt: persistent in der Stage-ENV
(`CLUBUNIO_MOBILE_IDENTITY_REGISTRATION_ONLY_TENANT_SLUGS`) und im aktiven
Konfigurationscache. Alle anderen Cachewerte sind strukturell identisch;
andere Tenant-Slugs, Features und Einstellungen unveraendert. PHP-FPM auf Stage
neu geladen. Keine Quellcode-, Schema- oder Fachdatenmigration erforderlich.

Der bestehende Stage-Mobile-Pilot bleibt unveraendert. Passwortreset und
E-Mail-Enrollment ueber die lokale API bleiben fuer SVS gesperrt; Keycloak
bleibt der Login-/Kontoregistrierungsweg. Der Mitgliedsantrag erstellt weiterhin
kein eingebettetes lokales Konto (`CreateAccount=false`). Keine allgemeine
Versandfreigabe und keine Aufhebung vorhandener Nachrichten-/Providergrenzen.

## Testzugang und Abnahme

- App: Umgebung **Stage**, Startbildschirm neu laden, **Neue Mitgliedschaft**,
  **SV Sissach** waehlen. Die getrennte Aktion **Registrieren** bleibt verfuegbar.
- Browser: [Mitgliedsanmeldung auf Stage](https://stage.clubunio.com/join/sv-sissach).
- Vorab den Kandidaten nur im Speicher geprueft: exakt SVS-Mitgliedsanmeldung
  wechselt von aus auf an; alle anderen Tenant-/Surface-Freigaben gleich.
- Nach Auslieferung als echter App-Benutzer `clubunio-stage` gebootstrapped:
  Freigaben und vollstaendige Formularoptionen inklusive Laender/Geschlechter
  verfuegbar. Keine Kontoanlage, Testanmeldung oder Provideranfrage.
- Sechs echte HTTPS-GETs: Bootstrap, SVS-Formularoptionen und Webformular jeweils
  Deutsch/Englisch HTTP200. Bootstrap meldet `registrationActive=true` und
  `membershipActive=true`, Optionen enthalten ein gueltiges Intake-Formular.
- PROD-ENV und -Konfigurationscache vor/nach per SHA-256 unveraendert.
  DEV wurde nicht angefasst. Keine Anmeldung stellvertretend eingereicht; die
  fachliche Ende-zu-Ende-Abnahme mit eigenen Eingaben erfolgt durch den Benutzer.

[Bereinigter Releasebeleg](evidence/stage-svs-registration-20261208/release.json).
Vor jedem Push bleiben der vollstaendige isolierte Pre-Push-Lauf und die
anschliessende GitHub-Kontrolle verbindlich, auch fuer diese Dokumentation.

## Rueckweg

Root-private Sicherung beider Stage-Dateien:
`/root/clubunio-releases/stage-svs-registration-20261208/1796755250433318055/before/`.
Bei Bedarf ausschliesslich `sv-sissach` wieder in den Stage-Filter aufnehmen,
ENV und Cache gemeinsam anpassen und Stage-PHP-FPM neu laden. Vorher aktuelle
Konfiguration auf konkurrierende Aenderungen abgleichen. Keine Datenbank oder
gesamte veraltete Konfiguration zuruecksetzen; inzwischen erfasste Antraege
bleiben erhalten. Sicherungsdateien enthalten private Konfiguration und werden
nicht ins Repository uebernommen.
