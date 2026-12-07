<?php

return [
    'title' => 'Vollständiger Bexio-Abgleich',
    'scope' => 'Nur ausdrücklich freigegebene Umgebungen und verifizierte Bexio-Firmen. Geprüft werden Empfängerfelder, sämtliche Positionen, Währung, Steuer und Betrag. Keine Rechnungsfreigabe, E-Mail oder Zahlung.',
    'environment' => 'Dieser Übertragungsweg ist für diese Umgebung oder diesen Verein nicht freigegeben.',
    'claim_exists' => 'Ein Übertragungsauftrag besteht bereits. Nur lesend prüfen; keine erneute Anlage.',
    'no_claim' => 'Für diese Rechnung besteht kein Auftrag dieses Übertragungswegs.',
    'changed' => 'Rechnung, Berechnungsgrundlagen oder Verbindung wurden geändert. Erneut prüfen.',
    'recipient_changed' => 'Die Bexio-Empfängerfelder stimmen nicht mit der bestätigten lokalen Zuordnung überein.',
    'transaction' => 'Die externe Übertragung benötigt einen dauerhaft gespeicherten Ausführungsauftrag.',
    'incomplete' => 'Die Suche ist nicht vollständig. Wiederholung der Anlage bleibt gesperrt.',
    'attention' => 'Übertragung nicht vollständig bestätigt. Den bestehenden Auftrag lesend prüfen; keine erneute Anlage.',
    'state' => ['verified' => 'Empfänger, Positionen und Betrag bestätigt', 'mismatch' => 'Abweichung erkannt',
        'uncertain' => 'Ausgang unklar; nur lesend prüfen', 'unresolved' => 'Nicht eindeutig gefunden; keine erneute Anlage',
        'local_changed' => 'Lokaler Stand geändert; frühere Bestätigung ungültig'],
    'mismatch' => ['identity' => 'Rechnungsidentität', 'recipient' => 'Rechnungsempfänger', 'currency' => 'Währung',
        'tax' => 'Steuermodus', 'status' => 'Bexio-Entwurfsstatus', 'dates' => 'Rechnungsdaten', 'amount' => 'Betrag, Steuer oder Rundung', 'positions' => 'Rechnungspositionen'],
];
