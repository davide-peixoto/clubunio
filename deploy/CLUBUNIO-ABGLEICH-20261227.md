# Instanzabgleich vom 27.12.2026

Der Integrationsstand verbindet origin/main 9db374ff, Support und ERP-Setup
ef293c79, Website 06dc8dec und ERP-Registrierung af1797b6. Die zusätzlich
veröffentlichte CMS-Hilfe 3ee9b13d folgt im selben Integrationsstand.
Die Quellen werden pro Ziel adaptiert. Kein vollständiger Verzeichnisaustausch.
Unveröffentlichte lokale Arbeiten sind nicht Teil der Freigabe.

## Auslieferung

- DEV erhielt nach einer zurückgerollten PostgreSQL-Probe die beiden leeren
  Tabellen keycloak_logout_watermarks und expense_accounting_work (Batch 187).
  Die Rechte entsprechen den Stage-Anwendungsrechten. Die SFV-Quelldatei wurde
  für die bereits verbuchte Migration ergänzt. Der Push-Bereitschaftstest
  versteht nun auch Plattformpräfixe. Spesenaufträge, Übernahme der Bankdaten
  und manuelle Schnittstellen wurden abgeglichen. Die DEV-Erweiterungen für
  Anhänge und Gutschriften bleiben erhalten. Der DEV-Worker ist nicht aktiviert.
- Stage erhielt die fehlende SFV-Datei, die IBAN-Prüfung, den gemeinsamen
  Bexio-Payload und die zugehörigen DE/EN-Fehlermeldungen.
- DEV und Stage erhielten den auf PROD erprobten Stand der Mitgliederaufnahme
  und der Vertretungsrechte. Aktive Saison und technische Leitung wurden
  gegen unabhängige Abfragen im Testverein geprüft. Die Sichtbarkeitsabfrage
  der Vertretungen und die Blade-Kompilierung wurden geprüft. Keine Vergabe
  einzelner Rechte, keine E-Mails, kein Test mit einer echten Zahlung.
- PROD erhielt ausschliesslich die fehlende SFV-Migrationsdatei. Spalte,
  Index und Eintrag bestanden bereits. Der Anbieter für Mandant 12 ist
  weiterhin Bexio. Weder Datenimport noch ERP-Wechsel.

## Freigabe und Rückweg

Code-Release b6b6b95634324adcbc7fb19d5429614e aus fbd7de47.
Inspect fdeca68b67f248b3b87a845058c9daa9, Check ad16dfa839a24baf80fa8030e200bbf5,
Apply e7c8747ab573406ab93a233775ae454e. Schema
94d2f77e9cc751cf0ea9644bb0e052565c8fb747534d15629f2f828a98f796f8.
Keine DDL auf PROD. Owner-Verifikation erfolgreich. Auf PROD jede Rücknahme
erneut versiegeln und prüfen. Die SFV-Spalte und den Index erhalten.

Private Manifeste und Sicherungen unter /root/clubunio-releases/ mit Präfix
consolidation27- und den Endungen dev-6a6a405f6f, dev-e97d6b4752,
dev-d0056468bc, stage-e0a23a0355, stage-43ff15c95c und stage-65b2ec1e86.
Bei Rücknahme jeweils in umgekehrter Reihenfolge die Zielhashes prüfen
und die zugeordneten Vorgänger aus dem Manifest wiederherstellen.
Abmeldesperren und Buchhaltungsaufträge erhalten.

## Wiederholbare Prüfung

`python tools/check-clubunio-parity.py --details` vergleicht die PHP-Dateien
in sechs Verzeichnissen über SSH. Reihenfolge DEV, Stage, PROD. Der Standardlauf
fordert Gleichheit der 26 gemeinsamen Dateien einschliesslich der Sprachtexte.
`--strict` verlangt Gleichheit aller erfassten Dateien. Auch gleichartige
Dateien mit absichtlich unterschiedlichen Zielregeln werden dort gemeldet.
Die erste Prüfung nach Auslieferung ergab 0 Abweichungen im gemeinsamen Satz
und 231 abweichende oder fehlende Pfade unter 1’951 geprüften Pfaden.
Die Liste enthält auch nicht abschliessend untersuchte Unterschiede bei
Login, Profil, Mail, Clubhaus, ERP und Pilotberechtigungen. Der Vergleich
prüft keine Secrets, Konfigurationswerte, Dateninhalte oder Provider.
Die nächste Auslieferung muss lokale Erweiterungen explizit schützen.
