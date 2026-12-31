# Mitglieder im eigenen Ressort · 31.12.2026

Unter «Mitglieder» können technische Leiter direkt nach dem Vor- oder
Nachnamen suchen. Auch «Vorname Nachname» und «Nachname Vorname» funktionieren.
Eine bereits geöffnete Liste neu laden. Die bestehende App genügt.

## Umfang

Die persönliche Liste enthält weiterhin das eigene Dossier und berechtigt
vertretene Personen. Für die Rolle `technical_lead` ergänzt die mobile API
bei sichtbarem Modul «My Teams» die aktiven Spieler und den aktiven Staff
der betreuten Mannschaften der aktuellen Vereinssaison. Ohne bestimmbare
Saison kommen keine Mannschaftseinträge hinzu. Die Trefferzahl und die
Seitennavigation beziehen sich auf Personen, auch bei mehreren Funktionen
oder Mannschaften. Die Freitextsuche greift erst innerhalb dieser Auswahl.

Für zusätzliche Treffer liefert die Liste nur ID, Namen und die Möglichkeit,
das Dossier zu öffnen. Die App lädt das Dossier mit einer erneuten
Berechtigungsprüfung. Bei reinen Staff-Dossiers begründet die Ressortleitung
keinen Rechnungszugriff. Für Spieler gelten die
[bestehenden Rechnungsregeln](CLUBUNIO-LEAD-INVOICES-20261230.md).
Die Zuständigkeiten, Rollen und Bearbeitungsrechte bleiben unverändert.

## Abnahme

- Code `3b46ab02`, eine Backend-Datei. Keine Schema- oder Datenmigration.
- PROD-Gate `87058ccf69fe4f9e8a9b939804d27a51`, aktiviert mit
  `apply-f4b1f3b8f24649bead001e4cab4745df`. 377 native Prüfungen, keine
  geänderten Tabellen. Plan SHA-256
  `24029ed7400288ffd9f59343ef9713f5b909a12932b89cb26fb7b975ae1e6613`.
  Anonyme HTTPS-Aufrufe der Liste auf allen drei Instanzen liefern 401.
- Offline-Regression mit 3064 erfolgreichen und 1297 übersprungenen Tests.
- 32 Flutter-Tests mit der bestehenden Verzeichnis-, Dossier- und
  Mannschaftsnavigation. Kein Login mit einem persönlichen Benutzerpasswort.
- `tools/mobile-lead-directory-probe.php` prüft im jeweiligen Serverschema
  unter PostgreSQL in einer schreibgeschützten Transaktion die paginierte
  Liste gegen die Vereinigung aus persönlichen Dossiers und Mannschaftskadern.
  Je drei technische Leiter und ein Trainer auf DEV, Stage und PROD.
  Stichproben für Spieler und Staff mit beiden Namensreihenfolgen,
  Sonderzeichen, Dossierrechten und Rechnungsanzeige.
- Rückweg über die geprüfte Vorversion aus
  `/root/clubunio-releases/lead-directory-<dev|stage|prod>-3b46ab02c/before/`.
  Zielhash gegen das Manifest prüfen und Dateirechte beibehalten.
  Auf PROD ist dafür ein neu geprüftes Release erforderlich.
