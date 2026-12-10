# Anmeldungsaktionen ohne gebundenen Datensatz (10.12.2026)

Beim Auslesen von Aktionsmetadaten der neu gruppierten Anmeldungsliste kann
noch kein Datensatz gebunden sein. Filaments standardmaessige ViewAction-
Autorisierung erhaelt dannnull statt eines Models und wirft einen TypeError.
Das betrifft unter anderem das Auslesen der Bearbeitungsmodal-Ueberschrift.

Die Detailaktion ist ohne Datensatz jetzt unsichtbar. Sobald ein Datensatz
gebunden ist, bleibt Filaments regulaere Resource-Autorisierung wirksam;
keine Sicht-/Bearbeitungsrechte werden ersetzt oder pauschal erlaubt.
Bestehende Guards fuer angenommene/inaktive/fremde Anmeldungen und entzogene
Mitgliedschaft bleiben unveraendert.

Regression prueft die ungebundene Detailaktion und das Lesen der benachbarten
Bearbeitungsmetadaten. Die beiden bereits bestehenden DE-/EN-Workflowtests
bleiben unveraendert. Gezielte Diagnose auf isoliertem oeffentlichem Checkout;
danach vor Push erneut der verpflichtende vollstaendige isolierte Gesamtlauf.
Gezielte Diagnose:52 Tests/459 Assertions bestanden, darunter unveraenderte
DE-/EN-Workflowguards. Keine abgeschwaechten Assertions, neuen Skips oder
nativen Test-Opt-ins.

Diese Quellkorrektur fuehrt keinen nativen DEV-/Stage-/PROD-Deploy aus.
Die getrennte Anmeldungslisten-Promotion muss ihren eigenen exakten Stand
weiterhin auf Kopien und fuer PROD ueber den Release-Wrapper abnehmen.
Die produktive Eltern-Datenkorrektur ist davon unabhaengig abgeschlossen:
[Kindersicht und verbleibender Bestand](CLUBUNIO-PARENT-LOGIN-PROD-20261210.md).
