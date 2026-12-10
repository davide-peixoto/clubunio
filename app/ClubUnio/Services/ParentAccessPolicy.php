<?php

namespace App\ClubUnio\Services;

use Carbon\CarbonImmutable;

/** Effective authority is always evaluated on this exact account/member link. */
final class ParentAccessPolicy
{
    public function scopePersonalLinks($query, \App\ClubUnio\Models\Tenant $tenant, string $linkAlias, string $right = 'legacy'): void
    {
        $members = app(MemberAccessService::class)->activeMembers($tenant)->selectRaw('1')
            ->whereColumn('clubora.members.id', $linkAlias.'.member_id')
            ->where(fn ($q) => $q->where($linkAlias.'.kind', 'self')->orWhere(fn ($q) => $this->scope($q, $linkAlias, 'clubora.members', $right)));
        $query->where($linkAlias.'.state', 'approved')->whereExists($members->toBase());
    }

    /** Unmigrated consumers require every right, never interpret view as full access. */
    public function scope($query, string $linkAlias, string $memberAlias, string $right = 'legacy', bool $documentSigning = false): void
    {
        foreach ([$linkAlias, $memberAlias] as $alias) {
            if (! preg_match('/\A[a-z_][a-z0-9_]*(?:\.[a-z_][a-z0-9_]*)?\z/D', $alias)) throw new \InvalidArgumentException('Untrusted parent access alias');
        }
        $this->assertRight($right);
        if ($documentSigning && $right !== 'documents') throw new \InvalidArgumentException('Document signing requires document access');
        if (! config('clubunio-representatives.enabled', false)) {
            $query->where($linkAlias.'.source', '!=', 'canonical_representative_login');
            $this->legacyScope($query, $linkAlias, $memberAlias);
            return;
        }
        $query->where(function ($q) use ($linkAlias, $memberAlias, $right, $documentSigning) {
            $q->where(function ($q) use ($linkAlias, $memberAlias) {
                $q->whereNull($linkAlias.'.representative_id')->where($linkAlias.'.source', '!=', 'canonical_representative_login');
                $q->where(fn ($legacy) => $legacy->where($linkAlias.'.source', '!=', 'verified_parent_login')->orWhereNotNull($linkAlias.'.reviewed_by')
                    ->orWhereNotExists(fn ($r) => $r->selectRaw('1')->from('clubora.member_representatives as cutover_r')
                        ->whereColumn('cutover_r.member_id', $linkAlias.'.member_id')->whereColumn('cutover_r.tenant_id', $linkAlias.'.tenant_id')));
                $this->legacyScope($q, $linkAlias, $memberAlias);
            })->orWhere(function ($q) use ($linkAlias, $memberAlias, $right, $documentSigning) {
                $q->where($linkAlias.'.kind', 'parent')->where($linkAlias.'.state', 'approved');
                $base = $q instanceof \Illuminate\Database\Eloquent\Builder ? $q->getQuery() : $q;
                $birth = $base->getGrammar()->wrap($memberAlias.'.birth_date');
                $today = now('Europe/Zurich')->toDateString();
                if ($documentSigning) $q->whereRaw($this->birthdayComparison($birth, '>'), [$today]);
                $q->whereNotNull($memberAlias.'.birth_date')->where($memberAlias.'.birth_date', '<=', $today)
                    ->where(function ($age) use ($linkAlias, $birth, $today) {
                        $age->whereRaw($this->birthdayComparison($birth, '>'), [$today]);
                        if (config('clubunio-parent-access.enabled', false)) {
                            $age->orWhere(fn ($adult) => $adult->whereNotNull($linkAlias.'.adult_consent_at')
                                ->whereNotNull($linkAlias.'.adult_consent_by')->whereIn($linkAlias.'.adult_consent_source', ['member', 'office']));
                        }
                    });
                $eligible = $this->representativeQuery($right)->selectRaw('1')
                    ->whereColumn('r.id', $linkAlias.'.representative_id')->whereColumn('r.tenant_id', $linkAlias.'.tenant_id')
                    ->whereColumn('r.member_id', $linkAlias.'.member_id')->whereColumn('p.account_id', $linkAlias.'.account_id');
                if ($documentSigning) $eligible->where('r.is_legal', true);
                $q->whereExists($eligible);
            });
        });
    }

    /** Canonical document readers may sign for a minor only as its legal representative. */
    public function scopeDocumentSigning($query, string $linkAlias, string $memberAlias): void
    {
        $this->scope($query, $linkAlias, $memberAlias, 'documents', true);
    }

    public function effectiveDocumentSigning(object $link, object $member): bool
    {
        return $this->effective($link, $member, 'documents', true);
    }

    private function assertRight(string $right): void
    {
        if (! in_array($right, ['legacy', 'entry', ...RepresentativeService::RIGHTS], true)) throw new \InvalidArgumentException('Unknown representative right');
    }

    /** One source of truth for synchronization, SQL scopes and object decisions. */
    public function representativeQuery(string $right = 'view', bool $requireMembership = true)
    {
        $this->assertRight($right);
        $today = now('Europe/Zurich')->toDateString();
        $query = \Illuminate\Support\Facades\DB::connection('clubunio')->table('clubora.member_representatives as r')
            ->whereIn('r.tenant_id', config('clubunio-representatives.tenant_ids', []))
            ->join('clubora.members as canonical_member', fn ($j) => $j->on('canonical_member.id', '=', 'r.member_id')->on('canonical_member.tenant_id', '=', 'r.tenant_id'))
            ->join('clubora.canonical_contacts as c', fn ($j) => $j->on('c.id', '=', 'r.contact_id')->on('c.tenant_id', '=', 'r.tenant_id'))
            ->join('clubora.account_parent_email_proofs as p', 'p.email', '=', 'c.login_email')
            ->join('clubora.accounts as a', 'a.id', '=', 'p.account_id')
            ->where('a.active', true)->where('a.api_only', false)->whereNotNull('p.verified_at')
            ->whereNull('canonical_member.archived_at')
            ->where(fn ($q) => $q->whereNull('canonical_member.exit_date')->orWhere('canonical_member.exit_date', '>', $today))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('clubora.member_statuses as canonical_status')
                ->whereColumn('canonical_status.tenant_id', 'r.tenant_id')->whereColumn('canonical_status.id', 'canonical_member.status_id')
                ->where('canonical_status.ends_membership', true))
            ->where('r.state', 'approved')->whereNotNull('r.approved_at')->whereNotNull('r.approved_by')->where('r.login_enabled', true)
            ->where(fn ($q) => $q->whereNull('r.valid_from')->orWhere('r.valid_from', '<=', $today))
            ->where(fn ($q) => $q->whereNull('r.valid_until')->orWhere('r.valid_until', '>=', $today))
            ->where(fn ($q) => $q->where(fn ($person) => $person->where('c.kind', 'person')->whereColumn('c.email', 'c.login_email'))
                ->orWhere(fn ($q) => $q->where('c.kind', 'organisation')
                ->whereNotNull('c.contact_name')->whereRaw("trim(c.contact_name) <> ''")
                ->where(fn ($email) => $email->whereNull('c.email')->orWhereColumn('c.email', '!=', 'c.login_email'))))
            ->whereNotExists(function ($q) {
                $q->selectRaw('1')->from('clubora.account_parent_email_proofs as other_proof')
                    ->join('clubora.accounts as other_account', 'other_account.id', '=', 'other_proof.account_id')
                    ->whereColumn('other_proof.email', 'p.email')->whereColumn('other_proof.account_id', '!=', 'p.account_id')
                    ->whereNotNull('other_proof.verified_at')->where('other_account.active', true)->where('other_account.api_only', false);
            })->whereNotExists(function ($q) {
                // Shared mailboxes for different named representatives of a child are ambiguous.
                $q->selectRaw('1')->from('clubora.member_representatives as other_r')
                    ->join('clubora.canonical_contacts as other_c', 'other_c.id', '=', 'other_r.contact_id')
                    ->whereColumn('other_r.tenant_id', 'r.tenant_id')->whereColumn('other_r.member_id', 'r.member_id')
                    ->whereColumn('other_r.id', '!=', 'r.id')->where('other_r.state', 'approved')
                    ->whereColumn('other_c.login_email', 'c.login_email');
            });
        $this->scopeRepresentativeRights($query, $right, 'canonical_member.birth_date');
        if ($requireMembership) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('clubora.tenant_accounts as canonical_membership')
                ->whereColumn('canonical_membership.tenant_id', 'r.tenant_id')->whereColumn('canonical_membership.account_id', 'p.account_id')
                ->where('canonical_membership.portal_enabled', true)->where('canonical_membership.role', '!=', 'profile'));
        }
        return $query;
    }

    /** Legal representatives inherit all dossier rights only during the child's minority. */
    public function scopeRepresentativeRights($query, string $right, string $birthColumn): void
    {
        $this->assertRight($right);
        $today = now('Europe/Zurich')->toDateString();
        $birth = $query->getGrammar()->wrap($birthColumn);
        $query->where(function ($rights) use ($right, $birthColumn, $birth, $today) {
            $rights->where(function ($minor) use ($birthColumn, $birth, $today) {
                $minor->where('r.is_legal', true)->where($birthColumn, '<=', $today)
                    ->whereRaw($this->birthdayComparison($birth, '>'), [$today]);
            })->orWhere(function ($explicit) use ($right) {
                if ($right === 'entry') {
                    foreach (RepresentativeService::RIGHTS as $capability) {
                        $explicit->orWhere('r.right_'.$capability, true);
                    }
                    return;
                }
                foreach ($right === 'legacy' ? RepresentativeService::RIGHTS : [$right] as $capability) {
                    $explicit->where('r.right_'.$capability, true);
                }
            });
        });
    }

    private function legacyScope($query, string $linkAlias, string $memberAlias): void
    {
        foreach ([$linkAlias, $memberAlias] as $alias) {
            if (! preg_match('/\A[a-z_][a-z0-9_]*(?:\.[a-z_][a-z0-9_]*)?\z/D', $alias)) throw new \InvalidArgumentException('Untrusted parent access alias');
        }
        $today = now('Europe/Zurich')->toDateString();
        $base = $query instanceof \Illuminate\Database\Eloquent\Builder ? $query->getQuery() : $query;
        $birth = $base->getGrammar()->wrap($memberAlias.'.birth_date');
        if (! config('clubunio-parent-access.enabled', false)) {
            $query->where($linkAlias.'.kind', 'parent')->where($linkAlias.'.state', 'approved')
                ->where($memberAlias.'.birth_date', '<=', $today)
                ->whereRaw($this->birthdayComparison($birth, '>'), [$today]);
            return;
        }
        $mother = $base->getGrammar()->wrap($memberAlias.'.mother_email');
        $father = $base->getGrammar()->wrap($memberAlias.'.father_email');
        $query->where($linkAlias.'.kind', 'parent')->where($linkAlias.'.state', 'approved')
            ->whereNotNull($memberAlias.'.birth_date')->where($memberAlias.'.birth_date', '<=', $today)
            ->where(function ($q) use ($linkAlias, $birth, $mother, $father, $today) {
                $q->where(function ($q) use ($linkAlias, $birth, $mother, $father, $today) {
                    $q->whereRaw($this->birthdayComparison($birth, '>'), [$today])
                        ->where(fn ($q) => $q->where($linkAlias.'.source', '!=', 'verified_parent_login')
                            ->orWhereExists(function ($proof) use ($linkAlias, $mother, $father) {
                                $proof->selectRaw('1')->from('clubora.account_parent_email_proofs as parent_proof')
                                    ->whereColumn('parent_proof.account_id', $linkAlias.'.account_id')->whereNotNull('parent_proof.verified_at')
                                    ->where(fn ($p) => $p->whereRaw('parent_proof.email = lower(trim('.$mother.'))')
                                        ->orWhereRaw('parent_proof.email = lower(trim('.$father.'))'));
                            }));
                })->orWhere(fn ($q) => $q->whereRaw($this->birthdayComparison($birth, '<='), [$today])->whereNotNull($linkAlias.'.adult_consent_at')
                        ->whereNotNull($linkAlias.'.adult_consent_by')->whereIn($linkAlias.'.adult_consent_source', ['member', 'office']));
            });
    }

    public function effective(object $link, object $member, string $right = 'legacy', bool $documentSigning = false): bool
    {
        $this->assertRight($right);
        if ($documentSigning && $right !== 'documents') throw new \InvalidArgumentException('Document signing requires document access');
        if (($link->kind ?? null) !== 'parent' || ($link->state ?? null) !== 'approved' || ! ($member->birth_date ?? null)) return false;
        try { $birth = CarbonImmutable::parse($member->birth_date instanceof \DateTimeInterface ? $member->birth_date->format('Y-m-d') : (string) $member->birth_date, 'Europe/Zurich')->startOfDay(); }
        catch (\Throwable) { return false; }
        $today = CarbonImmutable::now('Europe/Zurich')->startOfDay();
        if ($birth->gt($today)) return false;
        $canonical = ! empty($link->representative_id) || ($link->source ?? null) === 'canonical_representative_login';
        if ($canonical) {
            if (! config('clubunio-representatives.enabled', false) || empty($link->representative_id)) return false;
            if ((isset($member->id) && (int) $member->id !== (int) $link->member_id)
                || (isset($member->tenant_id) && (int) $member->tenant_id !== (int) $link->tenant_id)) return false;
            $current = $this->representativeQuery($right)->where('r.id', $link->representative_id)
                ->when($documentSigning, fn ($q) => $q->where('r.is_legal', true))
                ->where('r.tenant_id', $link->tenant_id)->where('r.member_id', $link->member_id)
                ->where('p.account_id', $link->account_id)
                ->join('clubora.account_member_links as decision_link', fn ($j) => $j->on('decision_link.representative_id', '=', 'r.id')
                    ->on('decision_link.tenant_id', '=', 'r.tenant_id')->on('decision_link.member_id', '=', 'r.member_id')
                    ->on('decision_link.account_id', '=', 'p.account_id'))
                ->where('decision_link.id', $link->id ?? 0)->where('decision_link.kind', 'parent')->where('decision_link.state', 'approved')
                ->first(['canonical_member.birth_date', 'decision_link.adult_consent_at', 'decision_link.adult_consent_by', 'decision_link.adult_consent_source']);
            if (! $current?->birth_date) return false;
            try { $birth = CarbonImmutable::parse($current->birth_date, 'Europe/Zurich')->startOfDay(); }
            catch (\Throwable) { return false; }
            if ($birth->gt($today)) return false;
            if ($documentSigning && $birth->addYearsNoOverflow(18)->lte($today)) return false;
            if ($birth->addYearsNoOverflow(18)->lte($today) && (! config('clubunio-parent-access.enabled', false)
                || empty($current->adult_consent_at) || empty($current->adult_consent_by)
                || ! in_array($current->adult_consent_source ?? null, ['member', 'office'], true))) return false;
            return true;
        }
        if (! config('clubunio-parent-access.enabled', false)) return $birth->addYearsNoOverflow(18)->gt($today);
        if ($birth->addYearsNoOverflow(18)->lte($today)) return ($link->adult_consent_at ?? null) !== null
            && ($link->adult_consent_by ?? null) !== null && in_array($link->adult_consent_source ?? null, ['member', 'office'], true);
        if (($link->source ?? null) !== 'verified_parent_login') return true;
        if (config('clubunio-representatives.enabled', false) && empty($link->reviewed_by) && \Illuminate\Support\Facades\DB::connection('clubunio')
            ->table('clubora.member_representatives')->where('tenant_id', $link->tenant_id)->where('member_id', $link->member_id)->exists()) return false;
        $emails = array_filter(array_map(fn ($v) => mb_strtolower(trim((string) $v)), [$member->mother_email ?? null, $member->father_email ?? null]));
        return $emails !== [] && \Illuminate\Support\Facades\DB::connection('clubunio')->table('clubora.account_parent_email_proofs')
            ->where('account_id', $link->account_id)->whereNotNull('verified_at')->whereIn('email', $emails)->exists();
    }

    /** Keep native PostgreSQL SQL identical; SQLite fixtures use the same leap-day boundary. */
    private function birthdayComparison(string $birth, string $operator): string
    {
        if (! in_array($operator, ['>', '<='], true)) throw new \InvalidArgumentException('Unsupported birthday comparison');
        if (\Illuminate\Support\Facades\DB::connection('clubunio')->getDriverName() === 'sqlite') {
            $adult = "CASE WHEN strftime('%m-%d', $birth) = '02-29' THEN date($birth, '+18 years', '-1 day') ELSE date($birth, '+18 years') END";
            return $adult.' '.$operator.' date(?)';
        }
        return $birth." + interval '18 years' ".$operator.' CAST(? AS date)';
    }
}
