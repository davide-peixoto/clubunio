<?php

namespace App\ClubUnio\Services;

use Illuminate\Support\Str;
use UnexpectedValueException;

/** Parse only the published planning tables. Never interpret Markdown as HTML or open a linked file. */
final class ProductPlan
{
    private const STATES = [
        'Prüfen'=>'review', 'Abnahme'=>'accept', 'Wartet'=>'waiting', 'Entscheid'=>'decision',
        'Geplant'=>'planned', 'Empfehlung'=>'proposal', 'Gesperrt'=>'blocked', 'Erledigt'=>'done',
    ];
    private const STAGES = [
        'PROD'=>'prod', 'Umgesetzt'=>'built', 'Test / Pilot'=>'pilot', 'Betreiber'=>'operator',
        'Geplant'=>'planned', 'ERP-Basis'=>'erp', 'Zusatz-App'=>'addon', 'Unbelegt'=>'unknown',
        'In Klärung'=>'pending', 'Gesperrt'=>'blocked',
    ];

    public function __construct(private readonly ?string $directory = null) {}

    public function read(): array
    {
        $snapshot = storage_path('clubunio-product/plan.json');
        if ($this->directory === null && (is_file($snapshot) || !app()->environment('local','testing'))) {
            return $this->decode($this->source($snapshot));
        }
        $dir = $this->directory ?? base_path('outputs/ClubUnio-Planung');
        return $this->decode(json_encode([
            'plan'=>$this->source($dir.'/Pendenzen.md'),
            'checked'=>trim($this->source($dir.'/Abgleich.txt')),
            'roadmap'=>$this->source(base_path('deploy/CLUBUNIO-PRODUKTROADMAP.md')),
            'catalog'=>$this->source(base_path('deploy/CLUBUNIO-FUNKTIONSKATALOG.md')),
        ], JSON_THROW_ON_ERROR));
    }

    public function decode(string $json): array
    {
        $input = json_decode($json, true, 4);
        $this->requireValid(is_array($input) && count($input) === 4 && strlen($json) <= 4_000_000);
        foreach (['plan','checked','roadmap','catalog'] as $key) {
            $this->requireValid(is_string($input[$key] ?? null));
        }
        $checked = $input['checked'];
        $this->requireValid(preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?Z$/D', $checked)
            && strtotime($checked) !== false && strtotime($checked) <= time() + 300);
        $result = $this->parse($input['plan'], $input['roadmap'], $input['catalog']);
        $result['checked'] = strtotime($checked);

        return $result;
    }

    private function source(string $file): string
    {
        $this->requireValid(is_file($file) && is_readable($file) && filesize($file) <= 4_000_000);
        $content = file_get_contents($file);
        $this->requireValid(is_string($content) && mb_check_encoding($content, 'UTF-8'));

        return $content;
    }

    private function requireValid(bool $valid): void
    {
        if (!$valid) {
            throw new UnexpectedValueException('Invalid or missing product planning data.');
        }
    }

    private function date(string $text): string
    {
        $this->requireValid((bool) preg_match('/\b(\d\d)\.(\d\d)\.(\d{4})\b/', $text, $match)
            && checkdate((int) $match[2], (int) $match[1], (int) $match[3]));

        return $match[0];
    }

    private function cells(string $line, int $count): array
    {
        $cells = array_map('trim', explode('|', substr($line, 1, -1)));
        $this->requireValid(str_ends_with($line, '|') && count($cells) === $count);

        return $cells;
    }

    private function modules(string $roadmap, string $catalog): array
    {
        $modules = [];
        foreach (preg_split('/\R/u', $roadmap) as $line) {
            if (preg_match('/^\| (\d+) \| \[([^\]]+)\]\(#modul-\1\)/', $line, $m)) {
                [$id, , $phase, $area, $packages] = $this->cells($line, 5);
                $this->requireValid(!isset($modules[$id]) && ctype_digit($phase));
                $modules[$id] = compact('id', 'phase', 'area', 'packages') + [
                    'title'=>$m[2], 'features'=>[], 'counts'=>[], 'open'=>0, 'urgent'=>0,
                ];
            }
        }

        $id = null;
        foreach (preg_split('/\R/u', $catalog) as $line) {
            if (preg_match('/^\| (\d+) · \[.*\]\(#modul-\d+\) \| (\d+) \| (.+) \|$/u', $line, $m)) {
                $number = (int) $m[1];
                $this->requireValid(isset($modules[$number]));
                $modules[$number]['expected'] = (int) $m[2];
                $modules[$number]['summary'] = $m[3];
            } elseif (preg_match('/^### (\d+)\. /', $line, $m)) {
                $id = (int) $m[1];
                $this->requireValid(isset($modules[$id]));
            } elseif ($id && str_starts_with($line, '| ') && !preg_match('/^\| (Stand \||---)/', $line)) {
                [$raw, $title, $scope] = $this->cells($line, 4);
                $stage = self::STAGES[$raw] ?? null;
                $this->requireValid($stage !== null);
                $modules[$id]['features'][] = compact('stage', 'title', 'scope');
                $modules[$id]['counts'][$stage] = ($modules[$id]['counts'][$stage] ?? 0) + 1;
            }
        }
        foreach ($modules as $module) {
            $this->requireValid(count($module['features']) === ($module['expected'] ?? null));
        }

        return [$modules, $this->date($catalog)];
    }

    private function parse(string $source, string $roadmap, string $catalog): array
    {
        [$modules, $catalogDate] = $this->modules($roadmap, $catalog);
        $this->requireValid((bool) preg_match('/Arbeitsstand vom ([\d.]+)/', $source, $date));
        $date = $this->date($date[1]);
        $tasks = $phases = $calendar = $groups = $focus = $chats = [];
        $section = $group = '';
        preg_match_all('/^\[(C\d+)\]: (codex:\/\/threads\/[a-f0-9-]+) "([^"\r\n]+)"\r?$/m', $source, $refs, PREG_SET_ORDER);
        foreach ($refs as [, $key, $url, $label]) {
            $this->requireValid(Str::isUuid(substr($url, strlen('codex://threads/'))) && !isset($chats[$key]));
            $chats[$key] = compact('url', 'label');
        }
        $headers = 0;
        foreach (preg_split('/\R/u', $source) as $line) {
            if (str_starts_with($line, '## ')) {
                $section = substr($line, 3);
                $headers = 0;
            } elseif (str_starts_with($line, '### ') && $section === 'Pendenzenregister') {
                $group = substr($line, 4);
                $headers = 0;
                $groups[Str::slug($group)] = $group;
            } elseif ($section === 'Entscheid für die nächste Runde' && preg_match('/^\*\*(.+?)\*\*\s*(.+)/u', $line, $m)) {
                $focus[] = [$m[1], $m[2]];
            } elseif (str_starts_with($line, '| ') && $headers++ >= 2) {
                if ($section === 'Wiedervorlagen') {
                    $calendar[] = $this->cells($line, 3);
                } elseif ($section === 'Roadmap') {
                    $phases[count($phases)+1] = $this->cells($line, 4);
                } elseif ($section === 'Pendenzenregister') {
                    [$id, $priority, $raw, $numbers, $owner, $title, $fact, $action, $links] = $this->cells($line, 9);
                    $status = self::STATES[$raw] ?? null;
                    $this->requireValid($group !== '' && $status !== null && preg_match('/^[A-Z]{2}-\d+$/D', $id)
                        && !isset($tasks[$id]) && preg_match('/^P[0-3]$/D', $priority) && $title !== '');
                    $ids = $numbers === '–' ? [] : array_unique(array_map('trim', explode(',', $numbers)));
                    foreach ($ids as $number) {
                        $this->requireValid(isset($modules[$number]));
                        if ($status !== 'done') {
                            $modules[$number]['open']++;
                            if ($priority === 'P0') $modules[$number]['urgent']++;
                        }
                    }
                    preg_match_all('/\[(C\d+)\]/', $links, $matches);
                    $refs = array_unique($matches[1]);
                    $this->requireValid($refs !== [] && !array_diff($refs, array_keys($chats)));
                    $tasks[$id] = compact('id', 'priority', 'status', 'ids', 'owner', 'title', 'fact', 'action', 'refs', 'group');
                }
            }
        }
        $this->requireValid($modules && $tasks && $calendar && $phases);
        foreach ($modules as $module) {
            $this->requireValid(isset($phases[$module['phase']]));
        }

        return compact('date', 'catalogDate', 'modules', 'tasks', 'phases', 'calendar', 'focus', 'chats', 'groups')
            + ['states'=>array_values(self::STATES), 'stages'=>array_values(self::STAGES)];
    }
}
