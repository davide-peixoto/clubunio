# Gesamtcheck bereinigen — 03.12.2026

## Ausgangslage und Korrekturen

Gesamtlauf zuvor: 2171 bestanden,126 fehlgeschlagen,1295 uebersprungen.
Die126 Fehler lagen in21 Klassen. Keine Tests entfernt oder deaktiviert,
keine Berechtigungspruefung oder produktive Versandgrenze gelockert.

- Fehlende SQLite-Fixture-Abhaengigkeiten fuer kanonische Eltern-/Kinderfelder,
  aktuelle Mitglieder-Zugriffssubqueries und historische Rechnungsanzeige ergaenzt.
  Doppelte lokale Feldanlage entfernt. Reine Modellfixtures laden den synthetischen
  Mandanten als Beziehung, statt versehentlich die konfigurierte Datenbank zu lesen.
- MemberChangeService verwendet lokal wie die uebrigen Repository-Modelle clubora
  als Schema; native Instanzen verwenden bereits clubunio. Keine neue Fachlogik.
- ChatService begrenzt Zugriffsfakten auf genau eine Listenprojektion. Auch direkte
  Serviceaufrufe profitieren; keine Lebensdauer ueber den Aufruf hinaus. Schreib-
  Invalidierung bleibt erhalten. Bestehender Test vergleicht einen und20Teams,
  verlangt gleiche Abfrageanzahl, korrekte Unread-Werte und keine Mitgliedschaftswrites.
- Explizite Importprofile bleiben feste Rechte-Snapshots. Der Test erwartet nicht
  mehr, dass spaeter hinzugefuegte Module automatisch in Altprofilen freigegeben sind.
- SFV-Aktion, Stylesheetversion, Relationfilter team_id und neue Plattform-/Bexio-
  Viewdaten in den bestehenden Tests an den dokumentierten Vertrag angepasst.
  team_id bleibt ein Spesen-Relationfilter und wird nicht als inexistente Spalte ausgegeben.
- Mail-Tests verwenden synthetische TenantMailSettings und typisierte Mailer-Mocks;
  keine Plattform-SMTP-/Providerzugriffe. RSA-Fixture verwendet auf Windows die
  vorhandene PHP-OpenSSL-Konfiguration und prueft die Schluesselerzeugung explizit.
- Uebersetzungstest erkennt schluesselbasierte Validierungshelfer inklusive Parameter-
  position und prueft jeden konkreten Fehlerkey in DE/EN. Keine Service-Ausnahme
  hinzugefuegt. HTML-Pruefung erfasst Lookup-Optionen auch mit weiteren Attributen.
- Fehlende DE/EN-Katalogeintraege fuer Clubhaus-Rechte, Social Media, Hostbeispiel und
  Suchkuerzel sowie Marken-Alttexte in bestehenden Views korrigiert.

## Abnahme und Release

185 Tests der betroffenen Gruppen bestanden (67844 Assertions). Weitere gezielte
Zwischenpruefungen dokumentieren die Fehlerkorrekturen; sie werden nicht zu einem
ueberschneidungsfreien Gesamttotal addiert. Vollstaendiger Neulauf:2299 bestanden,0 fehlgeschlagen,1295 uebersprungen,
147546 Assertions in609.51s. Alle zuvor126 fehlgeschlagenen Checks bereinigt.
Die uebersprungenen PostgreSQL-/Opt-in-Checks gelten weiterhin nicht als abgenommen.
Zusaetzlicher CI-Workflow offline-regression.yml fuer den ganzen Standardlauf
aktiv und erfolgreich ausgefuehrt; keine Live-Zugangsdaten, kein Datenbank-Opt-in. Bestehende native
Plattform- und Releasepruefungen bleiben separat.
DEV, Stage und PROD:je14 Quelldateien installiert,je17 native Rollbackchecks bestanden. Synthetischer
Mandant, ein/20Teams,3/41Chats, konstante Abfragen, keine unnoetigen Writes,
Read-Scope entfernt, naechster Aufruf verweigert entzogenem Konto den Zugriff,
DE/EN-Katalogeintraege vorhanden. Keine Provideraufrufe, keine Migration/Datenpromotion.

PROD-Release179ffd2bff5d41f3b53aca2ac6d29dab erfolgreich aktiviert:
257 Erhaltungschecks, Kopiemerge0/0/Konflikte0, Wiederholung0Writes.
Schema184Migrationen unveraendert, SHA256
`a5b431f93feaac18e5679e4255569afae46f27eb8be987856e8e3d699c3d118b`,
keine Runtimeabweichung. Alle drei HTTPS-Healthchecks200.
Native Dateihashes auf DEV/Stage nach dem Commit erneut gegen das Paket verifiziert.

Der erste Linux-CI-Lauf fand zusaetzlich eine Codec-Abhaengigkeit in der Testbild-
Erzeugung: JPEG95 ergab dort9.29MB und damit eine ungueltige Eingabe vor dem
Produktaufruf. JPEG80 erzeugt weiterhin ein grosses Rauschbild im gueltigen Bereich.
Input-/Outputlimits, Reencoding, Determinismus und der separate Oversize-Rejection-
Test bleiben erhalten. Sieben Bildtests/36Assertions lokal bestanden.
Vollstaendiger Linux-Neulauf erfolgreich:2299 bestanden,0 fehlgeschlagen,
1295 uebersprungen,147358 Assertions in212.24s. Separater Plattformlauf einschliesslich
disposable PostgreSQL-Abnahmen ebenfalls erfolgreich. Die Uebersprungenen gelten
weiterhin nicht pauschal als abgenommen; beide Suiten werden nicht addiert.
[Linux-Gesamtlauf](https://github.com/davide-peixoto/clubunio/actions/runs/47154723341),
[Plattformlauf](https://github.com/davide-peixoto/clubunio/actions/runs/47154723300).

Owner-Adapter prueft Vorherhashes und geschuetzte Konfiguration, erhaelt vorhandene
Datei-ACLs und stellt bei fehlgeschlagener QA automatisch die vorherigen Quellen her.
Native Schema-Normalisierung bleibt erhalten; keine parallelen lokalen Features
wie neue Aufnahme-/Datenschutzmigrationen werden mit diesem Paket aktiviert.

[Maschinenlesbarer Abnahmebeleg](evidence/suite-fixes-20261203.json).
