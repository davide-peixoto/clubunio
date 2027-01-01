<?php

namespace App\ClubUnio\Http;

use App\ClubUnio\Services\ProductLicenses;
use App\ClubUnio\Services\ProductPlan;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

final class PlatformProductController
{
    public function __invoke(Request $request, ProductPlan $plan, ProductLicenses $licenses)
    {
        $actor = $request->user(PlatformOidcController::guard($request));
        try {
            $data = $plan->read();
            $board = app(\App\ClubUnio\Services\ProductBoard::class);
            if ($board->enabled() && $request->getSchemeAndHttpHost()==='https://app.clubunio.com') {
                try {
                    $data = $board->live($data);
                } catch (\RuntimeException) {
                    $data['boardOffline'] = true;
                }
            }
        } catch (UnexpectedValueException) {
            return response()->view('clubunio.platform.product', ['actor'=>$actor, 'unavailable'=>true], 503);
        }

        $filters = $request->validate([
            'tab'=>['nullable','string','in:tasks,modules,roadmap,licenses'],
            'q'=>'nullable|string|max:100',
            'module'=>['nullable','integer',Rule::in(array_keys($data['modules']))],
            'priority'=>'nullable|string|in:P0,P1,P2,P3',
            'state'=>['nullable','string',Rule::in(['all','open',...$data['states']])],
            'group'=>['nullable','string',Rule::in(array_keys($data['groups']))],
            'stage'=>['nullable','string',Rule::in($data['stages'])],
            'phase'=>['nullable','integer',Rule::in(array_keys($data['phases']))],
            'plan'=>['nullable','string',Rule::in(['unassigned',...array_keys(config('clubunio-licenses'))])],
        ]);
        $tab = $filters['tab'] ?? 'tasks';
        $q = trim($filters['q'] ?? '');
        $state = $filters['state'] ?? 'open';
        $module = (string) ($filters['module'] ?? '');
        $priority = $filters['priority'] ?? '';
        $group = $filters['group'] ?? '';
        $stage = $filters['stage'] ?? '';
        $phase = (string) ($filters['phase'] ?? '');
        $package = $filters['plan'] ?? '';
        $matches = static fn (...$parts) => $q === '' || mb_stripos(implode(' ', $parts), $q) !== false;
        $open = array_filter($data['tasks'], fn ($t) => !in_array($t['status'],['done','cancelled'],true));
        $data['doneCount'] = count(array_filter($data['tasks'], fn ($t) => $t['status'] === 'done'));
        $priorities = array_count_values(array_column($open, 'priority'));
        $stats = ['tasks'=>count($open), 'modules'=>count($data['modules']),
            'roadmap'=>count($data['phases']), 'licenses'=>null];
        $rows = [];
        $licenseData = [];
        if ($tab === 'tasks') {
            foreach ($data['tasks'] as $t) {
                if ($state === 'open' ? !isset($open[$t['id']]) : ($state !== 'all' && $state !== $t['status'])) continue;
                if ($priority && $t['priority'] !== $priority) continue;
                if ($group && $t['group'] !== $data['groups'][$group]) continue;
                if ($module && !in_array($module, $t['ids'], true)) continue;
                $titles = array_map(fn ($id) => $data['modules'][$id]['title'], $t['ids']);
                if ($matches($t['title'], $t['id'], $t['owner'], $t['fact'], $t['action'], ...$titles)) $rows[] = $t;
            }
            usort($rows, fn ($a, $b) => [$a['status']==='done', $a['priority']] <=> [$b['status']==='done', $b['priority']]);
        } elseif ($tab === 'modules' || $tab === 'licenses') {
            $licenseData = $licenses->snapshot($data['modules']);
            $stats['licenses'] = count($licenseData['clubs']);
            if ($tab === 'modules') {
                foreach ($data['modules'] as $id => $item) {
                    if ($module && $module !== (string) $id) continue;
                    if ($phase && $phase !== $item['phase']) continue;
                    if ($stage && !isset($item['counts'][$stage])) continue;
                    if (!$matches($id, $item['title'], $item['summary'], $item['area'], $item['packages'],
                        ...array_column($item['features'], 'title'), ...array_column($item['features'], 'scope'))) continue;
                    $rows[$id] = $item;
                }
            } else {
                foreach ($licenseData['clubs'] as $club) {
                    if ($module && !isset($club['ids'][$module])) continue;
                    if ($package && $package !== $club['plan']) continue;
                    if ($matches($club['name'], $club['plan'], ...array_values($club['ids']), ...$club['other'])) $rows[] = $club;
                }
            }
        }

        return view('clubunio.platform.product', $data + $licenseData + compact(
            'actor','rows','stats','priorities','filters','tab','q','state','priority','group','module','phase','stage','package'
        ));
    }
}
