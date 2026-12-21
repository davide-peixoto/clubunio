<?php

return [
    'in_progress' => 'Für diesen Spesenbeleg ist ein automatischer Buchhaltungsauftrag vorhanden.',
    'bexio_bank_account' => 'Für den Bexio-Entwurf ist ein gültiges aktives Empfängerkonto auf dem Spesenbeleg erforderlich.',
    'bexio_payment_address' => 'Für die Zahlungsangaben im Bexio-Entwurf ist eine vollständige Empfängeradresse erforderlich.',
    'states' => [
        'queued' => 'Buchhaltungsübertragung vorgemerkt',
        'sending' => 'Buchhaltungsübertragung gestartet',
        'checking' => 'Buchhaltungsübertragung wird abgeglichen',
        'attention' => 'Buchhaltungsübertragung prüfen',
        'paid' => 'Buchhaltungsabgleich abgeschlossen',
    ],
];
