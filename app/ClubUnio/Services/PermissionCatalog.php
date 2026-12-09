<?php

namespace App\ClubUnio\Services;

/** Stable permission identifiers, never inferred from user input or route names. */
final class PermissionCatalog
{
    public const MODULES = [
        'members' => 'Mitglieder', 'registrations' => 'Mitgliederanmeldungen',
        'member_changes' => 'Mitgliederänderungen', 'documents' => 'Dokumente',
        'families' => 'Familien', 'seasons' => 'Saisons', 'teams' => 'Mannschaften und Zuordnungen',
        'planning' => 'Teamplanung und Absenzen', 'training' => 'KI-Trainingsplanung',
        'training_slots' => 'Trainingszeiten', 'competitions' => 'Wettkämpfe und SFV',
        'invoices' => 'Rechnungen', 'expenses' => 'Spesen', 'contributions' => 'Beiträge',
        'credits' => 'Gutschriften und Rückerstattungen', 'bexio' => 'Bexio',
        'bus' => 'Busverwaltung', 'facilities' => 'Anlagen inklusive Status-Wertetabelle',
        'field_availability' => 'Platzverfügbarkeit und Bemerkungen', 'signage' => 'Signage',
        'announcements' => 'Ankündigungen', 'chat' => 'Chats', 'events' => 'Veranstaltungen',
        'sponsor_runs' => 'Sponsorenlauf',
        'team_material' => 'team_material.title',
        'material_inventory' => 'material_inventory.title',
        'clubhouse_hours' => 'clubhouse.hours_permission', 'clubhouse_menus' => 'clubhouse.menus_permission',
        'clubhouse_requests' => 'clubhouse_requests.permission',
        'reports' => 'Listen und Auswertungen', 'catalogs' => 'Stammdaten',
        'templates' => 'Nachrichtenvorlagen', 'social_media' => 'Social Media', 'tasks' => 'work_hub.tasks',
    ];

    public const FUNCTIONS = [
        'view' => 'Listen und Details anzeigen',
        'create' => 'Erfassen', 'update' => 'Bearbeiten', 'copy' => 'Kopieren',
        'deactivate' => 'Deaktivieren / Archivieren', 'restore' => 'Wiederherstellen',
        'download' => 'PDF / Anhänge öffnen und herunterladen', 'upload' => 'Anhänge hochladen',
        'export' => 'Exportieren', 'approve' => 'Prüfen / Freigeben', 'send' => 'Versenden / Veröffentlichen',
        'cancel' => 'Stornieren / Zurückziehen', 'sync' => 'Abgleich / Import ausführen',
        'transfer' => 'Saisonübernahme',
        'poll' => 'Umfragen erstellen', 'announce' => 'Vereinsnachrichten veröffentlichen',
        'moderate' => 'Gruppenmeldungen moderieren', 'groups' => 'Alle Mannschafts- und Staffchats anzeigen',
        'create_group' => 'club_chat_groups.create_permission',
        'issue' => 'team_material.issue', 'return' => 'team_material.return',
        'loss' => 'team_material.loss', 'damage' => 'team_material.damage',
        'replacement' => 'team_material.replacement', 'carryover' => 'team_material.carryover',
        'catalogs' => 'team_material.catalogs',
        'schedule' => 'Automatische Beiträge planen', 'assign' => 'work_hub.assign_right', 'complete' => 'work_hub.complete_right',
    ];

    public static function functions(string $module): array
    {
        if ($module === 'registrations') return array_intersect_key(self::FUNCTIONS, array_flip(['view', 'create', 'update', 'copy', 'deactivate', 'restore', 'download', 'upload', 'approve', 'send'])) + array_combine(
            ['sport_review', 'trial_feedback', 'accept', 'license', 'configure'],
            array_map(fn ($key) => 'registration_process.permissions.'.$key, ['sport_review', 'trial_feedback', 'accept', 'license', 'configure']));
        if ($module === 'material_inventory') return ['view' => 'material_inventory.view', 'manage' => 'material_inventory.manage', 'transfer' => 'material_inventory.transfer', 'inventory' => 'material_inventory.inventory', 'dispose' => 'material_inventory.dispose', 'season_close' => 'material_inventory.season_close'];
        if ($module === 'team_material') return array_intersect_key(self::FUNCTIONS, array_flip(['view', 'create', 'update', 'issue', 'return', 'loss', 'damage', 'replacement', 'carryover', 'catalogs']));
        if ($module === 'clubhouse_hours') return array_intersect_key(self::FUNCTIONS, array_flip(['view', 'update']));
        if ($module === 'clubhouse_menus') return array_intersect_key(self::FUNCTIONS, array_flip(['view', 'update', 'send']));
        if ($module === 'clubhouse_requests') return array_intersect_key(self::FUNCTIONS, array_flip(['view', 'create', 'update', 'approve', 'cancel', 'export']));
        if ($module === 'tasks') return array_intersect_key(self::FUNCTIONS, array_flip(['view','create','update','assign','complete','deactivate','restore']));
        if ($module === 'chat') {
            return array_intersect_key(self::FUNCTIONS, array_flip(['view', 'send', 'upload', 'download', 'poll', 'announce', 'moderate', 'groups', 'create_group']));
        }
        if ($module === 'field_availability') {
            return array_intersect_key(self::FUNCTIONS, array_flip(['view', 'update']));
        }
        $extra = match ($module) {
            'invoices', 'expenses', 'credits' => ['download', 'upload', 'export', 'approve', 'send', 'cancel', 'sync'],
            'contributions' => ['export', 'approve'],
            'registrations', 'member_changes' => ['download', 'upload', 'approve', 'send'],
            'documents' => ['download', 'upload', 'send', 'cancel', 'sync'],
            'seasons', 'teams' => ['transfer', 'export'],
            'planning', 'training', 'sponsor_runs' => ['download', 'export', 'approve', 'send', 'cancel', 'sync'],
            'competitions', 'bexio' => ['sync', 'download', 'export'],
            'reports' => ['export', 'download'],
            'announcements', 'templates', 'signage' => ['send'],
            'social_media' => ['upload', 'download', 'approve', 'send', 'schedule', 'sync'],
            'bus' => ['approve', 'cancel', 'export'],
            default => ['export'],
        };
        $keys = $module === 'reports' ? ['view', ...$extra] : ['view', 'create', 'update', 'copy', 'deactivate', 'restore', ...$extra];

        return array_intersect_key(self::FUNCTIONS, array_flip($keys));
    }

    public static function keys(): array
    {
        $keys = [];
        foreach (self::MODULES as $module => $label) {
            foreach (self::functions($module) as $function => $caption) {
                $keys[] = $module.'.'.$function;
            }
        }

        return $keys;
    }

    public static function readOnly(): array
    {
        return array_map(fn ($key) => $key.'.view', array_keys(self::MODULES));
    }
}
