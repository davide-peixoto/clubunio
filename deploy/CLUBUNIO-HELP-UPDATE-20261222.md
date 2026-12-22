# Hilfebibliothek, Stand 22.12.2026

Die bestehenden vier Extra-Kataloge unter lang/{de,en} enthalten jetzt zwei
neue App- und fünf neue Web-Anleitungen. Zusammen mit dem Bestand ergeben
sich 46 App-/82 Web-Themen je Sprache. Bestehende IDs bleiben erhalten.

Fachliche Quellen: CLUBUNIO-EXPENSE-LAUNDRY-20261220.md,
CLUBUNIO-EXPENSE-APPROVAL-20261218.md, CLUBUNIO-EXPENSE-ACCOUNTING.md,
CLUBUNIO-TEAM-PLANNING-PUSH-20261222.md,
CLUBUNIO-WEB-SOCIAL-POLICY-20261214.md, CLUBUNIO-FACILITY-UI.md und
CLUBUNIO-PROD-BEXIO-CONTACT-SYNC.md. Der aktuelle Mitgliedschaftszugang aus
CLUBUNIO-SVS-PROD-GOLIVE-20261222.md wird im Anmeldehinweis berücksichtigt.
Geplante ERP-Vereinssites sind keine bereits freigegebene Funktion.

Die Anleitung trennt Zahlungsfreigabe, Buchhaltungsentwurf und bestätigten
Zahlstatus. Sie erklärt die SFV-Prüfung und begrenzte Bestandsausnahme,
ausstehende Uploads, Ablehnungsbegründung und Anbietergrenzen. Team-Push
benötigt aktive Gerätebindungen; ein Providerauftrag belegt keine Anzeige.
Web-Social-Policy erteilt keine neue Rolle und gilt nicht für native App-MFA.

Medien reproduzieren: Python tools/build-support-media.py --php php --output
public/support-media --images-only. 256 Übersichten, davon 14 neue Bilder
im Inventar CLUBUNIO-WIKI-EXTENSION-20261222-MANIFEST.json. PNGs sind
reproduzierbare Artefakte ausserhalb von Git; Videos bleiben pausiert.

Prüfung: Sprachkatalogprüfung und vollständige isolierte Offline-Suite des
finalen Commits über den verbindlichen Pre-Push-Hook; danach GitHub prüfen.
Private Konfiguration und fremde laufende Änderungen bleiben ausserhalb
des Test-Worktrees und des eigenen Commits.

Nachfolgeauftrag: am 22.12. auf Stage/PROD ausgeliefert; siehe
CLUBUNIO-HELP-RELEASE-20261222.md. Der folgende ursprüngliche Plan
beschreibt das enge Dezemberdelta. Für dessen Auslieferung vier
Extra-Kataloge und 14 PNGs gegen die nativen Vorherstände prüfen, sichern
und gemeinsam installieren. Suche, DE/EN, App/Web sowie Bildhashes prüfen;
erwartete Zählung 46/82. Keine DDL oder Fachdatenänderung notwendig.
PROD ausschliesslich über den aktuellen ClubUnio-Release-Wrapper auf
frischer ClubUnio-PROD-Kopie; kein Altsystemexport/-import. Rückweg nur aus
den gezielten Katalog-/Bildsicherungen dieses Releases, keine DB-Rücksetzung.
Der Inhaltsausbau verlangt keinen neuen App-Code; beschriebene Funktionen
benötigen weiterhin ihre jeweilige Freigabe und einen passenden App-Build.
