# Fehlender Rechnungsbutton für Geschäftsstelle – 30.11.2026

## Ursache und Korrektur

Auf PROD war beim Geschäftsstelle-Zugang die bestehende Berechtigung
`invoices.view` erlaubt, im Mitgliederdossier aber `CanReadInvoices=false`.
Die zusätzliche mobile Prüfung kannte nur die Rolle `admin` und eigene bzw.
berechtigt vertretene Mitglieder. Die Rolle `office` fiel dadurch heraus.
Das ist unabhängig vom separaten Rechnungsarchiv-/Bexio-Release auf DEV.

`MobileAccess::canViewAllInvoices()` prüft jetzt frischen persönlichen
Mandantenzugang und die zentrale Rechnungs-Leseberechtigung. Dossierfreigabe,
Mitglieder-Rechnungsliste, allgemeine Rechnungsliste und direkter Zugriff/PDF-
Autorisierung verwenden dieselbe Prüfung. Allgemeine Admin-Rechte anderer
Module wurden nicht erweitert. Trainer/TL erhalten keine fremden Finanzdaten
allein aufgrund ihrer Mannschafts-/Kontaktrechte. Eltern-/Eigenzugriffe und
eingeschränkte Teamansichten behalten ihre bestehenden Grenzen.

## PROD-Auslieferung

Nur drei vorhandene Laufzeitdateien gezielt geändert:
`MobileAccess.php`, `MobileMemberData.php`, `MobileInvoiceController.php`.
Guardierter Helfer: [fix-mobile-office-invoices-20261130.py](fix-mobile-office-invoices-20261130.py).
Er prüft exakt die gelesenen Ausgangshashes und erhält aktive PROD-Varianten,
Schemaqualifizierung, Eigentümer und ACL. PHP-Lint vor Übernahme, atomarer
Dateiaustausch, Reload des tatsächlich verwendeten PHP83-Pools und automatische
Rücknahme bei fehlgeschlagener nativer Abnahme. Geschützte Konfigurationshashes
für `.env`, `config/auth.php` und `composer.lock` unverändert.

Die erste Abnahme wählte versehentlich ein inaktives Geschäftsstelle-Konto und
schlug fehl; der Helfer stellte die Ausgangsdateien automatisch wieder her.
Die Kontowahl wurde auf aktive persönliche Konten begrenzt. Zweiter Durchlauf
mit unveränderten Ausgangshashes erfolgreich; Originale und Prüfnachweise bleiben
root-privat unter `/root/clubunio-releases/mobile-office-invoices-20261130`.
`--retry-rolled-back` ist nach erfolgreicher Abnahme ausdrücklich gesperrt.

Keine Datenänderung, Migration, Provider-/Bexio-Anfrage oder Rechnungsversand.
Der grössere DEV-Rechnungsarchiv-/Importstand wurde nicht nach PROD übernommen.
Stage/DEV wurden in diesem Hotfix nicht umgeschaltet; lokale Quellen enthalten
die Korrektur für kommende reguläre Releases. Kein neuer nativer Build nötig:
Mitgliederdossier in der App erneut öffnen.

## Abnahme

- 10 Rechnungs-/Berechtigungstests, 114 Assertions bestanden. Neuer Fall prüft
  Geschäftsstelle ohne eigene Mitgliederverknüpfung, Button, beide Listen,
  direkten Zugriff und Entzug der breiten Rechte nach Rollenwechsel.
- Bestehende Trainer-/TL- und Eltern-Abgrenzungen bestanden.
- PHP-Lint und DE/EN-Katalogprüfung (3075 Schlüssel) bestanden; keine neuen UI-Texte.
- Native PROD-Prüfung als Runtime-Benutzer in READ-ONLY-Transaktion: Dossier,
  Liste, direkter Zugriff und Mitglieder-Rechnungsliste erfolgreich, zusätzlich
  mit dem gemeldeten Geschäftsstelle-Zugang geprüft. Ausgehendes HTTP gesperrt.
- HTTPS `/up` geprüft. Keine physische iPhone-/Browser-Sichtabnahme behauptet.

Rückweg: die drei `.before`-Dateien aus der privaten Sicherung mit erhaltenen
ACL atomar auf die Originalpfade zurückkopieren und `php83rc-fpm` neu laden.
Kein Datenbank-Restore nötig. Der Helfer ist auf die ursprünglichen PROD-Hashes
gebunden und kein allgemeines Stage-/DEV-Deploymentprogramm.
