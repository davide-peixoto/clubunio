<?php

return [
    'saferpay_preview' => [
        'title' => 'Saferpay-Zahlungsablauf simulieren',
        'description' => 'Synthetischer Test ueber CHF 10.00: Initialisierung, Autorisierung und Erfassung. Keine echte Zahlung, Rechnungsbuchung oder externe Verbindung.',
        'scenario' => 'Testfall', 'start' => 'Saferpay-Simulation starten',
        'result' => 'Saferpay-Simulation abgeschlossen: :status. Es wurde keine Zahlung ausgefuehrt.',
        'steps' => ':count simulierte API-Schritte.',
        'connection_required' => 'Zuerst eine Saferpay-Simulationsverbindung fuer diesen Verein aktivieren.',
        'scenarios' => ['initialized' => 'Initialisiert', 'authorized' => 'Autorisiert', 'captured' => 'Erfasst',
            'already_captured' => 'Bereits erfasst', 'pending' => 'Ausstehend', 'cancelled' => 'Abgebrochen', 'failed' => 'Fehler'],
    ],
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
