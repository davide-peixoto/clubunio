<?php
return [
    'title' => 'Beitrag bei Eintritt', 'policy' => 'Eintrittsbeiträge je Saison', 'approve' => 'Beitrag ausdrücklich freigeben',
    'mode_label' => 'Beitragsentscheid', 'percentage' => 'Prozentsatz', 'fixed_amount' => 'Fixbetrag (CHF)', 'partner' => 'Kooperationsverein',
    'reduced_from' => 'Reduzierter Beitrag ab Eintrittsdatum', 'reduced_percent' => 'Reduzierter Prozentsatz', 'family_mode' => 'Familienrabatt und Eintrittsreduktion',
    'strongest' => 'Nur günstigere Regel anwenden', 'combine' => 'Familienrabatt zusätzlich abziehen', 'pending' => 'Beitragsfreigabe ausstehend', 'approved' => 'Beitragsentscheid freigegeben',
    'mode' => ['standard' => 'Saisonregel (100 % / reduzierter Eintritt)', 'percentage' => 'Individueller Prozentsatz', 'fixed' => 'Individueller Fixbetrag', 'cooperation' => 'Kooperation: kein Beitrag'],
    'errors' => ['invalid_cutoff' => 'Der Stichtag muss innerhalb der ausgewählten Saison liegen.', 'stale' => 'Die Beitragsgrundlagen wurden inzwischen geändert. Bitte erneut prüfen.',
        'invalid_fields' => 'Diese Beitragsfelder sind nicht erlaubt.', 'license_pending' => 'Vor der Beitragsfreigabe muss die Lizenz bestätigt oder ausdrücklich als nicht erforderlich dokumentiert sein.',
        'already_invoiced' => 'Ein Beitrag wurde bereits verrechnet. Er bleibt unverändert; für eine Anpassung den bestehenden Rechnungsentscheid verwenden.',
        'snapshot_missing' => 'Der ursprüngliche freigegebene Beitragsnachweis fehlt. Bitte die Rechnung fachlich prüfen; es wird nichts neu berechnet.',
        'snapshot_mismatch' => 'Die Beitragsrechnung stimmt nicht mit dem ursprünglichen freigegebenen Beitragsnachweis überein. Bitte vor Freigabe oder Übertragung prüfen.',
        'ambiguous_admission' => 'Mehrere Aufnahmen für dieses Mitglied in dieser Saison: bitte zuerst prüfen.', 'approval_pending' => 'Der saisonbezogene Beitragsentscheid muss ausdrücklich freigegeben werden.',
        'exempt_complete' => 'Kein Beitrag geschuldet. Der Entscheid ist dokumentiert; es wird keine Nullrechnung erstellt.', 'fixed_exceeds_base' => 'Der Fixbetrag übersteigt den regulären Beitrag. Bitte den Beitragsentscheid prüfen.'],
];
