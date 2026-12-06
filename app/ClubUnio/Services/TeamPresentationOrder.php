<?php

namespace App\ClubUnio\Services;

/** Presentation only: these priorities never grant trainer or member permissions. */
final class TeamPresentationOrder
{
    public static function staffPriority(?object $function): int
    {
        $code = strtoupper(trim($function->code ?? ''));
        if (in_array($code, ['TRAINER', 'HEAD_COACH', 'HEAD_TRAINER', 'COACH'], true)) return 0;
        if (in_array($code, ['ASSISTANT_TRAINER', 'TRAINER_ASSISTANT', 'ASSISTANT_COACH'], true)) return 1;
        $name = mb_strtolower(trim($function->name ?? ''));
        if (in_array($name, ['trainer', 'trainerin', 'cheftrainer', 'cheftrainerin', 'head coach', 'head trainer', 'coach'], true)) return 0;
        if (in_array($name, ['assistenztrainer', 'assistenztrainerin', 'assistentstrainer', 'assistentstrainerin', 'assistenttrainer', 'assistant trainer', 'assistant coach', 'co-trainer', 'cotrainer', 'co trainer', 'assistent'], true)) return 1;
        return 2;
    }

    public static function automaticTeamOrder(string $name): int
    {
        $name = mb_strtolower(trim($name));
        if (preg_match('/^(verwaltung|vorstand|administration|management|backoffice|office)\b/u', $name)) return 9000;
        if (preg_match('/^(senioren?|veteranen?|veterans?|masters)\b/u', $name)) {
            preg_match('/\d+/', $name, $age);
            return 4000 + min(999, (int) ($age[0] ?? 0));
        }
        if (preg_match('/^(?:junior(?:en|innen)?\s*)?(?:u|ff)[ -]?(\d{1,2})(?:\b|[a-z])/u', $name, $match)
            && (int) $match[1] >= 4 && (int) $match[1] <= 23) return 2000 + (30 - (int) $match[1]) * 10;
        if (preg_match('/^(?:junior(?:en|innen)?\s+)?([a-g])(?:\d{1,2})?[a-z]?(?:[ -]*junior(?:en|innen)?\b|$)/u', $name, $match)) {
            $ages = ['a' => 19, 'b' => 17, 'c' => 15, 'd' => 13, 'e' => 11, 'f' => 9, 'g' => 7];
            return 2000 + (30 - $ages[$match[1]]) * 10;
        }
        if (preg_match('/^(?:\d+(?:te|st|nd|rd|th|e|er)?[. ]|aktive?\b|active\b|herren\b|damen\b|frauen\b|männer\b|men\b|women\b|first team\b)/u', $name)) {
            preg_match('/\d+/', $name, $number);
            return 1000 + min(99, (int) ($number[0] ?? 0)) * 10;
        }
        return 5000;
    }

    public static function compareStaff(array $a, array $b): int
    {
        foreach (['StaffDisplayPriority' => 2, 'StaffFunctionOrder' => 0] as $key => $default) {
            $difference = ((int) ($a[$key] ?? $default)) <=> ((int) ($b[$key] ?? $default));
            if ($difference !== 0) return $difference;
        }
        foreach (['Nachname', 'Vorname'] as $key) {
            $difference = strnatcasecmp(mb_strtolower($a[$key] ?? ''), mb_strtolower($b[$key] ?? ''));
            if ($difference !== 0) return $difference;
        }
        return ((int) ($a['MitgliederID'] ?? 0) <=> (int) ($b['MitgliederID'] ?? 0))
            ?: ((int) ($a['TeamStaffID'] ?? 0) <=> (int) ($b['TeamStaffID'] ?? 0));
    }
}
