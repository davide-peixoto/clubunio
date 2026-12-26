<?php

namespace App\ClubUnio\Services;

/** Guide shortcuts only. Neither the route nor this index grants module access. */
final class SupportModuleContext
{
    private const APP = [
        'Chat' => ['chat', 'translation', 'child_chat_consent'],
        'ChatUebersetzung' => ['translation', 'chat'],
        'Spesen' => ['expense', 'expense_match_rules', 'shared_expense_receipts', 'expense_review_accounting'],
        'Mitglieder' => ['members', 'representative_access', 'representatives_billing', 'wallet', 'privacy_requests'],
        'MitgliederAnmeldungen' => ['registrations', 'membership', 'registration_access'],
        'Teams' => ['teams', 'team_push_delivery', 'push'],
        'Teamplanung' => ['planning', 'training_changes', 'events', 'event_checkin', 'team_push_delivery', 'federation_status'],
        'Trainingsplaner' => ['training', 'training_changes', 'ai_features'],
        'Platzverfugbarkeit' => ['facilities', 'sports_facility_sections'],
        'Anlagenstatus' => ['facilities', 'sports_facility_sections'],
        'Platzreservationen' => ['reservations', 'facilities'],
        'BusReservationen' => ['reservations', 'keyboxes'],
        'Dokumente' => ['documents', 'invoice_history', 'invoice_payment_tests'],
        'Sponsorenlauf' => ['sponsor_run'],
        'Penalty' => ['challenge'],
        'Clubhaus' => ['clubhouse_requests'],
        'Material' => ['material_inventory'],
    ];

    /** @return array<string,list<string>> Subset of the current localized, filtered FAQ. */
    public function appIndex(array $faq): array
    {
        $keys = array_keys($faq);

        return array_filter(array_map(
            static fn (array $topics) => array_values(array_intersect($topics, $keys)),
            self::APP
        ));
    }

    /** @return array{url:string,label:string} */
    public function link(string $target): array
    {
        $link = ['url' => $target, 'label' => trans('support.title')];
        $key = $this->webTopic(request()->route()?->getName() ?? '');
        if ($key === null) {
            return $link;
        }

        $locale = app()->getLocale();
        try {
            // Avoid loading every guide and checking its media files on each module page.
            $published = app(HelpLibrary::class)->published($locale, 'web', $key)
                ?? app(SupportKnowledge::class)->articles($locale, 'web');
        } catch (\Illuminate\Database\QueryException|\JsonException $error) {
            report($error);

            return $link;
        }
        $title = $published[$key]['title'] ?? null;
        if (is_string($title) && trim($title) !== '') {
            $link['url'] .= '?tab=knowledge&surface=web#faq-'.$key;
            $link['label'] .= ' · '.$title;
        }

        return $link;
    }

    public function webTopic(string $route): ?string
    {
        // Only named routes. Never forward record IDs, search terms or request parameters.
        if (preg_match('/^filament\.clubunio\.resources\.([a-z-]+)\.(index|edit|create|view)$/D', $route, $parts)) {
            return match ($parts[1]) {
                'members', 'member-change-requests', 'unassigned-members', 'passive-members' => 'members',
                'registrations' => $parts[2] === 'index' ? 'registration_list' : 'admission_process',
                'families', 'family-members' => 'families',
                'member-documents', 'document-types' => 'documents',
                'billing-recipients' => 'representatives_billing',
                'account-member-links', 'tenant-accounts', 'access-profiles' => 'access',
                'mobile-module-releases' => 'module_management',
                'mobile-keyboxes', 'bus-keyboxes' => 'keyboxes',
                'teams', 'team-staff', 'team-players' => 'teams',
                'staff-functions', 'technical-leads', 'club-functions' => 'staff_functions',
                'seasons', 'team-seasons' => 'season',
                'training-slots', 'training-options', 'legacy-training-plans' => 'training',
                'competitions', 'football-clubs' => 'competitions',
                'field-availabilities', 'facility-statuses' => 'facilities',
                'club-events' => 'events',
                'announcements', 'mobile-app-announcements' => 'announcements',
                'message-templates' => 'message_templates',
                'signage-notices' => 'signage',
                'team-materials', 'material-receipts', 'legacy-material-receipts' => 'material_returns',
                'banks' => 'payment_setup',
                'expenses' => $parts[2] === 'view' ? 'expense_review_accounting' : 'expense',
                'expense-types', 'expense-rounds', 'expense-statuses' => 'expense',
                'contribution-prices', 'contribution-rules' => 'contributions',
                'invoices' => $parts[2] === 'view' ? 'invoice_history' : 'billing',
                'credit-notes', 'customer-credits', 'refunds', 'open-invoices' => 'billing',
                'bexio-catalog-entries' => 'accounting_integrations',
                'member-reports', 'staff-reports', 'family-reports', 'player-reports',
                'bank-account-reports', 'payment-reports', 'key-reports' => 'reports',
                'countries', 'genders', 'game-types', 'qualifications', 'lookup-translations',
                'member-statuses', 'member-types', 'registration-statuses', 'status-styles',
                'invoice-categories', 'invoice-workflow-statuses', 'invoice-line-statuses',
                'invoice-statuses', 'financial-adjustment-statuses' => 'catalogs',
                default => null,
            };
        }

        if (str_starts_with($route, 'filament.clubunio.pages.')) {
            return match (substr($route, strlen('filament.clubunio.pages.'))) {
                'notification-center' => 'notifications',
                'work-inbox', 'team-tasks' => 'work_inbox',
                'my-profile' => 'profile',
                'my-club' => 'tenants',
                'approval-center' => 'approval_context',
                'migration-reviews' => 'migration_reviews',
                'season-planning' => 'season',
                'team-planning', 'planning-conflicts' => 'planning',
                'bus-reservations', 'pitch-planning' => 'reservations',
                'sfv-competitions' => 'competitions',
                'veo-planning' => 'veo',
                'contribution-preview' => 'contribution_decisions',
                'bexio-reconciliation', 'bexio-dispatch-trials', 'bexio-sandbox', 'integrations.erpnext' => 'accounting_integrations',
                'synchronisation' => 'synchronisation',
                'document-series' => 'document_series',
                'sponsor-runs', 'sponsor-run-billing' => 'sponsor_runs',
                'api-integrations' => 'integrations',
                'chats' => 'chat',
                'backoffice-assistant' => 'ai_features',
                'ai-settings' => 'ai_management',
                'campaigns' => 'campaigns',
                'social-media', 'social-media.insights' => 'social',
                'signage-preview' => 'signage',
                'material-returns' => 'material_returns',
                'material-inventory' => 'material_stocktaking',
                'clubhouse' => 'clubhouse_menu_import',
                'clubhouse-requests' => 'clubhouse_requests',
                'configuration' => 'catalogs',
                default => null,
            };
        }

        return match (preg_replace('/^clubunio\.workspace\./', 'clubunio.', $route)) {
            'clubunio.platform.owner', 'clubunio.platform.index', 'clubunio.platform.show',
            'clubunio.platform.operations', 'clubunio.platform.onboarding', 'clubunio.platform.provisioning',
            'clubunio.platform.monitoring', 'clubunio.platform.users' => 'owner_workspace',
            'clubunio.platform.profile', 'clubunio.portal.profile' => 'profile',
            'clubunio.platform.smtp', 'clubunio.platform.integrations' => 'provider_settings',
            'clubunio.platform.erpnext', 'clubunio.platform.erp-setup' => 'accounting_integrations',
            'clubunio.platform.ai-workspace', 'clubunio.platform.ai' => 'ai_management',
            'clubunio.platform.ai-billing' => 'ai_costs',
            'clubunio.portal.login' => 'login',
            'clubunio.portal.members', 'clubunio.portal.member.edit', 'clubunio.portal.member.association' => 'members',
            'clubunio.portal.member.document' => 'documents',
            'clubunio.portal.sponsor-runs', 'clubunio.portal.sponsor-run' => 'sponsor_runs',
            'clubunio.portal.material.index', 'clubunio.portal.material.show' => 'material_inventory',
            'clubunio.portal.clubhouse', 'clubunio.portal.clubhouse.requests' => 'clubhouse_requests',
            'clubunio.portal.announcement', 'clubunio.portal.announcements' => 'announcements',
            'clubunio.portal.invoice', 'clubunio.portal.invoices' => 'invoice_history',
            'clubunio.portal.banks' => 'payment_setup',
            'clubunio.portal.expense', 'clubunio.portal.expenses', 'clubunio.portal.expense.create' => 'expense',
            'clubunio.portal.notifications' => 'notifications',
            'clubunio.portal.registrations' => 'registration_list',
            'clubunio.portal.registration', 'clubunio.portal.registration.process' => 'admission_process',
            'clubunio.bus.index', 'clubunio.bus.create', 'clubunio.bus.show', 'clubunio.bus.edit',
            'clubunio.bus.assignment', 'clubunio.bus.options' => 'reservations',
            'clubunio.training.index', 'clubunio.training.create', 'clubunio.training.show' => 'training',
            'clubunio.planning.sfv', 'clubunio.planning.sfv.form' => 'competitions',
            'clubunio.planning.calendar' => 'help_and_calendar',
            'clubunio.planning.series' => 'team_automation',
            'clubunio.planning.index', 'clubunio.planning.show', 'clubunio.planning.create',
            'clubunio.planning.edit', 'clubunio.planning.absences', 'clubunio.planning.options' => 'planning',
            default => null,
        };
    }
}
