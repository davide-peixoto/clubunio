# Mitgliederstaffeln und Angebotsanfrage (26.12.2026)

Die internen Preisannahmen stehen ausschliesslich im privaten Businessplan
und der dazugehörigen Finanzplanung von ClubUnio Teixeira Peixoto. Keine
Preisbeträge, Preisattribute oder öffentliche Preisdatei werden ausgeliefert.

## Öffentliche Darstellung

DE/EN-Angebotsklassen: bis 50, 150, 500 und 1’000 aktuelle Mitglieder.
Grössere Vereine erhalten eine individuelle Offerte. Alle Klassen erhalten
den verfügbaren Standardumfang. Anbindung einer vorhandenen Domain,
Standard-Mitgliederimport und persönliche Einführung sind im Standardangebot
vorgesehen. KI, Speicher und Signage haben vereinbarte Kontingente.
Signage bezeichnet Software; der Verein beschafft die Hardware.
Externe Abonnemente, Provider-, Zahlungs- und Domainregistrierungsgebühren
werden separat im persönlichen Angebot ausgewiesen.

Eigene Marken-App, Sonderdesign, komplexe Datenmigration und zusätzliche
Kontingente bleiben individuelle Erweiterungen. Keine Änderung von
Providerfreigaben, Rollen, produktiven Lizenzgrenzen oder Abrechnung.

## Anfragevertrag und Erhaltung

Die bisher verborgene Paketangabe `plan` wird als optionale Auswahl sichtbar.
Die vier bestehenden Schlüssel `start`, `verein`, `club`, `large` bleiben
unverändert zulässig. Leer bedeutet noch offen oder über 1’000 Mitglieder.
Die exakte optionale Mitgliederzahl `members` bleibt als Zahl erhalten.
Bestehende Anfragearten, sieben Interessenwerte je Sprache, Freitext,
Datenschutzlink, request_id, Spamprüfung, SMTP und verschlüsselte CRM-Outbox
bleiben erhalten. Die Auswahl ist keine Bestellung.

Öffentliche Anfrageklassen werden bewusst von `clubunio-licenses.php`
getrennt. Bestehende Kundenlizenzen werden nicht umgestuft.

## Prüfung und Auslieferung

Sprachkataloge, DE/EN-Darstellung ohne Preise, kleine Vereinsanfragen,
Mailweitergabe und CRM-Outbox offline prüfen. Vor jedem Push die vollständige
isolierte Suite des geprüften Commits ausführen. Nur Root/DE/EN-Startseiten
über einen neu versiegelten PROD-Releaseplan ausliefern; keine Datenmigration.
Die Formularänderung ist auf den Wechsel des Felds `plan` und die vier
vereinbarten Optionen beschränkt. Alle übrigen Formulardaten und geschützten
Dateien samt ACLs müssen unverändert bleiben. Keine Preisdateien übertragen.

## Veröffentlichungsbeleg

Über Gateformat 2 veröffentlicht: Release `129f613d4cd5430ea46aeed4031c8666`,
Quellcommit `52b8be316e1a4d9a3e41c1115b8abc0d4be6c609`.
inspect, check und apply jeweils mit frischer ClubUnio-PROD-Kopie bestanden.
Schema und geschützte Runtime unverändert, keine Datenmigration.
Nur Root/DE/EN-HTML ausgeliefert; die ausdrücklich geplante Formularänderung
ist auf Paket-Auswahl und vier Optionen beschränkt. Die übrigen Formularfelder
sowie 14 geschützte Dateien und deren ACLs bleiben erhalten.

3093 DE/EN-Schlüssel geprüft. Vollständige isolierte Offline-Suite des
Quellcommits: 3064 bestanden, 1297 vorgesehene native Opt-outs,
162568 Assertions. Browserprüfung bestätigt deutsche Vorauswahl bis 50
Mitglieder und englische Grössenklassen. Öffentliche HTTP-Prüfung von Root,
DE/EN bestätigt alle Optionen ohne Preisbeträge, unveränderte Rechtsseiten,
Integrationsskripte und Stylesheets.

Private Belege lokal unter `storage/app/private/pricing-model-20261226`
und auf dem VPS unter `/root/clubunio-releases/pricing-model-20261226`.
Rückweg: drei HTML-Vorherbilder und deren ACL-Metadaten über einen erneut
geprüften Owner-Release wiederherstellen. Keine Datenbankrücksetzung.

Businessplan und Finanzplanung sind separat im privaten Gründungsdossier
aktualisiert. Diese Dateien und sämtliche internen Preisbeträge gehören
weder zum öffentlichen Paket noch zum Repository.
