<?php
return [
    'title' => 'Integrationen', 'intro' => 'Verbindungen und Funktionen zentral pro Verein verwalten.',
    'simulation_only' => 'DEV-Simulation: keine echten Zahlungen oder externen Buchungen. Bereit bedeutet ausschliesslich fuer Simulationen eingerichtet.',
    'status' => 'Status', 'disabled' => 'Deaktiviert', 'ready' => 'Simulation bereit', 'save' => 'Speichern',
    'saved' => 'Verbindung gespeichert.', 'back' => 'Zur Vereinsverwaltung', 'capabilities' => 'Geplanter Funktionsumfang',
    'accounting' => 'Buchhaltung', 'payments' => 'Zahlungsverkehr', 'reason' => 'Grund der Aenderung',
    'migration_required' => 'Die Integrationsdatenbank muss zuerst eingerichtet werden.',
    'features' => ['payment_incoming_read' => 'Zahlungseingaenge pruefen', 'payment_checkout_create' => 'Zahlungsablauf simulieren', 'payment_read' => 'Zahlungsstatus pruefen', 'accounting_invoice_create_draft' => 'Rechnungsentwurf uebertragen', 'accounting_invoice_read' => 'Rechnungsstatus lesen'],
];
