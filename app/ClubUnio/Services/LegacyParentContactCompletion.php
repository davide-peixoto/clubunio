<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\{Account, Tenant};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Completes omitted legacy parent contacts; never nominates a payer or grants a login. */
final class LegacyParentContactCompletion
{
    public const OPERATION = 'legacy_missing_parent_contact_completion';

    public function snapshot(Tenant $tenant, bool $lock = false): array
    {
        $read = function (string $table) use ($tenant, $lock) {
            $q = DB::connection('clubunio')->table('clubora.'.$table)->where('tenant_id', $tenant->id)->orderBy('id');
            return ($lock ? $q->lockForUpdate() : $q)->get()->map(fn ($r) => (array) $r)->all();
        };

        $history = DB::connection('clubunio')->table('clubora.object_changes')->where('tenant_id', $tenant->id)
            ->where('object_type', 'member_representatives')->orderBy('id')->get(['object_id', 'before_value', 'after_value'])->map(fn ($r) => (array) $r)->all();
        $omitted = DB::connection('clubunio')->table('clubora.object_changes')->where('tenant_id', $tenant->id)->where('object_type', 'members')
            ->where('after_value->operation', 'parent_contact_fallback_20261202')->orderBy('id')->get(['object_id', 'after_value'])->map(fn ($r) => (array) $r)->all();
        return ['tenant_id' => (int) $tenant->id, 'today' => now('Europe/Zurich')->toDateString(), 'history' => $history, 'omitted_history' => $omitted,
            'current_ids' => app(MemberAccessService::class)->activeMembers($tenant)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'members' => $read('members'), 'representatives' => $read('member_representatives'),
            'contacts' => $read('canonical_contacts'), 'types' => $read('representative_relation_types'),
            'ledgers' => $read('representative_billing_migrations'), 'account_links' => $read('account_member_links')];
    }

    public function plan(array $s): array
    {
        $tenant = $s['tenant_id']; $current = array_fill_keys($s['current_ids'], true);
        $contacts = array_column($s['contacts'], null, 'id'); $types = array_column($s['types'], null, 'id');
        $reps = []; $ledgers = []; $relationIds = [];
        foreach ($s['representatives'] as $r) if ((int) $r['tenant_id'] === $tenant) $reps[$r['member_id']][] = $r;
        foreach ($s['ledgers'] as $r) if ((int) $r['tenant_id'] === $tenant) $ledgers[$r['member_id']][] = $r;
        foreach ($s['types'] as $r) if ((int) $r['tenant_id'] === $tenant && $r['active'] && in_array($r['code'], ['mother', 'father'], true)) $relationIds[$r['code']][] = (int) $r['id'];
        $legacyAccess = [];
        foreach ($s['account_links'] ?? [] as $l) if ((int) $l['tenant_id'] === $tenant && ($l['kind'] ?? null) === 'parent'
            && ($l['state'] ?? null) === 'approved' && ($l['source'] ?? null) === 'verified_parent_login'
            && empty($l['representative_id']) && empty($l['reviewed_by'])) $legacyAccess[(int) $l['member_id']] = true;
        $currentReps = array_column($s['representatives'], null, 'id'); $removed = []; $historicalRoles = []; $fieldReviews = [];
        foreach ($s['history'] ?? [] as $event) foreach (['before_value', 'after_value'] as $field) {
            $v = json_decode($event[$field] ?? 'null', true);
            if (!is_array($v) || empty($v['member_id'])) continue;
            if (!isset($currentReps[$event['object_id']])) $removed[(int) $v['member_id']] = true;
            $role = $types[$v['relation_type_id'] ?? 0]['code'] ?? null;
            if (in_array($role, ['mother', 'father'], true)) $historicalRoles[(int) $v['member_id']][$role] = true;
            if ($field === 'after_value' && ($v['operation'] ?? null) === self::OPERATION && isset($currentReps[$event['object_id']])) {
                $r = $currentReps[$event['object_id']]; $c = $contacts[$r['contact_id']] ?? null;
                if (!$c || (int) $c['revision'] !== 1 || (int) $r['revision'] !== 1) continue;
                $fields = [];
                foreach ($v['omitted_fields'] ?? [] as $omitted) if (in_array($omitted, ['email', 'mobile'], true) && !$this->validChannel($omitted, $c[$omitted] ?? null)) $fields[] = $omitted;
                if ($fields !== []) $fieldReviews[$r['member_id'].':'.$v['side']] = ['member_id' => (int) $r['member_id'], 'side' => $v['side'], 'fields' => $fields];
            }
        }
        $omittedParents = [];
        foreach ($s['omitted_history'] ?? [] as $event) {
            $v = json_decode($event['after_value'] ?? 'null', true);
            if (!is_array($v) || ($v['operation'] ?? null) !== 'parent_contact_fallback_20261202') continue;
            foreach ($v['unmigrated_legacy_parent_sides'] ?? [] as $side) if (in_array($side, ['mother', 'father'], true)) $omittedParents[(int) $event['object_id']][$side] = true;
        }
        $counts = ['members_scanned' => count($s['members']), 'current_members' => count($current),
            'source_parent_sides' => 0, 'existing_parent_sides_preserved' => 0, 'historical_sides_unchanged' => 0,
            'eligible' => 0, 'review' => 0, 'field_review' => 0]; $candidates = []; $review = [];
        foreach ($s['members'] as $m) {
            if ((int) $m['tenant_id'] !== $tenant) throw new \LogicException('Foreign member in parent completion snapshot');
            foreach (['mother', 'father'] as $side) {
                $source = $this->source($m, $side);
                if (implode('', array_values($source)) === '') continue;
                $counts['source_parent_sides']++;
                $own = $reps[$m['id']] ?? [];
                $sameRole = array_filter($own, fn ($r) => ($types[$r['relation_type_id']]['code'] ?? null) === $side);
                // Pending, expired and revoked relationships are deliberate existing decisions too.
                if ($sameRole !== []) { $counts['existing_parent_sides_preserved']++; continue; }
                if (!isset($current[$m['id']])) { $counts['historical_sides_unchanged']++; continue; }
                $reason = $this->sourceProblem($source);
                // The first canonical contact must not implicitly cut over a still-effective legacy login.
                if ($reason === null && $own === [] && isset($legacyAccess[$m['id']])) $reason = 'existing_legacy_access_requires_separate_cutover';
                $other = $this->source($m, $side === 'mother' ? 'father' : 'mother');
                if ($reason === null && $other['name'] !== '' && $this->name($other['name']) === $this->name($source['name'])) $reason = 'indistinguishable_parent_names';
                $history = $ledgers[$m['id']] ?? [];
                $ledger = count($history) === 1 ? $history[0] : null;
                $minor = $this->minor($m['birth_date'] ?? null, $s['today']);
                $copy = $ledger && $ledger['state'] === 'migrated' && in_array($ledger['reason'], ['copy_mother', 'copy_father'], true);
                $fallback = $ledger && $ledger['state'] === 'review' && $ledger['reason'] === 'invalid_email'
                    && isset($omittedParents[$m['id']][$side]) && ($m['billing_recipient_mode'] ?? null) === 'representative' && !empty($m['billing_representative_id']);
                $selfContact = $ledger && $own === []
                    && ($m['billing_recipient_mode'] ?? null) === 'self' && empty($m['billing_representative_id'])
                    && (($minor === false && $ledger['state'] === 'migrated' && $ledger['reason'] === 'self')
                        || ($ledger['state'] === 'review' && $ledger['reason'] === 'invalid_email'
                            && ($minor === false || ($minor === true && $source['email'] !== null && !$this->validChannel('email', $source['email'])))));
                if ($reason === null && (isset($removed[$m['id']]) || isset($historicalRoles[$m['id']][$side]))) $reason = 'previous_parent_relation_removed_or_retyped';
                if ($reason === null && !$copy && !$fallback && !$selfContact) $reason = 'no_single_parent_copy_provenance';
                $anchor = null;
                if ($reason === null && ($copy || $fallback)) {
                    $anchorId = $copy ? $ledger['selected_representative_id'] : $m['billing_representative_id'];
                    foreach ($own as $r) if ((int) $r['id'] === (int) $anchorId) $anchor = $r;
                    $contact = $anchor ? ($contacts[$anchor['contact_id']] ?? null) : null;
                    $type = $anchor ? ($types[$anchor['relation_type_id']] ?? null) : null;
                    $anchorSide = $copy ? substr($ledger['reason'], 5) : ($type['code'] ?? null);
                    if (!$anchor || !$contact || !$type || (int) $contact['tenant_id'] !== $tenant || (int) $type['tenant_id'] !== $tenant
                        || $type['code'] !== $anchorSide || !in_array($anchorSide, ['mother', 'father'], true) || !$type['active'] || $anchorSide === $side
                        || $anchor['state'] !== 'approved' || !$anchor['is_legal'] || $contact['kind'] !== 'person'
                        || (!empty($anchor['valid_from']) && substr($anchor['valid_from'], 0, 10) > $s['today'])
                        || (!empty($anchor['valid_until']) && substr($anchor['valid_until'], 0, 10) < $s['today'])
                        || ($copy && !$this->same($this->source($m, $anchorSide), $contact))) $reason = 'existing_parent_changed_or_unavailable';
                    elseif ($this->name($source['name']) === $this->name($contact['name'])) $reason = 'indistinguishable_parent_names';
                }
                if ($reason === null && count($relationIds[$side] ?? []) !== 1) $reason = 'missing_or_ambiguous_relation_type';
                if ($reason === null) foreach ($own as $r) {
                    $c = $contacts[$r['contact_id']] ?? null;
                    if ($c && $this->name($source['name']) === $this->name($c['name'])) { $reason = 'contact_already_recorded_under_another_relation'; break; }
                }
                if ($reason !== null) {
                    $counts['review']++; $review[] = ['member_id' => (int) $m['id'], 'side' => $side, 'reason' => $reason]; continue;
                }
                $contact = $source; $omitted = [];
                foreach (['email', 'mobile'] as $field) if ($source[$field] !== null && !$this->validChannel($field, $source[$field])) { $contact[$field] = null; $omitted[] = $field; }
                if ($omitted !== []) $fieldReviews[$m['id'].':'.$side] = ['member_id' => (int) $m['id'], 'side' => $side, 'fields' => $omitted];
                $candidates[] = ['member_id' => (int) $m['id'], 'side' => $side, 'relation_type_id' => $relationIds[$side][0],
                    'contact' => $contact, 'omitted_fields' => $omitted, 'legacy_source_sha256' => hash('sha256', json_encode($source, JSON_THROW_ON_ERROR)),
                    'is_legal' => $minor === true, 'anchor_id' => $anchor ? (int) $anchor['id'] : null, 'ledger_id' => (int) $ledger['id']];
                $counts['eligible']++;
            }
        }

        $fieldReviews = array_values($fieldReviews); $counts['field_review'] = count($fieldReviews);
        return compact('counts', 'candidates', 'review', 'fieldReviews');
    }

    public function preview(Tenant $tenant, bool $lock = false): array
    {
        $s = $this->snapshot($tenant, $lock);
        $plan = $this->plan($s);
        return $plan + ['plan_hash' => hash_hmac('sha256', json_encode([$s, $plan], JSON_THROW_ON_ERROR), (string) config('app.key'))];
    }

    public function apply(Account $actor, Tenant $tenant, string $expected): array
    {
        $db = DB::connection('clubunio');
        return $db->transaction(function () use ($db, $actor, $tenant, $expected) {
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $authorize = function () use ($actor, $tenant) {
                abort_unless($actor->fresh()?->active && !$actor->fresh()->api_only
                    && $actor->fresh()->hasUnrestrictedBackofficeAccess($tenant)
                    && app(RepresentativeService::class)->enabled($tenant), 403);
                abort_if(request()->attributes->has('clubunio_impersonation')
                    || (request()->hasSession() && request()->session()->has(ImpersonationService::KEY)), 403);
                app(ModulePermissionService::class)->authorize($actor, $tenant, 'members', 'update');
            };
            $authorize(); $plan = $this->preview($tenant, true);
            abort_unless(preg_match('/^[a-f0-9]{64}$/D', $expected) && hash_equals($plan['plan_hash'], $expected), 409);
            $ids = []; $now = now()->toIso8601String();
            $rights = array_values(array_filter($db->getSchemaBuilder()->getColumnListing('clubora.member_representatives'), fn ($column) => str_starts_with($column, 'right_')));
            foreach ($plan['candidates'] as $p) {
                $contact = $db->table('clubora.canonical_contacts')->insertGetId($p['contact'] + [
                    'tenant_id' => $tenant->id, 'kind' => 'person', 'contact_name' => null, 'login_email' => null,
                    'revision' => 1, 'created_at' => $now, 'updated_at' => $now]);
                $values = ['tenant_id' => $tenant->id, 'member_id' => $p['member_id'], 'contact_id' => $contact,
                    'relation_type_id' => $p['relation_type_id'], 'is_legal' => $p['is_legal'], 'login_enabled' => false,
                    'state' => 'approved', 'valid_from' => null, 'valid_until' => null, 'revision' => 1,
                    'approved_by' => $actor->id, 'approved_at' => $now, 'created_at' => $now, 'updated_at' => $now];
                foreach ($rights as $right) $values[$right] = false;
                $id = $db->table('clubora.member_representatives')->insertGetId($values);
                $db->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                    'object_type' => 'member_representatives', 'object_id' => $id,
                    'after_value' => json_encode(['operation' => self::OPERATION, 'member_id' => $p['member_id'],
                        'contact_id' => $contact, 'side' => $p['side'], 'is_legal' => $p['is_legal'], 'anchor_id' => $p['anchor_id'], 'ledger_id' => $p['ledger_id'],
                        'source_sha256' => hash('sha256', json_encode($p, JSON_THROW_ON_ERROR)),
                        'legacy_source_sha256' => $p['legacy_source_sha256'], 'omitted_fields' => $p['omitted_fields'],
                        'login_enabled' => false, 'billing_selection_unchanged' => true], JSON_THROW_ON_ERROR)]);
                $ids[] = ['representative_id' => $id, 'contact_id' => $contact, 'member_id' => $p['member_id'], 'side' => $p['side']];
            }
            $authorize();
            return ['created' => count($ids), 'rows' => $ids, 'counts_before' => $plan['counts'],
                'plan_hash' => $expected, 'billing_changes' => 0, 'login_grants' => 0, 'external_work_created' => false];
        });
    }

    private function source(array $m, string $side): array
    {
        return ['name' => trim((string) ($m[$side.'_name'] ?? '')), 'email' => ($v = mb_strtolower(trim((string) ($m[$side.'_email'] ?? '')))) === '' ? null : $v,
            'mobile' => ($v = trim((string) ($m[$side.'_mobile'] ?? ''))) === '' ? null : $v];
    }

    private function sourceProblem(array $c): ?string
    {
        if ($c['name'] === '' || mb_strlen($c['name']) > 255 || preg_match('/[\x00-\x1f\x7f]/', $c['name'])
            || in_array($this->name($c['name']), ['-', '--', '?', 'n/a', 'unbekannt', 'unknown', 'mutter', 'vater'], true)) return 'invalid_parent_name';
        return null;
    }

    private function validChannel(string $field, ?string $value): bool
    {
        if ($value === null || trim($value) === '') return false;
        if ($field === 'email') return strlen($value) <= 254 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
        return mb_strlen($value) <= 50 && !preg_match('/[\x00-\x1f\x7f]/', $value) && strlen($this->phone($value)) >= 6;
    }

    private function minor(?string $birth, string $today): ?bool
    {
        if (!$birth) return null;
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $birth);
        if (!$date || $date->format('Y-m-d') !== $birth || $birth > $today) return null;
        return CarbonImmutable::parse($birth, 'Europe/Zurich')->addYearsNoOverflow(18)->toDateString() > $today;
    }
    private function name(?string $v): string { return mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $v))); }
    private function phone(?string $v): string { return preg_replace('/^00/', '', preg_replace('/\D/', '', (string) $v)); }
    private function same(array $a, array $b): bool
    {
        return $this->name($a['name']) === $this->name($b['name'])
            && mb_strtolower(trim((string) $a['email'])) === mb_strtolower(trim((string) ($b['email'] ?? '')))
            && $this->phone($a['mobile']) === $this->phone($b['mobile'] ?? null);
    }
}
