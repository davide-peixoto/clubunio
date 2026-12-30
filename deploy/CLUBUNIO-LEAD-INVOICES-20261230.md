# Spielerrechnungen im Ressort · 30.12.2026

In «My Teams» die Mannschaft aufklappen, einen Spieler öffnen und «Rechnungen»
wählen. Bereits offene Dossiers nach der Umstellung neu öffnen. Kein neuer
Store-Build erforderlich. ClubUnio und My SV Sissach nutzen denselben API-Vertrag.

## Berechtigung

Die Rolle `technical_lead` erhält den Lesezugriff durch eine aktive
Leiterzuordnung zur aktiven Mannschaft der aktuellen Vereinssaison.
Der Spieler muss in dieser Mannschaft aktiv und noch Mitglied sein.
Ohne eindeutig bestimmte Saison gibt es keine zusätzliche Freigabe.
Eine reine Staff-Zuordnung genügt nicht. Die Zuordnung gilt für
Mitgliedsrechnungen des Spielers in dieser Saison. Rechnungen tragen
keine separate Ressort-ID. Bestehende Zugriffe als Rechnungsempfänger,
gesetzliche Vertretung oder Finanzverwaltung bleiben eigenständig.

Die App benötigt im frisch geladenen Dossier `ContactOnly=false` und
`CanReadInvoices=true`. Die API liefert für die eingeschränkte Rolle
weiterhin nur die Kontaktfelder. Sie gibt keine zusätzlichen Dokumente,
Ausweise, Vertreterdaten oder Änderungsrechte frei. Die App lädt die Liste
mit `GET invoices?member_id=…`. Auch bei aktivierter Historie bleibt die
Saison beschränkt. Die PDF-Route prüft die Rechnung separat. Der allgemeine
Rechnungskatalog, Benachrichtigungen, Einzelabruf für Zahlungen und das
Webportal erhalten keine neuen Rechte. Zahlungsaktionen bleiben für den
Ressortzugriff deaktiviert. Es gibt keinen zusätzlichen Gruppenschalter.

## Prüfung und Betrieb

- Backend-Commit `63b50c24`. Vier mobile PHP-Dateien als Delta je Instanz,
  bestehende ERPNext-, Profilfoto- und Stage-Anpassungen erhalten.
- 28 Flutter-Tests am App-Stand `127e6bc`, inklusive temporärem Widget-Test
  vom eingeschränkten Spielerdossier zu Betrag und PDF-Schaltfläche mit
  synthetischer Antwort. Kein Gerätetest mit einem persönlichen Konto.
- Native Stichprobe mit `tools/mobile-lead-invoice-probe.php` für
  `sv-sissach`, im jeweiligen Serverschema, PostgreSQL nur lesend.
  Prüft Dossier, Liste mit und ohne Historie, PDF-Berechtigung, Ausschluss
  fremder Rechnungen und Zahlungszugriff. Vorjahres-PDF bei vorhandener
  Stichprobe. Keine externen PDF-Abrufe oder Zahlungen.
- DEV und Stage jeweils drei aktive Leiter überprüft. Im separaten
  Stage-Mandanten `sv-sissach-refresh` sind alle drei TL-Konten inaktiv.
- PROD-Gate `ea3659e868074e679032df3a7706c45a`, Plan SHA-256
  `f08c75d4e6f93bd54c12af68a666f7b41b6c7f4cbc23b96407aa7fc7df88342d`.
  Inspect und Check mit je 377 nativen Prüfungen, ohne Schema- oder Datenmigration.
- PROD am 30.12.2026 aktiviert. Nachweis
  `apply-300d7dcf4a764704aa7bafa4388e48a0`. Alle drei aktiven Leiter
  geprüft, keine Abweichung der geschützten Laufzeitdateien. Anonyme
  HTTPS-Anfragen auf DEV, Stage und beiden PROD-Adressen ergaben 401.
- Offline-Prüfung des Code-Commits mit 3064 erfolgreichen und 1297
  übersprungenen Tests, 3093 Übersetzungsschlüsseln (DE/EN).
- Rückweg über die geprüften Vorversionen in
  `/root/clubunio-releases/lead-invoices-<dev|stage|prod>-63b50c247/before/`.
  Vorab Zielhashes mit manifest.json abgleichen, Dateirechte erhalten,
  für PROD erneut das Release-Gate durchlaufen.
