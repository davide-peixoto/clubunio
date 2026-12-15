<?php

return [
    'seasons' => 'Aktive Beitragssaisons',
    'audit' => 'Prüfung der Mitgliederbeiträge',
    'coverage' => 'Geprüft werden aktive Spielerzuordnungen dieser Saison. Zähler gelten für diese Seite; weitere Seiten müssen separat geprüft werden. Andere Mitglieder und der Bexio-Abgleich sind nicht enthalten.',
    'state' => ['existing' => 'Beitragsrechnung vorhanden', 'exception' => 'Klärung erforderlich', 'exempt' => 'Kein positiver Beitrag', 'missing' => 'Rechnungsentwurf fehlt'],
    'bexio' => 'Bexio-Rechnungsprüfung',
    'erpnext' => 'ERPNext-Rechnungsprüfung',
    'erpnext_coverage' => 'Liest Status, Betrag und verfügbaren Restbetrag der verknüpften ERPNext-Rechnung und aktualisiert den lokalen Abgleich.',
    'erpnext_effect' => 'Nach Bestätigung erstellt oder bestätigt ClubUnio einen Entwurf auf der ERPNext-Site des Vereins.',
    'erpnext_draft_unavailable' => 'Für diese Rechnung steht kein ERPNext-Entwurfsablauf zur Verfügung.',
    'erpnext_draft_stale' => 'Rechnung, Empfänger oder ERPNext-Zuordnung wurden geändert. Vorschlag erneut erstellen.',
    'invoice' => 'Rechnung :id',
    'bexio_coverage' => 'Aktueller Status- und Betragsabgleich über den vorhandenen Bexio-Service. Keine vollständige Prüfung aller Positionen oder Empfänger und keine automatische Statusübernahme.',
    'bexio_state' => ['not_linked' => 'Keine Bexio-Verknüpfung; Übertragung zuerst klären', 'status_checked' => 'Status und Betrag aus Bexio geprüft', 'failed' => 'Bexio-Prüfung fehlgeschlagen; manuell klären', 'disabled' => 'Bexio-Abgleich deaktiviert', 'stale' => 'Rechnung während der Prüfung geändert; erneut prüfen'],
];
