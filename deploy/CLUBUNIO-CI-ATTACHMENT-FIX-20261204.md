# Offline-CI: Bexio-Belegtests nach Speicherumstellung

Fehlerlauf 47229513608 (83040695): vier fehlgeschlagene BexioAttachmentTests,
2355 bestanden, 1296 explizite Opt-in-Skips. Die Testfixture erwartete noch
direkte AzureDocumentReader-Aufrufe. BexioAttachmentService liest inzwischen
ueber TenantDocumentStorage::readExpense mit explizitem Verein.

Das Testdouble verwendet nun diese aktuelle Servicegrenze und verlangt fuer
jede Datei genau einen Aufruf mit demselben Verein und Dateinamen. Leerdateien,
Einzel- und Gesamtgroessenlimit sowie MIME-basierter Dateiname und SHA-256
werden weiterhin geprueft. Kein Produktivcode, Speicherrecht, Skip oder
Workflow geaendert; kein Deploy auf DEV, Stage oder PROD erforderlich.

Lokale Offline-Abnahme mit expliziter SQLite-In-Memory-Konfiguration:
BexioAttachmentTest und TenantDocumentStorageTest, 14 Tests/80 Assertions
erfolgreich. Uebersetzungskataloge: 3079 Schluessel in DE/EN erfolgreich.
Der erste lokale Lauf ohne die explizite Offline-Konfiguration hatte einen
ManagedDocumentDisk-Fehler; der isolierte Offline-Lauf ist massgeblich.

Vollstaendiger GitHub-Gesamtlauf nach Push cf28b2d0: erfolgreich.
2359 Tests bestanden, 1296 explizite Opt-in-Skips, 148629 Assertions,
0 Fehler, 218,68 Sekunden. Platform owner checks 47231777679 ebenfalls gruen.
[Gesamtlauf 47231777471](https://github.com/davide-peixoto/clubunio/actions/runs/47231777471).
