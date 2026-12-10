<?php

namespace Tests\Feature;

use App\ClubUnio\Models\Member;
use App\ClubUnio\Services\{BexioContactBindings, BexioInvoiceImportService};
use Tests\TestCase;

final class BexioContactBindingsTest extends TestCase
{
    private function fixture(): array
    {
        config(['app.key' => 'synthetic-binding-test-key']);
        $member = (new Member)->forceFill(['id' => 5, 'tenant_id' => 12, 'legacy_id' => 51,
            'member_number' => 51, 'company' => 'Synthetic Company', 'email' => 'office@example.invalid']);
        $contact = ['id' => 71, 'nr' => '007105', 'name_1' => 'Synthetic Company', 'contact_type_id' => 1,
            'address' => 'Example 12', 'postcode' => '1234', 'mail' => 'office@example.invalid'];
        $binding = ['version' => 1, 'active' => true, 'tenant_id' => 12, 'target_id' => 5,
            'connection_hash' => str_repeat('a', 64), 'contact_id' => '71', 'contact_number' => '7105',
            'member_sha256' => BexioContactBindings::memberHash($member), 'contact_sha256' => BexioContactBindings::contactHash($contact)];

        return [$member, $contact, $binding];
    }

    private function row(array $binding): object
    {
        return (object) ['object_id' => $binding['target_id'], 'after_value' => json_encode([
            'operation' => BexioContactBindings::OPERATION, 'contact_binding' => BexioContactBindings::seal($binding),
        ])];
    }

    public function test_only_a_confirmed_exact_provider_pair_resolves_a_different_member_number(): void
    {
        [$member, $contact, $binding] = $this->fixture();
        $service = app(BexioInvoiceImportService::class);
        $base = ['contacts' => [], 'numbers' => []];
        self::assertSame([null, 'member_unmatched'], $service->member($base, $contact));
        $index = (new BexioContactBindings)->records(12, $binding['connection_hash'], [$this->row($binding)], [5 => $member], $base);
        self::assertSame([$member, null], $service->member($index, $contact));
        self::assertSame(51, $member->member_number);
        self::assertSame(51, $member->legacy_id);
        self::assertNull($member->bexio_contact_id);
    }

    public function test_wrong_tenant_connection_signature_and_audit_target_are_rejected(): void
    {
        [$member, $contact, $binding] = $this->fixture();
        $adapter = new BexioContactBindings;
        foreach (['tenant', 'connection', 'signature', 'target', 'extra'] as $case) {
            $row = $this->row($binding); $tenant = 12; $hash = $binding['connection_hash'];
            if ($case === 'tenant') $tenant = 13;
            if ($case === 'connection') $hash = str_repeat('b', 64);
            if ($case === 'target') $row->object_id = 6;
            if (in_array($case, ['signature', 'extra'], true)) {
                $data = json_decode($row->after_value, true);
                if ($case === 'signature') $data['contact_binding']['signature'] = str_repeat('0', 64);
                else $data['contact_binding']['binding']['unreviewed'] = true;
                $row->after_value = json_encode($data);
            }
            $index = $adapter->records($tenant, $hash, [$row], [5 => $member], []);
            self::assertNull($adapter->resolve($index, $contact), $case);
        }
    }

    public function test_member_identity_changes_invalidate_the_binding_but_notes_do_not(): void
    {
        [$member, $contact, $binding] = $this->fixture(); $adapter = new BexioContactBindings;
        $member->notes = 'A harmless local note';
        $index = $adapter->records(12, $binding['connection_hash'], [$this->row($binding)], [5 => $member], []);
        self::assertSame([$member, null], $adapter->resolve($index, $contact));
        foreach (['email', 'company', 'member_number', 'bexio_contact_id', 'archived_at'] as $field) {
            $changed = clone $member; $changed->$field = $field === 'archived_at' ? '2026-01-01 00:00:00' : 'changed';
            $index = $adapter->records(12, $binding['connection_hash'], [$this->row($binding)], [5 => $changed], []);
            self::assertNull($adapter->resolve($index, $contact), $field);
        }
    }

    public function test_provider_contact_drift_and_collision_with_another_member_stop_resolution(): void
    {
        [$member, $contact, $binding] = $this->fixture(); $adapter = new BexioContactBindings;
        $index = $adapter->records(12, $binding['connection_hash'], [$this->row($binding)], [5 => $member], []);
        $changed = $contact; $changed['mail'] = 'other@example.invalid';
        self::assertSame([null, 'contact_identity_conflict'], $adapter->resolve($index, $changed));
        $other = (new Member)->forceFill(['id' => 6, 'tenant_id' => 12]);
        foreach (['contacts' => '71', 'numbers' => '7105'] as $type => $id) {
            $collision = $index; $collision[$type][$id][6] = $other;
            self::assertSame([null, 'member_ambiguous'], $adapter->resolve($collision, $contact));
        }
    }

    public function test_two_signed_targets_are_ambiguous_and_a_signed_revocation_is_effective(): void
    {
        [$member, $contact, $binding] = $this->fixture(); $adapter = new BexioContactBindings;
        $other = clone $member; $other->id = 6;
        $second = array_replace($binding, ['target_id' => 6, 'member_sha256' => BexioContactBindings::memberHash($other)]);
        $index = $adapter->records(12, $binding['connection_hash'], [$this->row($binding), $this->row($second)], [5 => $member, 6 => $other], []);
        self::assertSame([null, 'member_ambiguous'], $adapter->resolve($index, $contact));
        $revoked = array_replace($binding, ['active' => false]);
        $index = $adapter->records(12, $binding['connection_hash'], [$this->row($binding), $this->row($revoked)], [5 => $member], []);
        self::assertNull($adapter->resolve($index, $contact));
    }
}
