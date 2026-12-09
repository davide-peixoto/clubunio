# Plattform: Verträge und Abrechnungsvorschau

Stand 01.12.2026. Lokale Implementierung; keine Servermigration oder externe
Abrechnung durch dieses Paket ausgeführt.

## Bedienung und Grenzen

`/platform/subscriptions` zeigt alle Vereine, Vertragsstatus, Verlängerung und
Kündigungsdatum. `/platform/tenants/{id}/subscription` verwaltet den Vertrag.
Zugriff ausschliesslich über `RequirePlatformAdministrator` auf zentralen Hosts.
Der Controller verwendet denselben persönlichen Plattformguard wie die vorhandene
Verwaltung; jede Schreibtransaktion prüft die aktuelle Freischaltung erneut und
sperrt Konto/Freischaltung während der Änderung.

Ein Vertrag enthält Paket, Intervall Monat/Jahr, Währung CHF/EUR/USD, Grundpreis,
Rabatt in Basispunkten, vereinbarte Mitgliedergrenze, Modulkennungen,
wiederkehrende Zusatzleistungen und einmalige Einrichtungs-/Migrationsleistungen.
Preise gelten je gewähltem Intervall. Beträge werden als ganze Rappen/Cent
gespeichert. Rabatt betrifft nur wiederkehrende Beträge; Rundung auf ganze
Rappen/Cent erfolgt kaufmännisch. Vertrag und jede Änderung erhalten eine
unveränderliche Preisversion mit persönlichem Bearbeiter und Begründung.
Optimistische Versionsprüfung verhindert Überschreiben paralleler Änderungen.

Module und Mitgliedergrenzen dokumentieren die Vereinbarung; sie verändern
keine bestehenden Lizenz-/Modulfreigaben und sperren keinen Vereinszugriff.
Verlängerungen werden als Datum gepflegt, nicht automatisch durchgeführt.
Kündigung benötigt ein Vertragsende. Ein gekündigter Vertrag bleibt bis dahin
im monatlichen Vertragswert enthalten. Jahresbeträge werden durch zwölf geteilt
und auf ganze Rappen/Cent gerundet, Währungen niemals zusammengezählt.

Rechnungsvorschauen fixieren Preisversion, Zeitraum, Positionen und Gesamtbetrag.
Perioden dauern genau ein vereinbartes Intervall mit Monats-/Jahresüberlaufkorrektur;
es gibt keine anteilige Berechnung. Überschneidende gültige Vorschauen sind
gesperrt. Wiederholtes Speichern derselben Periode liefert nur bei gleicher
Preisversion und gleicher Einmalbetragsauswahl denselben Datensatz. Abweichende
Auswahl, neue Preisversion oder verworfene Vorschau führen zu einem Konflikt;
die ursprüngliche Vorschau wird nicht überschrieben.
Einmalige Leistungen können höchstens in einer nicht verworfenen Vorschau je
Verein enthalten sein. Neue einmalige Folgeprojekte benötigen eine spätere
Erweiterung mit einzeln identifizierten Leistungspositionen.

Zahlungsstatus offen/bezahlt/verworfen ist ausschliesslich eine manuelle
Dokumentation mit Belegreferenz und Audit, ohne Zahlungsprovider. Verworfen ist
endgültig; verworfene Perioden werden nicht neu belegt. Rechnungsvorschauen sind
keine ausgestellten Rechnungen oder echten Forderungen. Kein Steuer-/MWST-Lauf,
kein Versand, keine Zahlungsabwicklung oder SaaS-Aktivierung.

## Daten und Migration

Gezielte additive Migration:
`database/clubunio/2026_12_01_030030_platform_subscriptions.php`.
Die öffentliche `sql()`-Methode liefert das isolierte DDL für bestehende
Owner-Migrationsabläufe. Tabellen im vom Projekt verwendeten `clubora`-Schema:

- `platform_subscriptions`: ein aktueller Vertrag je Verein.
- `platform_subscription_versions`: unveränderte Snapshots je Preisversion.
- `platform_billing_previews`: Vorschauen mit FK auf Verein/Preisversion,
  eindeutiger Periode und dokumentiertem Zahlungsstatus.

Vor Installation private Sicherung und Ziel-/Schemaabgleich, danach ausschliesslich
diese Migration sowie minimale SELECT/INSERT/UPDATE- und Sequenzrechte für den
Instanzbenutzer. Keine Bestandsdatenübernahme und keine automatische Vertragsanlage.
`down()` ist gesperrt: Rückweg ist vorheriger Code, additive Tabellen und
Audit bleiben erhalten. Keine Vollmigration fremder paralleler Pakete.

Routen aus `routes/clubunio-platform-subscriptions.php` müssen innerhalb der
bestehenden Web-Routen geladen werden (Session/CSRF bleiben erforderlich).
Alle sichtbaren Texte liegen in `lang/de/platform_billing.php` und
`lang/en/platform_billing.php`; freie Leistungsbezeichnungen bleiben Benutzereingaben.

## Prüfung

`php artisan test --compact tests/Feature/PlatformSubscriptionsTest.php`:
elf bestandene isolierte SQLite-Tests mit 33 Assertions (01.12.2026).
Abgedeckt: Integer-Rundung, Einmalbeträge, Version/Audit, idempotente Vorschau,
Monatsende, veraltete Version, Rechtewiderruf, Mandantengrenzen beim Zahlungsstatus,
Periodenüberschneidung, wiederholte Einmalbeträge, Währungstrennung,
Monatswert eines Jahresvertrags und Kündigungsgrenzen. Zusätzlich geprüft:
Konflikte bei verworfenen/geänderten Preisversionen, Gast-/Widerrufschutz der
HTTP-Routen sowie echtes Rendern und Absenden der Vertragsmaske.
Tests ersetzen die ClubUnio-Verbindung mit einer privaten In-Memory-Datenbank;
keine produktiven Datenbanken oder Anbieter werden aufgerufen.

PHP-Syntaxprüfung erfolgreich. PostgreSQL-DDL und native Vertrags-/Vorschau-
Constraints sind im GitHub-Lauf46536576805 auf isoliertem PostgreSQL16 geprüft.
Lokale synthetische Vertragsansicht bei390px visuell geprüft. Instanzinstallation
und angemeldete visuelle Serverabnahme bleiben vor Serverfreigabe separat.

## Owner-Oberfläche: Übersicht vor Bearbeitung

Die Vertragsliste zeigt Währungskennzahlen in Karten und eine gemeinsame
Vereinstabelle. Die Vereinsansicht beginnt mit Status/Paket, wiederkehrendem
Betrag und Verlängerung. Bestehende Vertragsdaten werden erst nach Öffnen von
„Vertrag bearbeiten“ editierbar; neue Verträge öffnen die Erfassung direkt.
Vereinbarung/Laufzeit und Preis/Leistungsumfang sind getrennte Formulargruppen.
Rechnungsvorschau und manuelle Zahlungsstatusänderung sind eigene aufklappbare
Aktionen. Die Historie zeigt die Beträge tabellarisch; Vertragsversionen bleiben
separat erreichbar. Bei Validierungsfehlern öffnen sich die Eingabebereiche
wieder, ohne Änderungen an Finanzvalidierung, Versionen oder Berechtigungen.
Native `details`/`summary` funktionieren ohne JavaScript per Maus und Tastatur.

Gezielte DOM-/HTTP-Prüfung bestätigt erstmalig geöffnetes Vertragsformular,
geschlossenen Editierbereich bei bestehendem Vertrag, Wiederöffnung nach
ungültiger Eingabe und Erhalt des Versionsfeldes. Gemeinsam mit SMTP- und
Owner-Ansichten: 22 Tests/133 Assertions; zentrale DE/EN-Prüfung erfolgreich
(3076 Schlüssel, kein verbleibender Literaltext).
