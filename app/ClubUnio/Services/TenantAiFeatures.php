<?php

namespace App\ClubUnio\Services;

final class TenantAiFeatures
{
    public const ALL = ['expense_ocr', 'training_plan', 'assistant', 'chat_translate', 'chat_correct', 'chat_friendly', 'chat_shorten', 'chat_check', 'clubhouse_menu_import', 'clubhouse_menu_image', 'support_help', 'import_mapping', 'knowledge_manage'];
    public const ROLES = ['admin', 'office', 'trainer', 'technical_lead', 'member', 'parent', 'clubhouse', 'profile'];

    public static function task(string $feature): string
    {
        abort_unless(in_array($feature, self::ALL, true), 422);
        return match ($feature) {
            'expense_ocr' => 'expense', 'training_plan' => 'training',
            'clubhouse_menu_import', 'clubhouse_menu_image' => 'clubhouse',
            'assistant', 'import_mapping', 'support_help' => 'assistant',
            default => 'mobile',
        };
    }
}
