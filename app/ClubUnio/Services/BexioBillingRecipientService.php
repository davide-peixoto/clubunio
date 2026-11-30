<?php

namespace App\ClubUnio\Services;

use App\ClubUnio\Models\Account;
use App\ClubUnio\Models\Member;
use App\ClubUnio\Models\MemberRepresentative;
use App\ClubUnio\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BexioBillingRecipientService
{
    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['contact_id' => $message]);
    }

    public function identity(Member $member): array
    {
        if ($this->canonicalEnabled($member)) {
            $current = $member->exists ? Member::where('tenant_id', $member->tenant_id)->findOrFail($member->id) : $member;
            if (! in_array($current->billing_recipient_mode, ['self', 'representative'], true)) {
                $this->invalid(trans('billing_recipients.migration_required'));
            }

            return app(MemberBillingRecipientService::class)->identity($current);
        }
        $recipient = $member->billingRecipient;
        if (! $recipient || ! $recipient->active || $recipient->tenant_id != $member->tenant_id) {
            $this->invalid(__('Aktiver Rechnungsempfänger fehlt.'));
        }
        $field = $recipient->email_field;
        $name = match ($field) {
            'email' => trim($member->company ?: $member->first_name.' '.$member->last_name),
            'mother_email' => trim((string) $member->mother_name),
            'father_email' => trim((string) $member->father_name),
            default => $this->invalid(__('Unbekannte Adressquelle des Rechnungsempfängers.')),
        };

        return ['recipient_id' => $recipient->id, 'field' => $field, 'name' => $name, 'email' => trim((string) $member->$field)];
    }

    private function identityHash(Member $member): string
    {
        return hash_hmac('sha256', json_encode($this->identity($member), JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function version(Member $member): string
    {
        if ($this->canonicalEnabled($member)) {
            return hash('sha256', json_encode([$member->getAttributes(), app(MemberBillingRecipientService::class)->version($member),
                $this->deliveryVersion($member)], JSON_THROW_ON_ERROR));
        }

        return hash('sha256', json_encode([$member->getAttributes(), $member->billingRecipient?->getAttributes()], JSON_THROW_ON_ERROR));
    }

    /** Delivery facts only: unrelated member timestamps must not discard queued contact work. */
    public function deliveryVersion(Member $member): string
    {
        if (! $this->canonicalEnabled($member)) {
            return $this->version($member);
        }
        $current = $member->exists ? Member::where('tenant_id', $member->tenant_id)->findOrFail($member->id) : $member;
        $available = true;
        try {
            $this->identity($current);
        } catch (ValidationException) {
            // A revocation must still be versionable and queueable.
            $available = false;
        }

        $representative = $current->billing_recipient_mode === 'representative' && $current->billing_representative_id
            ? MemberRepresentative::where('tenant_id', $current->tenant_id)->where('member_id', $current->id)
                ->with(['contact', 'relationType'])->find($current->billing_representative_id) : null;

        return hash('sha256', json_encode([$current->only(['id', 'tenant_id', 'birth_date', 'email', 'company', 'first_name', 'last_name',
            'archived_at', 'billing_recipient_mode', 'billing_representative_id', 'billing_recipient_revision']),
            $representative?->getAttributes(), $representative?->contact?->getAttributes(),
            $representative?->relationType?->only(['id', 'tenant_id', 'active']), $available], JSON_THROW_ON_ERROR));
    }

    public function canonicalEnabled(Member $member): bool
    {
        // The disabled path must not need new columns, tables, or the canonical service.
        if (! config('clubunio-representatives.enabled', false)
            || ! in_array((int) $member->tenant_id, config('clubunio-representatives.tenant_ids', []), true)) {
            return false;
        }

        return app(MemberBillingRecipientService::class)->enabled((new Tenant)->forceFill(['id' => $member->tenant_id]));
    }

    /** Merge into invoice preview fingerprints only; never mutate stored invoices. */
    public function invoiceSnapshot(Member $member): array
    {
        if (! $this->canonicalEnabled($member)) {
            return [];
        }
        $this->identity($member);

        return ['billing_recipient_version' => $this->version($member)];
    }

    public function resolve(Member $member): int
    {
        $this->identity($member);
        app(BexioContactSyncService::class)->assertReady($member);

        // Parents are delivery addresses, never a replacement for the member's contact.
        return $this->contactId($member->bexio_contact_id);
    }

    private function contactId(mixed $value): int
    {
        if (! ctype_digit((string) $value) || (int) $value < 1 || (int) $value > 2147483647) {
            $this->invalid(__('Gültige Bexio-Kontakt-ID erforderlich.'));
        }

        return (int) $value;
    }

    public function save(Account $actor, Tenant $tenant, int $id, array $input): void
    {
        app(ModulePermissionService::class)->authorize($actor, $tenant, 'bexio', 'update');
        DB::connection('clubunio')->transaction(function () use ($actor, $tenant, $id, $input) {
            app(ModulePermissionService::class)->authorize($actor, $tenant, 'bexio', 'update');
            Tenant::whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $member = Member::where('tenant_id', $tenant->id)->whereNull('archived_at')->lockForUpdate()->findOrFail($id);
            Validator::make($input, ['version' => 'required|string|size:64', 'contact_id' => 'present|nullable|integer|min:1|max:2147483647', 'confirmed' => 'accepted'])->validate();
            if (! hash_equals($this->version($member), $input['version'])) {
                $this->invalid(__('Mitglied oder Zuordnung wurde geändert. Bitte neu öffnen.'));
            }
            $contact = blank($input['contact_id']) ? null : $this->contactId($input['contact_id']);
            $hash = null;
            if ($contact !== null) {
                if ($this->canonicalEnabled($member)) {
                    $this->invalid(trans('billing_recipients.provider_contact_mapping_forbidden'));
                }
                $identity = $this->identity($member);
                if ($identity['field'] === 'email') {
                    $this->invalid(__('Beim eigenen Rechnungsempfänger gilt der bestehende Mitgliedskontakt.'));
                }
                if ($identity['name'] === '' || ! filter_var($identity['email'], FILTER_VALIDATE_EMAIL)) {
                    $this->invalid(__('Name und gültige E-Mail des Rechnungsempfängers zuerst im Mitglied ergänzen.'));
                }
                $hash = $this->identityHash($member);
            }
            $before = $member->only(['billing_bexio_contact_id', 'billing_bexio_revision']);
            $member->forceFill(['billing_bexio_contact_id' => $contact, 'billing_bexio_identity_hash' => $hash,
                'billing_bexio_revision' => $member->billing_bexio_revision + 1])->save();
            DB::connection('clubunio')->table('clubora.object_changes')->insert(['tenant_id' => $tenant->id, 'actor_id' => $actor->id,
                'object_type' => 'members', 'object_id' => $id, 'before_value' => json_encode($before, JSON_THROW_ON_ERROR),
                'after_value' => json_encode($member->only(['billing_bexio_contact_id', 'billing_bexio_revision']), JSON_THROW_ON_ERROR)]);
        });
    }
}
