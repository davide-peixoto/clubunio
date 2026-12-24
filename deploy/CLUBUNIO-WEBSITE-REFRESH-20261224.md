# Website-Refresh nach Figma (24.12.2026)

Freigegebener Entwurf: bestehende ClubUnio-Figma-Datei, Seite
«Website · Vereinsgefühl · Entwurf», Desktop DE 106:3612 / Mobile DE 112:2564.
Die Umsetzung verwendet die vorhandenen Blade-Bausteine, lokale Inter-Schrift,
CI-Farben und echte anonymisierte Aufnahmen. Dashboard und App-Startseite
bilden den Einstieg, die Teamplanung den ersten Themenbereich. Menschen und
Finanzen lassen sich per Tastatur bedienbar umschalten; Bilder öffnen in der
vorhandenen Lightbox. Ohne JavaScript bleiben die Themen erreichbar.

## Inhalt und zusätzliche Freigabe

DE/EN mit authentischer SV-Sissach-Geschichte und 25/22 Jahren Vereinserfahrung.
Keine Preisbeträge, keine öffentlichen Entwicklungsstatus oder technische
Roadmap. App und KI, Social Media, Signage, Material und Clubhaus bleiben
kompakt erreichbar. Schutz durch Cloudflare, rollenbezogene Zugriffe und
Hosting/Backups in der EU werden genannt.

Auf ausdrücklichen Zusatzauftrag wird auch der noch nicht vollständig auf
ClubUnio PROD ausgerollte Angebotsumfang beschrieben: ein vollumfängliches ERP
für die kaufmännischen Vereinsaufgaben und Website-/CMS-Integration. Öffentlich
wird der interne ERP-Produktname nicht genannt; Produktion und Qualität sind
ausgespart. Buchhaltung/Abschluss, Verkauf/Einkauf, Lager/Anlagen/Kasse sowie
Projekte/Personal/Berichte sind Angebotsbereiche. Teams, Spielplan, Training,
Platzstatus, Agenda, Sponsoren und Anmeldungen werden als Website-Möglichkeiten
einschliesslich WordPress/Joomla/TYPO3 beschrieben. Zusammenstellung,
Anbindung und Einrichtung werden im persönlichen Angebot vereinbart.

Diese Marketingfreigabe aktiviert keine ERP-Sites, CMS-Pakete, Zahlungswege
oder Buchungsrechte. Die fachlichen Abnahmen und Betriebsgrenzen aus
CLUBUNIO-FUNKTIONSKATALOG.md und dem ERP-/Website-Migrationsplan gelten weiter.

## Erhaltung und Migration

Das Anfrage-Partial und sämtliche Versand-/CRM-Implementierungen bleiben
unverändert. Feldnamen, Anfragearten, sieben Interessenwerte je Sprache,
request_id, plan, Spamprüfung, SMTP, Bestätigungen und bestehende verschlüsselte
ERPNext-Outbox werden erhalten. Das Formular ist nun direkt sichtbar.
Keine neue Formulardatenbank, kein mailto-Ersatz, keine ERP-Provideränderung.

Auslieferung ausschliesslich von Root/DE/EN-Startseiten und Relaunch-CSS nach
/home/runcloud/webapps/unio. Keine DDL, keine Bestandsdatenänderung. Intake,
Outbox, Integrations-JavaScript, bestehende Datenschutz-/Impressumsseiten,
Bildmaterial und deren ACLs werden vor und nach dem Release verglichen.
Fremde laufende Datenschutz-, ERP-, Bexio- und Pfadänderungen gehören nicht
in dieses Paket.

Release nur über Gateformat 2: inspect/check/apply auf jeweils frisch
wiederhergestellter ClubUnio-PROD-Kopie, versiegelte Artefakte und Owner-Wrapper,
unverändertes Schema und geschützte Runtime. Private Vorherbilder und ACLs
bilden den Rückweg über einen erneut geprüften Release; keine DB-Rücksetzung.

## Prüfungen

Gezielte Marketing-/CRM-Regression mit DE/EN, vollständigen Formularwerten,
dauerhafter Outbox-Annahme, Mailweitergabe und Fehlerfällen. Browserprüfung:
Desktop, 390px und 320px ohne horizontalen Überlauf; echte Bilddateien geladen,
Tastatur-Themenwechsel und Lightbox geprüft. Vor jedem Push vollständige
isolierte Offline-Suite über den unveränderten Hook. Live-Abnahme umfasst
Root/DE/EN, referenzierte Assets, Datenschutz/Impressum und Intake-Erhaltung.

Private Paket- und Prüfbelege: storage/app/private/website-refresh-20261224
lokal und /root/clubunio-releases/website-refresh-20261224 auf dem VPS.


## Veröffentlichungsbeleg

Am 24.12.2026 über den versiegelten Wrapper veröffentlicht. Release
e7f2681c9a1f407981db4cab14c22bd8, Quellcommit
3289941422258ba83e4c07b1100151dd016e8a0a. inspect/check/apply jeweils auf
frischer ClubUnio-PROD-Kopie; Schema unverändert, keine erlaubten
Bestandsdatenänderungen. Vier öffentliche Dateien ausgeliefert. Die bisherigen
Formularattribute und Auswahlwerte wurden exakt verglichen; geschützte Dateien
und ACLs blieben erhalten. Öffentliche Root/DE/EN-Routen, Bildmaterial,
Integrationsskripte und Datenschutz-/Impressumsseiten unabhängig verglichen.
Private Kopie-, Deployment-, HTTPS- und Testanfragebelege im genannten
Releaseverzeichnis. Der erste vollständige Testlauf fand zwei fest verdrahtete
Logo-Alternativtexte; diese wurden im Quellcode korrigiert, ohne Assertions oder
Testfreigaben abzuschwächen. Danach vollständiger isolierter Wiederholungslauf.
