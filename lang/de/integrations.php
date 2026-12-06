<?php

return [
    'preview_title' => 'RaiseNow-Zahlungsablauf simulieren',
    'preview_description' => 'Synthetischer Test ueber CHF 10.00. Keine echte Zahlung, Rechnungsbuchung oder externe Verbindung.',
    'preview_scenario' => 'Testfall', 'preview_start' => 'Simulation starten',
    'preview_result' => 'Simulation abgeschlossen: :status. Es wurde keine Zahlung ausgefuehrt.',
    'preview_connection_required' => 'Zuerst eine RaiseNow-Simulationsverbindung fuer diesen Verein aktivieren.',
    'scenarios' => ['pending' => 'Ausstehend', 'redirect' => 'Weiterleitung', 'succeeded' => 'Erfolg', 'failed' => 'Fehler'],
    'title' => 'Integrationen', 'intro' => 'Verbindungen und Funktionen zentral pro Verein verwalten.',
    'simulation_only' => 'DEV-Simulation: keine echten Zahlungen oder externen Buchungen. Bereit bedeutet ausschliesslich fuer Simulationen eingerichtet.',
    'status' => 'Status', 'disabled' => 'Deaktiviert', 'ready' => 'Simulation bereit', 'save' => 'Speichern',
    'saved' => 'Verbindung gespeichert.', 'back' => 'Zur Vereinsverwaltung', 'capabilities' => 'Geplanter Funktionsumfang',
    'accounting' => 'Buchhaltung', 'payments' => 'Zahlungsverkehr', 'reason' => 'Grund der Aenderung',
    'migration_required' => 'Die Integrationsdatenbank muss zuerst eingerichtet werden.',
    'features' => ['payment_incoming_read' => 'Zahlungseingaenge pruefen', 'payment_checkout_create' => 'Zahlungsablauf simulieren', 'payment_read' => 'Zahlungsstatus pruefen', 'accounting_invoice_create_draft' => 'Rechnungsentwurf uebertragen', 'accounting_invoice_read' => 'Rechnungsstatus lesen'],
];
